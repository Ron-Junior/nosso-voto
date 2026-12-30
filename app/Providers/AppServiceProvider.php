<?php

namespace App\Providers;

use App\Services\InviteTokenAccessResolver;
use App\Services\Payments\AsaasSubscriptionGateway;
use App\Services\Payments\MercadoPagoPaymentGateway;
use App\Services\Payments\PaymentGatewayInterface;
use App\Services\Payments\SimulatedPaymentGateway;
use App\Services\Payments\SimulatedSubscriptionGateway;
use App\Services\Payments\VendorBillingGatewayInterface;
use App\Services\Payments\VendorSubscriptionGatewayInterface;
use App\Services\VendorFeeExemptionService;
use App\Services\VendorHighlightService;
use App\Services\VendorSubscriptionService;
use App\Services\VendorVerificationService;
use App\Services\WeddingChecklistService;
use App\Support\RequestTiming;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        $this->app->scoped(RequestTiming::class);
        $this->app->scoped(InviteTokenAccessResolver::class);
        $this->app->scoped(VendorFeeExemptionService::class);
        $this->app->scoped(VendorHighlightService::class);
        $this->app->scoped(VendorSubscriptionService::class);
        $this->app->scoped(VendorVerificationService::class);
        $this->app->scoped(WeddingChecklistService::class);

        $this->app->scoped(VendorSubscriptionGatewayInterface::class, function ($app): VendorSubscriptionGatewayInterface {
            return config('services.payments.vendor_billing_driver') === 'asaas'
                ? $app->make(AsaasSubscriptionGateway::class)
                : $app->make(SimulatedSubscriptionGateway::class);
        });

        $this->app->scoped(PaymentGatewayInterface::class, function ($app): PaymentGatewayInterface {
            return config('services.payments.driver') === 'mercadopago'
                ? $app->make(MercadoPagoPaymentGateway::class)
                : $app->make(SimulatedPaymentGateway::class);
        });

        $this->app->scoped(VendorBillingGatewayInterface::class, function ($app): VendorBillingGatewayInterface {
            return config('services.payments.vendor_billing_driver') === 'mercadopago'
                ? $app->make(MercadoPagoPaymentGateway::class)
                : $app->make(SimulatedPaymentGateway::class);
        });
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        DB::listen(function (QueryExecuted $query): void {
            app(RequestTiming::class)->recordQuery($query->time);
        });
    }
}
