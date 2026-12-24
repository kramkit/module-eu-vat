<?php

declare(strict_types=1);

namespace KramKit\EuVat\Model;

use Magento\Framework\App\ResourceConnection;
use Magento\Store\Model\StoreManagerInterface;

class Desk
{
    public function __construct(private ResourceConnection $db, private StoreManagerInterface $stores)
    {
    }

    public function stores(): array
    {
        return $this->stores->getStores();
    }

    public function storeId(int $requested): int
    {
        $stores = $this->stores();

        return isset($stores[$requested]) ? $requested : (int)array_key_first($stores);
    }

    public function reviews(int $store, string $filter, int $page): array
    {
        $db = $this->db->getConnection();
        $select = $db->select()->from($this->db->getTableName('kramkit_vat_review'))->where('store_id = ?', $store);
        if ($filter === 'attention') {
            $select->where('status NOT IN (?)', ['valid', 'empty']);
        } elseif ($filter === 'changed') {
            $select->where('previous_status IS NOT NULL AND previous_status != ?', 'unchecked');
        } elseif ($filter === 'due') {
            $select->where('due_at <= ?', gmdate('Y-m-d H:i:s'));
        }

        return $db->fetchAll($select->order(['due_at ASC', 'address_id ASC'])->limit(21, ($page - 1) * 20));
    }

    public function counts(int $store): array
    {
        $db = $this->db->getConnection();

        return $db->fetchPairs($db->select()->from($this->db->getTableName('kramkit_vat_review'), [
            'status', 'qty' => new \Zend_Db_Expr('COUNT(*)')
        ])->where('store_id = ?', $store)->group('status'));
    }

    public function orders(int $store, int $limit = 8): array
    {
        $db = $this->db->getConnection('sales');
        $rows = $db->fetchAll($db->select()->from($this->db->getTableName('sales_order'), [
            'entity_id','increment_id','created_at','order_currency_code','tax_amount','kramkit_vat_decision'
        ])->where('store_id = ?', $store)->where('kramkit_vat_decision IS NOT NULL')
            ->order('entity_id DESC')->limit($limit));
        foreach ($rows as &$row) {
            $row['decision'] = json_decode($row['kramkit_vat_decision'], true) ?: [];
            unset($row['kramkit_vat_decision']);
        }

        return $rows;
    }
}
