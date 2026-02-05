<?php

namespace Botble\Rfq\Services;

class AiModelConfig
{
    /**
     * Get model hierarchy for smart selection
     */
    public static function getModelHierarchy(): array
    {
        return [
            // Primary: DeepSeek R1T2 Chimera (best reasoning for data validation)
            'primary' => [
                'name' => 'DeepSeek R1T2 Chimera',
                'model' => setting('rfq_ai_primary_model', config('plugins.rfq.general.ai_primary_model', 'tngtech/deepseek-r1t2-chimera:free')),
                'context' => 65536,
                'best_for' => 'reasoning and validation tasks',
                'max_rows' => 150,
            ],

            // Large Files: Gemini 2.0 Flash (1M context window)
            'large_files' => [
                'name' => 'Gemini 2.0 Flash',
                'model' => setting('rfq_ai_large_files_model', config('plugins.rfq.general.ai_large_files_model', 'google/gemini-2.0-flash-exp:free')),
                'context' => 1048576,
                'best_for' => 'large files with massive context',
                'max_rows' => 500,
            ],

            // Fallback: Amazon Nova
            'fallback' => [
                'name' => 'Amazon Nova 2 Lite',
                'model' => setting('rfq_ai_fallback_model', config('plugins.rfq.general.ai_fallback_model', 'amazon/nova-2-lite:free')),
                'context' => 32768,
                'best_for' => 'fallback when others fail',
                'max_rows' => 100,
            ],
        ];
    }

    /**
     * Get OpenRouter API endpoint
     */
    public static function getApiEndpoint(): string
    {
        return 'https://openrouter.ai/api/v1/chat/completions';
    }

    /**
     * Get Google Gemini API endpoint
     */
    public static function getGeminiEndpoint(): string
    {
        return 'https://generativelanguage.googleapis.com/v1beta/models/gemini-2.0-flash-exp:generateContent';
    }

    /**
     * Get API key for OpenRouter
     */
    public static function getOpenRouterApiKey(): string
    {
        return setting('rfq_openrouter_api_key', config('plugins.rfq.general.openrouter_api_key', env('OPENROUTER_API_KEY', '')));
    }

    /**
     * Get API key for Google Gemini
     */
    public static function getGeminiApiKey(): string
    {
        return setting('rfq_gemini_api_key', config('plugins.rfq.general.gemini_api_key', env('GEMINI_API_KEY', '')));
    }

    /**
     * Check if AI is enabled
     */
    public static function isAiEnabled(): bool
    {
        return (bool) setting('rfq_ai_enabled', config('plugins.rfq.general.ai_enabled', true));
    }

    /**
     * Get max rows per AI request
     */
    public static function getMaxRowsPerRequest(): int
    {
        return (int) setting('rfq_ai_max_rows', config('plugins.rfq.general.ai_max_rows', 150));
    }

    /**
     * Get AI request timeout in seconds
     */
    public static function getTimeout(): int
    {
        return (int) setting('rfq_ai_timeout', config('plugins.rfq.general.ai_timeout', 45));
    }

    /**
     * Get minimum confidence threshold (0.0 - 1.0)
     */
    public static function getMinConfidence(): float
    {
        return (float) setting('rfq_ai_min_confidence', config('plugins.rfq.general.ai_min_confidence', 0.7));
    }

    /**
     * Get large file threshold (switch to Gemini above this)
     */
    public static function getLargeFileThreshold(): int
    {
        return (int) setting('rfq_ai_large_file_threshold', config('plugins.rfq.general.ai_large_file_threshold', 150));
    }
}
