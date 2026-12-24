<?php

declare(strict_types=1);

use KramKit\EuVat\Model\Config;
use KramKit\EuVat\Model\Pricing\ShippingAllocation;
use KramKit\EuVat\Model\Setup\Installer;
use Magento\Framework\App\Bootstrap;
use Magento\Framework\App\ResourceConnection;
use Magento\Framework\App\State;
use Magento\Store\Model\StoreManagerInterface;
use Magento\Tax\Api\Data\QuoteDetailsInterface;
use Magento\Tax\Api\Data\QuoteDetailsItemInterface;
use Magento\Tax\Api\Data\TaxClassKeyInterface;
use Magento\Tax\Api\TaxCalculationInterface;

if (PHP_SAPI !== 'cli' || !getenv('KRAMKIT_MAGENTO_ROOT') || getenv('KRAMKIT_TEST_DB') !== 'disposable') {
    exit("Use only with a disposable local Magento test database.\n");
}
require getenv('KRAMKIT_MAGENTO_ROOT') . '/app/bootstrap.php';
$om = Bootstrap::create(BP, $_SERVER)->getObjectManager();
$om->get(State::class)->setAreaCode('frontend');
$om->configure($om->get(Magento\Framework\ObjectManager\ConfigLoaderInterface::class)->load('frontend'));
$storeId = (int)(getenv('KRAMKIT_STORE') ?: 1);
$om->get(StoreManagerInterface::class)->setCurrentStore($storeId);
$db = $om->get(ResourceConnection::class)->getConnection();
function verifyVatFixture(bool $condition, string $message): void
{
    if (!$condition) {
        throw new RuntimeException($message);
    }
}
$config = new class () implements Magento\Framework\App\Config\ScopeConfigInterface {
    public array $values = [
        'general/enabled' => 1, 'general/origin' => 'NL', 'general/apply' => 1,
        'general/address' => 'delivery', 'pricing/display_groups' => '0:3'
    ];

    public function getValue($path, $scopeType = 'default', $scopeCode = null)
    {
        return $this->values[str_replace('kramkit_euvat/', '', $path)] ?? '';
    }

    public function isSetFlag($path, $scopeType = 'default', $scopeCode = null)
    {
        return (bool)$this->getValue($path);
    }
};
// Replace only this process's module settings, including when generated DI is active.
(new ReflectionProperty(Config::class, 'scope'))->setValue($om->get(Config::class), $config);
$db->beginTransaction();

