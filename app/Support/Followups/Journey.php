<?php

namespace App\Support\Followups;

use App\Jobs\ProcessFollowups;
use App\Models\FollowupMessage;
use App\Models\FollowupPerson;
use App\Models\Invoice;
use App\Models\MarketingLead;
use App\Models\Payment;
use App\Models\User;
use App\Models\WaNumber;
use App\Models\Workspace;
use App\Support\AdminAlerts\AdminAlerts;
use App\Support\Platform\PlatformWhatsApp;
use App\Support\Settings\Settings;
use App\Support\Time;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Str;
use InvalidArgumentException;

/**
 * Customer journey (Admin → Follow-ups → Journey): ten automatic onboarding steps on top of the Follow-ups engine
 * (its people, sender, throttle and history), kept apart from manual follow-ups and stage automation:
 * messages carry journey_step and never count as a follow-up (last contacted, tracker, automation stops).
 *
 *  - Triggers: sign-up (J1), qualified demo lead (J2), partner application (J3), payment success (J9) are instant;
 *    the scheduler (every minute) queues J4–J8 by their timing and J10 for payments still open after 30 min.
 *  - No backfill: only sign-ups / leads / payments after followups.journey_since (the deploy time).
 *  - Each step re-checks its condition when queued and again right before it goes (FollowupSender::journey()).
 *  - WhatsApp: opted-in people only (J9 / J10 also to people who signed up before the tick box, unless opted out);
 *    STOP turns it off; 09:00–20:00 IST; one non-instant step a day, never more than two journey messages a day.
 *  - E-mail always goes (branded, with an unsubscribe link), unless they unsubscribed.
 */
class Journey
{
    /** Steps that go the moment their event happens: exempt from "one a day", but never more than two in a day. */
    public const INSTANT = ['J1', 'J2', 'J3', 'J9'];

    /** Steps the scheduler queues for signed-up people whose journey started with J1. */
    public const TIMED = ['J4', 'J5', 'J6', 'J7', 'J8'];

    /** Test journeys (one test user): every step one minute after the previous one, J3 and J5 by e-mail only. */
    public const TEST_OFFSETS = ['J2' => 1, 'J3' => 2, 'J4' => 3, 'J5' => 3, 'J6' => 4, 'J7' => 5, 'J8' => 6, 'J9' => 7, 'J10' => 8];

    public const TEST_EMAIL_ONLY = ['J3', 'J5'];

    public const VARS = ['name', 'email', 'business', 'trial_end', 'trial_days', 'trial_ends_text', 'login_link', 'signup_link', 'connect_link', 'import_link', 'campaign_guide',
        'dashboard_tour', 'docs_link', 'partner_link', 'agreement_link', 'welcome_away_link', 'flow_guide', 'pay_upi_link', 'payment_link', 'plan', 'plan_until',
        'amount', 'invoice_number', 'invoice_link', 'support_email', 'coupon_code', 'offer_text', 'offer_ends'];

    // ---------------------------------------------------------------- steps and templates

    /**
     * Step definitions: trigger text, condition text, timing and the e-mail button's link variable.
     * timing: instant | after (minutes after the anchor) | at (a clock time, days after the anchor's date, IST).
     *
     * @return array<string, array{label: string, trigger: string, condition: string, timing: array{mode: string, minutes?: int, days?: int, time?: string}, anchor: string, button_link: string}>
     */
    public static function steps(): array
    {
        return [
            'J1' => ['label' => 'Welcome', 'trigger' => 'Sign-up', 'condition' => '–', 'timing' => ['mode' => 'instant'], 'anchor' => 'signup', 'button_link' => 'login_link'],
            'J2' => ['label' => 'Demo request thanks', 'trigger' => 'Website demo request (qualified)', 'condition' => 'Not signed up yet', 'timing' => ['mode' => 'instant'], 'anchor' => 'lead', 'button_link' => 'signup_link'],
            'J3' => ['label' => 'Partner application received', 'trigger' => 'Partner application', 'condition' => '–', 'timing' => ['mode' => 'instant'], 'anchor' => 'lead', 'button_link' => 'partner_link'],
            'J4' => ['label' => 'One step left', 'trigger' => 'After sign-up', 'condition' => 'WhatsApp number not connected, not paid', 'timing' => ['mode' => 'after', 'minutes' => 120], 'anchor' => 'signup', 'button_link' => 'connect_link'],
            'J5' => ['label' => "You're live", 'trigger' => 'After sign-up', 'condition' => 'WhatsApp number connected', 'timing' => ['mode' => 'after', 'minutes' => 120], 'anchor' => 'signup', 'button_link' => 'welcome_away_link'],
            'J6' => ['label' => 'Tip of the day', 'trigger' => 'Day after sign-up', 'condition' => 'On trial, not paid', 'timing' => ['mode' => 'at', 'days' => 1, 'time' => '10:00'], 'anchor' => 'signup', 'button_link' => 'flow_guide'],
            'J7' => ['label' => 'Trial ends today', 'trigger' => 'Trial-end day', 'condition' => 'Not paid', 'timing' => ['mode' => 'at', 'days' => 0, 'time' => '11:00'], 'anchor' => 'trial_end', 'button_link' => 'payment_link'],
            'J8' => ['label' => 'Limited offer', 'trigger' => 'Day after the trial ended', 'condition' => 'Not paid, Current offer on', 'timing' => ['mode' => 'at', 'days' => 1, 'time' => '11:00'], 'anchor' => 'trial_end', 'button_link' => 'payment_link'],
            'J9' => ['label' => 'Payment thank you', 'trigger' => 'Payment success', 'condition' => '–', 'timing' => ['mode' => 'instant'], 'anchor' => 'payment', 'button_link' => 'invoice_link'],
            'J10' => ['label' => 'Payment help', 'trigger' => 'Payment failed / pending', 'condition' => 'Still not paid', 'timing' => ['mode' => 'after', 'minutes' => 30], 'anchor' => 'payment', 'button_link' => 'payment_link'],
        ];
    }

