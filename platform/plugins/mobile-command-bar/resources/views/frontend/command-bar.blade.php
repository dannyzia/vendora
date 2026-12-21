@php
    use Botble\MobileCommandBar\Supports\MobileCommandBarHelper;

    $columns = [];
    if (! empty($s['enable_home'])) { $columns[] = '48px'; }
    if (! empty($s['enable_menu'])) { $columns[] = '48px'; }
    $columns[] = 'minmax(0,1fr)';
    if (! empty($s['enable_profile'])) { $columns[] = '48px'; }
    if (! empty($s['enable_cart'])) { $columns[] = '48px'; }

    $shadow = ! empty($s['enable_shadow']) ? $s['shadow_value'] : 'none';
    $supportSelectors = array_values(array_filter(array_map('trim', preg_split('/\r\n|\r|\n/', (string) $s['support_selectors']))));

    /**
     * frontend.js ships this exact default selector list built in, so
     * an unmodified install (the common case) doesn't need to repeat
     * ~500 bytes of it into every page's HTML - only a site that has
     * actually customized the list pays for sending it.
     */
    $defaultSupportSelectors = array_values(array_filter(array_map('trim', preg_split(
        '/\r\n|\r|\n/',
        (string) MobileCommandBarHelper::defaults()['support_selectors']
    ))));
    $supportSelectorsForJs = ($supportSelectors === $defaultSupportSelectors) ? null : $supportSelectors;

    /**
     * frontend.css already ships every one of these as a :root default,
     * so a site running with unmodified settings needs none of this
     * repeated on every single page load. Only the values a site
     * actually changed are written into the inline block below - this
     * is the main source of the "very light HTML source" requested,
     * since the vast majority of installs only touch a handful of
     * these (usually just the accent color and offsets).
     */
    $cssVarDefaults = [
        'mcb-z' => '999999',
        'mcb-side' => '10px',
        'mcb-bottom' => '10px',
        'mcb-height' => '70px',
        'mcb-radius' => '24px',
        'mcb-item-radius' => '18px',
        'mcb-icon' => '29px',
        'mcb-blur' => '20px',
        'mcb-body-padding' => '102px',
        'mcb-accent' => '#ff6a00',
        'mcb-accent-dark' => '#e95700',
        'mcb-bg' => 'rgba(255,255,255,0.94)',
        'mcb-bg-dark' => 'rgba(24,24,27,0.95)',
        'mcb-text' => '#171717',
        'mcb-text-dark' => '#ffffff',
        'mcb-muted' => '#777777',
        'mcb-muted-dark' => '#a9a9a9',
        'mcb-border' => 'rgba(20,20,20,0.08)',
        'mcb-border-dark' => 'rgba(255,255,255,0.09)',
        'mcb-item-bg' => 'rgba(18,18,18,0.045)',
        'mcb-item-bg-dark' => 'rgba(255,255,255,0.065)',
        'mcb-shadow' => 'none',
        'mcb-support-open-z' => '5',
    ];

    $cssVarValues = [
        'mcb-z' => (string) (int) $s['z_index'],
        'mcb-side' => (int) $s['side_offset'] . 'px',
        'mcb-bottom' => (int) $s['bottom_offset'] . 'px',
        'mcb-height' => (int) $s['bar_height'] . 'px',
        'mcb-radius' => (int) $s['bar_radius'] . 'px',
        'mcb-item-radius' => (int) $s['item_radius'] . 'px',
        'mcb-icon' => (int) $s['icon_size'] . 'px',
        'mcb-blur' => (int) $s['blur'] . 'px',
        'mcb-body-padding' => (int) $s['body_padding'] . 'px',
        'mcb-accent' => (string) $s['accent'],
        'mcb-accent-dark' => (string) $s['accent_dark'],
        'mcb-bg' => (string) $s['light_background'],
        'mcb-bg-dark' => (string) $s['dark_background'],
        'mcb-text' => (string) $s['light_text'],
        'mcb-text-dark' => (string) $s['dark_text'],
        'mcb-muted' => (string) $s['light_muted'],
        'mcb-muted-dark' => (string) $s['dark_muted'],
        'mcb-border' => (string) $s['light_border'],
        'mcb-border-dark' => (string) $s['dark_border'],
        'mcb-item-bg' => (string) $s['item_background_light'],
        'mcb-item-bg-dark' => (string) $s['item_background_dark'],
        'mcb-shadow' => (string) $shadow,
        'mcb-support-open-z' => (string) (int) $s['support_open_z_index'],
    ];

    $cssVarOverrides = [];
    foreach ($cssVarValues as $name => $value) {
        if ($value !== $cssVarDefaults[$name]) {
            $cssVarOverrides[$name] = $value;
        }
    }
