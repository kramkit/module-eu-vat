<?php

declare(strict_types=1);

namespace KramKit\EuVat\Controller\Cart;

use KramKit\EuVat\Model\Config;
use KramKit\EuVat\Model\Policy\QuoteDecision;
use KramKit\EuVat\Model\Throttle;
use Magento\Checkout\Model\Session;
use Magento\Directory\Model\AllowedCountries;
use Magento\Framework\App\Action\HttpPostActionInterface;
use Magento\Framework\App\RequestInterface;
use Magento\Framework\Controller\Result\Redirect;
use Magento\Framework\Controller\Result\RedirectFactory;
use Magento\Framework\Data\Form\FormKey\Validator;
use Magento\Framework\Message\ManagerInterface;
use Magento\Quote\Api\CartRepositoryInterface;

class Apply implements HttpPostActionInterface
{
    public function __construct(
        private Session $session,
        private RequestInterface $request,
        private Validator $formKey,
        private RedirectFactory $redirect,
        private ManagerInterface $messages,
        private AllowedCountries $allowed,
        private Config $config,
        private CartRepositoryInterface $carts,
        private Throttle $throttle,
        private QuoteDecision $decision
    ) {
    }

    public function execute(): Redirect
    {
        $back = $this->redirect->create()->setPath('checkout/cart');
        if (!$this->formKey->validate($this->request)) {
            return $back;
        }
        $quote = $this->session->getQuote();
        $store = (int)$quote->getStoreId();
        $country = $this->request->getParam('country');
        $vat = $this->request->getParam('vat', '');
        if (!$this->config->enabled($store) || !$quote->hasItems() || $quote->getIsMultiShipping()
            || !is_string($vat) || strlen($vat) > 64 || !is_string($country)
            || !in_array($country, $this->allowed->getAllowedCountries(), true) || !$this->throttle->allow($store)) {
            $this->messages->addErrorMessage(__('We could not update the estimate. Please check the country and try again.'));

            return $back;
        }
        $address = $quote->isVirtual() ? $quote->getBillingAddress() : $quote->getShippingAddress();
        if ($address->getCountryId() && $address->getCountryId() !== $country
            && ($address->getCustomerAddressId() || $address->getPostcode() || $address->getCity())) {
            $this->messages->addErrorMessage(__('Change the country in your checkout address first, then update the VAT estimate.'));

            return $back;
        }
        $address->setCountryId($country)->setVatId(trim($vat))->setCollectShippingRates(true);
        $quote->setTotalsCollectedFlag(false)->collectTotals();
        $this->carts->save($quote);
        $info = $this->decision->resolve($quote);
        if ($info['address'] === 'billing' && !$quote->isVirtual()) {
            $this->messages->addNoticeMessage(__('This store uses the billing registration. Confirm it at checkout.'));
        } elseif ($info['status'] === 'valid') {
            $this->messages->addSuccessMessage(__('Registration confirmed. Review the updated estimate.'));
        } elseif ($info['status'] === 'empty') {
            $this->messages->addSuccessMessage(__('The VAT number was cleared from the estimate.'));
        } else {
            $this->messages->addNoticeMessage(__('Registration was not confirmed. Review the tax estimate before checkout.'));
        }

        return $back;
    }
}