    /**
     * Built-in copy. Rules: no calls, no "bulk", "official API" or "no ban"; short, *bold*, one main link per WhatsApp.
     * Every step has English and Hinglish (used when the person's language is Hindi).
     *
     * @return array<string, array<string, string>>
     */
    public static function defaultTemplates(): array
    {
        $help = "\n\nReply to this email if you get stuck. We're happy to help.";
        $helpHi = "\n\nKahin atak jaayein toh is email ka reply karein. Hum madad karenge.";
        $offer = Stages::templates()['limited_offer'] ?? Stages::defaults()['limited_offer'];

        return [
            'J1' => [
                'whatsapp' => "🎉 *Welcome to MsgCRM, {{name}}!*\n\nYour account is ready.\n*Login:* {{email}}\n*Free trial ends:* {{trial_end}}\n\n*Quick start in 3 steps*\n1. Connect your WhatsApp by QR\n2. Import your contacts\n3. Send your first campaign\n\nStart with step 1 👉 {{connect_link}}\n_(Guides for steps 2 and 3 are in your welcome email.)_\n\n📱 Get the app: login.msgcrm.in/app\n\n💡 Tip: new numbers are safest when they start slow. MsgCRM recommends a daily limit that grows over 2 weeks. You can change it anytime in Settings.\n\nReply here if you get stuck.",
                'whatsapp_hi' => "🎉 *MsgCRM mein swagat hai, {{name}}!*\n\nAapka account ready hai.\n*Login:* {{email}}\n*Free trial khatam:* {{trial_end}}\n\n*3 steps mein shuru karein*\n1. QR scan karke WhatsApp connect karein\n2. Apne contacts import karein\n3. Pehla campaign bhejein\n\nStep 1 yahan se 👉 {{connect_link}}\n_(Step 2 aur 3 ki guides welcome email mein hain.)_\n\n📱 App download karein: login.msgcrm.in/app\n\n💡 Tip: naye numbers dheere shuru karne par sabse safe rehte hain. MsgCRM ek daily limit recommend karta hai jo 2 hafton mein badhti hai. Aap ise kabhi bhi Settings mein badal sakte hain.\n\nKahin atak jaayein toh yahin reply karein.",
                'subject' => 'Welcome to MsgCRM, {{name}} 🎉',
                'subject_hi' => 'MsgCRM mein swagat hai, {{name}} 🎉',
                'email' => "Hi {{name}},\n\nWelcome to MsgCRM! Your account is ready.\n\nLogin email: {{email}}\nYour free trial ends on {{trial_end}}.\n\nYour quick start in 3 steps:\n1. Connect your WhatsApp by QR: {{connect_link}}\n2. Import your contacts: {{import_link}}\n3. Send your first campaign: {{campaign_guide}}\n\n📱 Get the app: login.msgcrm.in/app\n\nTip: new numbers are safest when they start slow. MsgCRM recommends a daily limit that grows over 2 weeks. You can change it anytime in Settings.".$help,
                'email_hi' => "Namaste {{name}},\n\nMsgCRM mein aapka swagat hai! Aapka account ready hai.\n\nLogin email: {{email}}\nAapka free trial {{trial_end}} ko khatam hoga.\n\n3 steps mein shuru karein:\n1. QR scan karke WhatsApp connect karein: {{connect_link}}\n2. Contacts import karein: {{import_link}}\n3. Pehla campaign bhejein: {{campaign_guide}}\n\n📱 App download karein: login.msgcrm.in/app\n\nTip: naye numbers dheere shuru karne par sabse safe rehte hain. MsgCRM ek daily limit recommend karta hai jo 2 hafton mein badhti hai. Aap ise kabhi bhi Settings mein badal sakte hain.".$helpHi,
                'button' => 'Log in to MsgCRM', 'button_hi' => 'MsgCRM mein login karein',
            ],
            'J2' => [
                'whatsapp' => "Hi {{name}} 👋 Thanks for your interest in *MsgCRM* for {{business}}.\n\nTry it yourself with a *{{trial_days}}-day free trial*:\n👉 {{signup_link}}\n\nA quick dashboard tour and all our guides are in your email.",
                'whatsapp_hi' => "Namaste {{name}} 👋 {{business}} ke liye *MsgCRM* mein interest dikhane ke liye shukriya.\n\n*{{trial_days}} din ka free trial* shuru karein:\n👉 {{signup_link}}\n\nDashboard tour aur saari guides aapke email mein hain.",
                'subject' => 'Thanks, {{name}}: start your free MsgCRM trial',
                'subject_hi' => 'Shukriya {{name}}: apna free MsgCRM trial shuru karein',
                'email' => "Hi {{name}},\n\nThanks for your interest in MsgCRM for {{business}}. The quickest way to see it is to try it: start your {{trial_days}}-day free trial and connect your WhatsApp in a minute.\n\nTake the 2-minute dashboard tour: {{dashboard_tour}}\nAll guides: {{docs_link}}\n\nQuestions? Just reply to this email.",
                'email_hi' => "Namaste {{name}},\n\n{{business}} ke liye MsgCRM mein interest dikhane ke liye shukriya. Sabse aasaan tareeka hai khud try karna: {{trial_days}} din ka free trial shuru karein aur ek minute mein WhatsApp connect karein.\n\n2 minute ka dashboard tour: {{dashboard_tour}}\nSaari guides: {{docs_link}}\n\nKoi sawaal ho toh is email ka reply karein.",
                'button' => 'Start your free trial', 'button_hi' => 'Free trial shuru karein',
            ],
            'J3' => [
                'whatsapp' => "Hi {{name}} 👋 Thanks for applying to the *MsgCRM Partner Programme*.\n\nWe've got your application and will reply *within 1 working day*.\n\nMeanwhile, see how it works 👉 {{partner_link}}",
                'whatsapp_hi' => "Namaste {{name}} 👋 *MsgCRM Partner Programme* ke liye apply karne ka shukriya.\n\nAapki application mil gayi hai. Hum *1 working day ke andar* jawab denge.\n\nTab tak dekhiye yeh kaise kaam karta hai 👉 {{partner_link}}",
                'subject' => 'We got your MsgCRM partner application',
                'subject_hi' => 'Aapki MsgCRM partner application mil gayi',
                'email' => "Hi {{name}},\n\nThanks for applying to the MsgCRM Partner Programme. We've got your application and will reply within 1 working day.\n\nPartner programme: {{partner_link}}\nPartner agreement: {{agreement_link}}\n\nQuestions in the meantime? Just reply to this email.",
                'email_hi' => "Namaste {{name}},\n\nMsgCRM Partner Programme ke liye apply karne ka shukriya. Aapki application mil gayi hai, hum 1 working day ke andar jawab denge.\n\nPartner programme: {{partner_link}}\nPartner agreement: {{agreement_link}}\n\nTab tak koi sawaal ho toh is email ka reply karein.",
                'button' => 'See the partner programme', 'button_hi' => 'Partner programme dekhein',
            ],
            'J4' => [
                'whatsapp' => "Hi {{name}}, *one step left* ⏳\n\nConnect your WhatsApp to MsgCRM by scanning a QR code. It takes about a minute:\n👉 {{connect_link}}\n\nStuck? Just reply here.",
                'whatsapp_hi' => "Namaste {{name}}, *bas ek step baaki hai* ⏳\n\nQR code scan karke apna WhatsApp MsgCRM se connect karein. Sirf ek minute lagega:\n👉 {{connect_link}}\n\nAtak gaye? Yahin reply karein.",
                'subject' => 'One step left: connect your WhatsApp',
                'subject_hi' => 'Bas ek step baaki: apna WhatsApp connect karein',
                'email' => "Hi {{name}},\n\nYou're one step away from using MsgCRM: connect your WhatsApp number. Open MsgCRM, go to Numbers and scan the QR code with your phone. It takes about a minute.\n\nStep-by-step guide: {{connect_link}}".$help,
                'email_hi' => "Namaste {{name}},\n\nMsgCRM use karne se bas ek step door hain: apna WhatsApp number connect karein. MsgCRM kholein, Numbers mein jaayein aur phone se QR code scan karein. Ek minute lagega.\n\nStep-by-step guide: {{connect_link}}".$helpHi,
                'button' => 'Connect WhatsApp', 'button_hi' => 'WhatsApp connect karein',
            ],
            'J5' => [
                'whatsapp' => "🎉 *You're live, {{name}}!*\n\nYour WhatsApp is connected to MsgCRM. Next, set up an *auto-reply* so no customer waits:\n👉 {{welcome_away_link}}\n\nOr send your first campaign from the Campaigns page.",
                'whatsapp_hi' => "🎉 *Aap live hain, {{name}}!*\n\nAapka WhatsApp MsgCRM se connect ho gaya. Ab ek *auto-reply* set karein taaki koi customer wait na kare:\n👉 {{welcome_away_link}}\n\nYa Campaigns page se pehla campaign bhejein.",
                'subject' => "🎉 You're live on MsgCRM",
                'subject_hi' => '🎉 Aap MsgCRM par live hain',
                'email' => "Hi {{name}},\n\nYour WhatsApp is connected to MsgCRM. Two good next steps:\n\n1. Set up a welcome / away auto-reply: {{welcome_away_link}}\n2. Send your first campaign: {{campaign_guide}}".$help,
                'email_hi' => "Namaste {{name}},\n\nAapka WhatsApp MsgCRM se connect ho gaya hai. Aage ke do achhe steps:\n\n1. Welcome / away auto-reply set karein: {{welcome_away_link}}\n2. Pehla campaign bhejein: {{campaign_guide}}".$helpHi,
                'button' => 'Set up an auto-reply', 'button_hi' => 'Auto-reply set karein',
            ],
            'J6' => [
                'whatsapp' => "💡 *Tip of the day, {{name}}*\n\nBuild a *chatbot* that answers common questions for you, day and night:\n👉 {{flow_guide}}\n\n⏳ {{trial_ends_text}}",
                'whatsapp_hi' => "💡 *Aaj ki tip, {{name}}*\n\nEk *chatbot* banayein jo aam sawaalon ke jawab din-raat khud de:\n👉 {{flow_guide}}\n\n⏳ {{trial_ends_text}}",
                'subject' => 'Tip of the day: let a chatbot answer for you',
                'subject_hi' => 'Aaj ki tip: chatbot ko jawab dene dijiye',
                'email' => "Hi {{name}},\n\nToday's tip: build a chatbot that answers common questions (prices, timings, location) for you, day and night. The flow builder guide shows you how in a few minutes:\n{{flow_guide}}\n\n{{trial_ends_text}}".$help,
                'email_hi' => "Namaste {{name}},\n\nAaj ki tip: ek chatbot banayein jo aam sawaalon (price, timing, location) ke jawab din-raat khud de. Flow builder guide kuch minute mein sikha degi:\n{{flow_guide}}\n\n{{trial_ends_text}}".$helpHi,
                'button' => 'Build a chatbot', 'button_hi' => 'Chatbot banayein',
            ],
            'J7' => [
                'whatsapp' => "Hi {{name}}, *your free trial ends today* ⏳\n\nKeep your chats, contacts and chatbots running:\n*Starter* ₹599/month · *Premium* ₹799/month (+ GST)\n\nChoose your plan 👉 {{payment_link}}",
                'whatsapp_hi' => "Namaste {{name}}, *aapka free trial aaj khatam ho raha hai* ⏳\n\nApne chats, contacts aur chatbots chalu rakhein:\n*Starter* ₹599/month · *Premium* ₹799/month (+ GST)\n\nPlan chunein 👉 {{payment_link}}",
                'subject' => 'Your MsgCRM trial ends today',
                'subject_hi' => 'Aapka MsgCRM trial aaj khatam ho raha hai',
                'email' => "Hi {{name}},\n\nYour MsgCRM free trial ends today. To keep your chats, contacts and chatbots running, choose a plan:\n\nStarter: ₹599/month + GST\nPremium: ₹799/month + GST\n\nYour contacts and chats stay safe either way.",
                'email_hi' => "Namaste {{name}},\n\nAapka MsgCRM free trial aaj khatam ho raha hai. Apne chats, contacts aur chatbots chalu rakhne ke liye plan chunein:\n\nStarter: ₹599/month + GST\nPremium: ₹799/month + GST\n\nAapke contacts aur chats dono tarah safe rahenge.",
                'button' => 'Choose your plan', 'button_hi' => 'Plan chunein',
            ],
            'J8' => [
                // English = the Follow-ups "Limited-time offer" template (edits there show here until J8 is edited).
                'whatsapp' => (string) $offer['whatsapp'],
                'whatsapp_hi' => "🎁 *{{business}} ke liye limited offer*\n\nCode *{{coupon_code}}* se MsgCRM par *{{offer_text}}* paayein. Sirf *{{offer_ends}}* tak.\n\n✅ Campaigns, chatbots, team inbox aur CRM\n✅ Har message ka alag charge nahi\n✅ Plans ₹599/month se\n\nAbhi activate karein 👉 {{payment_link}}\n\n_Offer sirf pehle payment par. Prices + GST._",
                'subject' => (string) $offer['subject'],
                'subject_hi' => 'MsgCRM par {{offer_text}}: {{offer_ends}} tak',
                'email' => (string) $offer['email'],
                'email_hi' => "Namaste {{name}},\n\nKuch hi dinon ke liye, code {{coupon_code}} se MsgCRM par {{offer_text}} paayein. Offer {{offer_ends}} ko khatam hoga.\n\nApne WhatsApp number par campaigns, chatbots, team inbox aur CRM, har message ka alag charge nahi. Plans ₹599/month + GST se.\n\nAbhi activate karein: {{payment_link}}\n\nTeam MsgCRM\n(Sirf pehle payment par valid.)",
                'button' => 'Claim the offer', 'button_hi' => 'Offer lein',
            ],
            'J9' => [
                'whatsapp' => "✅ *Payment received. Thank you, {{name}}!*\n\n*Plan:* {{plan}}\n*Valid till:* {{plan_until}}\n*Invoice:* {{invoice_link}}\n\n*2 tips to get more from Premium features*\n1. Add your team so everyone replies from one shared inbox\n2. Turn on a chatbot so common questions get answered instantly\n\nNeed help? Reply here or email {{support_email}}.",
                'whatsapp_hi' => "✅ *Payment mil gaya. Shukriya, {{name}}!*\n\n*Plan:* {{plan}}\n*Valid till:* {{plan_until}}\n*Invoice:* {{invoice_link}}\n\n*Premium features se zyada paane ke 2 tips*\n1. Team add karein taaki sab ek shared inbox se reply karein\n2. Chatbot on karein taaki aam sawaalon ka jawab turant mile\n\nMadad chahiye? Yahin reply karein ya {{support_email}} par email karein.",
                'subject' => 'Payment received: thank you, {{name}}',
                'subject_hi' => 'Payment mil gaya: shukriya, {{name}}',
                'email' => "Hi {{name}},\n\nThank you! We've received your payment of {{amount}}.\n\nPlan: {{plan}}\nValid till: {{plan_until}}\nInvoice: {{invoice_number}}\n\n2 tips to get more from MsgCRM:\n1. Add your team so everyone replies from one shared inbox.\n2. Turn on a chatbot so common questions get answered instantly: {{flow_guide}}\n\nNeed help? Reply to this email or write to {{support_email}}.",
                'email_hi' => "Namaste {{name}},\n\nShukriya! Aapka {{amount}} ka payment mil gaya hai.\n\nPlan: {{plan}}\nValid till: {{plan_until}}\nInvoice: {{invoice_number}}\n\nMsgCRM se zyada paane ke 2 tips:\n1. Team add karein taaki sab ek shared inbox se reply karein.\n2. Chatbot on karein taaki aam sawaalon ka jawab turant mile: {{flow_guide}}\n\nMadad chahiye? Is email ka reply karein ya {{support_email}} par likhein.",
                'button' => 'Download your invoice', 'button_hi' => 'Invoice download karein',
            ],
            'J10' => [
                'whatsapp' => "Hi {{name}}, your MsgCRM payment isn't complete yet.\n\nYou can also pay by *UPI* or *bank transfer*. It takes a minute:\n👉 {{pay_upi_link}}\n\nOr try again here: {{payment_link}}",
                'whatsapp_hi' => "Namaste {{name}}, aapka MsgCRM payment abhi complete nahi hua.\n\nAap *UPI* ya *bank transfer* se bhi pay kar sakte hain. Ek minute lagega:\n👉 {{pay_upi_link}}\n\nYa yahan dobara try karein: {{payment_link}}",
                'subject' => "Your MsgCRM payment isn't complete yet",
                'subject_hi' => 'Aapka MsgCRM payment abhi complete nahi hua',
                'email' => "Hi {{name}},\n\nYour MsgCRM payment isn't complete yet. If the card or Razorpay didn't work, you can pay by UPI or bank transfer in about a minute:\n{{pay_upi_link}}\n\nAlready paid? Reply with the UTR / reference and we'll check it.",
                'email_hi' => "Namaste {{name}},\n\nAapka MsgCRM payment abhi complete nahi hua. Agar card ya Razorpay se nahi hua, toh UPI ya bank transfer se ek minute mein pay kar sakte hain:\n{{pay_upi_link}}\n\nPay kar diya? UTR / reference ke saath reply karein, hum check kar lenge.",
                'button' => 'Complete your payment', 'button_hi' => 'Payment complete karein',
            ],
        ];
    }

