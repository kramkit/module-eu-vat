<?php

declare(strict_types=1);

namespace KramKit\EuVat\Model\Registry;

use Magento\Framework\App\CacheInterface;
use Magento\Framework\Encryption\EncryptorInterface;
use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Store\Model\ScopeInterface;

class Validator
{
    private const JSON_HEADERS = ['Accept: application/json', 'Content-Type: application/json'];
    private const TEMPORARY_HTTP_STATUSES = [408, 500, 502, 503, 504];
    private const TEMPORARY_ERRORS = ['SERVICE_UNAVAILABLE', 'MS_UNAVAILABLE', 'TIMEOUT'];
    private const MAX_RESPONSE_BYTES = 1048576;

    private $config;
    private $cache;
    private $syntax;

    public function __construct(
        ScopeConfigInterface $config,
        CacheInterface $cache,
        Syntax $syntax,
        private EncryptorInterface $encryptor
    ) {
        $this->config = $config;
        $this->cache = $cache;
        $this->syntax = $syntax;
    }

    public function check(string $country, string $vat, int $storeId, bool $force = false): array
    {
        return $this->lookup($country, $vat, $storeId, $force, 'off');
    }

    public function forForm(string $country, string $vat, int $storeId): array
    {
        $mode = $this->config->getValue('kramkit_euvat/field/fill_mode', ScopeInterface::SCOPE_STORE, $storeId);

        return $this->lookup($country, $vat, $storeId, false, in_array($mode, ['ask', 'empty'], true) ? $mode : 'off');
    }

