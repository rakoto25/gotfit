<?php

namespace App\Notifications;

use App\Models\Pack;
use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Notification;

class OfferPaidNotification extends Notification
{
    use Queueable;

    public function __construct(private readonly Pack $pack) {}

    public function via(object $notifiable): array
    {
        return ['database'];
    }

    public function toArray(object $notifiable): array
    {
        $isCoach = (int) $notifiable->id === (int) $this->pack->coach_id;

        return [
            'type' => 'offer_paid',
            'title' => $isCoach
                ? 'Votre offre a été achetée'
                : 'Votre réservation est confirmée',
            'body' => $isCoach
                ? 'Le client a réglé votre offre. Le pack de séances est maintenant actif.'
                : 'Votre paiement est confirmé et vos séances réservées sont disponibles dans votre pack.',
            'url' => '/packs?pack='.$this->pack->id,
            'offer_id' => $this->pack->offer_id,
            'pack_id' => $this->pack->id,
            'session_count' => $this->pack->session_count,
            'event' => 'paid',
        ];
    }
}
