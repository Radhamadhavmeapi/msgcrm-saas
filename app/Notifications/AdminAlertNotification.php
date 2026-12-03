<?php

namespace App\Notifications;

/** In-app bell copy of an admin alert (Admin alerts module). E-mail, WhatsApp and push go through the module itself. */
class AdminAlertNotification extends AppNotification
{
    /** @return list<string> */
    public function via(object $notifiable): array
    {
        return ['database'];
    }
}
