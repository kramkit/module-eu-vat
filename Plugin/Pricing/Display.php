<?php

declare(strict_types=1);

namespace KramKit\EuVat\Plugin\Pricing;

use KramKit\EuVat\Model\Pricing\DisplayMode;
use Magento\Tax\Model\Config;

class Display
{
    public function __construct(private DisplayMode $mode)
    {
    }

    public function afterGetPriceDisplayType(Config $subject, $result, $store = null)
    {
        return $this->mode->resolve($store, 'catalog') ?? $result;
    }

    public function afterGetShippingPriceDisplayType(Config $subject, $result, $store = null)
    {
        return $this->mode->resolve($store, 'shipping') ?? $result;
    }

    public function afterDisplayCartPricesInclTax(Config $subject, $result, $store = null)
    {
        $mode = $this->mode->resolve($store, 'cart');

        return $mode === null ? $result : $mode === 2;
    }

    public function afterDisplayCartPricesExclTax(Config $subject, $result, $store = null)
    {
        $mode = $this->mode->resolve($store, 'cart');

        return $mode === null ? $result : $mode === 1;
    }

    public function afterDisplayCartPricesBoth(Config $subject, $result, $store = null)
    {
        $mode = $this->mode->resolve($store, 'cart');

        return $mode === null ? $result : $mode === 3;
    }

    public function afterDisplayCartSubtotalInclTax(Config $subject, $result, $store = null)
    {
        $mode = $this->mode->resolve($store, 'subtotal');

        return $mode === null ? $result : $mode === 2;
    }

    public function afterDisplayCartSubtotalExclTax(Config $subject, $result, $store = null)
    {
        $mode = $this->mode->resolve($store, 'subtotal');

        return $mode === null ? $result : $mode === 1;
    }

    public function afterDisplayCartSubtotalBoth(Config $subject, $result, $store = null)
    {
        $mode = $this->mode->resolve($store, 'subtotal');

        return $mode === null ? $result : $mode === 3;
    }

    public function afterDisplayCartShippingInclTax(Config $subject, $result, $store = null)
    {
        $mode = $this->mode->resolve($store, 'shipping');

        return $mode === null ? $result : $mode === 2;
    }

    public function afterDisplayCartShippingExclTax(Config $subject, $result, $store = null)
    {
        $mode = $this->mode->resolve($store, 'shipping');

        return $mode === null ? $result : $mode === 1;
    }

    public function afterDisplayCartShippingBoth(Config $subject, $result, $store = null)
    {
        $mode = $this->mode->resolve($store, 'shipping');

        return $mode === null ? $result : $mode === 3;
    }
}
