<?php

declare(strict_types=1);

namespace App\Services\Saml;

use App\Contracts\SamlServiceInterface;
use DOMDocument;
use DOMElement;

final readonly class SamlService implements SamlServiceInterface
{
    private const ASSERTION_NAMESPACE = 'urn:oasis:names:tc:SAML:2.0:assertion';
    private const SIGNATURE_NAMESPACE = 'http://www.w3.org/2000/09/xmldsig#';
    private const MAX_ASSERTION_BYTES = 262144;
    private const BEARER_CONFIRMATION = 'urn:oasis:names:tc:SAML:2.0:cm:bearer';
    private const RSA_SHA256 = 'http://www.w3.org/2001/04/xmldsig-more#rsa-sha256';
    private const SHA256_DIGEST = 'http://www.w3.org/2001/04/xmlenc#sha256';
    private const ENVELOPED_SIGNATURE = 'http://www.w3.org/2000/09/xmldsig#enveloped-signature';
    private const DEFAULT_CLOCK_SKEW = 60;

    public function parse(string $xml): array
    {
        if (strlen($xml) > self::MAX_ASSERTION_BYTES) {
            return $this->failure('Assertion muito grande');
        }

        $document = $this->loadDocument($xml);

        if ($document === null) {
            return $this->failure('XML mal formado');
        }

        $issuerNodes = $document->getElementsByTagNameNS(self::ASSERTION_NAMESPACE, 'Issuer');

        if ($issuerNodes->length === 0) {
            return $this->failure('Issuer ausente');
        }

        $subjectNodes = $document->getElementsByTagNameNS(self::ASSERTION_NAMESPACE, 'Subject');

        if ($subjectNodes->length === 0) {
            return $this->failure('Subject ausente');
        }

        $subject = $subjectNodes->item(0);
        $nameIdNodes = $subject?->getElementsByTagNameNS(self::ASSERTION_NAMESPACE, 'NameID') ?? [];
        $nameId = $nameIdNodes->length > 0 ? trim($nameIdNodes->item(0)?->textContent ?? '') : null;
        $conditionsNode = $document->getElementsByTagNameNS(self::ASSERTION_NAMESPACE, 'Conditions')->item(0);
        $notBefore = $conditionsNode?->getAttribute('NotBefore') ?: null;
        $notOnOrAfter = $conditionsNode?->getAttribute('NotOnOrAfter') ?: null;
        $audiences = [];

        foreach ($conditionsNode?->getElementsByTagNameNS(self::ASSERTION_NAMESPACE, 'Audience') ?? [] as $audience) {
            $audiences[] = trim($audience->textContent);
        }

        return [
            'valid' => true,
            'error' => '',
            'data' => [
                'issuer' => trim($issuerNodes->item(0)?->textContent ?? ''),
                'name_id' => $nameId === '' ? null : $nameId,
                'conditions' => [
                    'not_before' => $notBefore,
                    'not_on_or_after' => $notOnOrAfter,
                    'audiences' => $audiences,
                ],
                'subject' => [
                    'confirmation' => $this->parseConfirmation($subject),
                ],
            ],
        ];
    }

    public function validateAssertion(
        string $assertion,
        array $trustConfig,
        string $recipient,
        ?string $clientId = null,
    ): array {
        $xml = $this->decode($assertion);

        if ($xml === null) {
            return $this->failure('Assertion não pôde ser decodificada (XML/Base64)');
        }

        $parsed = $this->parse($xml);

        if (!$parsed['valid']) {
            return $this->failure($parsed['error']);
        }

        $data = $parsed['data'];
        $issuers = $trustConfig['issuers'] ?? [];

        if (!is_array($issuers) || !in_array($data['issuer'], $issuers, true)) {
            return $this->failure('Issuer não confiável: ' . $data['issuer']);
        }

        $publicKey = $this->publicKey($trustConfig['keys'] ?? []);

        if ($publicKey === null) {
            return $this->failure('Chave pública de confiança não configurada');
        }

        $document = $this->loadDocument($xml);

        if ($document === null) {
            return $this->failure('XML mal formado para validação de assinatura');
        }

        $signature = $this->validateSignature($document, $publicKey);

        if (!$signature['valid']) {
            return $this->failure($signature['error']);
        }

        $conditions = $this->validateConditions($data, $trustConfig, $clientId ?? '');

        if (!$conditions['valid']) {
            return $this->failure($conditions['error']);
        }

        $confirmation = $this->validateSubjectConfirmation($data, $recipient);

        if (!$confirmation['valid']) {
            return $this->failure($confirmation['error']);
        }

        return [
            'valid' => true,
            'error' => '',
            'subject' => $data['name_id'],
            'issuer' => $data['issuer'],
        ];
    }

    public function decode(string $assertion): ?string
    {
        $trimmed = trim($assertion);

        if (str_starts_with($trimmed, '<?xml') || str_starts_with($trimmed, '<saml')) {
            return $assertion;
        }

        $decoded = base64_decode($trimmed, true);

        if ($decoded !== false && $this->looksLikeXml($decoded)) {
            return $decoded;
        }

        $padded = $trimmed . str_repeat('=', (4 - strlen($trimmed) % 4) % 4);
        $decoded = base64_decode(strtr($padded, '-_', '+/'), true);

        return $decoded !== false && $this->looksLikeXml($decoded) ? $decoded : null;
    }

    public function issuer(string $assertion): ?string
    {
        $xml = $this->decode($assertion);

        if ($xml === null) {
            return null;
        }

        $parsed = $this->parse($xml);

        return $parsed['valid'] ? $parsed['data']['issuer'] : null;
    }

    private function looksLikeXml(string $value): bool
    {
        return str_starts_with($value, '<?xml') || str_starts_with($value, '<saml');
    }

    private function loadDocument(string $xml): ?DOMDocument
    {
        $document = new DOMDocument();
        $previous = libxml_use_internal_errors(true);

        try {
            $loaded = $document->loadXML($xml, LIBXML_NONET | LIBXML_COMPACT);
        } finally {
            libxml_clear_errors();
            libxml_use_internal_errors($previous);
        }

        if (!$loaded || $document->doctype !== null) {
            return null;
        }

        return $document;
    }

    /** @return array<string, mixed>|null */
    private function parseConfirmation(?\DOMNode $subject): ?array
    {
        $confirmations = $subject?->getElementsByTagNameNS(self::ASSERTION_NAMESPACE, 'SubjectConfirmation') ?? [];

        foreach ($confirmations as $confirmation) {
            if ($confirmation->getAttribute('Method') !== self::BEARER_CONFIRMATION) {
                continue;
            }

            $recipients = [];
            $notOnOrAfter = null;

            foreach ($confirmation->getElementsByTagNameNS(self::ASSERTION_NAMESPACE, 'SubjectConfirmationData') as $data) {
                $notOnOrAfter = $data->getAttribute('NotOnOrAfter') ?: null;
                $recipient = $data->getAttribute('Recipient');

                if ($recipient !== '') {
                    $recipients[] = $recipient;
                }
            }

            return [
                'method' => self::BEARER_CONFIRMATION,
                'recipients' => $recipients,
                'not_on_or_after' => $notOnOrAfter,
            ];
        }

        return null;
    }

    /** @param array<string, mixed> $keys */
    private function publicKey(array $keys): ?string
    {
        $pem = $keys['public_key_pem'] ?? null;

        if (is_string($pem) && $pem !== '') {
            return $pem;
        }

        $certificate = $keys['x509'] ?? null;

        if (!is_string($certificate) || $certificate === '') {
            return null;
        }

        $parsed = openssl_x509_read($certificate);

        if ($parsed === false) {
            return null;
        }

        $key = openssl_pkey_get_public($parsed);

        if ($key === false) {
            return null;
        }

        $details = openssl_pkey_get_details($key);

        return is_array($details) && isset($details['key']) && is_string($details['key']) ? $details['key'] : null;
    }

    /** @return array{valid: bool, error: string} */
    private function validateSignature(DOMDocument $document, string $publicKeyPem): array
    {
        $signature = $document->getElementsByTagNameNS(self::SIGNATURE_NAMESPACE, 'Signature')->item(0);

        if (!$signature instanceof DOMElement) {
            return $this->failure('Assinatura não encontrada');
        }

        $signedInfo = $signature->getElementsByTagNameNS(self::SIGNATURE_NAMESPACE, 'SignedInfo')->item(0);

        if (!$signedInfo instanceof DOMElement) {
            return $this->failure('SignedInfo não encontrado');
        }

        $canonicalization = $signedInfo->getElementsByTagNameNS(self::SIGNATURE_NAMESPACE, 'CanonicalizationMethod')->item(0);
        $signatureMethod = $signedInfo->getElementsByTagNameNS(self::SIGNATURE_NAMESPACE, 'SignatureMethod')->item(0);

        if (!$canonicalization instanceof DOMElement || !$signatureMethod instanceof DOMElement) {
            return $this->failure('CanonicalizationMethod ou SignatureMethod ausente');
        }

        if ($signatureMethod->getAttribute('Algorithm') !== self::RSA_SHA256) {
            return $this->failure('Algoritmo de assinatura não suportado: ' . $signatureMethod->getAttribute('Algorithm'));
        }

        $canonicalAlgorithm = $canonicalization->getAttribute('Algorithm');

        if (!in_array($canonicalAlgorithm, [
            'http://www.w3.org/TR/2001/REC-xml-c14n-20010315',
            'http://www.w3.org/2001/10/xml-exc-c14n#',
        ], true)) {
            return $this->failure('Algoritmo de canonicalização não suportado: ' . $canonicalAlgorithm);
        }

        $signatureValueNode = $signature->getElementsByTagNameNS(self::SIGNATURE_NAMESPACE, 'SignatureValue')->item(0);

        if (!$signatureValueNode instanceof DOMElement) {
            return $this->failure('SignatureValue ausente');
        }

        $signatureBytes = base64_decode(trim($signatureValueNode->textContent), true);

        if ($signatureBytes === false) {
            return $this->failure('SignatureValue Base64 inválido');
        }

        $key = openssl_pkey_get_public($publicKeyPem);

        if ($key === false) {
            return $this->failure('Chave pública inválida');
        }

        if (openssl_verify($signedInfo->C14N(), $signatureBytes, $key, OPENSSL_ALGO_SHA256) !== 1) {
            return $this->failure('Assinatura inválida');
        }

        return $this->validateReferences($document, $signature);
    }

    /** @return array{valid: bool, error: string} */
    private function validateReferences(DOMDocument $document, DOMElement $signature): array
    {
        $references = $signature->getElementsByTagNameNS(self::SIGNATURE_NAMESPACE, 'Reference');

        if ($references->length === 0) {
            return $this->failure('Reference ausente');
        }

        foreach ($references as $reference) {
            $uri = $reference->getAttribute('URI');

            if ($uri !== '' && $uri !== '#') {
                return $this->failure('Reference com URI não suportado: ' . $uri);
            }

            $hasEnvelopedTransform = false;

            foreach ($reference->getElementsByTagNameNS(self::SIGNATURE_NAMESPACE, 'Transform') as $transform) {
                if ($transform->getAttribute('Algorithm') === self::ENVELOPED_SIGNATURE) {
                    $hasEnvelopedTransform = true;
                    break;
                }
            }

            if (!$hasEnvelopedTransform) {
                return $this->failure('Transform enveloped-signature não encontrado');
            }

            $digestMethod = $reference->getElementsByTagNameNS(self::SIGNATURE_NAMESPACE, 'DigestMethod')->item(0);

            if (!$digestMethod instanceof DOMElement || $digestMethod->getAttribute('Algorithm') !== self::SHA256_DIGEST) {
                return $this->failure('DigestMethod SHA256 esperado');
            }

            $digestValue = $reference->getElementsByTagNameNS(self::SIGNATURE_NAMESPACE, 'DigestValue')->item(0);

            if (!$digestValue instanceof DOMElement) {
                return $this->failure('DigestValue ausente');
            }

            $clone = $document->cloneNode(true);
            $signatureClone = $clone->getElementsByTagNameNS(self::SIGNATURE_NAMESPACE, 'Signature')->item(0);
            $signatureClone?->parentNode?->removeChild($signatureClone);
            $actualDigest = base64_encode(hash('sha256', $clone->C14N(), true));

            if (!hash_equals(trim($digestValue->textContent), $actualDigest)) {
                return $this->failure('DigestValue inválido');
            }
        }

        return ['valid' => true, 'error' => ''];
    }

    /** @param array<string, mixed> $data @param array<string, mixed> $trustConfig */
    private function validateConditions(array $data, array $trustConfig, string $expectedAudience): array
    {
        $clockSkew = $this->clockSkew($trustConfig);
        $now = time();
        $conditions = $data['conditions'];
        $notBefore = $this->timestamp($conditions['not_before'] ?? null);
        $notOnOrAfter = $this->timestamp($conditions['not_on_or_after'] ?? null);

        if ($notBefore !== null && $now < $notBefore - $clockSkew) {
            return $this->failure('Condição NotBefore ainda não atingida');
        }

        if ($notOnOrAfter !== null && $now > $notOnOrAfter + $clockSkew) {
            return $this->failure('Condição NotOnOrAfter expirada');
        }

        $audiences = $conditions['audiences'];

        if ($audiences !== [] && !in_array($expectedAudience, $audiences, true)) {
            $allowed = $trustConfig['audience'] ?? [];
            $matches = is_array($allowed) && array_intersect($allowed, $audiences) !== [];

            if (!$matches) {
                return $this->failure('Audience não corresponde');
            }
        }

        return ['valid' => true, 'error' => ''];
    }

    /** @param array<string, mixed> $data */
    private function validateSubjectConfirmation(array $data, string $recipient): array
    {
        $confirmation = $data['subject']['confirmation'] ?? null;

        if (!is_array($confirmation) || $confirmation['method'] !== self::BEARER_CONFIRMATION) {
            return $this->failure('SubjectConfirmation Bearer não encontrado');
        }

        $notOnOrAfter = $this->timestamp($confirmation['not_on_or_after'] ?? null);

        if ($notOnOrAfter !== null && time() > $notOnOrAfter + self::DEFAULT_CLOCK_SKEW) {
            return $this->failure('SubjectConfirmation NotOnOrAfter expirado');
        }

        $recipients = $confirmation['recipients'];

        if ($recipients !== [] && !in_array($recipient, $recipients, true)) {
            return $this->failure('Recipient do SubjectConfirmation não corresponde');
        }

        return ['valid' => true, 'error' => ''];
    }

    /** @param array<string, mixed> $trustConfig */
    private function clockSkew(array $trustConfig): int
    {
        $skew = $trustConfig['clock_skew'] ?? self::DEFAULT_CLOCK_SKEW;

        return is_numeric($skew) ? abs((int) $skew) : self::DEFAULT_CLOCK_SKEW;
    }

    private function timestamp(mixed $value): ?int
    {
        if (!is_string($value) || $value === '') {
            return null;
        }

        $parsed = strtotime($value);

        return $parsed === false ? null : $parsed;
    }

    /** @return array{valid: false, error: string} */
    private function failure(string $error): array
    {
        return ['valid' => false, 'error' => $error];
    }
}
