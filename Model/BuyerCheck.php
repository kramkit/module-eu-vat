<?php

declare(strict_types=1);

namespace KramKit\EuVat\Model;

use KramKit\EuVat\Model\Registry\Validator;

class BuyerCheck
{
    public function __construct(private Config $config, private Validator $validator, private Throttle $throttle)
    {
    }

    public function check(int $store, mixed $country, mixed $vat, bool $form = false): array
    {
        $list = $this->config->countries('field/visible_countries', $store);
        if (!$this->config->enabled($store) || !$this->config->flag('field/live', $store)) {
            $data = ['status' => 'unavailable'];
        } elseif (!is_string($country) || !preg_match('/^(?:[a-zA-Z]{2})?$/D', $country)
            || !is_string($vat) || strlen($vat) > 64) {
            $data = ['status' => 'malformed'];
        } elseif (!$this->throttle->allow($store)) {
            $data = ['status' => 'limited'];
        } else {
            $code = strtoupper($country ?: substr(trim($vat), 0, 2));
            if ($code === 'XI') {
                $code = 'GB';
            } elseif ($code === 'EL') {
                $code = 'GR';
            }
            $data = $list && !in_array($code, $list, true)
                ? ['status' => 'unsupported']
                : ($form ? $this->validator->forForm($country, $vat, $store) : $this->validator->check($country, $vat, $store));
        }
        $message = match ($data['status']) {
            'valid' => __('Registration confirmed. Tax depends on the delivery route.'),
            'invalid' => __('The registry did not confirm this number. Check it with your company.'),
            'mismatch' => __('The VAT prefix and the selected country differ.'),
            'malformed' => __('Check the letters and digits in the VAT number.'),
            'unsupported' => __('A registry check is unavailable for this country.'),
            'unchecked' => __('Format accepted. Online checks are off.'),
            'empty' => __('Enter a VAT number.'),
            'limited' => __('Too many checks. Please wait a minute and try again.'),
            default => __('The registry is unavailable. Please try again later.')
        };

        $result = [
            'status' => $data['status'], 'message' => (string)$message,
            'country' => $data['country'] ?? '', 'checked_at' => $data['checked_at'] ?? ''
        ];
        if ($form && $data['status'] === 'valid' && !empty($data['suggestion'])) {
            $result['suggestion'] = $data['suggestion'];
        }

        return $result;
    }
}
