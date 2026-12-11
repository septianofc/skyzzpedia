<?php
declare(strict_types=1);

/**
 * Skyzz Pedia — Device Keystore Registration & Status Controller
 * Endpoints:
 *   POST /api/v1/device/key/register
 *   GET  /api/v1/device/key/status
 */
class DeviceSecurityController
{
    public static function register(PDO $pdo): never
    {
        Security::enforceRateLimit($pdo, 'device_key_register', 30);
        $b = Response::jsonBody();

        $headerUuid = AuthMiddleware::getHeader('X-Device-Uuid');
        $headerKeyId = AuthMiddleware::getHeader('X-Device-Key-Id');
        $deviceUuid = trim((string)($b['device_uuid'] ?? $headerUuid));
        $keyIdClaimed = trim((string)($b['key_id'] ?? $headerKeyId));
        $spkiB64 = trim((string)($b['public_key_spki'] ?? ''));
        $challenge = trim((string)($b['challenge'] ?? ''));
        $challengeSig = trim((string)($b['challenge_signature'] ?? ''));
        $algorithm = trim((string)($b['algorithm'] ?? 'ECDSA_P256_SHA256')) ?: 'ECDSA_P256_SHA256';
        $chain = is_array($b['attestation_chain'] ?? null) ? $b['attestation_chain'] : [];
        $hwFlag = !empty($b['hardware_backed']);

        if ($deviceUuid === '' || ($headerUuid !== '' && $headerUuid !== $deviceUuid)) {
            Response::error('Identitas perangkat tidak valid.', 'INVALID_DEVICE_UUID', 400);
        }

        $parsed = KeyAttestationParser::parseSpkiPublicKey($spkiB64);
        if (!$parsed) {
            Security::logSecurityEvent($pdo, null, $deviceUuid, 'device_key_invalid_spki', 'block', []);
            Response::error('Kunci publik ECDSA P-256 tidak valid.', 'INVALID_PUBLIC_KEY', 400);
        }

        if ($keyIdClaimed === '' || !hash_equals($parsed['key_id'], $keyIdClaimed) || ($headerKeyId !== '' && !hash_equals($parsed['key_id'], $headerKeyId))) {
            Response::error('Key ID tidak cocok dengan sidik jari kunci publik.', 'KEY_ID_MISMATCH', 400);
        }

        // Verify incoming HTTP request signature with the submitted PEM key
        RequestSignatureVerifier::verifyAdhocWithPem(
            $pdo,
            'POST',
            '/device/key/register',
            $deviceUuid,
            $parsed['key_id'],
            $parsed['pem']
        );

        // Verify challenge Proof-of-Possession & consume challenge atomically
        $proofCheck = ChallengeVerifier::verifyAndConsumeRegistrationProof(
            $pdo,
            $challenge,
            $deviceUuid,
            $parsed['key_id'],
            $challengeSig,
            $parsed['pem']
        );
        if (empty($proofCheck['ok'])) {
            Security::logSecurityEvent($pdo, null, $deviceUuid, 'device_key_challenge_failed', 'block', [
                'code' => $proofCheck['code'] ?? '',
            ]);
            Response::error(
                (string)($proofCheck['message'] ?? 'Challenge gagal diverifikasi.'),
                (string)($proofCheck['code'] ?? 'CHALLENGE_INVALID'),
                403
            );
        }

        $attestInfo = KeyAttestationParser::inspectAttestationChain($chain, $parsed, $challenge, $hwFlag);
        if (!empty($chain) && empty($attestInfo['leaf_matches_key'])) {
            Security::logSecurityEvent($pdo, null, $deviceUuid, 'device_key_attestation_leaf_mismatch', 'block', []);
            Response::error('Sertifikat atestasi tidak cocok dengan kunci publik.', 'ATTESTATION_KEY_MISMATCH', 403);
        }

        DeviceKeyRepository::upsertActiveKey($pdo, [
            'device_uuid' => $deviceUuid,
            'key_id' => $parsed['key_id'],
            'algorithm' => $algorithm,
            'public_key_pem' => $parsed['pem'],
            'public_key_spki_sha256' => $parsed['spki_sha256'],
            'attestation_level' => $attestInfo['level'],
            'hardware_backed' => $attestInfo['hardware_backed'],
            'attestation_summary_json' => json_encode($attestInfo),
            'last_ip' => Security::clientIp(),
        ]);

        Security::logSecurityEvent($pdo, null, $deviceUuid, 'device_key_registered', 'allow', [
            'key_id' => $parsed['key_id'],
            'attestation_level' => $attestInfo['level'],
            'hardware_backed' => $attestInfo['hardware_backed'],
            'challenge_bound' => $attestInfo['challenge_bound'],
        ]);

        Response::ok([
            'registered' => true,
            'device_uuid' => $deviceUuid,
            'key_id' => $parsed['key_id'],
            'algorithm' => $algorithm,
            'attestation_level' => $attestInfo['level'],
            'hardware_backed' => (bool)$attestInfo['hardware_backed'],
            'challenge_bound' => (bool)$attestInfo['challenge_bound'],
        ], 'Kunci kriptografi perangkat berhasil didaftarkan');
    }

    public static function status(PDO $pdo): never
    {
        $h = AuthMiddleware::getAppHeaders();
        $deviceUuid = trim((string)($h['device_uuid'] ?? ''));
        $keyId = AuthMiddleware::getHeader('X-Device-Key-Id');
        $row = ($deviceUuid !== '' && $keyId !== '')
            ? DeviceKeyRepository::findActiveKey($pdo, $deviceUuid, $keyId)
            : null;

        Response::ok([
            'registered' => $row !== null,
            'verified_request' => RequestSignatureVerifier::isVerifiedRequest(),
            'key_id' => $row ? (string)$row['key_id'] : $keyId,
            'attestation_level' => $row ? (string)$row['attestation_level'] : 'none',
            'hardware_backed' => $row ? (bool)$row['hardware_backed'] : false,
        ], 'Status kunci perangkat');
    }
}
