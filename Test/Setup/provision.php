<?php

declare(strict_types=1);

namespace Magento\Framework\App {
    class ResourceConnection
    {
        public function getConnection()
        {
            return new \FakeDb();
        }
        public function getTableName($name)
        {
            return $name;
        }
    }
}

namespace Magento\Framework\App\Cache { interface TypeListInterface
{
    public function cleanType($type);
} }

namespace Magento\Store\Model { interface StoreManagerInterface
{
    public function getStore($id);
} }

namespace KramKit\EuVat\Model {
    class Config
    {
        public function origin(int $id): string
        {
            return 'DE';
        }
        public function value(string $path, int $id): string
        {
            return '0';
        }
    }
}

namespace KramKit\EuVat\Model\Setup { class Installer
{
} }

namespace {
    class FakeSelect
    {
        public $table;
        public $field;
        public $value;
        public function from(...$args)
        {
            $this->table = $args[0];
            return $this;
        }
        public function where(...$args)
        {
            $this->field = $args[0];
            $this->value = $args[1];
            return $this;
        }
        public function join(...$args)
        {
            return $this;
        }
    }
    class FakeDb
    {
        public function select()
        {
            return new FakeSelect();
        }
        public function fetchAll($select)
        {
            if ($select->table === 'tax_class' && $select->field === 'class_id = ?') {
                return match ((int)$select->value) {
                    7 => [['class_id' => 7, 'class_name' => 'Existing standard', 'class_type' => 'PRODUCT']],
                    8 => [['class_id' => 8, 'class_name' => 'Existing reduced', 'class_type' => 'PRODUCT']],
                    9 => [['class_id' => 9, 'class_name' => 'Customer', 'class_type' => 'CUSTOMER']],
                    default => [],
                };
            }
            return [];
        }
        public function fetchCol($select)
        {
            return [];
        }
    }
    require __DIR__ . '/../../Model/Setup/Provision.php';
    $stores = new class () implements \Magento\Store\Model\StoreManagerInterface {
        public function getStore($id)
        {
            return $id;
        }
    };
    $cache = new class () implements \Magento\Framework\App\Cache\TypeListInterface {
        public function cleanType($type)
        {
        }
    };
    $service = new \KramKit\EuVat\Model\Setup\Provision(new \Magento\Framework\App\ResourceConnection(), new \KramKit\EuVat\Model\Config(), new \KramKit\EuVat\Model\Setup\Installer(), $stores, $cache);
    $rows = ['FR' => ['standard' => '20', 'reduced' => '5.5'], 'DE' => ['standard' => '19', 'reduced' => '7']];
    $plan = $service->plan(1, $rows, 'destination');
    assert($plan['rates']['FR']['standard'] === '20.0000');
    assert($plan['counts'] === ['create' => 11, 'reuse' => 0, 'conflict' => 0]);
    assert($plan['fingerprint'] === $service->plan(1, array_reverse($rows, true), 'destination')['fingerprint']);
    assert($plan['fingerprint'] !== $service->plan(2, $rows, 'destination')['fingerprint']);
    $origin = $service->plan(1, $rows, 'origin');
    assert($origin['rates']['FR']['reduced'] === '7.0000');
    assert($origin['resources']['classes'][0]['name'] !== $plan['resources']['classes'][0]['name']);
    foreach (['bad', ''] as $profile) {
        try {
            $service->plan(1, $rows, $profile);
            throw new \RuntimeException('Invalid profile accepted');
        } catch (\InvalidArgumentException $expected) {
        }
    }
    $selected = $service->plan(1, $rows, 'destination', ['standard' => 7, 'reduced' => '8']);
    assert($selected['mappings']['pricing/standard_class']['target'] === 'Existing standard');
    assert($selected['mappings']['pricing/reduced_class']['target_id'] === 8);
    assert($selected['counts']['reuse'] === 2);
    assert($selected['fingerprint'] !== $plan['fingerprint']);
    assert($selected['fingerprint'] === $service->plan(1, $rows, 'destination', ['reduced' => 8, 'standard' => '7'])['fingerprint']);
    foreach ([['standard' => 9], ['standard' => 99], ['standard' => 7, 'reduced' => 7], ['other' => 7], ['standard' => 0], ['standard' => 1.5]] as $bad) {
        try {
            $service->plan(1, $rows, 'destination', $bad);
            throw new \RuntimeException('Invalid product selection accepted');
        } catch (\InvalidArgumentException $expected) {
        }
    }
    echo "Provision plan fixtures passed\n";
}