@endphp

<script data-cfasync="false" data-pagespeed-no-defer="1" data-no-optimize="1" data-no-defer="1" data-no-minify="1">
(function(){
    var mcbCssLoaded = false;
    function mcbMarkCssReady(){
        document.documentElement.classList.add('mcb-css-ready');
    }
    function mcbLoadCss(){
        if (mcbCssLoaded) return;
        mcbCssLoaded = true;
        var link = document.createElement('link');
        link.rel = 'stylesheet';
        link.href = {!! json_encode(mcb_asset('frontend/css/frontend.css')) !!};
        link.onload = mcbMarkCssReady;
        link.onerror = mcbMarkCssReady;
        document.head.appendChild(link);
        window.setTimeout(mcbMarkCssReady, 2000);
    }
    var mcbCssMq = window.matchMedia('(max-width:{{ (int) $s['breakpoint'] }}px)');
    if (mcbCssMq.matches) {
        mcbLoadCss();
    } else if (mcbCssMq.addEventListener) {
        mcbCssMq.addEventListener('change', function (e) { if (e.matches) mcbLoadCss(); });
    } else if (mcbCssMq.addListener) {
        mcbCssMq.addListener(function (e) { if (e.matches) mcbLoadCss(); });
    }
})();
</script>
<style id="mcb-inline-style">
html:not(.mcb-css-ready) .mcb-wrapper,
html:not(.mcb-css-ready) .mcb-overlay,
html:not(.mcb-css-ready) #mcb-toast{display:none!important;}
@if($cssVarOverrides)
:root{
@foreach($cssVarOverrides as $name => $value)
    --{{ $name }}:{{ $value }};
@endforeach
}
@endif
@media (max-width:{{ (int) $s['breakpoint'] }}px){body{padding-bottom:calc(var(--mcb-body-padding) + env(safe-area-inset-bottom));}html{overflow-x:hidden;overflow-x:clip;}body{overflow-x:hidden;overflow-x:clip;}}
@media (min-width:{{ (int) $s['breakpoint'] + 1 }}px){.mcb-wrapper,.mcb-overlay,.mcb-toast{display:none!important;}}
@if(empty($s['show_labels']))
.mcb-nav-label{display:none!important;}
@endif
@if(! empty($s['custom_css']))
{!! $s['custom_css'] !!}
@endif
</style>

