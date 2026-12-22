<?php

namespace App\Models;

use App\Jobs\SendSubscriptionInvoice;
use App\Services\PaymentHistoryService;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Throwable;

#[Fillable(['user_id', 'plan_id', 'subscription_type', 'user_subscription_id', 'user_plan_subscription_id', 'razorpay_order_id', 'razorpay_payment_id', 'razorpay_signature', 'amount', 'currency', 'status', 'failure_code', 'failure_description', 'gateway_response'])]
class SubscriptionPayment extends Model
{
    protected $table = 'subscription_payments';

    protected static function booted(): void
    {
        static::saved(function (self $payment): void {
            if (! $payment->isDirty('status') || $payment->status !== 'paid'
                || ! in_array($payment->subscription_type, PaymentHistoryService::MODULES, true)) {
                return;
            }

            $paymentId = (int) $payment->getKey();
            $payment->getConnection()->afterCommit(static function () use ($paymentId): void {
                try {
                    SendSubscriptionInvoice::dispatch($paymentId);
                } catch (Throwable $error) {
                    report($error);
                }
            });
        });
    }

    protected function casts(): array
    {
        return [
            'amount' => 'decimal:2',
            'gateway_response' => 'array',
            'invoice_emailed_at' => 'datetime',
        ];
    }
}
