<?php

declare(strict_types=1);

namespace KramKit\EuVat\Observer;

use KramKit\EuVat\Model\Alerts\Outcomes;
use KramKit\EuVat\Model\Config;
use Magento\Framework\App\ResourceConnection;
use Magento\Framework\Event\Observer;
use Magento\Framework\Event\ObserverInterface;
use Psr\Log\LoggerInterface;

class QueueAlert implements ObserverInterface
{
    public function __construct(
        private ResourceConnection $resource,
        private Config $config,
        private LoggerInterface $logger
    ) {
    }

    public function execute(Observer $observer): void
    {
        $order = $observer->getEvent()->getOrder();
        if (!$order || !$order->getId() || $order->getOrigData('entity_id')) {
            return;
        }
        $store = (int)$order->getStoreId();
        $evidence = $order->getData('kramkit_vat_decision');
        if (!$store || !$evidence || !$this->config->enabled($store) || !$this->config->flag('alerts/enabled', $store)) {
            return;
        }

        try {
            $reason = json_decode($evidence, true, 16, JSON_THROW_ON_ERROR)['status'] ?? '';
            if (!in_array($reason, Outcomes::reasons($this->config->flag('alerts/include_invalid', $store)), true)) {
                return;
            }
            // Use the sales transaction. A rolled-back order cannot produce an alert.
            $now = gmdate('Y-m-d H:i:s');
            $this->resource->getConnection('sales')->insertOnDuplicate(
                $this->resource->getTableName('kramkit_euvat_alert', 'sales'),
                [
                    'order_id' => (int)$order->getId(),
                    'store_id' => $store,
                    'reason' => $reason,
                    'created_at' => $now,
                    'due_at' => $now
                ],
                ['order_id']
            );
        } catch (\Throwable $error) {
            $this->logger->error('Could not queue a VAT order review.', ['store_id' => $store]);
        }
    }
}
