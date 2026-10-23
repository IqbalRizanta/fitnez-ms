<?php

namespace App\Features\Payments\Controllers;

use App\Http\Controllers\Controller;
use App\Models\MembershipPackage;
use App\Models\Notification;
use App\Models\Payment;
use App\Support\ApiResponse;
use App\Support\RequiresConfirmation;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

class MemberMembershipController extends Controller
{
    public function status(Request $request)
    {
        $user = $request->user();
        if ($user->renewal_package_id !== null) {
            $user->activateDueMembershipRenewal();
        }
        $user->refresh()->loadMissing(['membershipPackage', 'renewalPackage']);

        return ApiResponse::success('Membership status loaded.', $this->statusPayload($user));
    }

    public function renew(Request $request)
    {
        $data = $request->validate([
            'membership_package_id' => ['required', 'integer', 'exists:membership_packages,id'],
        ]);

        $user = $request->user();
        if ($user->renewal_package_id !== null) {
            $user->activateDueMembershipRenewal();
        }
        $user->refresh()->loadMissing(['membershipPackage', 'renewalPackage']);

        if ($user->renewal_package_id && $user->membership_renewal_starts_at?->isFuture()) {
            return ApiResponse::error('A renewal package is already queued. Wait until it starts before buying another renewal.', [], 422);
        }

        if ($user->isPastMembershipRenewalGracePeriod()) {
            $user->delete();

            return ApiResponse::error('This account has passed the renewal deadline and has been removed.', [], 410);
        }

        $package = MembershipPackage::query()
            ->where('id', $data['membership_package_id'])
            ->where('is_active', true)
            ->firstOrFail();

        $existingPending = Payment::query()
            ->where('user_id', $user->id)
            ->where('payment_type', 'membership_renewal')
            ->where('payment_status', 'pending')
            ->latest('id')
            ->first();

        if ($existingPending && $existingPending->payment_proof_path) {
            return ApiResponse::error('You already have a renewal payment awaiting admin verification.', [], 422);
        }

        $payment = DB::transaction(function () use ($user, $package, $existingPending) {
            if ($existingPending) {
                $existingPending->update([
                    'membership_package_id' => $package->id,
                    'amount' => $package->price,
                    'payment_date' => now(),
                ]);

                return $existingPending->fresh(['membershipPackage']);
            }

            return Payment::query()->create([
                'invoice_number' => 'INV-RENEW-'.strtoupper(Str::random(10)),
                'user_id' => $user->id,
                'membership_package_id' => $package->id,
                'payment_type' => 'membership_renewal',
                'amount' => $package->price,
                'payment_method' => 'manual_transfer',
                'payment_status' => 'pending',
                'payment_date' => now(),
                'external_reference' => 'RENEW-'.strtoupper(Str::random(12)),
            ]);
        });

        return ApiResponse::success('Renewal invoice created. Please upload payment proof to complete renewal.', [
            'payment' => $payment,
            'membership' => $this->statusPayload($user->fresh(['membershipPackage', 'renewalPackage'])),
        ], 201);
    }

    public function uploadProof(Request $request, Payment $payment)
    {
        if ($payment->user_id !== $request->user()->id) {
            return ApiResponse::error('You are not allowed to upload proof for this payment.', [], 403);
        }

        $data = $request->validate([
            'payment_proof' => ['required', 'file', 'mimes:jpg,jpeg,png,webp,pdf', 'max:5120'],
        ]);

        $oldPath = $payment->payment_proof_path;
        $newPath = $data['payment_proof']->store('payment-proofs', 'public');

        $payment->update([
            'payment_proof_path' => $newPath,
            'payment_status' => 'pending',
        ]);

        if ($oldPath && $oldPath !== $newPath) {
            Storage::disk('public')->delete($oldPath);
        }

        return ApiResponse::success('Payment proof uploaded. Please wait for admin verification.', $payment->fresh(['membershipPackage']));
    }

    public function pendingRenewals(Request $request)
    {
        $payments = Payment::query()
            ->with(['user.role', 'user.membershipPackage', 'membershipPackage'])
            ->where('payment_type', 'membership_renewal')
            ->where('payment_status', 'pending')
            ->orderByDesc('id')
            ->paginate($request->integer('per_page', 20));

        return ApiResponse::success('Pending membership renewals loaded.', $payments);
    }

