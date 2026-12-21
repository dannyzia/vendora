<?php

namespace Botble\McpAdminApi\Registry;

use ArchiElite\UrlRedirector\Models\UrlRedirector;
use ArchiElite\UrlShortener\Models\UrlShortener;
use Botble\Ads\Models\Ads;
use Botble\AuditLog\Models\AuditHistory;
use Botble\Blog\Models\Category;
use Botble\Blog\Models\Post;
use Botble\Blog\Models\Tag;
use Botble\Contact\Models\Contact;
use Botble\Contact\Models\ContactReply;
use Botble\Ecommerce\Models\Brand;
use Botble\Ecommerce\Models\Discount;
use Botble\Ecommerce\Models\ProductCategory;
use Botble\Ecommerce\Models\ProductCollection;
use Botble\Ecommerce\Models\ProductLabel;
use Botble\Ecommerce\Models\ProductTag;
use Botble\Ecommerce\Models\Review;
use Botble\Ecommerce\Models\SpecificationAttribute;
use Botble\Ecommerce\Models\SpecificationGroup;
use Botble\Ecommerce\Models\SpecificationTable;
use Botble\Faq\Models\Faq;
use Botble\Faq\Models\FaqCategory;
use Botble\Location\Models\City;
use Botble\Location\Models\Country;
use Botble\Location\Models\State;
use Botble\McpAdminApi\Models\McpAuditLog;
use Botble\Newsletter\Models\Newsletter;
use Botble\Page\Models\Page;
use Botble\Payment\Models\Payment;
use Botble\Rfq\Models\Rfq;
use Botble\Rfq\Models\RfqQuote;
use Botble\SimpleSlider\Models\SimpleSlider;
use Botble\SimpleSlider\Models\SimpleSliderItem;
use FriendsOfBotble\RequestQuote\Models\RequestQuote;
use Vendora\Auction\Models\Auction;
use Vendora\Auction\Models\AuctionBid;

/**
 * Server-side resource catalogue for the generic admin CRUD API.
 *
 * Every entry below was verified against the real model on disk: table name,
 * fillable columns, casts and the Botble permission flags declared in each
 * plugin/package `config/permissions.php`. Nothing here is inferred from prose.
 */
final class ResourceRegistry
{
    /** @var array<string, ResourceDefinition>|null */
    private static ?array $definitions = null;

    /**
     * @return array<string, ResourceDefinition>
     */
    public function all(): array
    {
        return self::definitions();
    }

    public function get(string $key): ?ResourceDefinition
    {
        return $this->all()[$key] ?? null;
    }

    public function has(string $key): bool
    {
        return isset($this->all()[$key]);
    }

    /**
     * @return array<string, array<int, ResourceDefinition>>
     */
    public function grouped(): array
    {
        $groups = [];

        foreach ($this->all() as $definition) {
            $groups[$definition->group][] = $definition;
        }

        return $groups;
    }

    /**
     * @param  string[]  $keys  Only describe these resource keys (ignored when empty).
     * @return array<string, mixed>
     */
    public function describe(?string $group = null, array $keys = [], bool $full = false): array
    {
        $resources = [];
        $known = [];

        foreach ($this->all() as $definition) {
            if ($group !== null && $definition->group !== $group) {
                continue;
            }

            $known[] = $definition->key;

            if ($keys !== [] && ! in_array($definition->key, $keys, true)) {
                continue;
            }

            $resources[] = $definition->toArray($full);
        }

        $unknown = array_values(array_diff($keys, $known));

        return [
            'data' => $resources,
            'meta' => [
                'total' => count($resources),
                'detail' => $full ? 'full' : 'summary',
                'groups' => array_values(array_unique(array_map(
                    static fn (ResourceDefinition $definition): string => $definition->group,
                    $this->all()
                ))),
                ...($unknown !== [] ? ['unknown_resources' => $unknown] : []),
            ],
        ];
    }

