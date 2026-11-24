<style>
    .skeleton-brand-item {
        width: 100%;
        height: 80px;
        border-radius: 4px;
        margin: 0 10px;
    }
</style>

<div class="mt-40 mb-40">
    <div class="ps-container">
        <div class="ps-top-categories">
            <div class="ps-section__header">
                <h3 class="skeleton-loading" style="height: 30px; width: 200px; border-radius: 4px;"></h3>
            </div>
        </div>
        <div style="display: flex; justify-content: space-between; gap: 20px;">
            @for ($i = 0; $i < 6; $i++)
                <div class="skeleton-brand-item skeleton-loading"></div>
            @endfor
        </div>
    </div>
</div>