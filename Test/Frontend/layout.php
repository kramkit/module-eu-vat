<?php

declare(strict_types=1);

namespace Magento\Checkout\Block\Checkout {
    class LayoutProcessor
    {
    }
}

namespace Magento\Framework\Serialize\Serializer {
    class JsonHexTag
    {
    }
}

namespace Magento\Checkout\Block {
    class Onepage
    {
        public array $handles = ['checkout_index_index'];

        public function getLayout(): self
        {
            return $this;
        }

        public function getUpdate(): self
        {
            return $this;
        }

        public function getHandles(): array
        {
            return $this->handles;
        }
    }
}

namespace Magento\Framework\App\Request {
    class Http
    {
        public string $module = 'Magento_Checkout';
        public string $action = 'checkout_index_index';

        public function getControllerModule(): string
        {
            return $this->module;
        }

        public function getFullActionName(): string
        {
            return $this->action;
        }
    }
}

namespace Magento\Customer\Helper {
    class Address
    {
    }
}

namespace Magento\Store\Model {
    interface StoreManagerInterface
    {
    }
}

namespace KramKit\EuVat\Model {
    class Config
    {
        public bool $active = true;

        public function value(string $path, int $id): string
        {
            return 'company_vat';
        }

        public function enabled(int $id): bool
        {
            return $this->active;
        }
    }
}

