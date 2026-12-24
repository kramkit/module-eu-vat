<?php

declare(strict_types=1);

use Magento\Framework\App\Bootstrap;
use Magento\Framework\App\Request\Http;
use Magento\Framework\Interception\DefinitionInterface;
use Magento\Framework\Interception\PluginListInterface;

if (PHP_SAPI !== 'cli' || !getenv('KRAMKIT_MAGENTO_ROOT') || getenv('KRAMKIT_TEST_DB') !== 'disposable') {
    exit("Use only with a disposable local Magento test database.\n");
}
require getenv('KRAMKIT_MAGENTO_ROOT') . '/app/bootstrap.php';
$om = Bootstrap::create(BP, $_SERVER)->getObjectManager();
$om->get(Magento\Framework\App\State::class)->setAreaCode('frontend');
$om->configure($om->get(Magento\Framework\ObjectManager\ConfigLoaderInterface::class)->load('frontend'));
$store = (int)(getenv('KRAMKIT_STORE') ?: 1);
$om->get(Magento\Store\Model\StoreManagerInterface::class)->setCurrentStore($store);
$plugins = $om->get(PluginListInterface::class);
$request = $om->get(Http::class);
$snapshot = $om->get(KramKit\EuVat\Plugin\Storefront\LayoutSnapshot::class);
$serializer = $om->get(Magento\Framework\Serialize\Serializer\JsonHexTag::class);
$checkout = $om->create(Magento\Checkout\Block\Onepage::class);
$tree = ['components' => [
    'checkout' => ['children' => ['country_id' => ['dataScope' => 'shippingAddress.country_id']]],
    'checkoutProvider' => ['dictionaries' => ['country_id' => [['label' => __('France')]]]]
]];
$json = $snapshot->aroundGetJsLayout($checkout, function () use ($snapshot, $serializer, $tree) {
    $encoded = $serializer->serialize($tree);
    if ($snapshot->matching($encoded) !== $tree || $snapshot->matching($encoded . ' ') !== null) {
        throw new RuntimeException('Unexpected native checkout snapshot.');
    }

    return $encoded;
});
if ($snapshot->matching($json) !== null) {
    throw new RuntimeException('Checkout data remained after rendering.');
}
foreach ([
    Magento\Checkout\Block\Checkout\LayoutProcessor::class => 'process',
    Magento\Checkout\Block\Onepage::class => 'getJsLayout'
] as $target => $method) {
    $id = $method === 'process' ? 'kramkit_euvat_checkout_fields' : 'kramkit_euvat_checkout_json';
    $info = $plugins->getNext($target, $method);
    while (!in_array($id, $info[DefinitionInterface::LISTENER_AFTER] ?? [], true)
        && isset($info[DefinitionInterface::LISTENER_AROUND])) {
        $info = $plugins->getNext($target, $method, $info[DefinitionInterface::LISTENER_AROUND]);
    }
    if (!in_array($id, $info[DefinitionInterface::LISTENER_AFTER] ?? [], true)) {
        throw new RuntimeException('Missing checkout plugin in area configuration for ' . $target);
    }
    $plugin = $plugins->getPlugin($target, $id);
    $input = ['group' => ['children' => ['country_id' => ['dataScope' => 'custom.shipping.country_id']]]];
    $output = $method === 'process' ? $plugin->afterProcess(new stdClass(), $input)
        : json_decode($plugin->afterGetJsLayout(new stdClass(), json_encode($input)), true);
    if (($output['group']['children']['vat_id']['dataScope'] ?? '') !== 'custom.shipping.vat_id') {
        throw new RuntimeException('Missing checkout field for ' . $target);
    }
}
$dispatch = static function (string $action) use ($om): bool {
    $layout = $om->create(Magento\Framework\View\LayoutInterface::class);
    $om->get(Magento\Framework\Event\ManagerInterface::class)->dispatch('layout_load_before', [
        'full_action_name' => $action, 'layout' => $layout
    ]);
    return in_array('kramkit_euvat_assistant', $layout->getUpdate()->getHandles(), true);
};
foreach (['firecheckout_index_index', 'onestepcheckout_index_index', 'osc_index_index', 'amasty_checkout_index_index'] as $action) {
    if (!$dispatch($action)) {
        throw new RuntimeException('Assistant inclusion failed on ' . $action);
    }
}
foreach (['Amasty_Checkout', 'Aheadworks_OneStepCheckout', 'Mageplaza_Osc', 'Bss_OneStepCheckout',
    'Swissup_Firecheckout'] as $module) {
    $request->setControllerModule($module);
    try {
        if (!$dispatch('custom_checkout_index_index') || $dispatch('custom_checkout_address_save')) {
            throw new RuntimeException('Unexpected assistant inclusion for ' . $module);
        }
        $processor = $plugins->getPlugin(Magento\Checkout\Block\Checkout\LayoutProcessor::class, 'kramkit_euvat_checkout_fields');
        if ($processor->afterProcess(new stdClass(), $input) !== $input) {
            throw new RuntimeException('Vendor-managed field list was changed for ' . $module);
        }
    } finally {
        $request->setControllerModule('Magento_Checkout');
    }
}
if ($dispatch('cms_index_index')) {
    throw new RuntimeException('Assistant included on an unrelated page');
}
echo "Magento checkout DI, synthetic layouts and routing passed for store $store.\n";