    public const TEMPLATE_FIELDS = ['whatsapp', 'whatsapp_hi', 'subject', 'subject_hi', 'email', 'email_hi', 'button', 'button_hi'];

    /**
     * Steps as used: defaults + the admin's edits (followups.journey), with enabled / timing / templates / custom.
     *
     * @return array<string, array<string, mixed>>
     */
    public static function config(): array
    {
        $over = json_decode((string) Settings::get('followups.journey'), true) ?: [];
        $tpl = self::defaultTemplates();

        return collect(self::steps())->map(function ($s, $k) use ($over, $tpl) {
            $o = (array) ($over[$k] ?? []);
            $timing = [...$s['timing'], ...array_intersect_key((array) ($o['timing'] ?? []), array_flip(['minutes', 'days', 'time']))];

            return [...$s, 'key' => $k, 'enabled' => (bool) ($o['enabled'] ?? true), 'timing' => $timing, 'instant' => in_array($k, self::INSTANT, true),
                'templates' => [...$tpl[$k], ...array_intersect_key(array_filter((array) ($o['templates'] ?? []), 'is_string'), array_flip(self::TEMPLATE_FIELDS))],
                'custom' => isset($o['templates'])];
        })->all();
    }

    public static function since(): ?CarbonImmutable
    {
        $s = (string) Settings::get('followups.journey_since');

        return $s !== '' ? CarbonImmutable::parse($s) : null;
    }

