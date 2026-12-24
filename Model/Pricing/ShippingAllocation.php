<?php

declare(strict_types=1);

namespace KramKit\EuVat\Model\Pricing;

/** Request-local allocation attached to the exact tax input object. */
class ShippingAllocation
{
    private \WeakMap $allocations;

    public function __construct()
    {
        $this->allocations = new \WeakMap();
    }

    public function set(object $item, int $reduced, int $standard, float $fraction): void
    {
        $this->allocations[$item] = [$reduced, $standard, $fraction];
    }

    public function setWeights(object $item, array $weights): void
    {
        $this->allocations[$item] = ['weights' => $weights];
    }

    public function setHighest(object $item, array $classes): void
    {
        $this->allocations[$item] = ['highest' => $classes];
    }

    public function get(object $item): ?array
    {
        return $this->allocations[$item] ?? null;
    }

    public function isEmpty(): bool
    {
        return count($this->allocations) === 0;
    }
}
