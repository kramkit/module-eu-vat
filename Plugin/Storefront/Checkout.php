<?php

declare(strict_types=1);

namespace KramKit\EuVat\Plugin\Storefront;

use KramKit\EuVat\Model\Config;
use Magento\Store\Model\StoreManagerInterface;
use Magento\Tax\Model\TaxConfigProvider;

class Checkout
{
    public function __construct(private Config $config, private StoreManagerInterface $stores)
    {
    }

    public function afterGetConfig(TaxConfigProvider $subject, array $result): array
    {
        $id = (int)$this->stores->getStore()->getId();
        if ($this->config->enabled($id) && $this->config->value('general/address', $id) !== 'delivery') {
            $result['reloadOnBillingAddress'] = true;
        }

        return $result;
    }
}
