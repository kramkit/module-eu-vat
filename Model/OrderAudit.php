<?php

declare(strict_types=1);

namespace KramKit\EuVat\Model;

use Magento\Framework\App\ResourceConnection;
use Magento\Store\Model\StoreManagerInterface;

/** Read-only aggregate of stored order evidence. */
class OrderAudit
{
    private const ROUTES = ['native', 'corridor', 'registered_foreign', 'invalid', 'outage', 'territory', 'review', 'domestic', 'union', 'digital', 'uk_low', 'uk_high', 'ioss_low', 'ioss_high', 'consumer', 'foreign'];
    private const STATUSES = ['empty', 'valid', 'invalid', 'mismatch', 'malformed', 'unsupported', 'unavailable', 'limited', 'unchecked'];

    public function __construct(private ResourceConnection $resource, private Config $config, private StoreManagerInterface $stores)
    {
    }

    public function audit(int $storeId, int $limit): array
    {
        if ($storeId <= 0 || $limit < 1 || $limit > 5000) {
            throw new \InvalidArgumentException('A positive store ID and a limit between 1 and 5000 are required.');
        }
        $this->stores->getStore($storeId);
        $db = $this->resource->getConnection('sales');
        $select = $db->select()->from($this->resource->getTableName('sales_order'), ['kramkit_vat_decision', 'tax_amount'])
            ->where('store_id = ?', $storeId)->order('created_at DESC')->order('entity_id DESC')->limit($limit);
        $classes = [];
        foreach (self::ROUTES as $route) {
            $classes[$route] = $this->config->value('classes/' . $route, $storeId);
        }
        return self::summarize($db->fetchAll($select), $classes);
    }

    /** Input rows and class mappings are never included in the output. */
    public static function summarize(array $rows, array $classes): array
    {
        $result = ['orders' => count($rows), 'evidence' => ['missing' => 0, 'corrupt' => 0, 'valid' => 0], 'status_route' => [],
            'applied_class' => ['matched' => 0, 'drift' => 0, 'uncheckable' => 0],
            'zero_tax_applied' => 0, 'unknown_tax_applied' => 0];
        foreach ($rows as $row) {
            $raw = $row['kramkit_vat_decision'] ?? null;
            if ($raw === null || $raw === '') {
                ++$result['evidence']['missing'];
                continue;
            }
            $data = is_string($raw) ? json_decode($raw, true) : null;
            if (!is_array($data) || !isset($data['route'], $data['status'], $data['class'], $data['applied'])
                || !is_string($data['route']) || $data['route'] === '' || !is_string($data['status']) || $data['status'] === ''
                || !is_int($data['class']) || $data['class'] < 0 || !is_bool($data['applied'])
                || ($data['applied'] && $data['class'] === 0)) {
                ++$result['evidence']['corrupt'];
                continue;
            }
            ++$result['evidence']['valid'];
            $route = in_array($data['route'], self::ROUTES, true) ? $data['route'] : 'other';
            $status = in_array($data['status'], self::STATUSES, true) ? $data['status'] : 'other';
            $result['status_route'][$status][$route] = ($result['status_route'][$status][$route] ?? 0) + 1;
            if (!$data['applied']) {
                continue;
            }
            $current = $classes[$route] ?? null;
            if ($route === 'other' || !is_scalar($current) || ((string)$current !== '' && !ctype_digit((string)$current))) {
                ++$result['applied_class']['uncheckable'];
            } elseif ($data['class'] === (int)$current) {
                ++$result['applied_class']['matched'];
            } else {
                ++$result['applied_class']['drift'];
            }
            $tax = $row['tax_amount'] ?? null;
            if ($tax === null || !is_numeric($tax) || !is_finite((float)$tax)) {
                ++$result['unknown_tax_applied'];
            } elseif (abs((float)$tax) < 0.005) {
                ++$result['zero_tax_applied'];
            }
        }
        ksort($result['status_route']);
        foreach ($result['status_route'] as &$routes) {
            ksort($routes);
        }
        unset($routes);
        return $result;
    }
}
