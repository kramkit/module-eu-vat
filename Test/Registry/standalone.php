<?php

declare(strict_types=1);

namespace Magento\Framework\App\Config { interface ScopeConfigInterface
{
    public function getValue($path, $scope = null, $code = null);
} }

namespace Magento\Framework\App { interface CacheInterface
{
    public function load($id);

    public function save($data, $id, $tags = [], $lifeTime = null);
} }

namespace Magento\Store\Model { class ScopeInterface
{
    public const SCOPE_STORE = 'store';
} }

namespace Magento\Framework\Encryption { interface EncryptorInterface
{
} }

namespace {
    use KramKit\EuVat\Model\Registry\Syntax;
    use KramKit\EuVat\Model\Registry\Validator;
    use KramKit\EuVat\Model\Registry\ViesSoap;
    use Magento\Framework\Encryption\EncryptorInterface;

    require __DIR__ . '/../../Model/Registry/Details.php';
    require __DIR__ . '/../../Model/Registry/Syntax.php';
    require __DIR__ . '/../../Model/Registry/Validator.php';
    require __DIR__ . '/../../Model/Registry/ViesSoap.php';

    class Config implements \Magento\Framework\App\Config\ScopeConfigInterface
    {
        public function __construct(private array $values = [])
        {
        }

        public function getValue($path, $scope = null, $code = null)
        {
            return $this->values[basename($path)] ?? null;
        }
    }

    class Cache implements \Magento\Framework\App\CacheInterface
    {
        public array $entries = [];

        public function load($id)
        {
            return $this->entries[$id] ?? false;
        }

        public function save($data, $id, $tags = [], $lifeTime = null)
        {
            $this->entries[$id] = $data;
        }

        public function remove($id)
        {
            unset($this->entries[$id]);
        }
    }

    class FixtureValidator extends Validator
    {
        public array $calls = [];
        public array $responses = [];

        protected function request(string $url, ?string $body, int $timeout, bool $ipv4, array $headers): array
        {
            $this->calls[] = compact('url', 'body', 'timeout', 'ipv4', 'headers');

            return array_shift($this->responses) ?? throw new RuntimeException('Unexpected registry request');
        }
    }

    function expect(bool $condition, string $message): void
    {
        if (!$condition) {
            throw new RuntimeException($message);
        }
    }

    function reply(int $status, ?string $body = '', bool $transient = false, bool $retryAfter = false): array
    {
        return compact('status', 'body', 'transient', 'retryAfter');
    }

    function envelope(string $body): string
    {
        return '<soap:Envelope xmlns:soap="http://schemas.xmlsoap.org/soap/envelope/"'
            . ' xmlns:v="urn:ec.europa.eu:taxud:vies:services:checkVat:types">'
            . '<soap:Body>' . $body . '</soap:Body></soap:Envelope>';
    }

    $s = new Syntax();
    $cases = [['GR','EL123456789','ready','GR','EL123456789'],['','gr123456789','ready','GR','EL123456789'],['DE','FR12345678901','mismatch','DE','FR12345678901'],['DE','123','malformed','DE','DE123'],['','XI123456789','ready','XI','XI123456789'],['NO','123456789MVA','ready','NO','NO123456789MVA'],['US','123','unsupported','US','123'],['DE','','empty','DE','']];
    foreach ($cases as [$country,$vat,$status,$iso,$number]) {
        $r = $s->parse($country, $vat);
        if ($r !== compact('status') + ['country' => $iso,'number' => $number]) {
            throw new \RuntimeException(json_encode($r));
        }
    }
    $encryptor = new class () implements EncryptorInterface {
        public function encrypt(string $data): string
        {
            return 'test-only:' . base64_encode($data);
        }

        public function decrypt(string $data): string
        {
            return base64_decode(substr($data, strlen('test-only:')));
        }
    };
    $offline = new FixtureValidator(new Config(['soap_fallback' => 1]), new Cache(), $s, $encryptor);
    expect($offline->check('DE', '123456789', 1)['status'] === 'unchecked', 'Offline must not validate');
    expect($offline->calls === [], 'Offline must not contact a registry');

