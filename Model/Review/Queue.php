<?php

declare(strict_types=1);

namespace KramKit\EuVat\Model\Review;

use KramKit\EuVat\Model\Config;
use KramKit\EuVat\Model\Policy\Routes;
use KramKit\EuVat\Model\Registry\Validator;
use Magento\Customer\Api\AddressRepositoryInterface;
use Magento\Customer\Api\CustomerRepositoryInterface;
use Magento\Customer\Api\Data\AddressInterface;
use Magento\Customer\Api\Data\CustomerInterface;
use Magento\Framework\App\ResourceConnection;
use Magento\Framework\Lock\LockManagerInterface;
use Magento\Store\Model\StoreManagerInterface;
use Psr\Log\LoggerInterface;

class Queue
{
    public function __construct(
        private ResourceConnection $resource,
        private Config $config,
        private Validator $validator,
        private AddressRepositoryInterface $addresses,
        private CustomerRepositoryInterface $customers,
        private StoreManagerInterface $stores,
        private GroupAssigner $assigner,
        private LockManagerInterface $locks,
        private Routes $routes,
        private LoggerInterface $logger
    ) {
    }

    private function storeForCustomer(CustomerInterface $customer): int
    {
        $website = (int)$customer->getWebsiteId();
        $id = (int)$customer->getStoreId();
        if ($id && (int)$this->stores->getStore($id)->getWebsiteId() === $website) {
            return $id;
        }

        return (int)$this->stores->getWebsite($website)->getDefaultStore()->getId();
    }

    private function active(int $store): bool
    {
        return $store > 0 && $this->config->enabled($store) && $this->config->flag('review/watch', $store);
    }

    public function enroll(AddressInterface $address, ?int $targetStore = null): bool
    {
        $customer = $this->customers->getById((int)$address->getCustomerId());
        $store = $this->storeForCustomer($customer);
        if (!$this->active($store) || ($targetStore !== null && $store !== $targetStore)) {
            return false;
        }
        $db = $this->resource->getConnection();
        $table = $this->resource->getTableName('kramkit_vat_review');
        $id = (int)$address->getId();
        $db->delete($table, ['address_id = ?' => $id, 'store_id != ?' => $store]);
        $empty = trim((string)$address->getVatId()) === '';
        $manage = $this->config->flag('review/assign', $store) && (int)$customer->getDefaultBilling() === $id;
        if ($empty && !$manage) {
            $db->delete($table, ['address_id = ?' => $id, 'store_id = ?' => $store]);

            return false;
        }
        $db->insertOnDuplicate($table, [
            'address_id' => $id, 'store_id' => $store, 'country' => (string)$address->getCountryId(),
            'status' => 'unchecked', 'checked_at' => null, 'due_at' => gmdate('Y-m-d H:i:s')
        ], ['country', 'status', 'checked_at', 'due_at']);
        if ($empty) {
            $this->recheck($store, $id);
        }

        return true;
    }

    public function recheck(int $storeId, int $addressId): array
    {
        if (!$this->active($storeId)) {
            throw new \RuntimeException('Monitoring is disabled.');
        }
        $lock = 'kramkit_vat_review_' . $addressId;
        if (!$this->locks->lock($lock, 0)) {
            throw new \RuntimeException('Address is already being reviewed.');
        }

        try {
            return $this->review($storeId, $addressId);
        } finally {
            $this->locks->unlock($lock);
        }
    }

