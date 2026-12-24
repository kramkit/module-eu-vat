<?php

declare(strict_types=1);

namespace KramKit\EuVat\Plugin\Storefront;

use Magento\Checkout\Block\Onepage;
use Magento\Framework\Phrase;
use Magento\Framework\Serialize\Serializer\JsonHexTag;

/** Reuse the native layout only during the call that serialized it. */
class LayoutSnapshot
{
    private array $frames = [];

    public function aroundGetJsLayout(Onepage $subject, callable $proceed)
    {
        $this->frames[] = null;
        try {
            return $proceed();
        } finally {
            array_pop($this->frames);
        }
    }

    public function afterSerialize(JsonHexTag $subject, string $result, mixed $data): string
    {
        if ($this->frames && is_array($data) && is_array($data['components'] ?? null)
            && isset($data['components']['checkout'], $data['components']['checkoutProvider'])) {
            $this->frames[array_key_last($this->frames)] = [$result, $data];
        }

        return $result;
    }

    public function matching(string $json): ?array
    {
        $frame = end($this->frames);
        if (!$frame || $frame[0] !== $json || !$this->isNative($frame[1])) {
            return null;
        }

        return $frame[1];
    }

    private function isNative(array $nodes): bool
    {
        foreach ($nodes as $key => $node) {
            if ($key === 'dictionaries') {
                continue;
            }
            if (is_array($node)) {
                if (!$this->isNative($node)) {
                    return false;
                }
            } elseif (is_object($node) && ($key === 'dataScope' || get_class($node) !== Phrase::class)) {
                // Custom serializers may produce fields which are absent from the source array.
                return false;
            }
        }

        return true;
    }
}
