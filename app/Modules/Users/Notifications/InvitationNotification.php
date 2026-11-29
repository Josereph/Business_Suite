<?php

namespace App\Modules\Users\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * Invitación a una empresa. El token en claro solo viaja en este correo;
 * en la base se guarda su SHA-256.
 */
class InvitationNotification extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(
        public readonly string $companyName,
        public readonly string $roleName,
        public readonly string $inviterName,
        #[\SensitiveParameter] public readonly string $url,
        public readonly string $expiresAt,
    ) {
        $this->afterCommit();
    }

    /** @return list<string> */
    public function via(mixed $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(mixed $notifiable): MailMessage
    {
        return (new MailMessage)
            ->subject("Invitación a {$this->companyName} — ".config('app.name'))
            ->greeting('Hola')
            ->line("{$this->inviterName} te invitó a unirte a {$this->companyName} con el rol {$this->roleName}.")
            ->action('Aceptar invitación', $this->url)
            ->line("La invitación vence el {$this->expiresAt} y solo puede usarse una vez.")
            ->salutation('Equipo de '.config('app.name'));
    }
}
