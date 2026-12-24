<?php

declare(strict_types=1);

namespace KramKit\EuVat\Controller\Adminhtml\Desk;

use KramKit\EuVat\Model\Config;
use KramKit\EuVat\Model\Desk;
use KramKit\EuVat\Model\Policy\Decision;
use KramKit\EuVat\Model\Registry\Validator;
use Magento\Backend\App\Action;
use Magento\Framework\App\Action\HttpGetActionInterface;
use Magento\Framework\App\Action\HttpPostActionInterface;
use Magento\Framework\View\Result\PageFactory;

class Index extends Action implements HttpGetActionInterface, HttpPostActionInterface
{
    public const ADMIN_RESOURCE = 'KramKit_EuVat::desk';

    public function __construct(
        Action\Context $context,
        private PageFactory $pages,
        private Config $config,
        private Desk $desk,
        private Validator $registry,
        private Decision $decision
    ) {
        parent::__construct($context);
    }

    public function execute()
    {
        $page = $this->pages->create();
        $page->setActiveMenu('KramKit_EuVat::desk');
        $page->getConfig()->getTitle()->prepend(__('VAT Desk'));
        $request = $this->getRequest();
        if (!$request->isPost()) {
            return $page;
        }
        $store = $this->desk->storeId((int)$request->getParam('store'));
        $data = $request->getPostValue();
        $country = $this->code($data['country'] ?? '');
        $to = $this->code($data['destination'] ?? '');
        $postcode = is_string($data['postcode'] ?? '') ? substr($data['postcode'] ?? '', 0, 20) : '';
        $registration = null;
        if (($data['action_type'] ?? '') === 'lookup') {
            if (!$this->_authorization->isAllowed('KramKit_EuVat::check') || !$this->config->enabled($store)) {
                return $this->_forward('denied');
            }
            $vat = is_string($data['vat'] ?? null) ? trim($data['vat']) : '';
            if ($vat === '' || strlen($vat) > 64) {
                $this->messageManager->addErrorMessage(__('Enter a VAT number of up to 64 characters.'));

                return $page;
            }
            $registration = $this->registry->check($country, $vat, $store, true);
            $country = $registration['country'];
            $status = $registration['status'];
            $to = $to ?: $country;
        } else {
            $status = in_array($data['status'] ?? null, ['empty','valid','invalid','unavailable','mismatch'], true)
                ? $data['status'] : 'empty';
            $country = $country ?: $to;
        }
        if (!$to) {
            $this->messageManager->addErrorMessage(__('Enter a two-letter destination code.'));

            return $page;
        }
        $amount = $data['amount'] ?? '';
        $amounts = is_numeric($amount) && $amount >= 0 ? ['uk_amount' => (float)$amount, 'ioss_amount' => (float)$amount] : [];
        $outcome = $this->decision->decide($store, $to, $postcode, $country, $status, !empty($data['virtual']), $amounts);
        $block = $page->getLayout()->getBlock('kramkit.vat.desk');
        $block->setData('outcome', $outcome);
        $block->setData('registration', $registration);

        return $page;
    }

    private function code(mixed $value): string
    {
        return is_string($value) && preg_match('/^[A-Za-z]{2}$/D', $value) ? strtoupper($value) : '';
    }
}
