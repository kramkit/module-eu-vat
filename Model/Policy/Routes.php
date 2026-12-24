<?php

declare(strict_types=1);

namespace KramKit\EuVat\Model\Policy;

/** Classify the transaction before looking up any Magento identifiers. */
class Routes
{
    private const EU = [
        'AT','BE','BG','HR','CY','CZ','DK','EE','FI','FR','DE','GR','HU','IE',
        'IT','LV','LT','LU','MT','NL','PL','PT','RO','SK','SI','ES','SE'
    ];

    public function eligible(string $country, bool $norway): bool
    {
        return in_array($country, self::EU, true) || $country === 'XI' || ($norway && $country === 'NO');
    }

    public function area(string $country, string $postcode, bool $virtual): string
    {
        $country = strtoupper(trim($country));
        if ($country === 'GB' && !$virtual && preg_match('/^BT[0-9]/i', trim($postcode))) {
            return 'XI';
        }

        return $country === 'EL' ? 'GR' : $country;
    }

    public function classify(
        string $origin,
        string $destination,
        string $postcode,
        string $country,
        string $status,
        bool $virtual,
        array $options = []
    ): array {
        $to = $this->area($destination, $postcode, $virtual);
        $from = $this->area($origin, '', $virtual);
        $in = $this->eligible($to, false);
        $out = $this->eligible($from, false);
        $postcode = preg_replace('/[^A-Z0-9]/', '', strtoupper($postcode));
        if (!preg_match('/^[A-Z]{2}$/D', $from) || !preg_match('/^[A-Z]{2}$/D', $to)) {
            return $this->route('native', 'missing_country');
        }
        if (!empty($options['native_group'])) {
            return $this->route('native', 'protected_group');
        }
        $region = $this->territory($to, $postcode, $options['regions'] ?? '');
        if ($region !== null) {
            return $region;
        }
        if ($status !== 'empty' && $status !== 'valid') {
            $route = match (true) {
                !empty($options['invalid']) && in_array($status, ['invalid', 'malformed', 'mismatch'], true) => 'invalid',
                !empty($options['outage']) && $status === 'unavailable' => 'outage',
                default => 'review'
            };

            return $this->route($route, 'registration_' . $status);
        }
        if ($status === 'valid' && $country !== $to) {
            $corridors = preg_split('/[\r\n,]+/', strtoupper($options['corridors'] ?? ''), -1, PREG_SPLIT_NO_EMPTY);
            if (!$virtual && count(array_unique([$from, $country, $to])) === 3
                && !array_diff([$from, $country, $to], self::EU)
                && in_array("$from>$country>$to", array_map('trim', $corridors), true)) {
                return $this->route('corridor', 'approved_delivery_route');
            }

            return $this->route('review', 'different_destination');
        }
        if ($status === 'valid' && !$this->eligible($country, true)) {
            return $this->route('review', 'unsupported_registration');
        }
        if ($from === $to && $status === 'valid') {
            return $this->route('domestic', 'same_country');
        }
        if ($out && $in && $status === 'valid') {
            if ($virtual && ($to === 'XI' || $from === 'XI')) {
                return $this->route('review', 'goods_only');
            }

            return $this->route($virtual ? 'digital' : 'union', 'confirmed_route');
        }
        if (!$virtual && $status === 'empty') {
            $scheme = match (true) {
                $from !== 'GB' && $to === 'GB' && !empty($options['uk']) => 'uk',
                !$out && $in && $to !== 'XI' && !empty($options['ioss']) => 'ioss',
                default => null
            };
            if ($scheme) {
                $amount = $options[$scheme . '_amount'] ?? null;
                $limit = (float)($options[$scheme . '_limit'] ?? 0);
                if (!is_numeric($amount) || !is_finite((float)$amount) || $amount < 0 || $limit <= 0
                    || ($to === 'GB' && $postcode === '')) {
                    return $this->route('native', 'consignment_unknown');
                }
                $low = round((float)$amount, 2) <= round($limit, 2);

                return $this->route($scheme . ($low ? '_low' : '_high'), 'consignment_value')
                    + ['amount' => round((float)$amount, 2), 'currency' => $scheme === 'uk' ? 'GBP' : 'EUR', 'limit' => $limit];
            }
        }

        if ($status === 'valid' && !empty($options['registered_foreign'])) {
            return $this->route('registered_foreign', 'confirmed_outside_union');
        }

        return $in && $out
            ? $this->route('consumer', 'no_registration')
            : $this->route('foreign', 'outside_union');
    }

    private function territory(string $country, string $postcode, string $rules): ?array
    {
        $included = false;
        $excluded = false;
        $needsPostcode = false;
        foreach (preg_split('/[\r\n,]+/', strtoupper($rules), -1, PREG_SPLIT_NO_EMPTY) as $entry) {
            if (!preg_match('/^(!?)([A-Z]{2})(?::(=?)([A-Z0-9]+)(?:-([0-9]+))?)?$/D', trim($entry), $parts)) {
                return $this->route('native', 'invalid_postcode_rule');
            }
            if ($parts[2] !== $country) {
                continue;
            }
            $start = $parts[4] ?? '';
            $exact = ($parts[3] ?? '') === '=';
            if (isset($parts[5])) {
                $end = $parts[5];
                if ($exact || !ctype_digit($start) || strlen($start) !== strlen($end) || strcmp($start, $end) > 0) {
                    return $this->route('native', 'invalid_postcode_rule');
                }
                $match = ctype_digit($postcode) && strlen($postcode) === strlen($start)
                    && strcmp($postcode, $start) >= 0 && strcmp($postcode, $end) <= 0;
            } else {
                $match = $exact ? $postcode === $start : str_starts_with($postcode, $start);
            }
            if ($start !== '' && $postcode === '') {
                $needsPostcode = true;
            }
            if ($match) {
                if ($parts[1] === '!') {
                    $excluded = true;
                } else {
                    $included = true;
                }
            }
        }
        if ($needsPostcode) {
            return $this->route('native', 'missing_postcode');
        }

        return $included && !$excluded ? $this->route('territory', 'postcode_rule') : null;
    }

    private function route(string $route, string $reason): array
    {
        return ['route' => $route, 'reason' => $reason];
    }
}
