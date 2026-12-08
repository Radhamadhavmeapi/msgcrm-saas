<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Support\Branding\Brand;
use Illuminate\Http\JsonResponse;

/** OpenAPI 3.1 description of the v1 API (also rendered in-app under Developer -> API docs). */
class DocsController extends Controller
{
    public static function spec(): JsonResponse
    {
        return response()->json(self::document(), 200, ['Access-Control-Allow-Origin' => '*']);
    }

    /** @return array<string, mixed> */
    public static function document(): array
    {
        $ref = fn (string $n) => ['$ref' => '#/components/schemas/'.$n];
        $ok = fn (string $desc, ?string $schema = null) => ['description' => $desc] + ($schema ? ['content' => ['application/json' => ['schema' => ['type' => 'object', 'properties' => ['data' => $ref($schema)]]]]] : []);
        $body = fn (array $props, array $required = []) => ['required' => true, 'content' => ['application/json' => ['schema' => ['type' => 'object', 'required' => $required, 'properties' => $props]]]];
        $id = fn (string $n) => ['name' => $n, 'in' => 'path', 'required' => true, 'schema' => ['type' => 'integer']];
        $s = fn (string $t, string $d = '', array $x = []) => ['type' => $t, 'description' => $d] + $x;
        $errors = ['401' => ['description' => 'Missing or invalid key'], '403' => ['description' => 'Missing scope or plan feature'], '422' => ['description' => 'Validation failed or sending refused', 'content' => ['application/json' => ['schema' => $ref('Error')]]], '429' => ['description' => 'Rate limited (see Retry-After)']];

        return [
            'openapi' => '3.1.0',
            'info' => ['title' => rescue(fn () => app(Brand::class)->appName, 'WhatsApp', false).' API', 'version' => '1.0.0', 'description' => 'Send WhatsApp messages, manage contacts, campaigns, groups and chatbot flows. Authenticate with "Authorization: Bearer msk_…". Add an "Idempotency-Key" header to POST requests to make retries safe. Errors always look like {"error": {"code", "message", "details"?}}.'],
            'servers' => [['url' => Brand::apiBase()]],
            'security' => [['bearer' => []]],
            'components' => [
                'securitySchemes' => ['bearer' => ['type' => 'http', 'scheme' => 'bearer']],
                'schemas' => [
                    'Error' => ['type' => 'object', 'properties' => ['error' => ['type' => 'object', 'properties' => ['code' => $s('string', 'Machine-readable code, e.g. contact_opted_out, consent_required, number_not_connected, daily_limit_reached, outside_sending_hours, number_paused_for_safety, validation_failed'), 'message' => $s('string'), 'details' => $s('object')]]]],
                    'Number' => ['type' => 'object', 'properties' => ['id' => $s('integer'), 'name' => $s('string'), 'phone' => $s('string'), 'status' => $s('string', 'connected | disconnected | qr | pairing | logged_out …')]],
                    'Message' => ['type' => 'object', 'properties' => ['id' => $s('integer'), 'number_id' => $s('integer'), 'to' => $s('string'), 'type' => $s('string'), 'status' => $s('string', 'sent | delivered | read | failed'), 'wa_message_id' => $s('string'), 'created_at' => $s('string')]],
                    'Contact' => ['type' => 'object', 'properties' => ['id' => $s('integer'), 'phone' => $s('string', 'E.164 digits'), 'name' => $s('string'), 'email' => $s('string'), 'company' => $s('string'), 'custom_fields' => $s('object'), 'tags' => ['type' => 'array', 'items' => ['type' => 'string']], 'opted_out' => $s('boolean')]],
                    'Campaign' => ['type' => 'object', 'properties' => ['id' => $s('integer'), 'name' => $s('string'), 'status' => $s('string'), 'total' => $s('integer'), 'sent' => $s('integer'), 'delivered' => $s('integer'), 'read' => $s('integer'), 'replied' => $s('integer'), 'failed' => $s('integer'), 'skipped' => $s('integer')]],
                ],
            ],
            'paths' => [
                '/me' => ['get' => ['summary' => 'Workspace, usage and key scopes', 'responses' => ['200' => $ok('OK')] + $errors]],
                '/numbers' => ['get' => ['summary' => 'List numbers', 'x-scope' => 'numbers.read', 'responses' => ['200' => $ok('OK')] + $errors]],
                '/numbers/{number}' => ['get' => ['summary' => 'Number status', 'x-scope' => 'numbers.read', 'parameters' => [$id('number')], 'responses' => ['200' => $ok('OK', 'Number')] + $errors]],
                '/numbers/{number}/qr' => ['get' => ['summary' => 'Current QR / pairing code while linking', 'x-scope' => 'numbers.read', 'parameters' => [$id('number')], 'responses' => ['200' => $ok('OK')] + $errors]],
                '/messages' => ['post' => ['summary' => 'Send a message', 'x-scope' => 'messages.send', 'description' => 'Types: text, image, video, audio, document (media_id from your library or a public https media_url), template (template_id + variables), location, contact, poll, buttons (sent as a numbered list; replies arrive as normal messages). Opted-out contacts, disconnected numbers, number caps and plan limits are refused with 422.',
                    'requestBody' => $body(['number_id' => $s('integer'), 'to' => $s('string', 'Phone with country code, e.g. +919876543210'), 'type' => $s('string', 'text | image | video | audio | document | template | location | contact | poll | buttons'), 'text' => $s('string', 'Supports {{name}}, {{custom.x}}, {{var}} from variables and {spin|tax}'), 'media_id' => $s('integer'), 'media_url' => $s('string'), 'caption' => $s('string'), 'template_id' => $s('integer'), 'variables' => $s('object'), 'buttons' => ['type' => 'array', 'items' => ['type' => 'string']], 'location' => $s('object', '{lat, lng, name?, address?}'), 'contact' => $s('object', '{name, phone}'), 'poll' => $s('object', '{name, options[], selectable?}')], ['number_id', 'to', 'type']),
                    'responses' => ['201' => $ok('Sent', 'Message')] + $errors]],
                '/messages/bulk' => ['post' => ['summary' => 'Send the same message to many people (paced campaign)', 'x-scope' => 'messages.send', 'requestBody' => $body(['number_ids' => ['type' => 'array', 'items' => ['type' => 'integer']], 'to' => ['type' => 'array', 'items' => ['type' => 'string']], 'template_id' => $s('integer'), 'text' => $s('string'), 'min_delay' => $s('integer', 'seconds, >= 3'), 'max_delay' => $s('integer'), 'consent' => $s('boolean', 'Required: true = these contacts agreed to receive messages from your business (else consent_required)')], ['number_ids', 'to', 'consent']), 'responses' => ['202' => $ok('Queued', 'Campaign')] + $errors]],
                '/messages/{message}' => ['get' => ['summary' => 'Message status', 'x-scope' => 'messages.read', 'parameters' => [$id('message')], 'responses' => ['200' => $ok('OK', 'Message')] + $errors]],
                '/contacts' => [
                    'get' => ['summary' => 'List contacts', 'x-scope' => 'contacts.read', 'parameters' => [['name' => 'search', 'in' => 'query', 'schema' => ['type' => 'string']], ['name' => 'tag', 'in' => 'query', 'schema' => ['type' => 'string']], ['name' => 'page', 'in' => 'query', 'schema' => ['type' => 'integer']], ['name' => 'per_page', 'in' => 'query', 'schema' => ['type' => 'integer', 'maximum' => 100]]], 'responses' => ['200' => $ok('OK')] + $errors],
                    'post' => ['summary' => 'Create a contact', 'x-scope' => 'contacts.write', 'requestBody' => $body(['phone' => $s('string'), 'name' => $s('string'), 'email' => $s('string'), 'company' => $s('string'), 'custom_fields' => $s('object'), 'tags' => ['type' => 'array', 'items' => ['type' => 'string']]], ['phone']), 'responses' => ['201' => $ok('Created', 'Contact'), '409' => ['description' => 'Duplicate']] + $errors],
                ],
                '/contacts/{contact}' => [
                    'get' => ['summary' => 'Get a contact', 'x-scope' => 'contacts.read', 'parameters' => [$id('contact')], 'responses' => ['200' => $ok('OK', 'Contact')] + $errors],
                    'patch' => ['summary' => 'Update a contact (tags replace the list)', 'x-scope' => 'contacts.write', 'parameters' => [$id('contact')], 'requestBody' => $body(['name' => $s('string'), 'email' => $s('string'), 'company' => $s('string'), 'custom_fields' => $s('object'), 'tags' => ['type' => 'array', 'items' => ['type' => 'string']]]), 'responses' => ['200' => $ok('OK', 'Contact')] + $errors],
                    'delete' => ['summary' => 'Delete a contact', 'x-scope' => 'contacts.write', 'parameters' => [$id('contact')], 'responses' => ['204' => ['description' => 'Deleted']] + $errors],
                ],
                '/contacts/{contact}/tags' => ['post' => ['summary' => 'Add tags (created if new)', 'x-scope' => 'contacts.write', 'parameters' => [$id('contact')], 'requestBody' => $body(['tags' => ['type' => 'array', 'items' => ['type' => 'string']]], ['tags']), 'responses' => ['200' => $ok('OK', 'Contact')] + $errors]],
                '/contacts/{contact}/tags/{tag}' => ['delete' => ['summary' => 'Remove a tag', 'x-scope' => 'contacts.write', 'parameters' => [$id('contact'), ['name' => 'tag', 'in' => 'path', 'required' => true, 'schema' => ['type' => 'string']]], 'responses' => ['200' => $ok('OK', 'Contact')] + $errors]],
                '/numbers/{number}/groups' => ['get' => ['summary' => 'Groups of a number (as last refreshed in the app)', 'x-scope' => 'groups', 'parameters' => [$id('number')], 'responses' => ['200' => $ok('OK')] + $errors]],
                '/groups/{group}/messages' => ['post' => ['summary' => 'Post to a group', 'x-scope' => 'groups', 'parameters' => [$id('group')], 'requestBody' => $body(['text' => $s('string'), 'template_id' => $s('integer')]), 'responses' => ['202' => $ok('Queued')] + $errors]],
                '/campaigns' => ['post' => ['summary' => 'Create and start a campaign', 'x-scope' => 'campaigns', 'requestBody' => $body(['name' => $s('string'), 'number_ids' => ['type' => 'array', 'items' => ['type' => 'integer']], 'template_id' => $s('integer'), 'segment_id' => $s('integer'), 'tag_ids' => ['type' => 'array', 'items' => ['type' => 'integer']], 'to' => ['type' => 'array', 'items' => ['type' => 'string']], 'min_delay' => $s('integer'), 'max_delay' => $s('integer'), 'schedule_at' => $s('string', 'ISO 8601'), 'consent' => $s('boolean', 'Required: true = these contacts agreed to receive messages from your business (else consent_required)')], ['name', 'number_ids', 'template_id', 'consent']), 'responses' => ['202' => $ok('Started', 'Campaign')] + $errors]],
                '/campaigns/{campaign}' => ['get' => ['summary' => 'Campaign progress', 'x-scope' => 'campaigns', 'parameters' => [$id('campaign')], 'responses' => ['200' => $ok('OK', 'Campaign')] + $errors]],
                '/flows/{flow}/trigger' => ['post' => ['summary' => 'Start a published chatbot flow for a phone', 'x-scope' => 'flows', 'parameters' => [$id('flow')], 'requestBody' => $body(['phone' => $s('string'), 'number_id' => $s('integer'), 'vars' => $s('object', 'Available as {{var.key}} in the flow')], ['phone']), 'responses' => ['202' => $ok('Started')] + $errors]],
            ],
        ];
    }
}
