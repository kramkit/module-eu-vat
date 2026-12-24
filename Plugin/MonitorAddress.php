<?php

declare(strict_types=1);

namespace KramKit\EuVat\Plugin;

use KramKit\EuVat\Model\Review\QueueFactory;
use Magento\Customer\Api\AddressRepositoryInterface;
use Magento\Customer\Api\Data\AddressInterface;
use Psr\Log\LoggerInterface;

class MonitorAddress
{
    public function __construct(private QueueFactory $queues, private LoggerInterface $logger)
    {
    }

    public function afterSave(AddressRepositoryInterface $subject, AddressInterface $result): AddressInterface
    {
        try {
            $this->queues->create()->enroll($result);
        } catch (\Throwable $e) {
            $this->logger->warning('Unable to schedule a VAT address review.', ['type' => get_class($e)]);
        }

        return $result;
    }
}
