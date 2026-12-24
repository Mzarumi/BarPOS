<?php

use App\Http\Controllers\AnalyticsExportController;
use App\Http\Controllers\AuthController;
use App\Http\Controllers\CompanySwitchController;
use App\Http\Controllers\PosReceiptController;
use App\Livewire\Accounting\ChartOfAccounts;
use App\Livewire\Accounting\ExpenseVouchers;
use App\Livewire\Accounting\FinancialStatements;
use App\Livewire\Accounting\GeneralJournal;
use App\Livewire\Accounting\GlEntriesViewer;
use App\Livewire\Accounting\PostingSetupManager;
use App\Livewire\Company\CompanyManager;
use App\Livewire\Core\FeatureManager;
use App\Livewire\Dashboard\ExecutiveOverview;
use App\Livewire\Inventory\ItemLedgerViewer;
use App\Livewire\Inventory\RecipeManager;
use App\Livewire\Pos\PosTerminal;
use App\Livewire\Pos\SalesHistory;
use App\Livewire\Pos\ShiftManager;
use App\Livewire\Pos\TableManager;
use App\Livewire\Purchasing\PurchasingManager;
use App\Livewire\Reporting\AskYourBusiness;
use App\Livewire\Reporting\PowerBiStudio;
use App\Livewire\Security\RoleManager;
use App\Livewire\Security\UserRoleManager;
use Illuminate\Support\Facades\Route;

Route::get('/manifest.webmanifest', function () {
    return response()->file(public_path('manifest.webmanifest'), [
        'Content-Type' => 'application/manifest+json; charset=utf-8',
        'Cache-Control' => 'public, max-age=3600',
    ]);
})->name('pwa.manifest');

Route::get('/login', [AuthController::class, 'showLogin'])->name('login');
Route::post('/login', [AuthController::class, 'login'])->name('login.attempt');
Route::post('/logout', [AuthController::class, 'logout'])->name('logout');

Route::middleware('guest')->group(function (): void {
    Route::get('/forgot-password', [AuthController::class, 'showForgotPassword'])->name('password.request');
    Route::post('/forgot-password', [AuthController::class, 'sendResetLink'])
        ->middleware('throttle:5,1')
        ->name('password.email');
    Route::get('/reset-password/{token}', [AuthController::class, 'showResetPassword'])->name('password.reset');
    Route::post('/reset-password', [AuthController::class, 'resetPassword'])
        ->middleware('throttle:5,1')
        ->name('password.update');
});

Route::middleware(['auth', 'company'])->group(function (): void {
    Route::get('/', ExecutiveOverview::class)->name('dashboard');
    Route::post('/company/switch/{company}', CompanySwitchController::class)->name('company.switch');
    Route::post('/account/password', [AuthController::class, 'updatePassword'])->name('account.password.update');

    Route::get('/companies', CompanyManager::class)
        ->middleware('perm:company.list')
        ->name('companies.index');

    Route::get('/features', FeatureManager::class)
        ->middleware('perm:core.features.manage')
        ->name('features.index');

    Route::get('/security/roles', RoleManager::class)
        ->middleware('perm:security.roles.view')
        ->name('security.roles');

    Route::get('/security/users', UserRoleManager::class)
        ->middleware('perm:security.users.view')
        ->name('security.users');

    Route::get('/accounting/coa', ChartOfAccounts::class)
        ->middleware('perm:accounting.coa.view')
        ->name('accounting.coa');

    Route::get('/accounting/posting-setup', PostingSetupManager::class)
        ->middleware('perm:accounting.posting_groups.view')
        ->name('accounting.posting-setup');

    Route::get('/accounting/journals', GeneralJournal::class)
        ->middleware('perm:accounting.gl.journals.view')
        ->name('accounting.journals');

    Route::get('/accounting/gl-entries', GlEntriesViewer::class)
        ->middleware('perm:accounting.gl.entries.view')
        ->name('accounting.gl-entries');

    Route::get('/accounting/statements', FinancialStatements::class)
        ->middleware('perm:accounting.reports.trial_balance')
        ->name('accounting.statements');

    Route::get('/accounting/expenses', ExpenseVouchers::class)
        ->middleware('perm:accounting.expenses.view')
        ->name('accounting.expenses');

    Route::get('/inventory/ledger', ItemLedgerViewer::class)
        ->middleware('perm:inventory.items.view')
        ->name('inventory.ledger');

    Route::get('/inventory/recipes', RecipeManager::class)
        ->middleware('perm:inventory.recipes.view')
        ->name('inventory.recipes');

    Route::get('/pos', PosTerminal::class)
        ->middleware('perm:pos.terminal.access')
        ->name('pos.terminal');

    Route::get('/pos/receipt/{sale}', PosReceiptController::class)
        ->middleware('perm:pos.terminal.access')
        ->name('pos.receipt');

    Route::get('/pos/shifts', ShiftManager::class)
        ->middleware('perm:pos.shifts.open')
        ->name('pos.shifts');

    Route::get('/pos/tables', TableManager::class)
        ->middleware('perm:pos.tables.manage')
        ->name('pos.tables');

    Route::get('/pos/sales', SalesHistory::class)
        ->middleware('perm:pos.terminal.access')
        ->name('pos.sales');

    Route::get('/purchasing', PurchasingManager::class)
        ->middleware('perm:purchasing.vendors.view')
        ->name('purchasing.index');

    Route::get('/analytics', PowerBiStudio::class)
        ->middleware('perm:reporting.dashboard.view')
        ->name('reporting.analytics');

    Route::get('/analytics/qa', AskYourBusiness::class)
        ->middleware('perm:reporting.qa.ask')
        ->name('reporting.qa');

    Route::get('/analytics/export/sales.csv', [AnalyticsExportController::class, 'salesCsv'])
        ->middleware('perm:reporting.export')
        ->name('reporting.export.sales');
});
