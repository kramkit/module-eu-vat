<?php

declare(strict_types=1);

namespace KramKit\EuVat\Model\Alerts;

use KramKit\EuVat\Model\Config;
use Magento\Framework\App\Area;
use Magento\Framework\Mail\Template\TransportBuilderFactory;
use Magento\Framework\Translate\Inline\StateInterface;

class Mailer
{
    public function __construct(
        private TransportBuilderFactory $builder,
        private Config $config,
        private StateInterface $translation
    ) {
    }

    public function send(int $store, array $rows): void
    {
        $recipient = $this->config->value('alerts/recipient', $store);
        if (!filter_var($recipient, FILTER_VALIDATE_EMAIL)) {
            throw new \InvalidArgumentException('A valid VAT review mailbox is required.');
        }

        $this->translation->suspend();
        try {
            $lines = [];
            foreach ($rows as $row) {
                $lines[] = (string)__('Order %1 — %2', $row['increment_id'], Outcomes::label($row['reason']));
            }
            $this->builder->create()
                ->setTemplateIdentifier('kramkit_vat_alert_digest')
                ->setTemplateOptions(['area' => Area::AREA_FRONTEND, 'store' => $store])
                ->setTemplateVars(['orders' => implode("\n", $lines), 'count' => count($rows)])
                ->setFromByScope($this->config->value('alerts/sender', $store) ?: 'general', $store)
                ->addTo($recipient)
                ->getTransport()
                ->sendMessage();
        } finally {
            $this->translation->resume();
        }
    }
}
