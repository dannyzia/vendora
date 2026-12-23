<?php

namespace App\Providers;

use App\Listeners\RecordVendorPolicyAcceptance;
use App\Models\PolicyAcceptance;
use Botble\Base\Facades\Html;
use Botble\Base\Forms\FieldOptions\CheckboxFieldOption;
use Botble\Base\Forms\Fields\OnOffCheckboxField;
use Botble\Ecommerce\Forms\Fronts\Auth\RegisterForm;
use Botble\Marketplace\Events\NewVendorRegistered;
use Botble\Marketplace\Facades\MarketplaceHelper;
use Botble\Marketplace\Forms\Fronts\BecomeVendorForm;
use Botble\Marketplace\Http\Requests\Fronts\BecomeVendorRequest;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        //
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        if (class_exists(NewVendorRegistered::class)) {
            Event::listen(NewVendorRegistered::class, RecordVendorPolicyAcceptance::class);
        }

        RateLimiter::for('sg-cart', function (Request $request): Limit {
            $customerId = $request->user('customer')?->getAuthIdentifier();

            if ($customerId !== null) {
                return Limit::perMinute(60)->by('customer:'.$customerId);
            }

            $sessionId = $request->hasSession() ? $request->session()->getId() : 'guest';

            return Limit::perMinute(60)->by('session:'.$sessionId);
        });

        if (function_exists('add_filter')) {
            add_filter('core_request_rules', function (array $rules, mixed $request = null): array {
                if ($request instanceof BecomeVendorRequest) {
                    $customerId = auth('customer')->id();
                    $alreadyAccepted = $customerId !== null
                        && PolicyAcceptance::hasAccepted((int) $customerId, PolicyAcceptance::CURRENT_VERSION);

                    if ($request->isMethod('PUT') && $alreadyAccepted) {
                        return $rules;
                    }

                    $rules['accept_returns_policy'] = ['required', 'accepted'];
                }

                return $rules;
            }, 120, 2);

            add_filter('ecommerce_customer_registration_form_validation_rules', function (array $rules): array {
                if (
                    is_plugin_active('marketplace')
                    && MarketplaceHelper::isVendorRegistrationEnabled()
                    && MarketplaceHelper::getSetting('show_vendor_registration_form_at_registration_page', true)
                ) {
                    $rules['accept_returns_policy'] = ['nullable', 'accepted_if:is_vendor,1'];
                }

                return $rules;
            }, 120);
        }

        $this->app->booted(function (): void {
            if (is_plugin_active('marketplace') && class_exists(BecomeVendorForm::class)) {
                BecomeVendorForm::extend(function (BecomeVendorForm $form): void {
                    if (
                        auth('customer')->check()
                        && PolicyAcceptance::hasAccepted((int) auth('customer')->id(), PolicyAcceptance::CURRENT_VERSION)
                    ) {
                        return;
                    }

                    if (array_key_exists('agree_terms_and_policy', $form->getFields())) {
                        $form->addAfter(
                            'agree_terms_and_policy',
                            'accept_returns_policy',
                            OnOffCheckboxField::class,
                            $this->returnsPolicyCheckboxOption()
                        );
                    } else {
                        $form->addBefore(
                            'submit',
                            'accept_returns_policy',
                            OnOffCheckboxField::class,
                            $this->returnsPolicyCheckboxOption()
                        );
                    }
                });
            }

            if (
                is_plugin_active('marketplace')
                && class_exists(RegisterForm::class)
                && MarketplaceHelper::isVendorRegistrationEnabled()
                && MarketplaceHelper::getSetting('show_vendor_registration_form_at_registration_page', true)
            ) {
                RegisterForm::extend(function (RegisterForm $form): void {
                    if (! array_key_exists('closeVendorWrapper', $form->getFields())) {
                        return;
                    }

                    $form->addBefore(
                        'closeVendorWrapper',
                        'accept_returns_policy',
                        OnOffCheckboxField::class,
                        $this->returnsPolicyCheckboxOption()
                    );
                }, 50);
            }

            $mutatingCartRoutes = [
                'public.cart.add-by-url',
                'public.cart.add-to-cart',
                'public.cart.update',
                'public.cart.remove',
                'public.cart.destroy',
            ];

            $routes = Route::getRoutes();
            $routes->refreshNameLookups();

            foreach ($mutatingCartRoutes as $routeName) {
                $route = $routes->getByName($routeName);

                if ($route !== null && ! in_array('throttle:sg-cart', $route->middleware(), true)) {
                    $route->middleware('throttle:sg-cart');
                }
            }
        });
    }

    /**
     * Build the returns policy acceptance checkbox field option.
     */
    private function returnsPolicyCheckboxOption(): CheckboxFieldOption
    {
        $url = function_exists('theme_option')
            ? trim((string) theme_option('shugomall_returns_policy_url', '/returns-and-refunds-policy'))
            : '/returns-and-refunds-policy';

        if ($url === '') {
            $url = '/returns-and-refunds-policy';
        }

        $link = Html::link(
            $url,
            __('Shugomall Returns & Refunds Policy'),
            attributes: [
                'target' => '_blank',
                'rel' => 'noopener noreferrer',
                'class' => 'text-decoration-underline',
            ]
        );

        return CheckboxFieldOption::make()->label(
            sprintf(
                'I have read and understood the %s. I understand that Shugomall is a marketplace that only facilitates sales, and that I, as the vendor, am entirely responsible for returns, replacements, warranty claims and refunds on the products I sell. I agree to follow this policy and to publish and honour my own return and refund terms.',
                $link
            )
        );
    }
}
