<?php

declare(strict_types=1);

use KramKit\EuVat\Controller\Adminhtml\Desk\Setup;
use KramKit\EuVat\Model\RateBook;
use Magento\Framework\App\Bootstrap;

if (PHP_SAPI !== 'cli' || !getenv('KRAMKIT_MAGENTO_ROOT') || getenv('KRAMKIT_TEST_DB') !== 'disposable') {
    exit("Use only with a disposable local Magento test database.\n");
}
require getenv('KRAMKIT_MAGENTO_ROOT') . '/app/bootstrap.php';
$om = Bootstrap::create(BP, $_SERVER)->getObjectManager();
$om->get(Magento\Framework\App\State::class)->setAreaCode('adminhtml');
$om->configure($om->get(Magento\Framework\ObjectManager\ConfigLoaderInterface::class)->load('adminhtml'));
$store = (int)(getenv('KRAMKIT_STORE') ?: 1);
$request = $om->get(Magento\Framework\App\RequestInterface::class);
$rates = [];
foreach (RateBook::STANDARD as $country => $standard) {
    $rates[$country] = ['include' => '1', 'standard' => (string)$standard, 'reduced' => ''];
}
$rates['DE']['reduced'] = '7';
$request->setRouteName('kramkitvatadmin')->setModuleName('kramkitvatadmin')->setControllerName('desk')
    ->setActionName('setup')->setParam('store', $store)->setMethod('POST')
    ->setPostValue(['step' => 'preview', 'profile' => 'destination', 'rates' => $rates]);
$page = $om->create(Setup::class)->execute();
$block = $page->getLayout()->getBlock('kramkit.vat.setup');
$plan = $block->getData('plan');
$html = $block->toHtml();
if (count($plan['rates'] ?? []) !== 27 || $plan['rates']['DE']['reduced'] !== '7.0000'
    || $plan['rates']['FI']['reduced'] !== '25.5000' || !str_contains($html, $plan['fingerprint'])
    || !str_contains($html, 'name="form_key"') || !str_contains($html, 'name="products[standard]"')
    || !str_contains($html, 'Apply reviewed changes') || substr_count($html, '<fieldset>') !== 27) {
    throw new RuntimeException('Unexpected setup preview. Use an EU origin and disable class selection in the test store.');
}
$section = $om->get(Magento\Config\Model\Config\Structure::class)->getElement('kramkit_euvat');
$fields = [];
foreach ($section->getChildren() as $group) {
    foreach ($group->getChildren() as $field) {
        $fields[] = $field->getId();
        $field->getOptions();
    }
}
foreach ([
    'fill_mode', 'aliases', 'extra_handles', 'consistency', 'corridors', 'native_groups', 'outage',
    'invalid', 'registered_foreign', 'soap_fallback', 'recipient', 'include_invalid'
] as $required) {
    if (!in_array($required, $fields, true)) {
        throw new RuntimeException('Missing setting ' . $required);
    }
}
$resource = $om->get(Magento\Framework\App\ResourceConnection::class);
$db = $resource->getConnection();
$rules = $resource->getTableName('tax_calculation_rule');
$count = static fn (): int => (int)$db->fetchOne($db->select()->from($rules, ['n' => new Zend_Db_Expr('COUNT(*)')]));
$before = $count();
if ($plan['counts']['create'] !== 111 || $plan['counts']['reuse'] !== 0 || $plan['counts']['conflict'] !== 0) {
    throw new RuntimeException('Use an unprovisioned test store.');
}
$db->beginTransaction();
try {
    $request->setPostValue(['step' => 'apply', 'confirmed' => '1', 'profile' => 'destination',
        'fingerprint' => $plan['fingerprint'], 'rates' => $rates]);
    $result = $om->create(Setup::class)->execute();
    if (!$result instanceof Magento\Framework\Controller\Result\Redirect || $count() !== $before + 54) {
        throw new RuntimeException('Expected 54 new tax rules after confirmed setup.');
    }
} finally {
    $db->rollBack();
    $om->get(Magento\Framework\App\Cache\TypeListInterface::class)->cleanType('config');
}
if ($count() !== $before) {
    throw new RuntimeException('Admin scenario rollback failed.');
}
echo count($fields) . " settings and 27-country Admin preview, apply and rollback passed for store $store.\n";
