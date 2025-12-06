<!DOCTYPE html>
<html lang="{{ app()->getLocale() }}">
<head>
    <meta charset="utf-8">
    <meta http-equiv="X-UA-Compatible" content="IE=edge">
    <meta name="viewport" content="width=device-width, initial-scale=1">

    <meta name="csrf-token" content="{{ csrf_token() }}">

    {{-- Google AdSense - Vendora Bangladesh --}}
    <script async src="https://pagead2.googlesyndication.com/pagead/js/adsbygoogle.js?client=ca-pub-7619108132855222"
     crossorigin="anonymous"></script>

    {{-- Vendora Theme - Google Fonts --}}
    {!! BaseHelper::googleFonts('https://fonts.googleapis.com/css2?family=' . urlencode(theme_option('primary_font', 'Work Sans')) . ':wght@300;400;500;600;700&family=Roboto+Mono:wght@400;500;600;700&display=swap') !!}

    <style>
        :root {
            /* Vendora Theme Colors */
            --color-1st: {{ theme_option('primary_color', '#FCB800') }};
            --primary-color: {{ theme_option('primary_color', '#FCB800') }};
            --color-2nd: {{ theme_option('secondary_color', '#F14705') }};
            --secondary-color: {{ theme_option('secondary_color', '#F14705') }};
            --primary-font: '{{ theme_option('primary_font', 'Work Sans') }}', sans-serif;
            --button-text-color: {{ theme_option('button_text_color', '#222222') }};
            --header-text-color: {{ theme_option('header_text_color', '#222222') }};
            --header-button-background-color: {{ theme_option('header_button_background_color', '#FCB800') }};
            --header-button-text-color: {{ theme_option('header_button_text_color', '#222222') }};
            --header-text-hover-color: {{ theme_option('header_text_hover_color', '#FCB800') }};
            --header-text-accent-color: {{ theme_option('header_text_accent_color', '#F14705') }};
            --header-diliver-border-color: {{ BaseHelper::hexToRgba(theme_option('header_text_color', '#222222'), 0.15) }};
            
            /* Vendora Extended Colors */
            --vendora-yellow: #FCB800;
            --vendora-orange: #F14705;
            --vendora-orange-dark: #D32F2F;
            --vendora-black: #222222;
            --vendora-success: #5FAD56;
            --vendora-warning: #F0AD4E;
            --vendora-danger: #D9534F;
        }
    </style>

    @php
        Theme::asset()->remove('language-css');
        Theme::asset()->container('footer')->remove('language-public-js');
        Theme::asset()->container('footer')->remove('simple-slider-owl-carousel-css');
        Theme::asset()->container('footer')->remove('simple-slider-owl-carousel-js');
        Theme::asset()->container('footer')->remove('simple-slider-css');
        Theme::asset()->container('footer')->remove('simple-slider-js');
    @endphp

    {!! Theme::header() !!}
</head>
