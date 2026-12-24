<?php

declare(strict_types=1);

namespace KramKit\EuVat\Model\Registry;

use DOMDocument;
use DOMElement;
use DOMXPath;

final class ViesSoap
{
    public const URL = 'https://ec.europa.eu/taxation_customs/vies/services/checkVatService';

    private const ENVELOPE = 'http://schemas.xmlsoap.org/soap/envelope/';
    private const TYPES = 'urn:ec.europa.eu:taxud:vies:services:checkVat:types';
    private const SCHEMA_INSTANCE = 'http://www.w3.org/2001/XMLSchema-instance';

    public static function request(array $identity): string
    {
        $operation = self::operation($identity);
        $fields = ['countryCode' => $identity['countryCode'], 'vatNumber' => $identity['vatNumber']];
        if (isset($identity['requesterNumber'])) {
            $fields['requesterCountryCode'] = $identity['requesterMemberStateCode'];
            $fields['requesterVatNumber'] = $identity['requesterNumber'];
        }
        $xml = '<?xml version="1.0" encoding="UTF-8"?>'
            . '<soap:Envelope xmlns:soap="' . self::ENVELOPE . '" xmlns:vies="' . self::TYPES . '">'
            . '<soap:Body><vies:' . $operation . '>';
        foreach ($fields as $tag => $value) {
            $escaped = htmlspecialchars($value, ENT_XML1 | ENT_QUOTES, 'UTF-8');
            $xml .= '<vies:' . $tag . '>' . $escaped . '</vies:' . $tag . '>';
        }

        return $xml . '</vies:' . $operation . '></soap:Body></soap:Envelope>';
    }

    public static function parse(string $xml, array $identity): ?array
    {
        if ($xml === '') {
            return null;
        }
        $document = new DOMDocument();
        $options = LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING;
        if (!$document->loadXML($xml, $options) || $document->doctype !== null) {
            return null;
        }
        $xpath = new DOMXPath($document);
        $xpath->registerNamespace('soap', self::ENVELOPE);
        $xpath->registerNamespace('vies', self::TYPES);
        $bodies = $xpath->query('/soap:Envelope/soap:Body');
        if ($bodies->length !== 1) {
            return null;
        }
        $response = $xpath->query('*', $bodies->item(0));
        $result = $response->item(0);
        if ($response->length !== 1 || !$result instanceof DOMElement || $result->namespaceURI !== self::TYPES
            || $result->localName !== self::operation($identity) . 'Response'
        ) {
            return null;
        }
        if (self::value($xpath, $result, 'countryCode') !== $identity['countryCode']
            || self::value($xpath, $result, 'vatNumber') !== $identity['vatNumber']
        ) {
            return null;
        }
        $valid = match (trim(self::value($xpath, $result, 'valid') ?? '')) {
            'true', '1' => true,
            'false', '0' => false,
            default => null,
        };
        if ($valid === null) {
            return null;
        }

        $data = ['valid' => $valid];
        $fields = ['name' => 'name', 'address' => 'address'];
        if (isset($identity['requesterNumber'])) {
            $data['requestIdentifier'] = self::value($xpath, $result, 'requestIdentifier') ?? '';
            $fields = [
                'name' => 'traderName',
                'address' => 'traderAddress',
                'traderStreet' => 'traderStreet',
                'traderPostalCode' => 'traderPostcode',
                'traderCity' => 'traderCity',
            ];
        }
        if ($valid) {
            foreach ($fields as $field => $tag) {
                $data[$field] = self::value($xpath, $result, $tag) ?? '';
            }
        }

        return $data;
    }

    private static function operation(array $identity): string
    {
        return isset($identity['requesterNumber']) ? 'checkVatApprox' : 'checkVat';
    }

    private static function value(DOMXPath $xpath, DOMElement $response, string $field): ?string
    {
        $values = $xpath->query('vies:' . $field, $response, false);
        $node = $values->item(0);
        if ($values->length !== 1 || !$node instanceof DOMElement || $xpath->query('*', $node)->length > 0
            || in_array(trim($node->getAttributeNS(self::SCHEMA_INSTANCE, 'nil')), ['true', '1'], true)
        ) {
            return null;
        }

        return $node->textContent;
    }
}
