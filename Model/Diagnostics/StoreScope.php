<?php

declare(strict_types=1);

namespace KramKit\EuVat\Model\Diagnostics;

use Magento\Store\Api\Data\StoreInterface;
use Magento\Store\Model\StoreManagerInterface;

class StoreScope
{
    public function __construct(private StoreManagerInterface $stores)
    {
    }

    /** @return array<int, StoreInterface> */
    public function all(): array
    {
        return $this->stores->getStores();
    }

    public function select(array $stores, mixed $requested): ?StoreInterface
    {
        if ((!is_string($requested) && !is_int($requested)) || !ctype_digit((string)$requested)) {
            return null;
        }
        // Match the supplied ID without coercing an overflowing value to an existing store ID.
        $id = ltrim((string)$requested, '0');

        return $id !== '' ? ($stores[$id] ?? null) : null;
    }
}
