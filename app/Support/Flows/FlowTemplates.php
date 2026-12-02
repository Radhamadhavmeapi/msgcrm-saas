<?php

namespace App\Support\Flows;

/** Ready-made flows (work order §9): lead capture, FAQ bot, appointment booking, order status. */
class FlowTemplates
{
    /** @return array<string, array{name: string, description: string, trigger: array<string, mixed>, graph: array<string, mixed>}> */
    public static function all(): array
    {
        $n = fn (string $id, string $type, int $x, int $y, array $data = []) => ['id' => $id, 'type' => $type, 'position' => ['x' => $x, 'y' => $y], 'data' => $data];
        $e = fn (string $s, string $t, string $h = 'next') => ['id' => "e-$s-$h-$t", 'source' => $s, 'sourceHandle' => $h, 'target' => $t];

        return [
            'lead' => [
                'name' => __('Lead capture'),
                'description' => __('Asks for name, email and requirement, tags the contact as a lead and alerts your team.'),
                'trigger' => ['type' => 'keyword', 'match' => 'contains', 'keywords' => ['info', 'details', 'enquiry']],
                'graph' => ['nodes' => [
                    $n('start', 'start', 0, 0),
                    $n('hello', 'message', 0, 120, ['text' => __("Hi! 👋 I'll take a few details so the right person can help you.")]),
                    $n('q_name', 'question', 0, 260, ['text' => __('What is your name?'), 'save_to' => 'name', 'validation' => 'text']),
                    $n('q_email', 'question', 0, 400, ['text' => __('Thanks {{first_name}}! What is your email address?'), 'save_to' => 'email', 'validation' => 'email', 'error_text' => __('Please send a valid email, e.g. name@example.com')]),
                    $n('q_need', 'question', 0, 540, ['text' => __('What are you looking for?'), 'save_to' => 'var.need', 'validation' => 'text']),
                    $n('tag', 'action', 0, 680, ['add_tags' => [], 'set_var' => ['key' => 'source', 'value' => 'whatsapp-bot']]),
                    $n('handoff', 'handoff', 0, 820, ['text' => __('Got it! A team member will contact you shortly. 🙌')]),
                ], 'edges' => [$e('start', 'hello'), $e('hello', 'q_name'), $e('q_name', 'q_email'), $e('q_email', 'q_need'), $e('q_need', 'tag'), $e('tag', 'handoff')]],
            ],
            'faq' => [
                'name' => __('FAQ bot'),
                'description' => __('A menu of common questions with instant answers and a "talk to a person" option.'),
                'trigger' => ['type' => 'keyword', 'match' => 'exact', 'keywords' => ['hi', 'hello', 'menu', 'help']],
                'graph' => ['nodes' => [
                    $n('start', 'start', 0, 0),
                    $n('menu', 'menu', 0, 130, ['text' => __('Hi {{first_name|there}}! How can we help?'), 'options' => [['id' => 'hours', 'label' => __('Opening hours')], ['id' => 'location', 'label' => __('Where are you?')], ['id' => 'delivery', 'label' => __('Delivery')], ['id' => 'human', 'label' => __('Talk to a person')]]]),
                    $n('a_hours', 'message', -420, 330, ['text' => __('We are open Monday to Saturday, 9 am to 8 pm. 🕘')]),
                    $n('a_location', 'message', -140, 330, ['text' => __('Find us at: (your address here). 📍')]),
                    $n('a_delivery', 'message', 140, 330, ['text' => __('We deliver across the city within 24 hours. 🚚')]),
                    $n('human', 'handoff', 420, 330, ['text' => __('Connecting you to our team… 👩‍💼')]),
                    $n('end', 'end', -140, 480, ['text' => __('Anything else? Type *menu* to see the options again.')]),
                ], 'edges' => [$e('start', 'menu'), $e('menu', 'a_hours', 'hours'), $e('menu', 'a_location', 'location'), $e('menu', 'a_delivery', 'delivery'), $e('menu', 'human', 'human'), $e('menu', 'human', 'fallback'), $e('a_hours', 'end'), $e('a_location', 'end'), $e('a_delivery', 'end')]],
            ],
            'appointment' => [
                'name' => __('Appointment booking'),
                'description' => __('Collects a preferred date and time slot, confirms, and hands over to staff to finalise.'),
                'trigger' => ['type' => 'keyword', 'match' => 'contains', 'keywords' => ['appointment', 'book', 'booking']],
                'graph' => ['nodes' => [
                    $n('start', 'start', 0, 0),
                    $n('q_date', 'question', 0, 130, ['text' => __('Sure! Which date suits you? (e.g. 15/12/2026)'), 'save_to' => 'var.date', 'validation' => 'date', 'error_text' => __('Please send a date like 15/12/2026.')]),
                    $n('slot', 'menu', 0, 280, ['text' => __('Which time do you prefer?'), 'save_to' => 'var.slot', 'options' => [['id' => 'morning', 'label' => __('Morning (10–12)')], ['id' => 'afternoon', 'label' => __('Afternoon (2–5)')], ['id' => 'evening', 'label' => __('Evening (6–8)')]]]),
                    $n('confirm', 'message', 0, 460, ['text' => __('Thanks! Requested: {{var.date}}, {{var.slot}}. We will confirm shortly. ✅')]),
                    $n('handoff', 'handoff', 0, 600, ['text' => '']),
                ], 'edges' => [$e('start', 'q_date'), $e('q_date', 'slot'), $e('slot', 'confirm', 'morning'), $e('slot', 'confirm', 'afternoon'), $e('slot', 'confirm', 'evening'), $e('confirm', 'handoff')]],
            ],
            'order' => [
                'name' => __('Order status'),
                'description' => __('Asks for an order number and looks it up in your system with an HTTP request.'),
                'trigger' => ['type' => 'keyword', 'match' => 'contains', 'keywords' => ['order', 'status', 'track']],
                'graph' => ['nodes' => [
                    $n('start', 'start', 0, 0),
                    $n('q_order', 'question', 0, 130, ['text' => __('Please send your order number.'), 'save_to' => 'var.order', 'validation' => 'text']),
                    $n('lookup', 'http', 0, 280, ['method' => 'GET', 'url' => 'https://example.com/api/orders/{{var.order}}', 'headers' => [], 'save' => [['path' => 'status', 'to' => 'var.status']]]),
                    $n('found', 'message', -200, 440, ['text' => __('Order {{var.order}} is: *{{var.status|being processed}}*. 📦')]),
                    $n('fail', 'handoff', 200, 440, ['text' => __("I couldn't find that order. A team member will check for you.")]),
                ], 'edges' => [$e('start', 'q_order'), $e('q_order', 'lookup'), $e('lookup', 'found', 'success'), $e('lookup', 'fail', 'failure')]],
            ],
            'feedback' => [
                'name' => __('Feedback / CSAT'),
                'description' => __('Asks for a 1–5 rating, thanks happy customers and hands unhappy ones to your team with their comment.'),
                'trigger' => ['type' => 'keyword', 'match' => 'contains', 'keywords' => ['feedback', 'review', 'rate']],
                'graph' => ['nodes' => [
                    $n('start', 'start', 0, 0),
                    $n('rate', 'menu', 0, 130, ['text' => __('How happy are you with us today?'), 'save_to' => 'var.csat', 'options' => [['id' => '5', 'label' => __('😍 Excellent')], ['id' => '4', 'label' => __('🙂 Good')], ['id' => '3', 'label' => __('😐 Okay')], ['id' => '2', 'label' => __('🙁 Poor')], ['id' => '1', 'label' => __('😞 Very poor')]]]),
                    $n('thanks', 'message', -260, 330, ['text' => __('Thank you! 🙏 It would mean a lot if you shared a quick review: (your review link)')]),
                    $n('why', 'question', 260, 330, ['text' => __("Sorry to hear that. What went wrong? We'll fix it."), 'save_to' => 'var.comment', 'validation' => 'text']),
                    $n('tag', 'action', 260, 480, ['add_tags' => [], 'set_var' => ['key' => 'csat_issue', 'value' => '{{var.comment}}']]),
                    $n('human', 'handoff', 260, 620, ['text' => __('Thanks for telling us. A manager will contact you shortly.')]),
                    $n('end', 'end', -260, 480, ['text' => '']),
                ], 'edges' => [$e('start', 'rate'), $e('rate', 'thanks', '5'), $e('rate', 'thanks', '4'), $e('rate', 'why', '3'), $e('rate', 'why', '2'), $e('rate', 'why', '1'), $e('rate', 'why', 'fallback'), $e('thanks', 'end'), $e('why', 'tag'), $e('tag', 'human')]],
            ],
            'catalog' => [
                'name' => __('Catalog menu'),
                'description' => __('A numbered product menu: each category answers with prices and a way to order or talk to sales.'),
                'trigger' => ['type' => 'keyword', 'match' => 'contains', 'keywords' => ['catalog', 'products', 'price', 'rate list']],
                'graph' => ['nodes' => [
                    $n('start', 'start', 0, 0),
                    $n('menu', 'menu', 0, 130, ['text' => __('Here is our catalog 🛍️ Pick a category:'), 'save_to' => 'var.category', 'options' => [['id' => 'new', 'label' => __('New arrivals')], ['id' => 'best', 'label' => __('Best sellers')], ['id' => 'offers', 'label' => __("Today's offers")], ['id' => 'order', 'label' => __('Place an order')]]]),
                    $n('a_new', 'message', -420, 330, ['text' => __('New arrivals: (product 1 – ₹price), (product 2 – ₹price). Reply *order* to buy.')]),
                    $n('a_best', 'message', -140, 330, ['text' => __('Best sellers: (product 1 – ₹price), (product 2 – ₹price). Reply *order* to buy.')]),
                    $n('a_offers', 'message', 140, 330, ['text' => __("Today's offers: (offer details). Valid till tonight! ⏰")]),
                    $n('q_item', 'question', 420, 330, ['text' => __('Great! Which product and how many?'), 'save_to' => 'var.order_item', 'validation' => 'text']),
                    $n('sales', 'handoff', 420, 480, ['text' => __('Thanks! Our sales team will confirm price and delivery. 🧾')]),
                    $n('end', 'end', -140, 480, ['text' => __('Type *catalog* to see the menu again.')]),
                ], 'edges' => [$e('start', 'menu'), $e('menu', 'a_new', 'new'), $e('menu', 'a_best', 'best'), $e('menu', 'a_offers', 'offers'), $e('menu', 'q_item', 'order'), $e('menu', 'sales', 'fallback'), $e('a_new', 'end'), $e('a_best', 'end'), $e('a_offers', 'end'), $e('q_item', 'sales')]],
            ],
            'support' => [
                'name' => __('Support ticket'),
                'description' => __('Collects the issue type and details, gives a ticket reference and routes the chat to support.'),
                'trigger' => ['type' => 'keyword', 'match' => 'contains', 'keywords' => ['support', 'complaint', 'problem', 'issue']],
                'graph' => ['nodes' => [
                    $n('start', 'start', 0, 0),
                    $n('kind', 'menu', 0, 130, ['text' => __("Sorry you're facing a problem. What is it about?"), 'save_to' => 'var.issue_type', 'options' => [['id' => 'order', 'label' => __('An order or delivery')], ['id' => 'payment', 'label' => __('Payment or refund')], ['id' => 'product', 'label' => __('Product not working')], ['id' => 'other', 'label' => __('Something else')]]]),
                    $n('details', 'question', 0, 300, ['text' => __('Please describe the issue (you can also send a photo).'), 'save_to' => 'var.issue', 'validation' => 'text']),
                    $n('ticket', 'action', 0, 440, ['add_tags' => [], 'set_var' => ['key' => 'ticket', 'value' => 'SUP-{{phone}}']]),
                    $n('handoff', 'handoff', 0, 580, ['text' => __('Ticket created: *{{var.ticket}}*. Our support team will reply here soon. 🛠️')]),
                ], 'edges' => [$e('start', 'kind'), $e('kind', 'details', 'order'), $e('kind', 'details', 'payment'), $e('kind', 'details', 'product'), $e('kind', 'details', 'other'), $e('kind', 'details', 'fallback'), $e('details', 'ticket'), $e('ticket', 'handoff')]],
            ],
            'event' => [
                'name' => __('Event registration'),
                'description' => __('Registers people for an event: name, number of seats and session, then confirms with the details.'),
                'trigger' => ['type' => 'keyword', 'match' => 'contains', 'keywords' => ['register', 'event', 'webinar', 'workshop']],
                'graph' => ['nodes' => [
                    $n('start', 'start', 0, 0),
                    $n('hello', 'message', 0, 120, ['text' => __("Welcome! 🎟️ Let's get you registered for (event name) on (date).")]),
                    $n('q_name', 'question', 0, 250, ['text' => __('Your full name?'), 'save_to' => 'name', 'validation' => 'text']),
                    $n('q_seats', 'question', 0, 380, ['text' => __('How many seats? (1–10)'), 'save_to' => 'var.seats', 'validation' => 'number', 'error_text' => __('Please send a number, e.g. 2')]),
                    $n('session', 'menu', 0, 510, ['text' => __('Which session?'), 'save_to' => 'var.session', 'options' => [['id' => 'morning', 'label' => __('Morning session')], ['id' => 'evening', 'label' => __('Evening session')]]]),
                    $n('tag', 'action', 0, 680, ['add_tags' => [], 'set_var' => ['key' => 'registered', 'value' => 'yes']]),
                    $n('done', 'end', 0, 820, ['text' => __("You're registered, {{first_name}}! ✅ {{var.seats}} seat(s), {{var.session}}. We'll send a reminder before the event.")]),
                ], 'edges' => [$e('start', 'hello'), $e('hello', 'q_name'), $e('q_name', 'q_seats'), $e('q_seats', 'session'), $e('session', 'tag', 'morning'), $e('session', 'tag', 'evening'), $e('session', 'tag', 'fallback'), $e('tag', 'done')]],
            ],
        ];
    }

    /** @return array<string, mixed> */
    public static function blank(): array
    {
        return ['nodes' => [['id' => 'start', 'type' => 'start', 'position' => ['x' => 0, 'y' => 0], 'data' => []]], 'edges' => []];
    }
}
