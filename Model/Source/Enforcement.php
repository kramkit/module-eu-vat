<?php

declare(strict_types=1);

namespace KramKit\EuVat\Model\Source;

use Magento\Framework\Data\OptionSourceInterface;

class Enforcement implements OptionSourceInterface
{
    public function toOptionArray(): array
    {
        return [
            ['value' => 'allow', 'label' => __('Continue with fallback tax')],
            ['value' => 'reject', 'label' => __('Reject invalid numbers, allow outages')],
            ['value' => 'strict', 'label' => __('Require confirmation for submitted numbers')]
        ];
    }
}
