<?php
declare(strict_types=1);

/**
 * Skyzz Pedia - Dynamic Shortcode Engine (bukaOlshop-style + Extended)
 * Safely renders {{shortcode}} placeholders while enforcing member auth boundaries
 * so guest users never receive private member PII or wallet values.
 */
class ShortcodeEngine
{
    public static function render(string $template, array $app, ?array $member = null, array $extra = []): string
    {
        $settings = $app['settings'] ?? [];
        $baseUrl = rtrim((string)($app['website_url'] ?? Database::config()['base_url']), '/');
        $e = static fn(mixed $val): string => htmlspecialchars((string)$val, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');

        $isMember = $member !== null;
        $vars = [
            // Application & Store Shortcodes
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
            'url_privacy_policy'    => $e($app['privacy_policy_url'] ?? ($baseUrl . '/privacy-policy')),
            'url_kebijakan_layanan' => $e($app['terms_url'] ?? ($baseUrl . '/kebijakan-layanan')),
            'url_hapus_akun'        => $e($app['account_deletion_url'] ?? ($baseUrl . '/akun/account-deletion')),
            'nama_poin'             => $e($settings['point_name'] ?? 'Skyzz Coin'),
            'jam_buka_toko'         => $e($settings['store_open_hours'] ?? '00:00 - 23:59 WIB'),
            'status_maintenance'    => !empty($app['maintenance_mode']) ? 'MAINTENANCE' : 'ONLINE',

            // Contact & Navigation Shortcodes
            'nomor_whatsapp_admin'  => $e($app['admin_whatsapp'] ?? ''),
            'link_whatsapp_admin'   => $e('https://wa.me/' . preg_replace('/[^0-9]/', '', (string)($app['admin_whatsapp'] ?? ''))),
            'email_admin'           => $e($app['admin_email'] ?? ''),
            'link_login'            => 'skyzzpedia://login',
            'link_register'         => 'skyzzpedia://register',
            'link_beranda'          => 'skyzzpedia://home',
            'link_riwayat'          => 'skyzzpedia://history',
            'link_qris'             => 'skyzzpedia://qris',
            'link_rekap'            => 'skyzzpedia://recap',
            'link_profil'           => 'skyzzpedia://profile',
            'link_topup'            => 'skyzzpedia://topup',

            // Member Shortcodes (strictly gated on authenticated member)
            'id_user'               => $isMember ? $e($member['id']) : 'GUEST',
            'nama_user'             => $isMember ? $e($member['full_name']) : 'Tamu Skyzz Pedia',
            'email_user'            => $isMember ? $e($member['email']) : '-',
            'nomor_telepon'         => $isMember ? $e($member['phone'] ?? '-') : '-',
            'foto_profil'           => $isMember ? $e($member['photo_url'] ?? '/assets/img/logo.png') : '/assets/img/logo.png',
            'saldo_user'            => $isMember ? number_format((float)$member['balance'], 0, ',', '.') : '0',
            'saldo_user_raw'        => $isMember ? (string)(int)$member['balance'] : '0',
            'saldo_pending'         => $isMember ? number_format((float)($member['pending_balance'] ?? 0), 0, ',', '.') : '0',
            'poin_member'           => $isMember ? number_format((float)($member['points'] ?? 0), 0, ',', '.') : '0',
            'nama_membership'       => $isMember ? $e($member['membership_name'] ?? 'Regular') : 'Tamu',
            'kode_referral'         => $isMember ? $e($member['referral_code'] ?? '-') : '-',
            'status_login'          => $isMember ? 'MEMBER' : 'GUEST',

            // Utility Shortcodes
            'tanggal_hari_ini'      => date('d M Y'),
            'waktu_sekarang'        => date('H:i') . ' WIB',
            'tahun_sekarang'        => date('Y'),
        ];

        foreach ($extra as $k => $v) {
            $vars[$k] = $e($v);
        }

        // Dynamic product/transaction/custom page shortcut patterns: {{link_halaman:slug}}
        $rendered = preg_replace_callback('/\{\{link_halaman:([a-zA-Z0-9_\-]+)\}\}/', static function (array $m): string {
            return 'skyzzpedia://custom/' . $m[1];
        }, $template) ?? $template;

        return preg_replace_callback('/\{\{([a-zA-Z0-9_]+)\}\}/', static function (array $m) use ($vars): string {
            return $vars[$m[1]] ?? $m[0];
        }, $rendered) ?? $rendered;
    }

    public static function availableCatalog(): array
    {
        return [
            'Aplikasi & Toko' => ['{{nama_aplikasi}}', '{{nama_toko}}', '{{id_aplikasi}}', '{{package_aplikasi}}', '{{versi_aplikasi}}', '{{logo_aplikasi}}', '{{warna_utama}}', '{{warna_gelap}}', '{{warna_terang}}', '{{warna_aksen}}', '{{nama_poin}}', '{{jam_buka_toko}}'],
            'Member (Butuh Login)' => ['{{id_user}}', '{{nama_user}}', '{{email_user}}', '{{nomor_telepon}}', '{{saldo_user}}', '{{saldo_user_raw}}', '{{poin_member}}', '{{nama_membership}}', '{{kode_referral}}', '{{status_login}}'],
            'Navigasi & Kontak' => ['{{link_beranda}}', '{{link_riwayat}}', '{{link_qris}}', '{{link_rekap}}', '{{link_profil}}', '{{link_topup}}', '{{link_login}}', '{{link_halaman:beranda}}', '{{nomor_whatsapp_admin}}', '{{link_whatsapp_admin}}', '{{email_admin}}'],
            'Utilitas & Legal' => ['{{tanggal_hari_ini}}', '{{waktu_sekarang}}', '{{tahun_sekarang}}', '{{url_website}}', '{{url_privacy_policy}}', '{{url_kebijakan_layanan}}', '{{url_hapus_akun}}'],
        ];
    }
}