<div id="mcb-wrapper" class="mcb-wrapper" dir="{{ in_array(app()->getLocale(), ['fa', 'ar', 'he', 'ur']) ? 'rtl' : 'ltr' }}" data-mcb-side="{{ (int) $s['side_offset'] }}" style="--mcb-grid:{{ implode(' ', $columns) }};">
    <nav class="mcb-command-bar" aria-label="{{ trans('plugins/mobile-command-bar::mobile-command-bar.name') }}">

        @if(! empty($s['enable_home']))
            <a href="{{ $s['home_url'] }}" class="mcb-nav-item">
                <span class="mcb-nav-icon"><img src="{{ MobileCommandBarHelper::iconUrl($s, 'home_icon') }}" alt="{{ $s['home_label'] }}" loading="lazy" decoding="async"></span>
                <span class="mcb-nav-label">{{ $s['home_label'] }}</span>
            </a>
        @endif

        @if(! empty($s['enable_menu']))
            <button type="button" class="mcb-nav-item mcb-open-menu">
                <span class="mcb-nav-icon"><img src="{{ MobileCommandBarHelper::iconUrl($s, 'menu_icon') }}" alt="{{ $s['menu_label'] }}" loading="lazy" decoding="async"></span>
                <span class="mcb-nav-label">{{ $s['menu_label'] }}</span>
            </button>
        @endif

        @if($action['type'] === 'link')
            <a href="{{ $action['url'] }}" class="mcb-main-action" data-action="link">
        @else
            <button type="button" class="mcb-main-action" data-action="{{ $action['type'] }}">
        @endif

            <span class="mcb-main-icon">{!! MobileCommandBarHelper::svg($action['icon']) !!}</span>
            <span class="mcb-main-copy">
                <strong>{{ $action['label'] }}</strong>
                <small>{{ $action['note'] }}</small>
            </span>
            <span class="mcb-main-arrow">{!! MobileCommandBarHelper::svg('arrow') !!}</span>

        @if($action['type'] === 'link')
            </a>
        @else
            </button>
        @endif

        @if(! empty($s['enable_profile']))
            <button type="button" class="mcb-nav-item mcb-open-profile">
                <span class="mcb-nav-icon"><img src="{{ MobileCommandBarHelper::iconUrl($s, 'profile_icon') }}" alt="{{ $s['profile_label'] }}" loading="lazy" decoding="async"></span>
                <span class="mcb-nav-label">{{ $s['profile_label'] }}</span>
            </button>
        @endif

        @if(! empty($s['enable_cart']))
            <a href="{{ $cartUrl }}" class="mcb-nav-item mcb-cart-item">
                <span class="mcb-nav-icon">
                    <img src="{{ MobileCommandBarHelper::iconUrl($s, 'cart_icon') }}" alt="{{ $s['cart_label'] }}" loading="lazy" decoding="async">
                    @if(! empty($s['show_cart_badge']))
                        <span class="mcb-cart-badge {{ 0 === $cartCount ? 'is-empty' : '' }}">{{ $cartCount }}</span>
                    @endif
                </span>
                <span class="mcb-nav-label">{{ $s['cart_label'] }}</span>
            </a>
        @endif
    </nav>
</div>

@if(! empty($s['enable_search']))
    <div id="mcb-search-overlay" class="mcb-overlay" aria-hidden="true">
        <button type="button" class="mcb-backdrop" data-close-panel></button>
        <section class="mcb-sheet mcb-search-sheet">
            <span class="mcb-handle"></span>
            <header class="mcb-sheet-head">
                <div><strong>{{ $s['search_label'] }}</strong><span>{{ $s['search_note'] }}</span></div>
                <button type="button" class="mcb-close" data-close-panel>{!! MobileCommandBarHelper::svg('close') !!}</button>
            </header>

            <form action="{{ MobileCommandBarHelper::localizedUrl('/search') }}" method="get" class="mcb-search-form">
                <span>{!! MobileCommandBarHelper::svg('search') !!}</span>
                <input id="mcb-search-input" type="search" name="q" placeholder="{{ $s['search_placeholder'] }}" autocomplete="off">
                <button type="submit">{{ trans('plugins/mobile-command-bar::mobile-command-bar.frontend.search_button') }}</button>
            </form>

            <div class="mcb-chip-row">
                <a href="{{ $s['shop_url'] }}">{{ $s['search_label'] }}</a>
                <a href="{{ $cartUrl }}">{{ $s['cart_label'] }}</a>
                <a href="{{ $s['account_url'] }}">{{ $s['profile_label'] }}</a>
            </div>
        </section>
    </div>
@endif

