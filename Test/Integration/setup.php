<?php

declare(strict_types=1);

use KramKit\EuVat\Model\Config;
use KramKit\EuVat\Model\Setup\Provision;
use Magento\Framework\App\Bootstrap;
use Magento\Framework\App\Cache\TypeListInterface;
use Magento\Framework\App\ResourceConnection;
use Magento\Framework\App\State;
use Magento\Store\Model\StoreManagerInterface;

if (PHP_SAPI !== 'cli' || !getenv('KRAMKIT_MAGENTO_ROOT') || getenv('KRAMKIT_TEST_DB') !== 'disposable') {
    exit("Use only with a disposable local Magento test database.\n");
}
require getenv('KRAMKIT_MAGENTO_ROOT') . '/app/bootstrap.php';
$om = Bootstrap::create(BP, $_SERVER)->getObjectManager();
$om->get(State::class)->setAreaCode('frontend');
$om->configure($om->get(Magento\Framework\ObjectManager\ConfigLoaderInterface::class)->load('frontend'));
$storeId = (int)(getenv('KRAMKIT_STORE') ?: 1);
$om->get(StoreManagerInterface::class)->setCurrentStore($storeId);
$resource = $om->get(ResourceConnection::class);
$db = $resource->getConnection();
$cache = $om->get(TypeListInterface::class);

function checkProvision(bool $condition, string $message): void
{
    if (!$condition) {
        throw new RuntimeException($message);
    }
}

// Snapshot the content of all tables touched by Magento's tax repositories and mappings.
$snapshot = static function () use ($db, $resource): array {
    $result = [];
    foreach (['tax_class', 'tax_calculation_rate', 'tax_calculation_rate_title', 'tax_calculation_rule', 'tax_calculation', 'core_config_data'] as $table) {
        $rows = $db->fetchAll($db->select()->from($resource->getTableName($table)));
        $encoded = array_map(static fn ($row) => json_encode($row, JSON_THROW_ON_ERROR), $rows);
        sort($encoded, SORT_STRING);
        $result[$table] = $encoded;
    }
    return $result;
};

// The fake scoped configuration makes the origin and effective mappings deterministic.
$scope = new class () implements Magento\Framework\App\Config\ScopeConfigInterface {
    public array $values = [];
    public function getValue($path, $scopeType = 'default', $scopeCode = null)
    {
        return $this->values[str_replace('kramkit_euvat/', '', $path)] ?? '';
    }
    public function isSetFlag($path, $scopeType = 'default', $scopeCode = null)
    {
        return (bool)$this->getValue($path, $scopeType, $scopeCode);
    }
};
(new ReflectionProperty(Config::class, 'scope'))->setValue($om->get(Config::class), $scope);
$service = $om->get(Provision::class);
$rows = ['DE' => ['standard' => '19.0000', 'reduced' => '7.0000'], 'FR' => ['standard' => '20.0000', 'reduced' => '5.5000']];

// Magento marks the outer transaction rollback-only after an inner rollback, so each
// rejection scenario runs in a separate outer transaction.
$scenario = static function (callable $test) use ($db, $cache, $snapshot, $scope): void {
    $before = $snapshot();
    $scope->values = ['general/origin' => 'DE'];
    $db->beginTransaction();
    try {
        $test();
    } finally {
        $db->rollBack();
        $cache->cleanType('config');
        checkProvision($snapshot() === $before, 'Fixture rollback did not restore tax and configuration tables');
    }
};

foreach (['destination', 'origin'] as $profile) {
    $scenario(static function () use ($service, $storeId, $rows, $profile, $resource, $db, $scope): void {
        $plan = $service->plan($storeId, $rows, $profile);
        checkProvision($plan['counts'] === ['create' => 11, 'reuse' => 0, 'conflict' => 0], 'Fixture requires unused store/profile resource names');
        checkProvision($plan['rates']['FR']['standard'] === ($profile === 'origin' ? '19.0000' : '20.0000'), 'Profile rate mismatch');
        $result = $service->apply($storeId, $rows, $profile, $plan['fingerprint']);
        checkProvision(count($result) === 4, 'Expected four created rules');
        $expected = ['classes/consumer' => $result[0]['customer_class_id'], 'classes/domestic' => $result[0]['customer_class_id']];
        foreach ($result as $item) {
            $expected['pricing/' . $item['type'] . '_class'] = $item['product_class_id'];
        }
        foreach ($expected as $path => $id) {
            $actual = $db->fetchOne($db->select()->from($resource->getTableName('core_config_data'), 'value')->where('scope = ?', 'stores')->where('scope_id = ?', $storeId)->where('path = ?', 'kramkit_euvat/' . $path));
            checkProvision((int)$actual === $id, 'Missing store mapping: ' . $path);
            $scope->values[$path] = (string)$id;
        }
        $again = $service->plan($storeId, $rows, $profile);
        checkProvision($again['counts'] === ['create' => 0, 'reuse' => 11, 'conflict' => 0], 'Second plan must reuse resources');
        checkProvision($service->apply($storeId, $rows, $profile, $again['fingerprint']) === $result, 'Repeated apply changed resource IDs');
    });
}

$scenario(static function () use ($service, $storeId, $rows): void {
    $plan = $service->plan($storeId, $rows, 'destination');
    $changed = $rows;
    $changed['FR']['standard'] = '21.0000';
    $rejected = false;
    try {
        $service->apply($storeId, $changed, 'destination', $plan['fingerprint']);
    } catch (RuntimeException $e) {
        $rejected = str_contains($e->getMessage(), 'plan changed');
    }
    checkProvision($rejected, 'Changed input must reject the old fingerprint');
});

