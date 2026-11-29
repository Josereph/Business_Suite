<?php

namespace App\Core\Auth\Notifications;

use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;

class ResetPasswordNotification extends ResetPassword implements ShouldQueue
{
    use Queueable;

    public function __construct(#[\SensitiveParameter] string $token)
    {
        parent::__construct($token);
        $this->afterCommit();
    }

    /** @param  mixed  $notifiable */
    public function toMail($notifiable): MailMessage
    {
        $minutes = (int) config('auth.passwords.users.expire', 60);

        return (new MailMessage)
            ->subject('Restablecer contraseña — '.config('app.name'))
            ->greeting('Hola')
            ->line('Recibimos una solicitud para restablecer la contraseña de tu cuenta.')
            ->action('Restablecer contraseña', $this->resetUrl($notifiable))
            ->line("El enlace vence en {$minutes} minutos y solo puede usarse una vez.")
            ->line('Si no lo solicitaste, ignora este mensaje: tu contraseña no cambiará.')
            ->salutation('Equipo de '.config('app.name'));
    }
}
