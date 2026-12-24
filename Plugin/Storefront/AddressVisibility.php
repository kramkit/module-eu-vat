<?php

declare(strict_types=1);

namespace KramKit\EuVat\Plugin\Storefront;

use KramKit\EuVat\Model\Config;
use Magento\Customer\Helper\Address;
use Magento\Store\Model\StoreManagerInterface;

class AddressVisibility
{
    public function __construct(
        private Config $config,
        private StoreManagerInterface $stores,
        private CheckoutPage $checkoutPage
    ) {
    }

    public function afterIsVatAttributeVisible(Address $subject, $result): bool
    {
        return $result || (!$this->checkoutPage->managesAddressFields()
            && $this->config->enabled((int)$this->stores->getStore()->getId()));
    }
}
