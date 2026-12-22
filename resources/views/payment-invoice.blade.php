<!doctype html>
<html lang="en">
<body>
    <table width="100%" cellpadding="0" cellspacing="0" style="margin-bottom: 16px;">
        <tr>
            <td style="vertical-align: middle;">
                <h1 style="margin: 0 0 8px;">RTI India News Tax Invoice</h1>
                <p style="margin: 0;">RTI India News Network<br>
                    Nariman Point, Mumbai, Maharashtra, India - 400021<br>
                    GSTIN 27AABCR1234F1Z5</p>
            </td>
            @if ($logoDataUri)
                <td align="right" style="vertical-align: middle;">
                    <img src="{{ $logoDataUri }}" alt="RTI Media logo" width="110" style="display: block; width: 110px; height: auto;">
                </td>
            @endif
        </tr>
    </table>

    <p>Invoice {{ $invoiceNumber }}<br>
        Date {{ $date->format('d M Y') }}<br>
        Billed to {{ $row['user']['name'] }} ({{ $row['user']['email'] }})</p>

    <table cellpadding="6" border="1" cellspacing="0">
        <tbody>
            <tr><th scope="row">Service</th><td>{{ $row['plan']['title'] ?? $row['module_label'].' Plan' }}</td></tr>
            <tr><th scope="row">SAC</th><td>998431</td></tr>
            @if ($row['start_date'] || $row['end_date'])
                <tr><th scope="row">Validity</th><td>{{ $row['start_date'] ?? '—' }} to {{ $row['end_date'] ?? 'No expiry' }}</td></tr>
            @endif
            <tr><th scope="row">Taxable amount</th><td>{{ $row['currency'] }} {{ number_format($taxable, 2) }}</td></tr>
            @foreach ($taxes as $label => $tax)
                <tr><th scope="row">{{ $label }}</th><td>{{ $row['currency'] }} {{ number_format($tax, 2) }}</td></tr>
            @endforeach
            <tr><th scope="row">Total paid</th><td>{{ $row['currency'] }} {{ number_format($amount, 2) }}</td></tr>
            <tr><th scope="row">Payment reference</th><td>{{ $row['razorpay_payment_id'] ?? $row['payment_id'] }}</td></tr>
        </tbody>
    </table>

    <p>This is a computer-generated invoice. For billing support, email rticheck@gmail.com and include your invoice number.</p>
</body>
</html>
