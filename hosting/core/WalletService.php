<?php
declare(strict_types=1);

/**
 * Skyzz Pedia - Atomic Double-Entry Wallet Ledger Service (wallets + wallet_ledgers + points)
 * Uses InnoDB SELECT ... FOR UPDATE locking and unique idempotency keys.
 */
class WalletService
{
    public static function ensureWallet(PDO $pdo, int $userId): int
    {
        $stmt = $pdo->prepare('SELECT id FROM wallets WHERE user_id = :uid LIMIT 1');
        $stmt->execute([':uid' => $userId]);
        $id = $stmt->fetchColumn();
        if ($id) {
            return (int)$id;
        }
        $pdo->prepare('INSERT IGNORE INTO wallets (user_id, balance, pending_balance, points) VALUES (:uid, 0, 0, 0)')
            ->execute([':uid' => $userId]);
        $stmt->execute([':uid' => $userId]);
        return (int)$stmt->fetchColumn();
    }

    public static function mutate(
        PDO $pdo,
        int $userId,
        int $deltaAmount,
        string $type,
        string $idempotencyKey,
        string $description,
        ?string $referenceId = null,
        string $actor = 'system'
    ): array {
        if ($deltaAmount === 0) {
            throw new InvalidArgumentException('Nominal mutasi saldo tidak boleh nol.');
        }

        $ownsTx = !$pdo->inTransaction();
        if ($ownsTx) {
            $pdo->beginTransaction();
        }

        try {
            $check = $pdo->prepare('SELECT * FROM wallet_ledgers WHERE idempotency_key = :k LIMIT 1');
            $check->execute([':k' => $idempotencyKey]);
            if ($existing = $check->fetch()) {
                if ($ownsTx) {
                    $pdo->commit();
                }
                return [
                    'idempotent' => true,
                    'balance_before' => (int)$existing['balance_before'],
                    'balance_after' => (int)$existing['balance_after'],
                    'ledger_id' => (int)$existing['id'],
                ];
            }

            $walletId = self::ensureWallet($pdo, $userId);
            $stmt = $pdo->prepare('SELECT balance FROM wallets WHERE id = :wid FOR UPDATE');
            $stmt->execute([':wid' => $walletId]);
            $before = (int)$stmt->fetchColumn();
            $after = $before + $deltaAmount;
            if ($after < 0) {
                throw new RuntimeException('SALDO_TIDAK_CUKUP');
            }

            $pdo->prepare('UPDATE wallets SET balance = :bal WHERE id = :wid')
                ->execute([':bal' => $after, ':wid' => $walletId]);

            $pdo->prepare(
                'INSERT INTO wallet_ledgers (wallet_id, user_id, idempotency_key, type, amount, balance_before, balance_after, reference_id, description, actor)
                 VALUES (:wid, :uid, :ikey, :tp, :amt, :bef, :aft, :ref, :desc, :act)'
            )->execute([
                ':wid' => $walletId,
                ':uid' => $userId,
                ':ikey' => $idempotencyKey,
                ':tp' => $type,
                ':amt' => $deltaAmount,
                ':bef' => $before,
                ':aft' => $after,
                ':ref' => $referenceId,
                ':desc' => $description,
                ':act' => $actor,
            ]);

            $ledgerId = (int)$pdo->lastInsertId();
            if ($ownsTx) {
                $pdo->commit();
            }
            return ['idempotent' => false, 'balance_before' => $before, 'balance_after' => $after, 'ledger_id' => $ledgerId];
        } catch (Throwable $e) {
            if ($ownsTx && $pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $e;
        }
    }

    public static function addPoints(PDO $pdo, int $userId, int $delta, string $reason, ?string $refId = null): int
    {
        if ($delta === 0) {
            throw new InvalidArgumentException('Delta poin tidak boleh nol.');
        }
        $walletId = self::ensureWallet($pdo, $userId);
        $stmt = $pdo->prepare('SELECT points FROM wallets WHERE id = :wid FOR UPDATE');
        $stmt->execute([':wid' => $walletId]);
        $before = (int)$stmt->fetchColumn();
        $after = $before + $delta;
        if ($after < 0) {
            throw new RuntimeException('POIN_TIDAK_CUKUP');
        }
        $pdo->prepare('UPDATE wallets SET points = :p WHERE id = :wid')->execute([':p' => $after, ':wid' => $walletId]);
        $pdo->prepare(
            'INSERT INTO points (user_id, delta, points_before, points_after, reason, reference_id)
             VALUES (:uid, :d, :b, :a, :r, :ref)'
        )->execute([':uid' => $userId, ':d' => $delta, ':b' => $before, ':a' => $after, ':r' => $reason, ':ref' => $refId]);
        return $after;
    }
}
