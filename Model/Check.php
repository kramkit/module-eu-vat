<?php

declare(strict_types=1);

namespace KramKit\EuVat\Model;

use KramKit\EuVat\Api\CheckInterface;
use KramKit\EuVat\Api\Data\ResultInterface;
use KramKit\EuVat\Model\Registry\Validator;
use Magento\Framework\Exception\InputException;
use Magento\Store\Model\StoreManagerInterface;

class Check implements CheckInterface
{
    public function __construct(
        private StoreManagerInterface $stores,
        private Config $config,
        private Validator $registry,
        private ResultFactory $results
    ) {
    }

    public function check(string $country, string $vat, bool $refresh = false): ResultInterface
    {
        $id = (int)$this->stores->getStore()->getId();
        if (!$this->config->enabled($id) || !preg_match('/^[A-Za-z]{2}$/D', $country) || strlen($vat) > 64) {
            throw new InputException(__('Check the store settings, country and VAT number.'));
        }

        return $this->results->create(['data' => $this->registry->check($country, $vat, $id, $refresh)]);
    }
}
