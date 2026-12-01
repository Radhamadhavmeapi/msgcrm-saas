<?php

use App\Models\Contact;
use App\Support\Messaging\TemplateRenderer;

test('variables, fallbacks and spintax', function () {
    $vars = ['name' => 'Asha Sharma', 'first_name' => 'Asha', 'custom.city' => 'Pune', 'company' => ''];
    $first = fn () => 0;

    expect(TemplateRenderer::render('Hi {{first_name}} from {{ custom.city }}', $vars))->toBe('Hi Asha from Pune')
        ->and(TemplateRenderer::render('Hello {{company|friend}}', $vars))->toBe('Hello friend')
        ->and(TemplateRenderer::render('{{missing}}!', $vars))->toBe('!')
        ->and(TemplateRenderer::render('{Hi|Hello} {{first_name}}', $vars, $first))->toBe('Hi Asha')
        ->and(TemplateRenderer::render('{Hi|Hello} {{first_name}}', $vars, fn ($max) => $max))->toBe('Hello Asha')
        ->and(TemplateRenderer::render('{a|{b|c}}', [], fn ($max) => $max))->toBe('c');
});

test('contact values are never treated as spintax or variables', function () {
    $c = new Contact(['name' => '{Evil|Name} {{phone}}', 'phone' => '919876543210']);
    expect(TemplateRenderer::render('Hi {{name}}', TemplateRenderer::variables($c)))->toBe('Hi {Evil|Name} {{phone}}');
});

test('used() lists variables', function () {
    expect(TemplateRenderer::used('Hi {{name|x}} {{custom.city}} {a|b}'))->toBe(['name', 'custom.city']);
});
