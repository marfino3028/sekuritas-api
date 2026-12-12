<?php

use App\Http\Controllers\Api\AuthController;
use App\Http\Controllers\Api\EkycController;
use App\Http\Controllers\Api\KycController;
use App\Http\Controllers\Api\PaymentController;
use App\Http\Controllers\Api\PortfolioController;
use App\Http\Controllers\Api\ProductController;
use App\Http\Controllers\Api\RiskProfileController;
use App\Http\Controllers\Api\TransactionController;
use App\Http\Controllers\Api\EventController;
use App\Http\Controllers\Api\ArticleController;
use App\Http\Controllers\Cms\AuthController as CmsAuthController;
use App\Http\Controllers\Cms\ArticleController as CmsArticleController;
use App\Http\Controllers\Cms\EventController as CmsEventController;
use App\Http\Controllers\Cms\KycController as CmsKycController;
use App\Http\Controllers\Cms\ProductController as CmsProductController;
use App\Http\Controllers\Cms\UserController as CmsUserController;
use App\Http\Controllers\Cms\DashboardController as CmsDashboardController;
use App\Http\Controllers\Cms\TransactionController as CmsTransactionController;
use App\Http\Controllers\Cms\ReportController as CmsReportController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| API Routes — Sekuritas Demo Platform Reksa Dana
|--------------------------------------------------------------------------
|
| Prefix semua route dengan /api (dari RouteServiceProvider)
|
*/

// ============================================================
// HEALTH CHECK
// ============================================================
Route::get('/health', fn () => response()->json([
    'status'  => 'ok',
    'service' => config('app.name'),
    'version' => '1.0.0',
    'time'    => now()->toIso8601String(),
]));

// ============================================================
// AUTH — Publik (tidak perlu token)
// ============================================================
// Rate limit ketat untuk cegah brute-force OTP/login (10 request/menit per IP).
Route::prefix('auth')->middleware('throttle:10,1')->group(function () {
    Route::post('/send-otp',    [AuthController::class, 'sendOtp']);
    Route::post('/verify-otp',  [AuthController::class, 'verifyOtp']);
    Route::post('/register',    [AuthController::class, 'register']);
    Route::post('/register-email', [AuthController::class, 'registerEmail']); // web: email + password
    Route::post('/activate',    [AuthController::class, 'activate']);          // aktivasi via token email
    Route::post('/login',       [AuthController::class, 'login']);
    Route::post('/login-email', [AuthController::class, 'loginEmail']);        // web: email + password
    Route::post('/forgot-password', [AuthController::class, 'forgotPassword']);
    Route::post('/reset-password',  [AuthController::class, 'resetPassword']);
});

// ============================================================
// PRODUK — Publik (tidak perlu token, untuk landing page)
// ============================================================
Route::prefix('products')->group(function () {
    Route::get('/',                [ProductController::class, 'index']);
    Route::get('/managers',        [ProductController::class, 'managers']); // sebelum /{id}
    Route::get('/{id}',            [ProductController::class, 'show']);
    Route::get('/{id}/nav-history',[ProductController::class, 'navHistory']);
});

// ============================================================
// RISK PROFILE QUESTIONS — Publik
// ============================================================
Route::get('/risk-profile/questions', [RiskProfileController::class, 'getQuestions']);

// ============================================================
// EVENTS — Publik (cari & lihat leaderboard)
// ============================================================
Route::prefix('events')->group(function () {
    Route::get('/',                        [EventController::class, 'index']);
    Route::get('/{code}',                  [EventController::class, 'findByCode']);
    Route::get('/{code}/leaderboard',      [EventController::class, 'leaderboard']);
});

// ============================================================
// ARTIKEL & BERITA — Publik
// ============================================================
Route::prefix('articles')->group(function () {
    Route::get('/',        [ArticleController::class, 'index']);
    Route::get('/{slug}',  [ArticleController::class, 'show']);
});

// ============================================================
// WEBHOOK PAYMENT — Tidak perlu JWT (dipanggil oleh gateway)
// ============================================================
Route::post('/payment/webhook', [PaymentController::class, 'webhook']);

