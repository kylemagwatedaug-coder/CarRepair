<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <title>Service Update - {{ $reference }}</title>
</head>
<body style="margin:0;padding:24px;background:#f4f5f7;font-family:Arial,Helvetica,sans-serif;color:#1e293b;">
  <div style="max-width:560px;margin:0 auto;background:#ffffff;border:1px solid #e2e8f0;border-radius:12px;overflow:hidden;">
    <div style="background:#0f172a;padding:20px 24px;color:#ffffff;">
      <div style="font-size:15px;font-weight:800;letter-spacing:-0.02em;"><span style="color:#ffffff;">Pit</span><span style="color:#ef633b;">stop</span> <span style="font-size:10px;letter-spacing:2.4px;color:#94a3b8;font-weight:700;margin-left:4px;">AUTO HUB</span></div>
      <h2 style="margin:6px 0 0;font-size:20px;">
        {{ $repairOrder->status === 'Ready for Pickup' ? 'Your Vehicle Is Ready for Pickup!' : 'Service Completed' }}
      </h2>
    </div>

    <div style="padding:24px;">
      <p style="margin:0 0 14px;font-size:14px;line-height:1.6;">
        Hi <strong>{{ $repairOrder->customer?->full_name ?? 'Customer' }}</strong>,
      </p>
      <p style="margin:0 0 16px;font-size:14px;line-height:1.6;">
        @if($repairOrder->status === 'Ready for Pickup')
          Great news! Our workshop team has finished servicing your vehicle and it is now <strong>Ready for Pickup</strong>.
        @else
          Your repair order has been marked as <strong>Completed</strong>. Thank you for trusting Pitstop Auto Hub!
        @endif
      </p>

      <table style="width:100%;border-collapse:collapse;font-size:13px;margin-bottom:16px;">
        <tr>
          <td style="padding:8px 0;border-bottom:1px solid #e2e8f0;color:#64748b;">Reference Code</td>
          <td style="padding:8px 0;border-bottom:1px solid #e2e8f0;font-weight:700;text-align:right;">{{ $reference }}</td>
        </tr>
        <tr>
          <td style="padding:8px 0;border-bottom:1px solid #e2e8f0;color:#64748b;">Current Status</td>
          <td style="padding:8px 0;border-bottom:1px solid #e2e8f0;font-weight:700;text-align:right;">{{ $repairOrder->status }}</td>
        </tr>
        <tr>
          <td style="padding:8px 0;border-bottom:1px solid #e2e8f0;color:#64748b;">Vehicle</td>
          <td style="padding:8px 0;border-bottom:1px solid #e2e8f0;font-weight:700;text-align:right;">
            {{ $repairOrder->vehicle ? "{$repairOrder->vehicle->make} {$repairOrder->vehicle->model} ({$repairOrder->vehicle->plate_no})" : '—' }}
          </td>
        </tr>
        <tr>
          <td style="padding:8px 0;border-bottom:1px solid #e2e8f0;color:#64748b;">Services</td>
          <td style="padding:8px 0;border-bottom:1px solid #e2e8f0;font-weight:700;text-align:right;">
            {{ $repairOrder->services->pluck('name')->implode(', ') ?: 'Auto Repair Service' }}
          </td>
        </tr>
        @if($repairOrder->mechanic)
          <tr>
            <td style="padding:8px 0;border-bottom:1px solid #e2e8f0;color:#64748b;">Assigned Mechanic</td>
            <td style="padding:8px 0;border-bottom:1px solid #e2e8f0;font-weight:700;text-align:right;">
              {{ $repairOrder->mechanic->full_name }}
            </td>
          </tr>
        @endif
        <tr>
          <td style="padding:8px 0;color:#64748b;">Total Estimate / Billing</td>
          <td style="padding:8px 0;font-weight:700;text-align:right;">
            PHP {{ number_format((float) $repairOrder->labor_total + (float) $repairOrder->parts_total, 2) }}
          </td>
        </tr>
      </table>

      <p style="margin:0;font-size:12px;color:#64748b;line-height:1.5;">
        Workshop Hours: Monday – Saturday, 8:00 AM – 5:30 PM. Please present your reference code <strong>{{ $reference }}</strong> upon arrival.
      </p>
    </div>
  </div>
</body>
</html>
