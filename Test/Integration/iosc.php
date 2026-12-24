<?php

declare(strict_types=1);

use Magento\Catalog\Api\ProductRepositoryInterface;
use Magento\Checkout\Model\Session;
use Magento\Framework\App\Bootstrap;
use Magento\Framework\App\ResourceConnection;
use Magento\Framework\App\State;
use Magento\Framework\ObjectManager\ConfigLoaderInterface;
use Magento\Quote\Api\CartRepositoryInterface;
use Magento\Quote\Model\Quote;
use Magento\Store\Model\StoreManagerInterface;
use Onestepcheckout\Iosc\Model\DataManager;

if (PHP_SAPI !== 'cli' || !getenv('KRAMKIT_MAGENTO_ROOT') || getenv('KRAMKIT_TEST_DB') !== 'disposable'
    || getenv('KRAMKIT_TEST_NETWORK') !== 'isolated' || !getenv('KRAMKIT_TEST_SKU') || !getenv('KRAMKIT_STORE')) {
    exit("Requires an isolated disposable store with Iosc enabled and a taxable test SKU.\n");
}
require getenv('KRAMKIT_MAGENTO_ROOT') . '/app/bootstrap.php';
$om = Bootstrap::create(BP, $_SERVER)->getObjectManager();
$om->get(State::class)->setAreaCode('frontend');
$om->configure($om->get(ConfigLoaderInterface::class)->load('frontend'));
$store = (int)getenv('KRAMKIT_STORE');
$om->get(StoreManagerInterface::class)->setCurrentStore($store);
$resource = $om->get(ResourceConnection::class);
$db = $resource->getConnection();
if ($resource->getConnection('checkout') !== $db || !class_exists(DataManager::class)
    || !$om->get(Onestepcheckout\Iosc\Helper\Data::class)->isEnabled()) {
    throw new RuntimeException('Enable Iosc on the test store and use one transactional database connection.');
}
$sku = getenv('KRAMKIT_TEST_SKU');
$address = static fn (string $country, string $postcode, string $vat): array => [
    'countryId' => $country, 'postcode' => $postcode, 'vatId' => $vat, 'firstname' => 'Test',
    'lastname' => 'Customer', 'company' => 'Example', 'street' => ['Example 1'], 'city' => 'Example',
    'telephone' => '00000000', 'same_as_billing' => 0, 'saveInAddressBook' => 0
];
$session = $om->get(Session::class);
$db->beginTransaction();
try {
    $product = $om->get(ProductRepositoryInterface::class)->get($sku, false, $store);
    $quote = $om->create(Quote::class)->setStoreId($store)->setCustomerIsGuest(true)->setCustomerGroupId(0);
    $quote->setCustomerEmail('checkout@example.invalid');
    if (!is_object($quote->addProduct($product, 1))) {
        throw new RuntimeException('The test SKU must be available as a single physical item.');
    }
    $om->get(CartRepositoryInterface::class)->save($quote);
    $session->replaceQuote($quote);
    $manager = $om->get(DataManager::class);
    $cases = [
        ['DE', '10115', 'DE12', 0.19],
        ['FR', '75012', 'FR12', 0.20],
        ['NL', '1012 AB', '', 0.21],
        ['DE', '10115', '', 0.19],
        ['DE', '10115', '', 0.19]
    ];
    foreach ($cases as [$country, $postcode, $vat, $rate]) {
        $response = $manager->process([
            'shippingAddress' => $address($country, $postcode, $vat),
            'billingAddress' => $address('FR', '75012', 'FR12'),
            'shippingMethod' => ['shipping_carrier_code' => 'flatrate', 'shipping_method_code' => 'flatrate'],
            'paymentMethod' => ['method' => 'checkmo']
        ]);
        if (empty($response['success']) || !empty($response['error'])) {
            throw new RuntimeException('The checkout rejected an address update.');
        }
        $rows = $db->fetchAssoc($db->select()->from($resource->getTableName('quote_address'), [
            'address_type', 'country_id', 'vat_id', 'subtotal', 'shipping_amount',
            'shipping_tax_amount', 'tax_amount', 'grand_total'
        ])->where('quote_id = ?', (int)$quote->getId()));
        $shipping = $rows['shipping'];
        $billing = $rows['billing'];
        if ($shipping['country_id'] !== $country || (string)$shipping['vat_id'] !== $vat
            || $billing['country_id'] !== 'FR' || $billing['vat_id'] !== 'FR12') {
            throw new RuntimeException('Shipping and billing VAT did not persist independently.');
        }
        $delivery = (float)$shipping['shipping_amount'];
        $subtotal = (float)$shipping['subtotal'];
        $shippingTax = round($delivery * $rate, 2);
        $tax = round($subtotal * $rate, 2) + $shippingTax;
        if ($delivery <= 0 || $subtotal <= 0 || abs($shipping['shipping_tax_amount'] - $shippingTax) > 0.005
            || abs($shipping['tax_amount'] - $tax) > 0.005
            || abs($shipping['grand_total'] - ($subtotal + $delivery + $tax)) > 0.005) {
            throw new RuntimeException('The persisted checkout totals differ from the configured test rates for ' . $country);
        }
    }
} finally {
    $db->rollBack();
}
echo "Iosc address persistence, VAT clearing, shipping and repeated totals passed. Changes rolled back.\n";
