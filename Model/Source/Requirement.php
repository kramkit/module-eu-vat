<?php

declare(strict_types=1);

namespace KramKit\EuVat\Model\Source;

use Magento\Framework\Data\OptionSourceInterface;

class Requirement implements OptionSourceInterface
{
    public function toOptionArray(): array
    {
        return [
            ['value' => 'optional', 'label' => __('Optional')],
            ['value' => 'company', 'label' => __('Required when company is filled in')],
            ['value' => 'required', 'label' => __('Required for every eligible address')]
        ];
    }
}