    private static function after(?CarbonInterface $at): bool
    {
        $since = self::since();

        return $since !== null && $at !== null && $at->gte($since);
    }

    // ---------------------------------------------------------------- facts, conditions, timing

    /** @return array{ws: ?Workspace, paid: bool, connected: bool, trial_end: ?CarbonImmutable, on_trial: bool} live facts for a signed-up person */
    public static function facts(FollowupPerson $p): array
    {
        $ws = $p->workspace_id ? Workspace::withoutGlobalScopes()->with('plan')->find($p->workspace_id) : null;
        $paid = $ws && Payment::withoutGlobalScopes()->where('workspace_id', $ws->id)->where('status', 'approved')->where('purpose', 'plan')->where('total', '>', 0)
            ->where(fn ($q) => $q->where('collected_by_reseller', false)->orWhereNull('collected_by_reseller'))->exists();
        $connected = $ws && WaNumber::withoutGlobalScopes()->where('workspace_id', $ws->id)->whereNotNull('first_linked_at')->exists();
        $end = $ws?->plan_expires_at ? CarbonImmutable::parse($ws->plan_expires_at) : null;

        return ['ws' => $ws, 'paid' => $paid, 'connected' => $connected, 'trial_end' => $paid ? null : $end, 'on_trial' => ! $paid && $end && $end->isFuture()];
    }

