<?php

declare(strict_types=1);

namespace KramKit\EuVat\Model;

final class RateBook
{
    /** Editable starting points from Your Europe, page reviewed 2026-07-13. */
    public const STANDARD = [
        'AT' => 20, 'BE' => 21, 'BG' => 20, 'CY' => 19, 'CZ' => 21, 'DE' => 19,
        'DK' => 25, 'EE' => 24, 'GR' => 24, 'ES' => 21, 'FI' => 25.5, 'FR' => 20,
        'HR' => 25, 'HU' => 27, 'IE' => 23, 'IT' => 22, 'LT' => 21, 'LU' => 17,
        'LV' => 21, 'MT' => 18, 'NL' => 21, 'PL' => 23, 'PT' => 23, 'RO' => 21,
        'SE' => 25, 'SI' => 22, 'SK' => 23
    ];

    public static function selection(array $input): array
    {
        $rows = [];
        foreach (self::STANDARD as $country => $default) {
            $row = $input[$country] ?? [];
            if (!is_array($row) || ($row['include'] ?? null) !== '1') {
                continue;
            }
            foreach (['standard', 'reduced'] as $type) {
                if (!is_string($row[$type] ?? null) || strlen($row[$type]) > 12) {
                    throw new \InvalidArgumentException('Incomplete rate entry.');
                }
                $rows[$country][$type] = trim($row[$type]);
            }
            if ($rows[$country]['reduced'] === '') {
                $rows[$country]['reduced'] = $rows[$country]['standard'];
            }
        }

        return $rows;
    }
}
