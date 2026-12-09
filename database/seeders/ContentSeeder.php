<?php

declare(strict_types=1);

use App\Core\Env;
use Phinx\Seed\AbstractSeed;

/**
 * The answer page, and (only in demo mode) sample testimonials.
 *
 * FAQs are real production copy and are safe to seed on a live shop: existing
 * questions are left alone, while the unsupported claims written by older seeds
 * are removed first. Testimonials are social proof, so they are written only
 * when SEED_DEMO_DATA=true.
 */
final class ContentSeeder extends AbstractSeed
{
    public function getDependencies(): array
    {
        return [];
    }

    public function run(): void
    {
        $this->removeLegacyTestimonials();

        if ($this->demoEnabled()) {
            $this->seedTestimonials();
        }

        $this->seedFaqs();
    }

    private function seedTestimonials(): void
    {
        if ((int) $this->fetchRow('select count(*) as total from testimonials')['total'] > 0) {
            return;
        }

        $now = date('Y-m-d H:i:s');

        $testimonials = [
            ['Demo Customer A', 'Dhaka', 'Netflix Premium', 5, 'Paid in the evening and the login arrived on WhatsApp a few minutes later. The order page showed every step.'],
            ['Demo Customer B', 'Chattogram', 'Spotify Premium', 5, 'My playlists survived the switch, which was the only thing I cared about.'],
            ['Demo Customer C', 'Sylhet', 'Canva Pro', 5, 'They added my own email to the team, so all my designs stayed with me.'],
            ['Demo Customer D', 'Khulna', 'ChatGPT Plus', 4, 'The plan works as described. Support told me about the delay before I paid.'],
            ['Demo Customer E', 'Dhaka', 'YouTube Premium', 5, 'Bought a family plan with flatmates. Each account is separate.'],
            ['Demo Customer F', 'Rajshahi', 'Disney+ Hotstar', 5, 'Watched the whole series without a buffer.'],
            ['Demo Customer G', 'Narayanganj', 'Microsoft 365', 4, 'Installed on my laptop and phone the same day.'],
            ['Demo Customer H', 'Dhaka', 'Google One 2TB', 5, 'Storage landed on my own account the same evening.'],
            ['Demo Customer I', 'Barishal', 'Netflix Premium', 5, 'The replacement policy worked exactly as written when my first seat stopped.'],
            ['Demo Customer J', 'Comilla', 'Claude Pro', 4, 'Claude Pro on my own email, paid in taka.'],
        ];

        $sort = 0;
        $rows = [];

        foreach ($testimonials as [$name, $location, $service, $rating, $quote]) {
            $sort++;
            $rows[] = [
                'name' => $name,
                'location' => $location,
                'service_label' => $service,
                'rating' => $rating,
                'quote' => $quote,
                'sort_order' => $sort,
                'is_active' => 1,
                'created_at' => $now,
                'updated_at' => $now,
            ];
        }

        $this->table('testimonials')->insert($rows)->saveData();
    }

    private function seedFaqs(): void
    {
        $faqs = [
            ['How is this cheaper than paying for the subscription myself?', 'We buy the plan once, split its seats and charge a local price per seat. Your seat is part of a real subscription; it is not a shared password that changes every week.', 'pricing'],
            ['How do I pay?', 'Use the payment methods shown on the checkout page - bKash, Nagad, Rocket, bank transfer or card where available. Send the exact total, then paste the transaction ID. A person matches it against our statement before the order is marked paid.', 'payment'],
            ['How long until I get my account?', 'Most orders are handled during the opening hours shown on the contact page. Payment verification is manual, so the order page shows whether your payment is waiting, verified or delivered.', 'delivery'],
            ['Do I get my own login?', 'Personal plans come with the login described on the plan card. Change the password after the first sign-in where the service allows it. Family and multi-seat plans are separate accounts with their own profiles.', 'delivery'],
            ['Can I use it on my TV?', 'It depends on the plan and the brand. The device support and seat count are written on each plan card before you add it to the cart.', 'delivery'],
            ['What if the account stops working?', 'Send the order number on WhatsApp or through the contact form. We check the seat, then replace it or refund the unused days according to the refund policy. No forms and no arguing.', 'after-sales'],
            ['Is my money safe if you cannot deliver?', 'Nothing is marked paid until a person verifies the transaction. If we cannot source the plan you ordered, we offer the closest equivalent or refund the amount you paid, as described in the refund policy.', 'payment'],
            ['Do you keep my password?', 'Delivery notes are encrypted at rest and only the agent handling your order can open them. We ask you to change the password on first login. Never send your bKash or Nagad PIN.', 'security'],
            ['Can I upgrade in the middle of my term?', 'Message us the order number. If the higher plan is available, you pay the difference for the remaining days and we move the seat over.', 'after-sales'],
            ['Do you offer a student price?', 'Any active offer is shown at checkout. We do not publish a permanent student coupon unless one is actually configured in the shop.', 'pricing'],
            ['Which Netflix region do I get?', 'The plan card states what the seat includes. Catalogue and region availability can vary by plan, so read the plan note before checkout if a specific title matters to you.', 'delivery'],
            ['Can I cancel and get money back?', 'Before delivery you can cancel for a full refund. After delivery, the refund and replacement policy explains which faults are covered and how unused days are calculated.', 'after-sales'],
        ];

        $this->removeLegacyFaqs();
        $existing = [];

        foreach ($this->fetchAll('select question from faqs') as $row) {
            $existing[(string) $row['question']] = true;
        }

        $now = date('Y-m-d H:i:s');
        $sort = 0;
        $rows = [];

        foreach ($faqs as [$question, $answer, $category]) {
            $sort++;

            if (isset($existing[$question])) {
                continue;
            }

            $rows[] = [
                'question' => $question,
                'answer' => $answer,
                'category' => $category,
                'sort_order' => $sort,
                'is_active' => 1,
                'created_at' => $now,
                'updated_at' => $now,
            ];
        }

        if ($rows !== []) {
            $this->table('faqs')->insert($rows)->saveData();
        }
    }