// ============================================================
// AUTHENTICATED USER ROUTES
// ============================================================
Route::middleware(['auth:api'])->group(function () {

    // Auth
    Route::post('/auth/logout', [AuthController::class, 'logout']);
    Route::get('/me',           [AuthController::class, 'me']);

    // --------------------------------------------------------
    // KYC
    // --------------------------------------------------------
    Route::prefix('kyc')->group(function () {
        Route::get('/',        [KycController::class, 'show']);
        Route::post('/upload', [KycController::class, 'uploadDocument']);
        Route::post('/submit', [KycController::class, 'submit']);
    });

    // --------------------------------------------------------
    // eKYC — verifikasi identitas otomatis (OCR / liveness / face match / signature)
    // --------------------------------------------------------
    Route::prefix('ekyc')->middleware('throttle:30,1')->group(function () {
        Route::post('/session',    [EkycController::class, 'createSession']);
        Route::post('/ocr',        [EkycController::class, 'ocr']);
        Route::post('/liveness',   [EkycController::class, 'liveness']);
        Route::post('/face-match', [EkycController::class, 'faceMatch']);
        Route::post('/verify-nik', [EkycController::class, 'verifyNik']);
        Route::post('/signature',  [EkycController::class, 'sign']);
        Route::post('/verify',     [EkycController::class, 'verify']);
        Route::get('/status/{id}', [EkycController::class, 'status'])
            ->withoutMiddleware('throttle:30,1')->middleware('throttle:120,1,ekyc-status'); // dipantau web tiap beberapa detik
    });

    // --------------------------------------------------------
    // PROFIL RISIKO
    // --------------------------------------------------------
    Route::prefix('risk-profile')->group(function () {
        Route::get('/',        [RiskProfileController::class, 'show']);
        Route::post('/submit', [RiskProfileController::class, 'submit']);
    });

    // --------------------------------------------------------
    // TRANSAKSI REKSA DANA
    // --------------------------------------------------------
    Route::prefix('transactions')->group(function () {
        Route::get('/',          [TransactionController::class, 'index']);
        Route::get('/{id}',      [TransactionController::class, 'show']);
        Route::post('/subscribe',[TransactionController::class, 'subscribe']);
        Route::post('/redeem',   [TransactionController::class, 'redeem']);
    });

    // --------------------------------------------------------
    // PEMBAYARAN
    // --------------------------------------------------------
    Route::prefix('payment')->group(function () {
        Route::post('/confirm', [PaymentController::class, 'confirm']);
    });

    // --------------------------------------------------------
    // PORTOFOLIO
    // --------------------------------------------------------
    Route::prefix('portfolio')->group(function () {
        Route::get('/',        [PortfolioController::class, 'index']);
        Route::get('/summary', [PortfolioController::class, 'summary']);
    });

    // --------------------------------------------------------
    // EVENTS — Daftar (butuh login)
    // --------------------------------------------------------
    Route::prefix('events')->group(function () {
        Route::post('/register',        [EventController::class, 'register']);
        Route::get('/my-registrations', [EventController::class, 'myRegistrations']);
    });

});

