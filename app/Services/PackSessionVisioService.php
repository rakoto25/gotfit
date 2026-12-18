<?php

namespace App\Services;

use App\Models\PackSession;
use App\Models\VisioParticipant;
use App\Models\VisioSession;
use Illuminate\Support\Facades\DB;

class PackSessionVisioService
{
    public function sync(PackSession $packSession): VisioSession
    {
        $packSession->loadMissing(['pack.offer', 'pack.client', 'pack.coach']);

        return DB::transaction(function () use ($packSession) {
            $packSession->refresh();
            $packSession->loadMissing(['pack.offer', 'pack.client', 'pack.coach']);

            $visioSession = $packSession->visioSession;
            $attributes = [
                'pack_session_id' => $packSession->id,
                'coach_id' => $packSession->pack->coach_id,
                'session_type' => 'individual',
                'title' => ($packSession->pack->offer?->title ?: 'Coaching GotFit').' · séance '.$packSession->sequence,
                'description' => 'Séance visio du pack #'.$packSession->pack_id,
                'start_at' => $packSession->scheduled_at,
                'duration_minutes' => 60,
                'min_participants' => 1,
                'max_participants' => 1,
                'price' => 0,
                'currency' => strtoupper($packSession->pack->currency ?: 'EUR'),
                'status' => 'confirmed',
                'provider' => 'livekit',
            ];

            if (! $visioSession) {
                $visioSession = VisioSession::create($attributes + [
                    'room_name' => $this->uniqueRoomName($packSession),
                ]);
                $packSession->forceFill(['visio_session_id' => $visioSession->id])->save();
            } else {
                $visioSession->forceFill($attributes + [
                    'status' => in_array($visioSession->status, ['ended', 'cancelled'], true)
                        ? 'confirmed'
                        : $visioSession->status,
                ])->save();
            }

            foreach ([
                [$packSession->pack->client_id, 'participant'],
                [$packSession->pack->coach_id, 'coach'],
            ] as [$userId, $role]) {
                VisioParticipant::updateOrCreate(
                    ['visio_session_id' => $visioSession->id, 'user_id' => $userId],
                    [
                        'role' => $role,
                        'status' => 'paid',
                        'payment_status' => 'paid',
                        'amount' => $role === 'participant' ? $packSession->amount_due / 100 : 0,
                        'currency' => strtoupper($packSession->pack->currency ?: 'EUR'),
                        'payment_intent_id' => $packSession->pack->stripe_payment_intent_id,
                        'paid_at' => $packSession->pack->paid_at ?: now(),
                        'cancelled_at' => null,
                    ]
                );
            }

            return $visioSession->fresh(['coach:id,name,email,photo', 'participants.user:id,name,email,photo']);
        });
    }

    public function cancel(PackSession $packSession): void
    {
        $visioSession = $packSession->visioSession;
        if (! $visioSession || $visioSession->status === 'ended') {
            return;
        }

        $visioSession->update([
            'status' => 'cancelled',
            'cancellation_reason' => 'La séance du pack a été annulée.',
        ]);
        $visioSession->participants()->update(['status' => 'cancelled', 'cancelled_at' => now()]);
    }

    private function uniqueRoomName(PackSession $packSession): string
    {
        return 'gotfit-pack-'.$packSession->pack_id.'-session-'.$packSession->id;
    }
}
