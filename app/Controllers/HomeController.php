<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Core\Controller;
use App\Core\Request;
use App\Core\Response;
use App\Core\Settings;
use App\Models\Faq;
use App\Models\Order;
use App\Models\Plan;
use App\Models\Service;
use App\Models\Testimonial;
use App\Services\PaymentService;

/**
 * Homepage: the animated shelf window. Everything here is read through the
 * models so the page follows whatever the owner has actually published.
 */
final class HomeController extends Controller
{
    public function index(Request $request): Response
    {
        $services = new Service();
        $plans = new Plan();

        $catalogue = $services->catalogue();
        $featured = $plans->featured(8);
        $planTotal = $plans->browse([], 1, 1)['total'];

        return $this->view('pages.home', [
            'services' => array_slice($catalogue, 0, 8),
            'featured' => $featured,
            'testimonials' => (new Testimonial())->published(9),
            'faqs' => (new Faq())->published('', 6),
            'bestSellers' => (new Order())->bestSellers(4),
            'priceRange' => $plans->priceRange(),
            'stats' => $this->stats($catalogue, $planTotal),
            'planTotal' => $planTotal,
            'rating' => Settings::get('trust.rating', ''),
            'jsonLd' => $this->jsonLd($featured),
        ]);
    }

    /**
     * Counters are integers because app.js renders decimals with two places, and
     * "1,240+" reads better on a hero strip than "1,240.00". A zero counter is
     * omitted rather than presented as social proof.
     *
     * @param list<array<string, mixed>> $catalogue
     * @return list<array<string, mixed>>
     */
    private function stats(array $catalogue, int $planTotal): array
    {
        $stats = [];

        // Social-proof counters appear only when the owner has supplied a real
        // figure. A zero is not displayed as "0+" on the storefront.
        $orders = Settings::int('trust.orders_delivered', 0);
        if ($orders > 0) {
            $stats[] = [
                'label' => 'Orders delivered',
                'to' => $orders,
                'suffix' => '+',
                'note' => 'across Bangladesh',
            ];
        }

        $delivery = Settings::int('trust.delivery_minutes', 0);
        if ($delivery > 0) {
            $stats[] = [
                'label' => 'Average delivery',
                'to' => $delivery,
                'suffix' => ' min',
                'note' => 'during opening hours',
            ];
        }

        $stats[] = [
            'label' => 'Brands on the shelf',
            'to' => count($catalogue),
            'suffix' => '',
            'note' => 'streaming, music, AI and design',
        ];

        $stats[] = [
            'label' => 'Plans ready to buy',
            'to' => $planTotal,
            'suffix' => '',
            'note' => 'in 1, 3, 6 and 12-month tiers',
        ];

        return $stats;
    }

    /**
     * Organization + an ItemList of the plans the homepage actually shows.
     * JSON_HEX_TAG keeps a "</script>" inside a brand description harmless, which
     * is what lets the layout print this raw.
     *
     * @param list<array<string, mixed>> $featured
     */
    private function jsonLd(array $featured): string
    {
        $brand = Settings::get('brand.name', 'DexxozzBD');

        $items = [];
        $position = 0;

        foreach ($featured as $plan) {
            $position++;
            $serviceSlug = (string) ($plan['service_slug'] ?? '');

            $items[] = [
                '@type' => 'ListItem',
                'position' => $position,
                'item' => [
                    '@type' => 'Product',
                    'name' => trim((string) $plan['service_name'] . ' ' . (string) $plan['title']),
                    'brand' => ['@type' => 'Brand', 'name' => (string) $plan['service_name']],
                    'description' => (string) ($plan['service_name'] ?? '') . ' - ' . (string) $plan['title']
                        . ' (' . (int) $plan['duration_months'] . ' months)',
                    'offers' => [
                        '@type' => 'Offer',
                        'url' => route($serviceSlug === '' ? 'plans' : 'service.show', ['slug' => $serviceSlug]),
                        'price' => number_format((float) $plan['price'], 2, '.', ''),
                        'priceCurrency' => (string) app()->config('app.currency', 'BDT'),
                        'availability' => (int) ($plan['stock'] ?? -1) === 0
                            ? 'https://schema.org/SoldOut'
                            : 'https://schema.org/InStock',
                    ],
                ],
            ];
        }

        $organization = [
            '@type' => 'Organization',
            '@id' => route('home') . '#organization',
            'name' => $brand,
            'url' => route('home'),
            'description' => Settings::get('meta.description'),
            'slogan' => Settings::get('brand.tagline'),
            'areaServed' => 'BD',
        ];

        // Only advertise rails the checkout actually offers right now. The old
        // hardcoded list named payment methods that may not be configured.
        $accepted = [];

        foreach (PaymentService::available() as $method) {
            $label = trim((string) ($method['label'] ?? ''));

            if ($label !== '') {
                $accepted[] = $label;
            }
        }

        if ($accepted !== []) {
            $organization['paymentAccepted'] = implode(', ', array_unique($accepted));
        }

        // Never emit empty schema properties: Google reads them as a claim that
        // the shop has no contact details.
        $email = trim(Settings::get('contact.email'));
        if ($email !== '') {
            $organization['email'] = $email;
        }

        $phone = trim(Settings::get('contact.phone'));
        if ($phone !== '') {
            $organization['telephone'] = $phone;
        }

        $address = trim(Settings::get('contact.address'));
        if ($address !== '') {
            $organization['address'] = [
                '@type' => 'PostalAddress',
                'streetAddress' => $address,
                'addressCountry' => 'BD',
            ];
        }

        $graph = [
            $organization,
            [
                '@type' => 'ItemList',
                'name' => $brand . ' popular subscription plans',
                'itemListElement' => $items,
            ],
        ];

        $encoded = json_encode(
            ['@context' => 'https://schema.org', '@graph' => $graph],
            JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP
        );

        return $encoded === false ? '{}' : $encoded;
    }
}
