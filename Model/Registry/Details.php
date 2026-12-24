<?php

declare(strict_types=1);

namespace KramKit\EuVat\Model\Registry;

final class Details
{
    /** Return a small, normalized set of optional form values. */
    public static function extract(string $country, array $response, string $mode): array
    {
        if (!in_array($mode, ['ask', 'empty'], true)) {
            return [];
        }
        $norway = $country === 'NO';
        $name = $norway ? self::text($response['navn'] ?? null)
            : (self::text($response['name'] ?? null) ?: self::text($response['traderName'] ?? null));
        $result = ['company' => $name];
        if ($mode === 'ask') {
            if ($norway) {
                $address = $response['forretningsadresse'] ?? [];
                if (is_array($address) && ($address['landkode'] ?? '') === 'NO') {
                    $lines = $address['adresse'] ?? null;
                    $result['street'] = is_array($lines) && count($lines) === 1 ? self::text($lines[0] ?? null) : '';
                    $result['postcode'] = self::text($address['postnummer'] ?? null, 20);
                    $result['city'] = self::text($address['poststed'] ?? null);
                }
            } else {
                $result['street'] = self::text($response['traderStreet'] ?? null);
                $result['postcode'] = self::text($response['traderPostalCode'] ?? null, 20);
                $result['city'] = self::text($response['traderCity'] ?? null);
                if (!$result['street'] && !$result['postcode'] && !$result['city']) {
                    $raw = $response['address'] ?? null;
                    $lines = is_string($raw) ? preg_split('/\R/u', trim($raw), 3) : [];
                    $pattern = match ($country) {
                        'NL' => '[1-9][0-9]{3}\h?[A-Z]{2}',
                        'AT', 'BE' => '[0-9]{4}',
                        'DE', 'FR', 'IT', 'ES' => '[0-9]{5}',
                        default => ''
                    };
                    if ($pattern && count($lines ?: []) === 2
                        && preg_match('/^(' . $pattern . ')\h+(\p{L}[\p{L}\p{M} .\'’()-]*)$/uD', trim($lines[1]), $parts)) {
                        $result['street'] = self::text($lines[0]);
                        $result['postcode'] = $parts[1];
                        $result['city'] = self::text($parts[2]);
                    }
                }
            }
        }

        return array_filter($result, static fn (string $value): bool => $value !== '');
    }

    private static function text(mixed $value, int $max = 128): string
    {
        if (!is_string($value) || strlen($value) > $max * 4 || preg_match('/[\p{C}<>]/u', $value) !== 0) {
            return '';
        }
        $text = trim(preg_replace('/\h+/u', ' ', $value));

        return mb_strlen($text) > $max || !preg_match('/[\p{L}\p{N}]/u', $text)
            || in_array(strtoupper($text), ['N/A', 'UNKNOWN', 'NOT AVAILABLE', 'NULL'], true) ? '' : $text;
    }
}
