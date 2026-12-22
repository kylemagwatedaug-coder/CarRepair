<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title>Payment Receipt - {{ $paymentCode }}</title>
</head>
<body style="margin:0;padding:24px;background:#f4f5f7;font-family:Arial,Helvetica,sans-serif;color:#1e293b;">
  <div style="max-width:600px;margin:0 auto;background:#ffffff;border:1px solid #e2e8f0;border-radius:12px;overflow:hidden;">
    <div style="background:#0f172a;padding:20px 24px;color:#ffffff;">
      <div style="font-size:15px;font-weight:800;"><span style="color:#ffffff;">Pit</span><span style="color:#ef633b;">stop</span> <span style="font-size:10px;letter-spacing:2px;color:#94a3b8;">AUTO HUB</span></div>
      <h1 style="margin:8px 0 0;font-size:20px;">Payment Receipt</h1>
    </div>
    <div style="padding:24px;">
      <p style="margin:0 0 16px;line-height:1.6;">Hi <strong>{{ $payment->invoice?->repairOrder?->customer?->full_name ?? 'Customer' }}</strong>,</p>
      <p style="margin:0 0 18px;line-height:1.6;">Your payment has been recorded by Pitstop Auto Hub. Keep this email as your payment confirmation.</p>
      <table style="width:100%;border-collapse:collapse;font-size:14px;">
        <tr><td style="padding:9px 0;border-bottom:1px solid #e2e8f0;color:#64748b;">Receipt</td><td style="padding:9px 0;border-bottom:1px solid #e2e8f0;text-align:right;font-weight:700;">{{ $paymentCode }}</td></tr>
        <tr><td style="padding:9px 0;border-bottom:1px solid #e2e8f0;color:#64748b;">Invoice / Repair order</td><td style="padding:9px 0;border-bottom:1px solid #e2e8f0;text-align:right;font-weight:700;">{{ $invoiceCode }} · {{ $orderCode }}</td></tr>
        <tr><td style="padding:9px 0;border-bottom:1px solid #e2e8f0;color:#64748b;">Vehicle</td><td style="padding:9px 0;border-bottom:1px solid #e2e8f0;text-align:right;font-weight:700;">{{ $payment->invoice?->repairOrder?->vehicle ? $payment->invoice->repairOrder->vehicle->make.' '.$payment->invoice->repairOrder->vehicle->model.' ('.$payment->invoice->repairOrder->vehicle->plate_no.')' : '—' }}</td></tr>
        <tr><td style="padding:9px 0;border-bottom:1px solid #e2e8f0;color:#64748b;">Payment date</td><td style="padding:9px 0;border-bottom:1px solid #e2e8f0;text-align:right;font-weight:700;">{{ $payment->paid_at?->format('M d, Y') ?? '—' }}</td></tr>
        <tr><td style="padding:9px 0;border-bottom:1px solid #e2e8f0;color:#64748b;">Method</td><td style="padding:9px 0;border-bottom:1px solid #e2e8f0;text-align:right;font-weight:700;">{{ $payment->method }}</td></tr>
        @if($payment->reference_no)
          <tr><td style="padding:9px 0;border-bottom:1px solid #e2e8f0;color:#64748b;">Reference</td><td style="padding:9px 0;border-bottom:1px solid #e2e8f0;text-align:right;font-weight:700;">{{ $payment->reference_no }}</td></tr>
        @endif
        <tr><td style="padding:12px 0;color:#64748b;">Amount paid</td><td style="padding:12px 0;text-align:right;font-size:20px;font-weight:800;color:#15803d;">PHP {{ number_format((float) $payment->amount, 2) }}</td></tr>
      </table>
      <p style="margin:18px 0 0;padding:14px;background:#f8fafc;border-radius:8px;line-height:1.5;">Invoice balance after this payment: <strong>PHP {{ number_format((float) ($payment->invoice?->balance_due ?? 0), 2) }}</strong></p>
      <p style="margin:18px 0 0;font-size:12px;color:#64748b;line-height:1.5;">Thank you for choosing Pitstop Auto Hub. Contact the workshop if you have questions about this receipt.</p>
    </div>
  </div>
</body>
</html>
