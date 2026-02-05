<?php

namespace Botble\Rfq\Http\Controllers\Fronts;

use Botble\Base\Http\Responses\BaseHttpResponse;
use Botble\Ecommerce\Models\ProductCategory;
use Botble\Marketplace\Models\Store;
use Botble\Rfq\Enums\QuoteStatusEnum;
use Botble\Rfq\Enums\RfqStatusEnum;
use Botble\Rfq\Models\Rfq;
use Botble\Rfq\Models\RfqInvitation;
use Botble\Rfq\Models\RfqQuote;
use Botble\Rfq\Services\AiFormGeneratorService;
use Botble\SeoHelper\Facades\SeoHelper;
use Botble\Theme\Facades\Theme;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\Storage;

class PublicRfqController extends Controller
{
    public function __construct(
        protected AiFormGeneratorService $aiService
    ) {}

    public function index(Request $request)
    {
        SeoHelper::setTitle('Request for Quotes');

        // Ensure we don't interfere with customer session
        $customer = auth('customer')->user();

        $rfqs = Rfq::query()
            ->published()
            ->with(['category', 'customer'])
            ->when($request->category, fn ($q) => $q->where('category_id', $request->category))
            ->when($request->search, fn ($q) => $q->where('title', 'like', "%{$request->search}%"))
            ->orderByDesc('published_at')
            ->paginate(12);

        $categories = ProductCategory::query()
            ->whereHas('rfqs', fn ($q) => $q->published())
            ->get();

        // Set breadcrumb only once (theme will render it)
        Theme::breadcrumb()
            ->add(__('Home'), route('public.index'))
            ->add(__('RFQs'));

        return Theme::scope('rfq.index', compact('rfqs', 'categories', 'customer'))->render();
    }

    public function show(string $referenceNumber)
    {
        $rfq = Rfq::query()
            ->where('reference_number', $referenceNumber)
            ->with(['category', 'customer', 'quotes.store'])
            ->firstOrFail();

        if ($rfq->status?->value === RfqStatusEnum::DRAFT) {
            // Only owner can see draft
            $customer = auth('customer')->user();
            if (! $customer || $rfq->customer_id !== $customer->id) {
                abort(404);
            }
        }

        $rfq->increment('view_count');

        SeoHelper::setTitle($rfq->title);

        Theme::breadcrumb()
            ->add(__('Home'), route('public.index'))
            ->add(__('RFQs'), route('public.rfq.index'))
            ->add($rfq->title);

        $canQuote = false;
        $existingQuote = null;
        $customer = auth('customer')->user();

        if ($customer && $customer->is_vendor && $rfq->is_open) {
            $store = $customer->store;
            if ($store) {
                $existingQuote = $rfq->quotes()->where('store_id', $store->id)->first();
                $canQuote = ! $existingQuote;
            }
        }

        return Theme::scope('rfq.show', compact('rfq', 'canQuote', 'existingQuote'))->render();
    }

    public function create()
    {
        $customer = auth('customer')->user();
        if (! $customer) {
            return redirect()->route('customer.login');
        }

        SeoHelper::setTitle('Create RFQ');

        Theme::breadcrumb()
            ->add(__('Home'), route('public.index'))
            ->add(__('RFQs'), route('public.rfq.index'))
            ->add(__('Create RFQ'));

        $categories = ProductCategory::query()->where('status', 'published')->get();

        return Theme::scope('rfq.create', compact('categories'))->render();
    }

