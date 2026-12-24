<?php

declare(strict_types=1);

namespace KramKit\EuVat\Model\Source;

use Magento\Framework\Data\OptionSourceInterface;

class Shipping implements OptionSourceInterface
{
    public function toOptionArray(): array
    {
        return [
            ['value' => 'native', 'label' => __('Use the Magento shipping class')],
            ['value' => 'all', 'label' => __('Reduced only when every item qualifies')],
            ['value' => 'majority', 'label' => __('Use the largest net merchandise share')],
            ['value' => 'highest', 'label' => __('Use the highest destination tax rate')],
            ['value' => 'quantity', 'label' => __('Use the largest item quantity')],
            ['value' => 'proportional', 'label' => __('Split the charge by net merchandise share')]
        ];
    }
}
