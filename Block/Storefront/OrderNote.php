<?php

declare(strict_types=1);

namespace KramKit\EuVat\Block\Storefront;

use Magento\Framework\Registry;
use Magento\Framework\View\Element\Template;

class OrderNote extends Template
{
    public function __construct(Template\Context $context, private Registry $registry, array $data = [])
    {
        parent::__construct($context, $data);
    }

    public function note(): string
    {
        $order = $this->registry->registry('current_order');
        $data = json_decode((string)$order?->getData('kramkit_vat_decision'), true);

        return (string)($data['note'] ?? '');
    }
}
