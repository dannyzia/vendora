@php
    $sgOptionUrl = static function (string $option, string $default = ''): string {
        $value = trim((string) theme_option($option, $default));

        if ($value === '') {
            return '';
        }

        return filter_var($value, FILTER_VALIDATE_URL) ? $value : url($value);
    };

    $sgSiteTitle = \Botble\Theme\Facades\Theme::getSiteTitle() ?: config('app.name');
    $sgAboutUrl = $sgOptionUrl('shugomall_about_url');
    $sgCareersUrl = $sgOptionUrl('shugomall_careers_url');
    $sgContactUrl = Route::has('public.contact') ? route('public.contact') : '';
    $sgAllProductsUrl = Route::has('public.products') ? route('public.products') : '';
    $sgDealsUrl = Route::has('public.products') ? route('public.products', ['discounted_only' => 1]) : '';
    $sgNewArrivalsUrl = Route::has('public.products') ? route('public.products', ['sort-by' => 'date_desc']) : '';
    $sgStoresUrl = Route::has('public.stores')
        ? route('public.stores')
        : (Route::has('public.marketplace.stores') ? route('public.marketplace.stores') : '');
    $sgSellUrl = Route::has('marketplace.vendor.become-vendor')
        ? route('marketplace.vendor.become-vendor')
        : (Route::has('customer.register') ? route('customer.register') : '');
    $sgVendorGuideUrl = $sgOptionUrl('shugomall_vendor_guide_url');
    $sgVendorLoginUrl = is_plugin_active('marketplace') && Route::has('marketplace.vendor.dashboard')
        ? url('vendor')
        : '';
    $sgReturnsUrl = $sgOptionUrl('shugomall_returns_policy_url', '/returns-and-refunds-policy');
    $sgPrivacyUrl = $sgOptionUrl('shugomall_privacy_url');
    $sgTermsUrl = $sgOptionUrl('shugomall_terms_url');
    $sgFaqUrl = $sgOptionUrl('shugomall_faq_url');

    $sgPaymentLabels = [];
    if (is_plugin_active('payment')) {
        $sgPaymentNames = array_values(array_unique(array_merge(
            [\Botble\Payment\Enums\PaymentMethodEnum::COD, \Botble\Payment\Enums\PaymentMethodEnum::BANK_TRANSFER],
            array_keys(\Botble\Payment\Facades\PaymentMethods::methods())
        )));

        foreach ($sgPaymentNames as $sgPaymentName) {
            if ((int) get_payment_setting('status', $sgPaymentName) === 1) {
                $sgPaymentLabels[] = strtoupper(str_replace('_', ' ', (string) $sgPaymentName));
            }
        }
    }
@endphp

<footer class="sg-footer">
    <div class="sg-container">
        <div class="sg-footer__columns">
            <section class="sg-footer__column" aria-labelledby="sg-footer-shugomall">
                <h2 class="sg-footer__heading" id="sg-footer-shugomall">{{ __('ShugoMall') }}</h2>
                <ul class="sg-footer__list">
                    @if ($sgAboutUrl !== '')
                        <li><a href="{{ $sgAboutUrl }}">{{ __('About') }}</a></li>
                    @endif
                    @if ($sgCareersUrl !== '')
                        <li><a href="{{ $sgCareersUrl }}">{{ __('Careers') }}</a></li>
                    @endif
                    @if ($sgContactUrl !== '')
                        <li><a href="{{ $sgContactUrl }}">{{ __('Contact') }}</a></li>
                    @endif
                </ul>
            </section>

            <section class="sg-footer__column" aria-labelledby="sg-footer-shop">
                <h2 class="sg-footer__heading" id="sg-footer-shop">{{ __('Shop') }}</h2>
                <ul class="sg-footer__list">
                    @if ($sgAllProductsUrl !== '')
                        <li><a href="{{ $sgAllProductsUrl }}">{{ __('All products') }}</a></li>
                    @endif
                    @if ($sgDealsUrl !== '')
                        <li><a href="{{ $sgDealsUrl }}">{{ __('Deals') }}</a></li>
                    @endif
                    @if ($sgNewArrivalsUrl !== '')
                        <li><a href="{{ $sgNewArrivalsUrl }}">{{ __('New arrivals') }}</a></li>
                    @endif
                    @if ($sgStoresUrl !== '')
                        <li><a href="{{ $sgStoresUrl }}">{{ __('Stores') }}</a></li>
                    @endif
                </ul>
            </section>

            <section class="sg-footer__column" aria-labelledby="sg-footer-sell">
                <h2 class="sg-footer__heading" id="sg-footer-sell">{{ __('Sell') }}</h2>
                <ul class="sg-footer__list">
                    @if ($sgSellUrl !== '')
                        <li><a href="{{ $sgSellUrl }}">{{ theme_option('sell_on_site_text', __('Sell on ShugoMall')) }}</a></li>
                    @endif
                    @if ($sgVendorGuideUrl !== '')
                        <li><a href="{{ $sgVendorGuideUrl }}">{{ __('Vendor guidelines') }}</a></li>
                    @endif
                    @if ($sgVendorLoginUrl !== '')
                        <li><a href="{{ $sgVendorLoginUrl }}">{{ __('Vendor login') }}</a></li>
                    @endif
                </ul>
            </section>

            <section class="sg-footer__column" aria-labelledby="sg-footer-help">
                <h2 class="sg-footer__heading" id="sg-footer-help">{{ __('Help') }}</h2>
                <ul class="sg-footer__list">
                    @if ($sgReturnsUrl !== '')
                        <li><a href="{{ $sgReturnsUrl }}">{{ __('Returns and refunds policy') }}</a></li>
                    @endif
                    @if ($sgPrivacyUrl !== '')
                        <li><a href="{{ $sgPrivacyUrl }}">{{ __('Privacy') }}</a></li>
                    @endif
                    @if ($sgTermsUrl !== '')
                        <li><a href="{{ $sgTermsUrl }}">{{ __('Terms') }}</a></li>
                    @endif
                    @if ($sgFaqUrl !== '')
                        <li><a href="{{ $sgFaqUrl }}">{{ __('FAQ') }}</a></li>
                    @endif
                </ul>
            </section>
        </div>

        <div class="sg-footer__base">
            <p class="sg-footer__copyright">&copy; {{ date('Y') }} {{ $sgSiteTitle }}</p>
            <p class="sg-footer__build">VND {{ get_cms_version() }}</p>
            @if (count($sgPaymentLabels) > 0)
                <ul class="sg-footer__payments" role="list" aria-label="{{ __('Payment methods') }}">
                    @foreach ($sgPaymentLabels as $sgPaymentLabel)
                        <li class="sg-pill sg-pill--neutral">{{ $sgPaymentLabel }}</li>
                    @endforeach
                </ul>
            @endif
        </div>
    </div>
</footer>
