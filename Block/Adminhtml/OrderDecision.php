<?php

declare(strict_types=1);

namespace KramKit\EuVat\Block\Adminhtml;

use Magento\Sales\Block\Adminhtml\Order\AbstractOrder;

class OrderDecision extends AbstractOrder
{
    /**
     * Read the decision saved at placement without recalculating historical VAT.
     *
     * @return array|null
     */
    public function decision(): ?array
    {
        $raw = $this->getOrder()->getData('kramkit_vat_decision');
        $data = is_string($raw) ? json_decode($raw, true) : null;
        if (!is_array($data) || !is_bool($data['applied'] ?? null)) {
            return null;
        }

        foreach (['route', 'status', 'address', 'origin', 'destination', 'reason'] as $key) {
            if (!is_string($data[$key] ?? null)) {
                return null;
            }
        }
        if ($data['route'] === '' || $data['status'] === '') {
            return null;
        }
        foreach (['checked_at', 'reference', 'class_name', 'note'] as $key) {
            $data[$key] ??= '';
            if (!is_string($data[$key])) {
                return null;
            }
        }

        return $data;
    }
}
