<?php

namespace Botble\AliExpressImporter\Services;

use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Symfony\Component\DomCrawler\Crawler;

class AliExpressScraper
{
    protected const USER_AGENT = 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/131.0.0.0 Safari/537.36';

    public function scrapeProduct(string $url): array
    {
        try {
            // Clean the URL first
            $url = $this->cleanUrl($url);

            // Add a small delay to appear more human-like
            usleep(rand(500000, 1500000)); // 0.5 to 1.5 seconds

            $response = Http::withOptions([
                'verify' => false,
                'curl' => [
                    CURLOPT_SSL_VERIFYPEER => false,
                    CURLOPT_SSL_VERIFYHOST => false,
                    CURLOPT_FOLLOWLOCATION => true,
                    CURLOPT_MAXREDIRS => 5,
                    CURLOPT_ENCODING => 'gzip, deflate, br',
                ],
            ])
                ->withHeaders([
                    'User-Agent' => self::USER_AGENT,
                    'Accept' => 'text/html,application/xhtml+xml,application/xml;q=0.9,image/avif,image/webp,image/apng,*/*;q=0.8',
                    'Accept-Language' => 'en-US,en;q=0.9',
                    'Accept-Encoding' => 'gzip, deflate, br',
                    'Connection' => 'keep-alive',
                    'Upgrade-Insecure-Requests' => '1',
                    'Sec-Fetch-Dest' => 'document',
                    'Sec-Fetch-Mode' => 'navigate',
                    'Sec-Fetch-Site' => 'none',
                    'Sec-Fetch-User' => '?1',
                    'Cache-Control' => 'max-age=0',
                    'DNT' => '1',
                    'Referer' => 'https://www.google.com/',
                ])
                ->timeout(90)
                ->connectTimeout(45)
                ->retry(2, 2000)
                ->get($url);

            if ($response->failed()) {
                throw new \Exception("Failed to fetch product page. HTTP Status: {$response->status()}");
            }

            $html = $response->body();

            // Try to extract from window.runParams first (most reliable)
            $productData = $this->extractFromRunParams($html);

            if (empty($productData['productId'])) {
                // Fallback to DOM parsing
                $crawler = new Crawler($html);
                $productData = $this->parseDOM($crawler);
            }

            // Fetch description data if available
            if (! empty($productData['descriptionUrl'])) {
                $descriptionData = $this->fetchDescriptionData($productData['descriptionUrl']);
                $productData['descriptionImages'] = array_merge(
                    $productData['descriptionImages'] ?? [],
                    $descriptionData['images'] ?? []
                );
                $productData['descriptionVideos'] = array_merge(
                    $productData['descriptionVideos'] ?? [],
                    $descriptionData['videos'] ?? []
                );
            }

            return $productData;
        } catch (\Exception $e) {
            Log::error('AliExpress scraper error: '.$e->getMessage(), [
                'url' => $url,
                'trace' => $e->getTraceAsString(),
            ]);

            throw new \Exception("Failed to scrape product: {$e->getMessage()}");
        }
    }

    protected function cleanUrl(string $url): string
    {
        // Parse the URL
        $parts = parse_url($url);

        if (! $parts) {
            return $url;
        }

        // Extract the path which contains the product ID
        $path = $parts['path'] ?? '';

        // Build clean URL
        $cleanUrl = ($parts['scheme'] ?? 'https').'://'.($parts['host'] ?? 'www.aliexpress.com').$path;

        // Only keep essential query parameters if any
        if (! empty($parts['query'])) {
            parse_str($parts['query'], $queryParams);
            $keepParams = [];

            // Keep only necessary parameters
            foreach (['pdp_npi', 'gatewayAdapt'] as $param) {
                if (isset($queryParams[$param])) {
                    $keepParams[$param] = $queryParams[$param];
                }
            }

            if (! empty($keepParams)) {
                $cleanUrl .= '?'.http_build_query($keepParams);
            }
        }

        return $cleanUrl;
    }

    public function processManualData(array $data): array
    {
        try {
            // Data is already parsed JSON from window.runParams
            return $this->extractDataFromRunParams($data);
        } catch (\Exception $e) {
            Log::error('Failed to process manual data: '.$e->getMessage());
            throw new \Exception("Failed to process product data: {$e->getMessage()}");
        }
    }

    protected function extractFromRunParams(string $html): array
    {
        $productData = [];

        // Try to find window.runParams or window.productInfoData
        if (preg_match('/window\.runParams\s*=\s*({.+?});/s', $html, $matches)) {
            $jsonData = $matches[1];
            $data = json_decode($jsonData, true);

            if ($data) {
                $productData = $this->extractDataFromRunParams($data);
            }
        }

        return $productData;
    }

