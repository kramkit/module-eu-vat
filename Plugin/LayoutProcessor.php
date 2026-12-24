<?php

declare(strict_types=1);

namespace KramKit\EuVat\Plugin;

use KramKit\EuVat\Model\Config;
use KramKit\EuVat\Plugin\Storefront\CheckoutPage;
use KramKit\EuVat\Plugin\Storefront\LayoutSnapshot;
use Magento\Checkout\Block\Onepage;
use Magento\Store\Model\StoreManagerInterface;

/** Add the native VAT field to address groups in array or serialized checkout layouts. */
class LayoutProcessor
{
    public function __construct(
        private Config $config,
        private StoreManagerInterface $stores,
        private CheckoutPage $checkoutPage,
        private LayoutSnapshot $snapshot
    ) {
    }

    public function afterProcess(object $subject, mixed $result): mixed
    {
        return $this->adapt($result);
    }

    public function afterGetJsLayout(object $subject, mixed $result): mixed
    {
        // Iosc filters the native address fields after our early processor has run.
        // A missing field in its final layout is a merchant visibility decision.
        if ($subject instanceof Onepage && in_array(
            'checkout_onestepcheckout_iosc',
            $subject->getLayout()->getUpdate()->getHandles(),
            true
        )) {
            return $result;
        }

        return $this->adapt($result);
    }

    private function adapt(mixed $result): mixed
    {
        $store = (int)$this->stores->getStore()->getId();
        if (!$this->config->enabled($store) || $this->checkoutPage->managesAddressFields()) {
            return $result;
        }
        $json = is_string($result);
        if (!$json && !is_array($result)) {
            return $result;
        }
        $native = $json ? $this->snapshot->matching($result) : null;
        $layout = $json ? ($native ?? json_decode($result)) : $result;
        $aliases = preg_split('/\s*,\s*/', $this->config->value('field/aliases', $store), -1, PREG_SPLIT_NO_EMPTY);
        $aliases = array_merge(['vat_id', 'taxvat'], $aliases);
        if (!$this->visit($layout, $aliases)) {
            return $result;
        }
        // On late insertions the serialized tree is authoritative, including object and list shapes.
        if ($native !== null) {
            $layout = json_decode($result);
            if (!$this->visit($layout, $aliases)) {
                return $result;
            }
        }
        // Most layouts already have the field. Check ownership only before committing an insertion.
        if ($this->checkoutPage->hasManagedComponents($layout)) {
            return $result;
        }

        return $json ? json_encode($layout, JSON_HEX_TAG | JSON_HEX_AMP | JSON_THROW_ON_ERROR) : $layout;
    }

    private function visit(mixed &$node, array $aliases): bool
    {
        if (!is_array($node) && !$node instanceof \stdClass) {
            return false;
        }
        $changed = false;
        // Walk read-only branches without turning every option and label into a reference.
        foreach ($node as $key => $child) {
            if ($key === 'dictionaries' || (!is_array($child) && !$child instanceof \stdClass)) {
                continue;
            }
            $inserted = false;
            if ($key === 'children') {
                $field = $this->missingField((array)$child, $aliases);
                if ($field !== null) {
                    if (is_array($child)) {
                        $child['vat_id'] = $field;
                    } else {
                        $child = clone $child;
                        $child->vat_id = $field;
                    }
                    $inserted = true;
                }
            }
            if ($this->visit($child, $aliases) || $inserted) {
                if (is_array($node)) {
                    $node[$key] = $child;
                } else {
                    if (!$changed) {
                        $node = clone $node;
                    }
                    $node->{$key} = $child;
                }
                $changed = true;
            }
        }

        return $changed;
    }

    private function missingField(array $children, array $aliases): ?array
    {
        $country = null;
        foreach ($children as $name => $child) {
            $data = (array)$child;
            $scope = $data['dataScope'] ?? '';
            if (!is_string($scope)) {
                continue;
            }
            $terminal = substr($scope, (int)strrpos('.' . $scope, '.'));
            if (in_array($name, $aliases, true) || in_array($terminal, $aliases, true)) {
                return null;
            }
            if (str_ends_with($scope, '.country_id')) {
                if ($country !== null) {
                    return null;
                }
                $country = $data;
            }
        }
        if (!$country) {
            return null;
        }
        $prefix = substr($country['dataScope'], 0, -11);

        return [
            'component' => 'Magento_Ui/js/form/element/abstract',
            'config' => ['customScope' => $prefix, 'template' => 'ui/form/field', 'elementTmpl' => 'ui/form/element/input'],
            'dataScope' => $prefix . '.vat_id',
            'provider' => $country['provider'] ?? 'checkoutProvider',
            'label' => (string)__('VAT number'),
            'visible' => true,
            'sortOrder' => 75
        ];
    }
}
