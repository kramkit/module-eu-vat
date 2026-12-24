<?php

declare(strict_types=1);

namespace KramKit\EuVat\Model\Diagnostics;

use Magento\Backend\Model\View\Result\Page;
use Magento\Framework\AuthorizationInterface;
use Magento\Framework\Data\Form\FormKey;
use Magento\Framework\View\Result\PageFactory;

class AdminPage
{
    public function __construct(
        private PageFactory $pages,
        private ReportFactory $reports,
        private StoreScope $scope,
        private FormKey $formKey,
        private AuthorizationInterface $authorization
    ) {
    }

    public function render(mixed $requested, bool $connectivity = false): Page
    {
        $page = $this->pages->create();
        $page->addHandle('kramkit_vat_diagnostics');
        $page->setActiveMenu('KramKit_EuVat::diagnostics');
        $page->setHeader('Cache-Control', 'private, no-store', true);
        $page->getConfig()->getTitle()->prepend(__('VAT Diagnostics'));
        $block = $page->getLayout()->getBlock('kramkit.vat.diagnostics');
        $block->setData('form_key', $this->formKey->getFormKey());
        $block->setData('can_configure', $this->authorization->isAllowed('KramKit_EuVat::config'));
        try {
            $stores = $this->scope->all();
            $block->setData('stores', $stores);
            $store = $requested === null && !$connectivity
                ? reset($stores) ?: null
                : $this->scope->select($stores, $requested);
            if ($store === null) {
                $block->setData('error', __('Select an existing store view to see diagnostics.'));

                return $page;
            }
            $block->setData('store_id', (int)$store->getId());
            $block->setData('report', $this->reports->create()->build($store, $connectivity));
        } catch (\Exception) {
            $block->setData('error', __('Unable to build the diagnostics report. Check Magento setup and database connectivity.'));
        }

        return $page;
    }
}
