<?php

namespace App\Notifications;

use App\Enums\WorkspaceRole;
use App\Support\Settings\MailTemplates;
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
        return MailTemplates::message('invite', [
            'inviter' => $this->inviterName,
            'workspace' => $this->workspaceName,
            'role' => __('role.'.$this->role->value),
            'action_url' => $this->url,
            'expires_days' => config('msgsaas.invitation_ttl_days'),
        ]);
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
