<?php

namespace App\Exports;

use App\Models\Submission;
use Illuminate\Database\Eloquent\Builder;
use Maatwebsite\Excel\Concerns\FromQuery;
use Maatwebsite\Excel\Concerns\WithChunkReading;
use Maatwebsite\Excel\Concerns\WithHeadings;
use Maatwebsite\Excel\Concerns\WithMapping;

/** Filtered list export — chunked so large scopes stay inside shared-hosting memory. */
class SubmissionsListExport implements FromQuery, WithChunkReading, WithHeadings, WithMapping
{
    public function __construct(private Builder $query)
    {
    }

    public function query(): Builder
    {
        return $this->query;
    }

    public function chunkSize(): int
    {
        return 200;
    }

    public function headings(): array
    {
        return ['Reference', 'Form', 'Period', 'District', 'Zone', 'Status', 'Completeness %', 'Submitted at', 'Received at'];
    }

    public function map($submission): array
    {
        /** @var Submission $submission */
        return [
            $submission->reference_no ?? 'draft',
            $submission->form?->title['en'] ?? $submission->form?->key,
            $submission->period?->label,
            $submission->district?->name ?? '',
            $submission->zone?->name ?? $submission->district?->zone?->name ?? '',
            self::paperStatus($submission),
            $submission->completeness_pct,
            optional($submission->submitted_at)->format('Y-m-d H:i'),
            optional($submission->received_at)->format('Y-m-d H:i'),
        ];
    }

    /**
     * Neutral workflow status for paper (D53): submitted, returned or received, never
     * late or on time. "Received" is a stamp on a submitted report, not a status.
     */
    private static function paperStatus(Submission $submission): string
    {
        if ($submission->status === 'submitted' && $submission->received_at !== null) {
            return 'received';
        }

        return (string) $submission->status;
    }
}