    /** Why a step must not go to this person now (null = it may). Dates are ignored for test journeys. */
    public static function skipReason(string $step, FollowupPerson $p, ?string $key = null): ?string
    {
        $test = $p->journey_test;
        if ($p->done_at && $p->done_reason === 'left') {
            return 'No longer a direct MsgCRM person';
        }
        if ($step === 'J2' || $step === 'J3') {
            $lead = $p->marketing_lead_id ? MarketingLead::find($p->marketing_lead_id) : null;
            if ($test) {
                return null;
            }
            if (! $lead) {
                return 'No lead';
            }

            return match ($step) {
                'J2' => $p->kind !== 'lead' ? 'Already signed up' : ($lead->form !== 'demo' || $lead->status !== 'qualified' ? 'Not a qualified demo request' : null),
                default => $lead->form !== 'partner' ? 'Not a partner application' : null,
            };
        }
        if ($p->kind !== 'user') {
            return 'Not signed up';
        }
        $f = self::facts($p);
        $today = now()->setTimezone(Followups::tz())->toDateString();

        return match ($step) {
            'J1' => null,
            'J4' => $f['connected'] ? 'Number connected' : ($f['paid'] ? 'Paid' : null),
            'J5' => $test ? null : (! $f['connected'] ? 'Number not connected' : null),
            'J6' => $f['paid'] ? 'Paid' : (! $test && ! $f['on_trial'] ? 'Not on trial' : null),
            'J7' => $f['paid'] ? 'Paid' : (! $test && (! $f['trial_end'] || $f['trial_end']->setTimezone(Followups::tz())->toDateString() !== $today) ? 'Trial does not end today' : null),
            'J8' => $f['paid'] ? 'Paid' : (($why = Offer::problem()) ? 'Offer off: '.$why : (! $test && (! $f['trial_end'] || $f['trial_end']->isFuture()) ? 'Trial not ended' : null)),
            'J9' => $test ? null : (self::payment($key)?->status === 'approved' ? null : 'Payment not approved'),
            'J10' => $test ? null : self::paymentStillOpen(self::payment($key), $f),
            default => 'Unknown step',
        };
    }

    private static function payment(?string $key): ?Payment
    {
        $id = $key && str_contains($key, ':') ? (int) Str::after($key, ':') : 0;

        return $id ? Payment::withoutGlobalScopes()->find($id) : null;
    }

    /** J10: the payment is still pending / failed, and nothing was paid or sent for review since. */
    private static function paymentStillOpen(?Payment $pay, array $f): ?string
    {
        if (! $pay) {
            return 'No payment';
        }
        if (! in_array($pay->status, ['pending', 'failed'], true)) {
            return 'Payment '.$pay->status;
        }
        $later = Payment::withoutGlobalScopes()->where('workspace_id', $pay->workspace_id)->whereKeyNot($pay->id)->whereIn('status', ['approved', 'review'])->where('created_at', '>=', $pay->created_at)->exists();

        return $later ? 'Paid or sent for review since' : null;
    }

    /** When a timed step is due for this person (null = cannot be worked out, e.g. no trial end). */
    public static function dueAt(string $step, FollowupPerson $p, array $cfg, ?array $facts = null): ?CarbonImmutable
    {
        $start = $p->journey_started_at ? CarbonImmutable::parse($p->journey_started_at) : null;
        if ($p->journey_test) {
            return $start?->addMinutes(self::TEST_OFFSETS[$step] ?? 1);
        }
        $t = $cfg['timing'];
        $anchor = match ($cfg['anchor']) {
            'signup' => $p->signed_up_at ? CarbonImmutable::parse($p->signed_up_at) : $start,
            'trial_end' => ($facts ?? self::facts($p))['trial_end'],
            default => null,
        };
        if (! $anchor) {
            return null;
        }

        return match ($t['mode']) {
            'after' => $anchor->addMinutes(max(0, (int) ($t['minutes'] ?? 0))),
            'at' => self::clock($anchor, (int) ($t['days'] ?? 0), (string) ($t['time'] ?? '10:00')),
            default => $anchor,
        };
    }

    private static function clock(CarbonImmutable $anchor, int $days, string $time): CarbonImmutable
    {
        [$h, $m] = array_map('intval', explode(':', $time) + [1 => 0]);

        return $anchor->setTimezone(Followups::tz())->startOfDay()->addDays($days)->setTime($h, $m)->utc();
    }

    // ---------------------------------------------------------------- channels and limits

    /** May this step go to this person on WhatsApp (consent, STOP, number)? */
    public static function whatsappAllowed(FollowupPerson $p, string $step): bool
    {
        if (! $p->phone || $p->journey_wa_off_at || $p->optin === 'out' || $p->wa_consent === false || PlatformWhatsApp::isSenderPhone($p->phone)) {
            return false;
        }
        if ($p->journey_test && in_array($step, self::TEST_EMAIL_ONLY, true)) {
            return false;
        }
        if (in_array($step, ['J9', 'J10'], true)) {
            return true; // payment messages: also to people who signed up before the tick box (unless they opted out)
        }

        return $p->wa_consent === true || $p->optin === 'in';
    }

