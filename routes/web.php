<?php

declare(strict_types=1);

use App\Http\Controllers\Auth\AdminLoginController;
use App\Http\Controllers\Auth\AuthenticatedSessionController;
use App\Http\Controllers\Auth\EmailVerificationController;
use App\Http\Controllers\Auth\NewPasswordController;
use App\Http\Controllers\Auth\PasswordResetLinkController;
use App\Http\Controllers\Auth\RegisteredUserController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\Inventory\PurchaseController;
use App\Http\Controllers\Inventory\StockController;
use App\Http\Controllers\Inventory\StockTakeController;
use App\Http\Controllers\Inventory\SupplierController;
use App\Http\Controllers\Platform\PlatformAuditController;
use App\Http\Controllers\Platform\PlatformShopController;
use App\Http\Controllers\Platform\PlatformTwoFactorController;
use App\Http\Controllers\Product\CategoryController;
use App\Http\Controllers\Product\ProductController;
use App\Http\Controllers\Product\ProductImportController;
use App\Http\Controllers\Product\UnitController;
use App\Http\Controllers\Reports\CashSessionController;
use App\Http\Controllers\Reports\ExpenseCategoryController;
use App\Http\Controllers\Reports\ExpenseController;
use App\Http\Controllers\Reports\ReportController;
use App\Http\Controllers\Sales\CustomerController;
use App\Http\Controllers\Sales\HeldSaleController;
use App\Http\Controllers\Sales\PaymentController;
use App\Http\Controllers\Sales\SaleController;
use App\Http\Controllers\Shop\ShopPickerController;
use App\Http\Controllers\Shop\ShopSettingsController;
use App\Http\Controllers\Staff\StaffController;
use App\Http\Controllers\Udhar\CustomerStatementController;
use App\Http\Controllers\Udhar\UdharController;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

// Public homepage
Route::get('/', function () {
    return view('welcome');
})->name('home');

// Language switcher
Route::get('/locale/{locale}', function (Request $request, string $locale) {
    if (in_array($locale, ['en', 'ne'], true)) {
        session(['locale' => $locale]);
        if ($request->user()) {
            $request->user()->update(['locale' => $locale]);
        }
        cookie()->queue('locale', $locale, 60 * 24 * 365);
    }

    $previous = url()->previous();
    $previousHost = parse_url($previous, PHP_URL_HOST);
    $previousPath = parse_url($previous, PHP_URL_PATH);
    $appHost = parse_url(url('/'), PHP_URL_HOST);

    $unsafePrevious = (is_string($previousHost) && $previousHost !== $appHost)
        || (is_string($previousPath) && str_starts_with($previousPath, '/locale/'));

    return redirect()->to($unsafePrevious ? route('dashboard') : $previous);
})->name('locale.switch');

// Guest Authentication Routes
Route::middleware('guest')->group(function () {
    Route::get('/register', [RegisteredUserController::class, 'create'])->name('register');
    Route::post('/register', [RegisteredUserController::class, 'store'])->middleware('throttle:register');

    Route::get('/login', [AuthenticatedSessionController::class, 'create'])->name('login');
    Route::post('/login', [AuthenticatedSessionController::class, 'store'])->middleware('throttle:login');

    Route::get('/admin/login', [AdminLoginController::class, 'create'])->name('admin.login');
    Route::post('/admin/login', [AdminLoginController::class, 'store'])->name('admin.login.store')->middleware('throttle:admin-login');

    Route::get('/forgot-password', [PasswordResetLinkController::class, 'create'])->name('password.request');
    Route::post('/forgot-password', [PasswordResetLinkController::class, 'store'])->name('password.email')->middleware('throttle:password-reset');

    Route::get('/reset-password/{token}', [NewPasswordController::class, 'create'])->name('password.reset');
    Route::post('/reset-password', [NewPasswordController::class, 'store'])->name('password.store')->middleware('throttle:password-reset');
});