// ============================================================
// CMS — ADMIN ROUTES (semua role staf; hak per menu di bawah)
//   super_admin : semua menu + hapus produk/artikel/event
//   admin       : semua menu, tanpa hapus
//   admin_ops   : dashboard, KYC, nasabah, produk & NAB, transaksi
//   finance     : dashboard, transaksi, laporan
// Samakan dengan sekuritas-cms/composables/usePermissions.ts
// ============================================================
Route::prefix('cms')->middleware(['auth:api', 'admin'])->group(function () {

    // CMS Auth
    Route::post('/auth/login',  [CmsAuthController::class, 'login'])->withoutMiddleware(['auth:api', 'admin']);
    Route::post('/auth/logout', [CmsAuthController::class, 'logout']);
    Route::get('/auth/me',      [CmsAuthController::class, 'me']);

    // Dashboard, transaksi & laporan (dipakai halaman Dashboard/Transactions/Reports CMS)
    Route::get('/dashboard',    [CmsDashboardController::class, 'index']);
    Route::get('/transactions', [CmsTransactionController::class, 'index']);
    Route::post('/transactions/{id}/process', [CmsTransactionController::class, 'process'])
        ->middleware('admin:super_admin,admin,admin_ops'); // kirim order ke S-INVEST
    Route::prefix('reports')->middleware('admin:super_admin,admin,finance')->group(function () {
        Route::get('/transactions', [CmsReportController::class, 'transactions']);
        Route::get('/kyc',          [CmsReportController::class, 'kyc']);
        Route::get('/aum',          [CmsReportController::class, 'aum']);
        Route::get('/users',        [CmsReportController::class, 'users']);
        Route::get('/nav',          [CmsReportController::class, 'nav']);
    });

    // --------------------------------------------------------
    // KYC Management
    // --------------------------------------------------------
    Route::prefix('kyc')->middleware('admin:super_admin,admin,admin_ops')->group(function () {
        Route::get('/',               [CmsKycController::class, 'index']);
        Route::get('/{id}',           [CmsKycController::class, 'show']);
        Route::put('/{id}/approve',   [CmsKycController::class, 'approve']);
        Route::put('/{id}/reject',    [CmsKycController::class, 'reject']);
        Route::post('/{id}/issue-sid',[CmsKycController::class, 'issueSid']); // terbitkan SID (langkah 2)
    });

    // --------------------------------------------------------
    // User Management
    // --------------------------------------------------------
    Route::prefix('users')->middleware('admin:super_admin,admin,admin_ops')->group(function () {
        Route::get('/',              [CmsUserController::class, 'index']);
        Route::get('/{id}',          [CmsUserController::class, 'show']);
        Route::put('/{id}/status',   [CmsUserController::class, 'updateStatus']);
    });

    // --------------------------------------------------------
    // Product Management (CRUD + NAV/AUM)
    // --------------------------------------------------------
    Route::prefix('products')->middleware('admin:super_admin,admin,admin_ops')->group(function () {
        Route::get('/',              [CmsProductController::class, 'index']);
        Route::post('/nav-bulk',     [CmsProductController::class, 'updateNavBulk']); // bulk update sebelum /{id}
        Route::get('/{id}',          [CmsProductController::class, 'show']);
        Route::post('/',             [CmsProductController::class, 'store']);
        Route::put('/{id}',          [CmsProductController::class, 'update']);
        Route::delete('/{id}',       [CmsProductController::class, 'destroy'])->middleware('admin:super_admin');
        Route::put('/{id}/nav',      [CmsProductController::class, 'updateNav']);
        Route::post('/{id}/toggle',  [CmsProductController::class, 'toggle']);
    });

    // --------------------------------------------------------
    // Event Management (CRUD + leaderboard)
    // --------------------------------------------------------
    Route::prefix('events')->middleware('admin:super_admin,admin')->group(function () {
        Route::get('/',                    [CmsEventController::class, 'index']);
        Route::post('/',                   [CmsEventController::class, 'store']);
        Route::get('/{id}',                [CmsEventController::class, 'show']);
        Route::put('/{id}',                [CmsEventController::class, 'update']);
        Route::delete('/{id}',             [CmsEventController::class, 'destroy'])->middleware('admin:super_admin');
        Route::put('/{id}/toggle',         [CmsEventController::class, 'toggle']);
        Route::post('/{id}/banner',        [CmsEventController::class, 'uploadBanner']);
        Route::get('/{id}/leaderboard',    [CmsEventController::class, 'leaderboard']);
        Route::get('/{id}/export',         [CmsEventController::class, 'export']);
    });

    // --------------------------------------------------------
    // Article Management (CRUD + publish toggle)
    // --------------------------------------------------------
    Route::prefix('articles')->middleware('admin:super_admin,admin')->group(function () {
        Route::get('/',            [CmsArticleController::class, 'index']);
        Route::post('/',           [CmsArticleController::class, 'store']);
        Route::get('/{id}',        [CmsArticleController::class, 'show']);
        Route::put('/{id}',        [CmsArticleController::class, 'update']);
        Route::delete('/{id}',     [CmsArticleController::class, 'destroy'])->middleware('admin:super_admin');
        Route::put('/{id}/toggle', [CmsArticleController::class, 'toggle']);
    });
});
