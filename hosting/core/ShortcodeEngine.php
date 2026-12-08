<?php
declare(strict_types=1);

/**
 * Skyzz Pedia — Unified Shortcode Engine ({{user.name}}, {{app.name}}, {{nama_user}}, [skyzz_*])
 * Supports both dot-notation bukaOlshop-style shortcodes AND legacy Indonesian shortcodes,
 * plus safe interactive action shortcodes with strict parameter validation and HTML escaping.
 */
class ShortcodeEngine
{
    public static function render(string $template, array $app, ?array $user = null, array $extra = []): string
    {
        $settings = $app['settings'] ?? [];
        $baseUrl = rtrim((string)($app['website_url'] ?? Database::config()['base_url']), '/');
        $e = static fn(mixed $val): string => htmlspecialchars((string)$val, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');

        $isMember = $user !== null;
        $balFmt = $isMember ? number_format((float)$user['balance'], 0, ',', '.') : '0';
        $ptsFmt = $isMember ? number_format((float)($user['points'] ?? 0), 0, ',', '.') : '0';
        $waNum = preg_replace('/[^0-9]/', '', (string)($app['admin_whatsapp'] ?? ''));

        $vars = [
            // Dot-notation bukaOlshop-style shortcodes (Section B)
            'user.id'             => $isMember ? $e($user['id']) : '',
            'user.name'           => $isMember ? $e($user['full_name']) : 'Pengunjung',
            'user.email'          => $isMember ? $e($user['email']) : '-',
            'user.phone'          => $isMember ? $e($user['phone'] ?? '-') : '-',
            'user.balance'        => $balFmt,
            'user.balance_raw'    => $isMember ? (string)(int)$user['balance'] : '0',
            'user.points'         => $ptsFmt,
            'user.referral_code'  => $isMember ? $e($user['referral_code'] ?? '-') : '-',
            'user.membership'     => $isMember ? $e($user['membership_name'] ?? 'Regular') : 'Belum Login',
            'app.name'            => $e($app['app_name'] ?? 'Skyzz Pedia'),
            'app.version'         => $e($app['app_version'] ?? 'v1.0.0.0'),
            'app.logo'            => $e($app['logo_url'] ?? '/assets/img/logo.png'),
            'app.base_url'        => $e($baseUrl),
            'product.name'        => '',
            'product.price'       => '0',
            'product.code'        => '',
            'transaction.id'      => '',
            'transaction.status'  => '',

            // Legacy & Indonesian shortcodes (100% backward compatible)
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
            'link_whatsapp_admin'   => $e('https://wa.me/' . $waNum),
            'email_admin'           => $e($app['admin_email'] ?? ''),
            'id_user'               => $isMember ? $e($user['id']) : '',
            'nama_user'             => $isMember ? $e($user['full_name']) : 'Pengunjung',
            'email_user'            => $isMember ? $e($user['email']) : '-',
            'nomor_telepon'         => $isMember ? $e($user['phone'] ?? '-') : '-',
            'foto_profil'           => $isMember ? $e($user['photo_url'] ?? '/assets/img/logo.png') : '/assets/img/logo.png',
            'saldo_user'            => $balFmt,
            'saldo_user_raw'        => $isMember ? (string)(int)$user['balance'] : '0',
            'saldo_pending'         => $isMember ? number_format((float)($user['pending_balance'] ?? 0), 0, ',', '.') : '0',
            'poin_member'           => $ptsFmt,
            'nama_membership'       => $isMember ? $e($user['membership_name'] ?? 'Regular') : 'Belum Login',
            'kode_referral'         => $isMember ? $e($user['referral_code'] ?? '-') : '-',
            'status_login'          => $isMember ? 'MEMBER' : 'PUBLIK',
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
            $vars[$k] = $k === 'footer_custom' ? (string)$v : $e($v);
        }
        if (!isset($vars['footer_custom'])) {
            $vars['footer_custom'] = '';
        }

        // 1. Replace variable shortcodes {{key}} and {{obj.prop}}
        $out = preg_replace_callback('/\{\{([a-zA-Z0-9_.]+)\}\}/', static function (array $m) use ($vars): string {
            return array_key_exists($m[1], $vars) ? $vars[$m[1]] : '';
        }, $template) ?? $template;

        // 2. Replace interactive component/action shortcodes [skyzz_xxx attr="val"]
        $out = preg_replace_callback('/\[skyzz_([a-z_]+)([^\]]*)\]/', static function (array $m) use ($e, $baseUrl, $waNum, $balFmt, $isMember): string {
            $type = $m[1];
            $attrs = self::parseAttrs($m[2]);
            $label = $e($attrs['label'] ?? '');
            return match ($type) {
                'balance' => '<div class="skyzz-sc-balance" style="padding:12px 14px;border-radius:14px;background:rgba(27,142,242,.12);font-weight:800">'
                    . ($isMember ? ('Saldo: Rp ' . $balFmt) : 'Masuk untuk melihat saldo') . '</div>',
                'page' => '<button type="button" class="skyzz-sc-btn" onclick="Skyzz.openPage(' . json_encode(preg_replace('/[^a-zA-Z0-9_-]/', '', $attrs['id'] ?? 'beranda')) . ',\'{}\')">'
                    . ($label ?: 'Buka Halaman') . '</button>',
                'checkout' => '<button type="button" class="skyzz-sc-btn" onclick="Skyzz.openPage(\'checkout\',JSON.stringify({product_id:' . (int)($attrs['product_id'] ?? 1) . '}))">'
                    . ($label ?: 'Beli Sekarang') . '</button>',
                'daget' => '<button type="button" class="skyzz-sc-btn" onclick="Skyzz.openDaget(' . json_encode(preg_replace('/[^A-Za-z0-9]/', '', $attrs['code'] ?? '')) . ')">'
                    . ($label ?: 'Klaim Skyzz Daget') . '</button>',
                'deeplink' => '<a class="skyzz-sc-link" href="' . $e($baseUrl . '/open/' . preg_replace('/[^a-zA-Z0-9_\/-]/', '', ltrim($attrs['path'] ?? 'home', '/'))) . '">'
                    . ($label ?: 'Buka Tautan') . '</a>',
                'whatsapp' => '<button type="button" class="skyzz-sc-btn" onclick="Skyzz.openExternalUrl(' . json_encode('https://wa.me/' . preg_replace('/[^0-9]/', '', $attrs['phone'] ?? $waNum) . '?text=' . rawurlencode($attrs['text'] ?? 'Halo Admin Skyzz Pedia')) . ')">'
                    . ($label ?: 'Hubungi WhatsApp') . '</button>',
                'products' => '<div class="skyzz-sc-products" data-category="' . (int)($attrs['category_id'] ?? 0) . '" data-limit="' . max(1, min(50, (int)($attrs['limit'] ?? 10))) . '"></div>',
                'categories' => '<div class="skyzz-sc-categories"></div>',
                'history' => '<button type="button" class="skyzz-sc-btn" onclick="Skyzz.openNative(\'history\')">' . ($label ?: 'Lihat Riwayat Transaksi') . '</button>',
                'announcements' => '<div class="skyzz-sc-announcements"></div>',
                default => '',
            };
        }, $out) ?? $out;

        return $out;
    }

    private static function parseAttrs(string $raw): array
    {
        $attrs = [];
        if (preg_match_all('/([a-zA-Z0-9_]+)\s*=\s*"([^"]*)"/', $raw, $matches, PREG_SET_ORDER)) {
            foreach ($matches as $m) {
                $attrs[$m[1]] = $m[2];
            }
        }
        return $attrs;
    }

    public static function availableCatalog(): array
    {
        return [
            'Pengguna (Dot-Notation)' => [
                '{{user.name}}' => 'Nama lengkap member yang login',
                '{{user.email}}' => 'Email member',
                '{{user.phone}}' => 'Nomor HP member',
                '{{user.balance}}' => 'Saldo member terformat ribuan',
                '{{user.points}}' => 'Jumlah poin member',
                '{{user.referral_code}}' => 'Kode referral unik member',
                '{{user.membership}}' => 'Nama tier membership aktif',
            ],
            'Aplikasi & Tema' => [
                '{{app.name}}' => 'Nama aplikasi (Skyzz Pedia)',
                '{{app.version}}' => 'Versi aplikasi aktif',
                '{{app.logo}}' => 'URL logo resmi',
                '{{app.base_url}}' => 'Domain server HTTPS',
                '{{footer_custom}}' => 'HTML Footer kustom halaman (atau default footer dari Admin)',
                '{{warna_utama}}' => 'Hex warna utama dari Admin',
                '{{warna_gelap}}' => 'Hex warna sekunder navy',
                '{{warna_aksen}}' => 'Hex warna aksen',
            ],
            'Produk & Transaksi' => [
                '{{product.name}}' => 'Nama produk kontekstual',
                '{{product.price}}' => 'Harga jual produk terformat',
                '{{product.code}}' => 'Kode produk',
                '{{transaction.id}}' => 'Ref ID transaksi',
                '{{transaction.status}}' => 'Status transaksi',
            ],
            'Komponen & Aksi Interaktif' => [
                '[skyzz_balance]' => 'Widget kartu saldo member',
                '[skyzz_products category_id="1" limit="10"]' => 'Container daftar produk dinamis',
                '[skyzz_categories]' => 'Container grid kategori dinamis',
                '[skyzz_checkout product_id="1" label="Beli Sekarang"]' => 'Tombol buka checkout produk',
                '[skyzz_daget code="ABCD1234" label="Klaim Daget"]' => 'Tombol klaim Skyzz Daget',
                '[skyzz_deeplink path="product/1" label="Buka Promo"]' => 'Tautan App Link terverifikasi',
                '[skyzz_whatsapp text="Halo Admin" label="Chat Support"]' => 'Tombol buka WhatsApp support',
                '[skyzz_page id="promo" label="Lihat Promo"]' => 'Navigasi ke Custom Page lain',
                '[skyzz_history label="Riwayat Saya"]' => 'Buka halaman riwayat transaksi member',
                '[skyzz_announcements]' => 'Container pengumuman aktif',
            ],
        ];
    }
}
