<!DOCTYPE html>
<html lang="{{ app()->getLocale() }}" dir="{{ BaseHelper::isRtlEnabled() ? 'rtl' : 'ltr' }}">
<head>
    {!! Theme::partial('sg.head') !!}
</head>
<body @if (Theme::get('pageId')) id="{{ Theme::get('pageId') }}" @endif>
    <a class="sg-skip-link" href="#sg-main">{{ __('Skip to content') }}</a>
    {!! Theme::partial('sg.masthead') !!}
    {!! Theme::partial('sg.browse-sheet') !!}
    <main id="sg-main" class="sg-main" tabindex="-1">
        <div class="sg-container">
            {!! Theme::content() !!}
        </div>
    </main>
    {!! Theme::partial('sg.footer') !!}
    {!! Theme::footer() !!}
</body>
</html>
