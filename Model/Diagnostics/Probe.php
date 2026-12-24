<?php

declare(strict_types=1);

namespace KramKit\EuVat\Model\Diagnostics;

class Probe
{
    private const REST_STATUS = 'https://ec.europa.eu/taxation_customs/vies/rest-api/check-status';
    private const SOAP_WSDL = 'https://ec.europa.eu/taxation_customs/vies/checkVatService.wsdl';
    private const WSDL_NAMESPACE = 'http://schemas.xmlsoap.org/wsdl/';
    private const VIES_NAMESPACE = 'urn:ec.europa.eu:taxud:vies:services:checkVat';

    public const MAX_TIMEOUT = 5;
    private const MAX_BYTES = 131072;

    public function run(int $timeout, bool $ipv4): array
    {
        $timeout = max(1, min(self::MAX_TIMEOUT, $timeout));

        return [
            $this->check('rest', (string)__('VIES REST status'), self::REST_STATUS, 'application/json', $timeout, $ipv4),
            $this->check('wsdl', (string)__('VIES SOAP definition'), self::SOAP_WSDL, 'text/xml, application/xml', $timeout, $ipv4)
        ];
    }

    private function check(
        string $key,
        string $label,
        string $url,
        string $accept,
        int $timeout,
        bool $ipv4
    ): array {
        $start = hrtime(true);
        $result = $this->fetch($url, $accept, $timeout, $ipv4);
        $http = $result['http'];
        $code = $result['code'];
        if ($code === 'response') {
            $code = match (true) {
                $http === 200 => $key === 'rest' ? $this->restStatus($result['body']) : $this->wsdlStatus($result['body']),
                $http >= 300 && $http < 400 => 'redirect',
                in_array($http, [401, 403, 407], true) => 'access_denied',
                $http === 429 => 'rate_limited',
                $http >= 500 && $http < 600 => 'http_unavailable',
                default => 'unexpected_http_status'
            };
        }
        [$level, $value, $action] = match ($code) {
            'available' => ['ok', __('Available'), null],
            'degraded' => ['warning', __('Some national registries report an outage'), __('Review the Commission’s service status and retry the affected registrations later.')],
            'service_unavailable' => ['error', __('VIES reports an outage'), __('Retry after the Commission restores service.')],
            'timeout' => ['error', __('Connection or response timed out'), __('Check outbound connectivity and retry. Each diagnostic request stops after at most %1 seconds.', self::MAX_TIMEOUT)],
            'dns' => ['error', __('DNS lookup failed'), __('Check DNS resolution for ec.europa.eu from this runtime and verify any outbound proxy settings.')],
            'tls' => ['error', __('TLS negotiation or certificate verification failed'), __('Check the server clock, trusted CA bundle, and PHP curl.cainfo. Keep certificate verification enabled.')],
            'connect' => ['error', __('Connection failed'), __('Check egress to ec.europa.eu over HTTPS and verify the store’s IPv4 setting if necessary.')],
            'curl_unavailable' => ['error', __('PHP cURL is unavailable'), __('Enable the cURL extension for the PHP runtime running diagnostics.')],
            'xml_unavailable' => ['error', __('PHP DOM is unavailable'), __('Enable PHP DOM to inspect the SOAP definition.')],
            'redirect' => ['error', __('The endpoint returned a redirect'), __('Check the official endpoint and any outbound proxy policy.')],
            'access_denied' => ['error', __('The endpoint or proxy rejected access'), __('Verify HTTPS egress and proxy access for ec.europa.eu.')],
            'rate_limited' => ['warning', __('The endpoint rate-limited the probe'), __('Wait before running the probe again.')],
            'http_unavailable' => ['error', __('The endpoint returned a server error'), __('Retry later and check the Commission’s public service status.')],
            'unexpected_http_status' => ['error', __('The endpoint returned an unexpected HTTP status'), __('Check the official endpoint and any outbound proxy policy.')],
            'response_too_large' => ['error', __('The endpoint exceeded the diagnostic response limit'), __('Check whether the proxy or endpoint returned an unexpected document.')],
            'unexpected_response' => ['error', __('The endpoint returned an unexpected document'), __('Check the official endpoint and any outbound proxy policy.')],
            default => ['error', __('The request failed'), __('Check PHP cURL, outbound HTTPS connectivity, and proxy settings.')]
        };

        return [
            'key' => $key,
            'label' => $label,
            'level' => $level,
            'value' => (string)$value,
            'action' => $action === null ? null : (string)$action,
            'code' => $code,
            'http_status' => $http ?: null,
            'duration_ms' => (int)round((hrtime(true) - $start) / 1000000)
        ];
    }