// Authenticated User Routes (Shop Switching & Logout)
Route::middleware('auth')->group(function () {
    Route::get('/email/verify', [EmailVerificationController::class, 'notice'])->name('verification.notice');
    Route::get('/email/verify/{id}/{hash}', [EmailVerificationController::class, 'verify'])->middleware(['signed', 'throttle:6,1'])->name('verification.verify');
    Route::post('/email/verification-notification', [EmailVerificationController::class, 'resend'])->middleware('throttle:6,1')->name('verification.send');
    Route::post('/logout', [AuthenticatedSessionController::class, 'destroy'])->name('logout');

    Route::get('/shops/picker', [ShopPickerController::class, 'index'])->name('shops.picker');
    Route::post('/shops/switch/{shop}', [ShopPickerController::class, 'switch'])->name('shops.switch');
    Route::middleware('verified')->group(function (): void {
        Route::get('/shops/create', [ShopPickerController::class, 'create'])->name('shops.create');
        Route::post('/shops', [ShopPickerController::class, 'store'])->name('shops.store');
    });
});

// Tenant-Scoped App Routes
Route::middleware(['auth', 'verified', 'tenant.resolve', 'shop.access'])->group(function () {
    Route::get('/dashboard', [DashboardController::class, 'index'])->name('dashboard');

    Route::get('/settings/shop', [ShopSettingsController::class, 'edit'])->name('settings.shop');
    Route::put('/settings/shop', [ShopSettingsController::class, 'update'])->name('settings.shop.update');

    // Staff management
    Route::get('/staff', [StaffController::class, 'index'])->name('staff.index');
    Route::get('/staff/create', [StaffController::class, 'create'])->name('staff.create');
    Route::post('/staff', [StaffController::class, 'store'])->name('staff.store')->middleware('throttle:staff-write');
    Route::get('/staff/{shopUser}/edit', [StaffController::class, 'edit'])->name('staff.edit');
    Route::put('/staff/{shopUser}', [StaffController::class, 'update'])->name('staff.update')->middleware('throttle:staff-write');
    Route::delete('/staff/{shopUser}', [StaffController::class, 'destroy'])->name('staff.destroy')->middleware('throttle:staff-write');

    // Products, Categories, Units
    Route::resource('products', ProductController::class)->except(['show']);

    Route::get('/products/import', [ProductImportController::class, 'create'])->name('products.import.create')->middleware('throttle:10,1');
    Route::post('/products/import', [ProductImportController::class, 'store'])->name('products.import.store')->middleware('throttle:10,1');
    Route::get('/products/import/{productImport}/preview', [ProductImportController::class, 'preview'])->name('products.import.preview')->middleware('throttle:10,1');
    Route::post('/products/import/{productImport}/confirm', [ProductImportController::class, 'confirm'])->name('products.import.confirm')->middleware('throttle:10,1');
    Route::get('/products/import/{productImport}/success', [ProductImportController::class, 'success'])->name('products.import.success')->middleware('throttle:10,1');
    Route::get('/products/import/{productImport}/errors.csv', [ProductImportController::class, 'errorsCsv'])->name('products.import.errors')->middleware('throttle:10,1');
    Route::get('/products/import/{productImport}/errors.xlsx', [ProductImportController::class, 'errorsXlsx'])->name('products.import.errors.xlsx')->middleware('throttle:10,1');
    Route::get('/products/import/template', [ProductImportController::class, 'template'])->name('products.import.template')->middleware('throttle:10,1');
    Route::get('/products/import/template.xlsx', [ProductImportController::class, 'templateXlsx'])->name('products.import.template.xlsx')->middleware('throttle:10,1');
    Route::resource('categories', CategoryController::class)->except(['create', 'show', 'edit']);
    Route::resource('units', UnitController::class)->only(['index']);

    // Stock & Inventory
    Route::get('/stock', [StockController::class, 'index'])->name('stock.index');
    Route::get('/stock/adjust', [StockController::class, 'adjustForm'])->name('stock.adjust');
    Route::post('/stock/adjust', [StockController::class, 'adjust'])->name('stock.adjust.store');
    Route::get('/stock/alerts', [StockController::class, 'alerts'])->name('stock.alerts');
    Route::get('/stock/history/{product}', [StockController::class, 'history'])->name('stock.history');

    // Stock takes
    Route::get('/stock-takes', [StockTakeController::class, 'index'])->name('stock-takes.index');
    Route::get('/stock-takes/create', [StockTakeController::class, 'create'])->name('stock-takes.create');
    Route::post('/stock-takes', [StockTakeController::class, 'store'])->name('stock-takes.store')->middleware('throttle:staff-write');
    Route::get('/stock-takes/{stockTake}', [StockTakeController::class, 'show'])->name('stock-takes.show');
    Route::post('/stock-takes/{stockTake}/counts', [StockTakeController::class, 'updateCounts'])->name('stock-takes.counts.update')->middleware('throttle:staff-write');
    Route::post('/stock-takes/{stockTake}/cancel', [StockTakeController::class, 'cancel'])->name('stock-takes.cancel')->middleware('throttle:staff-write');
    Route::get('/stock-takes/{stockTake}/variance', [StockTakeController::class, 'variance'])->name('stock-takes.variance');
    Route::post('/stock-takes/{stockTake}/complete', [StockTakeController::class, 'complete'])->name('stock-takes.complete')->middleware('throttle:staff-write');
    Route::get('/stock-takes/{stockTake}/print', [StockTakeController::class, 'print'])->name('stock-takes.print');

    // Suppliers
    Route::resource('suppliers', SupplierController::class)->except(['show']);
    Route::get('/suppliers/dues', [SupplierController::class, 'dues'])->name('suppliers.dues');
    Route::get('/suppliers/{supplier}/payments/create', [SupplierController::class, 'createPayment'])->name('suppliers.payments.create');
    Route::post('/suppliers/{supplier}/payments', [SupplierController::class, 'storePayment'])->name('suppliers.payments.store')->middleware('throttle:collect');

    // Purchases
    Route::resource('purchases', PurchaseController::class)->except(['edit', 'update']);
    Route::post('/purchases/{purchase}/post', [PurchaseController::class, 'post'])->name('purchases.post');
    Route::get('/purchases/{purchase}/return', [PurchaseController::class, 'returnForm'])->name('purchases.return');
    Route::post('/purchases/{purchase}/return', [PurchaseController::class, 'processReturn'])->name('purchases.return.store');
    Route::get('/purchases/{purchase}/returns/{purchaseReturn}', [PurchaseController::class, 'showReturn'])->name('purchases.returns.show');

    // Sales & POS
    Route::get('/pos', [SaleController::class, 'pos'])->name('pos');
    Route::get('/pos/products', [SaleController::class, 'searchProducts'])->name('pos.products');
    Route::get('/pos/customers', [SaleController::class, 'searchCustomers'])->name('pos.customers');
    Route::get('/pos/held', [HeldSaleController::class, 'index'])->name('pos.held');
    Route::post('/pos/held', [HeldSaleController::class, 'store'])->name('pos.held.store')->middleware('throttle:post-sale');
    Route::post('/pos/held/{heldSale}/resume', [HeldSaleController::class, 'resume'])->name('pos.held.resume')->middleware('throttle:post-sale');
    Route::delete('/pos/held/{heldSale}', [HeldSaleController::class, 'destroy'])->name('pos.held.destroy')->middleware('throttle:post-sale');
    Route::get('/sales', [SaleController::class, 'index'])->name('sales.index');
    Route::post('/sales', [SaleController::class, 'store'])->name('sales.store')->middleware('throttle:post-sale');
    Route::get('/sales/{sale}', [SaleController::class, 'show'])->name('sales.show');
    Route::post('/sales/{sale}/post', [SaleController::class, 'post'])->name('sales.post')->middleware('throttle:post-sale');
    Route::post('/sales/{sale}/cancel', [SaleController::class, 'cancel'])->name('sales.cancel');
    Route::get('/sales/{sale}/return', [SaleController::class, 'returnForm'])->name('sales.return');
    Route::post('/sales/{sale}/return', [SaleController::class, 'processReturn'])->name('sales.return.store');
    Route::get('/sales/{sale}/invoice', [SaleController::class, 'invoice'])->name('sales.invoice');
    Route::get('/sales/{sale}/thermal', [SaleController::class, 'thermal'])->name('sales.thermal');

    // Payments (QR verification)
    Route::post('/payments/{payment}/verify', [PaymentController::class, 'verify'])->name('payments.verify')->middleware('throttle:payment');
    Route::post('/payments/{payment}/fail', [PaymentController::class, 'fail'])->name('payments.fail')->middleware('throttle:payment');

    // Customers
    Route::resource('customers', CustomerController::class);
    Route::get('/customers/{customer}/statement', [CustomerStatementController::class, 'show'])->name('customers.statement');
    Route::get('/customers/{customer}/statement/print', [CustomerStatementController::class, 'print'])->name('customers.statement.print');
    Route::get('/customers/{customer}/statement/csv', [CustomerStatementController::class, 'csv'])->name('customers.statement.csv')->middleware('throttle:30,1');

    // Udhar Khata (Customer Ledger)
    Route::prefix('udhar')->group(function () {
        Route::get('/', [UdharController::class, 'outstanding'])->name('udhar.outstanding');
        Route::get('/ageing', [UdharController::class, 'ageing'])->name('udhar.ageing');
        Route::get('/collect/{customer}', [UdharController::class, 'collectForm'])->name('udhar.collect');
        Route::post('/collect/{customer}', [UdharController::class, 'collect'])->name('udhar.collect.store')->middleware('throttle:collect');
        Route::post('/remind/{customer}', [UdharController::class, 'remind'])->name('udhar.remind')->middleware('throttle:remind');
        Route::post('/reminders/{customer}', [UdharController::class, 'sendWhatsAppReminder'])->name('udhar.reminders.send')->middleware('throttle:30,1');
    });

    // Expenses
    Route::resource('expenses', ExpenseController::class)->except(['show']);
    Route::resource('expense-categories', ExpenseCategoryController::class)->except(['show']);

    // Cash Sessions
    Route::prefix('cash')->name('cash.')->group(function () {
        Route::get('/', [CashSessionController::class, 'index'])->name('index');
        Route::post('/open', [CashSessionController::class, 'open'])->name('open');
        Route::get('/{cashSession}', [CashSessionController::class, 'show'])->name('show');
        Route::post('/{cashSession}/close', [CashSessionController::class, 'close'])->name('close');
    });

    // Reports
    Route::prefix('reports')->name('reports.')->group(function () {
        Route::get('/daily-summary', [ReportController::class, 'dailySummary'])->name('daily-summary');
        Route::get('/profit', [ReportController::class, 'profitSummary'])->name('profit');
        Route::get('/profit/export', [ReportController::class, 'exportCsv'])->name('profit.export');
        Route::get('/stock', [ReportController::class, 'stockValuation'])->name('stock');
    });
});

