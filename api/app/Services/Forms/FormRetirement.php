<?php

namespace App\Services\Forms;

use App\Exceptions\AppException;
use App\Models\Form;
use App\Models\FormRequest;
use App\Models\Period;
use App\Models\User;
use App\Services\AuditLogger;
use App\Support\ConferenceClock;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Retiring a form and bringing it back (B6; D27, D45, L145). Retirement is a form state with the
 * first period start it no longer takes new reports from; every version, report and tick stays.
 * Both need a request of the owner unit (D27: "on the owner's request or approval").
 */
final class FormRetirement
{
    /** Request statuses that may carry a retirement or an unretirement. */
    private const USABLE = [FormRequest::OPEN, FormRequest::BUILDING, FormRequest::APPROVED];

    /** published → retired from the given period start (default: the next period's). */
    public static function retire(Form $form, User $by, int $requestId, ?int $fromPeriodId): Form
    {
        if ($form->current_version_id === null || ! $form->isReadable()) {
            throw AppException::conflict('not_published');
        }
        if ($form->status === Form::STATUS_RETIRED) {
            throw AppException::conflict('already_retired');
        }
        $request = self::ownerRequest($form, $requestId, ['retire']);
        $from = self::retiredFrom($form, $fromPeriodId);

        return DB::transaction(function () use ($form, $by, $request, $from) {
            $before = self::state($form);
            $form->update([
                'status' => Form::STATUS_RETIRED,
                'retired_from' => $from,
                'retired_at' => now(),
                'retired_by' => $by->id,
                'retire_request_id' => $request->id,
            ]);
            $request->update(['status' => FormRequest::PUBLISHED]);
            AuditLogger::record('form.retire', $form->conference_id, $by->id, 'form', $form->id, [
                'before' => $before, 'after' => self::state($form), 'request_id' => $request->id,
            ]);

            return $form;
        });
    }

    /** retired → published. The retirement columns are cleared; the audit keeps what they were. */
    public static function unretire(Form $form, User $by, int $requestId): Form
    {
        if ($form->status !== Form::STATUS_RETIRED) {
            throw AppException::conflict('not_retired');
        }
        $request = self::ownerRequest($form, $requestId, ['retire', 'change']);

        return DB::transaction(function () use ($form, $by, $request) {
            $before = self::state($form);
            $form->update([
                'status' => Form::STATUS_PUBLISHED,
                'retired_from' => null,
                'retired_at' => null,
                'retired_by' => null,
                'retire_request_id' => null,
            ]);
            $request->update(['status' => FormRequest::PUBLISHED]);
            AuditLogger::record('form.unretire', $form->conference_id, $by->id, 'form', $form->id, [
                'before' => $before, 'after' => self::state($form), 'request_id' => $request->id,
            ]);

            return $form;
        });
    }

    /** A request of the form's owner unit, of an allowed kind, still usable; else owner_request_required. */
    private static function ownerRequest(Form $form, int $requestId, array $kinds): FormRequest
    {
        $request = FormRequest::query()->whereKey($requestId)->first();
        $usable = $request !== null && in_array($request->kind, $kinds, true)
            && in_array($request->status, self::USABLE, true)
            && $form->department_id !== null && (int) $request->unit_id === (int) $form->department_id
            && (int) $request->form_id === (int) $form->id;
        if (! $usable) {
            throw AppException::invalid('owner_request_required', 'request_id');
        }

        return $request;
    }

    /**
     * The date the form stops taking new reports: the start of the chosen period of the form's
     * cycle that has not ended, else the next period's start (or the day after the current period
     * when the next one is not generated yet).
     */
    private static function retiredFrom(Form $form, ?int $periodId): string
    {
        $today = ConferenceClock::today($form->conference_id);
        if ($periodId !== null) {
            $period = Period::query()->whereKey($periodId)->first();
            if ($period === null || $period->cycle !== $form->cycle || $period->ends_on->toDateString() < $today) {
                throw AppException::invalid('invalid_period', 'from_period_id');
            }

            return $period->starts_on->toDateString();
        }
        $next = FormImpact::nextPeriod($form->cycle, $form->conference_id);
        if ($next) {
            return $next->starts_on->toDateString();
        }
        $current = FormImpact::currentPeriod($form->cycle, $form->conference_id);

        return $current
            ? $current->ends_on->copy()->addDay()->toDateString()
            : Carbon::parse($today)->addDay()->toDateString();
    }

    /** @return array{status: string, retired_from: string|null} */
    private static function state(Form $form): array
    {
        return ['status' => $form->status, 'retired_from' => $form->retired_from?->toDateString()];
    }
}
