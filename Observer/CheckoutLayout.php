<?php

declare(strict_types=1);

namespace KramKit\EuVat\Observer;

use KramKit\EuVat\Model\Config;
use KramKit\EuVat\Plugin\Storefront\CheckoutPage;
use Magento\Framework\Event\Observer;
use Magento\Framework\Event\ObserverInterface;
use Magento\Store\Model\StoreManagerInterface;

class CheckoutLayout implements ObserverInterface
{
    private const ACTIONS = [
        'onestepcheckout_index_index', 'onestepcheckout_index_checkout', 'firecheckout_index_index',
        'amasty_checkout_index_index', 'osc_index_index', 'checkout_onepage_index',
        'checkout_multishipping_addresses', 'multishipping_checkout_addressnewshipping',
        'multishipping_checkout_addresseditshipping', 'multishipping_checkout_addresseditbilling'
    ];

    public function __construct(
        private Config $config,
        private StoreManagerInterface $stores,
        private CheckoutPage $checkoutPage
    ) {
    }

    public function execute(Observer $observer): void
    {
        $id = (int)$this->stores->getStore()->getId();
        if (!$this->config->enabled($id) || !$this->config->flag('field/live', $id)) {
            return;
        }
        $action = strtolower((string)$observer->getEvent()->getFullActionName());
        $additional = preg_split('/[\s,]+/', strtolower($this->config->value('field/extra_handles', $id)));
        // A rewritten checkout entry can keep its vendor controller under another route.
        $commercialEntry = str_ends_with($action, '_index_index') && $this->checkoutPage->managesAddressFields();
        if (preg_match('/^[a-z0-9_]+_[a-z0-9]+_[a-z0-9]+$/D', $action)
            && ($commercialEntry || in_array($action, self::ACTIONS, true) || in_array($action, $additional, true))) {
            $observer->getEvent()->getLayout()->getUpdate()->addHandle('kramkit_euvat_assistant');
        }
    }
}
