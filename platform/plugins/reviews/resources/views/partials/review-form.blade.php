<div class="review-form-wrapper mt-5">
    <h4>{{ __('Write a Review') }}</h4>
    <form action="{{ route('public.reviews.post') }}" method="POST" class="review-form">
        @csrf
        <input type="hidden" name="reference_type" value="{{ $referenceType }}">
        <input type="hidden" name="reference_id" value="{{ $referenceId }}">

        <div class="mb-3">
            <label for="customer_name" class="form-label">{{ __('Name') }}</label>
            <input type="text" class="form-control" name="customer_name" required>
        </div>

        <div class="mb-3">
            <label for="customer_email" class="form-label">{{ __('Email') }}</label>
            <input type="email" class="form-control" name="customer_email" required>
        </div>

        <div class="mb-3">
            <label class="form-label">{{ __('Rating') }}</label>
            <select name="star" class="form-control" required>
                <option value="5">5 - Excellent</option>
                <option value="4">4 - Very Good</option>
                <option value="3">3 - Good</option>
                <option value="2">2 - Fair</option>
                <option value="1">1 - Poor</option>
            </select>
        </div>

        <div class="mb-3">
            <label for="comment" class="form-label">{{ __('Review') }}</label>
            <textarea name="comment" class="form-control" rows="3" required></textarea>
        </div>

        <button type="submit" class="btn btn-primary">{{ __('Submit Review') }}</button>
    </form>
</div>