<?php

declare(strict_types=1);

namespace KramKit\EuVat\Model\Resolver;

use KramKit\EuVat\Model\BuyerCheck;
use Magento\Framework\GraphQl\Config\Element\Field;
use Magento\Framework\GraphQl\Query\ResolverInterface;
use Magento\Framework\GraphQl\Schema\Type\ResolveInfo;

class Check implements ResolverInterface
{
    public function __construct(private BuyerCheck $checks)
    {
    }

    public function resolve(Field $field, $context, ResolveInfo $info, ?array $value = null, ?array $args = null): array
    {
        $store = (int)$context->getExtensionAttributes()->getStore()->getId();

        return $this->checks->check($store, $args['country'] ?? '', $args['vat'] ?? '');
    }
}