    private function review(int $store, int $id): array
    {
        $db = $this->resource->getConnection();
        $table = $this->resource->getTableName('kramkit_vat_review');
        $query = $db->select()->from($table)->where('store_id = ?', $store)->where('address_id = ?', $id);
        $row = $db->fetchRow($query);
        if (!$row) {
            throw new \RuntimeException('Address is not enrolled in this store.');
        }
        $address = $this->addresses->getById($id);
        $customer = $this->customers->getById((int)$address->getCustomerId());
        if ($this->storeForCustomer($customer) !== $store) {
            throw new \RuntimeException('Address belongs to a different store.');
        }
        // Never hold row locks while waiting for the external service.
        $country = $this->routes->area((string)$address->getCountryId(), (string)$address->getPostcode(), false);
        $result = $this->validator->check($country, (string)$address->getVatId(), $store, true);
        $status = $result['status'];
        $days = max(1, min(365, (int)$this->config->value('review/days', $store) ?: 30));
        $delay = in_array($status, ['unavailable','unchecked'], true) ? 3600 : $days * 86400;
        $db->beginTransaction();

        try {
            $actual = $db->fetchRow($db->select()->from(
                $this->resource->getTableName('customer_address_entity'),
                ['parent_id','vat_id','country_id','postcode']
            )->where('entity_id = ?', $id)->forUpdate(true));
            $owner = $db->fetchRow($db->select()->from(
                $this->resource->getTableName('customer_entity'),
                ['group_id','default_billing','disable_auto_group_change','website_id','store_id']
            )
                ->where('entity_id = ?', (int)$customer->getId())->forUpdate(true));
            if (!$actual || !$owner || $row !== $db->fetchRow($query->forUpdate(true))
                || (int)$actual['parent_id'] !== (int)$customer->getId()
                || (string)$actual['vat_id'] !== (string)$address->getVatId()
                || (string)$actual['country_id'] !== (string)$address->getCountryId()
                || (string)$actual['postcode'] !== (string)$address->getPostcode()
                || (int)$owner['group_id'] !== (int)$customer->getGroupId()
                || (int)$owner['default_billing'] !== (int)$customer->getDefaultBilling()
                || (int)$owner['disable_auto_group_change'] !== (int)$customer->getDisableAutoGroupChange()
                || (int)$owner['website_id'] !== (int)$customer->getWebsiteId()
                || (int)$owner['store_id'] !== (int)$customer->getStoreId()) {
                throw new \RuntimeException('Address or customer changed during review.');
            }
            $db->update($table, [
                'country' => $country, 'status' => $status,
                'previous_status' => $status !== $row['status'] ? $row['status'] : $row['previous_status'],
                'checked_at' => gmdate('Y-m-d H:i:s'), 'due_at' => gmdate('Y-m-d H:i:s', time() + $delay)
            ], ['address_id = ?' => $id, 'store_id = ?' => $store]);
            $this->assigner->apply($customer, $address, $result, $store);
            $db->commit();
        } catch (\Throwable $e) {
            $db->rollBack();

            throw $e;
        }

        return $result;
    }

    public function run(int $store): array
    {
        $counts = ['processed' => 0, 'failed' => 0];
        if (!$this->active($store)) {
            return $counts;
        }
        $db = $this->resource->getConnection();
        $table = $this->resource->getTableName('kramkit_vat_review');
        $limit = max(1, min(50, (int)$this->config->value('review/batch', $store) ?: 10));
        $rows = $db->fetchAll($db->select()->from($table, ['address_id', 'due_at'])
            ->where('store_id = ?', $store)->where('due_at <= ?', gmdate('Y-m-d H:i:s'))
            ->order(['due_at ASC', 'address_id ASC'])->limit($limit));
        foreach ($rows as $row) {
            try {
                $this->recheck($store, (int)$row['address_id']);
                ++$counts['processed'];
            } catch (\Throwable $e) {
                ++$counts['failed'];
                $db->update($table, ['due_at' => gmdate('Y-m-d H:i:s', time() + 3600)], [
                    'address_id = ?' => (int)$row['address_id'], 'store_id = ?' => $store, 'due_at = ?' => $row['due_at']
                ]);
                $this->logger->warning('VAT address review failed.', ['store' => $store, 'type' => get_class($e)]);
            }
        }

        return $counts;
    }

    public function enrollExisting(int $store): int
    {
        if (!$this->active($store)) {
            throw new \RuntimeException('Monitoring is disabled.');
        }
        $db = $this->resource->getConnection();
        $query = $db->select()->from(['a' => $this->resource->getTableName('customer_address_entity')], ['entity_id'])
            ->join(['c' => $this->resource->getTableName('customer_entity')], 'a.parent_id = c.entity_id', [])
            ->joinLeft(
                ['r' => $this->resource->getTableName('kramkit_vat_review')],
                'a.entity_id = r.address_id AND r.store_id = ' . (int)$store,
                []
            )
            ->where('c.website_id = ?', (int)$this->stores->getStore($store)->getWebsiteId())
            ->where('r.address_id IS NULL')->where("a.vat_id IS NOT NULL AND a.vat_id <> ''")
            ->order('a.entity_id ASC')->limit(200);
        $count = $last = 0;
        do {
            $ids = $db->fetchCol((clone $query)->where('a.entity_id > ?', $last));
            foreach ($ids as $id) {
                $last = (int)$id;
                $count += (int)$this->enroll($this->addresses->getById($last), $store);
            }
        } while (count($ids) === 200);

        return $count;
    }
}
