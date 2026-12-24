<?php

declare(strict_types=1);

require __DIR__ . '/../../Model/Policy/Routes.php';
$routes = new \KramKit\EuVat\Model\Policy\Routes();
$options = [
    'regions' => "ES:35\nES:38\nFI:22",
    'uk' => true, 'uk_limit' => 135, 'uk_amount' => 135,
    'ioss' => true, 'ioss_limit' => 150, 'ioss_amount' => 150
];
$cases = [
    ['NL','NL','','NL','valid',false,'domestic'],
    ['NL','DE','','DE','valid',false,'union'],
    ['NL','DE','','DE','valid',true,'digital'],
    ['NL','DE','','NL','valid',false,'review'],
    ['NL','DE','','DE','unavailable',false,'review'],
    ['NL','DE','','DE','unchecked',false,'review'],
    ['NL','DE','','DE','invalid',false,'review'],
    ['NL','DE','','DE','empty',false,'consumer'],
    ['NL','ES','35001','ES','valid',false,'territory'],
    ['NL','FI','22 100','FI','empty',false,'territory'],
    ['NL','GB','SW1A 1AA','GB','empty',false,'uk_low'],
    ['NL','GB','SW1A 1AA','GB','empty',false,'uk_high',['uk_amount' => 135.01]],
    ['NL','GB','','GB','empty',false,'native'],
    ['NL','GB','BT1 1AA','XI','valid',false,'union'],
    ['NL','GB','BT1 1AA','XI','valid',true,'review'],
    ['US','NL','','NL','empty',false,'ioss_low'],
    ['US','NL','','NL','empty',false,'ioss_high',['ioss_amount' => 150.01]],
    ['US','NL','','NL','empty',false,'native',['ioss_amount' => null]],
    ['US','NL','','NL','empty',true,'foreign'],
    ['NL','US','','US','empty',false,'foreign'],
    ['','NL','','NL','valid',false,'native'],
    ['DE','NO','','NO','valid',false,'foreign'],
    ['NL','DE','','BE','valid',false,'corridor',['corridors' => 'NL>BE>DE']],
    ['NL','DE','','BE','valid',true,'review',['corridors' => 'NL>BE>DE']],
    ['NL','DE','','BE','invalid',false,'review',['corridors' => 'NL>BE>DE']],
    ['NL','DE','','NL','valid',false,'review',['corridors' => 'NL>NL>DE']],
    ['NL','DE','','BE','valid',false,'review',['corridors' => 'NL>BE>FR']],
    ['NL','DE','','XI','valid',false,'review',['corridors' => 'NL>XI>DE']],
    ['NL','DE','','DE','valid',false,'native',['native_group' => true]],
    ['NL','DE','','DE','unavailable',false,'outage',['outage' => true]],
    ['NL','DE','','DE','unchecked',false,'review',['outage' => true]],
    ['NL','DE','','DE','malformed',false,'invalid',['invalid' => true]],
    ['NL','DE','','DE','invalid',false,'invalid',['invalid' => true]],
    ['DE','NO','','NO','valid',false,'registered_foreign',['registered_foreign' => true]],
    ['DE','US','','US','valid',false,'review',['registered_foreign' => true]],
    ['NL','DE','10115','DE','valid',false,'territory',['regions' => 'DE:=10115']],
    ['NL','DE','101150','DE','valid',false,'union',['regions' => 'DE:=10115']],
    ['NL','DE','10115','DE','valid',false,'union',['regions' => 'DE:10000-10999,!DE:=10115']],
    ['NL','DE','10000','DE','valid',false,'territory',['regions' => 'DE:10000-10999']],
    ['NL','DE','10999','DE','valid',false,'territory',['regions' => 'DE:10000-10999']],
    ['NL','DE','10115','DE','valid',false,'native',['regions' => 'DE:10999-10000']],
    ['NL','DE','','DE','valid',false,'native',['regions' => 'DE:10000-10999']]
];
foreach ($cases as $i => $case) {
    [$origin,$to,$postcode,$country,$status,$virtual,$expected] = $case;
    $result = $routes->classify($origin, $to, $postcode, $country, $status, $virtual, ($case[7] ?? []) + $options);
    if ($result['route'] !== $expected) {
        throw new RuntimeException("Unexpected route for case $i. Received " . $result['route']);
    }
}
echo count($cases) . " route scenarios passed\n";
