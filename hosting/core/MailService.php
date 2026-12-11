<?php
declare(strict_types=1);

require_once dirname(__DIR__) . '/templates/email/EmailTemplateRenderer.php';

/**
 * Skyzz Pedia — Pure PHP SMTP Client (Gmail App Password STARTTLS / SSL, Zero Composer)
 */
class MailService
{
    public static function sendOtp(PDO $pdo, string $toEmail, string $code, string $purpose = 'login', int $ttlMinutes = 10): array
    {
        $purposeLabel = match ($purpose) {
            'register' => 'Pendaftaran Akun',
            'reset' => 'Reset Keamanan',
            'verify' => 'Verifikasi Email',
            default => 'Masuk Akun',
        };
        $app = AuthMiddleware::getAppConfig($pdo);
        $html = EmailTemplateRenderer::render('otp_code', [
            'app_name' => (string)($app['app_name'] ?? 'Skyzz Pedia'),
            'otp_code' => $code,
            'purpose_label' => $purposeLabel,
            'ttl_minutes' => (string)$ttlMinutes,
            'email' => $toEmail,
        ]);
        $subject = '[' . ($app['app_name'] ?? 'Skyzz Pedia') . '] Kode Verifikasi ' . $purposeLabel . ': ' . $code;
        return self::send($pdo, $toEmail, $subject, $html, "Kode OTP {$purposeLabel}: {$code}. Berlaku {$ttlMinutes} menit.");
    }

    public static function sendTestEmail(PDO $pdo, string $toEmail): array
    {
        $app = AuthMiddleware::getAppConfig($pdo);
        $html = EmailTemplateRenderer::render('welcome', [
            'app_name' => (string)($app['app_name'] ?? 'Skyzz Pedia'),
            'full_name' => 'Administrator',
            'email' => $toEmail,
            'message' => 'Pengaturan SMTP Gmail App Password berhasil terhubung dan siap mengirimkan Email OTP serta bukti transaksi.',
        ]);
        return self::send($pdo, $toEmail, '[' . ($app['app_name'] ?? 'Skyzz Pedia') . '] Uji Coba Koneksi SMTP Berhasil', $html);
    }