    /**
     * The original seed promised a STUDENT15 coupon and minute-level delivery,
     * neither of which is guaranteed by the shop. Delete those exact questions
     * so an already-seeded install gets the corrected answers.
     */
    private function removeLegacyFaqs(): void
    {
        if (!$this->purgeLegacyEnabled()) {
            return;
        }

        $legacy = [
            'How long until I get my account?' => 'Most orders go out within 10 to 15 minutes between 9 AM and 11 PM. Outside those hours the queue is worked first thing in the morning, and the order page tells you where you are.',
            'What if the account stops working?' => 'Send us a WhatsApp message with the order number. Within the guarantee window we replace the account or refund the unused days. No forms, no arguing.',
            'Is my money safe if you cannot deliver?' => 'Yes. Nothing is marked paid until a human verifies the transaction, and if we cannot source the plan we refund the full amount the same day.',
            'Do you offer a student price?' => 'Yes, use the coupon STUDENT15 on any order above 500 taka. One use per email address.',
            'Can I cancel and get money back?' => 'Before we deliver, cancel any time from the order page for a full refund. After delivery, the guarantee covers replacement and unused days.',
        ];

        $statement = $this->getAdapter()->getConnection()->prepare(
            'delete from faqs where question = ? and answer = ?'
        );

        foreach ($legacy as $question => $answer) {
            $statement->execute([$question, $answer]);
        }
    }

    /**
     * Remove the exact quotes written by the old demo seeder. A testimonial the
     * owner created has a different quote and is never touched.
     */
    private function removeLegacyTestimonials(): void
    {
        if (!$this->purgeLegacyEnabled()) {
            return;
        }

        $quotes = [
            'Paid at 9:40 PM, login was in my WhatsApp by 9:52. I have used three sellers before and nobody was this fast.',
            'My playlists survived the switch, which is the only thing I cared about. Second month with them now.',
            'They added my own email to the Pro team, so all my designs are still mine. Took about fifteen minutes.',
            'GPT Plus works perfectly. Slightly long wait on Friday night because they had too many orders, and they told me the delay before I paid.',
            'Bought the family plan with three flatmates. Each account is separate, nobody is fighting over a profile.',
            'Watched the whole Bangladesh cricket series without a single buffer. Worth every taka.',
            'Office installed on my laptop and phone within the hour. Support replied on WhatsApp in minutes.',
            'Photos were about to run out of storage. 2TB landed on my account the same evening.',
            'The 7-day replacement promise is real. My first account got locked by Netflix, they swapped it the same day at no cost.',
            'Claude Pro on my own email. Price is much better than paying with a card I do not have.',
        ];

        $placeholders = implode(', ', array_fill(0, count($quotes), '?'));
        $statement = $this->getAdapter()->getConnection()->prepare(
            'delete from testimonials where quote in (' . $placeholders . ')'
        );

        foreach ($quotes as $index => $quote) {
            $statement->bindValue($index + 1, $quote, PDO::PARAM_STR);
        }

        $statement->execute();
    }

    private function demoEnabled(): bool
    {
        return filter_var((string) Env::get('SEED_DEMO_DATA', 'false'), FILTER_VALIDATE_BOOL);
    }

    /** Deletions of old demo copy are opt-in so an upgrade never alters saved data. */
    private function purgeLegacyEnabled(): bool
    {
        return filter_var((string) Env::get('SEED_PURGE_LEGACY_PLACEHOLDERS', 'false'), FILTER_VALIDATE_BOOL);
    }
}
