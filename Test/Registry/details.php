<?php

declare(strict_types=1);

use KramKit\EuVat\Model\Registry\Details;

require __DIR__ . '/../../Model/Registry/Details.php';
$registry = ['name' => 'North & Co', 'address' => "\nExample 1\n1234 AB New Town\n", 'traderCity' => '---'];
$cases = [
    ['NL', $registry, 'ask', ['company' => 'North & Co', 'street' => 'Example 1', 'postcode' => '1234 AB', 'city' => 'New Town']],
    ['NL', $registry, 'off', []],
    ['NL', $registry, 'empty', ['company' => 'North & Co']],
    ['NL', ['name' => '---', 'address' => "Example 1\nSuite 2\n1234 AB City"], 'ask', []],
    ['FI', ['name' => '<tag>', 'traderName' => 'Café & Co', 'traderCity' => 'City'], 'ask', ['company' => 'Café & Co', 'city' => 'City']],
    ['DE', ['name' => '---', 'address' => "Example 2\n01234 Köln"], 'ask', ['street' => 'Example 2', 'postcode' => '01234', 'city' => 'Köln']],
    ['NO', ['navn' => 'Example', 'forretningsadresse' => ['landkode' => 'NO', 'adresse' => ['Example 5'], 'postnummer' => '0010', 'poststed' => 'Oslo']], 'ask', ['company' => 'Example', 'street' => 'Example 5', 'postcode' => '0010', 'city' => 'Oslo']],
    ['NO', ['navn' => 'Example', 'forretningsadresse' => ['landkode' => 'SE', 'poststed' => 'City']], 'ask', ['company' => 'Example']],
    ['NL', ['name' => "North\nCo", 'traderCity' => str_repeat('A', 130), 'traderStreet' => ['Example']], 'ask', []]
];
foreach ($cases as $key => [$country, $response, $mode, $expected]) {
    if (Details::extract($country, $response, $mode) !== $expected) {
        throw new RuntimeException("Unexpected registered details in case $key");
    }
}
echo count($cases) . " company detail scenarios passed\n";
