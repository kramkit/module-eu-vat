<?php

declare(strict_types=1);

namespace KramKit\EuVat\Model\Setup;

use KramKit\EuVat\Model\Config;
use Magento\Framework\App\Cache\TypeListInterface;
use Magento\Framework\App\ResourceConnection;
use Magento\Store\Model\StoreManagerInterface;

class Provision
{
    private const COUNTRIES = ['AT','BE','BG','HR','CY','CZ','DK','EE','FI','FR','DE','GR','HU','IE','IT','LV','LT','LU','MT','NL','PL','PT','RO','SK','SI','ES','SE'];

    public function __construct(
        private ResourceConnection $resource,
        private Config $config,
        private Installer $installer,
        private StoreManagerInterface $stores,
        private TypeListInterface $cache
    ) {
    }

    public function plan(int $storeId, array $rows, string $profile, array $products = []): array
    {
        if ($storeId <= 0 || !in_array($profile, ['origin', 'destination'], true)) {
            throw new \InvalidArgumentException('A valid store and profile are required.');
        }
        $this->stores->getStore($storeId);
        $origin = $this->config->origin($storeId);
        if (!in_array($origin, self::COUNTRIES, true) || !isset($rows[$origin])) {
            throw new \InvalidArgumentException('The configured EU origin must be present in the rates.');
        }
        if (!$rows || count($rows) > 27) {
            throw new \InvalidArgumentException('Provide between one and 27 EU countries.');
        }
        ksort($rows);
        foreach ($rows as $country => &$values) {
            if (!in_array($country, self::COUNTRIES, true) || !is_array($values) || count($values) !== 2 || !isset($values['standard'], $values['reduced'])) {
                throw new \InvalidArgumentException('Invalid country or rate types.');
            }
            foreach (['standard', 'reduced'] as $type) {
                if (!is_scalar($values[$type]) || is_bool($values[$type])) {
                    throw new \InvalidArgumentException('Invalid percentage.');
                }
                $value = (string)$values[$type];
                if (!preg_match('/\A(?:0|[1-9][0-9]?|100)(?:\.[0-9]{1,4})?\z/D', $value) || (float)$value > 100) {
                    throw new \InvalidArgumentException('Invalid percentage for ' . $country);
                }
                $values[$type] = number_format((float)$value, 4, '.', '');
            }
            $values = ['standard' => $values['standard'], 'reduced' => $values['reduced']];
        }
        unset($values);
        if ($profile === 'origin') {
            $originRates = $rows[$origin];
            foreach ($rows as &$values) {
                $values = $originRates;
            }
            unset($values);
        }
        $db = $this->resource->getConnection();
        $get = function (string $table, string $field, $value) use ($db): array {
            return $db->fetchAll($db->select()->from($this->resource->getTableName($table))->where($field . ' = ?', $value));
        };
        foreach ($products as $key => $id) {
            if (!in_array($key, ['standard', 'reduced'], true) || !(is_int($id) || is_string($id))
                || !preg_match('/\A[1-9][0-9]*\z/D', (string)$id) || (string)(int)$id !== (string)$id) {
                throw new \InvalidArgumentException('Product class selections must be positive integer IDs.');
            }
            $products[$key] = (int)$id;
        }
        ksort($products);
        $prefix = 'KramKit EU VAT S' . $storeId . ' ' . ucfirst($profile);
        $resources = ['classes' => [], 'rates' => [], 'rules' => []];
        $classIds = [];
        $classNames = [];
        foreach (['customer' => 'CUSTOMER', 'standard' => 'PRODUCT', 'reduced' => 'PRODUCT'] as $key => $type) {
            if (isset($products[$key])) {
                $found = $get('tax_class', 'class_id', $products[$key]);
                if (count($found) !== 1 || $found[0]['class_type'] !== 'PRODUCT') {
                    throw new \InvalidArgumentException('Selected product tax class does not exist or is not a product class.');
                }
                $name = (string)$found[0]['class_name'];
                $bad = false;
            } else {
                $name = $prefix . ' ' . ucfirst($key);
                $found = $get('tax_class', 'class_name', $name);
                $bad = count($found) > 1 || ($found && $found[0]['class_type'] !== $type);
            }
            $classIds[$key] = !$bad && $found ? (int)$found[0]['class_id'] : null;
            $classNames[$key] = $name;
            $resources['classes'][] = $this->entry($name, $found, $bad, 'class_id', 'Class name or type collision');
        }
        if ($classIds['standard'] !== null && $classIds['standard'] === $classIds['reduced']) {
            throw new \InvalidArgumentException('Standard and reduced product classes must differ.');
        }
        foreach ($rows as $country => $values) {
            foreach ($values as $type => $percent) {
                $name = $prefix . ' ' . $country . ' ' . ucfirst($type);
                $found = $get('tax_calculation_rate', 'code', $name);
                $bad = count($found) > 1;
                if (count($found) === 1) {
                    $r = $found[0];
                    $bad = $r['tax_country_id'] !== $country || (int)$r['tax_region_id'] !== 0 || $r['tax_postcode'] !== '*' || (float)$r['rate'] !== (float)$percent || !empty($r['zip_is_range']);
                }
                $rateId = !$bad && $found ? (int)$found[0]['tax_calculation_rate_id'] : null;
                $resources['rates'][] = $this->entry($name, $found, $bad, 'tax_calculation_rate_id', 'Rate differs or name is duplicated') + ['country' => $country, 'type' => $type, 'rate' => $percent];
                $foundRule = $get('tax_calculation_rule', 'code', $name);
                $ruleBad = count($foundRule) > 1;
                if (count($foundRule) === 1) {
                    $rule = $foundRule[0];
                    $links = $get('tax_calculation', 'tax_calculation_rule_id', $rule['tax_calculation_rule_id']);
                    $ruleBad = (int)$rule['priority'] !== 0 || (int)$rule['position'] !== 0 || (int)$rule['calculate_subtotal'] !== 0 || count($links) !== 1 || !$rateId || !$classIds['customer'] || !$classIds[$type] || (int)$links[0]['customer_tax_class_id'] !== $classIds['customer'] || (int)$links[0]['product_tax_class_id'] !== $classIds[$type] || (int)$links[0]['tax_calculation_rate_id'] !== $rateId;
                }
                // Any other rule matching these classes and this country may stack or override this rate.
                if ($classIds['customer'] && $classIds[$type]) {
                    $select = $db->select()->from(['c' => $this->resource->getTableName('tax_calculation')], ['tax_calculation_rule_id'])
                        ->join(['r' => $this->resource->getTableName('tax_calculation_rate')], 'r.tax_calculation_rate_id = c.tax_calculation_rate_id', [])
                        ->where('c.customer_tax_class_id = ?', $classIds['customer'])->where('c.product_tax_class_id = ?', $classIds[$type])->where('r.tax_country_id = ?', $country);
                    $other = $db->fetchCol($select);
                    $own = count($foundRule) === 1 ? (int)$foundRule[0]['tax_calculation_rule_id'] : 0;
                    foreach ($other as $id) {
                        if ((int)$id !== $own) {
                            $ruleBad = true;
                        }
                    }
                }
                $resources['rules'][] = $this->entry($name, $foundRule, $ruleBad, 'tax_calculation_rule_id', 'Rule differs or another rule matches the same classes and country') + ['country' => $country, 'type' => $type];
            }
        }
        $mappings = [];
        foreach (['classes/consumer' => 'customer', 'classes/domestic' => 'customer', 'pricing/standard_class' => 'standard', 'pricing/reduced_class' => 'reduced'] as $path => $key) {
            $mappings[$path] = ['current' => $this->config->value($path, $storeId), 'target' => $classNames[$key], 'target_id' => $classIds[$key]];
        }
        $counts = ['create' => 0, 'reuse' => 0, 'conflict' => 0];
        foreach ($resources as $items) {
            foreach ($items as $item) {
                ++$counts[$item['action']];
            }
        }
        $settings = [];
        foreach (['general/enabled', 'general/apply', 'pricing/shipping_mode'] as $path) {
            $settings[$path] = $this->config->value($path, $storeId);
        }
        $plan = compact('profile', 'origin', 'resources', 'mappings', 'counts', 'settings');
        $plan['store_id'] = $storeId;
        $plan['rates'] = $rows;
        $plan['products'] = $products;
        $plan['fingerprint'] = hash('sha256', json_encode($plan, JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR));
        return $plan;
    }