    public function store(Request $request, BaseHttpResponse $response)
    {
        $customer = auth('customer')->user();
        if (! $customer) {
            return $response->setError()->setMessage('Please login.');
        }

        $request->validate([
            'title' => 'required|string|max:255',
            'description' => 'nullable|string',
            'category_id' => 'required|exists:ec_product_categories,id',
            'quantity' => 'required|integer|min:1',
            'quantity_unit' => 'required|string|max:50',
            'target_price' => 'nullable|numeric|min:0',
            'delivery_location' => 'nullable|string|max:255',
            'required_by' => 'nullable|date|after:today',
            'spreadsheet' => 'nullable|file|mimes:xlsx,xls,csv|max:10240',
        ]);

        $rfqData = [
            'title' => $request->title,
            'description' => $request->description,
            'customer_id' => $customer->id,
            'category_id' => $request->category_id,
            'quantity' => $request->quantity,
            'quantity_unit' => $request->quantity_unit,
            'target_price' => $request->target_price,
            'delivery_location' => $request->delivery_location,
            'required_by' => $request->required_by,
            'specifications' => $request->specifications,
            'status' => RfqStatusEnum::DRAFT,
        ];

        // Handle spreadsheet upload and AI processing
        if ($request->hasFile('spreadsheet')) {
            $file = $request->file('spreadsheet');
            $path = $file->store('rfq-files', 'public');
            $rfqData['original_file'] = $path;

            try {
                $parsedData = $this->aiService->parseSpreadsheet(Storage::disk('public')->path($path));
                $rfqData['parsed_data'] = $parsedData;

                $categoryName = ProductCategory::find($request->category_id)?->name;
                $aiForm = $this->aiService->generateFormFromData($parsedData, $categoryName);
                $rfqData['ai_generated_form'] = $aiForm;

                // Use AI suggestions if provided
                if (! empty($aiForm['title_suggestion']) && empty($request->title)) {
                    $rfqData['title'] = $aiForm['title_suggestion'];
                }
                if (! empty($aiForm['description_suggestion']) && empty($request->description)) {
                    $rfqData['description'] = $aiForm['description_suggestion'];
                }
            } catch (\Exception $e) {
                // Continue without AI processing
                \Log::error('RFQ AI processing error: '.$e->getMessage());
            }
        }

        $rfq = Rfq::create($rfqData);

        return $response
            ->setNextUrl(route('public.rfq.edit', $rfq->reference_number))
            ->setMessage('RFQ created! Review and publish when ready.');
    }

    public function edit(string $referenceNumber)
    {
        $customer = auth('customer')->user();
        if (! $customer) {
            return redirect()->route('customer.login');
        }

        $rfq = Rfq::query()
            ->where('reference_number', $referenceNumber)
            ->where('customer_id', $customer->id)
            ->firstOrFail();

        SeoHelper::setTitle('Edit RFQ - '.$rfq->title);

        Theme::breadcrumb()
            ->add(__('Home'), route('public.index'))
            ->add(__('RFQs'), route('public.rfq.index'))
            ->add(__('Edit'));

        $categories = ProductCategory::query()->where('status', 'published')->get();

        return Theme::scope('rfq.edit', compact('rfq', 'categories'))->render();
    }

    public function update(Request $request, string $referenceNumber, BaseHttpResponse $response)
    {
        $customer = auth('customer')->user();
        if (! $customer) {
            return $response->setError()->setMessage('Please login.');
        }

        $rfq = Rfq::query()
            ->where('reference_number', $referenceNumber)
            ->where('customer_id', $customer->id)
            ->firstOrFail();

        $request->validate([
            'title' => 'required|string|max:255',
            'description' => 'nullable|string',
            'category_id' => 'required|exists:ec_product_categories,id',
            'quantity' => 'required|integer|min:1',
            'quantity_unit' => 'required|string|max:50',
            'target_price' => 'nullable|numeric|min:0',
            'delivery_location' => 'nullable|string|max:255',
            'required_by' => 'nullable|date|after:today',
            'custom_fields' => 'nullable|array',
        ]);

        $rfq->update($request->only([
            'title', 'description', 'category_id', 'quantity', 'quantity_unit',
            'target_price', 'delivery_location', 'required_by', 'specifications', 'custom_fields',
        ]));

        return $response
            ->setMessage('RFQ updated successfully.')
            ->setData(['rfq' => $rfq]);
    }

    public function publish(string $referenceNumber, BaseHttpResponse $response)
    {
        $customer = auth('customer')->user();
        if (! $customer) {
            return $response->setError()->setMessage('Please login.');
        }

        $rfq = Rfq::query()
            ->where('reference_number', $referenceNumber)
            ->where('customer_id', $customer->id)
            ->where('status', RfqStatusEnum::DRAFT)
            ->firstOrFail();

        $rfq->publish();

        // Notify matching vendors
        $this->notifyMatchingVendors($rfq);

        return $response
            ->setNextUrl(route('public.rfq.show', $rfq->reference_number))
            ->setMessage('RFQ published successfully! Vendors will be notified.');
    }

