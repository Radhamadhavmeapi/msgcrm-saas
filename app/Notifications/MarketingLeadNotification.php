<?php

namespace App\Notifications;

/** New qualified lead from the marketing site: in-app bell + email to super admins (never WhatsApp). */
class MarketingLeadNotification extends AppNotification
{
    /** @return list<string> */
    public function via(object $notifiable): array
    {
        return ['database', 'mail'];
    }
}