    private function lookup(string $country, string $vat, int $storeId, bool $force, string $mode): array
    {
        $p = $this->syntax->parse($country, $vat);
        $out = $p + ['name' => '', 'address' => '', 'reference' => '', 'checked_at' => '', 'cached' => false, 'reason' => $p['status']];
        if ($p['status'] !== 'ready') {
            return $out;
        }
        if ($p['country'] === 'NO' && !$this->flag('norway', $storeId)) {
            $out['status'] = 'unsupported';
            $out['reason'] = 'norway_disabled';

            return $out;
        }
        if (!$this->flag('online', $storeId)) {
            $out['status'] = 'unchecked';
            $out['reason'] = 'offline';

            return $out;
        }
        $requester = trim((string)$this->value('requester', $storeId));
        $request = null;
        if ($requester !== '' && $p['country'] !== 'NO') {
            $request = $this->syntax->parse('', $requester);
            if ($request['status'] !== 'ready' || $request['country'] === 'NO') {
                $out['status'] = 'unavailable';
                $out['reason'] = 'requester_invalid';

                return $out;
            }
        }
        $key = 'KRAMKIT_EUVAT_' . hash('sha256', $storeId . '|' . $p['number'] . '|' . ($request['number'] ?? ''));
        $validHours = max(0, min(720, (int)$this->value('valid_ttl', $storeId)));
        $invalidHours = max(0, min(720, (int)$this->value('invalid_ttl', $storeId)));
        $detailKey = $key . '_DETAILS';
        $fallback = null;
        if ($force) {
            $this->cache->remove($key);
            $this->cache->remove($detailKey);
        } else {
            $cached = $this->cache->load($key);
            $data = is_string($cached) ? json_decode($cached, true) : null;
            if (is_array($data) && in_array($data['status'] ?? '', ['valid','invalid'], true) && isset($data['checked_at'])) {
                $hours = $data['status'] === 'valid' ? $validHours : $invalidHours;
                $age = time() - (int)strtotime($data['checked_at'] . ' UTC');
                if ($age >= 0 && $age < $hours * 3600) {
                    $out['status'] = $data['status'];
                    $out['checked_at'] = $data['checked_at'];
                    $out['reference'] = (string)($data['reference'] ?? '');
                    $out['cached'] = true;
                    $out['reason'] = 'registry_' . $data['status'];

                    if ($mode === 'off' || $data['status'] !== 'valid') {
                        return $out;
                    }
                    $sealed = $this->cache->load($detailKey);
                    if (is_string($sealed) && $sealed !== '') {
                        try {
                            $saved = json_decode($this->encryptor->decrypt($sealed), true);
                            if (($saved['mode'] ?? '') === $mode && ($saved['at'] ?? '') === $out['checked_at']
                                && is_array($saved['fields'] ?? null)) {
                                return $out + ['suggestion' => $saved['fields']];
                            }
                        } catch (\Exception) {
                            $this->cache->remove($detailKey);
                        }
                    }
                    // Refresh optional form data without losing a usable status on a registry outage.
                    $fallback = $out;
                    $out['cached'] = false;
                    $out['reference'] = '';
                    $out['checked_at'] = '';
                }
            }
        }
        $out['status'] = 'unavailable';
        $out['reason'] = 'registry_unavailable';
        $timeout = max(1, min(30, (int)$this->value('timeout', $storeId) ?: 5));
        $retries = max(0, min(2, (int)$this->value('retries', $storeId)));
        $ipv4 = $this->flag('ipv4', $storeId);
        $code = $p['country'] === 'GR' ? 'EL' : $p['country'];
        if ($code !== 'NO' && $this->flag('preflight', $storeId)) {
            $statusKey = 'KRAMKIT_EUVAT_STATUS_' . $storeId . '_' . $code;
            $status = $this->cache->load($statusKey);
            if ($status === false) {
                $response = $this->request(
                    'https://ec.europa.eu/taxation_customs/vies/rest-api/check-status',
                    null,
                    $timeout,
                    $ipv4,
                    self::JSON_HEADERS
                );
                $s = $response['status'] === 200 ? $this->decode($response['body']) : null;
                $status = 'unknown';
                if (is_array($s) && isset($s['vow']['available']) && is_bool($s['vow']['available'])) {
                    if (!$s['vow']['available']) {
                        $status = 'down';
                    } elseif (isset($s['countries']) && is_array($s['countries'])) {
                        foreach ($s['countries'] as $entry) {
                            if (($entry['countryCode'] ?? '') === $code && ($entry['availability'] ?? '') === 'Unavailable') {
                                $status = 'down';
                            }
                        }
                    }
                }
                $this->cache->save($status, $statusKey, [], 60);
            }
            if ($status === 'down') {
                $out['reason'] = 'preflight_unavailable';

                return $fallback ?? $out;
            }
        }
        $norway = $code === 'NO';
        if ($norway) {
            $id = substr($p['number'], 2, 9);
            $url = 'https://data.brreg.no/enhetsregisteret/api/enheter/' . $id;
            $body = null;
        } else {
            $url = 'https://ec.europa.eu/taxation_customs/vies/rest-api/check-vat-number';
            $body = ['countryCode' => $code, 'vatNumber' => substr($p['number'], 2)];
            if ($request) {
                $body['requesterMemberStateCode'] = substr($request['number'], 0, 2);
                $body['requesterNumber'] = substr($request['number'], 2);
            }
        }
        $allowSoap = !$norway && $this->flag('soap_fallback', $storeId);
        $data = null;
        $payload = $body === null ? null : json_encode($body, JSON_THROW_ON_ERROR);
        for ($i = 0; $i <= $retries; $i++) {
            if ($i > 0) {
                usleep(150000 * $i);
            }
            $response = $this->request($url, $payload, $timeout, $ipv4, self::JSON_HEADERS);
            $candidate = $this->decode($response['body']);
            if ($response['status'] === 200 && $candidate !== null && ($norway
                ? $this->matchesNorway($candidate, $id) : $this->matchesVies($candidate, $body))) {
                $data = $candidate;
                break;
            }
            $retryable = $norway
                ? !$response['retryAfter'] && ($response['transient']
                    || in_array($response['status'], self::TEMPORARY_HTTP_STATUSES, true))
                : $this->isTemporaryViesFailure($response, $candidate, $body);
            if (!$retryable) {
                $allowSoap = false;
                break;
            }
        }
        if ($data === null && $allowSoap) {
            $response = $this->request(
                ViesSoap::URL,
                ViesSoap::request($body),
                min(5, $timeout),
                $ipv4,
                ['Accept: text/xml', 'Content-Type: text/xml; charset=UTF-8', 'SOAPAction: ""']
            );
            if ($response['status'] === 200 && $response['body'] !== null) {
                $data = ViesSoap::parse($response['body'], $body);
            }
        }
        if ($data === null) {
            return $fallback ?? $out;
        }
        if ($norway) {
            $valid = $data['registrertIMvaregisteret'];
            $out['name'] = is_string($data['navn'] ?? null) ? $data['navn'] : '';
        } else {
            $valid = $data['valid'];
            foreach (['name', 'address'] as $field) {
                $out[$field] = is_string($data[$field] ?? null) ? $data[$field] : '';
            }
            $out['reference'] = is_string($data['requestIdentifier'] ?? null) ? $data['requestIdentifier'] : '';
        }
        $out['status'] = $valid ? 'valid' : 'invalid';
        $out['reason'] = 'registry_' . $out['status'];
        $out['checked_at'] = gmdate('Y-m-d H:i:s');
        $ttl = $valid ? $validHours : $invalidHours;
        if ($mode !== 'off' && $valid) {
            $out['suggestion'] = Details::extract($p['country'], $data, $mode);
            if ($ttl > 0) {
                $details = ['at' => $out['checked_at'], 'mode' => $mode, 'fields' => $out['suggestion']];
                $this->cache->save($this->encryptor->encrypt(json_encode($details, JSON_THROW_ON_ERROR)), $detailKey, [], 600);
            }
        } else {
            $this->cache->remove($detailKey);
        }
        if ($ttl > 0) {
            $this->cache->save(json_encode(['status' => $out['status'], 'checked_at' => $out['checked_at'], 'reference' => $out['reference']]), $key, [], $ttl * 3600);
        }

        return $out;
    }

