<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Invoice;
use App\Models\Payment;
use App\Models\Reseller;
use App\Models\SupportTicket;
use App\Models\User;
use App\Models\WaNumber;
use App\Models\Workspace;
use App\Support\Permissions\AdminPermissions;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** ⌘K in the admin: one box for users, workspaces, phone numbers, payments, invoices, resellers and tickets. */
class SearchController extends Controller
{
    public function __invoke(Request $request): JsonResponse
    {
        $q = trim((string) $request->query('q'));
        $me = $request->user();
        if (mb_strlen($q) < 2) {
            return response()->json(['results' => []]);
        }
        $like = '%'.str_replace(['%', '_'], ['\%', '\_'], $q).'%';
        $digits = preg_replace('/\D/', '', $q);
        $id = ctype_digit(ltrim($q, '#')) ? (int) ltrim($q, '#') : null;
        $can = fn (string $m) => AdminPermissions::can($me, $m);
        $out = [];

        if ($can('users')) {
            foreach (User::where(fn ($w) => $w->where('name', 'like', $like)->orWhere('email', 'like', $like)->when(strlen($digits) >= 5, fn ($w) => $w->orWhere('phone', 'like', "%{$digits}%"))->when($id, fn ($w) => $w->orWhere('id', $id)))->limit(6)->get(['id', 'name', 'email']) as $u) {
                $out[] = ['type' => 'user', 'id' => $u->id, 'title' => $u->name, 'subtitle' => $u->email, 'href' => "/admin/users/{$u->id}"];
            }
        }
        if ($can('workspaces')) {
            foreach (Workspace::with('owner:id,email')->where(fn ($w) => $w->where('name', 'like', $like)->when($id, fn ($w) => $w->orWhere('id', $id)))->limit(6)->get() as $w) {
                $out[] = ['type' => 'workspace', 'id' => $w->id, 'title' => $w->name, 'subtitle' => $w->owner?->email, 'href' => "/admin/workspaces/{$w->id}"];
            }
        }
        if ($can('numbers') && strlen($digits) >= 4) {
            foreach (WaNumber::withoutGlobalScopes()->with('workspace:id,name')->whereNull('deleted_at')->where('phone', 'like', "%{$digits}%")->limit(6)->get() as $n) {
                $out[] = ['type' => 'number', 'id' => $n->id, 'title' => '+'.$n->phone, 'subtitle' => trim(($n->name ?? '').' · '.($n->workspace?->name ?? ''), ' ·'), 'href' => "/admin/workspaces/{$n->workspace_id}"];
            }
        }
        if ($can('payments')) {
            foreach (Payment::withoutGlobalScopes()->with('workspace:id,name')->where(fn ($w) => $w->where('reference', 'like', $like)->orWhere('gateway_order_id', 'like', $like)->when($id, fn ($w) => $w->orWhere('id', $id)))->latest('id')->limit(5)->get() as $p) {
                $out[] = ['type' => 'payment', 'id' => $p->id, 'title' => '#'.$p->id.' · ₹'.number_format((float) $p->total, 2).' · '.strtoupper($p->method), 'subtitle' => ($p->workspace?->name ?? '').' · '.$p->status.($p->reference ? ' · '.$p->reference : ''), 'href' => "/admin/payments?search={$p->id}&open={$p->id}"];
            }
            foreach (Invoice::withoutGlobalScopes()->with('workspace:id,name')->where('number', 'like', $like)->latest('id')->limit(5)->get() as $i) {
                $out[] = ['type' => 'invoice', 'id' => $i->id, 'title' => $i->number, 'subtitle' => ($i->workspace?->name ?? '').' · ₹'.number_format((float) $i->total, 2), 'href' => "/admin/invoices/{$i->id}", 'download' => true];
            }
        }
        if ($can('resellers')) {
            foreach (Reseller::where(fn ($w) => $w->where('name', 'like', $like)->orWhere('slug', 'like', $like))->limit(4)->get(['id', 'name', 'slug']) as $r) {
                $out[] = ['type' => 'reseller', 'id' => $r->id, 'title' => $r->name, 'subtitle' => $r->slug, 'href' => "/admin/resellers/{$r->id}"];
            }
        }
        if ($can('support')) {
            $tid = preg_match('/^t-?0*(\d+)$/i', $q, $m) ? (int) $m[1] : $id;
            foreach (SupportTicket::with('user:id,email')->where(fn ($w) => $w->where('subject', 'like', $like)->when($tid, fn ($w) => $w->orWhere('id', $tid)))->latest('id')->limit(5)->get() as $t) {
                $out[] = ['type' => 'ticket', 'id' => $t->id, 'title' => $t->reference().' · '.$t->subject, 'subtitle' => ($t->user?->email ?? '').' · '.$t->status, 'href' => "/admin/tickets/{$t->id}"];
            }
        }

        return response()->json(['results' => $out]);
    }
}
