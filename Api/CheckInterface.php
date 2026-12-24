<?php

declare(strict_types=1);

namespace KramKit\EuVat\Api;

/** @api */
interface CheckInterface
{
    /**
     * Check a registration with the current store's registry policy.
     *
     * @param string $country
     * @param string $vat
     * @param bool $refresh
     * @return \KramKit\EuVat\Api\Data\ResultInterface
     */
    public function check(string $country, string $vat, bool $refresh = false): \KramKit\EuVat\Api\Data\ResultInterface;
}
