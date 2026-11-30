<?php

declare(strict_types=1);

use App\Config\App;

require_once dirname(__DIR__) . '/bootstrap/autoload.php';

/** @param list<string> $arguments */
function argument(array $arguments, int $position, string $default): string
{
    $value = $arguments[$position] ?? null;

    return is_string($value) && $value !== '' ? $value : $default;
}

function signedSamlAssertion(string $privateKeyPem, string $recipient, string $clientId, string $subject): string
{
    $namespace = 'urn:oasis:names:tc:SAML:2.0:assertion';
    $dsNamespace = 'http://www.w3.org/2000/09/xmldsig#';
    $document = new DOMDocument('1.0', 'UTF-8');
    $document->formatOutput = false;

    $assertion = $document->createElementNS($namespace, 'saml:Assertion');
    $assertion->setAttribute('ID', '_' . bin2hex(random_bytes(8)));
    $assertion->setAttribute('Version', '2.0');
    $assertion->setAttribute('IssueInstant', gmdate('Y-m-d\TH:i:s\Z'));
    $document->appendChild($assertion);

    $issuer = $document->createElementNS($namespace, 'saml:Issuer', 'test-saml-issuer');
    $assertion->appendChild($issuer);

    $subjectNode = $document->createElementNS($namespace, 'saml:Subject');
    $assertion->appendChild($subjectNode);

    $nameId = $document->createElementNS($namespace, 'saml:NameID', $subject);
    $subjectNode->appendChild($nameId);

    $confirmation = $document->createElementNS($namespace, 'saml:SubjectConfirmation');
    $confirmation->setAttribute('Method', 'urn:oasis:names:tc:SAML:2.0:cm:bearer');
    $subjectNode->appendChild($confirmation);

    $confirmationData = $document->createElementNS($namespace, 'saml:SubjectConfirmationData');
    $confirmationData->setAttribute('Recipient', $recipient);
    $confirmationData->setAttribute('NotOnOrAfter', gmdate('Y-m-d\TH:i:s\Z', time() + 300));
    $confirmation->appendChild($confirmationData);

    $conditions = $document->createElementNS($namespace, 'saml:Conditions');
    $conditions->setAttribute('NotBefore', gmdate('Y-m-d\TH:i:s\Z', time() - 60));
    $conditions->setAttribute('NotOnOrAfter', gmdate('Y-m-d\TH:i:s\Z', time() + 300));
    $assertion->appendChild($conditions);

    $audienceRestriction = $document->createElementNS($namespace, 'saml:AudienceRestriction');
    $conditions->appendChild($audienceRestriction);

    foreach (['http://localhost:8000/oauth2_complete.php', $clientId] as $audienceValue) {
        $audience = $document->createElementNS($namespace, 'saml:Audience', $audienceValue);
        $audienceRestriction->appendChild($audience);
    }

    $digest = base64_encode(hash('sha256', $document->C14N(), true));
    $signature = $document->createElementNS($dsNamespace, 'ds:Signature');
    $signedInfo = $document->createElementNS($dsNamespace, 'ds:SignedInfo');
    $canonicalization = $document->createElementNS($dsNamespace, 'ds:CanonicalizationMethod');
    $canonicalization->setAttribute('Algorithm', 'http://www.w3.org/TR/2001/REC-xml-c14n-20010315');
    $signatureMethod = $document->createElementNS($dsNamespace, 'ds:SignatureMethod');
    $signatureMethod->setAttribute('Algorithm', 'http://www.w3.org/2001/04/xmldsig-more#rsa-sha256');
    $reference = $document->createElementNS($dsNamespace, 'ds:Reference');
    $reference->setAttribute('URI', '');
    $transforms = $document->createElementNS($dsNamespace, 'ds:Transforms');
    $transform = $document->createElementNS($dsNamespace, 'ds:Transform');
    $transform->setAttribute('Algorithm', 'http://www.w3.org/2000/09/xmldsig#enveloped-signature');
    $digestMethod = $document->createElementNS($dsNamespace, 'ds:DigestMethod');
    $digestMethod->setAttribute('Algorithm', 'http://www.w3.org/2001/04/xmlenc#sha256');
    $digestValue = $document->createElementNS($dsNamespace, 'ds:DigestValue', $digest);
    $signatureValue = $document->createElementNS($dsNamespace, 'ds:SignatureValue');

    $transforms->appendChild($transform);
    $reference->appendChild($transforms);
    $reference->appendChild($digestMethod);
    $reference->appendChild($digestValue);
    $signedInfo->appendChild($canonicalization);
    $signedInfo->appendChild($signatureMethod);
    $signedInfo->appendChild($reference);
    $signature->appendChild($signedInfo);
    $signature->appendChild($signatureValue);
    $assertion->appendChild($signature);

    $privateKey = openssl_pkey_get_private($privateKeyPem);
    $signatureBytes = '';

    if ($privateKey === false || !openssl_sign($signedInfo->C14N(), $signatureBytes, $privateKey, OPENSSL_ALGO_SHA256)) {
        throw new RuntimeException('Não foi possível assinar a assertion SAML de teste.');
    }

    if (!is_string($signatureBytes)) {
        throw new RuntimeException('Assinatura SAML inválida.');
    }

    $signatureValue->textContent = base64_encode($signatureBytes);

    return (string) $document->saveXML();
}

$serverArguments = $_SERVER['argv'] ?? [];
$arguments = [];

if (is_array($serverArguments)) {
    foreach ($serverArguments as $argumentValue) {
        if (is_string($argumentValue)) {
            $arguments[] = $argumentValue;
        }
    }
}

$clientId = argument($arguments, 1, 'cliente_saml');
$subject = argument($arguments, 2, 'usuario2');

if (preg_match('/^[A-Za-z0-9_-]+$/', $clientId) !== 1 || preg_match('/^[A-Za-z0-9_-]+$/', $subject) !== 1) {
    fwrite(STDERR, 'Client ID e subject devem conter apenas letras, números, _ ou -.' . PHP_EOL);
    exit(1);
}

$keyPath = dirname(__DIR__) . '/tests/Fixtures/saml_test_private.pem';
$privateKeyPem = is_file($keyPath) ? file_get_contents($keyPath) : false;

if (!is_string($privateKeyPem) || $privateKeyPem === '') {
    fwrite(STDERR, 'Chave privada de teste SAML não encontrada: ' . $keyPath . PHP_EOL);
    exit(1);
}

echo signedSamlAssertion($privateKeyPem, App::default()->endpoint('token'), $clientId, $subject), PHP_EOL;
