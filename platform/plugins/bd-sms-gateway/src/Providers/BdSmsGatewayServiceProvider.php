<?php

namespace Ashikul\BdSmsGateway\Providers;

use Ashikul\BdSmsGateway\Http\Middleware\EnforceFrontendOtp;
use Ashikul\BdSmsGateway\Services\LicenseManager;
use Ashikul\BdSmsGateway\Services\InstallationHeartbeatService;
use Ashikul\BdSmsGateway\Services\RemoteCommandService;
use Ashikul\BdSmsGateway\Listeners\HandleCustomerRegistered;
use Ashikul\BdSmsGateway\Services\CustomerResolver;
use Ashikul\BdSmsGateway\Services\EcommerceNotificationService;
use Ashikul\BdSmsGateway\Services\GatewayRegistry;
use Ashikul\BdSmsGateway\Services\OtpService;
use Ashikul\BdSmsGateway\Services\PhoneNormalizer;
use Ashikul\BdSmsGateway\Services\RequestPhoneResolver;
use Ashikul\BdSmsGateway\Services\SettingsRepository;
use Ashikul\BdSmsGateway\Services\SmsManager;
use Ashikul\BdSmsGateway\Services\TemplateInstaller;
use Botble\Base\Supports\Helper;
use Botble\Base\Traits\LoadAndPublishDataTrait;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Routing\Events\RouteMatched;
use Illuminate\Contracts\Http\Kernel as HttpKernel;
use Illuminate\Support\Facades\Event;
use Botble\Base\Supports\ServiceProvider;
use Throwable;

class BdSmsGatewayServiceProvider extends ServiceProvider
{
    use LoadAndPublishDataTrait;

    public function register(): void
    {
        Helper::autoload(__DIR__ . '/../../helpers');

        $this->mergeConfigFrom(__DIR__ . '/../../config/bd-sms.php', 'bd-sms');
        $this->mergeConfigFrom(__DIR__ . '/../../config/license.php', 'bd-sms-license');

        $this->app->singleton(SettingsRepository::class);
        $this->app->singleton(LicenseManager::class);
        $this->app->singleton(InstallationHeartbeatService::class);
        $this->app->singleton(RemoteCommandService::class);
        $this->app->singleton(GatewayRegistry::class);
        $this->app->singleton(SmsManager::class);
        $this->app->singleton(OtpService::class);
        $this->app->singleton(CustomerResolver::class);
        $this->app->singleton(RequestPhoneResolver::class);
        $this->app->singleton(EcommerceNotificationService::class);
        $this->app->singleton(TemplateInstaller::class);
        $this->app->alias(SmsManager::class, 'bd-sms');
        $this->app->register(EventServiceProvider::class);
    }

    public function boot(): void
    {
        $this
            ->setNamespace('plugins/bd-sms-gateway')
            ->loadAndPublishConfigurations(['permissions'])
            ->loadMigrations()
            ->loadAndPublishTranslations()
            ->loadAndPublishViews()
            ->loadRoutes(['web', 'api']);

        Event::listen(RouteMatched::class, function (): void {
            $this->registerDashboardMenu();
        });

        // The public route group is assembled before the application "booted"
        // callbacks run. Register this filter immediately, otherwise the OTP
        // gate can be missing from registration and checkout routes.
        $this->registerPublicOtpMiddleware();
        $this->registerFrontendAssets();

        $this->app->booted(function (): void {
            $this->app->terminating(function (): void {
                $this->app->make(InstallationHeartbeatService::class)->sendIfDue();
            });
            $this->registerEcommerceHooks();

            try {
                $this->app->make(TemplateInstaller::class)->ensureDefaults();
            } catch (Throwable) {
            }
        });
    }

