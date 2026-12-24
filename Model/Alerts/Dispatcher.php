<?php

declare(strict_types=1);

namespace KramKit\EuVat\Model\Alerts;

use KramKit\EuVat\Model\Config;
use Magento\Framework\App\ResourceConnection;
use Magento\Framework\Lock\LockManagerInterface;
use Psr\Log\LoggerInterface;

class Dispatcher
{
    private const TABLE = 'kramkit_euvat_alert';
    private const BATCH_SIZE = 25;
    private const MAX_ATTEMPTS = 5;

    public function __construct(
        private ResourceConnection $resource,
        private Config $config,
        private LockManagerInterface $locks,
        private Mailer $mailer,
        private LoggerInterface $logger
    ) {
    }

    public function counts(int $store): array
    {
        $db = $this->resource->getConnection('sales');
        $query = $db->select()->from($this->resource->getTableName(self::TABLE, 'sales'), ['status', 'COUNT(*)'])
            ->where('store_id = ?', $store)->group('status');

        return array_replace(
            ['pending' => 0, 'processing' => 0, 'sent' => 0, 'failed' => 0],
            array_map('intval', $db->fetchPairs($query))
        );
    }

    public function process(int $store, bool $retryFailed = false): int
    {
        $lock = 'kramkit_vat_digest_' . $store;
        if ($store < 1 || !$this->locks->lock($lock, 0)) {
            return 0;
        }
        try {
            $db = $this->resource->getConnection('sales');
            $table = $this->resource->getTableName(self::TABLE, 'sales');
            $now = gmdate('Y-m-d H:i:s');
            $scope = ['store_id = ?' => $store];
            $db->delete($table, $scope + ['created_at < ?' => gmdate('Y-m-d H:i:s', time() - 30 * 86400)]);
            if (!$this->config->enabled($store) || !$this->config->flag('alerts/enabled', $store)) {
                return 0;
            }

            // Recover interrupted deliveries after their lease expires.
            $db->update($table, ['status' => 'pending'], $scope + ['status = ?' => 'processing', 'due_at <= ?' => $now]);
            if ($retryFailed) {
                $db->update($table, ['status' => 'pending', 'attempts' => 0, 'due_at' => $now], $scope + ['status = ?' => 'failed']);
            }
            $rows = $db->fetchAll($db->select()->from(['a' => $table], ['order_id', 'reason', 'attempts'])
                ->joinInner(
                    ['o' => $this->resource->getTableName('sales_order', 'sales')],
                    'o.entity_id = a.order_id AND o.store_id = a.store_id',
                    ['increment_id']
                )->where('a.store_id = ?', $store)
                ->where('a.status = ?', 'pending')
                ->where('a.due_at <= ?', $now)
                ->where('a.reason IN (?)', Outcomes::reasons($this->config->flag('alerts/include_invalid', $store)))
                ->order(['a.due_at ASC', 'a.order_id ASC'])
                ->limit(self::BATCH_SIZE));
            if (!$rows) {
                return 0;
            }
            $selected = $scope + ['order_id IN (?)' => array_column($rows, 'order_id')];
            $db->update($table, [
                'status' => 'processing',
                'due_at' => gmdate('Y-m-d H:i:s', time() + 1800)
            ], $selected);
            try {
                $this->mailer->send($store, $rows);
            } catch (\Throwable $error) {
                foreach ($rows as $row) {
                    $attempt = (int)$row['attempts'] + 1;
                    $db->update($table, [
                        'status' => $attempt >= self::MAX_ATTEMPTS ? 'failed' : 'pending',
                        'attempts' => $attempt,
                        'due_at' => gmdate('Y-m-d H:i:s', time() + 300 * (2 ** min($attempt - 1, 4)))
                    ], $scope + ['order_id = ?' => (int)$row['order_id']]);
                }
                $this->logger->warning('VAT review digest delivery failed.', ['store_id' => $store, 'orders' => count($rows)]);
                return 0;
            }
            $db->update($table, ['status' => 'sent', 'due_at' => $now], $selected);

            return count($rows);
        } finally {
            $this->locks->unlock($lock);
        }
    }
}