    public static function inWindow(?CarbonInterface $at = null): bool
    {
        $t = ($at ?? now())->setTimezone(Followups::tz())->format('H:i');

        return $t >= (string) (Settings::get('followups.journey_window_start') ?: '09:00') && $t < (string) (Settings::get('followups.journey_window_end') ?: '20:00');
    }

    /**
     * The "one journey WhatsApp a day" rule: instant steps (J1, J2, J3, J9) are exempt, but nobody gets more than
     * two journey WhatsApp messages in one IST calendar day.
     */
    public static function dayAllows(FollowupPerson $p, string $step): bool
    {
        $start = now()->setTimezone(Followups::tz())->startOfDay()->utc();
        $sent = FollowupMessage::where('followup_person_id', $p->id)->whereNotNull('journey_step')->where('channel', 'whatsapp')
            ->whereIn('status', ['sent', 'delivered', 'read'])->where('sent_at', '>=', $start)->pluck('journey_step');
        if ($sent->count() >= 2) {
            return false;
        }

        return in_array($step, self::INSTANT, true) || $sent->reject(fn ($s) => in_array($s, self::INSTANT, true))->isEmpty();
    }

    // ---------------------------------------------------------------- rendering

    /** @return array<string, string> */
    public static function vars(FollowupPerson $p, ?string $key = null, bool $sample = false): array
    {
        $app = rtrim(AdminAlerts::absolute('/'), '/');
        $tz = Followups::tz();
        $hi = self::hindi($p);
        $first = trim((string) Str::of((string) $p->name)->before(' ')) ?: ($hi ? 'ji' : 'there');
        $f = $sample ? ['ws' => null, 'paid' => false, 'connected' => false, 'trial_end' => now()->addDay()->toImmutable(), 'on_trial' => true] : ($p->kind === 'user' ? self::facts($p) : ['ws' => null, 'paid' => false, 'connected' => false, 'trial_end' => null, 'on_trial' => false]);
        $ws = $f['ws'];
        $tz = Time::valid($ws?->timezone) ? $ws->timezone : $tz; // the customer's own zone when set
        $end = $f['trial_end'];
        $pay = self::payment($key) ?? ($sample ? null : ($ws ? Payment::withoutGlobalScopes()->where('workspace_id', $ws->id)->where('status', 'approved')->latest('id')->first() : null));
        $invoice = $pay ? Invoice::withoutGlobalScopes()->where('payment_id', $pay->id)->first() : null;
        $usesOffer = str_starts_with((string) $key, 'J8');
        $offer = $sample ? Offer::sampleVars() : Offer::vars();
        $endDay = $end ? $end->setTimezone($tz) : null;
        $days = $endDay ? (int) now()->setTimezone($tz)->startOfDay()->diffInDays($endDay->startOfDay(), false) : null;
        $endsText = match (true) {
            $days === null => '',
            $days <= 0 => $hi ? 'Aapka free trial aaj khatam ho raha hai.' : 'Your free trial ends today.',
            $days === 1 => $hi ? 'Aapka free trial kal khatam hoga.' : 'Your free trial ends tomorrow.',
            default => $hi ? 'Aapka free trial '.$endDay->format('j M').' ko khatam hoga.' : 'Your free trial ends on '.$endDay->format('j M').'.',
        };

        return [
            'name' => $first, 'email' => (string) $p->email, 'business' => $p->business ?: $first,
            'trial_end' => $endDay ? Time::full($endDay, $tz) : '–', 'trial_days' => (string) max(1, (int) Settings::get('registration.trial_days')),
            'trial_ends_text' => $endsText,
            'login_link' => $app.'/login', 'signup_link' => $app.'/register', 'docs_link' => $app.'/docs',
            'connect_link' => $app.'/docs/connect-qr', 'import_link' => $app.'/docs/import-contacts', 'campaign_guide' => $app.'/docs/campaigns',
            'dashboard_tour' => $app.'/docs/dashboard-tour', 'welcome_away_link' => $app.'/docs/welcome-away', 'flow_guide' => $app.'/docs/flow-builder',
            'pay_upi_link' => $app.'/docs/pay-upi', 'partner_link' => 'https://msgcrm.in/partners', 'agreement_link' => 'https://msgcrm.in/partner-agreement',
            'payment_link' => $sample ? $app.'/billing?ws=12&plan=2' : Followups::checkoutLink($app, $ws, $usesOffer && $offer['coupon_code'] !== '' ? $offer['coupon_code'] : null),
            'plan' => $sample ? 'Premium (monthly)' : ($pay?->describe() ?? ($ws?->plan?->name ?? '–')),
            'plan_until' => $sample ? now()->addMonth()->setTimezone($tz)->format('j M Y') : ($ws?->plan_expires_at?->setTimezone($tz)->format('j M Y') ?? '–'),
            'amount' => $sample ? '₹942.82' : ($pay ? '₹'.number_format((float) $pay->total, 2) : '–'),
            'invoice_number' => $sample ? 'INV-2026-0042' : ($invoice?->number ?? '–'),
            'invoice_link' => $invoice ? $app.'/billing/invoices/'.$invoice->id : $app.'/billing',
            'support_email' => (string) (Settings::get('general.support_email') ?: 'support@msgcrm.in'),
            ...$offer,
        ];
    }

    public static function hindi(FollowupPerson $p): bool
    {
        return str_starts_with(mb_strtolower((string) $p->locale), 'hi');
    }

