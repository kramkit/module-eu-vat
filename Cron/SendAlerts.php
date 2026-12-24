<?php

declare(strict_types=1);

namespace KramKit\EuVat\Cron;

use KramKit\EuVat\Model\Alerts\Dispatcher;
use Magento\Store\Model\StoreManagerInterface;
use Psr\Log\LoggerInterface;

class SendAlerts
{
    public function __construct(
        private Dispatcher $dispatcher,
        private StoreManagerInterface $stores,
        private LoggerInterface $logger
    ) {
    }

    public function execute(): void
    {
        foreach ($this->stores->getStores() as $store) {
            if (!$store->isActive()) {
                continue;
            }
            try {
                $this->dispatcher->process((int)$store->getId());
            } catch (\Throwable $error) {
                $this->logger->error('VAT alert processing failed.', ['store_id' => (int)$store->getId()]);
            }
        }
    }
}
