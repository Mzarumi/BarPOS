<?php

declare(strict_types=1);

namespace App\Modules\Core\Providers;

use App\Modules\Accounting\AccountingModule;
use App\Modules\Accounting\Services\DimensionSetService;
use App\Modules\Accounting\Services\FinancialReportService;
use App\Modules\Accounting\Services\GlPostingService;
use App\Modules\Accounting\Services\PostingGroupResolver;
use App\Modules\Company\CompanyModule;
use App\Modules\Company\Services\CompanyContext;
use App\Modules\Company\Services\CompanyCopyService;
use App\Modules\Core\CoreModule;
use App\Modules\Core\Services\AuditService;
use App\Modules\Core\Services\FeatureService;
use App\Modules\Core\Services\ModuleRegistry;
use App\Modules\Core\Services\NoSeriesService;
use App\Modules\Integrations\IntegrationsModule;
use App\Modules\Inventory\InventoryModule;
use App\Modules\Inventory\Services\ItemPostingService;
use App\Modules\Payments\Drivers\CardPaymentDriver;
use App\Modules\Payments\Drivers\CashPaymentDriver;
use App\Modules\Payments\Drivers\CreditTabPaymentDriver;
use App\Modules\Payments\Drivers\DarajaMpesaPaymentDriver;
use App\Modules\Payments\Drivers\ManualMpesaPaymentDriver;
use App\Modules\Payments\PaymentsModule;
use App\Modules\Payments\Services\PaymentDriverRegistry;
use App\Modules\Pos\PosModule;
use App\Modules\Pos\Services\PosCheckoutService;
use App\Modules\Pos\Services\ShiftService;
use App\Modules\Purchasing\PurchasingModule;
use App\Modules\Purchasing\Services\PurchasingService;
use App\Modules\Reporting\ReportingModule;
use App\Modules\Reporting\Services\AnalyticsService;
use App\Modules\Reporting\Services\BusinessQaService;
use App\Modules\Security\SecurityModule;
use App\Modules\Security\Services\PermissionResolver;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\ServiceProvider;

class ModularPlatformServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->singleton(CompanyContext::class);
        $this->app->singleton(ModuleRegistry::class, function (): ModuleRegistry {
            $registry = new ModuleRegistry;
            $registry->register(new CoreModule);
            $registry->register(new CompanyModule);
            $registry->register(new SecurityModule);
            $registry->register(new AccountingModule);
            $registry->register(new InventoryModule);
            $registry->register(new PosModule);
            $registry->register(new PurchasingModule);
            $registry->register(new PaymentsModule);
            $registry->register(new ReportingModule);
            $registry->register(new IntegrationsModule);

            return $registry;
        });

        $this->app->singleton(PermissionResolver::class);
        $this->app->singleton(FeatureService::class);
        $this->app->singleton(NoSeriesService::class);
        $this->app->singleton(AuditService::class);
        $this->app->singleton(DimensionSetService::class);
        $this->app->singleton(PostingGroupResolver::class);
        $this->app->singleton(GlPostingService::class);
        $this->app->singleton(ItemPostingService::class);
        $this->app->singleton(FinancialReportService::class);
        $this->app->singleton(CompanyCopyService::class);

        $this->app->singleton(PaymentDriverRegistry::class, function ($app): PaymentDriverRegistry {
            $registry = new PaymentDriverRegistry;
            $features = $app->make(FeatureService::class);
            $registry->register(new CashPaymentDriver);
            $registry->register(new ManualMpesaPaymentDriver);
            $registry->register(new DarajaMpesaPaymentDriver($features));
            $registry->register(new CardPaymentDriver);
            $registry->register(new CreditTabPaymentDriver($features));

            return $registry;
        });

        $this->app->singleton(ShiftService::class);
        $this->app->singleton(PosCheckoutService::class);
        $this->app->singleton(PurchasingService::class);
        $this->app->singleton(AnalyticsService::class);
        $this->app->singleton(BusinessQaService::class);
    }

    public function boot(): void
    {
        Gate::before(function ($user, string $ability): ?bool {
            $company = $this->app->make(CompanyContext::class)->current();
            if (! $company || ! $user) {
                return null;
            }

            if (str_contains($ability, '.')) {
                return $this->app->make(PermissionResolver::class)->can($user, $company, $ability);
            }

            return null;
        });

        Blade::if('perm', function (string $permissionCode): bool {
            $user = auth()->user();
            $company = app(CompanyContext::class)->current();
            if (! $user || ! $company) {
                return false;
            }

            return app(PermissionResolver::class)->can($user, $company, $permissionCode);
        });

        Blade::if('feature', function (string $featureKey): bool {
            $company = app(CompanyContext::class)->current();
            if (! $company) {
                return false;
            }

            return app(FeatureService::class)->isEnabled($company, $featureKey);
        });
    }
}
