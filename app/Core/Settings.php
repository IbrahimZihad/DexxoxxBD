<?php

declare(strict_types=1);

namespace App\Core;

/**
 * Site settings stored in the database and editable from the admin panel, with
 * an in-code default for every key so a freshly migrated install still renders.
 */
final class Settings
{
    /** @var array<string, string>|null */
    private static ?array $cached = null;

    /**
     * Copy and behaviour that does not depend on the shop's real-world details.
     * Any value that identifies the business, promises a delivery time, or shows
     * social proof is supplied by env / the settings table instead, so a fresh
     * install never invents a phone number or a "12,000 orders" claim.
     */
    private const BASE_DEFAULTS = [
        'brand.name' => 'DexxozzBD',
        'brand.tagline' => 'Premium subscriptions, delivered by hand.',
        'brand.logo' => 'img/dexxoxxbd.jpeg',
        'meta.description' => 'Buy streaming, music, AI and storage subscriptions at Bangladeshi prices, with hand-checked payments and human support.',
        'whatsapp.enabled' => '1',
        'whatsapp.agent_name' => 'Support desk',
        'whatsapp.agent_role' => 'Order desk',
        'whatsapp.greeting' => 'Hi! Need help choosing a plan?',
        'whatsapp.default_message' => 'Hello, I would like to order a subscription.',
        'whatsapp.quick_replies' => 'Which plan suits me?|How long does delivery take?|How do I pay?',
        'payment.instruction' => 'Send the exact amount, then paste the transaction ID. We verify it by hand before marking the order paid.',
        'hero.title' => 'Every premium app you actually use, at a Bangladeshi price.',
        'hero.subtitle' => 'Pick a plan and pay with bKash or Nagad. We confirm the payment and send your account details on WhatsApp.',
        'announcement.active' => '0',
        'order.pending_hold_minutes' => '90',
        'checkout.allow_guest' => '1',
        'footer.note' => 'DexxozzBD is an independent reseller of publicly available subscription services. We are not affiliated with the brands we list.',
    ];

    /** @var array<string, string>|null */
    private static ?array $defaults = null;

    public static function all(): array
    {
        if (self::$cached !== null) {
            return self::$cached;
        }

        $stored = [];

        try {
            foreach (Database::select('select `key`, `value` from settings') as $row) {
                $stored[(string) $row['key']] = (string) $row['value'];
            }
        } catch (\Throwable $exception) {
            // A missing table during a first-run install must not take the whole
            // page down; defaults are enough to render.
            Logger::warning('settings_unavailable', ['reason' => $exception->getMessage()]);
        }

        return self::$cached = array_merge(self::defaults(), $stored);
    }

    public static function get(string $key, string $default = ''): string
    {
        $all = self::all();
        $value = $all[$key] ?? null;

        if ($value === null || $value === '') {
            return $default;
        }

        return (string) $value;
    }

    public static function bool(string $key): bool
    {
        return in_array(strtolower(trim(self::get($key, ''))), ['1', 'true', 'yes', 'on'], true);
    }

    public static function int(string $key, int $default = 0): int
    {
        $value = self::get($key, (string) $default);

        return is_numeric($value) ? (int) $value : $default;
    }

    /** @return list<string> */
    public static function list(string $key): array
    {
        $raw = self::get($key);
        if ($raw === '') {
            return [];
        }

        return array_values(array_filter(array_map('trim', explode('|', $raw)), static fn (string $v): bool => $v !== ''));
    }

    /**
     * The in-code defaults, with every real-world business value read from env.
     * Empty env values stay empty: callers can then hide a phone number or an
     * unconfigured payment rail instead of printing an invented placeholder.
     *
     * @return array<string, string>
     */
    public static function defaults(): array
    {
        if (self::$defaults !== null) {
            return self::$defaults;
        }

        return self::$defaults = array_merge(self::BASE_DEFAULTS, [
            'whatsapp.number' => Env::get('WHATSAPP_NUMBER', ''),
            'whatsapp.hours' => Env::get('WHATSAPP_HOURS', ''),
            'contact.email' => Env::get('CONTACT_EMAIL', ''),
            'contact.phone' => Env::get('CONTACT_PHONE', ''),
            'contact.address' => Env::get('CONTACT_ADDRESS', ''),
            'payment.bkash_number' => Env::get('PAYMENT_BKASH_NUMBER', ''),
            'payment.nagad_number' => Env::get('PAYMENT_NAGAD_NUMBER', ''),
            'payment.rocket_number' => Env::get('PAYMENT_ROCKET_NUMBER', ''),
            'payment.bank_account' => Env::get('PAYMENT_BANK_ACCOUNT', ''),
            'hero.badge' => Env::get('HERO_BADGE', ''),
            'announcement.text' => Env::get('ANNOUNCEMENT_TEXT', ''),
            'trust.guarantee' => Env::get('TRUST_GUARANTEE', ''),
            'trust.delivery_minutes' => Env::get('TRUST_DELIVERY_MINUTES', '0'),
            'trust.orders_delivered' => Env::get('TRUST_ORDERS_DELIVERED', '0'),
            'trust.rating' => Env::get('TRUST_RATING', ''),
            'trust.replacement_days' => Env::get('TRUST_REPLACEMENT_DAYS', '0'),
            'trust.refund_days' => Env::get('TRUST_REFUND_DAYS', '0'),
        ]);
    }

    public static function put(string $key, string $value): void
    {
        $existing = Database::selectOne('select `key` from settings where `key` = :key', [':key' => $key]);

        if ($existing === null) {
            Database::execute('insert into settings (`key`, `value`) values (:key, :value)', [':key' => $key, ':value' => $value]);
        } else {
            Database::execute('update settings set `value` = :value where `key` = :key', [':value' => $value, ':key' => $key]);
        }

        self::$cached = null;
    }

    public static function forgetCache(): void
    {
        self::$cached = null;
    }
}
