<?php

namespace App\Services;

use App\Models\Referral;
use App\Models\ReferralCommission;
use App\Models\ReferralCommissionRate;
use App\Models\SubscriptionPayment;
use App\Models\User;
use App\Models\UserSubscription;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * UPDATED - ab commission banne ke saath wallet me pending entry bhi jaati hai.
 * (Purane file ko isse replace kar dein.)
 */
class ReferralCommissionService
{
    public function __construct(protected WalletService $wallet)
    {
    }

    /** Role subscription status is used for the blue-tick UI only. */
    public function isEligible(User $user): bool
    {
        return UserSubscription::query()->active()->where('user_id', (string) $user->id)->exists();
    }

    /** Admin ne rate table mein row na banayi ho tab ye default % lagte hain. */
    public const DEFAULT_RATES = [1 => 10, 2 => 5, 3 => 3, 4 => 2, 5 => 1];

    public function createForPaidRoleSubscription(SubscriptionPayment $payment): void
    {
        if ($payment->subscription_type === 'role') {
            $this->createForPaidSubscription($payment);
        }
    }

    /**
     * Credit eligible referrers for a paid subscription once per payment and recipient.
     */
    public function createForPaidSubscription(SubscriptionPayment $payment): void
    {
        if ($payment->status !== 'paid' || ! in_array($payment->subscription_type, ['role', 'ads', 'ecom'], true)) {
            return;
        }

        $joiningUser = User::query()->find($payment->user_id);
        $relationship = Referral::query()
            ->where('user_id', (string) $payment->user_id)
            ->where('is_deleted', 1)
            ->first();

        if (! $joiningUser || ! $relationship) {
            return;
        }

        // Admin ka set kiya hua rate (status=1) use hota hai; row hi na ho to default.
        $rateRows = ReferralCommissionRate::query()->get()->keyBy('level');
        $columns = $this->commissionColumns();

        $parentId = (string) $relationship->from_user_id;
        $visited = [(string) $payment->user_id => true];

        for ($level = 1; $level <= 5 && $parentId; $level++) {
            if (isset($visited[$parentId])) {
                break; // referral loop se bachav
            }
            $visited[$parentId] = true;

            $recipient = User::query()->find($parentId);
            if (! $recipient) {
                break;
            }

            $row = $rateRows->get($level);
            $percentage = $row ? ($row->status ? (float) $row->percentage : null) : (self::DEFAULT_RATES[$level] ?? null);

            // Referral earning is not tied to the recipient having a Role
            // subscription. A valid referrer earns for every eligible paid
            // Role, Ads, or Ecom purchase made by their referral chain.
            if ($percentage !== null && $percentage > 0) {
                DB::transaction(function () use ($payment, $recipient, $relationship, $parentId, $joiningUser, $level, $percentage, $columns) {
                    $values = [
                        'referral_id' => $relationship->id,
                        'from_user_id' => (string) $parentId,
                        'referred_user_id' => (string) $joiningUser->id,
                        'level' => $level,
                        'commission_percent' => $percentage,
                        'commission_amount' => round((float) $payment->amount * $percentage / 100, 2),
                        'base_amount' => round((float) $payment->amount, 2),
                        'currency' => $payment->currency ?? 'INR',
                        'source_type' => $payment->subscription_type.'_subscription',
                        'source_id' => (string) $payment->id,
                        'plan_id' => (string) $payment->plan_id,
                        'available_at' => now(),
                        'status' => 'approved',
                        'is_deleted' => 1,
                    ];

                    // Jo column DB mein nahi hai use skip karo (migration pending ho to bhi commission bane).
                    $values = array_intersect_key($values, array_flip($columns));

                    $commission = ReferralCommission::query()->firstOrCreate(
                        ['subscription_payment_id' => $payment->id, 'user_id' => (string) $recipient->id],
                        $values
                    );

                    // Sirf pehli baar wallet mein credit (double credit se bachav).
                    if ($commission->wasRecentlyCreated) {
                        $this->wallet->creditApprovedCommission($commission);
                    }
                });
            }

            $parentId = (string) Referral::query()
                ->where('user_id', $parentId)
                ->where('is_deleted', 1)
                ->value('from_user_id');
        }
    }

    /**
     * Re-process already paid subscriptions for referred users.
     *
     * This is intentionally idempotent: createForPaidSubscription() uses the
     * payment/user unique key, so a retry repairs missed commissions without
     * creating duplicate wallet credits.
     *
     * @param  iterable<int|string>  $userIds
     */
    public function reconcileForUsers(iterable $userIds): void
    {
        $userIds = collect($userIds)
            ->filter(fn ($id) => $id !== null && $id !== '')
            ->map(fn ($id) => (string) $id)
            ->unique()
            ->values();

        if ($userIds->isEmpty()) {
            return;
        }

        SubscriptionPayment::query()
            ->whereIn('user_id', $userIds->all())
            ->where('status', 'paid')
            ->whereIn('subscription_type', ['role', 'ads', 'ecom'])
            ->orderBy('id')
            ->get()
            ->each(fn (SubscriptionPayment $payment) => $this->createForPaidSubscription($payment));
    }

    /** referral_commissions ke actual columns (ek baar nikaal ke cache). */
    protected function commissionColumns(): array
    {
        static $columns = null;

        return $columns ??= Schema::getColumnListing((new ReferralCommission)->getTable());
    }
}
