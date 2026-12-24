<?php

declare(strict_types=1);

namespace KramKit\EuVat\Controller\Check;

use KramKit\EuVat\Model\Config;
use KramKit\EuVat\Model\BuyerCheck;
use Magento\Framework\App\Action\HttpPostActionInterface;
use Magento\Framework\App\RequestInterface;
use Magento\Framework\Controller\Result\Json;
use Magento\Framework\Controller\Result\JsonFactory;
use Magento\Framework\Data\Form\FormKey\Validator as FormKey;
use Magento\Framework\Session\SessionManagerInterface;
use Magento\Store\Model\StoreManagerInterface;

class Index implements HttpPostActionInterface
{
    public function __construct(
        private RequestInterface $request,
        private FormKey $formKey,
        private JsonFactory $json,
        private StoreManagerInterface $stores,
        private BuyerCheck $checks,
        private Config $config,
        private SessionManagerInterface $session
    ) {
    }

    public function execute(): Json
    {
        $store = (int)$this->stores->getStore()->getId();
        $result = $this->json->create()->setHeader('Cache-Control', 'private, no-store', true);
        if (!$this->config->enabled($store) || !$this->config->flag('field/live', $store)
            || !$this->formKey->validate($this->request)) {
            return $result->setHttpResponseCode(403)->setData(['status' => 'unavailable']);
        }
        $country = $this->request->getParam('country', '');
        $vat = $this->request->getParam('vat', '');

        // The lookup writes no session data. Let the same cart update while the registry responds.
        $this->session->writeClose();
        return $result->setData($this->checks->check($store, $country, $vat, true));
    }
}
