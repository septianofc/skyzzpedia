<?php
declare(strict_types=1);

/**
 * Skyzz Pedia - JSON REST API v1 Front Controller (PHP 8.2+ cPanel Ready)
 * All server-to-APK communication is strictly JSON. Zero Deep Link endpoints.
 */
$startTime = microtime(true);

require_once __DIR__ . '/../../core/Database.php';
require_once __DIR__ . '/../../core/Response.php';
require_once __DIR__ . '/../../core/Security.php';
require_once __DIR__ . '/../../core/AuthMiddleware.php';
require_once __DIR__ . '/../../core/ShortcodeEngine.php';
require_once __DIR__ . '/../../core/WalletService.php';
require_once __DIR__ . '/../../core/OkeConnectService.php';
require_once __DIR__ . '/../../core/DigiflazzService.php';
require_once __DIR__ . '/../../core/FcmService.php';
require_once __DIR__ . '/controllers/AppController.php';
require_once __DIR__ . '/controllers/AuthController.php';
require_once __DIR__ . '/controllers/TransactionController.php';
require_once __DIR__ . '/controllers/AdminController.php';
require_once __DIR__ . '/controllers/AdminSystemController.php';

$cfg = Database::config();
Response::sendCorsHeaders($cfg['security']['cors_origins'] ?? []);

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'OPTIONS') {
    http_response_code(204);
    exit;
}

$method = strtoupper($_SERVER['REQUEST_METHOD'] ?? 'GET');
$route = '/' . trim((string)($_GET['route'] ?? ''), '/');

