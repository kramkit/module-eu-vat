<?php

declare(strict_types=1);

namespace KramKit\EuVat\Plugin\Storefront;

use Magento\Framework\App\Request\Http;

class CheckoutPage
{
    private const MANAGED_MODULES = [
        'Amasty_Checkout', 'Amasty_CheckoutCore', 'Aheadworks_OneStepCheckout',
        'Mageplaza_Osc', 'Bss_OneStepCheckout', 'Swissup_Firecheckout'
    ];

    private const MANAGED_ACTIONS = ['amasty_checkout_index_index', 'firecheckout_index_index'];

    public function __construct(private Http $request)
    {
    }

    public function managesAddressFields(): bool
    {
        return in_array($this->request->getControllerModule(), self::MANAGED_MODULES, true)
            || in_array($this->request->getFullActionName(), self::MANAGED_ACTIONS, true);
    }

    public function hasManagedComponents(mixed $node): bool
    {
        if (!is_array($node) && !$node instanceof \stdClass) {
            return false;
        }
        foreach ($node as $key => $value) {
            if ($key === 'component' && is_string($value)
                && in_array(strstr($value, '/', true), self::MANAGED_MODULES, true)) {
                return true;
            }
            // Provider dictionaries contain country and region options, not UI components.
            if ($key !== 'dictionaries' && (is_array($value) || $value instanceof \stdClass)
                && $this->hasManagedComponents($value)) {
                return true;
            }
        }

        return false;
    }
}
