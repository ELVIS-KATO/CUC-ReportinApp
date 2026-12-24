<?php

namespace App\Exports;

use App\Models\Submission;
use App\Models\SubmissionRevision;
use App\Models\User;
use App\Services\Export\PaperData;
use App\Support\Settings\Settings;

/**
 * Excel of one report: the paper model (L109) laid out like the paper (L111), the same model as the
 * PDF and the app's paper view.
 */
class SubmissionXlsxExport extends PaperSheetExport
{
    public function __construct(Submission $submission, ?User $viewer = null, string $locale = 'en', ?SubmissionRevision $revision = null)
    {
        $conferenceId = (int) $submission->conference_id;
        parent::__construct(
            PaperData::build($submission, $viewer, $locale, $revision),
            self::currency($conferenceId),
            $conferenceId,
        );
    }

    /** The conference's currency code (D80), printed in the header of money columns. */
    public static function currency(int $conferenceId): ?string
    {
        $code = trim((string) Settings::instance()->get('money.default_currency', $conferenceId));

        return $code === '' ? null : $code;
    }
}
