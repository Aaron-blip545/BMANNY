<?php

use App\Http\Controllers\AuthController;
use App\Http\Controllers\ProductController;
use App\Http\Controllers\ProductReviewController;
use App\Http\Controllers\InquiryController;
use App\Http\Controllers\QuotationController;
use App\Http\Controllers\OrderController;
use App\Http\Controllers\FileUploadController;
use App\Http\Controllers\ChatController;
use App\Http\Controllers\NotificationController;
use App\Http\Controllers\UserController;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Broadcast;

// Public Routes
Route::post('/register', [AuthController::class, 'register'])->middleware('throttle:auth');
Route::post('/login', [AuthController::class, 'login'])->middleware('throttle:auth');
Route::post('/forgot-password', [AuthController::class, 'forgotPassword'])->middleware('throttle:auth');
Route::post('/reset-password', [AuthController::class, 'resetPassword'])->middleware('throttle:auth');
Route::get('/products', [ProductController::class, 'index']);
Route::get('/products/{product_type_id}/reviews', [ProductReviewController::class, 'index']);
Route::get('/product-categories', [ProductController::class, 'categories']);
Route::get('/customization-materials', [ProductController::class, 'customizationMaterials']);

// Reverb's application key is intended for clients. This endpoint exposes
// only public connection details; private-channel access still requires the
// authenticated broadcasting endpoint below.
Route::get('/realtime/public-config', function () {
    return response()->json([
        'app_key' => config('broadcasting.connections.reverb.key'),
        'host'    => env('REVERB_PUBLIC_HOST'),
        'port'    => (int) env('REVERB_PUBLIC_PORT', config('broadcasting.connections.reverb.options.port')),
        'scheme'  => env('REVERB_PUBLIC_SCHEME', config('broadcasting.connections.reverb.options.scheme')),
    ]);
});

