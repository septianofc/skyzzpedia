<?php
declare(strict_types=1);

/**
 * Skyzz Pedia — Structured Digital & Thermal Receipt Builder
 */
class ReceiptBuilder
{
    public static function buildTransactionReceipt(array $trx, array $settings = [], string $baseUrl = ''): array
    {
        $ref = (string)($trx['ref_id'] ?? $trx['client_ref'] ?? '-');
        $amount = (int)($trx['total_amount'] ?? $trx['amount'] ?? 0);
        return [
            'type' => 'transaction',
            'ref_id' => $ref,
            'title' => 'Struk Transaksi PPOB',
            'store_name' => (string)($settings['store_name'] ?? 'Skyzz Pedia'),
            'header' => (string)($settings['receipt_header'] ?? 'SKYZZ PEDIA — STRUK RESMI'),
            'footer' => (string)($settings['receipt_footer'] ?? 'Terima kasih telah bertransaksi di Skyzz Pedia.'),
            'paper_size' => (string)($settings['receipt_paper_size'] ?? '58mm'),
            'show_qr' => ($settings['receipt_show_qr'] ?? '1') === '1',
            'qr_payload' => rtrim($baseUrl, '/') . '/open/receipt/' . rawurlencode($ref),
            'status' => strtoupper((string)($trx['status'] ?? 'PENDING')),
            'amount' => $amount,
            'amount_formatted' => 'Rp ' . number_format($amount, 0, ',', '.'),
            'created_at' => (string)($trx['created_at'] ?? ''),
            'rows' => [
                ['label' => 'No. Referensi', 'value' => $ref],
                ['label' => 'Produk', 'value' => (string)($trx['product_name'] ?? '-')],
                ['label' => 'Tujuan', 'value' => (string)($trx['customer_no'] ?? '-')],
                ['label' => 'Serial / SN', 'value' => (string)($trx['sn'] ?? '-')],
            ],
        ];
    }

    public static function buildTopupReceipt(array $topup, array $settings = [], string $baseUrl = ''): array
    {
        $code = (string)($topup['topup_code'] ?? $topup['client_ref'] ?? '-');
        $amount = (int)($topup['total_transfer'] ?? $topup['amount'] ?? 0);
        return [
            'type' => 'topup',
            'ref_id' => $code,
            'title' => 'Struk Top Up Saldo',
            'store_name' => (string)($settings['store_name'] ?? 'Skyzz Pedia'),
            'header' => (string)($settings['receipt_header'] ?? 'SKYZZ PEDIA — STRUK RESMI'),
            'footer' => (string)($settings['receipt_footer'] ?? 'Terima kasih telah bertransaksi di Skyzz Pedia.'),
            'paper_size' => (string)($settings['receipt_paper_size'] ?? '58mm'),
            'show_qr' => ($settings['receipt_show_qr'] ?? '1') === '1',
            'qr_payload' => rtrim($baseUrl, '/') . '/open/receipt/' . rawurlencode($code),
            'status' => strtoupper((string)($topup['status'] ?? 'PENDING')),
            'amount' => $amount,
            'amount_formatted' => 'Rp ' . number_format($amount, 0, ',', '.'),
            'created_at' => (string)($topup['created_at'] ?? ''),
            'rows' => [
                ['label' => 'Kode Top Up', 'value' => $code],
                ['label' => 'Metode', 'value' => (string)($topup['method_name'] ?? '-')],
                ['label' => 'Nominal Saldo', 'value' => 'Rp ' . number_format((int)($topup['amount'] ?? $amount), 0, ',', '.')],
                ['label' => 'Total Bayar', 'value' => 'Rp ' . number_format($amount, 0, ',', '.')],
            ],
        ];
    }
}
