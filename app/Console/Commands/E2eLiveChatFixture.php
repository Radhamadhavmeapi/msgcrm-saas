<?php

namespace App\Console\Commands;

use App\Models\Contact;
use App\Models\Conversation;
use App\Models\ConversationNote;
use App\Models\Media;
use App\Models\Message;
use App\Models\User;
use App\Models\WaNumber;
use App\Models\Workspace;
use App\Support\Stickers\Stickers;
use App\Support\Tenancy\CurrentWorkspace;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Storage;

/**
 * DEV ONLY: one Live Chat conversation with every kind of message (text runs, link, long text, pictures sent together,
 * document, voice note, sticker, location, contact card, buttons / list / CTA menus, a menu reply, a text-menu
 * fallback, reactions, a star, bot / agent messages, an internal note, unread), so tests/e2e/livechat.mjs can check
 * they all draw and nothing scrolls sideways, in light and dark, wide and phone. Fictional phone; nothing is sent.
 * Rebuilt on every run. Prints the conversation id. Refuses outside APP_ENV=local and on the live database.
 */
class E2eLiveChatFixture extends Command
{
    protected $signature = 'msgsaas:e2e-livechat {--email=diya.patel@ : Demo user (email prefix)}';

    protected $description = 'Dev only: a Live Chat conversation with every message kind for the UI checks';

