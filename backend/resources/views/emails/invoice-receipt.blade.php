<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <title>Official Receipt - {{ $invoiceCode }}</title>
</head>
<body style="margin:0;padding:24px;background:#f4f5f7;font-family:Arial,Helvetica,sans-serif;color:#1e293b;">
  <div style="max-width:600px;margin:0 auto;background:#ffffff;border:1px solid #e2e8f0;border-radius:12px;overflow:hidden;">
    <div style="background:#0f172a;padding:20px 24px;color:#ffffff;">
      <div style="font-size:15px;font-weight:800;letter-spacing:-0.02em;"><span style="color:#ffffff;">Pit</span><span style="color:#ef633b;">stop</span> <span style="font-size:10px;letter-spacing:2.4px;color:#94a3b8;font-weight:700;margin-left:4px;">AUTO HUB</span></div>
      <h2 style="margin:6px 0 0;font-size:20px;">Official Invoice &amp; Payment Receipt ({{ $invoiceCode }})</h2>
    </div>

    <div style="padding:24px;">
      <p style="margin:0 0 16px;font-size:14px;line-height:1.6;">
        Hi <strong>{{ $invoice->repairOrder?->customer?->full_name ?? 'Customer' }}</strong>, here is your official service invoice and payment receipt from Pitstop Auto Hub.
      </p>

      <table style="width:100%;border-collapse:collapse;font-size:13px;margin-bottom:16px;">
        <tr>
          <td style="padding:7px 0;border-bottom:1px solid #e2e8f0;color:#64748b;">Invoice / Order</td>
          <td style="padding:7px 0;border-bottom:1px solid #e2e8f0;font-weight:700;text-align:right;">{{ $invoiceCode }} · {{ $orderCode }}</td>
        </tr>
        <tr>
          <td style="padding:7px 0;border-bottom:1px solid #e2e8f0;color:#64748b;">Issued Date &amp; Status</td>
          <td style="padding:7px 0;border-bottom:1px solid #e2e8f0;font-weight:700;text-align:right;">
            {{ $invoice->issued_at?->format('M d, Y') ?? '—' }} · {{ $invoice->status === 'Partially Paid' ? 'Partial' : $invoice->status }}
          </td>
        </tr>
        <tr>
          <td style="padding:7px 0;border-bottom:1px solid #e2e8f0;color:#64748b;">Vehicle</td>
          <td style="padding:7px 0;border-bottom:1px solid #e2e8f0;font-weight:700;text-align:right;">
            {{ $invoice->repairOrder?->vehicle ? "{$invoice->repairOrder->vehicle->make} {$invoice->repairOrder->vehicle->model} ({$invoice->repairOrder->vehicle->plate_no})" : '—' }}
          </td>
        </tr>
        <tr>
          <td style="padding:7px 0;border-bottom:1px solid #e2e8f0;color:#64748b;">Assigned Mechanic</td>
          <td style="padding:7px 0;border-bottom:1px solid #e2e8f0;font-weight:700;text-align:right;">
            {{ $invoice->repairOrder?->mechanic?->full_name ?? 'Workshop Team' }}
          </td>
        </tr>
      </table>

      <table style="width:100%;border-collapse:collapse;font-size:13px;margin-bottom:16px;">
        <thead>
          <tr style="background:#f8fafc;border-bottom:1px solid #e2e8f0;text-align:left;">
            <th style="padding:8px;">Item</th>
            <th style="padding:8px;">Qty / Hrs</th>
            <th style="padding:8px;text-align:right;">Amount</th>
          </tr>
        </thead>
        <tbody>
          @foreach($invoice->repairOrder?->services ?? [] as $svc)
            <tr style="border-bottom:1px solid #f1f5f9;">
              <td style="padding:8px;">{{ $svc->name }}</td>
              <td style="padding:8px;">{{ $svc->pivot?->hours_billed }} hrs</td>
              <td style="padding:8px;text-align:right;">PHP {{ number_format((float) $svc->pivot?->price, 2) }}</td>
            </tr>
          @endforeach
          @foreach($invoice->repairOrder?->parts ?? [] as $part)
            <tr style="border-bottom:1px solid #f1f5f9;">
              <td style="padding:8px;">{{ $part->name }} ({{ $part->sku }})</td>
              <td style="padding:8px;">{{ $part->pivot?->quantity }}</td>
              <td style="padding:8px;text-align:right;">PHP {{ number_format((float) $part->pivot?->quantity * (float) $part->pivot?->unit_price, 2) }}</td>
            </tr>
          @endforeach
        </tbody>
      </table>

      <table style="width:100%;border-collapse:collapse;font-size:13px;margin-bottom:16px;background:#f8fafc;border-radius:8px;">
        <tr>
          <td style="padding:8px 12px;color:#64748b;">Subtotal</td>
          <td style="padding:8px 12px;font-weight:700;text-align:right;">PHP {{ number_format((float) $invoice->subtotal, 2) }}</td>
        </tr>
        <tr>
          <td style="padding:8px 12px;color:#64748b;">Tax</td>
          <td style="padding:8px 12px;font-weight:700;text-align:right;">PHP {{ number_format((float) $invoice->tax, 2) }}</td>
        </tr>
        <tr>
          <td style="padding:8px 12px;font-weight:700;border-top:1px solid #e2e8f0;">Total</td>
          <td style="padding:8px 12px;font-weight:700;text-align:right;border-top:1px solid #e2e8f0;">PHP {{ number_format((float) $invoice->total, 2) }}</td>
        </tr>
        <tr>
          <td style="padding:8px 12px;color:#059669;">Total Paid</td>
          <td style="padding:8px 12px;font-weight:700;color:#059669;text-align:right;">PHP {{ number_format((float) $invoice->net_paid, 2) }}</td>
        </tr>
        <tr>
          <td style="padding:8px 12px;color:#dc3f2a;">Balance Due</td>
          <td style="padding:8px 12px;font-weight:700;color:#dc3f2a;text-align:right;">PHP {{ number_format((float) $invoice->balance_due, 2) }}</td>
        </tr>
      </table>

      <p style="margin:0;font-size:12px;color:#64748b;line-height:1.5;">
        Thank you for choosing Pitstop Auto Hub! (Mon–Sat · 8:00 AM – 5:30 PM)
      </p>
    </div>
  </div>
</body>
</html>
