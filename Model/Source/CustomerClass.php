<?php

declare(strict_types=1);

namespace KramKit\EuVat\Model\Source;

use Magento\Framework\Data\OptionSourceInterface;
use Magento\Tax\Model\TaxClass\Source\Customer;

class CustomerClass implements OptionSourceInterface
{
    public function __construct(private Customer $source)
    {
    }

    public function toOptionArray(): array
    {
        return array_merge([['value' => 0, 'label' => __('Use the Magento group class')]], $this->source->getAllOptions());
    }
}
