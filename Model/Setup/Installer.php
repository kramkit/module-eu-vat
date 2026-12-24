<?php

declare(strict_types=1);

namespace KramKit\EuVat\Model\Setup;

use Magento\Framework\App\ResourceConnection;
use Magento\Tax\Api\TaxClassRepositoryInterface;
use Magento\Tax\Api\TaxRateRepositoryInterface;
use Magento\Tax\Api\TaxRuleRepositoryInterface;
use Magento\Tax\Api\Data\TaxClassInterfaceFactory;
use Magento\Tax\Api\Data\TaxRateInterfaceFactory;
use Magento\Tax\Api\Data\TaxRuleInterfaceFactory;

class Installer
{
    private $resource;
    private $classes;
    private $rates;
    private $rules;
    private $classFactory;
    private $rateFactory;
    private $ruleFactory;

    public function __construct(ResourceConnection $resource, TaxClassRepositoryInterface $classes, TaxRateRepositoryInterface $rates, TaxRuleRepositoryInterface $rules, TaxClassInterfaceFactory $classFactory, TaxRateInterfaceFactory $rateFactory, TaxRuleInterfaceFactory $ruleFactory)
    {
        $this->resource = $resource;
        $this->classes = $classes;
        $this->rates = $rates;
        $this->rules = $rules;
        $this->classFactory = $classFactory;
        $this->rateFactory = $rateFactory;
        $this->ruleFactory = $ruleFactory;
    }

    /** Execute all writes under one database transaction and serialize this command. */
    public function apply(array $rows): array
    {
        $db = $this->resource->getConnection();
        $lock = 'kramkit_euvat_setup';
        if ((int)$db->fetchOne('SELECT GET_LOCK(?, 0)', [$lock]) !== 1) {
            throw new \RuntimeException('Another VAT setup is running.');
        }

        try {
            $db->beginTransaction();

            try {
                $result = $this->applyWithinTransaction($rows);
                $db->commit();

                return $result;
            } catch (\Throwable $e) {
                $db->rollBack();

                throw $e;
            }
        } finally {
            $db->fetchOne('SELECT RELEASE_LOCK(?)', [$lock]);
        }
    }

    /** Caller must hold the setup lock and an open transaction. */
    public function applyWithinTransaction(array $rows, string $prefix = 'KramKit EU VAT', array $selectedProducts = []): array
    {
        $customer = $this->taxClass($prefix . ' Customer', 'CUSTOMER');
        $products = [];
        foreach (['standard','reduced'] as $type) {
            $products[$type] = isset($selectedProducts[$type]) ? (int)$selectedProducts[$type] : $this->taxClass($prefix . ' ' . ucfirst($type), 'PRODUCT');
        }
        $result = [];
        foreach ($rows as $country => $values) {
            foreach ($values as $type => $percent) {
                $code = $prefix . ' ' . $country . ' ' . ucfirst($type);
                $rate = $this->rate($code, $country, $percent);
                $rule = $this->rule($code, $customer, $products[$type], $rate);
                $result[] = ['country' => $country,'type' => $type,'rate' => $percent,'customer_class_id' => $customer,'product_class_id' => $products[$type],'rate_id' => $rate,'rule_id' => $rule];
            }
        }
        return $result;
    }

    private function find(string $table, string $field, string $value): array
    {
        $db = $this->resource->getConnection();

        return $db->fetchAll($db->select()->from($this->resource->getTableName($table))->where($field . ' = ?', $value));
    }

    private function taxClass(string $name, string $type): int
    {
        $found = $this->find('tax_class', 'class_name', $name);
        if (count($found) > 1 || ($found && $found[0]['class_type'] !== $type)) {
            throw new \RuntimeException('Tax class name collision: ' . $name);
        }
        if ($found) {
            return (int)$found[0]['class_id'];
        }
        $item = $this->classFactory->create();
        $item->setClassName($name);
        $item->setClassType($type);

        return (int)$this->classes->save($item);
    }

    private function rate(string $code, string $country, string $percent): int
    {
        $found = $this->find('tax_calculation_rate', 'code', $code);
        if (count($found) > 1) {
            throw new \RuntimeException('Tax rate name collision: ' . $code);
        }
        if ($found) {
            $r = $found[0];
            if ($r['tax_country_id'] !== $country || (int)$r['tax_region_id'] !== 0 || $r['tax_postcode'] !== '*' || (float)$r['rate'] !== (float)$percent || !empty($r['zip_is_range'])) {
                throw new \RuntimeException('Existing rate differs: ' . $code);
            }

            return (int)$r['tax_calculation_rate_id'];
        }
        $r = $this->rateFactory->create();
        $r->setCode($code);
        $r->setTaxCountryId($country);
        $r->setTaxRegionId(0);
        $r->setTaxPostcode('*');
        $r->setRate((float)$percent);

        return (int)$this->rates->save($r)->getId();
    }

    private function rule(string $code, int $customer, int $product, int $rate): int
    {
        $found = $this->find('tax_calculation_rule', 'code', $code);
        if (count($found) > 1) {
            throw new \RuntimeException('Tax rule name collision: ' . $code);
        }
        if ($found) {
            $r = $found[0];
            $id = (int)$r['tax_calculation_rule_id'];
            $db = $this->resource->getConnection();
            $links = $db->fetchAll($db->select()->from($this->resource->getTableName('tax_calculation'), ['customer_tax_class_id','product_tax_class_id','tax_calculation_rate_id'])->where('tax_calculation_rule_id = ?', $id));
            if ((int)$r['priority'] !== 0 || (int)$r['position'] !== 0 || (int)$r['calculate_subtotal'] !== 0 || count($links) !== 1 || (int)$links[0]['customer_tax_class_id'] !== $customer || (int)$links[0]['product_tax_class_id'] !== $product || (int)$links[0]['tax_calculation_rate_id'] !== $rate) {
                throw new \RuntimeException('Existing rule differs: ' . $code);
            }

            return $id;
        }
        $r = $this->ruleFactory->create();
        $r->setCode($code);
        $r->setPriority(0);
        $r->setPosition(0);
        $r->setCalculateSubtotal(0);
        $r->setCustomerTaxClassIds([$customer]);
        $r->setProductTaxClassIds([$product]);
        $r->setTaxRateIds([$rate]);

        return (int)$this->rules->save($r)->getId();
    }
}
