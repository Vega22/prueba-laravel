<?php

namespace App\Providers;

use Illuminate\Support\ServiceProvider;
use Illuminate\Support\Facades\Route;
use App\Models\PaymentProvider;
use App\Models\Transaction;
use App\Services\PaymentGateways\PaymentGatewayInterface;
use App\Services\PaymentGateways\PaymentGatewayFactory;
use App\Services\PaymentGateways\EasyMoneyGateway;
use App\Services\PaymentGateways\SuperWalletzGateway;
use App\Enum\PaymentGateway;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        // Register payment gateway services
        $this->app->bind(EasyMoneyGateway::class, function ($app) {
            return new EasyMoneyGateway();
        });

        $this->app->bind(SuperWalletzGateway::class, function ($app) {
            return new SuperWalletzGateway();
        });

        // Register factory
        $this->app->singleton(PaymentGatewayFactory::class, function ($app) {
            return new PaymentGatewayFactory();
        });

        // Register gateway resolver
        $this->app->bind('payment.gateway.resolver', function ($app) {
            return function (PaymentGateway $gateway): PaymentGatewayInterface {
                return PaymentGatewayFactory::create($gateway);
            };
        });

        // Register business services
        $this->app->singleton(\App\Services\TransactionService::class);
        $this->app->singleton(\App\Services\PaymentService::class);
        $this->app->singleton(\App\Services\WebhookService::class);
        $this->app->singleton(\App\Services\JobDispatcherService::class);
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        //
    }
}