    protected function notifyMatchingVendors(Rfq $rfq): void
    {
        if (! config('plugins.rfq.general.notify_matching_vendors', true)) {
            return;
        }

        // Find stores in the same category
        $stores = Store::query()
            ->where('status', 'approved')
            ->whereHas('products', function ($q) use ($rfq) {
                $q->whereHas('categories', fn ($q2) => $q2->where('ec_product_categories.id', $rfq->category_id));
            })
            ->limit(config('plugins.rfq.general.max_vendors_per_rfq', 20))
            ->get();

        foreach ($stores as $store) {
            RfqInvitation::create([
                'rfq_id' => $rfq->id,
                'store_id' => $store->id,
                'invited_at' => now(),
                'status' => 'pending',
            ]);

            // TODO: Send notification email to vendor
        }
    }

    public function submitQuote(Request $request, string $referenceNumber, BaseHttpResponse $response)
    {
        $customer = auth('customer')->user();
        if (! $customer || ! $customer->is_vendor) {
            return $response->setError()->setMessage('Only vendors can submit quotes.');
        }

        $store = $customer->store;
        if (! $store) {
            return $response->setError()->setMessage('You need a store to submit quotes.');
        }

        $rfq = Rfq::query()
            ->where('reference_number', $referenceNumber)
            ->published()
            ->firstOrFail();

        // Check if already quoted
        $existingQuote = RfqQuote::query()
            ->where('rfq_id', $rfq->id)
            ->where('store_id', $store->id)
            ->first();

        if ($existingQuote) {
            return $response->setError()->setMessage('You have already submitted a quote for this RFQ.');
        }

        $request->validate([
            'unit_price' => 'required|numeric|min:0',
            'total_price' => 'required|numeric|min:0',
            'quantity_available' => 'nullable|integer|min:1',
            'lead_time_days' => 'nullable|integer|min:1',
            'notes' => 'nullable|string',
            'shipping_cost' => 'nullable|numeric|min:0',
            'shipping_method' => 'nullable|string',
            'valid_until' => 'nullable|date|after:today',
            'custom_responses' => 'nullable|array',
        ]);

        $quote = RfqQuote::create([
            'rfq_id' => $rfq->id,
            'store_id' => $store->id,
            'unit_price' => $request->unit_price,
            'total_price' => $request->total_price,
            'quantity_available' => $request->quantity_available,
            'lead_time_days' => $request->lead_time_days,
            'notes' => $request->notes,
            'shipping_cost' => $request->shipping_cost,
            'shipping_method' => $request->shipping_method,
            'valid_until' => $request->valid_until,
            'custom_responses' => $request->custom_responses,
            'status' => QuoteStatusEnum::SUBMITTED,
        ]);

        $rfq->increment('quote_count');

        // Update invitation if exists
        RfqInvitation::query()
            ->where('rfq_id', $rfq->id)
            ->where('store_id', $store->id)
            ->update(['status' => 'quoted', 'responded_at' => now()]);

        return $response
            ->setMessage('Quote submitted successfully!')
            ->setData(['quote' => $quote]);
    }

    public function compareQuotes(string $referenceNumber)
    {
        $customer = auth('customer')->user();
        if (! $customer) {
            return redirect()->route('customer.login');
        }

        $rfq = Rfq::query()
            ->where('reference_number', $referenceNumber)
            ->where('customer_id', $customer->id)
            ->with(['quotes.store'])
            ->firstOrFail();

        $quotes = $rfq->quotes()->submitted()->with('store')->get();

        SeoHelper::setTitle('Compare Quotes - '.$rfq->title);

        Theme::breadcrumb()
            ->add(__('Home'), route('public.index'))
            ->add(__('RFQs'), route('public.rfq.index'))
            ->add($rfq->title, route('public.rfq.show', $rfq->reference_number))
            ->add(__('Compare Quotes'));

        // AI comparison if available
        $aiComparison = null;
        if ($quotes->count() >= 2) {
            try {
                $aiComparison = $this->aiService->generateQuoteComparison($quotes->toArray());
            } catch (\Exception $e) {
                // Continue without AI comparison
            }
        }

        return Theme::scope('rfq.compare', compact('rfq', 'quotes', 'aiComparison'))->render();
    }

