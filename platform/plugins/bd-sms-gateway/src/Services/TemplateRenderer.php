<?php

namespace Ashikul\BdSmsGateway\Services;

use Ashikul\BdSmsGateway\Models\SmsTemplate;

class TemplateRenderer
{
    public function render(string $key, array $variables = [], ?string $fallback = null): string
    {
        $template = SmsTemplate::query()->where('key', $key)->where('is_active', true)->first();
        $content = $template?->content ?? $fallback ?? '';

        $variables = array_merge(['site_name' => setting('site_title', config('app.name'))], $variables);

        foreach ($variables as $name => $value) {
            $content = str_replace(['{{ ' . $name . ' }}', '{{' . $name . '}}'], (string) $value, $content);
        }

        return trim($content);
    }
}
