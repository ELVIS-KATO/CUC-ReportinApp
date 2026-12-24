<?php

namespace App\Exports;

use DateTimeInterface;
use Maatwebsite\Excel\DefaultValueBinder;
use Override;
use PhpOffice\PhpSpreadsheet\Cell\Cell;
use PhpOffice\PhpSpreadsheet\Cell\DataType;

/**
 * The value binder of every Excel export (config `excel.value_binder.default`, review S3): no cell
 * is ever a formula. Answers, letterhead lines, labels and level names are people's text, so a
 * value such as `=HYPERLINK(...)`, `+1`, `-1` or `@x` is stored as text (with Excel's quote prefix
 * when it starts with a formula sign, so editing the cell does not turn it into one).
 *
 * Numbers stay numbers: PHP integers and floats, and strings that are a plain unsigned decimal the
 * way the exports print a count (`120`, `45.5`; no sign, no leading zero, at most 15 digits, so a
 * phone number like `0772…` keeps its zero). Formatted amounts (`1,250,000`) stay text as before.
 */
final class TextSafeValueBinder extends DefaultValueBinder
{
    private const NUMBER = '/^(0|[1-9]\d{0,14})(\.\d{1,10})?$/';

    private const FORMULA_SIGNS = ['=', '+', '-', '@', "\t", "\r"];

    #[Override]
    public function bindValue(Cell $cell, mixed $value): bool
    {
        if (is_array($value)) {
            $value = json_encode($value);
        }
        if ($value instanceof DateTimeInterface) {
            $value = $value->format('Y-m-d H:i:s');
        }
        if ($value === null) {
            $cell->setValueExplicit(null, DataType::TYPE_NULL);
        } elseif (is_bool($value)) {
            $cell->setValueExplicit($value, DataType::TYPE_BOOL);
        } elseif (is_int($value) || is_float($value)) {
            $cell->setValueExplicit($value, DataType::TYPE_NUMERIC);
        } elseif (is_string($value) && preg_match(self::NUMBER, $value) === 1) {
            $cell->setValueExplicit(str_contains($value, '.') ? (float) $value : (int) $value, DataType::TYPE_NUMERIC);
        } else {
            $text = (string) $value;
            $cell->setValueExplicit($text, DataType::TYPE_STRING);
            if ($text !== '' && in_array($text[0], self::FORMULA_SIGNS, true)) {
                $cell->getStyle()->setQuotePrefix(true);
            }
        }

        return true;
    }
}