    protected function extractDataFromRunParams(array $data): array
    {
        // Extract product ID
        $productId = $data['data']['productId']
            ?? $data['GLOBAL_DATA']['globalData']['productId']
            ?? $data['productInfoComponent']['id']
            ?? $data['field-common_3453']['fields']['productId']
            ?? $data['actionModule']['productId']
            ?? null;

        // Extract title
        $title = $data['data']['productTitle']
            ?? $data['PRODUCT_TITLE']['text']
            ?? $data['productInfoComponent']['subject']
            ?? $data['field-widget_3455']['fields']['subject']
            ?? $data['titleModule']['subject']
            ?? '';

        // Extract price
        $price = $data['data']['productPrice']
            ?? $data['PRICE']['minActivityAmount']['value']
            ?? $data['priceModule']['minActivityAmount']['value']
            ?? 0;

        // Extract images
        $images = $data['data']['productPhotos']
            ?? $data['HEADER_IMAGE_PC']['imgList']
            ?? $data['imageComponent']['imagePathList']
            ?? $data['field-main-image_3454']['fields']['imagePathList']
            ?? $data['imageModule']['imagePathList']
            ?? [];

        // Extract variant photos
        $variantPhotos = [];
        $skuList = $data['SKU']['skuProperties']
            ?? $data['skuComponent']['productSKUPropertyList']
            ?? $data['field-sku_3487']['fields']['productSKUPropertyList']
            ?? $data['skuModule']['productSKUPropertyList']
            ?? [];

        foreach ($skuList as $sku) {
            if (! empty($sku['skuPropertyValues'])) {
                foreach ($sku['skuPropertyValues'] as $value) {
                    if (! empty($value['skuPropertyImagePath'])) {
                        $variantPhotos[] = $value['skuPropertyImagePath'];
                    }
                }
            }
        }

        // Extract video data
        $videoUrl = $data['HEADER_IMAGE_PC']['productVideo']['videoPlayInfo']['webUrl']
            ?? $data['imageModule']['videoUrl']
            ?? $data['field-main-image_3454']['fields']['videoInfo']['videoUrl']
            ?? null;

        $videos = $videoUrl ? [$videoUrl] : [];

        // Extract description URL
        $descriptionUrl = $data['DESC']['pcDescUrl']
            ?? $data['productDescComponent']['descriptionUrl']
            ?? $data['field-widget_3455']['fields']['detailDesc']
            ?? $data['descriptionModule']['descriptionUrl']
            ?? null;

        return [
            'productId' => $productId,
            'title' => $title,
            'price' => (float) $price,
            'salePrice' => null,
            'images' => $this->normalizeImageUrls($images),
            'variantPhotos' => $this->normalizeImageUrls($variantPhotos),
            'variants' => [],
            'description' => '',
            'descriptionUrl' => $descriptionUrl,
            'descriptionImages' => [],
            'descriptionVideos' => [],
            'videos' => $this->normalizeImageUrls($videos),
        ];
    }

    protected function parseDOM(Crawler $crawler): array
    {
        try {
            // Extract product title
            $title = $crawler->filter('h1.product-title, h1[class*="Product_Name"], [class^="SnowProductDescription_ProductName"]')->first();
            $titleText = $title->count() > 0 ? trim($title->text()) : '';

            // Extract images
            $images = $crawler->filter('[class*="Gallery"] img, [class^="SnowProductGallery"] img')->each(function (Crawler $img) {
                $src = $img->attr('src') ?? $img->attr('data-src');

                return str_replace('_50x50.jpg', '', $src);
            });

            // Extract price
            $priceElement = $crawler->filter('.product-price-value, [class*="Price"]')->first();
            $price = $priceElement->count() > 0 ? $this->extractPrice($priceElement->text()) : 0;

            // Extract variant photos
            $variantPhotos = $crawler->filter('[class*="Sku"] img, [class*="Product_SkuValueBaseItem"] img')->each(function (Crawler $img) {
                $src = $img->attr('src') ?? $img->attr('data-src');

                return str_replace('_50x50.jpg', '', $src);
            });

            return [
                'productId' => $this->extractProductIdFromUrl($crawler->getUri()),
                'title' => $titleText,
                'price' => $price,
                'salePrice' => null,
                'images' => array_filter($images),
                'variantPhotos' => array_filter($variantPhotos),
                'variants' => [],
                'description' => '',
                'descriptionImages' => [],
                'descriptionVideos' => [],
                'videos' => [],
            ];
        } catch (\Exception $e) {
            Log::warning('DOM parsing failed: '.$e->getMessage());

            return [];
        }
    }

    protected function fetchDescriptionData(string $url): array
    {
        try {
            $response = Http::withoutVerifying()
                ->withHeaders(['User-Agent' => self::USER_AGENT])
                ->timeout(60)
                ->connectTimeout(30)
                ->retry(2, 1000)
                ->get($url);

            if ($response->failed()) {
                return ['images' => [], 'videos' => []];
            }

            $crawler = new Crawler($response->body());

            $images = $crawler->filter('img')->each(function (Crawler $img) {
                return $img->attr('src') ?? $img->attr('data-src');
            });

            $videos = $crawler->filter('video source, video')->each(function (Crawler $video) {
                return $video->attr('src') ?? $video->attr('data-src');
            });

            return [
                'images' => array_filter($images),
                'videos' => array_filter($videos),
            ];
        } catch (\Exception $e) {
            Log::warning('Failed to fetch description data: '.$e->getMessage());

            return ['images' => [], 'videos' => []];
        }
    }

    protected function normalizeImageUrls(array $urls): array
    {
        return array_map(function ($url) {
            if (empty($url)) {
                return null;
            }

            // Ensure HTTPS protocol
            if (! str_starts_with($url, 'http')) {
                $url = 'https:'.$url;
            }

            // Remove thumbnail suffixes
            $url = preg_replace('/_\d+x\d+\.(jpg|jpeg|png|webp)$/i', '.$1', $url);

            return $url;
        }, $urls);
    }

    protected function extractPrice(string $priceText): float
    {
        // Remove currency symbols and extract numeric value
        preg_match('/[\d,]+\.?\d*/', $priceText, $matches);
        if (! empty($matches[0])) {
            return (float) str_replace(',', '', $matches[0]);
        }

        return 0;
    }

    protected function extractProductIdFromUrl(string $url): ?string
    {
        // Extract product ID from AliExpress URL pattern
        if (preg_match('/\/item\/(\d+)\.html/i', $url, $matches)) {
            return $matches[1];
        }

        return null;
    }
}
