<?php

declare(strict_types=1);

namespace KramKit\EuVat\Model\Pricing;

use KramKit\EuVat\Model\Config;
use Magento\Customer\Model\Context as CustomerContext;
use Magento\Framework\App\Http\Context;
use Magento\Store\Model\StoreManagerInterface;

class DisplayMode
{
    private ?string $cachedSource = null;
    private ?array $cachedMap = null;

    public function __construct(private Config $config, private Context $context, private StoreManagerInterface $stores)
    {
    }

    public function resolve($store = null, string $area = 'catalog'): ?int
    {
        $storeId = (int)$this->stores->getStore($store)->getId();
        if (!$this->config->enabled($storeId)) {
            return null;
        }
        if (!in_array($area, ['catalog', 'shipping', 'cart', 'subtotal'], true)) {
            return null;
        }

        $source = $this->config->value('pricing/display_groups', $storeId);
        if (trim($source) === '') {
            return null;
        }
        if ($source !== $this->cachedSource) {
            $map = [];
            $valid = true;
            foreach (explode(',', $source) as $entry) {
                if (!preg_match('/^\s*(\d+)\s*:\s*([123])(?:\s*\/\s*([123])\s*\/\s*([123])\s*\/\s*([123]))?\s*$/D', $entry, $matches)) {
                    $valid = false;
                    break;
                }
                $id = ltrim($matches[1], '0');
                $id = $id === '' ? '0' : $id;
                if (isset($map[$id])) {
                    $valid = false;
                    break;
                }
                $map[$id] = [
                    'catalog' => (int)$matches[2],
                    'shipping' => (int)($matches[3] ?? $matches[2]),
                    'cart' => (int)($matches[4] ?? $matches[2]),
                    'subtotal' => (int)($matches[5] ?? $matches[2]),
                ];
            }
            $this->cachedSource = $source;
            $this->cachedMap = $valid ? $map : null;
        }

        if ($this->cachedMap === null) {
            return null;
        }

        $group = (string)(int)$this->context->getValue(CustomerContext::CONTEXT_GROUP);

        return $this->cachedMap[$group][$area] ?? null;
    }
}
