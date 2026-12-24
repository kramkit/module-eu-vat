<?php

declare(strict_types=1);

namespace Magento\Quote\Model\Quote {
    class TotalsCollector {}
    class Address
    {
        public array $data = ['address_type' => 'shipping', 'country_id' => 'DE'];
        public function getCountryId() { return $this->data['country_id']; }
        public function getAddressType() { return $this->data['address_type']; }
        public function getVatId() { return $this->data['vat_id'] ?? null; }
        public function getPostcode() { return $this->data['postcode'] ?? ''; }
        public function setData($key, $value) { $this->data[$key] = $value; }
        public function unsetData($key) { unset($this->data[$key]); }
    }
}

namespace Magento\Quote\Model {
    class Quote
    {
        public int $group = 0;
        public function __construct(public Quote\Address $billing) {}
        public function getBillingAddress() { return $this->billing; }
        public function getStoreId() { return 1; }
        public function getCustomerGroupId() { return $this->group; }
        public function getIsMultiShipping() { return false; }
        public function isVirtual() { return false; }
    }
}

namespace KramKit\EuVat\Model {
    class Config
    {
        public array $flags = ['general/apply' => true];
        public function enabled($store) { return true; }
        public function flag($path, $store) { return $this->flags[$path] ?? false; }
    }
}

namespace KramKit\EuVat\Model\Policy {
    class QuoteDecision
    {
        public int $calls = 0;
        public function resolve($quote, $address)
        {
            return ['applied' => true, 'route' => 'consumer', 'class' => ++$this->calls];
        }
    }
}

namespace {
    use Magento\Quote\Model\Quote;
    use Magento\Quote\Model\Quote\Address;
    use Magento\Quote\Model\Quote\TotalsCollector;

    require __DIR__ . '/../../Plugin/QuoteTax.php';
    $config = new KramKit\EuVat\Model\Config();
    $decisions = new KramKit\EuVat\Model\Policy\QuoteDecision();
    $plugin = new KramKit\EuVat\Plugin\QuoteTax($config, $decisions);
    $bill = new Address();
    $bill->data['address_type'] = 'billing';
    $quote = new Quote($bill);
    $address = new Address();
    $collect = static fn ($callback) => $plugin->aroundCollectAddressTotals(
        new TotalsCollector(), $callback, $quote, $address
    );
    $read = static fn () => $plugin->afterGetCustomerTaxClassId($quote, 900);
    $expect = static function (int $class) use ($read): void {
        if ($read() !== $class) {
            throw new RuntimeException('Unexpected tax class read, expected ' . $class);
        }
    };
    $collect(static function () use ($expect, $bill, $address, $quote, $collect) {
        for ($i = 0; $i < 10; $i++) {
            $expect(1);
        }
        $address->setData('postcode', '10115');
        $expect(2);
        $bill->setData('country_id', 'FR');
        $expect(3);
        $quote->group = 2;
        $expect(4);
        $collect(static function () use ($expect) {
            $expect(5);
            $expect(5);
        });
        $expect(4);
        $bill->setData('vat_id', 'FR12');
        $expect(6);
        $expect(7);
        $bill->setData('vat_id', '');
        $expect(8);
        $address->setData('vat_id', '0');
        $expect(9);
        $expect(10);
        $address->unsetData('vat_id');
    });
    $expect(900);
    foreach (['limits/ioss', 'limits/uk'] as $limit) {
        $config->flags[$limit] = true;
        $collect(static function () use ($read) {
            if ($read() === $read()) {
                throw new RuntimeException('Import threshold decisions must follow changing amounts.');
            }
        });
        $config->flags[$limit] = false;
    }
    try {
        $collect(static function () use ($expect) {
            $expect(15);
            throw new LogicException('Simulated collector failure');
        });
    } catch (LogicException) {
        $expect(900);
    }
    $collect(static fn () => $expect(16));
    echo "Address totals reuse and invalidation passed.\n";
}
