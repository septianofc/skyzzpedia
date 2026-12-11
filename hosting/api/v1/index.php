<?php
declare(strict_types=1);

/**
 * Skyzz Pedia — Hardened JSON REST API v1 Front Controller
 * Subdomain    : https://app.septianfr.web.id
 * Hosting Root : /home/caspedia/app.septianfr.web.id/
 */
$startTime = microtime(true);
ini_set('display_errors', '0');

require_once __DIR__ . '/../../core/Database.php';
require_once __DIR__ . '/../../core/SchemaUpdater.php';
require_once __DIR__ . '/../../core/Response.php';
require_once __DIR__ . '/../../core/Security.php';
require_once __DIR__ . '/../../core/RiskScoringEngine.php';
require_once __DIR__ . '/../../core/PlayIntegrityVerifier.php';
require_once __DIR__ . '/../../core/AuthMiddleware.php';
require_once __DIR__ . '/../../core/ShortcodeEngine.php';
require_once __DIR__ . '/../../core/WalletService.php';
require_once __DIR__ . '/../../core/OkeConnectService.php';
require_once __DIR__ . '/../../core/DigiflazzService.php';
require_once __DIR__ . '/../../core/FcmService.php';
require_once __DIR__ . '/../../core/OneSignalService.php';
require_once __DIR__ . '/../../core/NotificationDispatcher.php';
require_once __DIR__ . '/../../core/MailService.php';
require_once __DIR__ . '/../../core/MembershipService.php';
require_once __DIR__ . '/../../core/PageRenderer.php';
require_once __DIR__ . '/../../core/MotazrService.php';
require_once __DIR__ . '/../../core/MotazrPayService.php';
require_once __DIR__ . '/../../core/IpAccessControl.php';
require_once __DIR__ . '/../../core/CaptchaChallengeStore.php';
require_once __DIR__ . '/../../core/BotShield.php';
require_once __DIR__ . '/../../core/security/DeviceKeyRepository.php';
require_once __DIR__ . '/../../core/security/KeyAttestationParser.php';
require_once __DIR__ . '/../../core/security/ChallengeVerifier.php';
require_once __DIR__ . '/../../core/security/RequestSignatureVerifier.php';
require_once __DIR__ . '/controllers/AppController.php';
require_once __DIR__ . '/controllers/DeviceSecurityController.php';
require_once __DIR__ . '/controllers/AuthController.php';
require_once __DIR__ . '/controllers/OtpController.php';
require_once __DIR__ . '/controllers/SubscriptionController.php';
require_once __DIR__ . '/controllers/TransactionController.php';
require_once __DIR__ . '/controllers/PaymentController.php';
require_once __DIR__ . '/controllers/MotazrPayController.php';
require_once __DIR__ . '/controllers/DagetController.php';
require_once __DIR__ . '/controllers/DeeplinkController.php';
require_once __DIR__ . '/controllers/AdminController.php';
require_once __DIR__ . '/controllers/AdminSystemController.php';
require_once __DIR__ . '/controllers/ClosedApiController.php';
require_once __DIR__ . '/controllers/CaptchaController.php';

$cfg = Database::config();
Response::sendCorsHeaders($cfg['security']['cors_origins'] ?? []);

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'OPTIONS') {
    http_response_code(204);
    exit;
}

$method = strtoupper($_SERVER['REQUEST_METHOD'] ?? 'GET');

$rawRoute = trim((string)($_GET['route'] ?? ''), '/');
if ($rawRoute === '') {
    $uriPath = (string)(parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?: '');
    if (preg_match('#/api/v1(?:/index\.php)?/(.*)$#i', $uriPath, $rm)) {
        $rawRoute = trim($rm[1], '/');
    } elseif (!empty($_SERVER['PATH_INFO'])) {
        $rawRoute = trim((string)$_SERVER['PATH_INFO'], '/');
    }
}
$route = '/' . $rawRoute;

