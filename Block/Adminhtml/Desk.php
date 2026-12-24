<?php

declare(strict_types=1);

namespace KramKit\EuVat\Block\Adminhtml;

use KramKit\EuVat\Model\Config;
use KramKit\EuVat\Model\Desk as Report;
use Magento\Backend\Block\Template;
use Magento\Framework\AuthorizationInterface;

class Desk extends Template
{
    public function __construct(
        Template\Context $context,
        public readonly Report $report,
        public readonly Config $settings,
        private AuthorizationInterface $permissions,
        public readonly \Magento\Tax\Model\TaxClass\Source\Product $productClasses,
        array $data = []
    ) {
        parent::__construct($context, $data);
    }

    public function storeId(): int
    {
        return $this->report->storeId((int)$this->getRequest()->getParam('store'));
    }

    public function allowed(string $operation): bool
    {
        return $this->permissions->isAllowed('KramKit_EuVat::' . $operation)
            && ($operation !== 'setup' || ($this->permissions->isAllowed('Magento_Tax::manage_tax')
                && $this->permissions->isAllowed('KramKit_EuVat::config')));
    }

    public function link(string $action, array $params = []): string
    {
        return $this->getUrl('kramkitvatadmin/desk/' . $action, $params + ['store' => $this->storeId()]);
    }

    public function describe(string $route): string
    {
        return (string)match ($route) {
            'consumer' => __('EU consumer'),
            'domestic' => __('Domestic business'),
            'union' => __('Cross-border goods'),
            'digital' => __('Cross-border virtual order'),
            'foreign' => __('Outside the EU route'),
            'corridor' => __('Approved three-country goods route'),
            'registered_foreign' => __('Confirmed registration outside the EU route'),
            'invalid' => __('Rejected registration'),
            'outage' => __('Registry outage'),
            'review' => __('Registration needs review'),
            'territory' => __('Special territory'),
            'uk_low' => __('Great Britain · within limit'),
            'uk_high' => __('Great Britain · above limit'),
            'ioss_low' => __('EU import · within limit'),
            'ioss_high' => __('EU import · above limit'),
            default => __('Magento calculation')
        };
    }
}