    private function registerDashboardMenu(): void
    {
        $menu = dashboard_menu();
        $menu->registerItem([
            'id' => 'cms-plugins-bd-sms',
            'priority' => 60,
            'parent_id' => null,
            'name' => 'plugins/bd-sms-gateway::bd-sms.menu.root',
            'icon' => 'ti ti-message-2',
            'url' => route('bd-sms.index'),
            'permissions' => ['bd-sms.index'],
        ]);

        $items = [
            ['id' => 'cms-plugins-bd-sms-overview', 'priority' => 1, 'name' => 'plugins/bd-sms-gateway::bd-sms.menu.overview', 'route' => 'bd-sms.index', 'permission' => 'bd-sms.index'],
            ['id' => 'cms-plugins-bd-sms-logs', 'priority' => 2, 'name' => 'plugins/bd-sms-gateway::bd-sms.menu.logs', 'route' => 'bd-sms.logs.index', 'permission' => 'bd-sms.logs.index'],
            ['id' => 'cms-plugins-bd-sms-templates', 'priority' => 3, 'name' => 'plugins/bd-sms-gateway::bd-sms.menu.templates', 'route' => 'bd-sms.templates.index', 'permission' => 'bd-sms.templates.index'],
            ['id' => 'cms-plugins-bd-sms-otp', 'priority' => 4, 'name' => 'plugins/bd-sms-gateway::bd-sms.menu.otp', 'route' => 'bd-sms.otps.index', 'permission' => 'bd-sms.otps.index'],
            ['id' => 'cms-plugins-bd-sms-gateways', 'priority' => 5, 'name' => 'plugins/bd-sms-gateway::bd-sms.menu.gateways', 'route' => 'bd-sms.gateways.index', 'permission' => 'bd-sms.gateways.index'],
            ['id' => 'cms-plugins-bd-sms-admin', 'priority' => 6, 'name' => 'Admin SMS', 'route' => 'bd-sms.admin-notifications', 'permission' => 'bd-sms.settings'],
            ['id' => 'cms-plugins-bd-sms-settings', 'priority' => 7, 'name' => 'plugins/bd-sms-gateway::bd-sms.menu.settings', 'route' => 'bd-sms.settings', 'permission' => 'bd-sms.settings'],
            ['id' => 'cms-plugins-bd-sms-activation', 'priority' => 8, 'name' => 'License', 'route' => 'bd-sms.activation.index', 'permission' => 'bd-sms.settings'],
        ];

        foreach ($items as $item) {
            $menu->registerItem([
                'id' => $item['id'],
                'priority' => $item['priority'],
                'parent_id' => 'cms-plugins-bd-sms',
                'name' => $item['name'],
                'icon' => null,
                'url' => route($item['route']),
                'permissions' => [$item['permission']],
            ]);
        }
    }

    private function registerPublicOtpMiddleware(): void
    {
        // Botble assembles some theme routes before plugin providers finish booting.
        // Adding the middleware only to the `web` group can therefore miss already
        // compiled Login/Register routes. Register it on the HTTP kernel itself so
        // every storefront response passes through the narrow auth-page guard.
        // EnforceFrontendOtp only mutates GET /login and GET /register while OTP-only
        // mode is enabled; all other pages are returned untouched.
        $kernel = $this->app->make(HttpKernel::class);

        if (method_exists($kernel, 'pushMiddleware')) {
            $kernel->pushMiddleware(EnforceFrontendOtp::class);
        } else {
            $this->app->make('router')->pushMiddlewareToGroup('web', EnforceFrontendOtp::class);
        }
    }

    private function registerFrontendAssets(): void
    {
        if (! defined('THEME_FRONT_FOOTER')) {
            return;
        }

        add_filter(THEME_FRONT_FOOTER, function (?string $html): string {
            static $rendered = false;

            if ($rendered) {
                return (string) $html;
            }

            $settings = $this->app->make(SettingsRepository::class);

            if (! $settings->bool('otp_enabled', true)) {
                return (string) $html;
            }

            $rendered = true;

            return (string) $html . view('plugins/bd-sms-gateway::frontend.bootstrap-v206', [
                'config' => [
                    'phoneAuth' => false,
                    'authMode' => 'standard',
                    'registration' => $settings->bool('registration_otp'),
                    'login' => $settings->bool('login_otp'),
                    'passwordReset' => $settings->bool('password_reset_otp'),
                    'checkout' => $settings->bool('checkout_otp'),
                    'codeLength' => (int) $settings->get('otp_length', 6),
                    'resendCooldown' => (int) $settings->get('otp_resend_cooldown', 60),
                    'requestUrl' => route('bd-sms.frontend.otp.request'),
                    'verifyUrl' => route('bd-sms.frontend.otp.verify'),
                    'loginUrl' => route('bd-sms.frontend.otp.login'),
                    'completePhoneAuthUrl' => route('bd-sms.frontend.otp.complete-phone-auth'),
                    'trackingResolveUrl' => route('bd-sms.frontend.tracking.resolve-identity'),
                    'resetUrl' => route('bd-sms.frontend.otp.reset-password'),
                    'checkoutMinimum' => (float) $settings->get('checkout_min_total', 0),
                ],
            ])->render();
        }, 99, 1);
    }

