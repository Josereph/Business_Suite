<?php

namespace App\Core\Auth\Notifications;

use Illuminate\Auth\Notifications\VerifyEmail;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;

/** Se encola después de confirmar la transacción que lo origina. */
class VerifyEmailNotification extends VerifyEmail implements ShouldQueue
{
    use Queueable;

    public function __construct()
    {
        $this->afterCommit();
    }

    /** @param  mixed  $notifiable */
    public function toMail($notifiable): MailMessage
    {
        return (new MailMessage)
            ->subject('Confirma tu correo — '.config('app.name'))
            ->greeting('Hola')
            ->line('Confirma tu dirección de correo para empezar a usar '.config('app.name').'.')
            ->action('Confirmar correo', $this->verificationUrl($notifiable))
            ->line('El enlace vence en '.config('auth.verification.expire', 60).' minutos. Si no creaste esta cuenta, ignora este mensaje.')
            ->salutation('Equipo de '.config('app.name'));
    }
}
