<?php
declare(strict_types=1);

/**
 * Skyzz Pedia — Persistent Repository for Per-Installation Android Keystore Public Keys
 */
class DeviceKeyRepository
{
    private static bool $tableEnsured = false;

    public static function ensureTable(PDO $pdo): void
    {
        if (self::$tableEnsured) {
            return;
        }
        self::$tableEnsured = true;
        try {
            $pdo->exec(
                "CREATE TABLE IF NOT EXISTS device_keys (
                    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
                    device_uuid VARCHAR(100) NOT NULL,
                    key_id CHAR(32) NOT NULL,
                    algorithm VARCHAR(40) NOT NULL DEFAULT 'ECDSA_P256_SHA256',
                    public_key_pem TEXT NOT NULL,
                    public_key_spki_sha256 CHAR(64) NOT NULL,
                    attestation_level ENUM('none','software','tee','strongbox') NOT NULL DEFAULT 'none',
                    hardware_backed TINYINT(1) NOT NULL DEFAULT 0,
                    attestation_summary_json TEXT DEFAULT NULL,
                    status ENUM('active','revoked') NOT NULL DEFAULT 'active',
                    last_used_at DATETIME DEFAULT NULL,
                    last_ip VARCHAR(45) DEFAULT NULL,
                    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                    UNIQUE KEY uq_dev_key (device_uuid, key_id),
                    INDEX idx_dev_key_status (device_uuid, status)
                ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"
            );
        } catch (Throwable) {
        }
    }

    public static function findKey(PDO $pdo, string $deviceUuid, string $keyId): ?array
    {
        self::ensureTable($pdo);
        $stmt = $pdo->prepare(
            'SELECT * FROM device_keys WHERE device_uuid = :du AND key_id = :kid LIMIT 1'
        );
        $stmt->execute([
            ':du' => mb_substr(trim($deviceUuid), 0, 100),
            ':kid' => substr(trim($keyId), 0, 32),
        ]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        return $row ?: null;
    }

    public static function findActiveKey(PDO $pdo, string $deviceUuid, string $keyId): ?array
    {
        self::ensureTable($pdo);
        $stmt = $pdo->prepare(
            "SELECT * FROM device_keys WHERE device_uuid = :du AND key_id = :kid AND status = 'active' LIMIT 1"
        );
        $stmt->execute([
            ':du' => mb_substr(trim($deviceUuid), 0, 100),
            ':kid' => substr(trim($keyId), 0, 32),
        ]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        return $row ?: null;
    }

    public static function upsertActiveKey(PDO $pdo, array $data): void
    {
        self::ensureTable($pdo);
        $stmt = $pdo->prepare(
            "INSERT INTO device_keys (
                device_uuid, key_id, algorithm, public_key_pem, public_key_spki_sha256,
                attestation_level, hardware_backed, attestation_summary_json, status, last_used_at, last_ip
            ) VALUES (
                :du, :kid, :algo, :pem, :sha,
                :att_lvl, :hw, :att_json, 'active', NOW(), :ip
            ) ON DUPLICATE KEY UPDATE
                algorithm = VALUES(algorithm),
                public_key_pem = VALUES(public_key_pem),
                public_key_spki_sha256 = VALUES(public_key_spki_sha256),
                attestation_level = VALUES(attestation_level),
                hardware_backed = VALUES(hardware_backed),
                attestation_summary_json = VALUES(attestation_summary_json),
                status = 'active',
                last_used_at = NOW(),
                last_ip = VALUES(last_ip)"
        );
        $stmt->execute([
            ':du' => mb_substr((string)$data['device_uuid'], 0, 100),
            ':kid' => substr((string)$data['key_id'], 0, 32),
            ':algo' => substr((string)($data['algorithm'] ?? 'ECDSA_P256_SHA256'), 0, 40),
            ':pem' => (string)$data['public_key_pem'],
            ':sha' => substr((string)$data['public_key_spki_sha256'], 0, 64),
            ':att_lvl' => in_array($data['attestation_level'] ?? 'none', ['none', 'software', 'tee', 'strongbox'], true)
                ? $data['attestation_level']
                : 'none',
            ':hw' => !empty($data['hardware_backed']) ? 1 : 0,
            ':att_json' => (string)($data['attestation_summary_json'] ?? '{}'),
            ':ip' => mb_substr((string)($data['last_ip'] ?? ''), 0, 45),
        ]);
    }

    public static function touchLastUsed(PDO $pdo, int $id, string $ip): void
    {
        try {
            $pdo->prepare('UPDATE device_keys SET last_used_at = NOW(), last_ip = :ip WHERE id = :id')
                ->execute([
                    ':ip' => mb_substr($ip, 0, 45),
                    ':id' => $id,
                ]);
        } catch (Throwable) {
        }
    }

    public static function revokeDeviceKeys(PDO $pdo, string $deviceUuid): void
    {
        self::ensureTable($pdo);
        $pdo->prepare("UPDATE device_keys SET status = 'revoked' WHERE device_uuid = :du")
            ->execute([':du' => mb_substr(trim($deviceUuid), 0, 100)]);
    }
}