    private function registerEcommerceHooks(): void
    {
        if (! class_exists('Botble\\Ecommerce\\Models\\Order')) {
            return;
        }

        $orderClass = 'Botble\\Ecommerce\\Models\\Order';

        $orderClass::updated(function (Model $order): void {
            $notifications = $this->app->make(EcommerceNotificationService::class);
            $notifications->orderStatusChanged($order);

            // Botble may create an incomplete order as soon as checkout opens.
            // Send the new-order SMS only when checkout later marks that order
            // as finished/placed.
            foreach (['is_finished', 'is_completed', 'completed_at', 'finished_at'] as $field) {
                if ($order->wasChanged($field) && $order->getAttribute($field)) {
                    $notifications->orderCreated($order, true);
                    break;
                }
            }
        });

        // Do not send from the model "created" event or
        // ecommerce_create_order_from_data hook. Botble can fire those while a
        // visitor is merely waiting on checkout, before Place order is clicked.
        // OrderPlacedEvent (registered in EventServiceProvider) is the primary
        // authoritative trigger; the finalized-field observer above is the
        // compatibility fallback.

        // Registration fallback for themes/controllers that create the
        // ecommerce customer directly without dispatching Registered.
        if (class_exists('Botble\Ecommerce\Models\Customer')) {
            $customerClass = 'Botble\Ecommerce\Models\Customer';
            $customerClass::created(function (Model $customer): void {
                $this->app->make(HandleCustomerRegistered::class)->finalize($customer);
            });
        }

        // Domain events are the primary integrations. These model observers
        // cover custom admin/theme flows that update payment/shipping models
        // without dispatching the standard Botble events.
        if (class_exists('Botble\Payment\Models\Payment')) {
            $paymentClass = 'Botble\Payment\Models\Payment';
            $paymentClass::updated(function (Model $payment): void {
                if (! $payment->wasChanged('status')) {
                    return;
                }

                $status = $this->enumValue($payment->getAttribute('status'));

                if (! in_array(strtolower($status), ['approved', 'completed', 'complete', 'paid'], true)) {
                    return;
                }

                try {
                    $order = data_get($payment, 'order');

                    if (! $order instanceof Model && data_get($payment, 'order_id')) {
                        $order = $orderClass::query()->find(data_get($payment, 'order_id'));
                    }

                    if ($order instanceof Model) {
                        $this->app->make(EcommerceNotificationService::class)->paymentConfirmed($order);
                    }
                } catch (Throwable) {
                }
            });
        }

        if (class_exists('Botble\Ecommerce\Models\Shipment')) {
            $shipmentClass = 'Botble\Ecommerce\Models\Shipment';
            $shipmentClass::updated(function (Model $shipment): void {
                if (! $shipment->wasChanged('status')) {
                    return;
                }

                try {
                    $order = data_get($shipment, 'order');

                    if (! $order instanceof Model && data_get($shipment, 'order_id')) {
                        $order = $orderClass::query()->find(data_get($shipment, 'order_id'));
                    }

                    if ($order instanceof Model) {
                        $this->app->make(EcommerceNotificationService::class)->shippingStatusChanged($order, $shipment);
                    }
                } catch (Throwable) {
                }
            });
        }
    }

    private function enumValue(mixed $value): string
    {
        if (is_object($value)) {
            if (method_exists($value, 'getValue')) {
                return (string) $value->getValue();
            }

            if (property_exists($value, 'value')) {
                return (string) $value->value;
            }

            if (method_exists($value, '__toString')) {
                return (string) $value;
            }
        }

        return is_scalar($value) ? (string) $value : '';
    }
}
