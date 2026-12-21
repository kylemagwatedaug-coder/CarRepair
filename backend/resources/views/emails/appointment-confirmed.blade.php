<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <title>Appointment Confirmed - {{ $reference }}</title>
</head>
<body style="margin:0;padding:24px;background:#f4f5f7;font-family:Arial,Helvetica,sans-serif;color:#1e293b;">
  <div style="max-width:560px;margin:0 auto;background:#ffffff;border:1px solid #e2e8f0;border-radius:12px;overflow:hidden;">
    <div style="background:#0f172a;padding:20px 24px;color:#ffffff;">
      <div style="font-size:15px;font-weight:800;letter-spacing:-0.02em;"><span style="color:#ffffff;">Pit</span><span style="color:#ef633b;">stop</span> <span style="font-size:10px;letter-spacing:2.4px;color:#94a3b8;font-weight:700;margin-left:4px;">AUTO HUB</span></div>
      <h2 style="margin:6px 0 0;font-size:20px;">Appointment Confirmed</h2>
    </div>

    <div style="padding:24px;">
      <p style="margin:0 0 14px;font-size:14px;line-height:1.6;">
        Hi <strong>{{ $repairOrder->customer?->full_name ?? 'Customer' }}</strong>,
      </p>
      <p style="margin:0 0 16px;font-size:14px;line-height:1.6;">
        Your service appointment has been <strong>confirmed</strong> by our workshop team. Please see your schedule details below:
      </p>

      @if($customMessage)
        <div style="margin:0 0 16px;padding:12px 14px;background:#fff7ed;border-left:3px solid #dc3f2a;border-radius:6px;font-size:13px;line-height:1.5;color:#334155;">
          {{ $customMessage }}
        </div>
      @endif

      <table style="width:100%;border-collapse:collapse;font-size:13px;margin-bottom:16px;">
        <tr>
          <td style="padding:8px 0;border-bottom:1px solid #e2e8f0;color:#64748b;">Reference Code</td>
          <td style="padding:8px 0;border-bottom:1px solid #e2e8f0;font-weight:700;text-align:right;">{{ $reference }}</td>
        </tr>
        <tr>
          <td style="padding:8px 0;border-bottom:1px solid #e2e8f0;color:#64748b;">Schedule</td>
          <td style="padding:8px 0;border-bottom:1px solid #e2e8f0;font-weight:700;text-align:right;">
            {{ $repairOrder->appointment_at ? $repairOrder->appointment_at->format('M d, Y g:i A') : 'Walk-in' }}
          </td>
        </tr>
        <tr>
          <td style="padding:8px 0;border-bottom:1px solid #e2e8f0;color:#64748b;">Vehicle</td>
          <td style="padding:8px 0;border-bottom:1px solid #e2e8f0;font-weight:700;text-align:right;">
            {{ $repairOrder->vehicle ? "{$repairOrder->vehicle->make} {$repairOrder->vehicle->model} ({$repairOrder->vehicle->plate_no})" : '—' }}
          </td>
        </tr>
        <tr>
          <td style="padding:8px 0;border-bottom:1px solid #e2e8f0;color:#64748b;">Availed Services</td>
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
          <td style="padding:8px 0;{{ ($repairOrder->invoice && $repairOrder->invoice->netPaidAmount() > 0) ? 'border-bottom:1px solid #e2e8f0;' : '' }}color:#64748b;">Estimated Total</td>
          <td style="padding:8px 0;{{ ($repairOrder->invoice && $repairOrder->invoice->netPaidAmount() > 0) ? 'border-bottom:1px solid #e2e8f0;' : '' }}font-weight:700;text-align:right;">
            PHP {{ number_format((float) ($repairOrder->invoice?->total ?? ((float) $repairOrder->labor_total + (float) $repairOrder->parts_total)), 2) }}
          </td>
        </tr>
        @if($repairOrder->invoice && $repairOrder->invoice->netPaidAmount() > 0)
          <tr>
            <td style="padding:8px 0;border-bottom:1px solid #e2e8f0;color:#64748b;">Amount Paid ({{ $repairOrder->invoice->status === 'Partially Paid' ? 'Partial' : $repairOrder->invoice->status }})</td>
            <td style="padding:8px 0;border-bottom:1px solid #e2e8f0;font-weight:700;text-align:right;color:#15803d;">
              PHP {{ number_format((float) $repairOrder->invoice->netPaidAmount(), 2) }}
            </td>
          </tr>
          <tr>
            <td style="padding:8px 0;color:#64748b;">Remaining Balance</td>
            <td style="padding:8px 0;font-weight:700;text-align:right;">
              PHP {{ number_format((float) $repairOrder->invoice->balance_due, 2) }}
            </td>
          </tr>
        @endif
      </table>

      <p style="margin:0;font-size:12px;color:#64748b;line-height:1.5;">
        You can also track your live repair status anytime on our website under <strong>My Appointments</strong> using your plate number and email address.
      </p>
    </div>
  </div>
</body>
</html>
