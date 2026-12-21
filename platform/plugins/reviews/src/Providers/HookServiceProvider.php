<?php

namespace Botble\Reviews\Providers;

use Botble\Base\Models\BaseModel;
use Botble\Base\Supports\ServiceProvider;
use Botble\Reviews\Models\Review;
use Illuminate\Support\Facades\Route;

class HookServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        if (function_exists('add_shortcode')) {
            add_shortcode('reviews', 'Reviews', 'Display Reviews', [$this, 'renderReviews']);
            add_shortcode('review-form', 'Review Form', 'Display Review Form', [$this, 'renderReviewForm']);
        }

        // Automatic Injection into Comment Area (Blog Posts, etc.)
        add_filter(BASE_FILTER_PUBLIC_COMMENT_AREA, function ($html, $model) {
            if ($model instanceof BaseModel) {
                $html .= $this->renderReviewForm(null, $model);
                $html .= $this->renderReviews(null, $model);
            }
            return $html;
        }, 20, 2);
    }

    public function renderReviews($shortcode, $model = null): string
    {
        if ($model) {
            $referenceType = get_class($model);
            $referenceId = $model->id;
        } elseif ($shortcode) {
            $referenceType = $shortcode->reference_type;
            $referenceId = $shortcode->reference_id;
        }

        if (empty($referenceType) || empty($referenceId)) {
            // Auto-detect from Route
            $currentRoute = Route::current();
            if ($currentRoute) {
                foreach ($currentRoute->parameters() as $parameter) {
                    if ($parameter instanceof BaseModel) {
                        $referenceType = get_class($parameter);
                        $referenceId = $parameter->id;
                        break;
                    }
                }
            }
        }

        if (!$referenceType || !$referenceId) {
            return '';
        }

        $reviews = Review::where([
            'reference_type' => $referenceType,
            'reference_id' => $referenceId,
            'status' => 'published',
        ])->orderByDesc('created_at')->get();

        return view('plugins/reviews::partials.reviews', compact('reviews'))->render();
    }

    public function renderReviewForm($shortcode, $model = null): string
    {
        if ($model) {
            $referenceType = get_class($model);
            $referenceId = $model->id;
        } elseif ($shortcode) {
            $referenceType = $shortcode->reference_type;
            $referenceId = $shortcode->reference_id;
        }

        if (empty($referenceType) || empty($referenceId)) {
            // Auto-detect from Route
            $currentRoute = Route::current();
            if ($currentRoute) {
                foreach ($currentRoute->parameters() as $parameter) {
                    if ($parameter instanceof BaseModel) {
                        $referenceType = get_class($parameter);
                        $referenceId = $parameter->id;
                        break;
                    }
                }
            }
        }

        if (!$referenceType || !$referenceId) {
            return '';
        }

        return view('plugins/reviews::partials.review-form', compact('referenceType', 'referenceId'))->render();
    }
}
