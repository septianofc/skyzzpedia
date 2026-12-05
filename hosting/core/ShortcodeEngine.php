<?php
declare(strict_types=1);

/**
 * Skyzz Pedia - Shortcode Engine ({{...}})
 * Renders authorized application, user, balance, points, membership, payment,
 * product, transaction, and support shortcodes server-side.
 * Safely strips any unrecognized raw {{unknown}} shortcode so raw unknown tokens never leak.
 * Zero Android Deep Link references — uses internal Skyzz navigation & server URLs only.
 */
class ShortcodeEngine
{
    public static function render(string $template, array $app, ?array $user = null, array $extra = []): string
    {
        $settings = $app['settings'] ?? [];
        $baseUrl = rtrim((string)($app['website_url'] ?? Database::config()['base_url']), '/');
        $e = static fn(mixed $val): string => htmlspecialchars((string)$val, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');

        $isMember = $user !== null;
        $vars = [
            // Application & Theme
            'nama_aplikasi'         => $e($app['app_name'] ?? 'Skyzz Pedia'),
            'nama_toko'             => $e($app['store_name'] ?? 'Skyzz Pedia'),
            'id_aplikasi'           => $e($app['app_id'] ?? 'APP-SKYZZ-001'),
            'package_aplikasi'      => $e($app['package_name'] ?? 'com.skyzzpediapay.app.id'),
            'versi_aplikasi'        => $e($app['app_version'] ?? 'v1.0.0.0'),
            'logo_aplikasi'         => $e($app['logo_url'] ?? '/assets/img/logo.png'),
            'icon_aplikasi'         => $e($app['icon_url'] ?? '/assets/img/logo.png'),
            'warna_utama'           => $e($app['theme_primary'] ?? '#1B8EF2'),
            'warna_gelap'           => $e($app['theme_dark'] ?? '#0B4D8C'),
            'warna_terang'          => $e($app['theme_light'] ?? '#E8F4FE'),
            'warna_aksen'           => $e($app['theme_accent'] ?? '#FF6B00'),
            'url_website'           => $e($baseUrl),
            'url_api'               => $e($baseUrl . '/api/v1'),
            'url_privacy_policy'    => $e($app['privacy_policy_url'] ?? ($baseUrl . '/privacy-policy')),
            'url_kebijakan_layanan' => $e($app['terms_url'] ?? ($baseUrl . '/kebijakan-layanan')),
            'url_hapus_akun'        => $e($app['account_deletion_url'] ?? ($baseUrl . '/akun/account-deletion')),
            'nama_poin'             => $e($settings['point_name'] ?? 'Skyzz Coin'),
            'jam_buka_toko'         => $e($settings['store_open_hours'] ?? '00:00 - 23:59 WIB'),
            'nomor_whatsapp_admin'  => $e($app['admin_whatsapp'] ?? ''),
            'link_whatsapp_admin'   => $e('https://wa.me/' . preg_replace('/[^0-9]/', '', (string)($app['admin_whatsapp'] ?? ''))),
            'email_admin'           => $e($app['admin_email'] ?? ''),

            // Authenticated User Data (strictly isolated from Guest sessions)
            'id_user'               => $isMember ? $e($user['id']) : 'GUEST',
            'nama_user'             => $isMember ? $e($user['full_name']) : 'Tamu Skyzz Pedia',
            'email_user'            => $isMember ? $e($user['email']) : '-',
            'nomor_telepon'         => $isMember ? $e($user['phone'] ?? '-') : '-',
            'foto_profil'           => $isMember ? $e($user['photo_url'] ?? '/assets/img/logo.png') : '/assets/img/logo.png',
            'saldo_user'            => $isMember ? number_format((float)$user['balance'], 0, ',', '.') : '0',
            'saldo_user_raw'        => $isMember ? (string)(int)$user['balance'] : '0',
            'saldo_pending'         => $isMember ? number_format((float)($user['pending_balance'] ?? 0), 0, ',', '.') : '0',
            'poin_member'           => $isMember ? number_format((float)($user['points'] ?? 0), 0, ',', '.') : '0',
            'nama_membership'       => $isMember ? $e($user['membership_name'] ?? 'Regular') : 'Tamu',
            'kode_referral'         => $isMember ? $e($user['referral_code'] ?? '-') : '-',
            'status_login'          => $isMember ? 'MEMBER' : 'GUEST',

            // Contextual Product / Transaction / Payment / Utility
            'nama_produk'           => '',
            'harga_produk'          => '0',
            'nama_kategori'         => '',
            'nomor_tujuan'          => '',
            'id_transaksi'          => '',
            'status_transaksi'      => '',
            'metode_pembayaran'     => '',
            'tanggal_hari_ini'      => date('d M Y'),
            'waktu_sekarang'        => date('H:i') . ' WIB',
            'tahun_sekarang'        => date('Y'),
        ];

        foreach ($extra as $k => $v) {
            $vars[$k] = $e($v);
        }

        // Replace only known shortcodes; safely strip unknown raw shortcodes (never execute or echo unknown raw tokens)
        return preg_replace_callback('/\{\{([a-zA-Z0-9_]+)\}\}/', static function (array $m) use ($vars): string {
            return array_key_exists($m[1], $vars) ? $vars[$m[1]] : '';
        }, $template) ?? $template;
    }

    public static function availableCatalog(): array
    {
        return [
            'Aplikasi & Tema' => ['{{nama_aplikasi}}', '{{nama_toko}}', '{{id_aplikasi}}', '{{package_aplikasi}}', '{{versi_aplikasi}}', '{{logo_aplikasi}}', '{{warna_utama}}', '{{warna_gelap}}', '{{warna_terang}}', '{{warna_aksen}}', '{{nama_poin}}', '{{jam_buka_toko}}'],
            'Pengguna (Login)' => ['{{id_user}}', '{{nama_user}}', '{{email_user}}', '{{nomor_telepon}}', '{{foto_profil}}', '{{saldo_user}}', '{{saldo_user_raw}}', '{{poin_member}}', '{{nama_membership}}', '{{kode_referral}}', '{{status_login}}'],
            'Produk & Transaksi' => ['{{nama_produk}}', '{{harga_produk}}', '{{nama_kategori}}', '{{nomor_tujuan}}', '{{id_transaksi}}', '{{status_transaksi}}', '{{metode_pembayaran}}'],
            'Kontak & Server' => ['{{url_website}}', '{{url_api}}', '{{url_privacy_policy}}', '{{url_kebijakan_layanan}}', '{{url_hapus_akun}}', '{{nomor_whatsapp_admin}}', '{{link_whatsapp_admin}}', '{{email_admin}}', '{{tanggal_hari_ini}}', '{{waktu_sekarang}}'],
        ];
    }
}
