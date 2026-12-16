<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <title>Booking Received - {{ $reference }}</title>
</head>
<body style="margin:0;padding:24px;background:#f4f5f7;font-family:Arial,Helvetica,sans-serif;color:#1e293b;">
  <div style="max-width:560px;margin:0 auto;background:#ffffff;border:1px solid #e2e8f0;border-radius:12px;overflow:hidden;">
    <div style="background:#0f172a;padding:20px 24px;color:#ffffff;">
      <div style="font-size:11px;letter-spacing:1.4px;text-transform:uppercase;color:#f87171;font-weight:700;">CarRepair Auto Service Center</div>
      <h2 style="margin:6px 0 0;font-size:20px;">Booking Received (Pending Review)</h2>
    </div>

    <div style="padding:24px;">
      <p style="margin:0 0 14px;font-size:14px;line-height:1.6;">
        Hi <strong>{{ $repairOrder->customer?->full_name ?? 'Customer' }}</strong>,
      </p>
      <p style="margin:0 0 16px;font-size:14px;line-height:1.6;">
        Thank you for booking with CarRepair! Your appointment request has been received and is currently <strong>Pending</strong> confirmation from our service advisor.
      </p>

      <table style="width:100%;border-collapse:collapse;font-size:13px;margin-bottom:16px;">
        <tr>
          <td style="padding:8px 0;border-bottom:1px solid #e2e8f0;color:#64748b;">Reference Code</td>
          <td style="padding:8px 0;border-bottom:1px solid #e2e8f0;font-weight:700;text-align:right;">{{ $reference }}</td>
        </tr>
        <tr>
          <td style="padding:8px 0;border-bottom:1px solid #e2e8f0;color:#64748b;">Preferred Schedule</td>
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
          <td style="padding:8px 0;border-bottom:1px solid #e2e8f0;color:#64748b;">Requested Services</td>
          <td style="padding:8px 0;border-bottom:1px solid #e2e8f0;font-weight:700;text-align:right;">
            {{ $repairOrder->services->pluck('name')->implode(', ') ?: 'Auto Repair Service' }}
          </td>
        </tr>
        <tr>
          <td style="padding:8px 0;border-bottom:1px solid #e2e8f0;color:#64748b;">Preferred Mechanic</td>
          <td style="padding:8px 0;border-bottom:1px solid #e2e8f0;font-weight:700;text-align:right;">
            {{ $repairOrder->mechanic?->full_name ?? 'Any available mechanic' }}
          </td>
        </tr>
        <tr>
          <td style="padding:8px 0;color:#64748b;">Estimated Labor Total</td>
          <td style="padding:8px 0;font-weight:700;text-align:right;">
            PHP {{ number_format((float) $repairOrder->labor_total, 2) }}
          </td>
        </tr>
      </table>

      <p style="margin:0;font-size:12px;color:#64748b;line-height:1.5;">
        Need to reschedule or cancel while your booking is still pending? Open <strong>My Appointments</strong> on our website using your plate number and email address.
      </p>
    </div>
  </div>
</body>
</html>
