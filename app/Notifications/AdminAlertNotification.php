<?php

namespace App\Notifications;

use App\Support\Alerts\AlertDispatcher;

/** In-app bell copy of an admin alert (Admin alerts module). E-mail, WhatsApp and push go through the module itself. */
class AdminAlertNotification extends AppNotification
{
    /** @return list<string> */
    public function via(object $notifiable): array
    {
        // System alerts follow the master admin's own "Admin system alerts" in-app switch.
        $system = in_array($this->kind, AlertDispatcher::SYSTEM_EVENTS, true);

        return ! $system || ! method_exists($notifiable, 'wantsNotification') || $notifiable->wantsNotification('admin_system', 'inapp') ? ['database'] : [];
    }
}