    /**
     * Render a step for a person, in their language.
     *
     * @return array{whatsapp: string, subject: string, email: string, button: string, button_url: string}
     */
    public static function render(string $step, FollowupPerson $p, ?string $key = null, ?array $override = null, bool $sample = false): array
    {
        $cfg = self::config()[$step] ?? throw new InvalidArgumentException('Unknown journey step');
        $t = [...$cfg['templates'], ...array_filter((array) $override, 'is_string')];
        if (! $sample && $step === 'J8' && ($why = Offer::problem())) {
            throw new InvalidArgumentException('The Current offer is off: '.$why);
        }
        $vars = self::vars($p, $key ?? $step, $sample);
        $hi = self::hindi($p);
        $pick = fn (string $f) => (string) ($hi && trim((string) ($t[$f.'_hi'] ?? '')) !== '' ? $t[$f.'_hi'] : ($t[$f] ?? ''));

        return ['whatsapp' => Stages::render($pick('whatsapp'), $vars), 'subject' => Stages::render($pick('subject'), $vars), 'email' => Stages::render($pick('email'), $vars),
            'button' => Stages::render($pick('button'), $vars), 'button_url' => (string) ($vars[$cfg['button_link']] ?? $vars['login_link'])];
    }

    // ---------------------------------------------------------------- queueing

    /**
     * Queue a step (WhatsApp when allowed, and e-mail) unless it is off, already logged for this key, or its
     * condition fails. Logs the outcome on the person. @return list<string> channels queued
     */
    public static function queueStep(FollowupPerson $p, string $step, ?string $key = null): array
    {
        $key ??= $step;
        $cfg = self::config()[$step];
        $log = (array) $p->journey;
        if (isset($log[$key])) {
            return [];
        }
        if (! $cfg['enabled']) {
            return self::log($p, $key, 'skipped', 'Step switched off');
        }
        if ($why = self::skipReason($step, $p, $key)) {
            return self::log($p, $key, 'skipped', $why);
        }
        try {
            $r = self::render($step, $p, $key);
        } catch (InvalidArgumentException $e) {
            return self::log($p, $key, 'skipped', $e->getMessage());
        }
        $channels = [];
        if (self::whatsappAllowed($p, $step)) {
            $channels[] = 'whatsapp';
        }
        if ($p->email && ! $p->email_unsub_at) {
            $channels[] = 'email';
        }
        foreach ($channels as $ch) {
            FollowupMessage::create(['followup_person_id' => $p->id, 'channel' => $ch, 'stage' => 'journey', 'template' => null, 'journey_step' => $step, 'journey_key' => $key,
                'subject' => $ch === 'email' ? Str::limit($r['subject'], 195, '') : null, 'body' => $ch === 'whatsapp' ? $r['whatsapp'] : $r['email'],
                'to' => $ch === 'whatsapp' ? $p->phone : $p->email, 'status' => 'queued']);
        }
        self::log($p, $key, $channels ? 'queued' : 'skipped', $channels ? implode(' + ', $channels) : 'No WhatsApp consent or e-mail');
        if ($channels) {
            ProcessFollowups::dispatch()->afterCommit();
        }

        return $channels;
    }

    /** @return list<string> */
    private static function log(FollowupPerson $p, string $key, string $result, ?string $why = null): array
    {
        $log = (array) $p->journey;
        $log[$key] = ['at' => now()->toIso8601String(), 'result' => $result, 'why' => $why];
        $p->forceFill(['journey' => $log])->save();

        return [];
    }

    // ---------------------------------------------------------------- triggers

    /** Sign-up (queued job after the registration commits): J1 for direct sign-ups after the deploy. */
    public static function onSignup(int $userId): void
    {
        $u = User::find($userId);
        if (! $u || ! self::after($u->created_at)) {
            return;
        }
        Followups::sync();
        $p = FollowupPerson::where('user_id', $u->id)->first();
        if (! $p) {
            return; // not a direct MsgCRM sign-up (partner / reseller customer, invited team member)
        }
        $p->forceFill(['journey_started_at' => $p->journey_started_at ?? now(), 'wa_consent' => $u->whatsapp_optin, 'locale' => $u->locale])->save();
        Followups::refreshOptin();
        self::queueStep($p->fresh(), 'J1');
    }

    /** New website lead: J2 (qualified demo request, not signed up) or J3 (partner application). */
    public static function onLead(int $leadId): void
    {
        $lead = MarketingLead::find($leadId);
        if (! $lead || ! self::after($lead->created_at) || $lead->is_test || $lead->status !== 'qualified') {
            return;
        }
        Followups::sync();
        $p = FollowupPerson::where('marketing_lead_id', $lead->id)->first();
        if (! $p) {
            return;
        }
        $p->forceFill(['journey_started_at' => $p->journey_started_at ?? now()])->save();
        self::queueStep($p->fresh(), $lead->form === 'partner' ? 'J3' : 'J2', ($lead->form === 'partner' ? 'J3' : 'J2').':'.$lead->id);
    }

    /** Approved platform plan payment: J9 (to every direct customer, also those who signed up before the journey). */
    public static function onPaid(int $paymentId): void
    {
        $pay = Payment::withoutGlobalScopes()->find($paymentId);
        if (! $pay || $pay->status !== 'approved' || $pay->purpose !== 'plan' || (float) $pay->total <= 0 || $pay->collected_by_reseller || $pay->method === 'wallet' || ! self::after($pay->created_at)) {
            return;
        }
        $p = FollowupPerson::where('workspace_id', $pay->workspace_id)->where('kind', 'user')->first();
        if (! $p) {
            Followups::sync();
            $p = FollowupPerson::where('workspace_id', $pay->workspace_id)->where('kind', 'user')->first();
        }
        if ($p) {
            self::queueStep($p, 'J9', 'J9:'.$pay->id);
        }
    }

    // ---------------------------------------------------------------- scheduler

    /** Every minute (FollowupSender::run): queue due timed steps (J4–J8), J10 for open payments, and test journeys. @return int steps queued */
    public static function run(): int
    {
        if (! self::since()) {
            return 0;
        }
        $cfg = self::config();
        $n = 0;
        $people = FollowupPerson::whereNotNull('journey_started_at')->where('journey_started_at', '>=', now()->subDays(30))->get();
        foreach ($people as $p) {
            $log = (array) $p->journey;
            if ($p->journey_test) {
                $n += self::runTest($p, $cfg);

                continue;
            }
            if (! isset($log['J1']) || $p->kind !== 'user') {
                continue;
            }
            $facts = null;
            foreach (self::TIMED as $step) {
                if (isset($log[$step])) {
                    continue;
                }
                $facts ??= self::facts($p);
                $due = self::dueAt($step, $p, $cfg[$step], $facts);
                if (! $due || $due->isFuture()) {
                    continue;
                }
                if ($due->lt(now()->subDay())) {
                    self::log($p, $step, 'skipped', 'Missed (more than a day late)');

                    continue;
                }
                $n += self::queueStep($p, $step) ? 1 : 0;
                $p->refresh();
            }
        }

        return $n + self::paymentHelp($cfg['J10']);
    }

