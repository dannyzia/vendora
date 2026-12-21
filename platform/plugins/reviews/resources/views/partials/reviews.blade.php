@if ($reviews->count() > 0)
  <div class="reviews-list mt-4">
    <h3>{{ __('Reviews') }} ({{ $reviews->count() }})</h3>

    <!-- JSON-LD Schema for SEO -->
    <!-- JSON-LD Schema for SEO -->
    @php
      $schema = [
        '@context' => 'https://schema.org/',
        '@type' => 'Product',
        'name' => $reviews->first()->reference_type,
        'aggregateRating' => [
          '@type' => 'AggregateRating',
          'ratingValue' => $reviews->avg('star'),
          'reviewCount' => $reviews->count(),
          'bestRating' => '5',
          'worstRating' => '1'
        ],
        'review' => $reviews->map(function ($review) {
          return [
            '@type' => 'Review',
            'reviewRating' => [
              '@type' => 'Rating',
              'ratingValue' => $review->star,
              'bestRating' => '5'
            ],
            'author' => [
              '@type' => 'Person',
              'name' => $review->customer_name
            ],
            'reviewBody' => $review->comment
          ];
        })
      ];
    @endphp
    <script type="application/ld+json">
          {!! json_encode($schema, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES) !!}
          </script>

    @foreach($reviews as $review)
      <div class="review-item border-bottom mb-3 pb-2">
        <div class="d-flex justify-content-between">
          <h5>{{ $review->customer_name }}</h5>
          <div class="stars" style="color: #ffc107;">
            @for($i = 1; $i <= 5; $i++)
              @if($i <= $review->star)
                &#9733;
              @else
                &#9734;
              @endif
            @endfor
          </div>
        </div>
        <p class="text-muted small">{{ $review->created_at->format('d M Y') }}</p>
        <p>{{ $review->comment }}</p>
      </div>
    @endforeach
  </div>
@endif