// Root /api/v1/ health ping — never 404
if ($method === 'GET' && ($route === '/' || $route === '/index.php')) {
    $dbTest = Database::testConnection();
    Response::ok([
        'service' => 'Skyzz Pedia REST API v1',
        'version' => 'v1.0.0.0',
        'configured' => Database::isConfigured(),
        'database_connected' => $dbTest['ok'],
        'tables_count' => $dbTest['tables'],
        'endpoints' => ['/app/health', '/app/config', '/captcha/config', '/categories', '/products', '/daget/{code}', '/deeplinks/resolve/{alias}', '/admin/login'],
    ], 'Skyzz Pedia API v1 aktif');
}

try {
    $pdo = Database::pdo();
    SchemaUpdater::ensure($pdo);
    Security::enforceRateLimit($pdo, 'api_global', (int)($cfg['security']['rate_limit_per_minute'] ?? 240));

    register_shutdown_function(static function () use ($pdo, $method, $route, $startTime): void {
        try {
            $ms = (int)round((microtime(true) - $startTime) * 1000);
            $h = AuthMiddleware::getAppHeaders();
            $pdo->prepare(
                'INSERT INTO api_logs (request_id, method, route, http_code, ip_address, app_id, duration_ms)
                 VALUES (:rid, :m, :r, :hc, :ip, :aid, :ms)'
            )->execute([
                ':rid' => Response::requestId(),
                ':m' => $method,
                ':r' => mb_substr($route, 0, 160),
                ':hc' => http_response_code() ?: 200,
                ':ip' => Security::clientIp(),
                ':aid' => mb_substr($h['app_id'], 0, 64),
                ':ms' => $ms,
            ]);
        } catch (Throwable) {
        }
    });

    // Optional Cloudflare edge enforcement (when enabled in Admin Security Policy)
    AuthMiddleware::enforceCloudflareIfEnabled($pdo, $route);

    // Optional or Enforced X-Open-Api-Token guard for external Open API calls
    AuthMiddleware::enforceOpenApiTokenIfRequired($pdo, $route);

    // Google reCAPTCHA v3 protection across all non-auth GET & POST forms when enabled
    BotShield::enforceRecaptchaAllForms($pdo, $method, $route);

    // Per-request AndroidKeyStore ECDSA-P256 cryptographic signature & nonce/body integrity enforcement
    RequestSignatureVerifier::enforce($pdo, $method, $route);

    // 1. Dynamic App Health, Config, Captcha, Custom Pages, Payment Methods, Notifications & Device/FCM Registration
    if ($method === 'GET'  && $route === '/app/health') AppController::health($pdo);
    if ($method === 'GET'  && $route === '/app/config') AppController::config($pdo);
    if ($method === 'GET'  && $route === '/captcha/config') CaptchaController::config($pdo);
    if ($method === 'POST' && $route === '/captcha/turnstile-verify') CaptchaController::verifyTurnstile($pdo);
    if ($method === 'POST' && $route === '/captcha/recaptcha-verify') CaptchaController::verifyRecaptcha($pdo);
    if ($method === 'GET'  && $route === '/security/challenge') AppController::securityChallenge($pdo);
    if ($method === 'POST' && $route === '/device/key/register') DeviceSecurityController::register($pdo);
    if ($method === 'GET'  && $route === '/device/key/status') DeviceSecurityController::status($pdo);
    if ($method === 'GET'  && preg_match('#^/pages/([a-zA-Z0-9_-]+)$#', $route, $m)) AppController::getPage($pdo, $m[1]);
    if ($method === 'GET'  && $route === '/payment-methods') AppController::paymentMethods($pdo);
    if ($method === 'GET'  && $route === '/notifications/pending') AppController::pendingNotifications($pdo);
    if ($method === 'GET'  && $route === '/notifications') AppController::notifications($pdo);
    if ($method === 'POST' && preg_match('#^/notifications/(\d+)/read$#', $route, $m)) AppController::markNotificationRead($pdo, (int)$m[1]);
    if ($method === 'POST' && ($route === '/device/fcm-token' || $route === '/device/register')) AppController::registerFcmToken($pdo);

    // 2. Authentication, Appeals, Automatic Account Deletion, Profile, PIN, Membership & Referral
    if ($method === 'POST' && $route === '/auth/register') AuthController::register($pdo);
    if ($method === 'POST' && $route === '/auth/login') AuthController::login($pdo);
    if ($method === 'POST' && $route === '/auth/otp/send') OtpController::sendOtp($pdo);
    if ($method === 'POST' && $route === '/auth/otp/verify') OtpController::verifyOtp($pdo);
    if ($method === 'POST' && $route === '/auth/google') AuthController::googleLogin($pdo);
    if ($method === 'POST' && $route === '/auth/refresh') AuthController::refresh($pdo);
    if ($method === 'POST' && $route === '/auth/logout') AuthController::logout($pdo);
    if ($method === 'POST' && $route === '/auth/appeal') AuthController::submitAppeal($pdo);
    if ($method === 'POST' && $route === '/auth/device-appeal') AuthController::submitDeviceAppeal($pdo);
    if ($method === 'GET'  && $route === '/auth/me') AuthController::me($pdo);
    if ($method === 'POST' && $route === '/auth/profile') AuthController::updateProfile($pdo);
    if ($method === 'POST' && $route === '/auth/profile/photo') AuthController::uploadProfilePhoto($pdo);
    if ($method === 'POST' && $route === '/auth/pin') AuthController::setPin($pdo);
    if ($method === 'POST' && $route === '/auth/verify-pin') AuthController::verifyPin($pdo);
    if ($method === 'POST' && $route === '/auth/account-deletion') AuthController::requestAccountDeletion($pdo);
    if ($method === 'GET'  && $route === '/membership') AuthController::membershipInfo($pdo);
    if ($method === 'GET'  && $route === '/membership/plans') SubscriptionController::plans($pdo);
    if ($method === 'POST' && $route === '/membership/subscribe') SubscriptionController::subscribe($pdo);
    if ($method === 'GET'  && $route === '/membership/subscriptions') SubscriptionController::mySubscriptions($pdo);
    if ($method === 'GET'  && $route === '/referral') AuthController::referralInfo($pdo);

    // 3. Catalog, Manual/Auto Transactions, Receipts, Wallet, Topup History/Detail & Points
    if ($method === 'GET'  && $route === '/categories') TransactionController::categories($pdo);
    if ($method === 'GET'  && preg_match('#^/categories/(\d+)/products$#', $route, $m)) TransactionController::products($pdo, (int)$m[1]);
    if ($method === 'GET'  && $route === '/products') TransactionController::products($pdo, null);
    if ($method === 'GET'  && preg_match('#^/products/(\d+)$#', $route, $m)) TransactionController::productDetail($pdo, (int)$m[1]);
    if ($method === 'POST' && $route === '/transactions') TransactionController::createTransaction($pdo);
    if ($method === 'GET'  && $route === '/transactions') TransactionController::transactions($pdo);
    if ($method === 'GET'  && ($route === '/transactions/recap' || $route === '/recap')) TransactionController::recap($pdo);
    if ($method === 'POST' && preg_match('#^/transactions/([A-Za-z0-9_-]+)/proof$#', $route, $m)) TransactionController::uploadTransactionProof($pdo, $m[1]);
    if ($method === 'POST' && preg_match('#^/transactions/([A-Za-z0-9_-]+)/cancel$#', $route, $m)) TransactionController::cancelTransaction($pdo, $m[1]);
    if ($method === 'GET'  && preg_match('#^/transactions/([A-Za-z0-9_-]+)/receipt$#', $route, $m)) TransactionController::transactionReceipt($pdo, $m[1]);
    if ($method === 'GET'  && preg_match('#^/transactions/([A-Za-z0-9_-]+)$#', $route, $m)) TransactionController::transactionDetail($pdo, $m[1]);
    if ($method === 'GET'  && $route === '/wallet/history') TransactionController::walletHistory($pdo);
    if ($method === 'GET'  && $route === '/wallet/topups') TransactionController::topupHistory($pdo);
    if ($method === 'GET'  && preg_match('#^/wallet/topups/([A-Za-z0-9_-]+)/receipt$#', $route, $m)) TransactionController::topupReceipt($pdo, $m[1]);
    if ($method === 'GET'  && preg_match('#^/wallet/topups/([A-Za-z0-9_-]+)$#', $route, $m)) TransactionController::topupDetail($pdo, $m[1]);
    if ($method === 'POST' && $route === '/wallet/topup') TransactionController::createTopup($pdo);
    if ($method === 'POST' && preg_match('#^/wallet/topup/([A-Za-z0-9_-]+)/proof$#', $route, $m)) TransactionController::uploadTopupProof($pdo, $m[1]);
    if ($method === 'POST' && preg_match('#^/wallet/topup/([A-Za-z0-9_-]+)/cancel$#', $route, $m)) TransactionController::cancelTopup($pdo, $m[1]);
    if ($method === 'GET'  && $route === '/payments/gateways') MotazrPayController::gateways($pdo);
    if ($method === 'POST' && $route === '/payments/motazr') PaymentController::createMotazrPayment($pdo);
    if ($method === 'POST' && $route === '/payments/motazr-pay') MotazrPayController::createBill($pdo);
    if ($method === 'GET'  && preg_match('#^/payments/motazr-pay/([A-Za-z0-9_-]+)/status$#', $route, $m)) MotazrPayController::getBillStatus($pdo, $m[1], true);
    if ($method === 'GET'  && preg_match('#^/payments/motazr-pay/([A-Za-z0-9_-]+)$#', $route, $m)) MotazrPayController::getBillStatus($pdo, $m[1], false);
    if ($method === 'POST' && preg_match('#^/payments/motazr-pay/([A-Za-z0-9_-]+)/cancel$#', $route, $m)) MotazrPayController::cancelBill($pdo, $m[1]);
    if ($method === 'GET'  && $route === '/payments') PaymentController::listPayments($pdo);
    if ($method === 'GET'  && preg_match('#^/payments/([A-Za-z0-9_-]+)/status$#', $route, $m)) PaymentController::getPaymentStatus($pdo, $m[1], true);
    if ($method === 'GET'  && preg_match('#^/payments/([A-Za-z0-9_-]+)$#', $route, $m)) PaymentController::getPaymentStatus($pdo, $m[1], false);
    if ($method === 'POST' && preg_match('#^/payments/([A-Za-z0-9_-]+)/cancel$#', $route, $m)) PaymentController::cancelPayment($pdo, $m[1]);
    if ($method === 'POST' && $route === '/qris/inquiry') MotazrPayController::qrisInquiry($pdo);
    if ($method === 'POST' && $route === '/qris/pay') MotazrPayController::qrisPay($pdo);
    if ($method === 'GET'  && $route === '/qris/transfers') MotazrPayController::listTransfers($pdo);
    if ($method === 'GET'  && preg_match('#^/qris/transfers/([A-Za-z0-9_-]+)/receipt$#', $route, $m)) MotazrPayController::transferReceipt($pdo, $m[1]);
    if ($method === 'GET'  && preg_match('#^/qris/transfers/([A-Za-z0-9_-]+)$#', $route, $m)) MotazrPayController::getTransferDetail($pdo, $m[1]);
    if ($method === 'POST' && $route === '/points/convert') TransactionController::convertPoints($pdo);

    // 4. SKYZZ DAGET & Verified Deep Link Resolver
    if ($method === 'GET'  && $route === '/daget/public') DagetController::publicFeed($pdo);
    if ($method === 'GET'  && $route === '/daget/history/mine') DagetController::myHistory($pdo);
    if ($method === 'POST' && $route === '/daget/create') DagetController::createByMember($pdo);
    if ($method === 'POST' && preg_match('#^/daget/([A-Za-z0-9]+)/claim$#', $route, $m)) DagetController::claim($pdo, $m[1]);
    if ($method === 'GET'  && preg_match('#^/daget/([A-Za-z0-9]+)$#', $route, $m)) DagetController::detail($pdo, $m[1]);
    if ($method === 'GET'  && preg_match('#^/deeplinks/resolve/([A-Za-z0-9_-]+)$#', $route, $m)) DeeplinkController::resolve($pdo, $m[1]);

    // 5. H2H Provider & Payment Gateway Webhooks / Callbacks
    if ($method === 'POST' && $route === '/callbacks/digiflazz') TransactionController::digiflazzCallback($pdo);
    if (($method === 'GET' || $method === 'POST') && $route === '/callbacks/okeconnect') TransactionController::okeconnectCallback($pdo);
    if ($method === 'POST' && $route === '/callbacks/payment-gateway') TransactionController::paymentGatewayCallback($pdo);
    if ($method === 'POST' && $route === '/callbacks/motazr') PaymentController::handleWebhook($pdo);
    if ($method === 'POST' && $route === '/callbacks/motazr-pay') MotazrPayController::handleBillWebhook($pdo);
    if ($method === 'POST' && $route === '/callbacks/motazr-pay-transfer') MotazrPayController::handleTransferWebhook($pdo);

    // 6. Admin Dashboard API (RBAC + CSRF protected)
    if ($method === 'POST'   && $route === '/admin/login') AdminController::login($pdo);
    if ($method === 'POST'   && $route === '/admin/logout') AdminController::logout($pdo);
    if ($method === 'GET'    && $route === '/admin/bootstrap') AdminController::bootstrap($pdo);
    if ($method === 'GET'    && $route === '/admin/system-diagnostics') AdminSystemController::systemDiagnostics($pdo);
    if ($method === 'GET'    && $route === '/admin/backup/export') AdminSystemController::exportBackupSql($pdo);
    if ($method === 'POST'   && $route === '/admin/cache/bump') AdminSystemController::forceCacheBump($pdo);
    if ($method === 'POST'   && $route === '/admin/logs/clear') AdminSystemController::clearLogs($pdo);
    if ($method === 'POST'   && $route === '/admin/users/save') AdminController::saveUser($pdo);
    if ($method === 'DELETE' && preg_match('#^/admin/users/(\d+)$#', $route, $m)) AdminController::deleteUser($pdo, (int)$m[1]);
    if ($method === 'POST'   && preg_match('#^/admin/appeals/(\d+)/process$#', $route, $m)) AdminSystemController::processAppeal($pdo, (int)$m[1]);
    if ($method === 'POST'   && preg_match('#^/admin/device-appeals/(\d+)/process$#', $route, $m)) AdminSystemController::processDeviceAppeal($pdo, (int)$m[1]);
    if ($method === 'POST'   && preg_match('#^/admin/devices/(\d+)/toggle$#', $route, $m)) AdminSystemController::toggleDeviceBlock($pdo, (int)$m[1]);
    if ($method === 'POST'   && preg_match('#^/admin/sessions/(\d+)/revoke$#', $route, $m)) AdminSystemController::revokeUserSession($pdo, (int)$m[1]);
    if ($method === 'POST'   && $route === '/admin/wallets/adjust') AdminController::adjustWallet($pdo);
    if ($method === 'POST'   && $route === '/admin/points/adjust') AdminController::adjustPoints($pdo);
    if ($method === 'POST'   && $route === '/admin/memberships/save') AdminController::saveMembership($pdo);
    if ($method === 'DELETE' && preg_match('#^/admin/memberships/(\d+)$#', $route, $m)) AdminController::deleteMembership($pdo, (int)$m[1]);
    if ($method === 'POST'   && $route === '/admin/categories/save') AdminController::saveCategory($pdo);
    if ($method === 'DELETE' && preg_match('#^/admin/categories/(\d+)$#', $route, $m)) AdminController::deleteCategory($pdo, (int)$m[1]);
    if ($method === 'POST'   && $route === '/admin/products/save') AdminController::saveProduct($pdo);
    if ($method === 'DELETE' && preg_match('#^/admin/products/(\d+)$#', $route, $m)) AdminController::deleteProduct($pdo, (int)$m[1]);
    if ($method === 'POST'   && $route === '/admin/products/bulk-add') AdminController::bulkAddProviderProducts($pdo);
    if ($method === 'POST'   && $route === '/admin/providers/save') AdminController::saveProvider($pdo);
    if ($method === 'POST'   && preg_match('#^/admin/providers/([a-z]+)/test$#', $route, $m)) AdminController::testProvider($pdo, $m[1]);
    if ($method === 'POST'   && preg_match('#^/admin/providers/([a-z]+)/sync$#', $route, $m)) AdminController::syncProviderProducts($pdo, $m[1]);
    if ($method === 'POST'   && preg_match('#^/admin/transactions/(\d+)/status$#', $route, $m)) AdminController::updateTransactionStatus($pdo, (int)$m[1]);
    if ($method === 'POST'   && preg_match('#^/admin/transactions/(\d+)/check-h2h$#', $route, $m)) AdminController::reconcileTransaction($pdo, (int)$m[1]);
    if ($method === 'POST'   && preg_match('#^/admin/topups/(\d+)/process$#', $route, $m)) AdminController::processTopup($pdo, (int)$m[1]);
    if ($method === 'POST'   && $route === '/admin/payment-methods/save') AdminController::savePaymentMethod($pdo);
    if ($method === 'POST'   && $route === '/admin/payment-methods/upload-qris') AdminController::uploadQrisImage($pdo);
    if ($method === 'DELETE' && preg_match('#^/admin/payment-methods/(\d+)$#', $route, $m)) AdminController::deletePaymentMethod($pdo, (int)$m[1]);
    if ($method === 'POST'   && $route === '/admin/motazr/test') AdminController::testMotazrConnection($pdo);
    if ($method === 'POST'   && $route === '/admin/motazr-pay/test') MotazrPayController::adminTestInvoice($pdo);
    if ($method === 'POST'   && $route === '/admin/motazr-pay/test-disbursement') MotazrPayController::adminTestDisbursement($pdo);
    if ($method === 'GET'    && $route === '/admin/motazr-pay/config-check') MotazrPayController::adminConfigCheck($pdo);
    if ($method === 'POST'   && $route === '/admin/dagets/save') AdminSystemController::saveDaget($pdo);
    if ($method === 'DELETE' && preg_match('#^/admin/dagets/(\d+)$#', $route, $m)) AdminSystemController::deleteDaget($pdo, (int)$m[1]);
    if ($method === 'POST'   && $route === '/admin/deeplinks/save') AdminSystemController::saveDeeplink($pdo);
    if ($method === 'DELETE' && preg_match('#^/admin/deeplinks/(\d+)$#', $route, $m)) AdminSystemController::deleteDeeplink($pdo, (int)$m[1]);

    // 7. Admin System, Custom Pages, Navigation, Theme, Firebase, Notifications, API Tokens & RBAC
    if ($method === 'POST'   && $route === '/admin/pages/save') AdminSystemController::saveCustomPage($pdo);
    if ($method === 'GET'    && preg_match('#^/admin/pages/([a-zA-Z0-9_-]+)/versions$#', $route, $m)) AdminSystemController::getPageVersions($pdo, $m[1]);
    if ($method === 'POST'   && preg_match('#^/admin/pages/([a-zA-Z0-9_-]+)/rollback$#', $route, $m)) AdminSystemController::rollbackCustomPage($pdo, $m[1]);
    if ($method === 'DELETE' && preg_match('#^/admin/pages/(\d+)$#', $route, $m)) AdminSystemController::deleteCustomPage($pdo, (int)$m[1]);
    if ($method === 'POST'   && $route === '/admin/navigation/save') AdminSystemController::saveNavigation($pdo);
    if ($method === 'DELETE' && preg_match('#^/admin/navigation/(\d+)$#', $route, $m)) AdminSystemController::deleteNavigation($pdo, (int)$m[1]);
    if ($method === 'POST'   && $route === '/admin/settings/save') AdminSystemController::saveAppSettings($pdo);
    if ($method === 'POST'   && $route === '/admin/smtp/test') AdminSystemController::testSmtpEmail($pdo);
    if ($method === 'POST'   && $route === '/admin/tokens/rotate') AdminSystemController::rotateApiTokens($pdo);
    if ($method === 'POST'   && $route === '/admin/versions/save') AdminSystemController::saveAppVersion($pdo);
    if ($method === 'POST'   && $route === '/admin/announcements/save') AdminSystemController::saveAnnouncement($pdo);
    if ($method === 'DELETE' && preg_match('#^/admin/announcements/(\d+)$#', $route, $m)) AdminSystemController::deleteAnnouncement($pdo, (int)$m[1]);
    if ($method === 'POST'   && $route === '/admin/notifications/send') AdminSystemController::sendNotification($pdo);
    if ($method === 'POST'   && $route === '/admin/notifications/process-queue') AdminSystemController::processNotificationQueue($pdo);
    if ($method === 'POST'   && preg_match('#^/admin/account-deletions/(\d+)/process$#', $route, $m)) AdminSystemController::processAccountDeletion($pdo, (int)$m[1]);
    if ($method === 'POST'   && $route === '/admin/admins/save') AdminSystemController::saveAdmin($pdo);
    if ($method === 'DELETE' && preg_match('#^/admin/admins/(\d+)$#', $route, $m)) AdminSystemController::deleteAdmin($pdo, (int)$m[1]);

    // 8. Closed API (Server-to-Server, mandatory X-Closed-Api-Token header)
    if ($method === 'GET'    && $route === '/closed/ping') ClosedApiController::ping($pdo);
    if ($method === 'GET'    && $route === '/closed/users') ClosedApiController::listUsers($pdo);
    if ($method === 'GET'    && preg_match('#^/closed/users/(\d+)$#', $route, $m)) ClosedApiController::getUser($pdo, (int)$m[1]);
    if ($method === 'POST'   && preg_match('#^/closed/users/(\d+)/status$#', $route, $m)) ClosedApiController::setUserStatus($pdo, (int)$m[1]);
    if ($method === 'DELETE' && preg_match('#^/closed/users/(\d+)$#', $route, $m)) ClosedApiController::deleteUser($pdo, (int)$m[1]);
    if ($method === 'POST'   && $route === '/closed/wallets/adjust') ClosedApiController::adjustWallet($pdo);
    if ($method === 'POST'   && $route === '/closed/points/adjust') ClosedApiController::adjustPoints($pdo);
    if ($method === 'GET'    && $route === '/closed/wallet/history') ClosedApiController::walletHistory($pdo);
    if ($method === 'GET'    && $route === '/closed/transactions') ClosedApiController::listTransactions($pdo);
    if ($method === 'POST'   && preg_match('#^/closed/transactions/(\d+)/status$#', $route, $m)) ClosedApiController::updateTransactionStatus($pdo, (int)$m[1]);
    if ($method === 'POST'   && preg_match('#^/closed/topups/(\d+)/process$#', $route, $m)) ClosedApiController::processTopup($pdo, (int)$m[1]);
    if ($method === 'POST'   && $route === '/closed/notifications/send') ClosedApiController::sendNotification($pdo);

    Response::error('Endpoint API tidak ditemukan: ' . $method . ' ' . $route, 'ROUTE_NOT_FOUND', 404);
} catch (RuntimeException $e) {
    if ($e->getMessage() === 'CONFIG_DB_INCOMPLETE') {
        Response::error('Database hosting belum dikonfigurasi. Buka /install.php untuk setup cepat.', 'DB_NOT_CONFIGURED', 503, ['install_url' => '/install.php']);
    }
    Response::error('Terjadi masalah pada server', 'RUNTIME_ERROR', 500);
} catch (PDOException $e) {
    Response::error('Gagal terhubung ke database MySQL cPanel. Periksa config/config.php atau jalankan /install.php.', 'DATABASE_ERROR', 503, ['install_url' => '/install.php']);
} catch (Throwable $e) {
    if (isset($pdo) && $pdo instanceof PDO) {
        Security::logError($pdo, 'api_v1', $e->getMessage(), ['route' => $route, 'method' => $method]);
    }
    Response::error('Terjadi masalah pada server', 'INTERNAL_SERVER_ERROR', 500);
}
