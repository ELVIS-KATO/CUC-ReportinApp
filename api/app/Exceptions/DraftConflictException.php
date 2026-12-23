<?php

namespace App\Exceptions;

/** D66: 409 draft_conflict — paths both people changed; everything else of the save was kept. */
class DraftConflictException extends AppException
{
    /** @param list<array{path: string, theirs: mixed, mine: mixed, by: array, at: string}> $paths */
    public function __construct(array $paths, int $answersVersion)
    {
        parent::__construct(409, 'draft_conflict', details: ['paths' => $paths, 'answers_version' => $answersVersion]);
    }
}
