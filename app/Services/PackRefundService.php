<?php

namespace App\Services;

use App\Models\Pack;
use App\Models\PackRefundRequest;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class PackRefundService
{
    public function __construct(
        private readonly PackPaymentService $packPayments,
        private readonly PackSessionVisioService $visio,
        private readonly StripeMarketplaceService $stripe
    ) {}

    public function request(Pack $pack, User $client, string $reason): PackRefundRequest
    {
        return DB::transaction(function () use ($pack, $client, $reason) {
            $pack = Pack::with(['sessions', 'refundRequests'])
                ->lockForUpdate()
                ->findOrFail($pack->id);

            if ((int) $pack->client_id !== (int) $client->id) {
                abort(403);
            }

            $pending = $pack->refundRequests->firstWhere('status', 'pending');
            if ($pending) {
                return $pending;
            }

            $this->ensureRefundable($pack);
            $rate = max(0, min(100, (float) config('services.stripe.pack_refund_retention_rate', 0.5)));
            $request = $pack->refundRequests()->create([
                'requested_by' => $client->id,
                'reason' => $reason,
                'status' => 'pending',
                'retention_rate' => $rate,
            ]);

            $pack->update(['status' => 'refund_requested']);
            $pack->sessions()->where('payout_status', 'pending')->update(['payout_status' => 'blocked']);

            return $request->fresh(['requester:id,name,email']);
        });
    }

    public function resolve(
        PackRefundRequest $refundRequest,
        User $admin,
        string $decision,
        ?string $note = null
    ): PackRefundRequest {
        if ($refundRequest->status !== 'pending') {
            throw ValidationException::withMessages([
                'request' => 'Cette demande de remboursement a déjà été traitée.',
            ]);
        }

        if ($decision === 'reject') {
            return DB::transaction(function () use ($refundRequest, $admin, $note) {
                $request = PackRefundRequest::lockForUpdate()->findOrFail($refundRequest->id);
                if ($request->status !== 'pending') {
                    return $request;
                }

                $request->update([
                    'status' => 'rejected',
                    'resolved_by' => $admin->id,
                    'admin_note' => $note,
                    'resolved_at' => now(),
                ]);
                $request->pack()->update(['status' => 'active']);
                $request->pack->sessions()->where('payout_status', 'blocked')->update(['payout_status' => 'pending']);

                return $request->fresh(['pack', 'requester:id,name,email', 'resolver:id,name,email']);
            });
        }

        $request = PackRefundRequest::with('pack.sessions')->findOrFail($refundRequest->id);
        $this->ensureRefundable($request->pack, true);

        $stripePaid = (int) $request->pack->stripe_amount_paid;
        $rate = (float) $request->retention_rate;
        $retained = $stripePaid > 0
            ? min($stripePaid, max(1, (int) round($stripePaid * $rate / 100)))
            : 0;
        $amount = max(0, $stripePaid - $retained);
        $stripeRefundId = null;

        if ($amount > 0) {
            $refund = $this->stripe->refundPack($request, $amount, $retained);
            $stripeRefundId = $refund->id;
        }

        $request = DB::transaction(function () use (
            $request, $admin, $note, $amount, $retained, $stripeRefundId
        ) {
            $request = PackRefundRequest::lockForUpdate()->findOrFail($request->id);
            if ($request->status === 'approved') {
                return $request;
            }

            $request->update([
                'status' => 'approved',
                'resolved_by' => $admin->id,
                'refund_amount' => $amount,
                'retained_amount' => $retained,
                'stripe_refund_id' => $stripeRefundId,
                'admin_note' => $note,
                'resolved_at' => now(),
            ]);

            return $request;
        });

        $this->packPayments->finalizePolicyRefund($request->pack, $amount);
        foreach ($request->pack->sessions as $session) {
            $this->visio->cancel($session);
        }

        return $request->fresh(['pack.sessions', 'requester:id,name,email', 'resolver:id,name,email']);
    }

    private function ensureRefundable(Pack $pack, bool $allowRequested = false): void
    {
        $allowedStatuses = $allowRequested ? ['active', 'refund_requested'] : ['active'];
        if (! in_array($pack->status, $allowedStatuses, true)) {
            throw ValidationException::withMessages([
                'pack' => 'Ce pack ne peut plus faire l’objet d’une demande de remboursement.',
            ]);
        }
        if ((int) $pack->amount_transferred > 0
            || $pack->sessions->contains(fn ($session) => $session->stripe_transfer_id
                || ! in_array($session->status, ['pending', 'cancelled'], true))) {
            throw ValidationException::withMessages([
                'pack' => 'Un remboursement global est impossible après consommation ou reversement d’une séance.',
            ]);
        }
    }
}