    public function awardQuote(Request $request, string $referenceNumber, int $quoteId, BaseHttpResponse $response)
    {
        $customer = auth('customer')->user();
        if (! $customer) {
            return $response->setError()->setMessage('Please login.');
        }

        $rfq = Rfq::query()
            ->where('reference_number', $referenceNumber)
            ->where('customer_id', $customer->id)
            ->firstOrFail();

        $quote = RfqQuote::query()
            ->where('id', $quoteId)
            ->where('rfq_id', $rfq->id)
            ->firstOrFail();

        $rfq->awardTo($quote);

        return $response
            ->setMessage('Quote awarded successfully! The vendor will be notified.')
            ->setNextUrl(route('public.rfq.show', $rfq->reference_number));
    }

    public function myRfqs(Request $request)
    {
        $customer = auth('customer')->user();
        if (! $customer) {
            return redirect()->route('customer.login');
        }

        SeoHelper::setTitle('My RFQs');

        $query = Rfq::query()
            ->where('customer_id', $customer->id)
            ->with(['category', 'quotes'])
            ->withCount('items');

        // Filter by status
        if ($request->status) {
            $query->where('status', $request->status);
        }

        $rfqs = $query->orderByDesc('created_at')->paginate(10);

        // Stats for tabs
        $stats = [
            'total' => Rfq::where('customer_id', $customer->id)->count(),
            'draft' => Rfq::where('customer_id', $customer->id)->where('status', 'draft')->count(),
            'published' => Rfq::where('customer_id', $customer->id)->where('status', 'published')->count(),
            'closed' => Rfq::where('customer_id', $customer->id)->where('status', 'closed')->count(),
            'awarded' => Rfq::where('customer_id', $customer->id)->where('status', 'awarded')->count(),
        ];

        Theme::breadcrumb()
            ->add(__('Home'), route('public.index'))
            ->add(__('My RFQs'));

        return Theme::scope('rfq.my-rfqs', compact('rfqs', 'stats'))->render();
    }

    public function opportunities(Request $request)
    {
        $customer = auth('customer')->user();
        if (! $customer || ! $customer->is_vendor) {
            return redirect()->route('customer.login');
        }

        $store = $customer->store;
        if (! $store) {
            return redirect()->route('vendor.dashboard')->with('error', 'You need a store to browse RFQ opportunities.');
        }

        SeoHelper::setTitle('RFQ Opportunities');

        $query = Rfq::query()
            ->published()
            ->with(['category', 'customer', 'quotes' => fn ($q) => $q->where('store_id', $store->id)])
            ->withCount('items');

        // Apply filters
        if ($request->category) {
            $query->where('category_id', $request->category);
        }
        if ($request->location) {
            $query->where('delivery_location', 'like', "%{$request->location}%");
        }
        if ($request->min_qty) {
            $query->where('quantity', '>=', $request->min_qty);
        }
        if ($request->expiring === 'today') {
            $query->whereDate('expires_at', today());
        } elseif ($request->expiring === 'week') {
            $query->whereBetween('expires_at', [now(), now()->addWeek()]);
        } elseif ($request->expiring === 'month') {
            $query->whereBetween('expires_at', [now(), now()->addMonth()]);
        }
        if ($request->not_quoted) {
            $quotedRfqIds = RfqQuote::where('store_id', $store->id)->pluck('rfq_id');
            $query->whereNotIn('id', $quotedRfqIds);
        }

        // Sorting
        switch ($request->sort) {
            case 'expiring':
                $query->orderBy('expires_at');
                break;
            case 'quantity':
                $query->orderByDesc('quantity');
                break;
            default:
                $query->orderByDesc('published_at');
        }

        $rfqs = $query->paginate(12);

        // Get recommended RFQs (matching store categories)
        $storeCategories = $store->products()->pluck('category_id')->unique()->filter();
        $recommendedRfqs = null;
        if ($storeCategories->count() > 0) {
            $recommendedRfqs = Rfq::query()
                ->published()
                ->whereIn('category_id', $storeCategories)
                ->whereNotIn('id', RfqQuote::where('store_id', $store->id)->pluck('rfq_id'))
                ->limit(4)
                ->get();
        }

        $categories = \Botble\Ecommerce\Models\ProductCategory::query()
            ->whereHas('rfqs', fn ($q) => $q->published())
            ->get();

        Theme::breadcrumb()
            ->add(__('Home'), route('public.index'))
            ->add(__('RFQ Opportunities'));

        return Theme::scope('rfq.opportunities', compact('rfqs', 'categories', 'recommendedRfqs'))->render();
    }

