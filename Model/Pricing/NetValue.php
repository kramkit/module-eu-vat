<?php

declare(strict_types=1);

namespace KramKit\EuVat\Model\Pricing;

final class NetValue
{
    /** Magento can discount a gross unit price while keeping the row total net. */
    public static function afterDiscount(object $item): ?float
    {
        $net = $item->getBaseRowTotal();
        $discount = (float)$item->getBaseDiscountAmount();
        if (!is_numeric($net) || !is_finite((float)$net) || $net < 0 || !is_finite($discount) || $discount < 0) {
            return null;
        }
        $net = (float)$net;
        $basis = $item->getBaseDiscountCalculationPrice();
        $grossPrice = $item->getBasePriceInclTax();
        $gross = (float)$item->getBaseRowTotalInclTax();
        if ($discount > 0 && $gross > $net && is_numeric($basis) && is_numeric($grossPrice)
            && (float)$grossPrice > 0 && abs((float)$basis - (float)$grossPrice) < 0.00001) {
            $discount *= $net / $gross;
        }

        return max(0.0, $net - $discount);
    }
}
