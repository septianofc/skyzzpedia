<?php
declare(strict_types=1);

/**
 * Skyzz Pedia - Strict JSON REST API v1 Front Controller
 * Every single response returned to the Android APK or Web Admin is pure JSON.
 */

require_once dirname(__DIR__, 2) . '/config/database.php';
require_once dirname(__DIR__, 2) . '/core/Response.php';
require_once dirname(__DIR__, 2) . '/core/Security.php';
require_once dirname(__DIR__, 2) . '/core/AuthMiddleware.php';
require_once dirname(__DIR__, 2) . '/core/ShortcodeEngine.php';
require_once dirname(__DIR__, 2) . '/core/WalletService.php';
require_once dirname(__DIR__, 2) . '/core/OkeConnectService.php';
require_once dirname(__DIR__, 2) . '/core/DigiflazzService.php';
require_once dirname(__DIR__, 2) . '/core/FcmService.php';

require_once __DIR__ . '/controllers/AppController.php';
require_once __DIR__ . '/controllers/AuthController.php';
require_once __DIR__ . '/controllers/TransactionController.php';
require_once __DIR__ . '/controllers/AdminController.php';

$cfg = Database::config();
Response::sendCorsHeaders($cfg['security']['allowed_origins'] ?? []);

if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    http_response_code(204);
    exit;
}

$method = strtoupper($_SERVER['REQUEST_METHOD']);
$route = trim((string)($_GET['route'] ?? ''), '/');
$segments = $route === '' ? [] : explode('/', $route);

