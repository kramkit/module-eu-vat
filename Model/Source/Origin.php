<?php

declare(strict_types=1);

namespace KramKit\EuVat\Model\Source;

use Magento\Directory\Model\ResourceModel\Country\CollectionFactory;
use Magento\Framework\Data\OptionSourceInterface;

class Origin implements OptionSourceInterface
{
    public function __construct(private CollectionFactory $countries)
    {
    }

    public function toOptionArray(): array
    {
        return $this->countries->create()->load()->toOptionArray((string)__('Use shipping origin'));
    }
}
