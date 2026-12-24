<?php

declare(strict_types=1);

namespace KramKit\EuVat\Controller\Adminhtml\Diagnostics;

use KramKit\EuVat\Model\Diagnostics\AdminPage;
use Magento\Backend\App\Action;
use Magento\Framework\App\Action\HttpGetActionInterface;

class Index extends Action implements HttpGetActionInterface
{
    public const ADMIN_RESOURCE = 'KramKit_EuVat::diagnostics';

    public function __construct(Action\Context $context, private AdminPage $page)
    {
        parent::__construct($context);
    }

    public function execute()
    {
        return $this->page->render($this->getRequest()->getParam('store'));
    }
}
