<?php

namespace App\Exceptions;

/**
 * A published form version is never changed or deleted (D45, L106): rendered as
 * `409 version_immutable`. Thrown by the FormVersion model guard, so no path in the code can
 * rewrite what reports were filled against.
 */
class ImmutableVersionException extends AppException
{
    public function __construct()
    {
        parent::__construct(409, 'version_immutable');
    }
}
