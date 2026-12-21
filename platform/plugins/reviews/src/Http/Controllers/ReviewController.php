<?php

namespace Botble\Reviews\Http\Controllers;

use Botble\Base\Http\Controllers\BaseController;
use Botble\Base\Http\Actions\DeleteResourceAction;
use Botble\Base\Forms\FormBuilder;
use Botble\Reviews\Tables\ReviewTable;
use Botble\Reviews\Forms\ReviewForm;
use Botble\Reviews\Models\Review;
use Illuminate\Http\Request;

class ReviewController extends BaseController
{
    public function index(ReviewTable $table)
    {
        return $table->renderTable();
    }

    public function edit(Review $review, FormBuilder $formBuilder)
    {
        $this->pageTitle(trans('core/base::forms.edit_item', ['name' => $review->customer_name]));

        return $formBuilder->create(ReviewForm::class, ['model' => $review])->renderForm();
    }

    public function update(Review $review, Request $request, FormBuilder $formBuilder)
    {
        $formBuilder->create(ReviewForm::class, ['model' => $review])
            ->setRequest($request)
            ->save();

        return $this
            ->httpResponse()
            ->setPreviousUrl(route('reviews.index'))
            ->setMessage(trans('core/base::notices.update_success_message'));
    }

    public function destroy(Review $review)
    {
        return DeleteResourceAction::make($review);
    }

    public function approve(Review $review)
    {
        $review->status = 'published';
        $review->save();

        return $this
            ->httpResponse()
            ->setPreviousUrl(route('reviews.index'))
            ->setMessage('Review approved successfully!');
    }

    public function reject(Review $review)
    {
        $review->status = 'rejected';
        $review->save();

        return $this
            ->httpResponse()
            ->setPreviousUrl(route('reviews.index'))
            ->setMessage('Review rejected successfully!');
    }
}