    /** J10: platform plan payments still pending / failed this long after they were started. */
    private static function paymentHelp(array $cfg): int
    {
        $wait = max(1, (int) ($cfg['timing']['minutes'] ?? 30));
        $since = self::since();
        $n = 0;
        $open = Payment::withoutGlobalScopes()->whereIn('status', ['pending', 'failed'])->where('purpose', 'plan')->where('total', '>', 0)
            ->where(fn ($q) => $q->where('collected_by_reseller', false)->orWhereNull('collected_by_reseller'))
            ->where('created_at', '>=', $since->gt(now()->subDays(2)) ? $since : now()->subDays(2))->where('created_at', '<=', now()->subMinutes($wait))->orderBy('id')->get();
        foreach ($open as $pay) {
            $p = FollowupPerson::where('workspace_id', $pay->workspace_id)->where('kind', 'user')->first();
            if (! $p || isset(((array) $p->journey)['J10:'.$pay->id])) {
                continue;
            }
            // One payment-help message per person every 3 days, however many checkouts they open.
            $recent = collect((array) $p->journey)->filter(fn ($v, $k) => str_starts_with((string) $k, 'J10:') && ($v['result'] ?? '') === 'queued' && CarbonImmutable::parse($v['at'])->gt(now()->subDays(3)));
            if ($recent->isNotEmpty()) {
                self::log($p, 'J10:'.$pay->id, 'skipped', 'Payment help sent in the last 3 days');

                continue;
            }
            $n += self::queueStep($p, 'J10', 'J10:'.$pay->id) ? 1 : 0;
        }

        return $n;
    }

    /** A test journey (msgsaas:journey-test): every step one minute after the previous one, dates ignored; both J4 and J5 (J5 by e-mail only). */
    private static function runTest(FollowupPerson $p, array $cfg): int
    {
        $n = 0;
        foreach (array_keys(self::TEST_OFFSETS) as $step) {
            if (isset(((array) $p->journey)[$step]) || (self::dueAt($step, $p, $cfg[$step]) ?? now()->addYear())->isFuture()) {
                continue;
            }
            $n += self::queueStep($p, $step) ? 1 : 0;
            $p->refresh();
        }

        return $n;
    }

    // ---------------------------------------------------------------- STOP, unsubscribe, funnel

    /** "STOP" / "UNSUBSCRIBE" from this number on the platform number: no more journey WhatsApp (e-mail continues). */
    public static function stopWhatsApp(string $phone): int
    {
        $people = FollowupPerson::where('phone', $phone)->get();
        foreach ($people as $p) {
            $p->forceFill(['journey_wa_off_at' => $p->journey_wa_off_at ?? now()])->save();
            $p->messages()->whereNotNull('journey_step')->where('channel', 'whatsapp')->where('status', 'queued')->update(['status' => 'cancelled', 'error' => 'They replied STOP']);
        }

        return $people->count();
    }

    public static function unsubscribeUrl(FollowupPerson $p): string
    {
        return URL::signedRoute('journey.unsubscribe', ['person' => $p->id]);
    }

    public static function unsubscribeEmail(FollowupPerson $p): void
    {
        $p->forceFill(['email_unsub_at' => $p->email_unsub_at ?? now()])->save();
        $p->messages()->whereNotNull('journey_step')->where('channel', 'email')->where('status', 'queued')->update(['status' => 'cancelled', 'error' => 'Unsubscribed from e-mail']);
    }

    /** Funnel (sign-ups after the deploy → welcomed → connected → paid) and per-step counts. @return array<string, mixed> */
    public static function funnel(): array
    {
        $since = self::since();
        $people = $since ? FollowupPerson::whereNotNull('journey_started_at')->where('journey_test', false)->get() : collect();
        $users = $people->where('kind', 'user')->filter(fn ($p) => $p->signed_up_at && $p->signed_up_at->gte($since));
        $ws = $users->pluck('workspace_id')->filter()->all();
        $connected = $ws ? WaNumber::withoutGlobalScopes()->whereIn('workspace_id', $ws)->whereNotNull('first_linked_at')->distinct()->pluck('workspace_id')->all() : [];
        $paid = $ws ? Payment::withoutGlobalScopes()->whereIn('workspace_id', $ws)->where('status', 'approved')->where('purpose', 'plan')->where('total', '>', 0)->distinct()->pluck('workspace_id')->all() : [];
        $sent = FollowupMessage::whereNotNull('journey_step')->whereHas('person', fn ($q) => $q->where('journey_test', false))->get(['journey_step', 'channel', 'status']);
        $welcomed = $users->filter(fn ($p) => (((array) $p->journey)['J1']['result'] ?? null) === 'queued')->count();

        $steps = [];
        foreach (array_keys(self::steps()) as $s) {
            $rows = $sent->where('journey_step', $s);
            $logs = $people->flatMap(fn ($p) => collect((array) $p->journey)->filter(fn ($v, $k) => $k === $s || str_starts_with((string) $k, $s.':')));
            $steps[$s] = [
                'whatsapp' => $rows->where('channel', 'whatsapp')->whereIn('status', ['sent', 'delivered', 'read'])->count(),
                'email' => $rows->where('channel', 'email')->whereIn('status', ['sent', 'delivered', 'read'])->count(),
                'queued' => $rows->where('status', 'queued')->count(),
                'skipped' => $logs->where('result', 'skipped')->count() + $rows->where('status', 'cancelled')->count(),
                'failed' => $rows->where('status', 'failed')->count(),
            ];
        }

        return ['since' => $since?->toIso8601String(), 'signups' => $users->count(), 'welcomed' => $welcomed, 'connected' => count(array_intersect($ws, $connected)),
            'paid' => count(array_intersect($ws, $paid)), 'leads' => $people->where('kind', 'lead')->count(), 'steps' => $steps,
            'wa_off' => $people->whereNotNull('journey_wa_off_at')->count(), 'email_unsub' => $people->whereNotNull('email_unsub_at')->count()];
    }
}
