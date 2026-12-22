<?php

namespace App\Jobs;

use App\Models\SubscriptionPayment;
use App\Models\User;
use App\Services\SubscriptionInvoiceMailer;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\DB;

class SendSubscriptionInvoice implements ShouldQueue
{
    use Queueable;

    public int $tries = 4;

    public function __construct(public int $paymentId)
    {
    }

    public function backoff(): array
    {
        return [60, 300, 900];
    }

    public function handle(SubscriptionInvoiceMailer $mailer): void
    {
        DB::transaction(function () use ($mailer): void {
            $payment = SubscriptionPayment::query()->lockForUpdate()->find($this->paymentId);
            if ($payment === null || $payment->status !== 'paid' || $payment->invoice_emailed_at !== null) {
                return;
            }

            $buyer = User::query()->find($payment->user_id);
            if (! filter_var($buyer?->email, FILTER_VALIDATE_EMAIL)) {
                return;
            }

            $mailer->send($payment, $buyer);
            $payment->forceFill(['invoice_emailed_at' => now()])->saveQuietly();
        });
    }
}
