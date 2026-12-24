<?php

declare(strict_types=1);

namespace KramKit\EuVat\Plugin;

use Magento\Framework\Escaper;
use Magento\Framework\View\Element\AbstractBlock;

class OrderEmail
{
    public function __construct(private Escaper $escaper)
    {
    }

    public function afterToHtml(AbstractBlock $subject, string $result): string
    {
        $order = $subject->getOrder();
        if (!$order || $result === '') {
            return $result;
        }
        $data = json_decode((string)$order->getData('kramkit_vat_decision'), true);

        return empty($data['note']) ? $result : $result . '<p>' . $this->escaper->escapeHtml($data['note']) . '</p>';
    }
}
