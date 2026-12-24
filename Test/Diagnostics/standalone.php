<?php

declare(strict_types=1);

use KramKit\EuVat\Model\Diagnostics\Probe;

require dirname(__DIR__, 2) . '/Model/Diagnostics/Probe.php';

if (!function_exists('__')) {
    function __(string $message, mixed ...$args): string
    {
        foreach ($args as $index => $value) {
            $message = str_replace('%' . ($index + 1), (string)$value, $message);
        }

        return $message;
    }
}

final class FixtureProbe extends Probe
{
    public array $requests = [];

    public function __construct(private array $fixtures)
    {
    }

    protected function fetch(string $url, string $accept, int $timeout, bool $ipv4): array
    {
        $this->requests[] = [$url, $accept, $timeout, $ipv4];

        return array_shift($this->fixtures);
    }
}

function same(mixed $actual, mixed $expected, string $context): void
{
    if ($actual !== $expected) {
        throw new RuntimeException($context . ' generated ' . var_export($actual, true));
    }
}

$wsdl = <<<'XML'
<definitions xmlns="http://schemas.xmlsoap.org/wsdl/" targetNamespace="urn:ec.europa.eu:taxud:vies:services:checkVat">
    <portType name="checkVatPortType"><operation name="checkVat"/></portType>
    <service name="checkVatService"/>
</definitions>
XML;

$probe = new FixtureProbe([
    ['code' => 'response', 'http' => 200, 'body' => '{"vow":{"available":true},"countries":[{"availability":"Available"}]}'],
    ['code' => 'response', 'http' => 200, 'body' => $wsdl]
]);
$result = $probe->run(30, true);
same($probe->requests, [
    ['https://ec.europa.eu/taxation_customs/vies/rest-api/check-status', 'application/json', 5, true],
    ['https://ec.europa.eu/taxation_customs/vies/checkVatService.wsdl', 'text/xml, application/xml', 5, true]
], 'Fixed request targets and timeout clamping');
same(array_column($result, 'code'), ['available', 'available'], 'Valid public endpoint payloads');
same(isset($result[0]['body']), false, 'Response body stays internal');

$cases = [
    ['response', 200, '{"vow":{"available":false}}', 'service_unavailable'],
    ['response', 200, '{"vow":{"available":true},"countries":[{"availability":"Unavailable"}]}', 'degraded'],
    ['response', 200, '{"vow":{"available":"true"}}', 'unexpected_response'],
    ['response', 302, '', 'redirect'],
    ['response', 407, '', 'access_denied'],
    ['response', 429, '', 'rate_limited'],
    ['response', 503, '', 'http_unavailable'],
    ['dns', 0, '', 'dns'],
    ['tls', 0, '', 'tls'],
    ['timeout', 0, '', 'timeout'],
    ['response_too_large', 200, '', 'response_too_large']
];
foreach ($cases as [$transport, $http, $body, $expected]) {
    $fixture = new FixtureProbe([
        ['code' => $transport, 'http' => $http, 'body' => $body],
        ['code' => 'response', 'http' => 200, 'body' => '<!DOCTYPE definitions>' . $wsdl]
    ]);
    $result = $fixture->run(0, false);
    same(array_column($result, 'code'), [$expected, 'unexpected_response'], 'Classification for ' . $expected);
    same($result[0]['http_status'], $http ?: null, 'HTTP status for ' . $expected);
    same($fixture->requests[0][2], 1, 'Minimum timeout');
}

echo "Diagnostics probe fixtures passed.\n";
