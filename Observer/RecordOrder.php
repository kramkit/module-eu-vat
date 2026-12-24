<?php

declare(strict_types=1);

namespace KramKit\EuVat\Observer;

use KramKit\EuVat\Model\Config;
use KramKit\EuVat\Model\Policy\QuoteDecision;
use Magento\Framework\Event\Observer;
use Magento\Framework\Event\ObserverInterface;
use Magento\Framework\Exception\LocalizedException;

class RecordOrder implements ObserverInterface
{
    public function __construct(private Config $config, private QuoteDecision $decision)
    {
    }

    public function execute(Observer $observer): void
    {
        $quote = $observer->getEvent()->getQuote();
        $order = $observer->getEvent()->getOrder();
        $store = (int)$quote->getStoreId();
        if (!$this->config->enabled($store)) {
            return;
        }
        $address = $observer->getEvent()->getAddress()
            ?: ($quote->isVirtual() ? $quote->getBillingAddress() : $quote->getShippingAddress());
        $data = $this->decision->resolve($quote, $address, true);
        $class = $address->getData('kramkit_calculated_class');
        if ($this->config->flag('general/apply', $store)
            && (int)$class !== ($data['applied'] ? $data['class'] : 0)) {
            throw new LocalizedException(__('The tax treatment changed. Refresh your cart and review the new total.'));
        }
        $data['recorded_at'] = gmdate('Y-m-d H:i:s');
        if ($data['applied'] && in_array($data['route'], ['union', 'digital'], true)
            && abs((float)$order->getTaxAmount()) < 0.005) {
            $data['note'] = mb_substr(strip_tags($this->config->value('general/note', $store)), 0, 240);
        }
        $order->setData('kramkit_vat_decision', json_encode($data, JSON_THROW_ON_ERROR | JSON_INVALID_UTF8_SUBSTITUTE));
    }
}
