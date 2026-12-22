@php
    $sgHelpUrl = trim((string) theme_option('shugomall_help_url', ''));
    $sgHelpHref = $sgHelpUrl !== '' ? (filter_var($sgHelpUrl, FILTER_VALIDATE_URL) ? $sgHelpUrl : url($sgHelpUrl)) : '';
    $sgCurrencies = is_plugin_active('ecommerce') ? get_all_currencies() : collect();
    $sgShowCurrency = is_plugin_active('ecommerce') && Route::has('public.change-currency') && $sgCurrencies->count() > 1;
    $sgCurrentCurrency = $sgShowCurrency ? get_application_currency() : null;
    $sgSupportedLocales = is_plugin_active('language') ? \Botble\Language\Facades\Language::getSupportedLocales() : [];
    $sgShowLanguage = is_plugin_active('language') && is_array($sgSupportedLocales) && count($sgSupportedLocales) > 1;
    $sgShowTracking = Route::has('public.orders.tracking');
    $sgShowHelp = $sgHelpHref !== '';
@endphp

@if ($sgShowCurrency || $sgShowLanguage || $sgShowTracking || $sgShowHelp)
    <nav class="sg-utility-strip" aria-label="{{ __('Store utilities') }}">
        <ul class="sg-utility-strip__list">
            @if ($sgShowTracking)
                <li><a href="{{ route('public.orders.tracking') }}">{{ __('Track order') }}</a></li>
            @endif

            @if ($sgShowHelp)
                <li><a href="{{ $sgHelpHref }}">{{ __('Help') }}</a></li>
            @endif

            @if ($sgShowCurrency && $sgCurrentCurrency)
                <li>
                    <span class="sg-utility-strip__label">{{ __('Currency') }}:</span>
                    <span>{{ $sgCurrentCurrency->title }}</span>
                    @foreach ($sgCurrencies as $sgCurrency)
                        @if ($sgCurrency->id !== get_application_currency_id())
                            <a href="{{ route('public.change-currency', $sgCurrency->title) }}">{{ $sgCurrency->title }}</a>
                        @endif
                    @endforeach
                </li>
            @endif

            @if ($sgShowLanguage)
                <li>
                    <span class="sg-utility-strip__label">{{ __('Language') }}:</span>
                    @foreach ($sgSupportedLocales as $sgLocaleCode => $sgProperties)
                        @if ($sgLocaleCode != \Botble\Language\Facades\Language::getCurrentLocale())
                            <a href="{{ \Botble\Language\Facades\Language::getSwitcherUrl($sgLocaleCode, $sgProperties['lang_code']) }}">{{ $sgProperties['lang_name'] }}</a>
                        @endif
                    @endforeach
                </li>
            @endif
        </ul>
    </nav>
@endif
