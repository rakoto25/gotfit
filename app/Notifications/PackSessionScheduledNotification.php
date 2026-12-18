<?php

namespace App\Notifications;

use App\Models\PackSession;
use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Notification;

class PackSessionScheduledNotification extends Notification
{
    use Queueable;

    public function __construct(private readonly PackSession $session) {}

    public function via(object $notifiable): array
    {
        return ['database'];
    }

    public function toArray(object $notifiable): array
    {
        $this->session->loadMissing('pack.offer');

        return [
            'type' => 'pack_session',
            'title' => 'Nouvelle séance planifiée',
            'body' => sprintf(
                '%s · séance %d · %s',
                $this->session->pack->offer?->title ?: 'Coaching GotFit',
                $this->session->sequence,
                $this->session->scheduled_at?->format('d/m/Y à H:i')
            ),
            'url' => '/packs?pack='.$this->session->pack_id,
            'pack_id' => $this->session->pack_id,
            'pack_session_id' => $this->session->id,
            'visio_session_id' => $this->session->visio_session_id,
            'event' => 'scheduled',
        ];
    }
}