    public static function send(PDO $pdo, string $toEmail, string $subject, string $htmlBody, string $textFallback = ''): array
    {
        $cleanTo = trim($toEmail);
        if (!filter_var($cleanTo, FILTER_VALIDATE_EMAIL)) {
            return ['ok' => false, 'error' => 'Alamat email tujuan tidak valid.'];
        }

        $host = trim(AuthMiddleware::getSettingRaw($pdo, 'smtp_host') ?: 'smtp.gmail.com');
        $port = (int)(AuthMiddleware::getSettingRaw($pdo, 'smtp_port') ?: 587);
        $encryption = strtolower(trim(AuthMiddleware::getSettingRaw($pdo, 'smtp_encryption') ?: 'tls'));
        $username = trim(AuthMiddleware::getSettingRaw($pdo, 'smtp_username') ?: AuthMiddleware::getSettingRaw($pdo, 'smtp_user'));
        $password = str_replace(' ', '', trim(AuthMiddleware::getSettingRaw($pdo, 'smtp_app_password')));
        $fromName = trim(AuthMiddleware::getSettingRaw($pdo, 'smtp_from_name') ?: 'Skyzz Pedia');
        $fromEmail = trim(AuthMiddleware::getSettingRaw($pdo, 'smtp_from_email') ?: $username);

        if ($username === '' || $password === '') {
            return ['ok' => false, 'error' => 'SMTP Username atau App Password belum diisi di Admin Panel.'];
        }
        if ($fromEmail === '' || !filter_var($fromEmail, FILTER_VALIDATE_EMAIL)) {
            $fromEmail = $username;
        }

        $remote = ($encryption === 'ssl' ? 'ssl://' : 'tcp://') . $host . ':' . $port;
        $ctx = stream_context_create([
            'ssl' => [
                'verify_peer' => true,
                'verify_peer_name' => true,
                'allow_self_signed' => false,
            ],
        ]);
        $fp = @stream_socket_client($remote, $errno, $errstr, 15, STREAM_CLIENT_CONNECT, $ctx);
        if (!$fp) {
            return ['ok' => false, 'error' => "Koneksi SMTP gagal: {$errstr} ({$errno})"];
        }
        stream_set_timeout($fp, 15);

        $readResp = static function () use ($fp): array {
            $lines = '';
            $code = 0;
            while (($line = fgets($fp, 1024)) !== false) {
                $lines .= $line;
                if (preg_match('/^(\d{3})([\s-])/', $line, $m)) {
                    $code = (int)$m[1];
                    if ($m[2] === ' ') {
                        break;
                    }
                } else {
                    break;
                }
            }
            return [$code, trim($lines)];
        };

        $cmd = static function (string $command, array $expectedCodes) use ($fp, $readResp): array {
            fwrite($fp, $command . "\r\n");
            [$code, $msg] = $readResp();
            return ['ok' => in_array($code, $expectedCodes, true), 'code' => $code, 'msg' => $msg];
        };

        try {
            [$greetCode, $greetMsg] = $readResp();
            if ($greetCode !== 220) {
                throw new RuntimeException("SMTP greeting error ({$greetCode}): {$greetMsg}");
            }

            $ehloHost = preg_replace('/[^a-zA-Z0-9.-]/', '', (string)($_SERVER['SERVER_NAME'] ?? 'app.septianfr.web.id')) ?: 'localhost';
            $r = $cmd("EHLO {$ehloHost}", [250]);
            if (!$r['ok']) {
                throw new RuntimeException("EHLO gagal: {$r['msg']}");
            }

            if ($encryption === 'tls') {
                $r = $cmd('STARTTLS', [220]);
                if (!$r['ok']) {
                    throw new RuntimeException("STARTTLS gagal: {$r['msg']}");
                }
                if (!@stream_socket_enable_crypto($fp, true, STREAM_CRYPTO_METHOD_TLS_CLIENT)) {
                    throw new RuntimeException('Negosiasi TLS gagal dengan server SMTP.');
                }
                $r = $cmd("EHLO {$ehloHost}", [250]);
                if (!$r['ok']) {
                    throw new RuntimeException("EHLO pasca-TLS gagal: {$r['msg']}");
                }
            }

            $r = $cmd('AUTH LOGIN', [334]);
            if (!$r['ok']) {
                throw new RuntimeException("AUTH LOGIN ditolak: {$r['msg']}");
            }
            $r = $cmd(base64_encode($username), [334]);
            if (!$r['ok']) {
                throw new RuntimeException("SMTP username ditolak: {$r['msg']}");
            }
            $r = $cmd(base64_encode($password), [235]);
            if (!$r['ok']) {
                throw new RuntimeException("App Password SMTP ditolak ({$r['code']}): {$r['msg']}");
            }

            $r = $cmd("MAIL FROM:<{$fromEmail}>", [250]);
            if (!$r['ok']) {
                throw new RuntimeException("MAIL FROM gagal: {$r['msg']}");
            }
            $r = $cmd("RCPT TO:<{$cleanTo}>", [250, 251]);
            if (!$r['ok']) {
                throw new RuntimeException("RCPT TO gagal: {$r['msg']}");
            }
            $r = $cmd('DATA', [354]);
            if (!$r['ok']) {
                throw new RuntimeException("DATA gagal: {$r['msg']}");
            }

            $boundary = 'skyzz_' . bin2hex(random_bytes(8));
            $plainText = $textFallback !== '' ? $textFallback : trim(strip_tags(str_replace(['<br>', '<br/>', '</p>'], "\n", $htmlBody)));
            $encodedSubject = '=?UTF-8?B?' . base64_encode($subject) . '?=';
            $safeFromName = str_replace(["\r", "\n", '"'], '', $fromName);

            $headers = [
                'Date: ' . date('r'),
                "From: \"{$safeFromName}\" <{$fromEmail}>",
                "To: <{$cleanTo}>",
                "Subject: {$encodedSubject}",
                'MIME-Version: 1.0',
                "Content-Type: multipart/alternative; boundary=\"{$boundary}\"",
            ];

            $body = "--{$boundary}\r\n"
                . "Content-Type: text/plain; charset=UTF-8\r\n"
                . "Content-Transfer-Encoding: base64\r\n\r\n"
                . chunk_split(base64_encode($plainText)) . "\r\n"
                . "--{$boundary}\r\n"
                . "Content-Type: text/html; charset=UTF-8\r\n"
                . "Content-Transfer-Encoding: base64\r\n\r\n"
                . chunk_split(base64_encode($htmlBody)) . "\r\n"
                . "--{$boundary}--\r\n";

            $fullMsg = implode("\r\n", $headers) . "\r\n\r\n" . $body;
            $fullMsg = preg_replace('/^\./m', '..', $fullMsg);
            fwrite($fp, $fullMsg . "\r\n.\r\n");

            [$dataCode, $dataMsg] = $readResp();
            if ($dataCode !== 250) {
                throw new RuntimeException("Pengiriman email ditolak ({$dataCode}): {$dataMsg}");
            }
            $cmd('QUIT', [221, 250]);
            fclose($fp);
            return ['ok' => true, 'message' => 'Email berhasil dikirim'];
        } catch (Throwable $e) {
            @fclose($fp);
            Security::logError($pdo, 'smtp_mail', $e->getMessage());
            return ['ok' => false, 'error' => $e->getMessage()];
        }
    }
}
