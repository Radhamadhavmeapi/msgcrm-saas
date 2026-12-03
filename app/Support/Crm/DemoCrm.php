<?php

namespace App\Support\Crm;

use App\Models\Company;
use App\Models\Contact;
use App\Models\ContactTask;
use App\Models\Conversation;
use App\Models\Deal;
use App\Models\Pipeline;
use App\Models\Product;
use App\Models\Tag;
use App\Models\Workspace;

/** Demo CRM data for the dev seed (products, companies, deals in every stage, tasks, chat statuses). */
class DemoCrm
{
    public static function seed(Workspace $ws): void
    {
        if (Deal::exists()) {
            return;
        }
        $pipeline = Pipeline::ensureDefault()->load('stages');
        $stages = $pipeline->stages->values();
        $owners = $ws->users()->pluck('users.id')->all();
        $products = collect([
            ['Kaju katli (1 kg)', 'SW-KK1', 900, 5], ['Motichoor laddoo (1 kg)', 'SW-ML1', 650, 5], ['Diwali hamper – classic', 'HM-CL', 1499, 12],
            ['Diwali hamper – premium', 'HM-PR', 2999, 12], ['Corporate gift box', 'GB-CO', 1200, 18], ['Delivery (Mumbai)', 'DL-MUM', 150, 18],
        ])->map(fn ($p) => Product::create(['name' => $p[0], 'sku' => $p[1], 'price' => $p[2], 'tax_rate' => $p[3]]));
        $companies = collect(['Acme Logistics', 'Bluestone Interiors', 'Mehta & Sons', 'Nirvana Wellness'])->map(fn ($n) => Company::create(['name' => $n, 'gstin' => null]));
        $contacts = Contact::whereNull('opted_out_at')->orderBy('id')->limit(16)->get();
        $tag = Tag::first();
        $titles = ['Diwali hampers for staff', 'Corporate gifting order', 'Wedding sweets order', 'Monthly office sweets', 'Bulk laddoo order', 'Festive gift boxes', 'Client thank-you boxes', 'Store opening sweets'];
        $sources = ['whatsapp', 'link', 'qr', 'form', 'campaign', 'referral', 'widget', 'manual'];
        $wonReasons = ['Price', 'Fast response', 'Product fit'];
        $lostReasons = ['Too expensive', 'Chose a competitor', 'No response'];

        foreach ($contacts as $i => $c) {
            $stage = $stages[$i % $stages->count()];
            $company = $i % 3 === 0 ? $companies[$i % 4] : null;
            $company && $c->forceFill(['company_id' => $company->id, 'company' => $company->name])->saveQuietly();
            $created = now()->subDays(40 - $i * 2);
            $deal = Deal::create([
                'pipeline_id' => $pipeline->id, 'stage_id' => $stage->id, 'contact_id' => $c->id, 'company_id' => $company?->id,
                'owner_id' => $owners[$i % max(1, count($owners))] ?? null, 'title' => $titles[$i % count($titles)].($company ? ' – '.$company->name : ''),
                'value' => 0, 'currency' => 'INR', 'expected_close_on' => now()->addDays(($i % 6) * 9 - 5)->toDateString(), 'source' => $sources[$i % count($sources)],
                'status' => $stage->type, 'close_reason' => $stage->type === 'won' ? $wonReasons[$i % 3] : ($stage->type === 'lost' ? $lostReasons[$i % 3] : null),
                'stage_entered_at' => $created->copy()->addDays(3), 'closed_at' => $stage->type === 'open' ? null : now()->subDays($i % 20), 'position' => $i,
            ]);
            $deal->forceFill(['created_at' => $created])->saveQuietly();
            $items = [
                ['product_id' => $products[$i % 4 + 2]->id, 'name' => $products[$i % 4 + 2]->name, 'quantity' => 5 + ($i * 7) % 40, 'unit_price' => $products[$i % 4 + 2]->price, 'discount_pct' => $i % 2 ? 5 : 0, 'tax_rate' => $products[$i % 4 + 2]->tax_rate],
                ['product_id' => $products[5]->id, 'name' => $products[5]->name, 'quantity' => 1, 'unit_price' => 150, 'discount_pct' => 0, 'tax_rate' => 18],
            ];
            Deals::setItems($deal, $items);
            $deal->log('created', ['stage' => $pipeline->stages->first()->name, 'value' => (float) $deal->value]);
            $stage->sort > 0 && $deal->log($stage->type === 'won' ? 'won' : ($stage->type === 'lost' ? 'lost' : 'stage'), ['from' => $pipeline->stages->first()->name, 'to' => $stage->name, 'reason' => $deal->close_reason]);
            $tag && $i % 4 === 0 && $deal->tags()->attach($tag->id);
            if ($stage->type === 'open') {
                ContactTask::create(['contact_id' => $c->id, 'deal_id' => $deal->id, 'user_id' => $deal->owner_id, 'title' => $i % 2 ? 'Share the quotation on WhatsApp' : 'Send product photos',
                    'due_at' => now()->addHours(($i % 5) * 20 - 30), 'remind_at' => now()->addHours(($i % 5) * 20 - 30), 'reminded_at' => now()]);
            }
            $c->forceFill(['source' => $sources[$i % count($sources)] === 'referral' ? 'manual' : $sources[$i % count($sources)], 'last_incoming_at' => $c->last_message_at])->saveQuietly();
            LeadScore::recalc($c);
        }

        // Live Chat: a mix of statuses, SLA periods and ratings.
        Conversation::orderBy('id')->get()->each(function (Conversation $c, int $i) {
            $c->forceFill([
                'opened_at' => $c->last_message_at ?? now()->subHours($i + 1),
                'status' => ['open', 'open', 'pending', 'resolved', 'open', 'snoozed'][$i % 6],
                'snoozed_until' => $i % 6 === 5 ? now()->addHours(5) : null,
                'starred' => $i % 7 === 0,
                'first_response_seconds' => $i % 3 ? 300 + $i * 90 : null,
                'first_response_at' => $i % 3 ? now()->subHours($i) : null,
                'resolution_seconds' => $i % 6 === 3 ? 3600 * ($i % 5 + 1) : null,
                'csat_score' => $i % 6 === 3 ? 3 + $i % 3 : null,
                'csat_at' => $i % 6 === 3 ? now()->subDays($i % 9) : null,
                'resolved_at' => $i % 6 === 3 ? now()->subDays($i % 9) : null,
            ])->saveQuietly();
        });
    }
}
