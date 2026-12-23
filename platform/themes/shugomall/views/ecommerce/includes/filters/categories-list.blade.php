@php
    $categoriesRequest ??= [];
    $categoryId ??= 0;
    $urlCurrent ??= url()->current();
    $groupedCategories ??= $categories->groupBy('parent_id');
    $currentCategories = $groupedCategories->get($parentId ?? 0);
@endphp

@if ($currentCategories)
    <ul class="bb-product-filter-items sg-category-tree">
        @foreach ($currentCategories as $filterCategory)
            <li class="bb-product-filter-item">
                <a class="bb-product-filter-link" href="{{ route('public.single', $filterCategory->url) }}" data-id="{{ $filterCategory->id }}" @class(['active' => $categoryId == $filterCategory->id || $urlCurrent === route('public.single', $filterCategory->url)])>
                    @if (! $filterCategory->parent_id && $filterCategory->icon_image)
                        {{ RvMedia::image($filterCategory->icon_image, $filterCategory->name) }}
                    @elseif (! $filterCategory->parent_id)
                        <x-core::icon name="ti ti-folder" class="sg-icon" />
                    @endif
                    {{ $filterCategory->name }}
                </a>
                @if ($groupedCategories->has($filterCategory->id))
                    @include(EcommerceHelper::viewPath('includes.filters.categories-list'), ['categories' => $categories, 'parentId' => $filterCategory->id])
                @endif
            </li>
        @endforeach
    </ul>
@endif