    /**
     * @return array<string, ResourceDefinition>
     */
    private static function definitions(): array
    {
        if (self::$definitions !== null) {
            return self::$definitions;
        }

        $definitions = [];

        foreach (self::config() as $config) {
            $definition = ResourceDefinition::make($config);
            $definitions[$definition->key] = $definition;
        }

        return self::$definitions = $definitions;
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    private static function config(): array
    {
        $statusRule = ['required', 'string', 'in:published,draft,pending'];
        $optionalStatus = ['sometimes', 'string', 'in:published,draft,pending'];

        return [
            // -----------------------------------------------------------------
            // CMS & Marketing
            // -----------------------------------------------------------------
            [
                'key' => 'pages',
                'group' => 'cms',
                'label' => 'Pages',
                'model' => Page::class,
                'plugin' => null,
                'permissions' => [
                    'list' => 'pages.index',
                    'create' => 'pages.create',
                    'edit' => 'pages.edit',
                    'delete' => 'pages.destroy',
                ],
                'searchable_columns' => ['name', 'description'],
                'filterable_columns' => ['status' => ['published', 'draft', 'pending'], 'template' => null],
                'sortable_columns' => ['id', 'name', 'status', 'created_at', 'updated_at'],
                'writable_fields' => [
                    'name' => ['required', 'string', 'max:255'],
                    'description' => ['nullable', 'string', 'max:400'],
                    'content' => ['nullable', 'string'],
                    'image' => ['nullable', 'string', 'max:255'],
                    'template' => ['nullable', 'string', 'max:255'],
                    'status' => $statusRule,
                ],
                'uses_slug' => true,
                'slug_mode' => 'morph',
                'slug_source' => 'name',
                'screen' => 'page',
            ],
            [
                'key' => 'blog_posts',
                'group' => 'cms',
                'label' => 'Blog posts',
                'model' => Post::class,
                'plugin' => 'blog',
                'permissions' => [
                    'list' => 'posts.index',
                    'create' => 'posts.create',
                    'edit' => 'posts.edit',
                    'delete' => 'posts.destroy',
                ],
                'searchable_columns' => ['name', 'description'],
                'filterable_columns' => ['status' => ['published', 'draft', 'pending'], 'is_featured' => null],
                'sortable_columns' => ['id', 'name', 'status', 'created_at', 'updated_at'],
                'writable_fields' => [
                    'name' => ['required', 'string', 'max:255'],
                    'description' => ['nullable', 'string', 'max:400'],
                    'content' => ['nullable', 'string'],
                    'image' => ['nullable', 'string', 'max:255'],
                    'is_featured' => ['sometimes', 'boolean'],
                    'format_type' => ['nullable', 'string', 'max:60'],
                    'status' => $statusRule,
                ],
                'uses_slug' => true,
                'slug_mode' => 'morph',
                'slug_source' => 'name',
                'screen' => 'post',
            ],
            [
                'key' => 'blog_categories',
                'group' => 'cms',
                'label' => 'Blog categories',
                'model' => Category::class,
                'plugin' => 'blog',
                'permissions' => [
                    'list' => 'categories.index',
                    'create' => 'categories.create',
                    'edit' => 'categories.edit',
                    'delete' => 'categories.destroy',
                ],
                'searchable_columns' => ['name'],
                'filterable_columns' => ['status' => ['published', 'draft', 'pending'], 'parent_id' => null],
                'sortable_columns' => ['id', 'name', 'order', 'created_at'],
                'writable_fields' => [
                    'name' => ['required', 'string', 'max:255'],
                    'description' => ['nullable', 'string', 'max:400'],
                    'parent_id' => ['nullable', 'integer', 'min:1'],
                    'icon' => ['nullable', 'string', 'max:255'],
                    'is_featured' => ['sometimes', 'boolean'],
                    'order' => ['sometimes', 'integer', 'min:0'],
                    'status' => $statusRule,
                ],
                'uses_slug' => true,
                'slug_mode' => 'morph',
                'slug_source' => 'name',
                'screen' => 'category',
            ],
            [
                'key' => 'blog_tags',
                'group' => 'cms',
                'label' => 'Blog tags',
                'model' => Tag::class,
                'plugin' => 'blog',
                'permissions' => [
                    'list' => 'tags.index',
                    'create' => 'tags.create',
                    'edit' => 'tags.edit',
                    'delete' => 'tags.destroy',
                ],
                'searchable_columns' => ['name'],
                'filterable_columns' => ['status' => ['published', 'draft', 'pending']],
                'sortable_columns' => ['id', 'name', 'created_at'],
                'writable_fields' => [
                    'name' => ['required', 'string', 'max:255'],
                    'description' => ['nullable', 'string', 'max:400'],
                    'status' => $statusRule,
                ],
                'uses_slug' => true,
                'slug_mode' => 'morph',
                'slug_source' => 'name',
                'screen' => 'tag',
            ],
            [
                'key' => 'faqs',
                'group' => 'cms',
                'label' => 'FAQ entries',
                'model' => Faq::class,
                'plugin' => 'faq',
                'permissions' => [
                    'list' => 'faq.index',
                    'create' => 'faq.create',
                    'edit' => 'faq.edit',
                    'delete' => 'faq.destroy',
                ],
                'searchable_columns' => ['question', 'answer'],
                'filterable_columns' => ['status' => ['published', 'draft', 'pending'], 'category_id' => null],
                'sortable_columns' => ['id', 'question', 'created_at'],
                'writable_fields' => [
                    'question' => ['required', 'string', 'max:255'],
                    'answer' => ['nullable', 'string'],
                    'category_id' => ['nullable', 'integer', 'min:1'],
                    'status' => $statusRule,
                ],
            ],
            [
                'key' => 'faq_categories',
                'group' => 'cms',
                'label' => 'FAQ categories',
                'model' => FaqCategory::class,
                'plugin' => 'faq',
                'permissions' => [
                    'list' => 'faq_category.index',
                    'create' => 'faq_category.create',
                    'edit' => 'faq_category.edit',
                    'delete' => 'faq_category.destroy',
                ],
                'searchable_columns' => ['name'],
                'filterable_columns' => ['status' => ['published', 'draft', 'pending']],
                'sortable_columns' => ['id', 'name', 'order', 'created_at'],
                'writable_fields' => [
                    'name' => ['required', 'string', 'max:255'],
                    'description' => ['nullable', 'string', 'max:400'],
                    'order' => ['sometimes', 'integer', 'min:0'],
                    'status' => $statusRule,
                ],
            ],
            [
                'key' => 'simple_sliders',
                'group' => 'cms',
                'label' => 'Simple sliders',
                'model' => SimpleSlider::class,
                'plugin' => 'simple-slider',
                'permissions' => [
                    'list' => 'simple-slider.index',
                    'create' => 'simple-slider.create',
                    'edit' => 'simple-slider.edit',
                    'delete' => 'simple-slider.destroy',
                ],
                'searchable_columns' => ['name', 'key'],
                'filterable_columns' => ['status' => ['published', 'draft', 'pending']],
                'sortable_columns' => ['id', 'name', 'created_at'],
                'writable_fields' => [
                    'name' => ['required', 'string', 'max:255'],
                    'key' => ['nullable', 'string', 'max:255'],
                    'description' => ['nullable', 'string', 'max:400'],
                    'status' => $statusRule,
                ],
            ],
            [
                'key' => 'simple_slider_items',
                'group' => 'cms',
                'label' => 'Simple slider items',
                'model' => SimpleSliderItem::class,
                'plugin' => 'simple-slider',
                'permissions' => [
                    'list' => 'simple-slider-item.index',
                    'create' => 'simple-slider-item.create',
                    'edit' => 'simple-slider-item.edit',
                    'delete' => 'simple-slider-item.destroy',
                ],
                'searchable_columns' => ['title'],
                'filterable_columns' => ['simple_slider_id' => null],
                'sortable_columns' => ['id', 'title', 'order', 'created_at'],
                'writable_fields' => [
                    'title' => ['required', 'string', 'max:255'],
                    'description' => ['nullable', 'string', 'max:400'],
                    'link' => ['nullable', 'string', 'max:255'],
                    'image' => ['nullable', 'string', 'max:255'],
                    'order' => ['sometimes', 'integer', 'min:0'],
                    'simple_slider_id' => ['required', 'integer', 'min:1'],
                ],
            ],
            [
                'key' => 'ads',
                'group' => 'cms',
                'label' => 'Advertisements',
                'model' => Ads::class,
                'plugin' => 'ads',
                'permissions' => [
                    'list' => 'ads.index',
                    'create' => 'ads.create',
                    'edit' => 'ads.edit',
                    'delete' => 'ads.destroy',
                ],
                'searchable_columns' => ['name', 'key'],
                'filterable_columns' => ['status' => ['published', 'draft', 'pending'], 'location' => null, 'ads_type' => null],
                'sortable_columns' => ['id', 'name', 'order', 'created_at'],
                'writable_fields' => [
                    'name' => ['required', 'string', 'max:255'],
                    'key' => ['nullable', 'string', 'max:255'],
                    'status' => $statusRule,
                    'open_in_new_tab' => ['sometimes', 'boolean'],
                    'expired_at' => ['nullable', 'date'],
                    'location' => ['nullable', 'string', 'max:255'],
                    'image' => ['nullable', 'string', 'max:255'],
                    'tablet_image' => ['nullable', 'string', 'max:255'],
                    'mobile_image' => ['nullable', 'string', 'max:255'],
                    'url' => ['nullable', 'string', 'max:1000'],
                    'order' => ['sometimes', 'integer', 'min:0'],
                    'ads_type' => ['nullable', 'string', 'max:60'],
                    'google_adsense_slot_id' => ['nullable', 'string', 'max:255'],
                ],
            ],
            [
                'key' => 'contacts',
                'group' => 'cms',
                'label' => 'Contact messages',
                'model' => Contact::class,
                'plugin' => 'contact',
                'permissions' => [
                    'list' => 'contacts.index',
                    'create' => null,
                    'edit' => 'contacts.edit',
                    'delete' => 'contacts.destroy',
                ],
                'searchable_columns' => ['name', 'email', 'subject'],
                'filterable_columns' => ['status' => ['read', 'unread']],
                'sortable_columns' => ['id', 'name', 'created_at'],
                'writable_fields' => [
                    'status' => ['required', 'string', 'in:read,unread'],
                ],
                'untrusted_fields' => ['name', 'email', 'subject', 'content', 'address'],
            ],
            [
                'key' => 'contact_replies',
                'group' => 'cms',
                'label' => 'Contact replies',
                'model' => ContactReply::class,
                'plugin' => 'contact',
                'permissions' => [
                    'list' => 'contacts.index',
                    'create' => 'contacts.edit',
                    'edit' => 'contacts.edit',
                    'delete' => 'contacts.destroy',
                ],
                'searchable_columns' => ['message'],
                'filterable_columns' => ['contact_id' => null],
                'sortable_columns' => ['id', 'created_at'],
                'writable_fields' => [
                    'message' => ['required', 'string'],
                    'contact_id' => ['required', 'integer', 'min:1'],
                ],
            ],
            [
                'key' => 'newsletters',
                'group' => 'cms',
                'label' => 'Newsletter subscribers',
                'model' => Newsletter::class,
                'plugin' => 'newsletter',
                'permissions' => [
                    'list' => 'newsletter.index',
                    'create' => null,
                    'edit' => null,
                    'delete' => 'newsletter.destroy',
                ],
                'searchable_columns' => ['email', 'name'],
                'filterable_columns' => ['status' => ['subscribed', 'unsubscribed']],
                'sortable_columns' => ['id', 'email', 'created_at'],
                'writable_fields' => [],
                'untrusted_fields' => ['name'],
            ],

            // -----------------------------------------------------------------
            // URLs & Locations
            // -----------------------------------------------------------------
            [
                'key' => 'url_redirects',
                'group' => 'urls',
                'label' => 'URL redirects',
                'model' => UrlRedirector::class,
                'plugin' => 'url-redirector',
                'permissions' => [
                    'list' => 'url-redirector.index',
                    'create' => 'url-redirector.create',
                    'edit' => 'url-redirector.edit',
                    'delete' => 'url-redirector.destroy',
                ],
                'searchable_columns' => ['original', 'target'],
                'filterable_columns' => [],
                'sortable_columns' => ['id', 'original', 'visits', 'created_at'],
                'writable_fields' => [
                    'original' => ['required', 'string', 'max:255'],
                    'target' => ['required', 'string', 'max:255'],
                ],
            ],
            [
                'key' => 'short_urls',
                'group' => 'urls',
                'label' => 'Short URLs',
                'model' => UrlShortener::class,
                'plugin' => 'url-shortener',
                'permissions' => [
                    'list' => 'url_shortener.index',
                    'create' => 'url_shortener.create',
                    'edit' => 'url_shortener.edit',
                    'delete' => 'url_shortener.destroy',
                ],
                'searchable_columns' => ['long_url', 'short_url'],
                'filterable_columns' => ['status' => ['published', 'draft', 'pending']],
                'sortable_columns' => ['id', 'created_at'],
                'writable_fields' => [
                    'long_url' => ['required', 'string', 'max:2048'],
                    'short_url' => ['nullable', 'string', 'max:255'],
                    'status' => $statusRule,
                ],
            ],
            [
                'key' => 'countries',
                'group' => 'locations',
                'label' => 'Countries',
                'model' => Country::class,
                'plugin' => 'location',
                'permissions' => [
                    'list' => 'country.index',
                    'create' => 'country.create',
                    'edit' => 'country.edit',
                    'delete' => 'country.destroy',
                ],
                'searchable_columns' => ['name', 'code', 'nationality'],
                'filterable_columns' => ['status' => ['published', 'draft', 'pending'], 'is_default' => null],
                'sortable_columns' => ['id', 'name', 'order', 'created_at'],
                'writable_fields' => [
                    'name' => ['required', 'string', 'max:120'],
                    'nationality' => ['nullable', 'string', 'max:120'],
                    'code' => ['nullable', 'string', 'max:10'],
                    'order' => ['sometimes', 'integer', 'min:0'],
                    'is_default' => ['sometimes', 'boolean'],
                    'status' => $statusRule,
                    'image' => ['nullable', 'string', 'max:255'],
                ],
            ],
            [
                'key' => 'states',
                'group' => 'locations',
                'label' => 'States',
                'model' => State::class,
                'plugin' => 'location',
                'permissions' => [
                    'list' => 'state.index',
                    'create' => 'state.create',
                    'edit' => 'state.edit',
                    'delete' => 'state.destroy',
                ],
                'searchable_columns' => ['name', 'abbreviation'],
                'filterable_columns' => ['status' => ['published', 'draft', 'pending'], 'country_id' => null],
                'sortable_columns' => ['id', 'name', 'order', 'created_at'],
                'writable_fields' => [
                    'name' => ['required', 'string', 'max:120'],
                    'abbreviation' => ['nullable', 'string', 'max:20'],
                    'country_id' => ['nullable', 'integer', 'min:1'],
                    'slug' => ['nullable', 'string', 'max:255'],
                    'image' => ['nullable', 'string', 'max:255'],
                    'order' => ['sometimes', 'integer', 'min:0'],
                    'is_default' => ['sometimes', 'boolean'],
                    'status' => $statusRule,
                ],
                'uses_slug' => true,
                'slug_mode' => 'column',
                'slug_source' => 'name',
            ],
            [
                'key' => 'cities',
                'group' => 'locations',
                'label' => 'Cities',
                'model' => City::class,
                'plugin' => 'location',
                'permissions' => [
                    'list' => 'city.index',
                    'create' => 'city.create',
                    'edit' => 'city.edit',
                    'delete' => 'city.destroy',
                ],
                'searchable_columns' => ['name', 'zip_code'],
                'filterable_columns' => ['status' => ['published', 'draft', 'pending'], 'country_id' => null, 'state_id' => null],
                'sortable_columns' => ['id', 'name', 'order', 'created_at'],
                'writable_fields' => [
                    'name' => ['required', 'string', 'max:120'],
                    'state_id' => ['nullable', 'integer', 'min:1'],
                    'country_id' => ['nullable', 'integer', 'min:1'],
                    'record_id' => ['nullable', 'integer', 'min:0'],
                    'zip_code' => ['nullable', 'string', 'max:20'],
                    'slug' => ['nullable', 'string', 'max:255'],
                    'image' => ['nullable', 'string', 'max:255'],
                    'order' => ['sometimes', 'integer', 'min:0'],
                    'is_default' => ['sometimes', 'boolean'],
                    'status' => $statusRule,
                ],
                'uses_slug' => true,
                'slug_mode' => 'column',
                'slug_source' => 'name',
            ],

            // -----------------------------------------------------------------
            // B2B & Vendora modules
            // -----------------------------------------------------------------
            [
                'key' => 'auctions',
                'group' => 'b2b',
                'label' => 'Auctions',
                'model' => Auction::class,
                'plugin' => 'auction',
                'permissions' => [
                    'list' => 'auction.index',
                    'create' => 'auction.create',
                    'edit' => 'auction.edit',
                    'delete' => 'auction.destroy',
                ],
                'searchable_columns' => ['name', 'description', 'location'],
                'filterable_columns' => [
                    'status' => ['draft', 'pending', 'active', 'ended', 'sold', 'cancelled'],
                    'condition' => null,
                    'seller_type' => null,
                    'store_id' => null,
                    'product_id' => null,
                ],
                'sortable_columns' => ['id', 'name', 'start_time', 'end_time', 'current_bid', 'created_at'],
                'default_sort' => ['end_time', 'asc'],
                // Money-deciding columns (starting_price, current_bid, winner_id, winning_bid,
                // bid_count) are deliberately NOT writable: auction rules are server-side (H12).
                // starting_price is accepted only on create: the opening price is
                // configuration, but changing it after bids exist would rewrite a
                // running auction (H12). current_bid, winner_id, winning_bid and
                // bid_count stay non-writable everywhere.
                'create_only_fields' => [
                    'starting_price' => ['sometimes', 'numeric', 'min:0'],
                ],
                'writable_fields' => [
                    'name' => ['required', 'string', 'max:255'],
                    'slug' => ['nullable', 'string', 'max:255'],
                    'description' => ['nullable', 'string'],
                    'content' => ['nullable', 'string'],
                    'image' => ['nullable', 'string', 'max:255'],
                    'images' => ['nullable', 'array'],
                    'condition' => ['nullable', 'string', 'max:60'],
                    'location' => ['nullable', 'string', 'max:255'],
                    'shipping_available' => ['sometimes', 'boolean'],
                    'shipping_cost' => ['sometimes', 'numeric', 'min:0'],
                    'auto_extend' => ['sometimes', 'boolean'],
                    'extend_minutes' => ['sometimes', 'integer', 'min:0'],
                    'min_bid_increment' => ['sometimes', 'numeric', 'min:0'],
                    'start_time' => ['nullable', 'date'],
                    'end_time' => ['nullable', 'date'],
                    'status' => ['sometimes', 'string', 'in:draft,pending,active,ended,sold,cancelled'],
                ],
                'untrusted_fields' => ['description', 'name'],
                'uses_slug' => true,
                'slug_mode' => 'column',
                'slug_source' => 'name',
            ],
            [
                'key' => 'auction_bids',
                'group' => 'b2b',
                'label' => 'Auction bids',
                'model' => AuctionBid::class,
                'plugin' => 'auction',
                'permissions' => [
                    'list' => 'auction.index',
                    'create' => null,
                    'edit' => null,
                    'delete' => null,
                ],
                'searchable_columns' => [],
                'filterable_columns' => ['auction_id' => null, 'customer_id' => null, 'is_winning' => null],
                'sortable_columns' => ['id', 'amount', 'created_at'],
                'default_sort' => ['created_at', 'desc'],
                'writable_fields' => [],
                'read_only' => true,
            ],
            [
                'key' => 'rfqs',
                'group' => 'b2b',
                'label' => 'Requests for quotation',
                'model' => Rfq::class,
                'plugin' => 'rfq',
                'permissions' => [
                    'list' => 'rfq.index',
                    'create' => 'rfq.create',
                    'edit' => 'rfq.edit',
                    'delete' => 'rfq.destroy',
                ],
                'searchable_columns' => ['reference_number', 'title', 'company_name', 'contact_email'],
                'filterable_columns' => [
                    'status' => ['draft', 'published', 'closed', 'awarded', 'cancelled'],
                    'category_id' => null,
                    'customer_id' => null,
                ],
                'sortable_columns' => ['id', 'title', 'created_at', 'expires_at'],
                'default_sort' => ['created_at', 'desc'],
                // awarded_quote_id is never writable: award decisions stay in the plugin (H12).
                'writable_fields' => [
                    'title' => ['required', 'string', 'max:255'],
                    'description' => ['nullable', 'string'],
                    'company_name' => ['nullable', 'string', 'max:255'],
                    'contact_person' => ['nullable', 'string', 'max:255'],
                    'contact_email' => ['nullable', 'email', 'max:255'],
                    'contact_phone' => ['nullable', 'string', 'max:30'],
                    'quantity' => ['nullable', 'integer', 'min:1'],
                    'quantity_unit' => ['nullable', 'string', 'max:60'],
                    'currency' => ['nullable', 'string', 'max:10'],
                    'delivery_location' => ['nullable', 'string', 'max:255'],
                    'required_by' => ['nullable', 'date'],
                    'shipping_terms' => ['nullable', 'string', 'max:255'],
                    'notes' => ['nullable', 'string'],
                    'expires_at' => ['nullable', 'date'],
                    'status' => ['sometimes', 'string', 'in:draft,published,closed,cancelled'],
                ],
                'untrusted_fields' => ['title', 'description', 'notes', 'company_name', 'contact_person'],
            ],
            [
                'key' => 'rfq_quotes',
                'group' => 'b2b',
                'label' => 'RFQ quotes',
                'model' => RfqQuote::class,
                'plugin' => 'rfq',
                'permissions' => [
                    'list' => 'rfq.quotes.index',
                    'create' => null,
                    'edit' => null,
                    'delete' => null,
                ],
                'searchable_columns' => ['notes'],
                'filterable_columns' => [
                    'status' => ['pending', 'submitted', 'shortlisted', 'accepted', 'rejected'],
                    'rfq_id' => null,
                    'store_id' => null,
                ],
                'sortable_columns' => ['id', 'total_price', 'created_at'],
                'default_sort' => ['created_at', 'desc'],
                'writable_fields' => [],
                'read_only' => true,
                'untrusted_fields' => ['notes', 'feedback'],
            ],
            [
                'key' => 'fob_request_quotes',
                'group' => 'b2b',
                'label' => 'Product quote requests',
                'model' => RequestQuote::class,
                'plugin' => 'fob-request-quote',
                'permissions' => [
                    'list' => 'request-quote.index',
                    'create' => null,
                    'edit' => 'request-quote.index',
                    'delete' => 'request-quote.destroy',
                ],
                'searchable_columns' => ['name', 'email', 'company'],
                'filterable_columns' => ['status' => ['pending', 'processing', 'completed'], 'product_id' => null],
                'sortable_columns' => ['id', 'created_at'],
                'default_sort' => ['created_at', 'desc'],
                'writable_fields' => [
                    'status' => ['sometimes', 'string', 'in:pending,processing,completed'],
                    'admin_notes' => ['nullable', 'string'],
                ],
                'untrusted_fields' => ['name', 'email', 'phone', 'company', 'message'],
            ],

            // -----------------------------------------------------------------
            // Ecommerce metadata & specifications
            // -----------------------------------------------------------------
            [
                'key' => 'product_categories',
                'group' => 'ecommerce',
                'label' => 'Product categories',
                'model' => ProductCategory::class,
                'plugin' => 'ecommerce',
                'permissions' => [
                    'list' => 'product-categories.index',
                    'create' => 'product-categories.create',
                    'edit' => 'product-categories.edit',
                    'delete' => 'product-categories.destroy',
                ],
                'searchable_columns' => ['name', 'description'],
                'filterable_columns' => ['status' => ['published', 'draft', 'pending'], 'parent_id' => null],
                'sortable_columns' => ['id', 'name', 'order', 'created_at'],
                'writable_fields' => [
                    'name' => ['required', 'string', 'max:255'],
                    'parent_id' => ['nullable', 'integer', 'min:1'],
                    'description' => ['nullable', 'string', 'max:400'],
                    'order' => ['sometimes', 'integer', 'min:0'],
                    'status' => $statusRule,
                    'image' => ['nullable', 'string', 'max:255'],
                    'is_featured' => ['sometimes', 'boolean'],
                    'icon' => ['nullable', 'string', 'max:255'],
                    'icon_image' => ['nullable', 'string', 'max:255'],
                ],
                'uses_slug' => true,
                'slug_mode' => 'morph',
                'slug_source' => 'name',
                'screen' => 'product-category',
            ],
            [
                'key' => 'product_brands',
                'group' => 'ecommerce',
                'label' => 'Brands',
                'model' => Brand::class,
                'plugin' => 'ecommerce',
                'permissions' => [
                    'list' => 'brands.index',
                    'create' => 'brands.create',
                    'edit' => 'brands.edit',
                    'delete' => 'brands.destroy',
                ],
                'searchable_columns' => ['name'],
                'filterable_columns' => ['status' => ['published', 'draft', 'pending']],
                'sortable_columns' => ['id', 'name', 'order', 'created_at'],
                'writable_fields' => [
                    'name' => ['required', 'string', 'max:255'],
                    'website' => ['nullable', 'string', 'max:255'],
                    'logo' => ['nullable', 'string', 'max:255'],
                    'description' => ['nullable', 'string', 'max:400'],
                    'order' => ['sometimes', 'integer', 'min:0'],
                    'is_featured' => ['sometimes', 'boolean'],
                    'status' => $statusRule,
                ],
                'uses_slug' => true,
                'slug_mode' => 'morph',
                'slug_source' => 'name',
                'screen' => 'brand',
            ],
            [
                'key' => 'product_tags',
                'group' => 'ecommerce',
                'label' => 'Product tags',
                'model' => ProductTag::class,
                'plugin' => 'ecommerce',
                'permissions' => [
                    'list' => 'product-tag.index',
                    'create' => 'product-tag.create',
                    'edit' => 'product-tag.edit',
                    'delete' => 'product-tag.destroy',
                ],
                'searchable_columns' => ['name'],
                'filterable_columns' => ['status' => ['published', 'draft', 'pending']],
                'sortable_columns' => ['id', 'name', 'created_at'],
                'writable_fields' => [
                    'name' => ['required', 'string', 'max:255'],
                    'description' => ['nullable', 'string', 'max:400'],
                    'status' => $statusRule,
                ],
            ],
            [
                'key' => 'product_collections',
                'group' => 'ecommerce',
                'label' => 'Product collections',
                'model' => ProductCollection::class,
                'plugin' => 'ecommerce',
                'permissions' => [
                    'list' => 'product-collections.index',
                    'create' => 'product-collections.create',
                    'edit' => 'product-collections.edit',
                    'delete' => 'product-collections.destroy',
                ],
                'searchable_columns' => ['name', 'description'],
                'filterable_columns' => ['status' => ['published', 'draft', 'pending']],
                'sortable_columns' => ['id', 'name', 'created_at'],
                'writable_fields' => [
                    'name' => ['required', 'string', 'max:255'],
                    'slug' => ['nullable', 'string', 'max:255'],
                    'description' => ['nullable', 'string'],
                    'image' => ['nullable', 'string', 'max:255'],
                    'status' => $statusRule,
                    'is_featured' => ['sometimes', 'boolean'],
                ],
                'uses_slug' => true,
                'slug_mode' => 'column',
                'slug_source' => 'name',
                'screen' => 'product-collection',
            ],
            [
                'key' => 'product_labels',
                'group' => 'ecommerce',
                'label' => 'Product labels',
                'model' => ProductLabel::class,
                'plugin' => 'ecommerce',
                'permissions' => [
                    'list' => 'product-label.index',
                    'create' => 'product-label.create',
                    'edit' => 'product-label.edit',
                    'delete' => 'product-label.destroy',
                ],
                'searchable_columns' => ['name'],
                'filterable_columns' => ['status' => ['published', 'draft', 'pending']],
                'sortable_columns' => ['id', 'name', 'created_at'],
                'writable_fields' => [
                    'name' => ['required', 'string', 'max:255'],
                    'color' => ['nullable', 'string', 'max:30'],
                    'text_color' => ['nullable', 'string', 'max:30'],
                    'status' => $statusRule,
                ],
            ],
            [
                'key' => 'product_reviews',
                'group' => 'ecommerce',
                'label' => 'Product reviews',
                'model' => Review::class,
                'plugin' => 'ecommerce',
                'permissions' => [
                    'list' => 'reviews.index',
                    'create' => 'reviews.create',
                    'edit' => 'reviews.publish',
                    'delete' => 'reviews.destroy',
                ],
                'searchable_columns' => ['customer_name', 'comment'],
                'filterable_columns' => [
                    'status' => ['published', 'draft', 'pending'],
                    'product_id' => null,
                    'star' => null,
                ],
                'sortable_columns' => ['id', 'star', 'created_at'],
                'default_sort' => ['created_at', 'desc'],
                'writable_fields' => [
                    'status' => ['required', 'string', 'in:published,draft,pending'],
                ],
                'redacted_fields' => ['customer_email'],
                'untrusted_fields' => ['customer_name', 'comment'],
            ],
            [
                'key' => 'discounts',
                'group' => 'ecommerce',
                'label' => 'Discounts and coupons',
                'model' => Discount::class,
                'plugin' => 'ecommerce',
                'permissions' => [
                    'list' => 'discounts.index',
                    'create' => 'discounts.create',
                    'edit' => 'discounts.edit',
                    'delete' => 'discounts.destroy',
                ],
                'searchable_columns' => ['title', 'code'],
                'filterable_columns' => ['type' => null, 'target' => null, 'code' => null],
                'sortable_columns' => ['id', 'title', 'created_at', 'end_date'],
                'default_sort' => ['created_at', 'desc'],
                'writable_fields' => [
                    'title' => ['required', 'string', 'max:255'],
                    'code' => ['nullable', 'string', 'max:60'],
                    'start_date' => ['nullable', 'date'],
                    'end_date' => ['nullable', 'date'],
                    'quantity' => ['nullable', 'integer', 'min:0'],
                    'value' => ['sometimes', 'numeric', 'min:0'],
                    'type' => ['sometimes', 'string', 'max:60'],
                    'type_option' => ['sometimes', 'string', 'max:60'],
                    'target' => ['sometimes', 'string', 'max:60'],
                    'min_order_price' => ['sometimes', 'numeric', 'min:0'],
                    'discount_on' => ['sometimes', 'string', 'max:60'],
                    'product_quantity' => ['nullable', 'integer', 'min:0'],
                    'can_use_with_promotion' => ['sometimes', 'boolean'],
                    'can_use_with_flash_sale' => ['sometimes', 'boolean'],
                    'apply_via_url' => ['sometimes', 'boolean'],
                    'display_at_checkout' => ['sometimes', 'boolean'],
                    'description' => ['nullable', 'string'],
                ],
            ],
            [
                'key' => 'spec_groups',
                'group' => 'ecommerce',
                'label' => 'Specification groups',
                'model' => SpecificationGroup::class,
                'plugin' => 'ecommerce',
                'permissions' => [
                    'list' => 'ecommerce.specification-groups.index',
                    'create' => 'ecommerce.specification-groups.create',
                    'edit' => 'ecommerce.specification-groups.edit',
                    'delete' => 'ecommerce.specification-groups.destroy',
                ],
                'searchable_columns' => ['name'],
                'filterable_columns' => [],
                'sortable_columns' => ['id', 'name', 'created_at'],
                'writable_fields' => [
                    'name' => ['required', 'string', 'max:255'],
                    'description' => ['nullable', 'string'],
                ],
            ],
            [
                'key' => 'spec_attributes',
                'group' => 'ecommerce',
                'label' => 'Specification attributes',
                'model' => SpecificationAttribute::class,
                'plugin' => 'ecommerce',
                'permissions' => [
                    'list' => 'ecommerce.specification-attributes.index',
                    'create' => 'ecommerce.specification-attributes.create',
                    'edit' => 'ecommerce.specification-attributes.edit',
                    'delete' => 'ecommerce.specification-attributes.destroy',
                ],
                'searchable_columns' => ['name', 'default_value'],
                'filterable_columns' => ['group_id' => null, 'type' => ['text', 'textarea', 'select', 'checkbox', 'radio']],
                'sortable_columns' => ['id', 'name', 'created_at'],
                'writable_fields' => [
                    'group_id' => ['required', 'integer', 'min:1'],
                    'name' => ['required', 'string', 'max:255'],
                    'type' => ['required', 'string', 'in:text,textarea,select,checkbox,radio'],
                    'options' => ['nullable', 'array'],
                    'default_value' => ['nullable', 'string'],
                ],
            ],
            [
                'key' => 'spec_tables',
                'group' => 'ecommerce',
                'label' => 'Specification tables',
                'model' => SpecificationTable::class,
                'plugin' => 'ecommerce',
                'permissions' => [
                    'list' => 'ecommerce.specification-tables.index',
                    'create' => 'ecommerce.specification-tables.create',
                    'edit' => 'ecommerce.specification-tables.edit',
                    'delete' => 'ecommerce.specification-tables.destroy',
                ],
                'searchable_columns' => ['name'],
                'filterable_columns' => [],
                'sortable_columns' => ['id', 'name', 'created_at'],
                'writable_fields' => [
                    'name' => ['required', 'string', 'max:255'],
                    'description' => ['nullable', 'string'],
                ],
            ],

            // -----------------------------------------------------------------
            // Read-only audit & payment visibility
            // -----------------------------------------------------------------
            [
                'key' => 'payments',
                'group' => 'audit',
                'label' => 'Payments',
                'model' => Payment::class,
                'plugin' => 'payment',
                'permissions' => [
                    'list' => 'payment.index',
                    'create' => null,
                    'edit' => null,
                    'delete' => null,
                ],
                'searchable_columns' => ['charge_id', 'description'],
                'filterable_columns' => [
                    'status' => ['pending', 'completed', 'refunding', 'refunded', 'fraud', 'failed', 'canceled'],
                    'payment_channel' => null,
                    'order_id' => null,
                ],
                'sortable_columns' => ['id', 'amount', 'created_at'],
                'default_sort' => ['created_at', 'desc'],
                'writable_fields' => [],
                'read_only' => true,
                // Gateway payloads can contain provider secrets/tokens.
                'redacted_fields' => ['metadata', 'charge_id'],
            ],
            [
                'key' => 'activity_logs',
                'group' => 'audit',
                'label' => 'Activity logs',
                'model' => AuditHistory::class,
                'plugin' => 'audit-log',
                'permissions' => [
                    'list' => 'audit-log.index',
                    'create' => null,
                    'edit' => null,
                    'delete' => 'audit-log.destroy',
                ],
                'searchable_columns' => ['module', 'action', 'reference_name'],
                'filterable_columns' => ['module' => null, 'action' => null, 'user_id' => null],
                'sortable_columns' => ['id', 'created_at'],
                'default_sort' => ['created_at', 'desc'],
                'writable_fields' => [],
                'read_only' => true,
                'redacted_fields' => ['ip_address', 'user_agent', 'request'],
            ],
            [
                'key' => 'mcp_audit_logs',
                'group' => 'audit',
                'label' => 'MCP audit logs',
                'model' => McpAuditLog::class,
                'plugin' => 'mcp-admin-api',
                'permissions' => [
                    'list' => null,
                    'create' => null,
                    'edit' => null,
                    'delete' => null,
                ],
                'searchable_columns' => ['route', 'target_type', 'request_id'],
                'filterable_columns' => ['method' => null, 'target_type' => null, 'http_status' => null],
                'sortable_columns' => ['id', 'created_at'],
                'default_sort' => ['created_at', 'desc'],
                'writable_fields' => [],
                'read_only' => true,
                'redacted_fields' => ['ip_address'],
            ],
        ];
    }
}
