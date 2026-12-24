<?php

declare(strict_types=1);

namespace KramKit\EuVat\Plugin;

use KramKit\EuVat\Model\Config;
use KramKit\EuVat\Model\Policy\QuoteDecision;
use Magento\Quote\Model\Quote;
use Magento\Quote\Model\Quote\Address;
use Magento\Quote\Model\Quote\TotalsCollector;

/** Restrict changes to the address currently being priced, including multi-shipping. */
class QuoteTax
{
    private array $active = [];

    public function __construct(private Config $config, private QuoteDecision $decisions)
    {
    }

    public function aroundCollectAddressTotals(
        TotalsCollector $subject,
        callable $proceed,
        Quote $quote,
        Address $address
    ) {
        $store = (int)$quote->getStoreId();
        if (!$this->config->enabled($store) || !$this->config->flag('general/apply', $store)) {
            return $proceed($quote, $address);
        }
        $address->unsetData('kramkit_vat_net');
        // A checkout can read the class many times during one totals pass.
        // Import thresholds depend on changing product and discount amounts.
        $reuse = !$this->config->flag('limits/uk', $store) && !$this->config->flag('limits/ioss', $store);
        $this->active[] = ['quote' => $quote, 'address' => $address, 'reuse' => $reuse, 'key' => null];

        try {
            return $proceed($quote, $address);
        } finally {
            array_pop($this->active);
        }
    }

    public function afterGetCustomerTaxClassId(Quote $subject, $result)
    {
        if (!$this->active) {
            return $result;
        }
        $frame = &$this->active[array_key_last($this->active)];
        ['quote' => $quote, 'address' => $address, 'reuse' => $reuse] = $frame;
        if ($quote !== $subject) {
            return $result;
        }
        $virtual = (bool)$quote->isVirtual();
        if (!$virtual && $address->getAddressType() === 'billing') {
            return $result;
        }
        $key = null;
        if ($reuse && (string)$address->getVatId() === '') {
            $billing = $quote->getBillingAddress();
            if ((string)$billing->getVatId() === '') {
                $key = [
                    $quote->getStoreId(), $quote->getCustomerGroupId(), $virtual, $quote->getIsMultiShipping(),
                    $address->getAddressType(), $address->getCountryId(), $address->getPostcode(),
                    $billing->getCountryId(), $billing->getPostcode()
                ];
            }
        }
        if ($key !== null && $key === $frame['key']) {
            $decision = $frame['decision'];
        } else {
            $frame['key'] = null;
            $decision = $this->decisions->resolve($quote, $address);
            if ($key !== null) {
                $frame['key'] = $key;
                $frame['decision'] = $decision;
            }
        }
        $address->setData('kramkit_vat_net', $decision['applied'] && in_array($decision['route'], ['union', 'digital'], true));
        $address->setData('kramkit_calculated_class', $decision['applied'] ? $decision['class'] : 0);

        return $decision['applied'] ? $decision['class'] : $result;
    }

    public function afterCrossBorderTradeEnabled(\Magento\Tax\Model\Config $subject, $result, $store = null)
    {
        if (!$result || !$this->active) {
            return $result;
        }
        ['quote' => $quote, 'address' => $address] = end($this->active);

        return $address->getData('kramkit_vat_net') && $this->config->flag('pricing/net_business', (int)$quote->getStoreId())
            ? false : $result;
    }
}
