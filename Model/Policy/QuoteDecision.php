<?php

declare(strict_types=1);

namespace KramKit\EuVat\Model\Policy;

use KramKit\EuVat\Model\Config;
use KramKit\EuVat\Model\Registry\Validator;
use Magento\Framework\Exception\LocalizedException;
use Magento\Quote\Model\Quote;
use Magento\Quote\Model\Quote\Address;
use Magento\Tax\Model\Config as TaxConfig;

class QuoteDecision
{
    private \WeakMap $checks;

    public function __construct(
        private Config $config,
        private Validator $registry,
        private Routes $routes,
        private Decision $decision,
        private TaxConfig $tax,
        private \KramKit\EuVat\Model\Registry\Syntax $syntax
    ) {
        $this->checks = new \WeakMap();
    }

    public function resolve(Quote $quote, ?Address $delivery = null, bool $enforce = false): array
    {
        $store = (int)$quote->getStoreId();
        $billing = $quote->getBillingAddress();
        $virtual = (bool)$quote->isVirtual()
            || ($quote->getIsMultiShipping() && $delivery && $delivery->getAddressType() === 'billing');
        $delivery = $virtual ? $billing : ($delivery ?? $quote->getShippingAddress());
        $mode = $this->config->value('general/address', $store);
        $useBilling = $virtual || $mode === 'billing' || ($mode === 'prefer' && trim((string)$billing->getVatId()) !== '');
        $selected = $useBilling ? $billing : $delivery;
        $country = $this->routes->area((string)$selected->getCountryId(), (string)$selected->getPostcode(), $virtual);
        $vat = trim((string)$selected->getVatId());
        $eligible = false;
        if ($vat !== '' || $enforce) {
            $visible = $this->config->countries('field/visible_countries', $store);
            $eligible = $this->routes->eligible($country, $this->config->flag('validation/norway', $store))
                && (!$visible || in_array($selected->getCountryId(), $visible, true));
        }
        $check = ['status' => $vat === '' ? 'empty' : 'unsupported'];
        if ($eligible && $vat !== '') {
            $key = hash('sha256', $store . '|' . $country . '|' . $vat);
            $last = $this->checks[$selected] ?? null;
            if ($last && $last['key'] === $key && time() - $last['time'] <= 20) {
                $check = $last['value'];
            } else {
                $check = $this->registry->check($country, $vat, $store);
                $this->checks[$selected] = ['key' => $key, 'time' => time(), 'value' => $check];
            }
        } else {
            unset($this->checks[$selected]);
        }
        if (!$virtual && $vat !== '' && $this->config->flag('field/consistency', $store)) {
            $other = $useBilling ? $delivery : $billing;
            $second = trim((string)$other->getVatId());
            if ($second !== '') {
                $otherArea = $this->routes->area((string)$other->getCountryId(), (string)$other->getPostcode(), false);
                $first = $this->syntax->parse($country, $vat);
                $next = $this->syntax->parse($otherArea, $second);
                if ($first['status'] !== 'ready' || $next['status'] !== 'ready' || $first['number'] !== $next['number']) {
                    $check = ['status' => 'mismatch', 'reason' => 'conflicting_addresses'];
                    if ($enforce) {
                        throw new LocalizedException(__('Use the same registration on both addresses or clear the second VAT number.'));
                    }
                }
            }
        }
        if ($enforce && $eligible) {
            $this->enforce($check['status'], trim((string)$selected->getCompany()) !== '', $store);
        }
        $amounts = $virtual || $vat !== '' ? [] : $this->consignment($quote, $delivery, $store);
        $amounts['native_group'] = in_array(
            (string)(int)$quote->getCustomerGroupId(),
            $this->config->countries('limits/native_groups', $store),
            true
        );
        $result = $this->decision->decide(
            $store,
            (string)$delivery->getCountryId(),
            (string)$delivery->getPostcode(),
            $country,
            $check['status'],
            $virtual,
            $amounts
        );

        return $result + [
            'address' => $useBilling ? 'billing' : 'delivery',
            'checked_at' => $check['checked_at'] ?? '',
            'reference' => $check['reference'] ?? '',
            'cached' => $check['cached'] ?? false,
            'source' => $check['reason'] ?? $check['status']
        ];
    }

    private function enforce(string $status, bool $company, int $store): void
    {
        $rule = $this->config->value('field/requirement', $store);
        if ($status === 'empty') {
            if ($rule === 'required' || ($company && $rule === 'company')) {
                throw new LocalizedException(__('Enter a VAT number for this address before placing your order.'));
            }

            return;
        }
        $mode = $this->config->value('field/enforcement', $store);
        if ($mode !== 'allow' && in_array($status, ['invalid', 'mismatch', 'malformed'], true)) {
            throw new LocalizedException(__('Check the VAT number and country before placing your order.'));
        }
        if ($mode === 'strict' && $status !== 'valid') {
            throw new LocalizedException(__('We could not confirm the VAT registration. Please try again later.'));
        }
    }

    private function consignment(Quote $quote, Address $delivery, int $store): array
    {
        $scheme = $delivery->getCountryId() === 'GB' ? 'uk' : 'ioss';
        if (!$this->config->flag('limits/' . $scheme, $store) || $quote->getIsMultiShipping()
            || $this->tax->priceIncludesTax($store)) {
            return [];
        }
        $exclude = $this->config->countries('limits/exclude', $store);
        $value = 0.0;
        $items = $quote->getAllVisibleItems();
        foreach ($items as $item) {
            if ($item->getIsVirtual() || $item->getHasChildren() || $item->getBaseRowTotal() === null
                || in_array((string)$item->getProduct()->getTaxClassId(), $exclude, true)) {
                return [];
            }
            $net = \KramKit\EuVat\Model\Pricing\NetValue::afterDiscount($item);
            if ($net === null) {
                return [];
            }
            $value += $net;
        }
        if (!$items) {
            return [];
        }
        $currency = $scheme === 'uk' ? 'GBP' : 'EUR';
        $base = $quote->getStore()->getBaseCurrency();
        $rate = $base->getCode() === $currency ? 1.0 : (float)$base->getRate($currency);

        return $rate > 0 ? [$scheme . '_amount' => $value * $rate] : [];
    }
}
