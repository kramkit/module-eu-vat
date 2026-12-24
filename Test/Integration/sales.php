<?php

declare(strict_types=1);

use KramKit\EuVat\Model\Config;
use KramKit\EuVat\Model\Setup\Installer;
use Magento\Framework\App\Bootstrap;
use Magento\Framework\App\ResourceConnection;
use Magento\Framework\App\State;
use Magento\Store\Model\StoreManagerInterface;

// Run in a network-isolated process against a disposable single-connection database.
if (PHP_SAPI !== 'cli' || !getenv('KRAMKIT_MAGENTO_ROOT')
    || getenv('KRAMKIT_TEST_DB') !== 'disposable' || getenv('KRAMKIT_TEST_NETWORK') !== 'isolated'
    || !getenv('KRAMKIT_TEST_SKU')) {
    exit("Requires a disposable Magento database, network isolation and KRAMKIT_TEST_SKU.\n");
}
require getenv('KRAMKIT_MAGENTO_ROOT') . '/app/bootstrap.php';
$om = Bootstrap::create(BP, $_SERVER)->getObjectManager();
$om->get(State::class)->setAreaCode('frontend');
$om->configure($om->get(Magento\Framework\ObjectManager\ConfigLoaderInterface::class)->load('frontend'));
$storeId = (int)(getenv('KRAMKIT_STORE') ?: 1);
$om->get(StoreManagerInterface::class)->setCurrentStore($storeId);
$resource = $om->get(ResourceConnection::class);
$db = $resource->getConnection();
if ($resource->getConnection('sales') !== $db || $resource->getConnection('checkout') !== $db) {
    throw new RuntimeException('This test requires one database connection for all sales and quote writes.');
}
function verifySalesFixture(bool $condition, string $message): void
{
    if (!$condition) {
        throw new RuntimeException($message);
    }
}
// Limit observers to VAT evidence and the order review queue. This also prevents email and integration observers.
$manager = $om->get(Magento\Framework\Event\Manager::class);
$eventProperty = new ReflectionProperty(Magento\Framework\Event\Manager::class, '_eventConfig');
$originalEvents = $eventProperty->getValue($manager);
$eventProperty->setValue($manager, new class ($originalEvents) implements Magento\Framework\Event\ConfigInterface {
    public function __construct(private Magento\Framework\Event\ConfigInterface $original)
    {
    }
    public function getObservers($eventName)
    {
        if (!in_array($eventName, ['sales_model_service_quote_submit_before', 'sales_order_save_after'], true)) {
            return [];
        }
        return array_filter(
            $this->original->getObservers($eventName),
            static fn ($observer) =>
            in_array($observer['instance'] ?? '', [KramKit\EuVat\Observer\RecordOrder::class, KramKit\EuVat\Observer\QueueAlert::class], true)
        );
    }
});
$config = new class () implements Magento\Framework\App\Config\ScopeConfigInterface {
    public array $values = [
        'general/enabled' => 1, 'general/origin' => 'NL', 'general/apply' => 1,
        'general/address' => 'delivery', 'pricing/shipping_mode' => 'native'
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
(new ReflectionProperty(Config::class, 'scope'))->setValue($om->get(Config::class), $config);
$scope = $om->get(Magento\Framework\App\Config\ScopeConfigInterface::class);
verifySalesFixture($scope instanceof Magento\Framework\App\Config, 'Unexpected scope configuration implementation.');
$typesProperty = new ReflectionProperty(Magento\Framework\App\Config::class, 'types');
$types = $typesProperty->getValue($scope);
$types['system'] = new class ($types['system']) implements Magento\Framework\App\Config\ConfigTypeInterface {
    private array $overrides = [
        'payment/checkmo/active' => 1, 'carriers/freeshipping/active' => 1,
        'carriers/freeshipping/free_shipping_subtotal' => 0,
        'sales_email/order/enabled' => 0, 'sales_email/invoice/enabled' => 0,
        'sales_email/creditmemo/enabled' => 0,
    ];
    public function __construct(private Magento\Framework\App\Config\ConfigTypeInterface $original)
    {
    }
    public function get($path = '')
    {
        foreach ($this->overrides as $key => $value) {
            if (str_ends_with($path, '/' . $key)) {
                return $value;
            }
        }
        return $this->original->get($path);
    }
    public function clean()
    {
        $this->original->clean();
    }
};
$typesProperty->setValue($scope, $types);
$withAlerts = getenv('KRAMKIT_TEST_ALERTS') === 'yes';
if ($withAlerts) {
    $config->values['alerts/enabled'] = 1;
    $config->values['alerts/recipient'] = 'reviews@example.invalid';
    $config->values['validation/online'] = 0;
    (new ReflectionProperty(KramKit\EuVat\Model\Registry\Validator::class, 'config'))
        ->setValue($om->get(KramKit\EuVat\Model\Registry\Validator::class), $config);
}
$db->beginTransaction();
try {
    $prefix = 'Fixture ' . bin2hex(random_bytes(6));
    $classes = $om->get(Installer::class)->applyWithinTransaction(
        ['DE' => ['standard' => '19.0000', 'reduced' => '7.0000']],
        $prefix
    );
    $standard = (int)$classes[0]['product_class_id'];
    $config->values['classes/consumer'] = (int)$classes[0]['customer_class_id'];
    $product = $om->get(Magento\Catalog\Api\ProductRepositoryInterface::class)
        ->get((string)getenv('KRAMKIT_TEST_SKU'), false, $storeId, true);
    verifySalesFixture($product->getTypeId() === 'simple' && !$product->getIsVirtual(), 'A salable physical simple SKU is required.');
    $product->setTaxClassId($standard);
    $quote = $om->create(Magento\Quote\Model\Quote::class)->setStoreId($storeId);
    $quote->setCustomerIsGuest(true)->setCustomerGroupId(0)
        ->setCustomerEmail('fixture-' . bin2hex(random_bytes(6)) . '@example.invalid')
        ->setCustomerFirstname('Test')->setCustomerLastname('Customer');
    $item = $quote->addProduct($product, 1);
    verifySalesFixture(is_object($item), 'Could not add fixture product.');
    $address = [
        'firstname' => 'Test', 'lastname' => 'Customer', 'street' => ['Example 1'],
        'city' => 'Berlin', 'postcode' => '10115', 'country_id' => 'DE', 'telephone' => '00000000',
        'email' => $quote->getCustomerEmail()
    ];
    if ($withAlerts) {
        $config->values['classes/review'] = $config->values['classes/consumer'];
        $address['vat_id'] = 'DE123456789';
    }
    $quote->getBillingAddress()->addData($address);
    $shipping = $quote->getShippingAddress()->addData($address);
    $shipping->setCollectShippingRates(true)->collectShippingRates()->setShippingMethod('freeshipping_freeshipping');
    verifySalesFixture((bool)$shipping->getShippingRateByCode('freeshipping_freeshipping'), 'Free shipping rate unavailable.');
    $quote->setPaymentMethod('checkmo');
    $quote->getPayment()->setQuote($quote)->importData(['method' => 'checkmo']);
    $quote->setInventoryProcessed(false)->collectTotals();
    verifySalesFixture((float)$shipping->getTaxAmount() > 0, 'Expected German tax on the quote.');
    $om->get(Magento\Quote\Api\CartRepositoryInterface::class)->save($quote);
    $order = $om->get(Magento\Quote\Model\QuoteManagement::class)->submit($quote);
    verifySalesFixture($order && $order->getEntityId(), 'Order placement failed.');
    $evidence = json_decode((string)$order->getData('kramkit_vat_decision'), true, flags: JSON_THROW_ON_ERROR);
    $route = $withAlerts ? 'review' : 'consumer';
    $status = $withAlerts ? 'unchecked' : 'empty';
    verifySalesFixture(($evidence['route'] ?? null) === $route && !empty($evidence['applied']), 'Order evidence missing.');
    $audit = $om->get(KramKit\EuVat\Model\OrderAudit::class)->audit($storeId, 1);
    verifySalesFixture(
        $audit['applied_class']['matched'] === 1 && $audit['status_route'][$status][$route] === 1,
        'Persisted order evidence missing from the scoped audit.'
    );
    if ($withAlerts) {
        $table = $resource->getTableName('kramkit_euvat_alert', 'sales');
        $dispatcher = $om->get(KramKit\EuVat\Model\Alerts\Dispatcher::class);
        $capture = new class extends KramKit\EuVat\Model\Alerts\Mailer {
            public array $messages = [];
            public bool $fail = true;
            public function __construct() {}
            public function send(int $store, array $rows): void
            {
                if ($this->fail) {
                    throw new RuntimeException('Simulated delivery failure');
                }
                $this->messages[] = $rows;
            }
        };
        (new ReflectionProperty($dispatcher, 'mailer'))->setValue($dispatcher, $capture);
        $where = ['order_id = ?' => (int)$order->getEntityId()];
        $row = static fn () => $db->fetchRow($db->select()->from($table)->where('order_id = ?', (int)$order->getEntityId()));
        verifySalesFixture(($row()['reason'] ?? '') === 'unchecked', 'Missing offline order alert.');
        verifySalesFixture(
            (int)$db->fetchOne($db->select()->from($table, ['COUNT(*)'])) === 1,
            'Use a disposable database with an empty review queue.'
        );
        for ($attempt = 1; $attempt <= 5; $attempt++) {
            $db->update($table, ['due_at' => gmdate('Y-m-d H:i:s', time() - 10)], $where);
            $dispatcher->process($storeId);
            verifySalesFixture((int)$row()['attempts'] === $attempt, 'Unexpected retry count.');
        }
        verifySalesFixture($row()['status'] === 'failed', 'Retry limit failed.');
        $capture->fail = false;
        verifySalesFixture($dispatcher->process($storeId, true) === 1 && $dispatcher->process($storeId) === 0, 'Duplicate delivery.');
        $digest = $capture->messages[0][0];
        verifySalesFixture(count($capture->messages) === 1 && $digest['reason'] === 'unchecked'
            && $digest['increment_id'] === $order->getIncrementId() && !str_contains(json_encode($digest), 'DE123456789'),
            'Unexpected review digest contents.');
        $template = $om->create(Magento\Email\Model\Template::class);
        $message = $template->setDesignConfig(['area' => 'frontend', 'store' => $storeId])
            ->loadDefault('kramkit_vat_alert_digest')->getProcessedTemplate(['orders' => 'Order <sample>', 'count' => 1]);
        verifySalesFixture(str_contains($message, '&lt;sample&gt;') && !str_contains($message, '<sample>'), 'Digest escaping failed.');
        echo "Review queue, failure retries, redelivery, deduplication and template passed.\n";
    }
    $invoice = $om->get(Magento\Sales\Model\Service\InvoiceService::class)->prepareInvoice($order);
    $invoice->setRequestedCaptureCase(Magento\Sales\Model\Order\Invoice::CAPTURE_OFFLINE)->register();
    $om->create(Magento\Framework\DB\Transaction::class)->addObject($invoice)->addObject($order)->save();
    verifySalesFixture((bool)$invoice->getId(), 'Invoice was not saved.');
    $credit = $om->get(Magento\Sales\Model\Order\CreditmemoFactory::class)->createByOrder($order);
    $om->get(Magento\Sales\Model\Service\CreditmemoService::class)->refund($credit, true);
    verifySalesFixture((bool)$credit->getId(), 'Offline credit memo was not saved.');
    foreach ([[$invoice, Magento\Sales\Model\Order\Pdf\Invoice::class], [$credit, Magento\Sales\Model\Order\Pdf\Creditmemo::class]] as [$document, $pdfClass]) {
        $pdf = $om->get($pdfClass)->getPdf([$document])->render();
        verifySalesFixture(str_starts_with($pdf, '%PDF-'), 'PDF generation failed.');
    }
    verifySalesFixture(abs((float)$invoice->getTaxAmount() - (float)$order->getTaxAmount()) < 0.02, 'Invoice tax differs from order.');
    verifySalesFixture(abs((float)$credit->getTaxAmount() - (float)$order->getTaxAmount()) < 0.02, 'Credit memo tax differs from order.');
    echo "Order evidence, offline invoice, credit memo and PDF generation passed.\n";
} finally {
    $db->rollBack();
}
echo "Sales fixture transaction rolled back.\n";
