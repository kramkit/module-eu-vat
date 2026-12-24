<?php

declare(strict_types=1);

namespace KramKit\EuVat\Controller\Adminhtml\Diagnostics;

use KramKit\EuVat\Model\Diagnostics\AdminPage;
use Magento\Backend\App\Action;
use Magento\Framework\App\Action\HttpPostActionInterface;
use Magento\Framework\Data\Form\FormKey\Validator;

class Probe extends Action implements HttpPostActionInterface
{
    public const ADMIN_RESOURCE = 'KramKit_EuVat::diagnostics';

    public function __construct(Action\Context $context, private AdminPage $page, private Validator $formKey)
    {
        parent::__construct($context);
    }

    public function execute()
    {
        $request = $this->getRequest();
        if (!$request->isPost() || !$this->formKey->validate($request)) {
            $this->messageManager->addErrorMessage(__('Refresh the diagnostics page before testing connectivity.'));

            return $this->resultRedirectFactory->create()->setPath('kramkitvatadmin/diagnostics/index');
        }

        return $this->page->render($request->getPostValue('store'), true);
    }
}