@if(! empty($s['enable_menu']))
    <div id="mcb-menu-overlay" class="mcb-overlay" aria-hidden="true">
        <button type="button" class="mcb-backdrop" data-close-panel></button>
        <section class="mcb-sheet mcb-menu-sheet">
            <span class="mcb-handle"></span>
            <header class="mcb-sheet-head">
                <div><strong>{{ $s['menu_label'] }}</strong></div>
                <button type="button" class="mcb-close" data-close-panel>{!! MobileCommandBarHelper::svg('close') !!}</button>
            </header>

            <div class="mcb-menu-grid">
                <a href="{{ $s['home_url'] }}" class="mcb-menu-card">
                    <span><img src="{{ MobileCommandBarHelper::iconUrl($s, 'home_icon') }}" alt="{{ $s['home_label'] }}"></span><strong>{{ $s['home_label'] }}</strong>
                </a>
                <a href="{{ $s['shop_url'] }}" class="mcb-menu-card">
                    <span><img src="{{ MobileCommandBarHelper::iconUrl($s, 'cart_icon') }}" alt=""></span><strong>{{ trans('plugins/mobile-command-bar::mobile-command-bar.frontend.products') }}</strong>
                </a>
                <button type="button" class="mcb-menu-card mcb-open-profile">
                    <span><img src="{{ MobileCommandBarHelper::iconUrl($s, 'profile_icon') }}" alt=""></span><strong>{{ trans('plugins/mobile-command-bar::mobile-command-bar.frontend.account') }}</strong>
                </button>
                <a href="{{ $cartUrl }}" class="mcb-menu-card">
                    <span><img src="{{ MobileCommandBarHelper::iconUrl($s, 'cart_icon') }}" alt=""></span><strong>{{ $s['cart_label'] }}</strong>
                </a>
                <a href="{{ $s['blog_url'] }}" class="mcb-menu-card">
                    <span>{!! MobileCommandBarHelper::svg('blog') !!}</span><strong>{{ trans('plugins/mobile-command-bar::mobile-command-bar.frontend.blog') }}</strong>
                </a>
                @if(! empty($s['enable_search']))
                    <button type="button" class="mcb-menu-card mcb-open-search">
                        <span>{!! MobileCommandBarHelper::svg('search') !!}</span><strong>{{ $s['search_label'] }}</strong>
                    </button>
                @endif
            </div>

            @if(! empty($menuItems))
                <div class="mcb-list-title"></div>
                <div class="mcb-menu-list">
                    @foreach($menuItems as $item)
                        <a href="{{ $item['url'] }}">
                            <span>{{ $item['title'] }}</span>
                            <span>{!! MobileCommandBarHelper::svg('arrow') !!}</span>
                        </a>
                    @endforeach
                </div>
            @endif
        </section>
    </div>
@endif