// Protected Routes (Must be authenticated via Sanctum)
Route::middleware(['auth:sanctum', 'active.api'])->group(function () {

    Route::get('/payment-accounts', fn () => response()->json([
        'accounts' => config('payment.accounts'),
    ]));

    // The mobile app authenticates private Reverb channels with its Sanctum
    // bearer token. This exposes no secret; the channel policy still limits
    // each account to its own user.{id} channel.
    Route::post('/broadcasting/auth', function (Request $request) {
        return Broadcast::auth($request);
    });

    Route::get('/realtime/config', function (Request $request) {
        return response()->json([
            'app_key' => config('broadcasting.connections.reverb.key'),
            // Presentation tunnels expose Reverb separately from the API.
            // Keep these null during normal LAN development so the mobile
            // client can safely fall back to the API host.
            'host'    => env('REVERB_PUBLIC_HOST'),
            'port'    => (int) env('REVERB_PUBLIC_PORT', config('broadcasting.connections.reverb.options.port')),
            'scheme'  => env('REVERB_PUBLIC_SCHEME', config('broadcasting.connections.reverb.options.scheme')),
        ]);
    });

    // ── Admin-only ───────────────────────────────────────────────────────────
    Route::middleware('role:admin')->group(function () {
        Route::get('/admin/users', [UserController::class, 'index']);
        Route::post('/admin/users', [UserController::class, 'store']);
        Route::put('/admin/users/{user}', [UserController::class, 'update']);
        Route::patch('/admin/users/{user}/toggle-active', [UserController::class, 'toggleActive']);
    });

    // ── Business Client Routes ───────────────────────────────────────────────
    Route::middleware('role:customer,admin')->group(function () {
        Route::patch('/user/profile', [AuthController::class, 'updateProfile'])->middleware('role:customer');
        Route::post('/user/profile/picture', [AuthController::class, 'updateProfilePicture'])->middleware(['role:customer', 'throttle:upload']);

        // Inquiry routes
        Route::post('/inquiries', [InquiryController::class, 'store'])
            ->middleware('throttle:write');
        Route::post('/product-requests', [InquiryController::class, 'requestNewProduct'])
            ->middleware('throttle:write');
        Route::get('/inquiries/my-inquiries', [InquiryController::class, 'myInquiries']);
        Route::post('/inquiries/{inquiry_id}/cancel', [InquiryController::class, 'cancel']);
        Route::post('/inquiries/{inquiry_id}/upload-design', [FileUploadController::class, 'uploadDesign'])->middleware('throttle:upload');

        Route::get('/quotations/my-quotes', [QuotationController::class, 'myQuotes']);
        Route::post('/quotations/{quotation_id}/pay', [QuotationController::class, 'submitPayment'])->middleware('throttle:write');

        Route::post('/orders/{order_id}/upload-receipt', [FileUploadController::class, 'uploadReceipt'])->middleware('throttle:upload');
        Route::post('/orders/{order_id}/balance-payment', [OrderController::class, 'submitBalancePayment'])->middleware('throttle:write');
        Route::post('/orders/{order_id}/design-update', [OrderController::class, 'submitDesignUpdate'])->middleware('throttle:upload');
        Route::get('/orders/my-orders', [OrderController::class, 'myOrders']);

        // Quick-reorder & per-client stored packaging MOQ balances
        Route::post('/orders/{order_id}/reorder', [InquiryController::class, 'reorder'])
            ->middleware('throttle:write');
        Route::get('/packaging-balances', [InquiryController::class, 'packagingBalances']);
        Route::post('/packaging-balances/{balance_id}/reorder', [InquiryController::class, 'reorderFromBalance'])
            ->middleware('throttle:write');

        // Shared Product Reviews (visible to all clients)
        Route::post('/products/{product_type_id}/reviews', [ProductReviewController::class, 'store'])
            ->middleware('throttle:write');
        Route::post('/reviews/{review_id}', [ProductReviewController::class, 'update'])
            ->middleware('throttle:write');
        Route::delete('/reviews/{review_id}', [ProductReviewController::class, 'destroy']);
    });

    // ── Sales Agent & Admin Routes ───────────────────────────────────────────
    Route::middleware('role:sales_agent,admin')->group(function () {
        Route::post('/quotations', [QuotationController::class, 'store']);
    });

    // ── Order Manager & Admin Routes ─────────────────────────────────────────
    Route::middleware('role:order_manager,admin')->group(function () {
        Route::post('/orders', [OrderController::class, 'store']);
    });

    // ── Product Controller & Admin Routes ────────────────────────────────────
    Route::middleware('role:product_controller,admin')->group(function () {
        Route::post('/products', [ProductController::class, 'store']);
    });

    // ── Shared Routes (All Authenticated Users) ──────────────────────────────
    Route::get('/sales-agents', [ChatController::class, 'salesAgents'])->middleware('role:customer');
    Route::get('/conversations', [ChatController::class, 'conversations']);
    Route::post('/messages', [ChatController::class, 'sendMessage'])->middleware('throttle:chat');
    Route::get('/messages/{other_user_id}', [ChatController::class, 'getConversation']);
    Route::post('/messages/{other_user_id}/read', [ChatController::class, 'markAsRead']);

    // ── Real-Time Notification Routes ────────────────────────────────────────
    Route::get('/notifications', [NotificationController::class, 'index']);
    Route::get('/notifications/unread-count', [NotificationController::class, 'unreadCount']);
    Route::patch('/notifications/{notification_id}/read', [NotificationController::class, 'markAsRead']);
    Route::post('/notifications/read-all', [NotificationController::class, 'markAllAsRead']);
    Route::delete('/notifications/{notification_id}', [NotificationController::class, 'destroy']);

    Route::get('/user', function (Request $request) {
        // Include the businessClient profile so the mobile app can read
        // client_id and business profile without a separate request.
        return $request->user()->load('businessClient');
    });
});
