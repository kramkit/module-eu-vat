<?php

declare(strict_types=1);

namespace KramKit\EuVat\Model\Source;

use Magento\Framework\Data\OptionSourceInterface;

class Address implements OptionSourceInterface
{
    public function toOptionArray(): array
    {
        return [
            ['value' => 'delivery', 'label' => __('Delivery for goods, billing for virtual orders')],
            ['value' => 'billing', 'label' => __('Billing address')],
            ['value' => 'prefer', 'label' => __('Use billing when it has a VAT number, otherwise delivery')]
        ];
    }
}