    $temporary = reply(503, '{"actionSucceed":false,"errorWrappers":[{"error":"SERVICE_UNAVAILABLE"}]}');
    $timeout = reply(0, null, true);
    $valid = '<v:countryCode>EL</v:countryCode><v:vatNumber>123456789</v:vatNumber><v:valid>1</v:valid>';
    $details = '<v:traderName>Atelier &amp; Sønder</v:traderName><v:traderStreet>Rue de l’Été 2</v:traderStreet>'
        . '<v:traderPostcode>12345</v:traderPostcode><v:traderCity>Lyon</v:traderCity>'
        . '<v:requestIdentifier>TEST-CONSULTATION</v:requestIdentifier>';
    $approx = envelope('<v:checkVatApproxResponse>' . $valid . $details . '</v:checkVatApproxResponse>');
    $cache = new Cache();
    $options = ['online' => 1, 'soap_fallback' => 1];
    $check = new FixtureValidator(new Config($options + [
        'timeout' => 12, 'retries' => 1, 'ipv4' => 1, 'requester' => 'FR00123456789', 'valid_ttl' => 1,
        'fill_mode' => 'ask',
    ]), $cache, $s, $encryptor);
    $check->responses = [$temporary, $timeout, reply(200, $approx)];
    $result = $check->forForm('GR', 'EL123456789', 1);
    expect($result['status'] === 'valid' && $result['reason'] === 'registry_valid' && $result['country'] === 'GR'
        && $result['reference'] === 'TEST-CONSULTATION' && $result['checked_at'] !== '', 'SOAP must preserve result shape');
    expect($result['suggestion'] === [
        'company' => 'Atelier & Sønder', 'street' => 'Rue de l’Été 2', 'postcode' => '12345', 'city' => 'Lyon',
    ], 'SOAP trader fields must support normal form suggestions');
    expect(count($check->calls) === 3 && $check->calls[0] === $check->calls[1], 'REST must use its configured retries first');
    $soap = $check->calls[2];
    expect($soap['url'] === ViesSoap::URL && $soap['timeout'] === 5 && $soap['ipv4']
        && in_array('SOAPAction: ""', $soap['headers'], true)
        && str_contains($soap['body'], '<vies:checkVatApprox>')
        && str_contains($soap['body'], '<vies:countryCode>EL</vies:countryCode>')
        && str_contains($soap['body'], '<vies:vatNumber>123456789</vies:vatNumber>')
        && str_contains($soap['body'], '<vies:requesterCountryCode>FR</vies:requesterCountryCode>')
        && str_contains($soap['body'], '<vies:requesterVatNumber>00123456789</vies:requesterVatNumber>'),
        'SOAP must use the official endpoint, compatible request fields and bounded timeout');
    $cached = $check->check('GR', '123456789', 1);
    expect($cached['cached'] && $cached['reference'] === 'TEST-CONSULTATION' && $cached['name'] === ''
        && $cached['address'] === '' && !isset($cached['suggestion']), 'Status cache must retain only evidence');
    expect($check->forForm('GR', '123456789', 1)['suggestion'] === $result['suggestion']
        && count($check->calls) === 3, 'Form suggestions must use the encrypted details cache');

    $invalid = str_replace('<v:valid>1', '<v:valid>0', $valid);
    $basic = envelope('<v:checkVatResponse>' . $invalid . '</v:checkVatResponse>');
    $check = new FixtureValidator(new Config($options + ['timeout' => 2]), new Cache(), $s, $encryptor);
    $check->responses = [reply(200, '{"userError":"MS_UNAVAILABLE","valid":false}'), reply(200, $basic)];
    $result = $check->check('GR', 'EL123456789', 1);
    expect($result['status'] === 'invalid' && $result['reference'] === '', 'SOAP can confirm a matching invalid VAT number');
    expect($check->calls[1]['timeout'] === 2 && str_contains($check->calls[1]['body'], '<vies:checkVat>')
        && !str_contains($check->calls[1]['body'], 'requester'), 'SOAP must omit an unconfigured requester');