    private function matchesVies(array $data, array $identity): bool
    {
        return (empty($data['userError']) || in_array($data['userError'], ['VALID', 'INVALID'], true))
            && ($data['actionSucceed'] ?? null) !== false && empty($data['errorWrappers'])
            && ($data['countryCode'] ?? null) === $identity['countryCode']
            && ($data['vatNumber'] ?? null) === $identity['vatNumber']
            && is_bool($data['valid'] ?? null);
    }

    private function matchesNorway(array $data, string $id): bool
    {
        return ($data['organisasjonsnummer'] ?? null) === $id && is_bool($data['registrertIMvaregisteret'] ?? null);
    }

    private function isTemporaryViesFailure(array $response, ?array $data, array $identity): bool
    {
        $technicalStatus = in_array($response['status'], self::TEMPORARY_HTTP_STATUSES, true);
        if ($response['retryAfter'] || (!$technicalStatus && !in_array($response['status'], [0, 200], true))) {
            return false;
        }
        if ($response['body'] === null) {
            return $response['transient'] && in_array($response['status'], [0, 200], true);
        }
        foreach (['countryCode', 'vatNumber'] as $field) {
            if (isset($data[$field]) && $data[$field] !== $identity[$field]) {
                return false;
            }
        }
        $errors = [];
        if (isset($data['userError']) && $data['userError'] !== '') {
            $errors[] = $data['userError'];
        }
        if (isset($data['errorWrappers'])) {
            if (!is_array($data['errorWrappers'])) {
                return false;
            }
            foreach ($data['errorWrappers'] as $wrapper) {
                $errors[] = $wrapper['error'] ?? null;
            }
        }
        foreach ($errors as $error) {
            if (!in_array($error, self::TEMPORARY_ERRORS, true)) {
                return false;
            }
        }

        return $technicalStatus || $errors !== [];
    }

    private function value(string $key, int $storeId)
    {
        return $this->config->getValue('kramkit_euvat/validation/' . $key, ScopeInterface::SCOPE_STORE, $storeId);
    }

    private function flag(string $key, int $storeId): bool
    {
        return (bool)$this->value($key, $storeId);
    }

    private function decode(?string $body): ?array
    {
        $data = $body === null ? null : json_decode($body, true);

        return is_array($data) ? $data : null;
    }

    /** @return array{status: int, body: ?string, transient: bool, retryAfter: bool} */
    protected function request(string $url, ?string $body, int $timeout, bool $ipv4, array $headers): array
    {
        $failure = ['status' => 0, 'body' => null, 'transient' => false, 'retryAfter' => false];
        if (!function_exists('curl_init') || ($ch = curl_init($url)) === false) {
            return $failure;
        }
        $raw = '';
        $retryAfter = false;
        $options = [
            CURLOPT_CONNECTTIMEOUT => min(5, $timeout),
            CURLOPT_TIMEOUT => $timeout,
            CURLOPT_SSL_VERIFYPEER => true,
            CURLOPT_SSL_VERIFYHOST => 2,
            CURLOPT_FOLLOWLOCATION => false,
            CURLOPT_HTTPHEADER => $headers,
            CURLOPT_HEADERFUNCTION => static function ($handle, string $line) use (&$retryAfter): int {
                if (strncasecmp($line, 'Retry-After:', 12) === 0) {
                    $retryAfter = true;
                }

                return strlen($line);
            },
            CURLOPT_WRITEFUNCTION => static function ($handle, string $chunk) use (&$raw): int {
                $length = strlen($chunk);
                if (strlen($raw) + $length > self::MAX_RESPONSE_BYTES) {
                    return 0;
                }
                $raw .= $chunk;

                return $length;
            },
        ];
        if ($ipv4) {
            $options[CURLOPT_IPRESOLVE] = CURL_IPRESOLVE_V4;
        }
        if ($body !== null) {
            $options[CURLOPT_POST] = true;
            $options[CURLOPT_POSTFIELDS] = $body;
        }
        if (!curl_setopt_array($ch, $options)) {
            return $failure;
        }
        $ok = curl_exec($ch) === true;
        $error = curl_errno($ch);

        return [
            'status' => (int)curl_getinfo($ch, CURLINFO_HTTP_CODE),
            'body' => $ok ? $raw : null,
            'retryAfter' => $retryAfter,
            'transient' => in_array($error, [
                CURLE_COULDNT_RESOLVE_HOST,
                CURLE_COULDNT_CONNECT,
                CURLE_OPERATION_TIMEDOUT,
                CURLE_GOT_NOTHING,
                CURLE_SEND_ERROR,
                CURLE_RECV_ERROR,
            ], true),
        ];
    }
}
