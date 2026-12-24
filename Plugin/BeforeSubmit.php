<?php

declare(strict_types=1);

namespace KramKit\EuVat\Plugin;

use KramKit\EuVat\Model\Config;
use KramKit\EuVat\Model\Policy\QuoteDecision;
use Magento\Framework\Exception\LocalizedException;
use Magento\Quote\Model\Quote;
use Magento\Quote\Model\QuoteManagement;

class BeforeSubmit
{
    public function __construct(private Config $config, private QuoteDecision $decision)
    {
    }

    public function beforeSubmit(QuoteManagement $subject, Quote $quote, $orderData = []): void
    {
        $store = (int)$quote->getStoreId();
        if (!$this->config->enabled($store) || !$quote->getItemsCount()) {
            return;
        }
        $this->decision->resolve($quote, null, true);
        if ($this->config->flag('general/apply', $store)) {
            $before = (float)$quote->getGrandTotal();
            $quote->setTotalsCollectedFlag(false)->collectTotals();
            if (abs($before - (float)$quote->getGrandTotal()) >= 0.005) {
                throw new LocalizedException(__('The order total has changed. Review the updated taxes and confirm your order again.'));
            }
        }
    }
}
