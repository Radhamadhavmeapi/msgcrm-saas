<?php

namespace App\Support\Exports;

use App\Models\User;
use App\Support\Marketing\LeadFilters;
use App\Support\Permissions\AdminPermissions;
use App\Support\Time;

/** Admin → Marketing leads → Export (current filters). */
class MarketingLeadsExport extends Exporter
{
    public function title(): string
    {
        return 'Marketing leads';
    }

    public function filename(): string
    {
        return 'marketing-leads-'.now()->format('Y-m-d');
    }

    public function authorize(User $user): bool
    {
        return AdminPermissions::can($user, 'marketing');
    }

    public function estimate(): int
    {
        return LeadFilters::query($this->params)->count();
    }

    public function columns(): array
    {
        return ['id', 'received', 'form', 'status', 'reasons', 'name', 'business', 'email', 'phone', 'business_type', 'team_size', 'customers_per_month', 'city',
            'interests', 'message', 'website', 'clients', 'services', 'ad', 'utm_source', 'utm_medium', 'utm_campaign', 'utm_content', 'utm_term', 'page_url',
            'signed_up_at', 'paid_at', 'paid_amount', 'contact_id', 'deal_id'];
    }

    public function rows(): iterable
    {
        foreach (LeadFilters::query($this->params)->lazyByIdDesc(1000) as $l) {
            yield [$l->id, Time::export($l->created_at, Time::ADMIN_TZ), $l->form, $l->status, implode(', ', (array) $l->reasons), $l->name, $l->business_name, $l->email, '+'.$l->phone,
                $l->business_type, $l->team_size, $l->monthly_customers, $l->city, implode(', ', (array) $l->interests), $l->message, $l->website, $l->clients_count,
                implode(', ', (array) $l->services), $l->ad_name, $l->utm_source, $l->utm_medium, $l->utm_campaign, $l->utm_content, $l->utm_term, $l->page_url,
                Time::export($l->signed_up_at, Time::ADMIN_TZ), Time::export($l->paid_at, Time::ADMIN_TZ), $l->paid_amount, $l->contact_id, $l->deal_id];
        }
    }
}
