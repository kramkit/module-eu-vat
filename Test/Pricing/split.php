<?php

declare(strict_types=1);

namespace Magento\Tax\Api\Data { interface QuoteDetailsInterface
{
    public function getItems();

    public function setItems(?array $items = null);
} }

namespace Magento\Tax\Model { class TaxCalculation
{
} }

namespace {
    require __DIR__.'/../../Model/Pricing/ShippingAllocation.php';
    require __DIR__.'/../../Plugin/Pricing/SplitShipping.php';
    class D
    {
        public function __construct(public array $v = [])
        {
        }

        public function getData($k)
        {
            return $this->v[$k] ?? null;
        }

        public function __call($m, $a)
        {
            $key = lcfirst(substr($m, 3));
            if (str_starts_with($m, 'set')) {
                $this->v[$key] = $a[0];

                return $this;
            }

            return $this->v[$key] ?? null;
        }
    }
    class Q implements \Magento\Tax\Api\Data\QuoteDetailsInterface
    {
        public function __construct(public array $items)
        {
        }

        public function getItems()
        {
            return $this->items;
        }

        public function setItems(?array $items = null)
        {
            $this->items = $items ?? [];

            return $this;
        }
    }
    $shipping = new D(['type' => 'shipping','code' => 'shipping','quantity' => 1,'unitPrice' => 120,'discountAmount' => 12,'taxClassKey' => new D(['value' => 9])]);
    $registry = new \KramKit\EuVat\Model\Pricing\ShippingAllocation();
    $registry->set($shipping, 4, 5, 0.25);
    $plugin = new \KramKit\EuVat\Plugin\Pricing\SplitShipping($registry);
    $details = new Q([$shipping]);
    $calc = static function ($q) {
        $out = [];
        foreach ($q->getItems() as $item) {
            $raw = $item->getUnitPrice();
            $rate = $item->getTaxClassKey()->getValue() === 4 ? 10 : 20;
            $price = $item->getIsTaxIncluded() ? $raw / (1 + $rate / 100) : $raw;
            $out[$item->getCode()] = new D(['code' => $item->getCode(),'type' => 'shipping','price' => $price,'priceInclTax' => $price * (1 + $rate / 100),'rowTotal' => $price,'rowTotalInclTax' => $price * (1 + $rate / 100),'rowTax' => $price * $rate / 100,'taxableAmount' => $price,'discountAmount' => $item->getDiscountAmount(),'discountTaxCompensationAmount' => 0,'taxPercent' => $rate,'appliedTaxes' => [$rate => new D(['taxRateKey' => (string)$rate,'percent' => $rate,'amount' => $price * $rate / 100])]]);
        }

        return new D(['items' => $out]);
    };
    $result = $plugin->aroundCalculateTax(new \Magento\Tax\Model\TaxCalculation(), $calc, $details);
    $merged = $result->getItems()['shipping'];
    if (abs($merged->getRowTax() - 21) > 0.00001 || abs($merged->getRowTotal() - 120) > 0.00001 || abs($merged->getDiscountAmount() - 12) > 0.00001 || count($merged->getAppliedTaxes()) !== 2 || $details->getItems()[0] !== $shipping || $shipping->getTaxClassKey()->getValue() !== 9) {
        throw new \RuntimeException('Split or merge failed');
    }
    $shipping->setIsTaxIncluded(true);
    $included = $plugin->aroundCalculateTax(new \Magento\Tax\Model\TaxCalculation(), $calc, $details)->getItems()['shipping'];
    if (abs($included->getRowTotalInclTax() - 120) > 0.00001 || abs($included->getRowTax() - (120 - (30 / 1.1 + 90 / 1.2))) > 0.00001) {
        throw new \RuntimeException('Inclusive split failed');
    }

    try {
        $plugin->aroundCalculateTax(new \Magento\Tax\Model\TaxCalculation(), static function () {
            throw new \RuntimeException('native failure');
        }, $details);
    } catch (\RuntimeException $e) {
        if ($e->getMessage() !== 'native failure') {
            throw $e;
        }
    }
    if ($details->getItems()[0] !== $shipping) {
        throw new \RuntimeException('Input not restored');
    }
    $shipping->setIsTaxIncluded(false);
    $registry->setWeights($shipping, [4 => 1, 5 => 1, 6 => 2]);
    $multi = $plugin->aroundCalculateTax(new \Magento\Tax\Model\TaxCalculation(), $calc, $details)->getItems()['shipping'];
    if (abs($multi->getRowTotal() - 120) > 0.00001 || abs($multi->getRowTax() - 21) > 0.00001) {
        throw new \RuntimeException('Multiple class allocation failed');
    }
    $registry->setHighest($shipping, [4, 5]);
    $highest = $plugin->aroundCalculateTax(new \Magento\Tax\Model\TaxCalculation(), $calc, $details)->getItems()['shipping'];
    if ($highest->getTaxPercent() !== 20 || $shipping->getTaxClassKey()->getValue() !== 9) {
        throw new \RuntimeException('Destination rate selection failed');
    }
    $fee = (clone $shipping)->setType('payment_fee')->setCode('fee')->setAssociatedItemCode('quote')
        ->setUnitPrice(0)->setDiscountAmount(0);
    $repeated = new Q([$fee, $shipping, clone $fee]);
    $original = $repeated->getItems();
    $shipping->setIsTaxIncluded(false);
    $registry->setHighest($shipping, [4]);
    $subject = new \Magento\Tax\Model\TaxCalculation();
    $highest = $plugin->aroundCalculateTax($subject, $calc, $repeated)->getItems();
    if (abs($highest['shipping']->getRowTax() - 12) > 0.00001 || !isset($highest['fee'])) {
        throw new \RuntimeException('Repeated checkout fees changed the shipping rate');
    }
    $registry->setWeights($shipping, [4 => 1, 5 => 3]);
    $split = $plugin->aroundCalculateTax($subject, $calc, $repeated)->getItems();
    if (abs($split['shipping']->getRowTax() - 21) > 0.00001 || !isset($split['fee'])
        || $repeated->getItems() !== $original) {
        throw new \RuntimeException('Repeated checkout fees changed the shipping allocation');
    }
    foreach (['shipping', 'kramkit_shipping_0'] as $collision) {
        $conflict = new Q([$shipping, (clone $fee)->setCode($collision)]);
        $native = static fn ($request) => $request;
        if ($plugin->aroundCalculateTax($subject, $native, $conflict) !== $conflict) {
            throw new \RuntimeException('A reserved shipping code collision was ignored');
        }
    }
    echo "Split shipping checks passed\n";
}