    /** Fetches a fixed endpoint. Only classified results leave this service. */
    protected function fetch(string $url, string $accept, int $timeout, bool $ipv4): array
    {
        if (!is_callable('curl_init') || !is_callable('curl_exec') || !is_callable('curl_setopt_array')) {
            return ['code' => 'curl_unavailable', 'http' => 0, 'body' => ''];
        }
        $curl = curl_init($url);
        $body = '';
        $tooLarge = false;
        $options = [
            CURLOPT_HTTPGET => true,
            CURLOPT_HTTPHEADER => ['Accept: ' . $accept],
            CURLOPT_CONNECTTIMEOUT => min(3, $timeout),
            CURLOPT_TIMEOUT => $timeout,
            CURLOPT_FOLLOWLOCATION => false,
            CURLOPT_SSL_VERIFYPEER => true,
            CURLOPT_SSL_VERIFYHOST => 2,
            CURLOPT_WRITEFUNCTION => static function ($handle, string $chunk) use (&$body, &$tooLarge): int {
                if (strlen($body) + strlen($chunk) > self::MAX_BYTES) {
                    $tooLarge = true;

                    return 0;
                }
                $body .= $chunk;

                return strlen($chunk);
            }
        ];
        if ($ipv4) {
            $options[CURLOPT_IPRESOLVE] = CURL_IPRESOLVE_V4;
        }
        if ($curl === false || !curl_setopt_array($curl, $options)) {
            return ['code' => 'transport_error', 'http' => 0, 'body' => ''];
        }

        $success = curl_exec($curl);
        $http = (int)curl_getinfo($curl, CURLINFO_HTTP_CODE);
        $code = match (true) {
            $tooLarge => 'response_too_large',
            $success !== false => 'response',
            default => match (curl_errno($curl)) {
                CURLE_COULDNT_RESOLVE_HOST, CURLE_COULDNT_RESOLVE_PROXY => 'dns',
                CURLE_COULDNT_CONNECT => 'connect',
                CURLE_OPERATION_TIMEDOUT => 'timeout',
                CURLE_SSL_CONNECT_ERROR, CURLE_SSL_CACERT, CURLE_SSL_CERTPROBLEM,
                CURLE_SSL_CACERT_BADFILE, CURLE_SSL_CIPHER => 'tls',
                default => 'transport_error'
            }
        };

        return ['code' => $code, 'http' => $http, 'body' => $body];
    }

    private function restStatus(string $body): string
    {
        $data = json_decode($body, true);
        $available = $data['vow']['available'] ?? null;
        if ($available === false) {
            return 'service_unavailable';
        }
        if ($available !== true) {
            return 'unexpected_response';
        }
        foreach ((array)($data['countries'] ?? []) as $country) {
            if (($country['availability'] ?? null) === 'Unavailable') {
                return 'degraded';
            }
        }

        return 'available';
    }

    private function wsdlStatus(string $body): string
    {
        if (!class_exists(\DOMDocument::class)) {
            return 'xml_unavailable';
        }
        if ($body === '') {
            return 'unexpected_response';
        }
        $document = new \DOMDocument();
        $loaded = $document->loadXML($body, LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING);
        $root = $document->documentElement;
        if (!$loaded || $document->doctype !== null || !$root instanceof \DOMElement
            || $root->localName !== 'definitions' || $root->namespaceURI !== self::WSDL_NAMESPACE
            || $root->getAttribute('targetNamespace') !== self::VIES_NAMESPACE) {
            return 'unexpected_response';
        }
        $xpath = new \DOMXPath($document);
        $xpath->registerNamespace('w', self::WSDL_NAMESPACE);

        return $xpath->evaluate("boolean(/w:definitions/w:portType/w:operation[@name='checkVat'])")
            && $xpath->evaluate("boolean(/w:definitions/w:service[@name='checkVatService'])")
            ? 'available' : 'unexpected_response';
    }
}
