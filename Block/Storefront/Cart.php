<?php

declare(strict_types=1);

namespace KramKit\EuVat\Block\Storefront;

use KramKit\EuVat\Model\Config;
use Magento\Directory\Model\ResourceModel\Country\CollectionFactory;
use Magento\Framework\View\Element\Template;
use Magento\Framework\Data\Form\FormKey;

class Cart extends Template
{
    public function __construct(
        Template\Context $context,
        private Config $config,
        private CollectionFactory $countries,
        private FormKey $formKey,
        array $data = []
    ) {
        parent::__construct($context, $data);
    }

    public function isEnabled(): bool
    {
        return $this->config->enabled((int) $this->_storeManager->getStore()->getId());
    }

    public function getCountries(): array
    {
        return $this->countries->create()->loadByStore()->toOptionArray(false);
    }

    public function getFormKeyValue(): string
    {
        return $this->formKey->getFormKey();
    }
}
