<?php

declare(strict_types=1);

require __DIR__ . '/../../Model/OrderAudit.php';
use KramKit\EuVat\Model\OrderAudit;

function checkAudit(bool $condition, string $message): void
{
    if (!$condition) {
        throw new RuntimeException($message);
    }
}
$evidence = static fn ($route, $status, $class, $applied) => json_encode(compact('route', 'status', 'class', 'applied') + ['reference' => 'SECRET-VAT'], JSON_THROW_ON_ERROR);
$rows = [
    ['kramkit_vat_decision' => null, 'tax_amount' => '0'],
    ['kramkit_vat_decision' => '{', 'tax_amount' => '0'],
    ['kramkit_vat_decision' => $evidence('union', 'valid', 5, true), 'tax_amount' => '0.0000'],
    ['kramkit_vat_decision' => $evidence('consumer', 'empty', 7, true), 'tax_amount' => '2.0000'],
    ['kramkit_vat_decision' => $evidence('review', 'unavailable', 0, false), 'tax_amount' => '0'],
    ['kramkit_vat_decision' => $evidence('SECRET-VAT', 'SECRET-VAT', 9, true), 'tax_amount' => null],
    ['kramkit_vat_decision' => $evidence('consumer', 'empty', 0, true), 'tax_amount' => '0'],
];
$result = OrderAudit::summarize($rows, ['union' => '5', 'consumer' => '8']);
checkAudit($result['orders'] === 7 && $result['evidence'] === ['missing' => 1, 'corrupt' => 2, 'valid' => 4], 'Evidence totals failed');
checkAudit($result['applied_class'] === ['matched' => 1, 'drift' => 1, 'uncheckable' => 1], 'Class drift failed');
checkAudit($result['zero_tax_applied'] === 1 && $result['unknown_tax_applied'] === 1, 'Tax signal failed');
checkAudit($result['status_route']['valid']['union'] === 1 && $result['status_route']['other']['other'] === 1, 'Status or route grouping failed');
checkAudit(!str_contains(json_encode($result, JSON_THROW_ON_ERROR), 'SECRET-VAT'), 'Output leaked evidence data');
checkAudit(OrderAudit::summarize([], [])['orders'] === 0, 'Empty result failed');
echo "Order audit fixtures passed\n";
