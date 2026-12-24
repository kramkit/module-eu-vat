<?php

declare(strict_types=1);

namespace KramKit\EuVat\Model\Source;

use Magento\Framework\Data\OptionSourceInterface;

class FillMode implements OptionSourceInterface
{
    public function toOptionArray(): array
    {
        return [
            ['value' => 'off', 'label' => __('No registered details')],
            ['value' => 'ask', 'label' => __('Let the buyer preview and select empty fields')],
            ['value' => 'empty', 'label' => __('Fill an empty company name only')]
        ];
    }
}
