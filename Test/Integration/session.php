<?php

declare(strict_types=1);

use KramKit\EuVat\Controller\Check\Index;
use KramKit\EuVat\Model\BuyerCheck;
use Magento\Framework\App\Bootstrap;
use Magento\Framework\App\Request\Http;
use Magento\Framework\App\Response\Http as Response;
use Magento\Framework\App\State;
use Magento\Framework\Data\Form\FormKey;
use Magento\Framework\ObjectManager\ConfigLoaderInterface;
use Magento\Store\Model\StoreManagerInterface;

if (PHP_SAPI !== 'cli' || !getenv('KRAMKIT_MAGENTO_ROOT') || getenv('KRAMKIT_TEST_DB') !== 'disposable') {
    exit("Use only with a disposable local Magento test database.\n");
}
require getenv('KRAMKIT_MAGENTO_ROOT') . '/app/bootstrap.php';
$om = Bootstrap::create(BP, $_SERVER)->getObjectManager();
$om->get(State::class)->setAreaCode('frontend');
$om->configure($om->get(ConfigLoaderInterface::class)->load('frontend'));
$store = (int)(getenv('KRAMKIT_STORE') ?: 1);
$om->get(StoreManagerInterface::class)->setCurrentStore($store);
$request = $om->get(Http::class);
$request->setMethod('POST')->setParam('country', 'DE')->setParam('vat', 'DE12');
$checks = new class extends BuyerCheck {
    public int $calls = 0;

    public function __construct()
    {
    }

    public function check(int $store, mixed $country, mixed $vat, bool $form = false): array
    {
        $this->calls++;
        if (session_status() === PHP_SESSION_ACTIVE || !$form || $country !== 'DE' || $vat !== 'DE12') {
            throw new RuntimeException('Session still locked or unexpected form data at lookup.');
        }

        return ['status' => 'malformed'];
    }
};
$controller = $om->create(Index::class, ['request' => $request, 'checks' => $checks]);
if (session_status() !== PHP_SESSION_ACTIVE && !session_start()) {
    throw new RuntimeException('Cannot open a local test session.');
}
$key = $om->get(FormKey::class)->getFormKey();
$request->setParam('form_key', 'invalid');
$response = $om->create(Response::class);
$controller->execute()->renderResult($response);
if ($response->getStatusCode() !== 403 || $checks->calls !== 0 || session_status() !== PHP_SESSION_ACTIVE) {
    throw new RuntimeException('The invalid form key did not stop the request before lookup.');
}
$request->setParam('form_key', $key);
$response = $om->create(Response::class);
$controller->execute()->renderResult($response);
if ($checks->calls !== 1 || json_decode($response->getBody(), true)['status'] !== 'malformed') {
    throw new RuntimeException('Unexpected result after session release. Enable live checks on the test store.');
}
echo "Form validation and session release before registry lookup passed for store $store.\n";
