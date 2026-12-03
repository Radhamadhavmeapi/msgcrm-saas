<?php

namespace App\Notifications;

/** Platform notice to super admins: in-app bell + e-mail (never WhatsApp). */
class AdminNotice extends AppNotification
{
    /** @return list<string> */
    public function via(object $notifiable): array
    {
        return ['database', 'mail'];
    }
}
