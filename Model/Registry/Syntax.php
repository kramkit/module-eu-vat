<?php

declare(strict_types=1);

namespace KramKit\EuVat\Model\Registry;

/** Structural checks only; these do not establish registration. */
class Syntax
{
    // Keep these suffix patterns compatible with both PCRE and ECMAScript.
    public const PATTERNS = [
        'AT' => 'U[0-9]{8}', 'BE' => '[01][0-9]{9}', 'BG' => '[0-9]{9,10}',
        'HR' => '[0-9]{11}', 'CY' => '[0-9]{8}[A-Z]', 'CZ' => '[0-9]{8,10}',
        'DE' => '[0-9]{9}', 'DK' => '[0-9]{8}', 'EE' => '[0-9]{9}',
        'EL' => '[0-9]{9}', 'ES' => '[A-Z0-9][0-9]{7}[A-Z0-9]', 'FI' => '[0-9]{8}',
        'FR' => '[A-Z0-9]{2}[0-9]{9}', 'HU' => '[0-9]{8}', 'IE' => '[0-9][A-Z0-9+*][0-9]{5}[A-Z]{1,2}',
        'IT' => '[0-9]{11}', 'LT' => '(?:[0-9]{9}|[0-9]{12})', 'LU' => '[0-9]{8}',
        'LV' => '[0-9]{11}', 'MT' => '[0-9]{8}', 'NL' => '[0-9]{9}B[0-9]{2}',
        'PL' => '[0-9]{10}', 'PT' => '[0-9]{9}', 'RO' => '[0-9]{2,10}',
        'SE' => '[0-9]{12}', 'SI' => '[0-9]{8}', 'SK' => '[0-9]{10}',
        'XI' => '(?:[0-9]{9}|[0-9]{12}|GD[0-9]{3}|HA[0-9]{3})', 'NO' => '[0-9]{9}MVA'
    ];

    public function parse(string $country, string $vat): array
    {
        $country = strtoupper(trim($country));
        $country = $country === 'GR' ? 'EL' : $country;
        $vat = strtoupper(preg_replace('/[\s.\-]/u', '', trim($vat)) ?? '');
        if ($vat === '') {
            return ['status' => 'empty', 'country' => $country === 'EL' ? 'GR' : $country, 'number' => ''];
        }
        $prefix = substr($vat, 0, 2);
        $prefix = $prefix === 'GR' ? 'EL' : $prefix;
        if (isset(self::PATTERNS[$prefix])) {
            if ($country !== '' && $country !== $prefix) {
                return ['status' => 'mismatch', 'country' => $country === 'EL' ? 'GR' : $country, 'number' => $prefix . substr($vat, 2)];
            }
            $country = $prefix;
            $vat = substr($vat, 2);
        }
        $iso = $country === 'EL' ? 'GR' : $country;
        if (!isset(self::PATTERNS[$country])) {
            return ['status' => 'unsupported', 'country' => $iso, 'number' => $vat];
        }

        return ['status' => preg_match('/\A' . self::PATTERNS[$country] . '\z/D', $vat) === 1 ? 'ready' : 'malformed', 'country' => $iso, 'number' => $country . $vat];
    }
}
