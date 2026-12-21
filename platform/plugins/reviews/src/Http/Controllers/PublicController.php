<?php

namespace Botble\Reviews\Http\Controllers;

use Botble\Base\Http\Controllers\BaseController;
use Botble\Reviews\Models\Review;
use Illuminate\Http\Request;
use Botble\Base\Http\Responses\BaseHttpResponse;

class PublicController extends BaseController
{
    public function postReview(Request $request, BaseHttpResponse $response)
    {
        $request->validate([
            'star' => 'required|integer|min:1|max:5',
            'comment' => 'required|string|max:1000',
            'customer_name' => 'required|string|max:120',
            'customer_email' => 'required|email|max:120',
            'reference_type' => 'required|string',
            'reference_id' => 'required|integer',
        ]);

        Review::create([
            'star' => $request->input('star'),
            'comment' => $request->input('comment'),
            'reference_type' => $request->input('reference_type'),
            'reference_id' => $request->input('reference_id'),
            'customer_name' => $request->input('customer_name'),
            'customer_email' => $request->input('customer_email'),
            'status' => 'pending',
        ]);

        return $response
            ->setMessage('Thank you for your review! It will be visible after approval.');
    }
}
