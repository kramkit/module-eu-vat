<?php

declare(strict_types=1);

namespace KramKit\EuVat\Controller\Adminhtml\Desk;

use KramKit\EuVat\Model\Review\Queue;
use Magento\Backend\App\Action;
use Magento\Framework\App\Action\HttpPostActionInterface;

class Refresh extends Action implements HttpPostActionInterface
{
    public const ADMIN_RESOURCE = 'KramKit_EuVat::check';

    public function __construct(Action\Context $context, private Queue $queue)
    {
        parent::__construct($context);
    }

    public function execute()
    {
        $store = (int)$this->getRequest()->getParam('store');
        $address = (int)$this->getRequest()->getParam('address_id');

        try {
            $data = $this->queue->recheck($store, $address);
            $this->messageManager->addSuccessMessage(__('Address %1 checked. Result is %2.', $address, $data['status']));
        } catch (\Throwable) {
            $this->messageManager->addErrorMessage(__('Unable to review this address. Check the store and monitoring settings.'));
        }

        return $this->resultRedirectFactory->create()->setPath('*/*/index', ['store' => $store]);
    }
}