try {
    $pdo = Database::pdo();
    Security::enforceRateLimit($pdo, 'api_global', 240);

    // Record lightweight API request audit on shutdown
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

    // 1. Dynamic App Health, Config, Custom Pages, Payment Methods, Notifications & FCM
    if ($method === 'GET' && $route === '/app/health') AppController::health($pdo);
    if ($method === 'GET' && $route === '/app/config') AppController::config($pdo);
    if ($method === 'GET' && preg_match('#^/pages/([a-zA-Z0-9_-]+)$#', $route, $m)) AppController::getPage($pdo, $m[1]);
    if ($method === 'GET' && $route === '/payment-methods') AppController::paymentMethods($pdo);
    if ($method === 'GET' && $route === '/notifications') AppController::notifications($pdo);
    if ($method === 'POST' && preg_match('#^/notifications/(\d+)/read$#', $route, $m)) AppController::markNotificationRead($pdo, (int)$m[1]);
    if ($method === 'POST' && $route === '/device/fcm-token') AppController::registerFcmToken($pdo);

    // 2. Authentication, Session Rotation, Google Sign-In, Profile, PIN, Membership & Referral
    if ($method === 'POST' && $route === '/auth/register') AuthController::register($pdo);
    if ($method === 'POST' && $route === '/auth/login') AuthController::login($pdo);
    if ($method === 'POST' && $route === '/auth/google') AuthController::googleLogin($pdo);
    if ($method === 'POST' && $route === '/auth/refresh') AuthController::refresh($pdo);
    if ($method === 'POST' && $route === '/auth/logout') AuthController::logout($pdo);
    if ($method === 'GET'  && $route === '/auth/me') AuthController::me($pdo);
    if ($method === 'POST' && $route === '/auth/profile') AuthController::updateProfile($pdo);
    if ($method === 'POST' && $route === '/auth/profile/photo') AuthController::uploadProfilePhoto($pdo);
    if ($method === 'POST' && $route === '/auth/pin') AuthController::setPin($pdo);
    if ($method === 'POST' && $route === '/auth/verify-pin') AuthController::verifyPin($pdo);
    if ($method === 'POST' && $route === '/auth/account-deletion') AuthController::requestAccountDeletion($pdo);
    if ($method === 'GET'  && $route === '/membership') AuthController::membershipInfo($pdo);
    if ($method === 'GET'  && $route === '/referral') AuthController::referralInfo($pdo);

    // 3. Catalog, Transactions, Wallet, Topup, Recap & Points
    if ($method === 'GET'  && $route === '/categories') TransactionController::categories($pdo);
    if ($method === 'GET'  && preg_match('#^/categories/(\d+)/products$#', $route, $m)) TransactionController::products($pdo, (int)$m[1]);
    if ($method === 'GET'  && $route === '/products') TransactionController::products($pdo, null);
    if ($method === 'GET'  && preg_match('#^/products/(\d+)$#', $route, $m)) TransactionController::productDetail($pdo, (int)$m[1]);
    if ($method === 'POST' && $route === '/transactions') TransactionController::createTransaction($pdo);
    if ($method === 'GET'  && $route === '/transactions') TransactionController::transactions($pdo);
    if ($method === 'GET'  && ($route === '/transactions/recap' || $route === '/recap')) TransactionController::recap($pdo);
    if ($method === 'POST' && preg_match('#^/transactions/([A-Za-z0-9_-]+)/proof$#', $route, $m)) TransactionController::uploadTransactionProof($pdo, $m[1]);
    if ($method === 'GET'  && preg_match('#^/transactions/([A-Za-z0-9_-]+)$#', $route, $m)) TransactionController::transactionDetail($pdo, $m[1]);
    if ($method === 'GET'  && $route === '/wallet/history') TransactionController::walletHistory($pdo);
    if ($method === 'POST' && $route === '/wallet/topup') TransactionController::createTopup($pdo);
    if ($method === 'POST' && preg_match('#^/wallet/topup/([A-Za-z0-9_-]+)/proof$#', $route, $m)) TransactionController::uploadTopupProof($pdo, $m[1]);
    if ($method === 'POST' && $route === '/points/convert') TransactionController::convertPoints($pdo);

    // 4. H2H Provider Webhooks / Callbacks
    if ($method === 'POST' && $route === '/callbacks/digiflazz') TransactionController::digiflazzCallback($pdo);
    if (($method === 'GET' || $method === 'POST') && $route === '/callbacks/okeconnect') TransactionController::okeconnectCallback($pdo);

    // 5. Admin Dashboard API (RBAC + CSRF protected)
    if ($method === 'POST'   && $route === '/admin/login') AdminController::login($pdo);
    if ($method === 'POST'   && $route === '/admin/logout') AdminController::logout($pdo);
    if ($method === 'GET'    && $route === '/admin/bootstrap') AdminController::bootstrap($pdo);
    if ($method === 'POST'   && $route === '/admin/users/save') AdminController::saveUser($pdo);
    if ($method === 'POST'   && $route === '/admin/wallets/adjust') AdminController::adjustWallet($pdo);
    if ($method === 'POST'   && $route === '/admin/memberships/save') AdminController::saveMembership($pdo);
    if ($method === 'POST'   && $route === '/admin/categories/save') AdminController::saveCategory($pdo);
    if ($method === 'DELETE' && preg_match('#^/admin/categories/(\d+)$#', $route, $m)) AdminController::deleteCategory($pdo, (int)$m[1]);
    if ($method === 'POST'   && $route === '/admin/products/save') AdminController::saveProduct($pdo);
    if ($method === 'DELETE' && preg_match('#^/admin/products/(\d+)$#', $route, $m)) AdminController::deleteProduct($pdo, (int)$m[1]);
    if ($method === 'POST'   && $route === '/admin/products/bulk-add') AdminController::bulkAddProviderProducts($pdo);
    if ($method === 'POST'   && $route === '/admin/providers/save') AdminController::saveProvider($pdo);
    if ($method === 'POST'   && preg_match('#^/admin/providers/([a-z]+)/test$#', $route, $m)) AdminController::testProvider($pdo, $m[1]);
    if ($method === 'POST'   && preg_match('#^/admin/providers/([a-z]+)/sync$#', $route, $m)) AdminController::syncProviderProducts($pdo, $m[1]);
    if ($method === 'POST'   && preg_match('#^/admin/transactions/(\d+)/status$#', $route, $m)) AdminController::updateTransactionStatus($pdo, (int)$m[1]);
    if ($method === 'POST'   && preg_match('#^/admin/topups/(\d+)/process$#', $route, $m)) AdminController::processTopup($pdo, (int)$m[1]);
    if ($method === 'POST'   && $route === '/admin/payment-methods/save') AdminController::savePaymentMethod($pdo);
    if ($method === 'POST'   && $route === '/admin/payment-methods/upload-qris') AdminController::uploadQrisImage($pdo);
    if ($method === 'DELETE' && preg_match('#^/admin/payment-methods/(\d+)$#', $route, $m)) AdminController::deletePaymentMethod($pdo, (int)$m[1]);

    // 6. Admin System, Custom Pages, Navigation, Theme, Firebase, Notifications & RBAC
    if ($method === 'POST'   && $route === '/admin/pages/save') AdminSystemController::saveCustomPage($pdo);
    if ($method === 'GET'    && preg_match('#^/admin/pages/([a-zA-Z0-9_-]+)/versions$#', $route, $m)) AdminSystemController::getPageVersions($pdo, $m[1]);
    if ($method === 'POST'   && preg_match('#^/admin/pages/([a-zA-Z0-9_-]+)/rollback$#', $route, $m)) AdminSystemController::rollbackCustomPage($pdo, $m[1]);
    if ($method === 'DELETE' && preg_match('#^/admin/pages/(\d+)$#', $route, $m)) AdminSystemController::deleteCustomPage($pdo, (int)$m[1]);
    if ($method === 'POST'   && $route === '/admin/navigation/save') AdminSystemController::saveNavigation($pdo);
    if ($method === 'DELETE' && preg_match('#^/admin/navigation/(\d+)$#', $route, $m)) AdminSystemController::deleteNavigation($pdo, (int)$m[1]);
    if ($method === 'POST'   && $route === '/admin/settings/save') AdminSystemController::saveAppSettings($pdo);
    if ($method === 'POST'   && $route === '/admin/versions/save') AdminSystemController::saveAppVersion($pdo);
    if ($method === 'POST'   && $route === '/admin/announcements/save') AdminSystemController::saveAnnouncement($pdo);
    if ($method === 'DELETE' && preg_match('#^/admin/announcements/(\d+)$#', $route, $m)) AdminSystemController::deleteAnnouncement($pdo, (int)$m[1]);
    if ($method === 'POST'   && $route === '/admin/notifications/send') AdminSystemController::sendNotification($pdo);
    if ($method === 'POST'   && preg_match('#^/admin/account-deletions/(\d+)/process$#', $route, $m)) AdminSystemController::processAccountDeletion($pdo, (int)$m[1]);
    if ($method === 'POST'   && $route === '/admin/admins/save') AdminSystemController::saveAdmin($pdo);
    if ($method === 'DELETE' && preg_match('#^/admin/admins/(\d+)$#', $route, $m)) AdminSystemController::deleteAdmin($pdo, (int)$m[1]);

    Response::error('Endpoint API tidak ditemukan: ' . $method . ' ' . $route, 'ROUTE_NOT_FOUND', 404);
} catch (PDOException $e) {
    Response::error('Terjadi kesalahan koneksi basis data', 'DATABASE_ERROR', 500);
} catch (Throwable $e) {
    if (isset($pdo) && $pdo instanceof PDO) {
        Security::logError($pdo, 'api_v1', $e->getMessage(), ['route' => $route, 'method' => $method]);
    }
    Response::error('Terjadi masalah pada server', 'INTERNAL_SERVER_ERROR', 500);
}
