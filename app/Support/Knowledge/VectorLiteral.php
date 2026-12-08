<?php

declare(strict_types=1);

namespace App\Support\Knowledge;

/** تبدیل آرایه‌ی اعشاری به literal مورد قبول pgvector: `[0.1,0.2,...]` */
final class VectorLiteral
{
    /** @param  list<float|int>  $vector */
    public static function from(array $vector): string
    {
        $parts = array_map(function (float|int $value): string {
            $text = rtrim(rtrim(number_format((float) $value, 8, '.', ''), '0'), '.');

            return $text === '' || $text === '-' ? '0' : $text;
        }, $vector);

        return '[' . implode(',', $parts) . ']';
    }
}
