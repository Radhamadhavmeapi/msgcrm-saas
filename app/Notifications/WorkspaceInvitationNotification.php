<?php

namespace App\Notifications;

use App\Enums\WorkspaceRole;
use Illuminate\Notifications\AnonymousNotifiable;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class WorkspaceInvitationNotification extends Notification
{
    public function __construct(
        public string $workspaceName,
        public string $inviterName,
        public WorkspaceRole $role,
        public string $url,
    ) {}

    /**
     * @return list<string>
     */
    public function via(object $notifiable): array
    {
        return $notifiable instanceof AnonymousNotifiable ? ['mail'] : ['mail', 'database'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage)
            ->subject(__('You are invited to :workspace', ['workspace' => $this->workspaceName]))
            ->line(__(':inviter invited you to join :workspace as :role.', [
                'inviter' => $this->inviterName,
                'workspace' => $this->workspaceName,
                'role' => __('role.'.$this->role->value),
            ]))
            ->action(__('Accept invitation'), $this->url)
            ->line(__('This invitation expires in :days days.', ['days' => config('msgsaas.invitation_ttl_days')]));
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(object $notifiable): array
    {
        return [
            'title' => __('Invitation to :workspace', ['workspace' => $this->workspaceName]),
            'body' => __(':inviter invited you to join as :role.', [
                'inviter' => $this->inviterName,
                'role' => __('role.'.$this->role->value),
            ]),
            'url' => parse_url($this->url, PHP_URL_PATH),
        ];
    }
}
