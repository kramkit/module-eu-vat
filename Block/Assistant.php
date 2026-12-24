<?php

declare(strict_types=1);

namespace KramKit\EuVat\Block;

use KramKit\EuVat\Model\Config;
use KramKit\EuVat\Model\Registry\Syntax;
use Magento\Framework\View\Element\Template;
use Magento\Framework\Serialize\Serializer\Json;
use Magento\Store\Model\StoreManagerInterface;

class Assistant extends Template
{
    public function __construct(
        Template\Context $context,
        private Config $config,
        private Json $json,
        private StoreManagerInterface $stores,
        array $data = []
    ) {
        parent::__construct($context, $data);
    }

    public function getAssistantConfig(): string
    {
        $id = (int) $this->stores->getStore()->getId();
        if (!$this->config->enabled($id) || !$this->config->flag('field/live', $id)) {
            return '{}';
        }

        return $this->json->serialize([
                'messages' => [
                    'hint' => (string)__('Enter your VAT number for a live check.'),
                    'required' => (string)__('A VAT number may be required at checkout.'),
                    'wait' => (string)__('Waiting to check your VAT number.'),
                    'checking' => (string)__('Checking your VAT number…'),
                    'malformed' => (string)__('Check the letters and digits in the VAT number.'),
                    'mismatch' => (string)__('The VAT prefix and the selected country differ.'),
                    'unavailable' => (string)__('The VAT check is temporarily unavailable.'),
                    'retry' => (string)__('Check again'),
                    'offline' => (string)__('You are offline. Reconnect and check again.'),
                    'suggestion' => (string)__('Use registered details'),
                    'preview' => (string)__('Choose details to apply. Existing values will be kept.'),
                    'apply' => (string)__('Apply selected details'),
                    'undo' => (string)__('Undo applied details'),
                    'saveFailed' => (string)__('The address could not be saved. Check the fields before continuing.'),
                    'company' => (string)__('Company'),
                    'street' => (string)__('Street'),
                    'postcode' => (string)__('Postal code'),
                    'city' => (string)__('City')
                ],
                'patterns' => Syntax::PATTERNS,
                'stylesheet' => $this->getViewFileUrl('KramKit_EuVat::css/assistant.css'),
                'url' => $this->getUrl('kramkitvat/check/index', ['_secure' => $this->getRequest()->isSecure()]),
                'delay' => max(200, min(3000, (int) $this->config->value('field/delay', $id))),
                'countries' => $this->config->value('field/visible_countries', $id),
                'tooltip' => $this->config->value('field/tooltip', $id),
                'fillMode' => $this->config->value('field/fill_mode', $id),
                'aliases' => $this->config->value('field/aliases', $id),
                'requirement' => $this->config->value('field/requirement', $id),
        ]);
    }
}