    public function myQuotes(Request $request)
    {
        $customer = auth('customer')->user();
        if (! $customer || ! $customer->is_vendor) {
            return redirect()->route('customer.login');
        }

        $store = $customer->store;
        if (! $store) {
            return redirect()->route('vendor.dashboard');
        }

        SeoHelper::setTitle('My Quotes');

        $query = RfqQuote::query()
            ->where('store_id', $store->id)
            ->with(['rfq.customer', 'rfq.category']);

        // Filter by status
        if ($request->status) {
            $query->where('status', $request->status);
        }

        $quotes = $query->orderByDesc('created_at')->paginate(10);

        // Stats for tabs
        $allQuotes = RfqQuote::where('store_id', $store->id);
        $stats = [
            'total' => $allQuotes->count(),
            'submitted' => (clone $allQuotes)->where('status', 'submitted')->count(),
            'shortlisted' => (clone $allQuotes)->where('status', 'shortlisted')->count(),
            'accepted' => (clone $allQuotes)->where('status', 'accepted')->count(),
            'rejected' => (clone $allQuotes)->where('status', 'rejected')->count(),
            'total_value' => (clone $allQuotes)->where('status', 'accepted')->sum('total_price'),
            'win_rate' => $allQuotes->count() > 0 ?
                round((clone $allQuotes)->where('status', 'accepted')->count() / $allQuotes->count() * 100) : 0,
        ];

        Theme::breadcrumb()
            ->add(__('Home'), route('public.index'))
            ->add(__('My Quotes'));

        return Theme::scope('rfq.my-quotes', compact('quotes', 'stats'))->render();
    }

    public function closeRfq(string $referenceNumber, BaseHttpResponse $response)
    {
        $customer = auth('customer')->user();
        if (! $customer) {
            return $response->setError()->setMessage('Please login.');
        }

        $rfq = Rfq::query()
            ->where('reference_number', $referenceNumber)
            ->where('customer_id', $customer->id)
            ->where('status', RfqStatusEnum::PUBLISHED)
            ->firstOrFail();

        $rfq->update([
            'status' => RfqStatusEnum::CLOSED,
            'closed_at' => now(),
        ]);

        return $response
            ->setMessage('RFQ closed successfully.')
            ->setNextUrl(route('public.rfq.my-rfqs'));
    }

    public function shortlistQuote(string $referenceNumber, int $quoteId, BaseHttpResponse $response)
    {
        $customer = auth('customer')->user();
        if (! $customer) {
            return $response->setError()->setMessage('Please login.');
        }

        $rfq = Rfq::query()
            ->where('reference_number', $referenceNumber)
            ->where('customer_id', $customer->id)
            ->firstOrFail();

        $quote = RfqQuote::query()
            ->where('id', $quoteId)
            ->where('rfq_id', $rfq->id)
            ->firstOrFail();

        $quote->shortlist();

        return $response
            ->setMessage('Quote shortlisted!')
            ->setData(['quote' => $quote]);
    }

    public function rejectQuote(Request $request, string $referenceNumber, int $quoteId, BaseHttpResponse $response)
    {
        $customer = auth('customer')->user();
        if (! $customer) {
            return $response->setError()->setMessage('Please login.');
        }

        $rfq = Rfq::query()
            ->where('reference_number', $referenceNumber)
            ->where('customer_id', $customer->id)
            ->firstOrFail();

        $quote = RfqQuote::query()
            ->where('id', $quoteId)
            ->where('rfq_id', $rfq->id)
            ->firstOrFail();

        $quote->update([
            'status' => QuoteStatusEnum::REJECTED,
            'feedback' => $request->feedback,
        ]);

        return $response
            ->setMessage('Quote rejected.')
            ->setData(['quote' => $quote]);
    }
}