try {
    $setup = $om->get(Installer::class);
    $rates = ['DE' => ['standard' => '19.0000', 'reduced' => '7.0000']];
    $mappings = $setup->apply($rates);
    verifyVatFixture($mappings === $setup->apply($rates), 'Repeated setup changed the mapping');
    [$standard, $reduced] = array_column($mappings, 'product_class_id');
    $customer = $mappings[0]['customer_class_id'];
    $config->values['classes/consumer'] = $customer;
    $key = static fn (int $id) => $om->create(TaxClassKeyInterface::class)
        ->setType(TaxClassKeyInterface::TYPE_ID)->setValue($id);
    $address = $om->create(Magento\Customer\Api\Data\AddressInterface::class)->setCountryId('DE')->setPostcode('10115');
    $calculator = $om->get(TaxCalculationInterface::class);
    foreach ([false, true] as $inclusive) {
        $shipping = $om->create(QuoteDetailsItemInterface::class)
            ->setCode('shipping')->setType('shipping')->setTaxClassKey($key($standard))
            ->setUnitPrice(100)->setQuantity(1)->setDiscountAmount(0)->setIsTaxIncluded($inclusive);
        $om->get(ShippingAllocation::class)->set($shipping, $reduced, $standard, 0.4);
        $details = $om->create(QuoteDetailsInterface::class)->setBillingAddress($address)
            ->setShippingAddress($address)->setCustomerTaxClassKey($key($customer))->setItems([$shipping]);
        $result = $calculator->calculateTax($details, $storeId);
        $line = $result->getItems()['shipping'];
        $parts = [];
        foreach ([[$reduced, 40], [$standard, 60]] as [$productClass, $value]) {
            $parts[] = (clone $shipping)->setCode('control_' . $productClass)
                ->setTaxClassKey($key($productClass))->setUnitPrice($value);
        }
        $expected = $calculator->calculateTax((clone $details)->setItems($parts), $storeId)->getTaxAmount();
        verifyVatFixture($inclusive || abs($expected - 14.20) < .001, 'Unexpected net control tax');
        verifyVatFixture(abs($line->getRowTax() - $expected) < 0.011, 'Unexpected shipping VAT ' . $line->getRowTax());
        verifyVatFixture(count($line->getAppliedTaxes()) === 2, 'Expected two shipping rate rows');
        verifyVatFixture(abs($result->getTaxAmount() - $line->getRowTax()) < 0.001, 'Tax total differs from its single line');
        verifyVatFixture($details->getItems() === [$shipping], 'Original shipping input was not restored');
        $allocation = $om->get(ShippingAllocation::class);
        $allocation->setHighest($shipping, [$reduced, $standard]);
        $highest = $calculator->calculateTax($details, $storeId)->getItems()['shipping'];
        verifyVatFixture(abs((float)$highest->getTaxPercent() - 19) < 0.001, 'Highest shipping rate failed');
        $allocation->setWeights($shipping, [$reduced => 2, $standard => 3]);
        $weighted = $calculator->calculateTax($details, $storeId)->getItems()['shipping'];
        verifyVatFixture(abs($weighted->getRowTax() - $expected) < .011, 'Weighted rates differ from native control');
        if (!$inclusive) {
            $allocation->setWeights($shipping, [0 => 1, $standard => 1]);
            $mixed = $calculator->calculateTax($details, $storeId)->getItems()['shipping'];
            verifyVatFixture(abs($mixed->getRowTax() - 9.5) < .011, 'Zero-class split differs from native control');
        }
        echo $inclusive ? "Gross " : "Net ";
        echo 'shipping tax ' . $line->getRowTax() . "\n";
    }
    $modes = $om->get(Magento\Tax\Model\TaxConfigProvider::class)->getConfig();
    foreach (['reviewShippingDisplayMode','reviewItemPriceDisplayMode','reviewTotalsDisplayMode'] as $name) {
        verifyVatFixture($modes[$name] === 'both', 'Price display failed for ' . $name . ' = ' . $modes[$name]);
    }
    $config->values['pricing/display_groups'] = '0:3/1/2/3';
    $modes = $om->get(Magento\Tax\Model\TaxConfigProvider::class)->getConfig();
    verifyVatFixture($modes['reviewShippingDisplayMode'] === 'excluding'
        && $modes['reviewItemPriceDisplayMode'] === 'including'
        && $modes['reviewTotalsDisplayMode'] === 'both', 'Split display failed');
    echo "Checkout display modes passed\n";
    $sku = getenv('KRAMKIT_TEST_SKU');
    if ($sku) {
        $product = $om->get(Magento\Catalog\Api\ProductRepositoryInterface::class)->get($sku, false, $storeId, true);
        $quote = $om->create(Magento\Quote\Model\Quote::class)->setStoreId($storeId)->setCustomerGroupId(0);
        $item = $quote->addProduct($product, 1);
        verifyVatFixture(is_object($item), 'Test SKU must be available as a simple product');
        $item->getProduct()->setTaxClassId($standard);
        $quote->getShippingAddress()->setCountryId('DE')->setPostcode('10115');
        $quote->getBillingAddress()->setCountryId('NL')->setPostcode('1011 AB');
        $quote->collectTotals();
        $ship = $quote->getShippingAddress();
        verifyVatFixture((int)$ship->getData('kramkit_calculated_class') === $customer, 'Tax class not selected');
        verifyVatFixture((float)$ship->getTaxAmount() > 0, 'No native product tax');
        verifyVatFixture((int)$quote->getCustomerTaxClassId() !== $customer, 'Leaked tax class');
        echo 'Quote tax ' . $ship->getTaxAmount() . "\n";
        $order = $om->create(Magento\Sales\Model\Order::class)->setTaxAmount($ship->getTaxAmount());
        $event = new Magento\Framework\Event(['order' => $order,'quote' => $quote]);
        $om->get(KramKit\EuVat\Observer\RecordOrder::class)->execute(new Magento\Framework\Event\Observer(['event' => $event]));
        $record = json_decode($order->getData('kramkit_vat_decision'), true, flags: JSON_THROW_ON_ERROR);
        verifyVatFixture($record['route'] === 'consumer' && $record['applied'], 'Missing evidence');
        $fake = new class () extends KramKit\EuVat\Model\Registry\Validator {
            public function __construct()
            {
            }
            public function check(string $country, string $vat, int $storeId, bool $force = false): array
            {
                return ['status' => $vat === 'test' ? 'valid' : 'malformed', 'reference' => 'test-only'];
            }
        };
        $decisions = $om->get(KramKit\EuVat\Model\Policy\QuoteDecision::class);
        (new ReflectionProperty($decisions, 'registry'))->setValue($decisions, $fake);
        $config->values['field/requirement'] = 'required';
        try {
            $decisions->resolve($quote, $ship, true);
            throw new RuntimeException('An empty number passed mandatory checkout validation');
        } catch (Magento\Framework\Exception\LocalizedException $e) {
            verifyVatFixture(str_contains($e->getMessage(), 'Enter a VAT'), 'Unexpected validation message');
        }
        unset($config->values['field/requirement']);
        $config->values['classes/union'] = (int)$quote->getCustomerTaxClassId();
        $config->values['general/note'] = 'Test note';
        $ship->setVatId('test');
        $quote->setTotalsCollectedFlag(false)->collectTotals();
        verifyVatFixture((float)$ship->getTaxAmount() === 0.0, 'Fixture class should have no matching German rate');
        $order->setTaxAmount($ship->getTaxAmount());
        $om->get(KramKit\EuVat\Observer\RecordOrder::class)->execute(new Magento\Framework\Event\Observer(['event' => $event]));
        $record = json_decode($order->getData('kramkit_vat_decision'), true, flags: JSON_THROW_ON_ERROR);
        verifyVatFixture($record['route'] === 'union' && $record['reference'] === 'test-only', 'Confirmed route failed');
        $pdf = $om->create(KramKit\EuVat\Model\PdfNote::class)->setOrder($order);
        verifyVatFixture($pdf->canDisplay() && $pdf->getTotalsForDisplay()[0]['label'] === 'Test note', 'PDF note failed');
        echo "Synthetic registration and PDF note passed\n";
        $config->values['limits/native_groups'] = '0';
        verifyVatFixture($decisions->resolve($quote)['route'] === 'native', 'Guest group override failed');
        unset($config->values['limits/native_groups']);
        $config->values['field/consistency'] = 1;
        $quote->getBillingAddress()->setVatId('NL123456789B01');
        try {
            $decisions->resolve($quote, null, true);
            throw new RuntimeException('Conflicting registrations passed checkout');
        } catch (Magento\Framework\Exception\LocalizedException $e) {
            verifyVatFixture(str_contains($e->getMessage(), 'same registration'), 'Unexpected conflict');
        }
        $config->values['general/address'] = 'billing';
        $config->values['classes/corridor'] = $customer;
        $config->values['limits/corridors'] = 'NL>BE>DE';
        $ship->setVatId('');
        $quote->getBillingAddress()->setVatId('test')->setCountryId('BE');
        $corridor = $decisions->resolve($quote);
        verifyVatFixture($corridor['route'] === 'corridor' && $corridor['applied'], 'Approved route failed');
        $quote->getBillingAddress()->setVatId('')->setCountryId('NL');
        $config->values['general/address'] = 'delivery';
        $ship->setVatId('DE12');
        $quote->setTotalsCollectedFlag(false)->collectTotals();
        verifyVatFixture((int)$ship->getData('kramkit_calculated_class') === 0, 'Stale customer tax class');
        $config->values['field/enforcement'] = 'reject';

        try {
            $om->get(KramKit\EuVat\Model\Policy\QuoteDecision::class)->resolve($quote, null, true);

            throw new RuntimeException('Invalid number passed enforcement');
        } catch (Magento\Framework\Exception\LocalizedException $e) {
            echo "Order evidence, reset and enforcement passed\n";
        }
    }
    if (getenv('KRAMKIT_TEST_CUSTOMER') === 'yes') {
        $config->values += [
            'review/watch' => 1, 'review/assign' => 1, 'review/managed' => '1,2',
            'review/groups' => 'domestic:1,union:1,consumer:1,review:2,foreign:1'
        ];
        $customers = $om->get(Magento\Customer\Api\CustomerRepositoryInterface::class);
        $addresses = $om->get(Magento\Customer\Api\AddressRepositoryInterface::class);
        $customer = $om->create(Magento\Customer\Api\Data\CustomerInterface::class)
            ->setEmail('vat-' . bin2hex(random_bytes(6)) . '@example.invalid')->setFirstname('Verena')->setLastname('Test')
            ->setStoreId($storeId)->setWebsiteId((int)$om->get(StoreManagerInterface::class)->getStore($storeId)->getWebsiteId())
            ->setGroupId(1)->setDisableAutoGroupChange(0);
        $customer = $customers->save($customer);
        $address = $om->create(Magento\Customer\Api\Data\AddressInterface::class)->setCustomerId($customer->getId())
            ->setFirstname('Verena')->setLastname('Test')->setCountryId('NL')->setCity('Amsterdam')
            ->setTelephone('00000000')->setStreet(['Test 1'])->setPostcode('1011 AB')->setIsDefaultBilling(true)
            ->setVatId('DE12');
        $address = $addresses->save($address);
        $queue = $om->get(KramKit\EuVat\Model\Review\Queue::class);
        $checked = $queue->recheck($storeId, (int)$address->getId());
        verifyVatFixture($checked['status'] === 'mismatch', 'Review did not detect mismatch');
        verifyVatFixture((int)$customers->getById($customer->getId())->getGroupId() === 2, 'Managed group not updated');
        $addresses->save($address->setVatId(''));
        verifyVatFixture((int)$customers->getById($customer->getId())->getGroupId() === 1, 'Removal did not restore fallback group');
        echo "Recheck and managed billing group passed\n";
    }
} finally {
    $db->rollBack();
}
echo "Temporary tax configuration rolled back\n";