    $failureCases = [
        [reply(400, '{"userError":"INVALID_INPUT"}'), 'unavailable'],
        [reply(429), 'unavailable'],
        [reply(503, '', false, true), 'unavailable'],
        [reply(500, '{"errorWrappers":[{"error":"GLOBAL_MAX_CONCURRENT_REQ"}]}'), 'unavailable'],
        [reply(200, '{"countryCode":"DE","vatNumber":"123456789","valid":true}'), 'unavailable'],
        [reply(200, '{"countryCode":"EL","vatNumber":"123456789","valid":true}'), 'valid'],
        [reply(200, '{"countryCode":"EL","vatNumber":"123456789","valid":false}'), 'invalid'],
        [reply(0, null), 'unavailable'],
    ];
    foreach ($failureCases as [$rest, $expected]) {
        $check = new FixtureValidator(new Config($options + ['retries' => 2]), new Cache(), $s, $encryptor);
        $check->responses = [$rest];
        expect($check->check('GR', '123456789', 1)['status'] === $expected, 'REST outcome must not trigger SOAP');
        expect(count($check->calls) === 1, 'Permanent failures and rate limits must stop retries');
    }

    $check = new FixtureValidator(new Config(['online' => 1]), new Cache(), $s, $encryptor);
    $check->responses = [$temporary];
    expect($check->check('GR', '123456789', 1)['status'] === 'unavailable', 'SOAP must be opt-in');
    $check = new FixtureValidator(new Config($options + ['preflight' => 1]), new Cache(), $s, $encryptor);
    $check->responses = [reply(200, '{"vow":{"available":false}}')];
    expect(
        $check->check('GR', '123456789', 1)['reason'] === 'preflight_unavailable' && count($check->calls) === 1,
        'SOAP must honor a down preflight status'
    );
    $check = new FixtureValidator(new Config($options + ['requester' => 'DE123']), new Cache(), $s, $encryptor);
    expect($check->check('GR', '123456789', 1)['reason'] === 'requester_invalid', 'SOAP must honor invalid requester');
    $check = new FixtureValidator(new Config($options + ['norway' => 1]), new Cache(), $s, $encryptor);
    $check->responses = [$temporary];
    expect($check->check('NO', '123456789MVA', 1)['status'] === 'unavailable', 'Norway must not fall back to VIES');

    $xmlFailures = [
        reply(500, $basic),
        reply(200, '<not-xml'),
        reply(200, envelope('<soap:Fault><faultstring>MS_UNAVAILABLE</faultstring></soap:Fault>')),
        reply(200, str_replace('123456789', '123456788', $basic)),
        reply(200, str_replace('>EL<', '>DE<', $basic)),
        reply(200, str_replace('<v:valid>0', '<v:valid>maybe', $basic)),
        reply(200, str_replace('</v:valid>', '</v:valid><v:valid>1</v:valid>', $basic)),
        reply(200, str_replace('<v:valid>', '<v:valid xmlns:xsi="http://www.w3.org/2001/XMLSchema-instance" xsi:nil="true">', $basic)),
        reply(200, str_replace('checkVatResponse', 'checkVatApproxResponse', $basic)),
        reply(200, str_replace('urn:ec.europa.eu:', 'urn:other:', $basic)),
        reply(200, '<!DOCTYPE soap:Envelope [<!ENTITY fixture SYSTEM "file:///nonexistent-vies-fixture">]>'
            . str_replace('<v:valid>0', '<v:valid>&fixture;', $basic)),
    ];
    $entityLoads = 0;
    libxml_set_external_entity_loader(static function () use (&$entityLoads) {
        $entityLoads++;

        return null;
    });
    try {
        foreach ($xmlFailures as $soapResponse) {
            $cache = new Cache();
            $check = new FixtureValidator(new Config($options + ['invalid_ttl' => 1]), $cache, $s, $encryptor);
            $check->responses = [$temporary, $soapResponse];
            $result = $check->check('GR', 'EL123456789', 1);
            expect($result['status'] === 'unavailable' && $result['checked_at'] === '' && $cache->entries === [],
                'Failed SOAP must not produce or cache evidence');
        }
        expect($entityLoads === 0, 'Parsing must not resolve external entities');
    } finally {
        libxml_set_external_entity_loader(null);
    }

    echo "Registry fixtures passed\n";
}
