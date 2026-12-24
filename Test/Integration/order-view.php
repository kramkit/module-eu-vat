<?php

declare(strict_types=1);

use KramKit\CheckoutFields\Model\Records;
use Magento\Backend\Model\Auth\Session;
use Magento\Framework\Acl\Builder;
use Magento\Framework\App\Area;
use Magento\Framework\App\Bootstrap;
use Magento\Framework\App\RequestInterface;
use Magento\Framework\App\State;
use Magento\Framework\Module\Manager;
use Magento\Framework\ObjectManager\ConfigLoaderInterface;
use Magento\Framework\Registry;
use Magento\Framework\View\DesignInterface;
use Magento\Framework\View\LayoutInterface;
use Magento\Framework\View\Page\Layout\Reader;
use Magento\Sales\Api\OrderRepositoryInterface;
use Magento\Store\Model\StoreManagerInterface;
use Magento\User\Model\User;

if (PHP_SAPI !== 'cli' || !getenv('KRAMKIT_MAGENTO_ROOT') || getenv('KRAMKIT_TEST_DB') !== 'disposable') {
    throw new RuntimeException('Use only with a disposable local Magento test database.');
}
require getenv('KRAMKIT_MAGENTO_ROOT') . '/app/bootstrap.php';
$om = Bootstrap::create(BP, $_SERVER)->getObjectManager();
$om->get(State::class)->setAreaCode(Area::AREA_ADMINHTML);
$om->configure($om->get(ConfigLoaderInterface::class)->load(Area::AREA_ADMINHTML));
$om->get(StoreManagerInterface::class)->setCurrentStore(0);
$om->get(DesignInterface::class)->setDesignTheme('Magento/backend', Area::AREA_ADMINHTML);
$check = static function (bool $condition, string $message): void {
    if (!$condition) {
        throw new RuntimeException($message);
    }
};
$modules = $om->get(Manager::class);
$check($modules->isEnabled('KramKit_EuVat'), 'KramKit_EuVat must be enabled.');
$checkoutFields = $modules->isEnabled('KramKit_CheckoutFields');
$orderId = (int)getenv('KRAMKIT_ORDER_ID');
$check($orderId > 0, 'Set KRAMKIT_ORDER_ID to a test order entity ID.');
$fixture = clone $om->get(OrderRepositoryInterface::class)->get($orderId);
$om->get(RequestInterface::class)->setParam('order_id', $orderId);
if ($checkoutFields) {
    $records = $om->get(Records::class);
    $fixture->setData(Records::ANSWERS, $records->seal([[
        'code' => 'test_field', 'label' => 'Fixture delivery field', 'display' => ['Fixture answer'],
        'admin' => true, 'customer' => false, 'email' => false, 'grid' => false,
    ]]));
}
$decision = [
    'origin' => 'NL', 'destination' => 'DE', 'route' => 'union', 'reason' => 'Fixture reason',
    'address' => 'billing', 'status' => 'valid', 'checked_at' => '2026-01-02 03:04:05',
    'reference' => 'Fixture reference', 'class' => 4, 'applied' => true, 'class_name' => 'Fixture class',
    'note' => 'Fixture VAT note <b>text</b>',
];
$valid = json_encode($decision, JSON_THROW_ON_ERROR);

// Use the real ACL with temporary roles confined to this CLI process.
$session = $om->get(Session::class);
$user = $om->create(User::class);
$acl = $om->get(Builder::class)->getAcl();
$registry = $om->get(Registry::class);
$roleId = 100000000;
foreach ([
    'valid' => [$valid, null],
    'absent' => [null, null],
    'malformed' => ['{invalid', null],
    'scalar' => ['"unexpected"', null],
    'incomplete' => ['{"applied":false}', null],
    'nested value' => [json_encode(['reference' => ['invalid']] + $decision, JSON_THROW_ON_ERROR), null],
    'no answers' => [$valid, null],
    'vat denied' => [$valid, 'KramKit_EuVat::desk'],
    'fields denied' => [$valid, 'KramKit_CheckoutFields::answers'],
] as $case => [$record, $denied]) {
    do {
        $role = (string)++$roleId;
    } while ($acl->hasRole($role));
    $acl->addRole($role);
    $acl->allow($role, 'Magento_Sales::actions_view');
    if ($denied !== 'KramKit_EuVat::desk') {
        $acl->allow($role, 'KramKit_EuVat::desk');
    }
    if ($checkoutFields && $denied !== 'KramKit_CheckoutFields::answers') {
        $acl->allow($role, 'KramKit_CheckoutFields::answers');
    }
    $user->getRole()->setId($role);
    $session->setUser($user);
    $order = clone $fixture;
    $order->setData('kramkit_vat_decision', $record);
    if ($checkoutFields && $case === 'no answers') {
        $order->unsetData(Records::ANSWERS);
    }
    $registry->register('current_order', $order);
    $registry->register('sales_order', $order);
    try {
        $layout = $om->create(LayoutInterface::class);
        $layout->getUpdate()->load(['default', 'sales_order_view']);
        $layout->generateXml();
        $om->get(Reader::class)->read($layout->getReaderContext(), $layout->getUpdate()->getPageLayout());
        $layout->generateElements();
        if ($case !== 'vat denied') {
            $check(
                $layout->getParentName('kramkit.vat.order') === 'order_additional_info',
                'VAT block has the wrong parent.'
            );
        }
        if ($checkoutFields) {
            $check(
                $layout->getParentName('kramkit.checkout.fields') === 'order_additional_info',
                'Checkout fields block has the wrong parent.'
            );
        }
        $html = $layout->renderElement('order_additional_info', false);
        if ($record === $valid && $case !== 'vat denied') {
            foreach ([
                'VAT at placement', 'NL', 'DE', 'Fixture reason', 'Fixture reference',
                'Fixture class', 'Fixture VAT note &lt;b&gt;text&lt;/b&gt;',
            ] as $text) {
                $check(str_contains($html, $text), 'Missing VAT output: ' . $text);
            }
        } else {
            $check(!str_contains($html, 'VAT at placement'), 'Unexpected VAT output for ' . $case . ' record.');
        }
        if ($checkoutFields && !in_array($case, ['fields denied', 'no answers'], true)) {
            foreach (['Checkout fields', 'Fixture delivery field', 'Fixture answer'] as $text) {
                $check(str_contains($html, $text), 'Missing checkout fields output for ' . $case . ': ' . $text);
            }
        } elseif ($checkoutFields) {
            $check(!str_contains($html, 'Checkout fields'), 'Unexpected checkout fields for ' . $case . '.');
        }
    } finally {
        $session->unsUser();
        $registry->unregister('sales_order');
        $registry->unregister('current_order');
    }
}
fwrite(STDOUT, $checkoutFields
    ? "Admin order layout and permissions passed for EU VAT and Checkout Fields.\n"
    : "Admin order layout and permissions passed for EU VAT alone.\n");