    private function entry(string $name, array $found, bool $bad, string $id, string $reason): array
    {
        return ['name' => $name, 'action' => $bad ? 'conflict' : ($found ? 'reuse' : 'create'), 'id' => count($found) === 1 ? (int)$found[0][$id] : null, 'reason' => $bad ? $reason : null];
    }

    public function apply(int $storeId, array $rows, string $profile, string $fingerprint, array $products = []): array
    {
        $db = $this->resource->getConnection();
        if ((int)$db->fetchOne('SELECT GET_LOCK(?, 0)', ['kramkit_euvat_setup']) !== 1) {
            throw new \RuntimeException('Another VAT setup is running.');
        }
        try {
            $db->beginTransaction();
            try {
                $plan = $this->plan($storeId, $rows, $profile, $products);
                if (!hash_equals($plan['fingerprint'], $fingerprint) || $plan['counts']['conflict']) {
                    throw new \RuntimeException('The plan changed or contains conflicts. Review a new plan.');
                }
                if (!empty($plan['settings']['general/apply'])) {
                    throw new \RuntimeException('Turn off class selection before provisioning.');
                }
                $result = $this->installer->applyWithinTransaction(
                    $plan['rates'],
                    'KramKit EU VAT S' . $storeId . ' ' . ucfirst($profile),
                    $plan['products']
                );
                $first = $result[0];
                $ids = ['classes/consumer' => $first['customer_class_id'], 'classes/domestic' => $first['customer_class_id']];
                foreach ($result as $item) {
                    $ids['pricing/' . $item['type'] . '_class'] = $item['product_class_id'];
                }
                foreach ($ids as $path => $id) {
                    $db->insertOnDuplicate($this->resource->getTableName('core_config_data'), ['scope' => 'stores', 'scope_id' => $storeId, 'path' => 'kramkit_euvat/' . $path, 'value' => (string)$id], ['value']);
                }
                $db->commit();
            } catch (\Throwable $e) {
                $db->rollBack();
                throw $e;
            }
        } finally {
            $db->fetchOne('SELECT RELEASE_LOCK(?)', ['kramkit_euvat_setup']);
        }
        $this->cache->cleanType('config');
        return $result;
    }
}
