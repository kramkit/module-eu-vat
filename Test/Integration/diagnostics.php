<?php

declare(strict_types=1);

use KramKit\EuVat\Controller\Adminhtml\Diagnostics\Index;
use KramKit\EuVat\Controller\Adminhtml\Diagnostics\Probe;
use Magento\Framework\App\Bootstrap;
use Magento\Framework\App\RequestInterface;
use Magento\Framework\App\State;
use Magento\Framework\ObjectManager\ConfigLoaderInterface;

if (PHP_SAPI !== 'cli' || !getenv('KRAMKIT_MAGENTO_ROOT') || getenv('KRAMKIT_TEST_DB') !== 'disposable') {
    exit("Use only with a disposable local Magento test database.\n");
}
require getenv('KRAMKIT_MAGENTO_ROOT') . '/app/bootstrap.php';
$om = Bootstrap::create(BP, $_SERVER)->getObjectManager();
$om->get(State::class)->setAreaCode('adminhtml');
$om->configure($om->get(ConfigLoaderInterface::class)->load('adminhtml'));
$store = (int)(getenv('KRAMKIT_STORE') ?: 1);
$request = $om->get(RequestInterface::class);
$request->setRouteName('kramkitvatadmin')->setModuleName('kramkitvatadmin')->setControllerName('diagnostics')
    ->setActionName('index')->setParam('store', $store)->setMethod('GET');
$page = $om->create(Index::class)->execute();
$block = $page->getLayout()->getBlock('kramkit.vat.diagnostics');
$report = $block->getData('report');
$html = $block->toHtml();
if (Index::ADMIN_RESOURCE !== 'KramKit_EuVat::diagnostics' || Probe::ADMIN_RESOURCE !== Index::ADMIN_RESOURCE
    || ($report['store']['id'] ?? 0) !== $store || !empty($report['probes'])
    || !isset($report['sections']['registry'], $report['sections']['monitoring'])
    || !str_contains($html, 'name="form_key"') || !str_contains($html, 'kk-diag-probes-title')
    || !str_contains($html, 'Test connectivity')) {
    throw new RuntimeException('Unexpected diagnostics report.');
}
$request->setActionName('probe')->setMethod('POST')->setPostValue(['store' => $store, 'form_key' => 'invalid']);
$result = $om->create(Probe::class)->execute();
if (!$result instanceof Magento\Framework\Controller\Result\Redirect) {
    throw new RuntimeException('Connectivity probe accepted an invalid form key.');
}
echo "Diagnostics rendering and invalid token rejection passed for store $store.\n";
