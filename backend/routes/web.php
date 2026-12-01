<?php

use App\Http\Controllers\NotificationController;
use App\Http\Controllers\Web\AdminDashboardController;
use App\Http\Controllers\Web\ChatController;
use App\Http\Controllers\Web\OrderManagerController;
use App\Http\Controllers\Web\PaymentReceiptController;
use App\Http\Controllers\Web\CustomizationController;
use App\Http\Controllers\Web\MoqController;
use App\Http\Controllers\Web\PackagingController;
use App\Http\Controllers\Web\ProductControllerDashboardController;
use App\Http\Controllers\Web\ProductManagementController;
use App\Http\Controllers\Web\ProductVariantsController;
use App\Http\Controllers\Web\ProductPageController;
use App\Http\Controllers\Web\ProductRequestReviewController;
use App\Http\Controllers\Web\SalesAgentController;
use App\Http\Controllers\Web\SalesDashboardController;
use App\Http\Controllers\Web\UserManagementController;
use App\Support\RoleDashboard;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use Inertia\Inertia;

Route::get('/', function () {
    return Inertia::render('welcome');
})->name('home');

Route::middleware(['backend.auth'])->group(function () {
    // Real-Time Notification Endpoints (Web Authenticated)
    Route::get('notifications', [NotificationController::class, 'index'])->name('notifications.index');
    Route::get('notifications/page', fn () => Inertia::render('notifications'))->name('notifications.page');
    Route::get('notifications/unread-count', [NotificationController::class, 'unreadCount'])->name('notifications.unread-count');
    Route::patch('notifications/{id}/read', [NotificationController::class, 'markAsRead'])->name('notifications.read');
    Route::post('notifications/read-all', [NotificationController::class, 'markAllAsRead'])->name('notifications.read-all');
    Route::delete('notifications/{id}', [NotificationController::class, 'destroy'])->name('notifications.destroy');

    Route::get('user-guide', fn () => Inertia::render('user-guide'))->name('user-guide');
    Route::get('dashboard', function (Request $request) {
        $dashboardRoute = RoleDashboard::routeNameFor($request->user('web')?->role);

        if ($dashboardRoute !== 'dashboard') {
            return redirect()->route($dashboardRoute);
        }

        return Inertia::render('dashboard');
    })->name('dashboard');

    // Inventory: View Raw Materials (Sales Agent, Order Manager, Admin, Product Controller)
    Route::middleware(['backend.role:sales_agent,order_manager,admin,product_controller'])
        ->get('products', [ProductPageController::class, 'index'])
        ->name('products.index');

    // Inventory: Add, Edit, Delete, Add Quantity to Raw Materials (Product Controller, Admin)
    Route::middleware(['backend.role:product_controller,admin'])->group(function () {
        Route::post('products', [ProductPageController::class, 'store'])->name('products.store');
        Route::put('products/{id}', [ProductPageController::class, 'update'])->name('products.update');
        Route::delete('products/{id}', [ProductPageController::class, 'destroy'])->name('products.destroy');
    });

    // Role-appropriate Analytics & Reports (Admin, Sales Agent, Order Manager, Product Controller)
    Route::middleware(['backend.role:admin,sales_agent,order_manager,product_controller'])->group(function () {
        Route::get('analytics', [AdminDashboardController::class, 'analytics'])->name('analytics.index');
        Route::get('reports', [AdminDashboardController::class, 'reports'])->name('reports.index');
        Route::get('reports/{report}/export', [AdminDashboardController::class, 'exportReport'])
            ->whereIn('report', ['inquiries', 'quotations', 'orders', 'lost_leads', 'product_requests', 'inventory', 'production', 'reorders'])
            ->name('reports.export');
        Route::get('reports/{report}/pdf', [AdminDashboardController::class, 'exportPdf'])
            ->whereIn('report', ['inquiries', 'quotations', 'orders', 'lost_leads', 'product_requests', 'inventory', 'production', 'reorders', 'summary'])
            ->name('reports.pdf');
        Route::get('clients/{client_id}/risk-details', [SalesAgentController::class, 'clientRiskDetails'])
            ->name('clients.risk-details');
        Route::get('clients/{client_id}/history', [AdminDashboardController::class, 'clientHistory'])
            ->name('clients.history');
    });

    Route::middleware(['backend.role:admin'])->get('admin/dashboard', [AdminDashboardController::class, 'index'])
        ->name('admin.dashboard');
    Route::middleware(['backend.role:admin'])->get('admin/analytics', [AdminDashboardController::class, 'analytics'])
        ->name('admin.analytics');
    Route::middleware(['backend.role:admin'])->get('admin/reports', [AdminDashboardController::class, 'reports'])
        ->name('admin.reports');
    Route::middleware(['backend.role:admin'])->get('admin/reports/{report}/export', [AdminDashboardController::class, 'exportReport'])
        ->whereIn('report', ['inquiries', 'quotations', 'orders', 'lost_leads', 'product_requests', 'inventory', 'production', 'reorders'])
        ->name('admin.reports.export');
    Route::middleware(['backend.role:admin'])->get('admin/reports/{report}/pdf', [AdminDashboardController::class, 'exportPdf'])
        ->whereIn('report', ['inquiries', 'quotations', 'orders', 'lost_leads', 'product_requests', 'inventory', 'production', 'reorders', 'summary'])
        ->name('admin.reports.pdf');
    Route::middleware(['backend.role:admin'])->get('admin/reports/import/{type}/template', [AdminDashboardController::class, 'importTemplate'])
        ->whereIn('type', ['inquiries', 'quotations', 'orders'])
        ->name('admin.reports.import-template');
    Route::middleware(['backend.role:admin'])->post('admin/reports/import', [AdminDashboardController::class, 'importReport'])
        ->middleware('throttle:upload')
        ->name('admin.reports.import');

    Route::middleware(['backend.role:sales_agent'])->get('sales/dashboard', [SalesDashboardController::class, 'index'])
        ->name('sales.dashboard');

    Route::middleware(['backend.role:order_manager'])->get('order-manager/dashboard', [OrderManagerController::class, 'dashboard'])
        ->name('order-manager.dashboard');

    Route::middleware(['backend.role:product_controller'])->group(function () {
        Route::get('product-controller/dashboard', [ProductControllerDashboardController::class, 'index'])
            ->name('product-controller.dashboard');

        // Product Management (Catalog)
        Route::get('product-controller/products', [ProductManagementController::class, 'index'])
            ->name('product-controller.products.index');
        Route::post('product-controller/products', [ProductManagementController::class, 'store'])
            ->name('product-controller.products.store');
        Route::put('product-controller/products/{id}', [ProductManagementController::class, 'update'])
            ->name('product-controller.products.update');
        Route::post('product-controller/products/{id}/bom', [ProductManagementController::class, 'saveBom'])
            ->name('product-controller.products.bom');
        Route::patch('product-controller/products/{id}/toggle-status', [ProductManagementController::class, 'toggleStatus'])
            ->name('product-controller.products.toggle-status');
        Route::delete('product-controller/products/{id}', [ProductManagementController::class, 'destroy'])
            ->name('product-controller.products.destroy');

        // Variants & Product Types
        Route::get('product-controller/variants', [ProductVariantsController::class, 'index'])
            ->name('product-controller.variants.index');
        Route::post('product-controller/variants/types', [ProductVariantsController::class, 'storeType'])
            ->name('product-controller.variants.types.store');
        Route::put('product-controller/variants/types/{id}', [ProductVariantsController::class, 'updateType'])
            ->name('product-controller.variants.types.update');
        Route::delete('product-controller/variants/types/{id}', [ProductVariantsController::class, 'destroyType'])
            ->name('product-controller.variants.types.destroy');
        Route::post('product-controller/variants', [ProductVariantsController::class, 'store'])
            ->name('product-controller.variants.store');
        Route::put('product-controller/variants/{id}', [ProductVariantsController::class, 'update'])
            ->name('product-controller.variants.update');
        Route::delete('product-controller/variants/{id}', [ProductVariantsController::class, 'destroy'])
            ->name('product-controller.variants.destroy');
        Route::patch('product-controller/variants/{id}/restore', [ProductVariantsController::class, 'restore'])
            ->name('product-controller.variants.restore');

        Route::get('product-controller/requests', [ProductRequestReviewController::class, 'index'])
            ->name('product-controller.requests.index');
        Route::patch('product-controller/requests/{id}', [ProductRequestReviewController::class, 'review'])
            ->name('product-controller.requests.review');
        Route::patch('product-controller/requests/{inquiry_id}/customizations/{customization_id}/verify-logo', [ProductRequestReviewController::class, 'verifyLogo'])
            ->middleware('throttle:write')
            ->name('product-controller.requests.verify-logo');

        // Packaging CRUD (store, update, destroy) - UI is now integrated into Product Management tabs
        Route::post('product-controller/packaging', [PackagingController::class, 'store'])
            ->name('product-controller.packaging.store');
        Route::put('product-controller/packaging/{id}', [PackagingController::class, 'update'])
            ->name('product-controller.packaging.update');
        Route::delete('product-controller/packaging/{id}', [PackagingController::class, 'destroy'])
            ->name('product-controller.packaging.destroy');

        // MOQ
        Route::get('product-controller/moq', [MoqController::class, 'index'])
            ->name('product-controller.moq.index');
        Route::post('product-controller/moq', [MoqController::class, 'store'])
            ->name('product-controller.moq.store');
        Route::put('product-controller/moq/{id}', [MoqController::class, 'update'])
            ->name('product-controller.moq.update');
        Route::delete('product-controller/moq/{id}', [MoqController::class, 'destroy'])
            ->name('product-controller.moq.destroy');

        // Customization CRUD (store, update, destroy) - UI is now integrated into Product Management tabs
        Route::post('product-controller/customization', [CustomizationController::class, 'store'])
            ->name('product-controller.customization.store');
        Route::put('product-controller/customization/{id}', [CustomizationController::class, 'update'])
            ->name('product-controller.customization.update');
        Route::delete('product-controller/customization/{id}', [CustomizationController::class, 'destroy'])
            ->name('product-controller.customization.destroy');
    });

    // Sales Agent + Admin: Inquiries list, Quotation workflow, and Chat
    Route::middleware(['backend.role:sales_agent,admin'])->group(function () {
        Route::get('inquiries', [SalesAgentController::class, 'inquiries'])->name('inquiries.index');
        Route::get('quotations', [SalesAgentController::class, 'quotations'])->name('quotations.index');
        Route::get('quotations/create', [SalesAgentController::class, 'createQuotation'])->name('quotations.create');
        Route::post('quotations', [SalesAgentController::class, 'storeQuotation'])->name('quotations.store');
        Route::post('quotations/{id}/accept', [SalesAgentController::class, 'acceptQuotation'])->name('quotations.accept');
        Route::post('quotations/{id}/reject-payment', [SalesAgentController::class, 'rejectPayment'])->name('quotations.reject-payment');
        Route::post('quotations/{id}/release-hold', [SalesAgentController::class, 'releaseQuotationHold'])->name('quotations.release-hold');
        Route::post('quotations/{id}/reserve-hold', [SalesAgentController::class, 'reserveQuotationHold'])->name('quotations.reserve-hold');
        Route::post('orders/{id}/verify-balance-payment', [SalesAgentController::class, 'verifyBalancePayment'])->name('orders.verify-balance-payment');
        Route::get('orders/{id}/payment-receipt/{milestone}', [PaymentReceiptController::class, 'show'])->name('orders.payment-receipt');
        Route::post('inquiries/{inquiry_id}/product-request', [ProductRequestReviewController::class, 'submit'])
            ->name('inquiries.product-request.submit');
        Route::post('inquiries/{inquiry_id}/follow-ups', [SalesAgentController::class, 'storeFollowUp'])
            ->name('inquiries.follow-ups.store');
        Route::patch('inquiries/{inquiry_id}/status', [SalesAgentController::class, 'updateLeadStatus'])
            ->middleware('throttle:write')
            ->name('inquiries.update-status');
        Route::post('clients/{client_id}/toggle-nuisance', [SalesAgentController::class, 'toggleNuisanceClient'])
            ->middleware('throttle:write')
            ->name('clients.toggle-nuisance');
        Route::patch('follow-ups/{follow_up_id}/complete', [SalesAgentController::class, 'completeFollowUp'])
            ->name('follow-ups.complete');

        // Chat: one thread per inquiry
        Route::get('conversations/with/{user_id}', [ChatController::class, 'openConversationWith'])->name('chat.with-user');
        Route::get('inquiries/{inquiry_id}/chat', [ChatController::class, 'show'])->name('chat.show');
        Route::post('inquiries/{inquiry_id}/chat', [ChatController::class, 'send'])->middleware('throttle:chat')->name('chat.send');
        Route::post('inquiries/{inquiry_id}/chat/archive', [ChatController::class, 'archive'])->name('chat.archive');
        Route::delete('inquiries/{inquiry_id}/chat/archive', [ChatController::class, 'restore'])->name('chat.restore');
        Route::get('archived-chats', [SalesAgentController::class, 'archivedChats'])->name('archived-chats.index');
    });

    // Order Manager + Admin: Orders list, production schedules, delivery batches, and status updates
    Route::middleware(['backend.role:order_manager,admin'])->group(function () {
        Route::get('orders', [OrderManagerController::class, 'index'])->name('orders.index');
        Route::get('production-schedules', [OrderManagerController::class, 'schedules'])->name('production-schedules.index');
        Route::post('orders/{id}/schedule', [OrderManagerController::class, 'storeSchedule'])->middleware('throttle:write')->name('orders.schedule.store');
        Route::patch('production-schedules/{id}', [OrderManagerController::class, 'updateSchedule'])->middleware('throttle:write')->name('production-schedules.update');
        Route::patch('orders/{id}/priority', [OrderManagerController::class, 'updatePriority'])->middleware('throttle:write')->name('orders.update-priority');
        Route::post('orders/{id}/delivery-batches', [OrderManagerController::class, 'storeDeliveryBatch'])->middleware('throttle:write')->name('orders.delivery-batches.store');
        Route::patch('delivery-batches/{id}', [OrderManagerController::class, 'updateDeliveryBatch'])->middleware('throttle:write')->name('delivery-batches.update');
        Route::patch('orders/{id}/status', [OrderManagerController::class, 'updateStatus'])->middleware('throttle:write')->name('orders.update-status');
        Route::patch('orders/{id}/tracking', [OrderManagerController::class, 'updateTracking'])->middleware('throttle:write')->name('orders.update-tracking');
    });

    // Admin-only. backend.role checks the SPECIFIC role, not just "logged
    // in" - a sales agent hitting these URLs gets a 403, not the page.
    Route::middleware(['backend.role:admin'])->group(function () {
        Route::post('inquiries/{inquiry_id}/chat/close', [ChatController::class, 'closeConversation'])->name('chat.close');
        Route::delete('inquiries/{inquiry_id}/chat/close', [ChatController::class, 'reopenConversation'])->name('chat.reopen');
        Route::post('inquiries/{inquiry_id}/chat/messages/{message_id}/hide', [ChatController::class, 'hideMessage'])->name('chat.messages.hide');
        Route::get('moderation/messages', [ChatController::class, 'hiddenMessages'])->name('moderation.messages.index');
        Route::delete('moderation/messages/{message_id}', [ChatController::class, 'restoreMessage'])->name('moderation.messages.restore');
        Route::get('users', [UserManagementController::class, 'index'])->name('users.index');
        Route::get('users/create', [UserManagementController::class, 'create'])->name('users.create');
        Route::post('users', [UserManagementController::class, 'store'])->name('users.store');
        Route::get('users/{id}/edit', [UserManagementController::class, 'edit'])->name('users.edit');
        Route::put('users/{id}', [UserManagementController::class, 'update'])->name('users.update');
        Route::patch('users/{id}/toggle-active', [UserManagementController::class, 'toggleActive'])->name('users.toggle-active');
        Route::patch('production-schedules/daily-capacity', [OrderManagerController::class, 'updateDailyCapacity'])
            ->middleware('throttle:write')
            ->name('production-schedules.daily-capacity.update');
    });
});

require __DIR__.'/settings.php';
require __DIR__.'/auth.php';
