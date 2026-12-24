<?php

declare(strict_types=1);

namespace KramKit\EuVat\Cron;

use KramKit\EuVat\Model\Review\Queue;
use Magento\Store\Model\StoreManagerInterface;
use Psr\Log\LoggerInterface;

class Review
{
    public function __construct(
        private Queue $queue,
        private StoreManagerInterface $stores,
        private LoggerInterface $logger
    ) {
    }

    public function execute(): void
    {
        foreach ($this->stores->getStores() as $store) {
            try {
                $this->queue->run((int)$store->getId());
            } catch (\Throwable $e) {
                $this->logger->error('VAT review batch failed.', ['store' => (int)$store->getId(), 'type' => get_class($e)]);
            }
        }
    }
}
