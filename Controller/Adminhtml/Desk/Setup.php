<?php

declare(strict_types=1);

namespace KramKit\EuVat\Controller\Adminhtml\Desk;

use KramKit\EuVat\Model\Desk;
use KramKit\EuVat\Model\RateBook;
use KramKit\EuVat\Model\Setup\Provision;
use Magento\Backend\App\Action;
use Magento\Framework\App\Action\HttpGetActionInterface;
use Magento\Framework\App\Action\HttpPostActionInterface;
use Magento\Framework\View\Result\PageFactory;
use Psr\Log\LoggerInterface;

class Setup extends Action implements HttpGetActionInterface, HttpPostActionInterface
{
    public const ADMIN_RESOURCE = 'KramKit_EuVat::setup';

    public function __construct(
        Action\Context $context,
        private PageFactory $pages,
        private Desk $desk,
        private Provision $provision,
        private LoggerInterface $logger
    ) {
        parent::__construct($context);
    }

    protected function _isAllowed()
    {
        return parent::_isAllowed() && $this->_authorization->isAllowed('Magento_Tax::manage_tax')
            && $this->_authorization->isAllowed('KramKit_EuVat::config');
    }

    public function execute()
    {
        $page = $this->pages->create();
        $page->setActiveMenu('KramKit_EuVat::desk');
        $page->getConfig()->getTitle()->prepend(__('VAT setup'));
        $request = $this->getRequest();
        if (!$request->isPost()) {
            return $page;
        }
        $store = (int)$request->getParam('store');
        $data = $request->getPostValue();
        $profile = $data['profile'] ?? '';
        if ($store < 1 || $this->desk->storeId($store) !== $store || !is_array($data['rates'] ?? null)
            || !in_array($profile, ['destination', 'origin'], true)) {
            $this->messageManager->addErrorMessage(__('Select an existing store and a rate profile.'));

            return $page;
        }
        $block = $page->getLayout()->getBlock('kramkit.vat.setup');
        $block->setData('profile', $profile);
        try {
            $products = [];
            foreach (['standard', 'reduced'] as $type) {
                $id = $data['products'][$type] ?? '0';
                if (!is_string($id) || !ctype_digit($id)) {
                    throw new \InvalidArgumentException('Invalid product class.');
                }
                if ((int)$id > 0) {
                    $products[$type] = (int)$id;
                }
            }
            $block->setData('products', $products);
            $rows = RateBook::selection($data['rates']);
            $block->setData('rows', $rows);
            if (($data['step'] ?? '') === 'apply') {
                if (($data['confirmed'] ?? null) !== '1' || !is_string($data['fingerprint'] ?? null)) {
                    $this->messageManager->addErrorMessage(__('Review and confirm the rates and mappings first.'));
                } else {
                    $result = $this->provision->apply($store, $rows, $profile, $data['fingerprint'], $products);
                    $this->messageManager->addSuccessMessage(__(
                        'Saved %1 tax rules and four store mappings. Check product assignments and test your totals before enabling class selection.',
                        count($result)
                    ));

                    return $this->resultRedirectFactory->create()->setPath('*/*/index', ['store' => $store]);
                }
            }
            $block->setData('plan', $this->provision->plan($store, $rows, $profile, $products));
        } catch (\InvalidArgumentException $e) {
            $this->messageManager->addErrorMessage(__('Include your EU dispatch country, choose distinct product classes and enter rates from 0 to 100 with up to four decimal places.'));
        } catch (\Throwable $e) {
            $this->logger->error('VAT setup could not finish for store {store}.', ['store' => $store, 'exception' => $e]);
            $this->messageManager->addErrorMessage(__('Check the existing rules, mappings and configuration before reviewing a new plan. See the system log for details.'));
        }

        return $page;
    }
}