@if(! empty($s['enable_profile']))
    <div id="mcb-profile-overlay" class="mcb-overlay" aria-hidden="true">
        <button type="button" class="mcb-backdrop" data-close-panel></button>
        <section class="mcb-sheet mcb-profile-sheet">
            <span class="mcb-handle"></span>
            <header class="mcb-sheet-head">
                <div>
                    <strong>{{ $s['profile_title'] }}</strong>
                    <span>{{ $isLoggedIn ? $s['profile_subtitle_member'] : $s['profile_subtitle_guest'] }}</span>
                </div>
                <button type="button" class="mcb-close" data-close-panel>{!! MobileCommandBarHelper::svg('close') !!}</button>
            </header>

            <div class="mcb-profile-hero">
                <div class="mcb-profile-avatar {{ $profileAvatar ? 'has-real-avatar' : 'is-fallback-icon' }}">
                    @if($profileAvatar)
                        <img src="{{ $profileAvatar }}" alt="{{ $profileName }}">
                    @else
                        <img src="{{ MobileCommandBarHelper::iconUrl($s, 'profile_icon') }}" alt="{{ $profileName }}">
                    @endif
                    <span></span>
                </div>

                <div class="mcb-profile-copy">
                    <strong>{{ $profileName }}</strong>
                    <span>{{ $profileDetail }}</span>
                </div>

                @if($isLoggedIn)<b></b>@endif
            </div>

            @if($isLoggedIn)
                <div class="mcb-profile-actions">
                    <a href="{{ $s['account_url'] }}" class="is-primary">
                        <span><img src="{{ MobileCommandBarHelper::iconUrl($s, 'menu_icon') }}" alt=""></span>
                        <div><strong>{{ trans('plugins/mobile-command-bar::mobile-command-bar.frontend.dashboard') }}</strong></div>
                        <i>{!! MobileCommandBarHelper::svg('arrow') !!}</i>
                    </a>
                    <a href="{{ $s['downloads_url'] }}">
                        <span><img src="{{ MobileCommandBarHelper::iconUrl($s, 'cart_icon') }}" alt=""></span>
                        <div><strong>{{ trans('plugins/mobile-command-bar::mobile-command-bar.frontend.downloads') }}</strong></div>
                        <i>{!! MobileCommandBarHelper::svg('arrow') !!}</i>
                    </a>
                    <a href="{{ $s['orders_url'] }}">
                        <span>{!! MobileCommandBarHelper::svg('blog') !!}</span>
                        <div><strong>{{ trans('plugins/mobile-command-bar::mobile-command-bar.frontend.orders') }}</strong></div>
                        <i>{!! MobileCommandBarHelper::svg('arrow') !!}</i>
                    </a>
                </div>

                <footer class="mcb-profile-footer">
                    <a href="{{ $cartUrl }}">{{ $s['cart_label'] }}@if($cartCount > 0)<b>{{ $cartCount }}</b>@endif</a>
                    <a href="{{ $logoutUrl }}" class="is-danger">{{ $s['logout_label'] }}</a>
                </footer>
            @else
                <div class="mcb-guest-box">
                    <p>{{ $s['guest_message'] }}</p>
                    <a href="{{ $s['login_url'] }}" class="mcb-login-button">
                        <span>{{ $s['login_button_label'] }}</span>
                        <span>{!! MobileCommandBarHelper::svg('arrow') !!}</span>
                    </a>
                    <div>
                        <a href="{{ $s['register_url'] }}">{{ trans('plugins/mobile-command-bar::mobile-command-bar.frontend.register') }}</a>
                        <a href="{{ $s['shop_url'] }}">{{ $s['search_label'] }}</a>
                        <a href="{{ $cartUrl }}">{{ $s['cart_label'] }}</a>
                    </div>
                </div>
            @endif
        </section>
    </div>
@endif

<div id="mcb-toast" class="mcb-toast"><span>&#10003;</span><strong></strong></div>

<script data-cfasync="false" data-pagespeed-no-defer="1" data-no-optimize="1" data-no-defer="1" data-no-minify="1">
    window.MCB_DATA = {
        addedToCart: @json(trans('plugins/mobile-command-bar::mobile-command-bar.frontend.added_to_cart')),
        copied: @json(trans('plugins/mobile-command-bar::mobile-command-bar.frontend.link_copied')),
        shareError: @json(trans('plugins/mobile-command-bar::mobile-command-bar.frontend.share_error')),
        supportIntegration: {{ ! empty($s['support_integration']) ? 'true' : 'false' }},
        supportOpenZIndex: {{ (int) $s['support_open_z_index'] }}
        @if($supportSelectorsForJs !== null)
        , supportSelectors: @json($supportSelectorsForJs)
        @endif
    };
</script>
<script data-cfasync="false" data-pagespeed-no-defer="1" data-no-optimize="1" data-no-defer="1" data-no-minify="1">
(function(){
    var mcbJsLoaded = false;
    function mcbLoadJs(){
        if (mcbJsLoaded) return;
        mcbJsLoaded = true;
        var script = document.createElement('script');
        script.src = {!! json_encode(mcb_asset('frontend/js/frontend.js')) !!};
        script.setAttribute('data-cfasync', 'false');
        script.setAttribute('data-pagespeed-no-defer', '1');
        script.setAttribute('data-no-optimize', '1');
        script.setAttribute('data-no-defer', '1');
        script.setAttribute('data-no-minify', '1');
        document.body.appendChild(script);
    }
    var mcbJsMq = window.matchMedia('(max-width:{{ (int) $s['breakpoint'] }}px)');
    if (mcbJsMq.matches) {
        mcbLoadJs();
    } else if (mcbJsMq.addEventListener) {
        mcbJsMq.addEventListener('change', function (e) { if (e.matches) mcbLoadJs(); });
    } else if (mcbJsMq.addListener) {
        mcbJsMq.addListener(function (e) { if (e.matches) mcbLoadJs(); });
    }
})();
</script>
