<?php

if (!function_exists('get_active_rfqs')) {
    function get_active_rfqs(int $limit = 10, ?int $categoryId = null)
    {
        return \Vendora\Rfq\Models\Rfq::query()
            ->published()
            ->when($categoryId, fn($q) => $q->where('category_id', $categoryId))
            ->orderByDesc('published_at')
            ->limit($limit)
            ->get();
    }
}

if (!function_exists('get_rfq_by_reference')) {
    function get_rfq_by_reference(string $reference)
    {
        return \Vendora\Rfq\Models\Rfq::query()
            ->where('reference_number', $reference)
            ->first();
    }
}

if (!function_exists('format_rfq_status')) {
    function format_rfq_status(\Vendora\Rfq\Models\Rfq $rfq): string
    {
        return $rfq->status->toHtml();
    }
}
