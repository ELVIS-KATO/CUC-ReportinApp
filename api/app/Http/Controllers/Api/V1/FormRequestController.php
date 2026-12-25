<?php

namespace App\Http\Controllers\Api\V1;

use App\Exceptions\AppException;
use App\Http\Controllers\Controller;
use App\Models\Department;
use App\Models\Form;
use App\Models\FormRequest;
use App\Models\FormRequestFile;
use App\Models\User;
use App\Services\AuditLogger;
use App\Services\Forms\FormPresenter;
use App\Services\Forms\FormRequests;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * A department's or office's requests to the IT admin (B5; D4, L142, L155): a new form, a change,
 * a retirement or a ticks change, with paper scans. Members of the requesting unit (forms.request
 * and a current posting there) make, follow and withdraw them; only the owner unit asks about an
 * existing form. The IT admin reads the scans too (`forms.design`).
 */
class FormRequestController extends Controller
{
    /** The requests of the caller's current units, newest first. */
    public function index(Request $request): JsonResponse
    {
        $units = $request->user()->currentUnitIds();

        return response()->json(['data' => FormRequest::query()->with(['unit', 'form', 'requester', 'decider'])
            ->whereIn('unit_id', $units)->orderByDesc('created_at')->orderByDesc('id')->get()
            ->map(fn (FormRequest $r) => FormPresenter::request($r))->values()]);
    }

    public function store(Request $request): JsonResponse
    {
        $user = $request->user();
        $input = $request->validate([
            'kind' => ['required', Rule::in(FormRequest::KINDS)],
            'unit_key' => ['required', 'string', 'max:60'],
            'form_key' => [Rule::requiredIf(fn () => $request->input('kind') !== 'new'), Rule::prohibitedIf(fn () => $request->input('kind') === 'new'), 'nullable', 'string', 'max:64'],
            'title' => ['required', 'string', 'max:200'],
            'details' => ['required', 'string', 'max:5000'],
        ]);
        $unit = Department::query()->where('key', $input['unit_key'])->first();
        if ($unit === null || ! FormRequests::isUnitMember($user, (int) $unit->id)) {
            throw AppException::forbidden();
        }
        $form = null;
        if ($input['kind'] !== 'new') {
            $form = Form::query()->where('key', $input['form_key'])->first() ?? throw AppException::invalid('unknown_form', 'form_key');
            // L155: only the owner unit asks for a change, a retirement or a ticks change.
            if ((int) $form->department_id !== (int) $unit->id) {
                throw AppException::forbidden('not_owner');
            }
        }

        $row = DB::transaction(function () use ($input, $unit, $form, $user) {
            $row = FormRequest::query()->create([
                'kind' => $input['kind'],
                'form_id' => $form?->id,
                'unit_id' => $unit->id,
                'title' => $input['title'],
                'details' => $input['details'],
                'requested_by' => $user->id,
                'status' => FormRequest::OPEN,
            ]);
            AuditLogger::record('form_request.create', $row->conference_id, $user->id, 'form_request', $row->id, [
                'before' => ['status' => null], 'after' => ['status' => FormRequest::OPEN],
                'kind' => $row->kind, 'unit' => $unit->key, 'form' => $form?->key,
            ]);

            return $row;
        });
        FormRequests::notifyMade($row);

        return response()->json(['request' => FormPresenter::request($row->fresh(['unit', 'form', 'requester', 'decider']))], 201);
    }

    public function storeFile(Request $request, int $id): JsonResponse
    {
        $row = $this->own($request->user(), $id);
        if (! in_array($row->status, FormRequests::FILES_OPEN, true)) {
            throw AppException::conflict('request_closed');
        }
        $input = $request->validate([
            'file' => ['required', 'file', 'mimetypes:image/jpeg,image/png,application/pdf', 'max:'.FormRequests::MAX_KB],
        ]);
        $file = FormRequests::addFile($row, $input['file'], $request->user());

        return response()->json(['file' => FormPresenter::file($file->fresh('uploader'))], 201);
    }

    /** The scan itself: for members of the requesting unit and for the IT admin (forms.design). */
    public function showFile(Request $request, int $id, int $file): StreamedResponse
    {
        $user = $request->user();
        $row = FormRequest::query()->whereKey($id)->first() ?? throw AppException::notFound();
        if (! $user->hasPermissionTo('forms.design') && ! FormRequests::isUnitMember($user, (int) $row->unit_id)) {
            throw AppException::forbidden();
        }
        $stored = FormRequestFile::query()->where('form_request_id', $row->id)->whereKey($file)->first()
            ?? throw AppException::notFound();
        if (! Storage::exists($stored->path)) {
            throw AppException::notFound();
        }

        return Storage::download($stored->path, $stored->name, ['Content-Type' => $stored->mime]);
    }

    /** A soft delete while the request is still open. */
    public function destroyFile(Request $request, int $id, int $file): JsonResponse
    {
        $row = $this->own($request->user(), $id);
        $stored = FormRequestFile::query()->where('form_request_id', $row->id)->whereKey($file)->first()
            ?? throw AppException::notFound();
        if ($row->status !== FormRequest::OPEN) {
            throw AppException::conflict('request_closed');
        }
        FormRequests::removeFile($row, $stored, $request->user());

        return response()->json(['ok' => true]);
    }

    public function withdraw(Request $request, int $id): JsonResponse
    {
        $row = FormRequests::withdraw($this->own($request->user(), $id), $request->user());

        return response()->json(['request' => FormPresenter::request($row->fresh(['unit', 'form', 'requester', 'decider']))]);
    }

    /** A request of a unit the caller acts for (404 for an unknown one, 403 for another unit's). */
    private function own(User $user, int $id): FormRequest
    {
        $row = FormRequest::query()->whereKey($id)->first() ?? throw AppException::notFound();
        if (! FormRequests::isUnitMember($user, (int) $row->unit_id)) {
            throw AppException::forbidden();
        }

        return $row;
    }
}