// Platform admin (audited, no impersonation)
Route::middleware(['auth', 'verified', 'platform.admin', 'platform.2fa'])->prefix('platform')->name('platform.')->group(function () {
    Route::get('/2fa/setup', [PlatformTwoFactorController::class, 'showSetup'])->name('2fa.setup');
    Route::post('/2fa/setup', [PlatformTwoFactorController::class, 'confirmSetup'])->name('2fa.setup.confirm')->middleware('throttle:platform-2fa');
    Route::get('/2fa/challenge', [PlatformTwoFactorController::class, 'showChallenge'])->name('2fa.challenge');
    Route::post('/2fa/challenge', [PlatformTwoFactorController::class, 'verifyChallenge'])->name('2fa.challenge.verify')->middleware('throttle:platform-2fa');
    Route::get('/2fa/recovery-codes', [PlatformTwoFactorController::class, 'showRecoveryCodes'])->name('2fa.recovery-codes');
    Route::post('/2fa/recovery-codes', [PlatformTwoFactorController::class, 'regenerateRecoveryCodes'])->name('2fa.recovery-codes.regenerate')->middleware('throttle:platform-2fa');

    Route::get('/shops', [PlatformShopController::class, 'index'])->name('shops.index');
    Route::get('/shops/{shop}', [PlatformShopController::class, 'show'])->name('shops.show')->middleware('throttle:60,1');
    Route::get('/shops/{shop}/suspend', [PlatformShopController::class, 'suspendForm'])->name('shops.suspend');
    Route::post('/shops/{shop}/suspend', [PlatformShopController::class, 'suspend'])->name('shops.suspend.store')->middleware('throttle:10,1');
    Route::post('/shops/{shop}/reactivate', [PlatformShopController::class, 'reactivate'])->name('shops.reactivate')->middleware('throttle:10,1');

    Route::get('/shops/{shop}/owner-reset', [PlatformShopController::class, 'ownerResetForm'])->name('shops.owner-reset');
    Route::post('/shops/{shop}/owner-reset', [PlatformShopController::class, 'ownerReset'])->name('shops.owner-reset.store')->middleware('throttle:5,1');
    Route::get('/shops/{shop}/owner-reset/result', [PlatformShopController::class, 'ownerResetResult'])->name('shops.owner-reset.result');

    Route::get('/audit', [PlatformAuditController::class, 'index'])->name('audit.index')->middleware('throttle:60,1');
});
