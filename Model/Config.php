<?php

declare(strict_types=1);

namespace KramKit\EuVat\Model;

use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Store\Model\ScopeInterface;

class Config
{
    public function __construct(private ScopeConfigInterface $scope)
    {
    }

    public function enabled(int $storeId): bool
    {
        return $this->flag('general/enabled', $storeId);
    }

    public function flag(string $path, int $storeId): bool
    {
        return $this->scope->isSetFlag('kramkit_euvat/' . $path, ScopeInterface::SCOPE_STORE, $storeId);
    }

    public function value(string $path, int $storeId): string
    {
        return trim((string)$this->scope->getValue('kramkit_euvat/' . $path, ScopeInterface::SCOPE_STORE, $storeId));
    }

    public function origin(int $id): string
    {
        return strtoupper($this->value('general/origin', $id)
            ?: (string)$this->scope->getValue('shipping/origin/country_id', ScopeInterface::SCOPE_STORE, $id));
    }

    public function countries(string $path, int $store): array
    {
        return array_filter(
            array_map('trim', explode(',', strtoupper($this->value($path, $store)))),
            static fn (string $code): bool => $code !== ''
        );
    }
}
