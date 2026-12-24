<?php

declare(strict_types=1);

require __DIR__ . '/../../Model/Registry/Syntax.php';
$syntax = new \KramKit\EuVat\Model\Registry\Syntax();
$examples = [
    'ATU12345678', 'BE0123456789', 'BG123456789', 'HR12345678901', 'CY12345678A', 'CZ12345678',
    'DK12345678', 'EE123456789', 'FI12345678', 'FRAB123456789', 'DE123456789', 'EL123456789',
    'HU12345678', 'IE1234567A', 'IT12345678901', 'LV12345678901', 'LT123456789', 'LU12345678',
    'MT12345678', 'NL123456789B01', 'PL1234567890', 'PT123456789', 'RO12', 'SK1234567890',
    'SI12345678', 'ESB12345678', 'SE123456789012', 'XI123456789', 'NO123456789MVA'
];
foreach ($examples as $vat) {
    $result = $syntax->parse('', strtolower($vat));
    if ($result['status'] !== 'ready' || $result['number'] !== $vat
        || $syntax->parse($result['country'], $vat . '!')['status'] !== 'malformed') {
        throw new RuntimeException('Unexpected VAT syntax result for ' . substr($vat, 0, 2));
    }
}
echo count($examples) . " structural country fixtures passed\n";
