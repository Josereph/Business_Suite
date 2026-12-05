<?php

namespace App\Core\Auth\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * Se envía al dueño de un correo ya registrado cuando alguien intenta registrarse
 * con él. El formulario de registro responde igual en ambos casos: solo quien
 * controla el buzón sabe que la cuenta ya existía (contra enumeración de cuentas).
 */
class AccountAlreadyExistsNotification extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct()
    {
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
            ->subject('Ya tienes una cuenta — '.config('app.name'))
            ->greeting('Hola')
            ->line('Alguien intentó registrar una empresa en '.config('app.name').' con este correo, pero ya tiene una cuenta.')
            ->line('Si fuiste tú, inicia sesión. Si no recuerdas la contraseña, puedes restablecerla.')
            ->action('Iniciar sesión', route('login'))
            ->line('¿Olvidaste la contraseña? Restablécela aquí: '.route('password.request'))
            ->line('Si no fuiste tú, ignora este mensaje: tu cuenta no cambió.')
            ->salutation('Equipo de '.config('app.name'));
    }
}