$scenario(static function () use ($service, $storeId, $rows): void {
    $plan = $service->plan($storeId, $rows, 'destination');
    checkProvision($plan['counts']['create'] === 11, 'Fixture requires unused resource names');
    $service->apply($storeId, $rows, 'destination', $plan['fingerprint']);
    $changed = $rows;
    $changed['FR']['standard'] = '21.0000';
    $conflict = $service->plan($storeId, $changed, 'destination');
    checkProvision($conflict['counts']['conflict'] > 0, 'Changed existing rate must be a conflict');
    $rejected = false;
    try {
        $service->apply($storeId, $changed, 'destination', $conflict['fingerprint']);
    } catch (RuntimeException $e) {
        $rejected = str_contains($e->getMessage(), 'contains conflicts');
    }
    checkProvision($rejected, 'Apply must reject a reviewed conflicting plan');
});
$scenario(static function () use ($service, $storeId, $rows, $om, $db, $resource, $scope): void {
    $factory = $om->get(Magento\Tax\Api\Data\TaxClassInterfaceFactory::class);
    $repository = $om->get(Magento\Tax\Api\TaxClassRepositoryInterface::class);
    $make = static function (string $type) use ($factory, $repository): int {
        $class = $factory->create()->setClassName('VAT fixture ' . bin2hex(random_bytes(6)))->setClassType($type);
        return (int)$repository->save($class);
    };
    $standard = $make('PRODUCT');
    $reduced = $make('PRODUCT');
    $customer = $make('CUSTOMER');
    foreach ([['standard' => $customer], ['standard' => PHP_INT_MAX], ['standard' => $standard, 'reduced' => $standard]] as $invalid) {
        $rejected = false;
        try {
            $service->plan($storeId, $rows, 'destination', $invalid);
        } catch (InvalidArgumentException $e) {
            $rejected = true;
        }
        checkProvision($rejected, 'Invalid selected product class was accepted');
    }
    $selected = ['standard' => $standard, 'reduced' => $reduced];
    $plan = $service->plan($storeId, $rows, 'destination', $selected);
    checkProvision($plan['counts'] === ['create' => 9, 'reuse' => 2, 'conflict' => 0], 'Selected classes must be reused');
    checkProvision($plan['mappings']['pricing/standard_class']['target_id'] === $standard, 'Selected class absent from mapping');
    $result = $service->apply($storeId, $rows, 'destination', $plan['fingerprint'], $selected);
    foreach ($result as $item) {
        checkProvision($item['product_class_id'] === $selected[$item['type']], 'Rule linked wrong product class');
        $scope->values['pricing/' . $item['type'] . '_class'] = (string)$item['product_class_id'];
    }
    $scope->values['classes/consumer'] = $scope->values['classes/domestic'] = (string)$result[0]['customer_class_id'];
    $again = $service->plan($storeId, $rows, 'destination', $selected);
    checkProvision($again['counts'] === ['create' => 0, 'reuse' => 11, 'conflict' => 0], 'Selected class rules must be reused');
    checkProvision($service->apply($storeId, $rows, 'destination', $again['fingerprint'], $selected) === $result, 'Selected class repeat changed mappings');
    $other = $make('PRODUCT');
    $changed = $service->plan($storeId, $rows, 'destination', ['standard' => $other, 'reduced' => $reduced]);
    checkProvision($changed['fingerprint'] !== $again['fingerprint'] && $changed['counts']['conflict'] > 0, 'Changing a linked class must conflict');
    $record = $db->fetchRow($db->select()->from($resource->getTableName('tax_class'))->where('class_id = ?', $standard));
    checkProvision($record['class_type'] === 'PRODUCT', 'Existing class was changed');
});

$scenario(static function () use ($service, $storeId, $rows, $om): void {
    $factory = $om->get(Magento\Tax\Api\Data\TaxClassInterfaceFactory::class);
    $repository = $om->get(Magento\Tax\Api\TaxClassRepositoryInterface::class);
    $item = $factory->create()->setClassName('KramKit EU VAT S' . $storeId . ' Destination Reduced')->setClassType('PRODUCT');
    $id = (int)$repository->save($item);
    $rejected = false;
    try {
        $service->plan($storeId, $rows, 'destination', ['standard' => $id]);
    } catch (InvalidArgumentException $e) {
        $rejected = true;
    }
    checkProvision($rejected, 'A selected class must not duplicate the other default class');
});

$scenario(static function () use ($service, $storeId, $rows, $om): void {
    $repository = $om->get(Magento\Tax\Api\TaxClassRepositoryInterface::class);
    $factory = $om->get(Magento\Tax\Api\Data\TaxClassInterfaceFactory::class);
    $item = $factory->create()->setClassName('VAT fixture ' . bin2hex(random_bytes(6)))->setClassType('PRODUCT');
    $id = (int)$repository->save($item);
    $plain = $service->plan($storeId, $rows, 'destination');
    $rejected = false;
    try {
        $service->apply($storeId, $rows, 'destination', $plain['fingerprint'], ['standard' => $id]);
    } catch (RuntimeException $e) {
        $rejected = str_contains($e->getMessage(), 'plan changed');
    }
    checkProvision($rejected, 'Changing class selection must reject the old fingerprint');
});
$scenario(static function () use ($service, $storeId, $rows, $scope): void {
    $scope->values['general/apply'] = '1';
    $plan = $service->plan($storeId, $rows, 'destination');
    try {
        $service->apply($storeId, $rows, 'destination', $plan['fingerprint']);
        throw new LogicException('Active class selection must block provisioning.');
    } catch (RuntimeException $e) {
        checkProvision(str_contains($e->getMessage(), 'Turn off class selection'), 'Unexpected apply error.');
    }
});
echo "Provisioning integration scenarios passed; database changes rolled back.\n";
