<?php

declare(strict_types=1);

namespace KramKit\EuVat\Model { class Config
{
    public bool $on = true;
    public string $map = '';
    public array $maps = [];

    public function enabled(int $id): bool
    {
        return $this->on;
    }

    public function value(string $key, int $id): string
    {
        return $this->maps[$id] ?? $this->map;
    }
} }

namespace Magento\Customer\Model { class Context
{
    public const CONTEXT_GROUP = 'customer_group';
} }

namespace Magento\Framework\App\Http { class Context
{
    public int $group = 0;
    public int $reads = 0;

    public function getValue($key)
    {
        $this->reads++;

        return $this->group;
    }
} }

namespace Magento\Store\Model { interface StoreManagerInterface
{
    public function getStore($store = null);
} }

namespace Magento\Tax\Model { class Config
{
} }

namespace {
    require __DIR__ . '/../../Model/Pricing/DisplayMode.php';
    require __DIR__ . '/../../Plugin/Pricing/Display.php';
    class Stores implements \Magento\Store\Model\StoreManagerInterface
    {
        public int $id = 1;

        public function getStore($store = null)
        {
            return new class ($store ?? $this->id) {
                public function __construct(private int $id)
                {
                }

                public function getId()
                {
                    return $this->id;
                }
            };
        }
    }
    $config = new \KramKit\EuVat\Model\Config();
    $context = new \Magento\Framework\App\Http\Context();
    $stores = new Stores();
    $mode = new \KramKit\EuVat\Model\Pricing\DisplayMode($config, $context, $stores);
    if ($mode->resolve() !== null || $context->reads !== 0) {
        throw new \RuntimeException('Empty mapping should return before reading customer group');
    }
    $config->map = '0:2,1:3,2:1';
    $context->group = 1;
    if ($mode->resolve() !== 3) {
        throw new \RuntimeException('Group mapping failed');
    }
    $config->map = '0:3/1/2/3, 1:2/3/1/2';
    $context->group = 0;
    $plugin = new \KramKit\EuVat\Plugin\Pricing\Display($mode);
    $native = new \Magento\Tax\Model\Config();
    $checks = [
        [$plugin->afterGetPriceDisplayType($native, 1), 3],
        [$plugin->afterGetShippingPriceDisplayType($native, 3), 1],
        [$plugin->afterDisplayCartShippingExclTax($native, false), true],
        [$plugin->afterDisplayCartShippingBoth($native, true), false],
        [$plugin->afterDisplayCartPricesInclTax($native, false), true],
        [$plugin->afterDisplayCartPricesBoth($native, true), false],
        [$plugin->afterDisplayCartSubtotalBoth($native, false), true],
        [$plugin->afterDisplayCartSubtotalInclTax($native, true), false],
    ];
    foreach ($checks as [$actual, $expected]) {
        if ($actual !== $expected) {
            throw new \RuntimeException('Area display mapping failed');
        }
    }
    $context->group = 1;
    if ($mode->resolve(null, 'shipping') !== 3 || $mode->resolve(null, 'cart') !== 1) {
        throw new \RuntimeException('Cached mapping did not follow the current area');
    }
    $context->group = 0;
    if ($mode->resolve(null, 'catalog') !== 3) {
        throw new \RuntimeException('Cached mapping did not follow the current group');
    }
    foreach (['0:1/2/3', '0:1/2/3/4', '0:1/2/3/2/1', '0:1,00:2', '0:2,1:bad', '0:2,'] as $invalid) {
        $config->map = $invalid;
        if ($mode->resolve() !== null || $plugin->afterDisplayCartShippingBoth($native, true) !== true) {
            throw new \RuntimeException('Malformed mapping changed Magento settings: ' . $invalid);
        }
    }
    $config->map = '1:2';
    if ($mode->resolve() !== null) {
        throw new \RuntimeException('Unmapped group changed Magento settings');
    }
    $context->group = 1;
    $config->map = '1:2,1:3';
    if ($mode->resolve() !== null) {
        throw new \RuntimeException('Duplicate mapping accepted');
    }
    $config->map = '1:2';
    $context->group = 1;
    if ($mode->resolve() !== 2) {
        throw new \RuntimeException('Updated mapping was not read');
    }
    $stores->id = 2;
    $config->maps[2] = '1:3';
    if ($mode->resolve() !== 3) {
        throw new \RuntimeException('Store-specific mapping was not read');
    }
    $stores->id = 1;
    if ($mode->resolve() !== 2) {
        throw new \RuntimeException('Switching stores reused the wrong mapping');
    }
    $config->on = false;
    if ($mode->resolve() !== null) {
        throw new \RuntimeException('Disabled module changed display');
    }
    echo "Display mapping checks passed\n";
}
