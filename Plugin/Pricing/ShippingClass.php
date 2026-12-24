<?php

declare(strict_types=1);

namespace KramKit\EuVat\Plugin\Pricing;

use KramKit\EuVat\Model\Config;
use KramKit\EuVat\Model\Pricing\NetValue;
use KramKit\EuVat\Model\Pricing\ShippingAllocation;
use Magento\Quote\Api\Data\ShippingAssignmentInterface;
use Magento\Quote\Model\Quote\Address\Total;
use Magento\Tax\Model\Sales\Total\Quote\CommonTaxCollector;

/** Select a shipping tax class before Magento calculates quote tax. */
class ShippingClass
{
    public function __construct(private Config $config, private ShippingAllocation $allocation)
    {
    }

    public function afterGetShippingDataObject(
        CommonTaxCollector $subject,
        $result,
        ShippingAssignmentInterface $assignment,
        Total $total,
        $useBaseCurrency
    ) {
        if (!$result || !$result->getTaxClassKey()) {
            return $result;
        }
        $storeId = (int)$assignment->getShipping()->getAddress()->getQuote()->getStoreId();
        if (!$this->config->enabled($storeId)) {
            return $result;
        }
        $mode = $this->config->value('pricing/shipping_mode', $storeId);
        if (!in_array($mode, ['all', 'majority', 'quantity', 'highest', 'proportional'], true)) {
            return $result;
        }
        $reduced = (int)$this->config->value('pricing/reduced_class', $storeId);
        $standard = (int)$this->config->value('pricing/standard_class', $storeId);
        $amounts = [];
        $quantities = [];
        foreach ($assignment->getItems() as $item) {
            $parent = $item->getParentItem();
            if ($parent && !$parent->isChildrenCalculated()) {
                continue;
            }
            if (!$parent && $item->getHasChildren() && $item->isChildrenCalculated()) {
                continue;
            }
            $product = $item->getProduct();
            if (!$product || $product->getIsVirtual()) {
                continue;
            }
            $id = $product->getTaxClassId();
            if ((!is_int($id) && !is_string($id)) || !ctype_digit((string)$id)) {
                return $result;
            }
            $class = (int)$id;
            $amount = NetValue::afterDiscount($item);
            $qty = (float)$item->getQty();
            if ($parent) {
                $qty *= (float)$parent->getQty();
            }
            if ($amount === null || !is_finite($qty) || $qty < 0) {
                return $result;
            }
            $amounts[$class] = ($amounts[$class] ?? 0.0) + $amount;
            $quantities[$class] = ($quantities[$class] ?? 0.0) + $qty;
        }
        if (!$amounts) {
            return $result;
        }
        ksort($amounts);
        ksort($quantities);
        if ($mode === 'all') {
            if ($reduced <= 0 || $standard <= 0 || $reduced === $standard) {
                return $result;
            }
            $selected = count($amounts) === 1 && isset($amounts[$reduced]) ? $reduced : $standard;
        } elseif ($mode === 'highest') {
            $this->allocation->setHighest($result, array_keys($amounts));
            return $result;
        } elseif ($mode === 'proportional') {
            $weights = array_filter($amounts, static fn ($value) => $value > 0);
            if (!$weights) {
                return $result;
            }
            if (count($weights) > 1) {
                $this->allocation->setWeights($result, $weights);
                return $result;
            }
            $selected = (int)array_key_first($weights);
        } else {
            $values = $mode === 'quantity' ? $quantities : $amounts;
            $selected = (int)array_key_first($values);
            $best = -1.0;
            foreach ($values as $class => $value) {
                if ($value >= $best) {
                    $selected = (int)$class;
                    $best = $value;
                }
            }
        }
        $result->getTaxClassKey()->setValue($selected);

        return $result;
    }
}
