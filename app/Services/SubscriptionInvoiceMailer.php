<?php

namespace App\Services;

use App\Models\SubscriptionPayment;
use App\Models\User;
use Dompdf\Dompdf;
use Illuminate\Mail\Message;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Mail;
use RuntimeException;

class SubscriptionInvoiceMailer
{
    public function __construct(private PaymentHistoryService $history)
    {
    }

    public function send(SubscriptionPayment $payment, User $user): void
    {
        $row = $this->history->rows(collect([$payment]))[0];
        $date = Carbon::parse($row['purchase_date'])->setTimezone('Asia/Kolkata');
        $invoiceNumber = 'INV-'.$date->format('Ym').'-'.substr((string) $payment->getKey(), -8);
        $amount = (float) $row['amount'];
        $taxable = round($amount / 1.18, 2);
        $gst = round($amount - $taxable, 2);
        $state = strtolower(trim((string) $user->states()->latest('id')->value('state')));
        $interstate = $state !== '' && !in_array($state, ['mh', '27'], true) && !str_contains($state, 'maharashtra');
        $cgst = round($gst / 2, 2);
        $taxes = $interstate ? ['IGST (18%)' => $gst] : ['CGST (9%)' => $cgst, 'SGST (9%)' => round($gst - $cgst, 2)];
        $logoPath = public_path('images/rti-media-logo.png');
        $logoDataUri = is_file($logoPath)
            ? 'data:image/png;base64,'.base64_encode((string) file_get_contents($logoPath))
            : null;
        $data = compact('row', 'date', 'invoiceNumber', 'amount', 'taxable', 'taxes', 'logoDataUri');

        $pdf = new Dompdf(['defaultFont' => 'DejaVu Sans', 'isRemoteEnabled' => false]);
        $pdf->loadHtml(view('payment-invoice', $data)->render(), 'UTF-8');
        $pdf->setPaper('A4');
        $pdf->render();
        $attachment = $pdf->output();

        $sent = Mail::send('payment-invoice', $data, function (Message $message) use ($user, $invoiceNumber, $attachment): void {
            $message->to($user->email)
                ->subject('RTI India News Tax Invoice '.$invoiceNumber)
                ->attachData($attachment, $invoiceNumber.'.pdf', ['mime' => 'application/pdf']);
        });

        if ($sent === null) {
            throw new RuntimeException('Invoice email was not sent.');
        }
    }
}
