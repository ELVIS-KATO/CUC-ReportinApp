<?php

use App\Exports\TextSafeValueBinder;

/*
 * Only the keys this application changes; the package's own config/excel.php supplies the rest
 * (Laravel merges the top-level keys).
 */
return [
    /*
     * Every Excel export writes text as text and never creates a formula from a value (review S3,
     * formula injection): see App\Exports\TextSafeValueBinder.
     */
    'value_binder' => [
        'default' => TextSafeValueBinder::class,
    ],
];
