<?php

declare(strict_types=1);

namespace KramKit\EuVat\Model\Review;

use KramKit\EuVat\Model\Config;
use KramKit\EuVat\Model\Policy\Routes;
use Magento\Customer\Api\CustomerRepositoryInterface;
use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Framework\App\ResourceConnection;
use Magento\Store\Model\ScopeInterface;

class GroupAssigner
{
    private $config;
    private $scope;
    private $routes;
    private $customers;
    private $resource;

    public function __construct(Config $config, ScopeConfigInterface $scope, Routes $routes, CustomerRepositoryInterface $customers, ResourceConnection $resource)
    {
        $this->config = $config;
        $this->scope = $scope;
        $this->routes = $routes;
        $this->customers = $customers;
        $this->resource = $resource;
    }

    public function apply($customer, $address, array $result, int $store): void
    {
        if (!$this->config->flag('review/assign', $store) || (int)$customer->getDefaultBilling() !== (int)$address->getId()) {
            return;
        }
        if ($this->scope->isSetFlag('customer/create_account/auto_group_assign', ScopeInterface::SCOPE_STORE, $store)) {
            return;
        }
        if ((int)$customer->getDisableAutoGroupChange() === 1) {
            return;
        }
        $raw = $this->config->value('review/managed', $store);
        if (!preg_match('/\A[0-9]+(?:\s*,\s*[0-9]+)*\z/D', $raw)) {
            return;
        }
        $managed = array_map('intval', explode(',', $raw));
        if (in_array(0, $managed, true) || !in_array((int)$customer->getGroupId(), $managed, true)) {
            return;
        }
        $mapping = [];
        foreach (explode(',', $this->config->value('review/groups', $store)) as $pair) {
            if (!preg_match('/\A\s*(domestic|union|consumer|review|foreign):([0-9]+)\s*\z/D', $pair, $m) || isset($mapping[$m[1]])) {
                return;
            }
            $mapping[$m[1]] = (int)$m[2];
        }
        foreach (['domestic','union','consumer','review','foreign'] as $name) {
            if (!isset($mapping[$name]) || !in_array($mapping[$name], $managed, true)) {
                return;
            }
        }
        $db = $this->resource->getConnection();
        $ids = array_values(array_unique(array_values($mapping)));
        $found = $db->fetchCol($db->select()->from($this->resource->getTableName('customer_group'), ['customer_group_id'])->where('customer_group_id IN (?)', $ids));
        if (count($found) !== count($ids)) {
            return;
        }
        $route = $this->routes->classify($this->config->origin($store), (string)$address->getCountryId(), (string)$address->getPostcode(), (string)($result['country'] ?? ''), (string)$result['status'], false, ['regions' => $this->config->value('limits/regions', $store)]);
        $group = $mapping[$route['route'] ?? 'review'] ?? $mapping['review'];
        if ($group !== (int)$customer->getGroupId()) {
            $update = clone $customer;
            $update->setGroupId($group);
            $update->setAddresses(null);
            $this->customers->save($update);
        }
    }
}
