<?php
declare(strict_types=1);

/**
 * Skyzz Pedia — Single-Use Cryptographic Challenge & ECDSA-SHA256 Proof Verifier
 */
class ChallengeVerifier
{
    public static function verifyEcdsaSha256(string $payload, string $signatureB64, string $publicKeyPem): bool
    {
        $cleanSig = preg_replace('/\s+/', '', trim($signatureB64)) ?: '';
        if ($cleanSig === '' || $publicKeyPem === '') {
            return false;
        }
        $sigBytes = base64_decode($cleanSig, true);
        if (!is_string($sigBytes) || strlen($sigBytes) < 32 || strlen($sigBytes) > 128) {
            return false;
        }
        $pubKey = @openssl_pkey_get_public($publicKeyPem);
        if ($pubKey === false) {
            return false;
        }
        return @openssl_verify($payload, $sigBytes, $pubKey, OPENSSL_ALGO_SHA256) === 1;
    }

    /**
     * Atomically verifies and consumes a single-use challenge from rate_limits ('pichal:<challenge>').
     */
    public static function consumeChallenge(PDO $pdo, string $challenge): bool
    {
        $clean = preg_replace('/[^a-fA-F0-9]/', '', trim($challenge)) ?: '';
        if (strlen($clean) < 16 || strlen($clean) > 64) {
            return false;
        }
        try {
            $stmt = $pdo->prepare(
                'DELETE FROM rate_limits
                 WHERE bucket_key = :k AND window_start >= DATE_SUB(NOW(), INTERVAL 5 MINUTE)'
            );
            $stmt->execute([':k' => 'pichal:' . $clean]);
            return $stmt->rowCount() > 0;
        } catch (Throwable) {
            return false;
        }
    }

    /**
     * Verifies Keystore Proof-of-Possession signature ("challenge|device_uuid|key_id")
     * and atomically consumes the server-issued challenge.
     */
    public static function verifyAndConsumeRegistrationProof(
        PDO $pdo,
        string $challenge,
        string $deviceUuid,
        string $keyId,
        string $challengeSignatureB64,
        string $publicKeyPem
    ): array {
        $proofPayload = trim($challenge) . '|' . trim($deviceUuid) . '|' . trim($keyId);
        if (!self::verifyEcdsaSha256($proofPayload, $challengeSignatureB64, $publicKeyPem)) {
            return ['ok' => false, 'code' => 'CHALLENGE_SIGNATURE_INVALID', 'message' => 'Tanda tangan proof-of-possession kunci tidak valid.'];
        }
        if (!self::consumeChallenge($pdo, $challenge)) {
            return ['ok' => false, 'code' => 'CHALLENGE_EXPIRED_OR_USED', 'message' => 'Challenge registrasi kunci kedaluwarsa atau sudah terpakai.'];
        }
        return ['ok' => true];
    }
}