    public function confirmRenewal(Request $request, Payment $payment)
    {
        if ($payment->payment_type !== 'membership_renewal') {
            return ApiResponse::error('This payment is not a membership renewal.', [], 422);
        }

        if ($payment->payment_status === 'paid') {
            return ApiResponse::error('This renewal payment has already been confirmed.', [], 422);
        }

        DB::transaction(function () use ($payment) {
            $payment->loadMissing(['user', 'membershipPackage']);
            $user = $payment->user;
            $package = $payment->membershipPackage
                ?: ($payment->membership_package_id ? MembershipPackage::find($payment->membership_package_id) : null)
                ?: MembershipPackage::where('price', $payment->amount)->first();

            $payment->update([
                'payment_status' => 'paid',
                'payment_date' => now(),
            ]);

            if ($user && $package) {
                $currentExpiresAt = $user->membership_expires_at;
                $startsAt = $currentExpiresAt && $currentExpiresAt->isFuture()
                    ? $currentExpiresAt->copy()
                    : now();
                $expiresAt = $startsAt->copy()->addMonths($package->duration_months);

                if ($currentExpiresAt && $currentExpiresAt->isFuture()) {
                    $user->forceFill([
                        'renewal_package_id' => $package->id,
                        'membership_renewal_starts_at' => $startsAt,
                        'membership_renewal_expires_at' => $expiresAt,
                    ])->save();
                } else {
                    $user->forceFill([
                        'membership_package_id' => $package->id,
                        'membership_started_at' => $startsAt,
                        'membership_expires_at' => $expiresAt,
                        'free_class_access' => (bool) $package->free_class_access,
                        'renewal_package_id' => null,
                        'membership_renewal_starts_at' => null,
                        'membership_renewal_expires_at' => null,
                    ])->save();
                }
            }

            Notification::query()->create([
                'user_id' => $payment->user_id,
                'title' => 'Membership Renewal Confirmed',
                'body' => $package
                    ? "Your membership renewal for package {$package->name} has been confirmed."
                    : 'Your membership renewal payment has been confirmed.',
                'notification_type' => 'membership_renewal',
                'is_read' => false,
            ]);
        });

        return ApiResponse::success('Membership renewal confirmed.', $payment->fresh(['user', 'membershipPackage']));
    }

    public function rejectRenewal(Request $request, Payment $payment)
    {
        if ($payment->payment_type !== 'membership_renewal') {
            return ApiResponse::error('This payment is not a membership renewal.', [], 422);
        }

        $data = $request->validate(['reason' => ['nullable', 'string', 'max:500']]);

        $payment->update(['payment_status' => 'rejected']);

        Notification::query()->create([
            'user_id' => $payment->user_id,
            'title' => 'Membership Renewal Rejected',
            'body' => $data['reason'] ?? 'Your membership renewal payment proof could not be verified.',
            'notification_type' => 'membership_renewal',
            'is_read' => false,
        ]);

        return ApiResponse::success('Membership renewal rejected.', $payment->fresh(['user', 'membershipPackage']));
    }

    public function destroyAccount(Request $request)
    {
        if ($confirmation = RequiresConfirmation::check($request, 'delete_account', $request->user()->email)) {
            return $confirmation;
        }

        $user = $request->user();
        $user->delete();

        return ApiResponse::success('Your account has been deleted.');
    }

    private function statusPayload($user): array
    {
        $pendingPayment = Payment::query()
            ->with('membershipPackage')
            ->where('user_id', $user->id)
            ->where('payment_type', 'membership_renewal')
            ->where('payment_status', 'pending')
            ->whereNotNull('payment_proof_path')
            ->latest('id')
            ->first();

        return [
            'status' => $user->membershipStatus(),
            'is_expired' => $user->isMembershipExpired(),
            'is_expiring_soon' => $user->membershipStatus() === 'expiring_soon',
            'days_left' => $user->membershipDaysLeft(),
            'renewal_deadline_at' => optional($user->membershipRenewalDeadline())->toISOString(),
            'membership_package' => $user->membershipPackage,
            'membership_started_at' => optional($user->membership_started_at)->toISOString(),
            'membership_expires_at' => optional($user->membership_expires_at)->toISOString(),
            'queued_membership_package' => $user->renewalPackage,
            'queued_membership_starts_at' => optional($user->membership_renewal_starts_at)->toISOString(),
            'queued_membership_expires_at' => optional($user->membership_renewal_expires_at)->toISOString(),
            'pending_renewal_payment' => $pendingPayment ? [
                'id' => $pendingPayment->id,
                'amount' => (float) $pendingPayment->amount,
                'package_name' => $pendingPayment->membershipPackage?->name ?? 'Membership Package',
            ] : null,
        ];
    }
}