try {
    $pdo = Database::pdo();

    // --- PUBLIC / MEMBER APP JSON ENDPOINTS ---
    if ($method === 'GET' && $route === 'app/config') {
        AppController::getConfig($pdo);
    }
    if ($method === 'GET' && ($segments[0] ?? '') === 'pages' && !empty($segments[1])) {
        AppController::getCustomPage($pdo, $segments[1]);
    }
    if ($method === 'GET' && $route === 'payment-methods') {
        AppController::getPaymentMethods($pdo);
    }
    if ($method === 'GET' && $route === 'notifications') {
        AppController::getNotifications($pdo);
    }
    if ($method === 'POST' && ($segments[0] ?? '') === 'notifications' && ($segments[2] ?? '') === 'read') {
        AppController::markNotificationRead($pdo, (int)$segments[1]);
    }

    // Auth & Member
    if ($method === 'POST' && $route === 'auth/register') AuthController::register($pdo);
    if ($method === 'POST' && $route === 'auth/login') AuthController::login($pdo);
    if ($method === 'POST' && $route === 'auth/refresh') AuthController::refresh($pdo);
    if ($method === 'POST' && $route === 'auth/logout') AuthController::logout($pdo);
    if ($method === 'GET'  && $route === 'auth/me') AuthController::me($pdo);
    if ($method === 'POST' && $route === 'auth/set-pin') AuthController::setPin($pdo);
    if ($method === 'POST' && $route === 'auth/verify-pin') AuthController::verifyPin($pdo);
    if ($method === 'POST' && $route === 'auth/delete-account') AuthController::requestAccountDeletion($pdo);
    if ($method === 'GET'  && ($route === 'membership' || $route === 'referral')) AuthController::getMembershipAndReferral($pdo);

    // Categories & Products
    if ($method === 'GET' && $route === 'categories') TransactionController::getCategories($pdo);
    if ($method === 'GET' && ($segments[0] ?? '') === 'categories' && ($segments[2] ?? '') === 'products') {
        TransactionController::getProducts($pdo, (int)$segments[1]);
    }
    if ($method === 'GET' && $route === 'products') TransactionController::getProducts($pdo, isset($_GET['category_id']) ? (int)$_GET['category_id'] : null);

    // Transactions & Wallet & Top Up
    if ($method === 'POST' && $route === 'transactions') TransactionController::createTransaction($pdo);
    if ($method === 'GET'  && $route === 'transactions') TransactionController::getHistory($pdo);
    if ($method === 'GET'  && $route === 'transactions/recap') TransactionController::getRecap($pdo);
    if ($method === 'GET'  && ($route === 'wallet' || $route === 'wallet/history')) TransactionController::getWalletHistory($pdo);
    if ($method === 'POST' && $route === 'wallet/topup') TransactionController::createTopup($pdo);
    if ($method === 'POST' && ($segments[0] ?? '') === 'wallet' && ($segments[1] ?? '') === 'topup' && ($segments[3] ?? '') === 'proof') {
        TransactionController::uploadTopupProof($pdo, (int)$segments[2]);
    }
    if ($method === 'POST' && $route === 'wallet/convert-points') TransactionController::convertPoints($pdo);

    // --- WEB ADMIN JSON ENDPOINTS ---
    if ($method === 'GET'  && $route === 'admin/bootstrap/status') AdminController::bootstrapStatus($pdo);
    if ($method === 'POST' && $route === 'admin/bootstrap/create') AdminController::bootstrapCreate($pdo);
    if ($method === 'POST' && $route === 'admin/login') AdminController::login($pdo);
    if ($method === 'GET'  && $route === 'admin/dashboard') AdminController::dashboard($pdo);
    if ($method === 'POST' && $route === 'admin/settings') AdminController::saveAppSettings($pdo);
    if ($method === 'GET'  && $route === 'admin/pages') AdminController::listPages($pdo);
    if ($method === 'POST' && $route === 'admin/pages') AdminController::savePage($pdo);
    if ($method === 'GET'  && $route === 'admin/navigation') AdminController::listNavigation($pdo);
    if ($method === 'POST' && $route === 'admin/navigation') AdminController::saveNavigation($pdo);
    if ($method === 'POST' && $route === 'admin/deeplinks') AdminController::saveDeeplink($pdo);
    if ($method === 'GET'  && $route === 'admin/products') AdminController::listProductsAdmin($pdo);
    if ($method === 'POST' && $route === 'admin/products') AdminController::saveProduct($pdo);
    if ($method === 'POST' && $route === 'admin/products/bulk-import') AdminController::bulkImportProducts($pdo);
    if ($method === 'GET'  && $route === 'admin/topups') AdminController::listTopups($pdo);
    if ($method === 'POST' && ($segments[0] ?? '') === 'admin' && ($segments[1] ?? '') === 'topups' && ($segments[3] ?? '') === 'decide') {
        AdminController::decideTopup($pdo, (int)$segments[2]);
    }
    if ($method === 'GET'  && $route === 'admin/members') AdminController::listMembers($pdo);
    if ($method === 'POST' && ($segments[0] ?? '') === 'admin' && ($segments[1] ?? '') === 'members' && ($segments[3] ?? '') === 'wallet') {
        AdminController::adjustMemberWallet($pdo, (int)$segments[2]);
    }
    if ($method === 'GET'  && $route === 'admin/transactions') AdminController::listTransactionsAdmin($pdo);
    if ($method === 'POST' && $route === 'admin/providers') AdminController::saveProviderConfig($pdo);
    if ($method === 'POST' && ($segments[0] ?? '') === 'admin' && ($segments[1] ?? '') === 'providers' && ($segments[3] ?? '') === 'test') {
        AdminController::testProvider($pdo, (string)$segments[2]);
    }
    if ($method === 'POST' && $route === 'admin/notifications') AdminController::sendNotification($pdo);

    Response::error("Endpoint {$method} /api/v1/{$route} tidak ditemukan.", 'ROUTE_NOT_FOUND', 404);
} catch (PDOException $e) {
    Response::error('Kesalahan database server.', 'DB_ERROR', 500);
} catch (Throwable $e) {
    $code = $e->getMessage() === 'SALDO_TIDAK_CUKUP' ? 'INSUFFICIENT_BALANCE' : 'SERVER_ERROR';
    $status = $code === 'INSUFFICIENT_BALANCE' ? 400 : 500;
    Response::error($e->getMessage(), $code, $status);
}
