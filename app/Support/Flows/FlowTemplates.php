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
        ];
    }

    /** @return array<string, mixed> */
    public static function blank(): array
    {
        return ['nodes' => [['id' => 'start', 'type' => 'start', 'position' => ['x' => 0, 'y' => 0], 'data' => []]], 'edges' => []];
    }
}