    public function handle(CurrentWorkspace $current): int
    {
        if (! app()->environment('local') || config('database.connections.'.config('database.default').'.database') === 'msgsaas') {
            $this->error('Refusing: e2e fixtures only run with APP_ENV=local and never on the live database.');

            return self::FAILURE;
        }
        $user = User::where('email', 'like', $this->option('email').'%')->first();
        $ws = $user ? Workspace::find($user->current_workspace_id) : null;
        if (! $ws) {
            $this->error('Demo user or workspace not found.');

            return self::FAILURE;
        }

        $id = $current->runAs($ws, function () use ($ws, $user) {
            $phone = '919999900002'; // fictional, never messaged
            $number = WaNumber::where('name', 'E2E fixture (never connected)')->first()
                ?? WaNumber::forceCreate(['workspace_id' => $ws->id, 'name' => 'E2E fixture (never connected)', 'phone' => '919999900000', 'status' => 'disconnected', 'connect_method' => 'qr']);
            $contact = Contact::firstOrNew(['phone' => $phone]);
            $contact->forceFill(['workspace_id' => $ws->id, 'name' => 'Ananya Iyer (UI fixture)'])->save();
            $c = Conversation::firstOrNew(['wa_number_id' => $number->id, 'phone' => $phone]);
            $c->forceFill(['workspace_id' => $ws->id, 'contact_id' => $contact->id, 'name' => $contact->name, 'status' => 'open', 'pinned_at' => now(), 'unread_count' => 2])->save();
            Message::where('wa_number_id', $number->id)->where('remote_phone', $phone)->forceDelete();
            ConversationNote::where('conversation_id', $c->id)->delete();

            $img = fn (string $name, array $rgb) => $this->media($ws, $user, $name, 'image', 'image/png', function () use ($rgb) {
                $im = imagecreatetruecolor(320, 240);
                imagefill($im, 0, 0, imagecolorallocate($im, ...$rgb));
                ob_start();
                imagepng($im);

                return (string) ob_get_clean();
            });
            $pics = [$img('e2e-a.png', [0, 168, 132]), $img('e2e-b.png', [83, 189, 235]), $img('e2e-c.png', [255, 188, 56])];
            $sticker = $this->media($ws, $user, 'e2e-sticker.webp', 'image', 'image/webp', function () {
                $im = imagecreatetruecolor(512, 512);
                imagesavealpha($im, true);
                imagefill($im, 0, 0, imagecolorallocatealpha($im, 0, 0, 0, 127));
                imagefilledellipse($im, 256, 256, 420, 420, imagecolorallocate($im, 255, 204, 0));
                imagefilledellipse($im, 190, 210, 50, 70, imagecolorallocate($im, 40, 40, 40));
                imagefilledellipse($im, 322, 210, 50, 70, imagecolorallocate($im, 40, 40, 40));
                imagearc($im, 256, 290, 220, 160, 20, 160, imagecolorallocate($im, 40, 40, 40));
                ob_start();
                imagewebp($im);

                return (string) ob_get_clean();
            });
            Stickers::remember($sticker); // for the sticker tray check
            $doc = $this->media($ws, $user, 'Quotation-March.pdf', 'document', 'application/pdf', fn () => "%PDF-1.4\n% e2e fixture\n");
            $voice = $this->media($ws, $user, 'voice-note.ogg', 'audio', 'audio/ogg', fn () => 'OggS');

            $at = now()->subDays(2)->setTime(10, 0);
            $n = 0;
            $msg = function (string $dir, array $attrs) use ($number, $phone, $contact, &$at, &$n) {
                $at = $at->copy()->addMinutes(++$n % 7 === 0 ? 600 : 3);

                return Message::forceCreate([
                    'workspace_id' => $number->workspace_id, 'wa_number_id' => $number->id, 'contact_id' => $contact->id, 'remote_phone' => $phone,
                    'direction' => $dir, 'type' => 'text', 'source' => $dir === 'in' ? 'incoming' : 'inbox', 'status' => $dir === 'out' ? 'read' : 'received', 'wa_message_id' => 'E2E'.$n.bin2hex(random_bytes(4)),
                    'created_at' => $at, 'updated_at' => $at, 'sent_at' => $dir === 'out' ? $at : null, ...$attrs,
                ]);
            };
            $msg('in', ['body' => 'Hi! Do you have the premium plan for 5 users?']);
            $msg('in', ['body' => 'Also, can I see the brochure?']);
            $msg('out', ['body' => 'Hello Ananya 👋 Yes, here are our plans:', 'source' => 'flow']);
            $menu = $msg('out', ['type' => 'interactive', 'source' => 'flow', 'body' => 'Which plan?', 'interactive' => ['kind' => 'buttons', 'body' => 'Which plan suits you?', 'footer' => 'Prices include GST', 'buttons' => [['id' => '1', 'title' => 'Starter'], ['id' => '2', 'title' => 'Premium'], ['id' => '3', 'title' => 'Talk to sales']], 'delivery' => 'native']]);
            $msg('in', ['type' => 'buttonsResponse', 'body' => 'Premium (2)', 'reply_to_message_id' => $menu->id, 'interactive' => ['kind' => 'reply', 'choice' => ['title' => 'Premium', 'id' => '2']]]);
            $msg('out', ['type' => 'interactive', 'source' => 'flow', 'body' => 'Pick a time', 'interactive' => ['kind' => 'list', 'body' => 'When should we call you?', 'button_text' => 'View times', 'sections' => [['title' => 'Today', 'rows' => [['id' => 'a', 'title' => '4 pm', 'description' => 'Within 2 hours'], ['id' => 'b', 'title' => '6 pm']]], ['title' => 'Tomorrow', 'rows' => [['id' => 'c', 'title' => '11 am']]]], 'delivery' => 'native']]);
            $msg('out', ['type' => 'interactive', 'source' => 'inbox', 'sent_by' => $user->id, 'body' => 'Offer', 'interactive' => ['kind' => 'cta', 'header' => 'Festive offer', 'body' => 'Get 20% off your first month.', 'buttons' => [['type' => 'url', 'title' => 'Buy now', 'url' => 'https://example.test/buy'], ['type' => 'copy', 'title' => 'Copy code', 'code' => 'SAVE20']], 'delivery' => 'native']]);
            $msg('out', ['type' => 'interactive', 'source' => 'automation', 'body' => "Choose one\n\n1. Sales\n2. Support\n\nReply with the number of your choice.", 'interactive' => ['kind' => 'buttons', 'body' => 'Choose one', 'buttons' => [['id' => '1', 'title' => 'Sales'], ['id' => '2', 'title' => 'Support']], 'delivery' => 'fallback']]);
            $msg('out', ['body' => 'Here is the brochure and a link: https://example.test/brochure/premium-plan-for-teams', 'source' => 'inbox', 'sent_by' => $user->id, 'reactions' => ['them' => '👍'], 'starred_at' => now()]);
            $msg('out', ['type' => 'document', 'body' => '[document]', 'media_id' => $doc->id, 'source' => 'inbox', 'sent_by' => $user->id]);
            foreach ($pics as $p) {
                $msg('in', ['type' => 'image', 'body' => '[image]', 'media_id' => $p->id]);
                $at = $at->copy()->subMinutes(3)->addSeconds(10);
            }
            $msg('in', ['type' => 'audio', 'body' => '[audio]', 'media_id' => $voice->id]);
            $msg('in', ['type' => 'sticker', 'body' => '[sticker]', 'media_id' => $sticker->id, 'reactions' => ['me' => '❤️']]);
            $msg('in', ['type' => 'location', 'body' => '📍 Shop No. 4, MG Road', 'meta' => ['lat' => 19.0760, 'lng' => 72.8777, 'name' => 'Shop No. 4', 'address' => 'MG Road, Mumbai', 'live' => false]]);
            $msg('in', ['type' => 'contact', 'body' => '👤 Ravi Kumar', 'meta' => ['name' => 'Ravi Kumar', 'phone' => '919876543210']]);
            $msg('in', ['body' => str_repeat('A very long message without many breaks to check wrapping ', 6).'and an unbroken token '.str_repeat('x', 120)]);
            $msg('in', ['body' => 'Thanks, will check and confirm *today*.']);
            ConversationNote::forceCreate(['workspace_id' => $ws->id, 'conversation_id' => $c->id, 'user_id' => $user->id, 'body' => 'Hot lead — follow up after 4 pm.', 'created_at' => $at->copy()->subMinutes(1), 'updated_at' => now()]);
            $c->forceFill(['last_message_at' => $at, 'last_message_preview' => 'Thanks, will check and confirm *today*.', 'last_direction' => 'in', 'unread_count' => 2])->save();

            return $c->id;
        });
        $this->line((string) $id);

        return self::SUCCESS;
    }

    private function media(Workspace $ws, User $user, string $name, string $kind, string $mime, callable $bytes): Media
    {
        $path = 'e2e/'.$ws->id.'/'.$name;
        if (! Storage::disk('local')->exists($path)) {
            Storage::disk('local')->put($path, $bytes());
        }

        $m = Media::firstOrNew(['path' => $path]);
        $m->forceFill([
            'workspace_id' => $ws->id, 'user_id' => $user->id, 'disk' => 'local', 'original_name' => $name, 'mime' => $mime, 'kind' => $kind,
            'size' => Storage::disk('local')->size($path), 'width' => null, 'height' => null,
        ])->save();

        return $m;
    }
}
