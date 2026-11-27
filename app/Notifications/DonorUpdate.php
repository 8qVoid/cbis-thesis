<?php
namespace App\Notifications;

use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class DonorUpdate extends Notification
{
    public function __construct(public string $title, public string $message) {}
    public function via(object $notifiable): array { return ['database', 'mail']; }
    public function toArray(object $notifiable): array { return ['title' => $this->title, 'message' => $this->message]; }
    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage)->subject('CBIS: '.$this->title)->line($this->message)
            ->action('View your dashboard', route('account.dashboard'));
    }
}
