<?php

declare(strict_types=1);

namespace KramKit\EuVat\Model\Alerts;

final class Outcomes
{
    public static function reasons(bool $includeInvalid): array
    {
        $technical = ['unavailable', 'unchecked'];
        return $includeInvalid ? array_merge($technical, ['invalid', 'mismatch', 'malformed']) : $technical;
    }

    public static function label(string $reason): string
    {
        return (string)match ($reason) {
            'unavailable' => __('Registry unavailable'),
            'unchecked' => __('Online check disabled'),
            'invalid' => __('Registration not confirmed'),
            'mismatch' => __('Conflicting VAT details'),
            'malformed' => __('Incorrect VAT format'),
            default => __('Review required')
        };
    }
}
