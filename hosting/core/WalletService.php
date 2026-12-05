<?php
declare(strict_types=1);

/**
 * Skyzz Pedia - Atomic Double-Entry Wallet Ledger Service
 * Prevents negative balances, race conditions, and duplicate debits/credits
 * via InnoDB FOR UPDATE row locking and unique idempotency keys.
 */
class WalletService
{
    public static function mutate(
        PDO $pdo,
        int $memberId,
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
            // Idempotency check
            $check = $pdo->prepare('SELECT * FROM wallet_transactions WHERE idempotency_key = :key LIMIT 1');
            $check->execute([':key' => $idempotencyKey]);
            $existing = $check->fetch();
            if ($existing) {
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

            // Lock member row
            $stmt = $pdo->prepare('SELECT balance FROM members WHERE id = :id FOR UPDATE');
            $stmt->execute([':id' => $memberId]);
            $row = $stmt->fetch();
            if (!$row) {
                throw new RuntimeException('Member tidak ditemukan.');
            }

            $before = (int)$row['balance'];
            $after = $before + $deltaAmount;
            if ($after < 0) {
                throw new RuntimeException('SALDO_TIDAK_CUKUP');
            }

            $upd = $pdo->prepare('UPDATE members SET balance = :bal WHERE id = :id');
            $upd->execute([':bal' => $after, ':id' => $memberId]);

            $ins = $pdo->prepare(
                'INSERT INTO wallet_transactions
                (member_id, idempotency_key, type, amount, balance_before, balance_after, reference_id, description, actor)
                VALUES (:mid, :ikey, :type, :amt, :bef, :aft, :ref, :desc, :actor)'
            );
            $ins->execute([
                ':mid' => $memberId,
                ':ikey' => $idempotencyKey,
                ':type' => $type,
                ':amt' => $deltaAmount,
                ':bef' => $before,
                ':aft' => $after,
                ':ref' => $referenceId,
                ':desc' => $description,
                ':actor' => $actor,
            ]);

            $ledgerId = (int)$pdo->lastInsertId();
            if ($ownsTx) {
                $pdo->commit();
            }

            return [
                'idempotent' => false,
                'balance_before' => $before,
                'balance_after' => $after,
                'ledger_id' => $ledgerId,
            ];
        } catch (Throwable $e) {
            if ($ownsTx && $pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $e;
        }
    }

    public static function addPoints(PDO $pdo, int $memberId, int $delta, string $reason, ?string $refId = null): int
    {
        $stmt = $pdo->prepare('SELECT points FROM members WHERE id = :id FOR UPDATE');
        $stmt->execute([':id' => $memberId]);
        $row = $stmt->fetch();
        if (!$row) {
            throw new RuntimeException('Member tidak ditemukan.');
        }
        $before = (int)$row['points'];
        $after = max(0, $before + $delta);
        $pdo->prepare('UPDATE members SET points = :p WHERE id = :id')->execute([':p' => $after, ':id' => $memberId]);
        $pdo->prepare(
            'INSERT INTO point_transactions (member_id, delta, points_before, points_after, reason, reference_id)
             VALUES (:mid, :d, :b, :a, :r, :ref)'
        )->execute([
            ':mid' => $memberId,
            ':d' => $delta,
            ':b' => $before,
            ':a' => $after,
            ':r' => $reason,
            ':ref' => $refId,
        ]);
        return $after;
    }
}
