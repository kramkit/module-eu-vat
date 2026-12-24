<?php

declare(strict_types=1);

namespace KramKit\EuVat\Model { class Config
{
    public array $values = [];

    public function enabled(int $id): bool
    {
        return true;
    }

    public function value(string $key, int $id): string
    {
        return $this->values[$key] ?? '';
    }
} }

namespace Magento\Quote\Api\Data { interface ShippingAssignmentInterface
{
    public function getShipping();

    public function getItems();
} }

namespace Magento\Quote\Model\Quote\Address { class Total
{
} }

namespace Magento\Tax\Model\Sales\Total\Quote { class CommonTaxCollector
{
} }

namespace {
    require __DIR__ . '/../../Model/Pricing/ShippingAllocation.php';
    require __DIR__ . '/../../Plugin/Pricing/ShippingClass.php';
    require __DIR__ . '/../../Model/Pricing/NetValue.php';
    class Node
    {
        public function __construct(public array $data = [])
        {
        }

        public function __call($method, $args)
        {
            $key = lcfirst(substr($method, str_starts_with($method, 'is') ? 2 : 3));
            if (str_starts_with($method, 'set')) {
                $this->data[$key] = $args[0];

                return $this;
            }

            return $this->data[$key] ?? null;
        }
    }
    class Assignment implements \Magento\Quote\Api\Data\ShippingAssignmentInterface
    {
        public function __construct(public $shipping, public $items)
        {
        }

        public function getShipping()
        {
            return $this->shipping;
        }

        public function getItems()
        {
            return $this->items;
        }
    }
    $config = new \KramKit\EuVat\Model\Config();
    $config->values = ['pricing/shipping_mode' => 'majority', 'pricing/reduced_class' => '4', 'pricing/standard_class' => '5'];
    $plugin = new \KramKit\EuVat\Plugin\Pricing\ShippingClass($config, new \KramKit\EuVat\Model\Pricing\ShippingAllocation());
    $shipping = new Node(['address' => new Node(['quote' => new Node(['storeId' => 1])])]);
    $line = static fn ($class, $amount) => new Node(['product' => new Node(['taxClassId' => $class]), 'baseRowTotal' => $amount]);
    $run = static function ($items) use ($plugin, $shipping) {
        $key = new Node(['value' => 9]);
        $result = new Node(['taxClassKey' => $key]);
        $plugin->afterGetShippingDataObject(new \Magento\Tax\Model\Sales\Total\Quote\CommonTaxCollector(), $result, new Assignment($shipping, $items), new \Magento\Quote\Model\Quote\Address\Total(), true);

        return $key->data['value'];
    };
    $checks = [[$run([$line(4, 20), $line(5, 10)]), 4], [$run([$line(4, 10), $line(5, 10)]), 5], [$run([$line(6, 10)]), 6]];
    $checks[] = [$run([$line(0, 40), $line(5, 5)]), 0];
    $checks[] = [$run([$line(null, 40), $line(5, 5)]), 9];
    $gross = $line(4, 100)->setBasePriceInclTax(119)->setBaseRowTotalInclTax(119)
        ->setBaseDiscountCalculationPrice(119)->setBaseDiscountAmount(59.5);
    $checks[] = [$run([$gross, $line(5, 45)]), 4];
    $gross->setBaseDiscountCalculationPrice(100);
    $checks[] = [$run([$gross, $line(5, 45)]), 5];
    $gross->setBaseDiscountCalculationPrice(119)->setBaseDiscountAmount(119);
    $checks[] = [$run([$gross, $line(5, 30)]), 5];
    $config->values['pricing/shipping_mode'] = 'quantity';
    $many = $line(6, 1);
    $many->setQty(3);
    $few = $line(4, 100);
    $few->setQty(1);
    $checks[] = [$run([$many, $few]), 6];
    $parent = $line(5, 0);
    $parent->setQty(2)->setHasChildren(true)->setChildrenCalculated(true);
    $child = $line(4, 20);
    $child->setQty(2)->setParentItem($parent);
    $checks[] = [$run([$parent, $child, $many]), 4];
    $config->values['pricing/shipping_mode'] = 'all';
    $checks[] = [$run([$line(4, 10), $line(5, 0)]), 5];
    $config->values['pricing/shipping_mode'] = 'proportional';
    $checks[] = [$run([$line(4, 10)]), 4];
    foreach ($checks as [$actual, $expected]) {
        if ($actual !== $expected) {
            throw new \RuntimeException("Expected $expected, got $actual");
        }
    }
    echo "Shipping selection checks passed\n";
}
