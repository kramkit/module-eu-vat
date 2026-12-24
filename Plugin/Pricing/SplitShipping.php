<?php

declare(strict_types=1);

namespace KramKit\EuVat\Plugin\Pricing;

use KramKit\EuVat\Model\Pricing\ShippingAllocation;
use Magento\Tax\Api\Data\QuoteDetailsInterface;
use Magento\Tax\Model\TaxCalculation;

/** Split one shipping tax input and combine the native calculation's results. */
class SplitShipping
{
    public function __construct(private ShippingAllocation $allocation)
    {
    }

    public function aroundCalculateTax(TaxCalculation $subject, callable $proceed, QuoteDetailsInterface $details, $storeId = null, $round = true)
    {
        if ($this->allocation->isEmpty()) {
            return $proceed($details, $storeId, $round);
        }
        $items = $details->getItems() ?: [];
        $shipping = null;
        $codes = [];
        foreach ($items as $item) {
            $code = (string)$item->getCode();
            // Repeated payment fee codes can occur during address recollection.
            // Keep those lines intact and reserve only the shipping line and its parts.
            if ($code === 'shipping' && $item->getType() !== 'shipping') {
                return $proceed($details, $storeId, $round);
            }
            $codes[$code] = true;
            if ($item->getType() === 'shipping') {
                if ($shipping !== null || $code !== 'shipping' || $this->allocation->get($item) === null) {
                    return $proceed($details, $storeId, $round);
                }
                $shipping = $item;
            }
            if ($item->getParentCode() === 'shipping' || $item->getAssociatedItemCode() === 'shipping') {
                return $proceed($details, $storeId, $round);
            }
        }
        if (!$shipping || $shipping->getParentCode() !== null || $shipping->getAssociatedItemCode() !== null
            || !method_exists($shipping, 'getData') || $shipping->getData('extension_attributes') !== null
            || (float)$shipping->getQuantity() !== 1.0) {
            return $proceed($details, $storeId, $round);
        }
        $price = (float)$shipping->getUnitPrice();
        $discount = (float)$shipping->getDiscountAmount();
        if (!is_finite($price) || !is_finite($discount) || $price <= 0 || $discount < 0 || $discount > $price) {
            return $proceed($details, $storeId, $round);
        }
        $allocation = $this->allocation->get($shipping);
        if (isset($allocation['highest'])) {
            $best = -INF;
            $selected = null;
            foreach ($allocation['highest'] as $class) {
                $probe = clone $shipping;
                $probe->setTaxClassKey(clone $shipping->getTaxClassKey());
                $probe->getTaxClassKey()->setValue($class);
                $probeDetails = clone $details;
                $probeDetails->setItems([$probe]);
                $probeResult = $proceed($probeDetails, $storeId, false);
                $rate = (float)$probeResult->getItems()['shipping']->getTaxPercent();
                if ($rate >= $best) {
                    $best = $rate;
                    $selected = $class;
                }
            }
            if ($selected === null) {
                return $proceed($details, $storeId, $round);
            }
            $copy = clone $shipping;
            $copy->setTaxClassKey(clone $shipping->getTaxClassKey());
            $copy->getTaxClassKey()->setValue($selected);
            $copyDetails = clone $details;
            $copyDetails->setItems(array_map(static fn ($item) => $item === $shipping ? $copy : $item, $items));
            return $proceed($copyDetails, $storeId, $round);
        }
        if (isset($allocation['weights'])) {
            $weights = $allocation['weights'];
        } else {
            [$reduced, $standard, $fraction] = $allocation;
            $weights = [$reduced => $fraction, $standard => 1 - $fraction];
        }
        $sum = array_sum($weights);
        if ($sum <= 0 || count($weights) < 2) {
            return $proceed($details, $storeId, $round);
        }
        $parts = [];
        $remainingPrice = $price;
        $remainingDiscount = $discount;
        $index = 0;
        foreach ($weights as $class => $weight) {
            $code = 'kramkit_shipping_' . $index;
            if (isset($codes[$code])) {
                return $proceed($details, $storeId, $round);
            }
            $last = ++$index === count($weights);
            $partPrice = $last ? $remainingPrice : min($remainingPrice, round($price * $weight / $sum, 2));
            $partDiscount = $last ? $remainingDiscount : min($partPrice, $remainingDiscount, max(
                $remainingDiscount - ($remainingPrice - $partPrice),
                round($discount * $weight / $sum, 2)
            ));
            $part = clone $shipping;
            $part->setTaxClassKey(clone $shipping->getTaxClassKey());
            $part->setCode($code)->setUnitPrice($partPrice)->setDiscountAmount($partDiscount);
            $part->getTaxClassKey()->setValue((int)$class);
            $parts[$code] = $part;
            $remainingPrice -= $partPrice;
            $remainingDiscount -= $partDiscount;
        }
        $split = [];
        foreach ($items as $item) {
            if ($item === $shipping) {
                array_push($split, ...array_values($parts));
            } else {
                $split[] = $item;
            }
        }
        $copyDetails = clone $details;
        $copyDetails->setItems($split);
        $result = $proceed($copyDetails, $storeId, $round);
        $calculated = $result->getItems();
        $rows = [];
        foreach ($parts as $code => $_part) {
            if (!isset($calculated[$code])) {
                throw new \UnexpectedValueException('Shipping tax calculation did not return an allocated item.');
            }
            $rows[] = $calculated[$code];
            unset($calculated[$code]);
        }
        $merged = clone $rows[0];
        $merged->setCode('shipping');
        foreach (['Price', 'PriceInclTax', 'RowTotal', 'RowTotalInclTax', 'RowTax', 'TaxableAmount', 'DiscountAmount', 'DiscountTaxCompensationAmount'] as $field) {
            $get = 'get' . $field;
            $set = 'set' . $field;
            $value = 0.0;
            foreach ($rows as $row) {
                $value += (float)$row->$get();
            }
            $merged->$set($value);
        }
        $base = (float)$merged->getRowTotal();
        $weightedRate = 0.0;
        foreach ($rows as $row) {
            $weightedRate += (float)$row->getTaxPercent() * (float)$row->getRowTotal();
        }
        $merged->setTaxPercent($base > 0 ? $weightedRate / $base : 0.0);
        $taxes = [];
        foreach ($rows as $row) {
            $set = $row->getAppliedTaxes() ?: [];
            foreach ($set as $key => $tax) {
                if (!isset($taxes[$key])) {
                    $taxes[$key] = clone $tax;
                    continue;
                }
                if ($taxes[$key]->getTaxRateKey() !== $tax->getTaxRateKey() || (float)$taxes[$key]->getPercent() !== (float)$tax->getPercent()) {
                    throw new \UnexpectedValueException('Incompatible shipping tax rates share a key.');
                }
                $taxes[$key]->setAmount((float)$taxes[$key]->getAmount() + (float)$tax->getAmount());
            }
        }
        ksort($taxes);
        $merged->setAppliedTaxes($taxes);
        $calculated['shipping'] = $merged;
        $result->setItems($calculated);

        return $result;
    }
}