namespace {
    require __DIR__ . '/../../Plugin/Storefront/CheckoutPage.php';
    require __DIR__ . '/../../Plugin/Storefront/LayoutSnapshot.php';
    require __DIR__ . '/../../Plugin/Storefront/AddressVisibility.php';
    require __DIR__ . '/../../Plugin/LayoutProcessor.php';
    $config = new \KramKit\EuVat\Model\Config();
    $stores = new class () implements \Magento\Store\Model\StoreManagerInterface {
        public function getId(): int
        {
            return 1;
        }

        public function getStore(): self
        {
            return $this;
        }
    };
    $request = new \Magento\Framework\App\Request\Http();
    $page = new \KramKit\EuVat\Plugin\Storefront\CheckoutPage($request);
    $snapshot = new \KramKit\EuVat\Plugin\Storefront\LayoutSnapshot();
    $plugin = new \KramKit\EuVat\Plugin\LayoutProcessor($config, $stores, $page, $snapshot);
    $visibility = new \KramKit\EuVat\Plugin\Storefront\AddressVisibility($config, $stores, $page);
    $address = new \Magento\Customer\Helper\Address();
    $subject = new \Magento\Checkout\Block\Checkout\LayoutProcessor();
    $checkout = new \Magento\Checkout\Block\Onepage();
    $serializer = new \Magento\Framework\Serialize\Serializer\JsonHexTag();
    $complete = ['components' => [
        'checkout' => ['children' => [
            'country_id' => ['dataScope' => 'shippingAddress.country_id'],
            'vat_id' => ['dataScope' => 'shippingAddress.vat_id', 'visible' => false],
        ]],
        'checkoutProvider' => ['dictionaries' => ['country_id' => [['label' => 'France']]]]
    ]];
    $encoded = json_encode($complete, JSON_HEX_TAG | JSON_THROW_ON_ERROR);
    $snapshot->afterSerialize($serializer, $encoded, $complete);
    if ($snapshot->matching($encoded) !== null) {
        throw new \RuntimeException('A layout escaped its rendering scope');
    }
    $snapshot->aroundGetJsLayout($checkout, function () use ($snapshot, $serializer, $complete, $encoded, $checkout, $plugin) {
        $snapshot->afterSerialize($serializer, $encoded, $complete);
        $changed = $complete;
        unset($changed['components']['checkout']['children']['vat_id']);
        $late = json_encode($changed, JSON_THROW_ON_ERROR);
        if ($snapshot->matching($encoded) !== $complete || $snapshot->matching($late) !== null
            || $plugin->afterGetJsLayout($checkout, $encoded) !== $encoded
            || !str_contains($plugin->afterGetJsLayout($checkout, $late), 'shippingAddress.vat_id')) {
            throw new \RuntimeException('The final checkout layout did not take precedence');
        }
        try {
            $snapshot->aroundGetJsLayout($checkout, function () use ($snapshot, $serializer, $late, $changed) {
                $snapshot->afterSerialize($serializer, $late, $changed);
                throw new \LogicException('Nested rendering failed');
            });
        } catch (\LogicException) {
            if ($snapshot->matching($encoded) !== $complete) {
                throw new \RuntimeException('Nested checkout did not release its layout');
            }
        }
        $changed['components']['custom'] = new \stdClass();
        $mixed = json_encode($changed, JSON_THROW_ON_ERROR);
        $snapshot->afterSerialize($serializer, $mixed, $changed);
        if ($snapshot->matching($mixed) !== null) {
            throw new \RuntimeException('An object layout must fall back to the serialized tree');
        }
    });
    if ($snapshot->matching($encoded) !== null) {
        throw new \RuntimeException('A previous block left its checkout data behind');
    }
    foreach (['shippingAddress', 'billingAddresscheckmo'] as $scope) {
        $layout = ['children' => ['country_id' => ['dataScope' => $scope . '.country_id'], 'company' => []]];
        $json = json_encode($layout, JSON_THROW_ON_ERROR);
        $checkout->handles = ['checkout_index_index'];
        if (!isset(json_decode($plugin->afterGetJsLayout($checkout, $json), true)['children']['vat_id'])) {
            throw new \RuntimeException('Native checkout lost its VAT field');
        }
        $checkout->handles[] = 'checkout_onestepcheckout_iosc';
        if ($plugin->afterGetJsLayout($checkout, $json) !== $json) {
            throw new \RuntimeException('A disabled address field was restored after checkout filtering');
        }
        $new = $plugin->afterProcess($subject, $layout);
        $field = $new['children']['vat_id'];
        $new['children']['vat_id']['sortOrder'] = 17;
        $new['children']['vat_id']['validation'] = ['required-entry' => true];
        $configured = json_encode($new, JSON_THROW_ON_ERROR);
        if ($plugin->afterGetJsLayout($checkout, $configured) !== $configured) {
            throw new \RuntimeException('Checkout field ordering or validation was overwritten');
        }
        if ($field['dataScope'] !== $scope . '.vat_id' || $field['config']['customScope'] !== $scope
            || $plugin->afterProcess($subject, $new) !== $new) {
            throw new \RuntimeException('VAT field binding failed');
        }
        $config->active = false;
        if ($plugin->afterProcess($subject, $layout) !== $layout) {
            throw new \RuntimeException('Disabled module changed the layout');
        }
        $config->active = true;
    }
    $external = new \stdClass();
    $layout = ['steps' => ['children' => ['region' => ['dataScope' => 'step.shipping.country_id', 'provider' => 'custom']]], 'empty' => (object)[]];
    $json = $plugin->afterGetJsLayout($external, json_encode($layout));
    $result = json_decode($json);
    $field = $result->steps->children->vat_id;
    if ($field->dataScope !== 'step.shipping.vat_id' || $field->provider !== 'custom' || !$result->empty instanceof \stdClass
        || $json !== $plugin->afterGetJsLayout($external, $json)) {
        throw new \RuntimeException('Serialized checkout layout mismatch');
    }
    $layout['steps']['children']['alternate'] = ['dataScope' => 'step.shipping.company_vat'];
    foreach ([$layout, json_encode($layout), 'invalid json', null] as $input) {
        if ($plugin->afterProcess($external, $input) !== $input) {
            throw new \RuntimeException('Custom VAT field duplicated or unexpected input changed');
        }
    }
    $fields = [
        'country_id' => ['dataScope' => 'shippingAddress.country_id', 'provider' => 'checkoutProvider'],
        'company' => ['dataScope' => 'shippingAddress.company']
    ];
    $native = ['children' => $fields];
    $provider = ['dictionaries' => ['region_id' => [
        ['label' => 'North', 'value' => '1', 'children' => $fields],
        ['label' => 'South', 'value' => '2', 'component' => 'Mageplaza_Osc/example']
    ]]];
    $tree = ['components' => ['checkoutProvider' => $provider, 'checkout' => [
        'children' => ['shipping' => $native, 'alternate' => $native]
    ]]];
    foreach ([$tree, json_encode($tree, JSON_THROW_ON_ERROR)] as $input) {
        $changed = $plugin->afterProcess($subject, $input);
        $components = (is_string($changed) ? json_decode($changed, true) : $changed)['components'];
        if ($components['checkoutProvider'] !== $provider
            || !isset($components['checkout']['children']['shipping']['children']['vat_id'])
            || !isset($components['checkout']['children']['alternate']['children']['vat_id'])
            || isset($tree['components']['checkout']['children']['shipping']['children']['vat_id'])) {
            throw new \RuntimeException('Expected independent field insertion with untouched provider dictionaries');
        }
    }
    foreach (['Amasty_Checkout', 'Aheadworks_OneStepCheckout', 'Mageplaza_Osc', 'Bss_OneStepCheckout',
        'Swissup_Firecheckout'] as $module) {
        $request->module = $module;
        $request->action = 'custom_checkout_index_index';
        $layout = ['children' => ['shipping' => $native, 'billing' => ['children' => [
            'country_id' => ['dataScope' => 'billingAddresscheckmo.country_id'],
            'vat_id' => ['dataScope' => 'billingAddresscheckmo.vat_id', 'visible' => false, 'sortOrder' => 17]
        ]]]];
        $json = json_encode($layout, JSON_THROW_ON_ERROR);
        if ($plugin->afterProcess($subject, $layout) !== $layout || $plugin->afterGetJsLayout($external, $json) !== $json
            || $visibility->afterIsVatAttributeVisible($address, false)
            || !$visibility->afterIsVatAttributeVisible($address, true)) {
            throw new \RuntimeException('Vendor field visibility or placement changed for ' . $module);
        }
        $request->module = 'Magento_Checkout';
        $request->action = 'checkout_index_index';
        $layout['children']['shipping']['component'] = $module . '/js/view/shipping';
        if ($plugin->afterProcess($subject, $layout) !== $layout) {
            throw new \RuntimeException('Core route fallback changed vendor layout for ' . $module);
        }
        $mixed = [
            'address' => (object)['children' => (object)$fields],
            'owner' => (object)['component' => $module . '/js/view/checkout']
        ];
        $snapshot = json_encode($mixed);
        if (json_encode($plugin->afterProcess($subject, $mixed)) !== $snapshot || json_encode($mixed) !== $snapshot) {
            throw new \RuntimeException('A late checkout component must preserve the original object tree.');
        }
    }
    $request->module = 'Onestepcheckout_Iosc';
    $request->action = 'onestepcheckout_index_index';
    if (!isset($plugin->afterProcess($subject, $native)['children']['vat_id'])
        || !$visibility->afterIsVatAttributeVisible($address, false)) {
        throw new \RuntimeException('Iosc must retain the native VAT field before checkout filtering');
    }
    echo "Synthetic storefront field bindings and vendor visibility passed\n";
    function __(string $message): string
    {
        return $message;
    }
}
