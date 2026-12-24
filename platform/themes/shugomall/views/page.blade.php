@php
    Theme::layout($page->template ?: 'default');
@endphp

<div class="sg-container sg-page">
    @if ($page->template !== 'homepage')
        <header class="sg-page__header">
            <h1 class="sg-page__title">{{ $page->name }}</h1>
        </header>
    @endif

    <div class="sg-page__content">
        {!! apply_filters(PAGE_FILTER_FRONT_PAGE_CONTENT, \Botble\Base\Facades\Html::tag('div', \Botble\Base\Facades\BaseHelper::clean($page->content), ['class' => 'ck-content'])->toHtml(), $page) !!}
    </div>
</div>
