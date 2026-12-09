<?php

declare(strict_types=1);

use App\Core\Env;
use Phinx\Seed\AbstractSeed;

/**
 * Shop-wide settings.
 *
 * The seeder is intentionally non-destructive: it adds rows that are missing and
 * removes only the known demo placeholders written by older versions of this
 * file. A value the owner has already saved in the admin panel is never touched.
 *
 * Contact numbers, wallet numbers and trust figures come from .env. When an env
 * value is empty, no row is written, which lets the storefront hide the field
 * instead of printing a fake number.
 */
final class SettingsSeeder extends AbstractSeed
{
    public function getDependencies(): array
    {
        return [];
    }

    public function run(): void
    {
        $this->removeLegacyPlaceholders();

        $number = Env::get('WHATSAPP_NUMBER', '');
        $announcement = Env::get('ANNOUNCEMENT_TEXT', '');

        $settings = [
            ['general', 'brand.name', Env::get('APP_NAME', 'DexxozzBD')],
            ['general', 'brand.tagline', 'Premium subscriptions, delivered by hand.'],
            ['general', 'brand.logo', 'img/dexxoxxbd.jpeg'],
            ['general', 'meta.description', 'Buy streaming, music, AI and storage subscriptions at Bangladeshi prices, with hand-checked payments and human support.'],
            ['general', 'hero.title', 'Every premium app you actually use, at a Bangladeshi price.'],
            ['general', 'hero.subtitle', 'Pick a plan and pay with bKash or Nagad. We confirm the payment and send your account details on WhatsApp.'],
            ['general', 'announcement.active', $announcement === '' ? '0' : '1'],
            ['general', 'announcement.text', $announcement],
            ['general', 'footer.note', 'DexxozzBD is an independent reseller of publicly available subscription services. We are not affiliated with, or endorsed by, the brands listed here.'],

            ['whatsapp', 'whatsapp.enabled', $number === '' ? '0' : '1'],
            ['whatsapp', 'whatsapp.number', $number],
            ['whatsapp', 'whatsapp.agent_name', Env::get('WHATSAPP_AGENT_NAME', 'Support desk')],
            ['whatsapp', 'whatsapp.agent_role', Env::get('WHATSAPP_AGENT_ROLE', 'Order desk')],
            ['whatsapp', 'whatsapp.greeting', 'Hi! Need a hand choosing a plan?'],
            ['whatsapp', 'whatsapp.default_message', 'Hello, I want to order a subscription.'],
            ['whatsapp', 'whatsapp.hours', Env::get('WHATSAPP_HOURS', '')],
            ['whatsapp', 'whatsapp.quick_replies', 'Which plan suits me?|How fast is delivery?|How do I pay?'],

            ['payment', 'payment.bkash_number', Env::get('PAYMENT_BKASH_NUMBER', '')],
            ['payment', 'payment.nagad_number', Env::get('PAYMENT_NAGAD_NUMBER', '')],
            ['payment', 'payment.rocket_number', Env::get('PAYMENT_ROCKET_NUMBER', '')],
            ['payment', 'payment.bank_account', Env::get('PAYMENT_BANK_ACCOUNT', '')],
            ['payment', 'payment.instruction', 'Send the exact total, then paste the transaction ID. A person checks it against our statement before anything is marked paid.'],

            ['contact', 'contact.email', Env::get('CONTACT_EMAIL', '')],
            ['contact', 'contact.phone', Env::get('CONTACT_PHONE', '')],
            ['contact', 'contact.address', Env::get('CONTACT_ADDRESS', '')],

            ['trust', 'trust.guarantee', Env::get('TRUST_GUARANTEE', '')],
            ['trust', 'trust.delivery_minutes', Env::get('TRUST_DELIVERY_MINUTES', '0')],
            ['trust', 'trust.orders_delivered', Env::get('TRUST_ORDERS_DELIVERED', '0')],
            ['trust', 'trust.rating', Env::get('TRUST_RATING', '')],
            ['trust', 'trust.replacement_days', Env::get('TRUST_REPLACEMENT_DAYS', '0')],
            ['trust', 'trust.refund_days', Env::get('TRUST_REFUND_DAYS', '0')],

            ['checkout', 'order.pending_hold_minutes', '90'],
            ['checkout', 'checkout.allow_guest', '1'],
        ];

        $existing = [];

        foreach ($this->fetchAll('select `key` from settings') as $row) {
            $existing[(string) $row['key']] = true;
        }

        $rows = [];

        foreach ($settings as [$group, $key, $value]) {
            if ($value === '' || isset($existing[$key])) {
                continue;
            }

            $rows[] = [
                'key' => $key,
                'value' => $value,
                'group_name' => $group,
                'updated_at' => date('Y-m-d H:i:s'),
            ];
        }

        if ($rows !== []) {
            $this->table('settings')->insert($rows)->saveData();
        }
    }

    /**
     * Old seeds wrote test addresses and invented sales figures. This cleanup is
     * opt-in: a normal upgrade must leave every stored setting exactly as it was.
     * Set SEED_PURGE_LEGACY_PLACEHOLDERS=true (after a backup) to delete rows that
     * still hold one of those exact placeholder values. A value the owner edited
     * is never a match, so it is always left alone.
     */
    private function removeLegacyPlaceholders(): void
    {
        if (!$this->purgeLegacyEnabled()) {
            return;
        }

        $legacy = [
            'whatsapp.number' => ['8801700000000', '8801712345678'],
            'whatsapp.agent_name' => ['Rafi'],
            'whatsapp.hours' => ['Open 9:00 AM - 11:00 PM (Dhaka time), every day', '9:00 AM - 11:00 PM, every day (Dhaka time)'],
            'contact.email' => ['hello@dexxozzbd.example', 'support@dexxozzbd.test'],
            'contact.phone' => ['+880 1700-000000', '+880 1712-345678'],
            'contact.address' => ['Dhaka, Bangladesh', 'Level 4, Banani, Dhaka 1213'],
            'payment.bkash_number' => ['01700-000000', '01712-345678'],
            'payment.nagad_number' => ['01800-000000', '01812-345678'],
            'payment.rocket_number' => ['01900-000000', '01912-345678-1'],
            'payment.bank_account' => [
                'City Bank 1234 5678 9012 (DexxozzBD)',
                'City Bank Ltd, Dhaka branch - Account 1234 5678 9012 (DexxozzBD)',
            ],
            'hero.badge' => ['Trusted by 12,000+ subscribers', '12,400+ orders delivered across Bangladesh'],
            'announcement.text' => [
                'Instant delivery on orders before 11 PM - pay with bKash, Nagad or card.',
                'Instant delivery before 11 PM - bKash, Nagad, Rocket or card accepted.',
            ],
            'trust.guarantee' => ['7-day replacement on every personal plan'],
            'trust.orders_delivered' => ['12400'],
            'trust.rating' => ['4.8'],
        ];

        foreach ($legacy as $key => $values) {
            $placeholders = implode(', ', array_fill(0, count($values), '?'));
            $statement = $this->getAdapter()->getConnection()->prepare(
                'delete from settings where `key` = ? and `value` in (' . $placeholders . ')'
            );

            $statement->bindValue(1, $key, PDO::PARAM_STR);

            foreach ($values as $index => $value) {
                $statement->bindValue($index + 2, $value, PDO::PARAM_STR);
            }
            $statement->execute();
        }
    }

    private function purgeLegacyEnabled(): bool
    {
        return filter_var((string) Env::get('SEED_PURGE_LEGACY_PLACEHOLDERS', 'false'), FILTER_VALIDATE_BOOL);
    }
}
