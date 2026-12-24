<?php

declare(strict_types=1);

namespace KramKit\EuVat\Plugin\Storefront;

use KramKit\EuVat\Model\Config;
use Magento\Store\Model\StoreManagerInterface;

class HyvaVatField
{
    public function __construct(private Config $config, private StoreManagerInterface $stores)
    {
    }

    public function afterCanRender($subject, bool $result): bool
    {
        return $result || ($subject->isVisible() && $this->config->enabled((int) $this->stores->getStore()->getId()));
    }
}
