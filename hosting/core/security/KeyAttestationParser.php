<?php
declare(strict_types=1);

/**
 * Skyzz Pedia — SPKI Public Key Validator & Android Key Attestation X.509 Chain Inspector
 */
class KeyAttestationParser
{
    /** OID 1.3.6.1.4.1.11129.2.1.17 encoded as DER bytes */
    private const KEY_ATTESTATION_OID_DER = "\x06\x0a\x2b\x06\x01\x04\x01\xd6\x79\x02\x01\x11";

    /**
     * Validates a Base64-encoded SubjectPublicKeyInfo (SPKI) EC P-256 public key
     * and converts it into OpenSSL-ready PEM + deterministic key_id.
     */
    public static function parseSpkiPublicKey(string $spkiB64): ?array
    {
        $clean = preg_replace('/\s+/', '', trim($spkiB64)) ?: '';
        if ($clean === '') {
            return null;
        }
        $der = base64_decode($clean, true);
        if (!is_string($der) || strlen($der) < 60 || strlen($der) > 512) {
            return null;
        }

        $pem = "-----BEGIN PUBLIC KEY-----\n"
            . chunk_split(base64_encode($der), 64, "\n")
            . "-----END PUBLIC KEY-----\n";

        $pubKey = @openssl_pkey_get_public($pem);
        if ($pubKey === false) {
            return null;
        }
        $details = @openssl_pkey_get_details($pubKey);
        if (!is_array($details) || ($details['type'] ?? -1) !== OPENSSL_KEYTYPE_EC) {
            return null;
        }
        $curve = strtolower((string)($details['ec']['curve_name'] ?? ''));
        if ($curve !== '' && !in_array($curve, ['prime256v1', 'secp256r1', 'nist p-256'], true)) {
            return null;
        }

        $sha256 = hash('sha256', $der);
        return [
            'pem' => $pem,
            'der' => $der,
            'spki_sha256' => $sha256,
            'key_id' => substr($sha256, 0, 32),
            'canonical_pub_pem' => (string)($details['key'] ?? $pem),
        ];
    }

    /**
     * Parses X.509 attestation certificate chain supplied by AndroidKeyStore.
     * Gracefully supports devices/emulators without hardware attestation while scoring
     * StrongBox / TEE / Software attestation when present.
     */
    public static function inspectAttestationChain(
        array $chainB64,
        array $parsedSpki,
        string $expectedChallenge,
        bool $clientHardwareFlag = false
    ): array {
        $certs = [];
        $ders = [];
        $subjects = [];

        foreach (array_slice($chainB64, 0, 6) as $item) {
            if (!is_string($item) || trim($item) === '') {
                continue;
            }
            $der = base64_decode(preg_replace('/\s+/', '', $item) ?: '', true);
            if (!is_string($der) || strlen($der) < 100 || strlen($der) > 8192) {
                continue;
            }
            $certPem = "-----BEGIN CERTIFICATE-----\n"
                . chunk_split(base64_encode($der), 64, "\n")
                . "-----END CERTIFICATE-----\n";
            $x509 = @openssl_x509_read($certPem);
            if ($x509 === false) {
                continue;
            }
            $certs[] = $x509;
            $ders[] = $der;
            $info = @openssl_x509_parse($x509) ?: [];
            $cn = (string)($info['subject']['CN'] ?? '');
            $org = (string)($info['subject']['O'] ?? '');
            $subjects[] = trim($cn . ($org !== '' ? ' (' . $org . ')' : '')) ?: 'cert';
        }

        if (empty($certs)) {
            return [
                'valid_chain' => false,
                'leaf_matches_key' => false,
                'level' => $clientHardwareFlag ? 'tee' : 'none',
                'hardware_backed' => $clientHardwareFlag,
                'challenge_bound' => false,
                'has_attestation_oid' => false,
                'certs_count' => 0,
                'subjects' => [],
            ];
        }

        // Verify leaf certificate public key matches registered SPKI public key
        $leafMatches = false;
        $leafPub = @openssl_pkey_get_public($certs[0]);
        if ($leafPub !== false) {
            $leafDetails = @openssl_pkey_get_details($leafPub);
            $leafKeyPem = trim((string)($leafDetails['key'] ?? ''));
            $spkiKeyPem = trim((string)($parsedSpki['canonical_pub_pem'] ?? $parsedSpki['pem']));
            if ($leafKeyPem !== '' && hash_equals($spkiKeyPem, $leafKeyPem)) {
                $leafMatches = true;
            }
        }

        // Verify X.509 parent signatures across the chain
        $chainValid = count($certs) > 1;
        for ($i = 0; $i < count($certs) - 1; $i++) {
            $parentPub = @openssl_pkey_get_public($certs[$i + 1]);
            if ($parentPub === false || @openssl_x509_verify($certs[$i], $parentPub) !== 1) {
                $chainValid = false;
                break;
            }
        }

        $leafDer = $ders[0];
        $hasAttestOid = str_contains($leafDer, self::KEY_ATTESTATION_OID_DER);
        $challengeBound = $expectedChallenge !== '' && str_contains($leafDer, $expectedChallenge);

        $joinedSubjects = strtolower(implode(' | ', $subjects));
        $level = 'software';
        if (str_contains($joinedSubjects, 'strongbox')) {
            $level = 'strongbox';
        } elseif (
            ($chainValid && $hasAttestOid && $challengeBound)
            || str_contains($joinedSubjects, 'tee')
            || str_contains($joinedSubjects, 'google')
            || $clientHardwareFlag
        ) {
            $level = 'tee';
        } elseif (!$hasAttestOid && count($certs) <= 1) {
            $level = $clientHardwareFlag ? 'tee' : 'software';
        }

        $hwBacked = in_array($level, ['tee', 'strongbox'], true);

        return [
            'valid_chain' => $chainValid,
            'leaf_matches_key' => $leafMatches,
            'level' => $level,
            'hardware_backed' => $hwBacked,
            'challenge_bound' => $challengeBound,
            'has_attestation_oid' => $hasAttestOid,
            'certs_count' => count($certs),
            'subjects' => $subjects,
        ];
    }
}
