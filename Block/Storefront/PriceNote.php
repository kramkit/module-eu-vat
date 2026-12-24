<?php

declare(strict_types=1);

namespace KramKit\EuVat\Block\Storefront;

use KramKit\EuVat\Model\Config;
use Magento\Framework\View\Element\Template;
use Magento\Tax\Model\Config as Tax;

class PriceNote extends Template
{
    public function __construct(Template\Context $context, private Config $settings, private Tax $tax, array $data = [])
    {
        parent::__construct($context, $data);
    }

    public function note(): string
    {
        $store = (int)$this->_storeManager->getStore()->getId();
        if (!$this->settings->enabled($store) || !$this->settings->flag('pricing/product_note', $store)) {
            return '';
        }

        return (string)match ((int)$this->tax->getPriceDisplayType($store)) {
            1 => __('Price excludes VAT. Enter your address at checkout to calculate tax.'),
            2 => __('Price includes VAT. The final amount depends on your checkout address.'),
            default => __('Prices are shown with and without VAT. Confirm your address at checkout.')
        };
    }
}
