<?php

namespace App\Console\Commands;

use App\Mail\CustomerReminderMail;
use App\Models\RepairOrder;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Throwable;

class SendCustomerReminders extends Command
{
    protected $signature = 'workshop:send-customer-reminders';
    protected $description = 'Send appointment, pickup, and outstanding balance reminder emails.';

    public function handle(): int
    {
        $tomorrow = now()->addDay()->toDateString();
        $orders = RepairOrder::with(['customer', 'vehicle', 'invoice'])
            ->where(function ($query) use ($tomorrow) {
                $query->whereDate('appointment_at', $tomorrow)->orWhere('status', 'Ready for Pickup')
                    ->orWhereHas('invoice', fn ($invoice) => $invoice->whereDate('issued_at', '<=', now()->subDays(7)->toDateString())->where('status', '!=', 'Paid')->where('status', '!=', 'Void'));
            })->get();

        $sent = 0;
        foreach ($orders as $order) {
            $type = $order->appointment_at?->toDateString() === $tomorrow ? 'appointment'
                : ($order->status === 'Ready for Pickup' ? 'pickup' : 'balance');
            if (! $order->customer?->email) continue;
            $alreadySent = DB::table('reminder_deliveries')->where('repair_order_id', $order->id)->where('reminder_type', $type)->whereDate('sent_date', now()->toDateString())->exists();
            if ($alreadySent) continue;
            $reference = 'RO-'.str_pad((string) $order->id, 4, '0', STR_PAD_LEFT);
            $balance = $order->invoice?->balance_due;
            $message = match ($type) {
                'appointment' => "Reminder: your appointment {$reference} is scheduled for {$order->appointment_at->format('M j, Y g:i A')}.",
                'pickup' => "Your vehicle for repair order {$reference} is ready for pickup. Please contact the workshop if you need assistance.",
                default => "Our records show a remaining balance of PHP ".number_format((float) $balance, 2)." for repair order {$reference}. Please contact the workshop if you have already paid.",
            };
            try {
                Mail::to($order->customer->email)->send(new CustomerReminderMail($message));
                DB::table('reminder_deliveries')->insert(['repair_order_id' => $order->id, 'reminder_type' => $type, 'sent_date' => now()->toDateString(), 'created_at' => now(), 'updated_at' => now()]);
                $sent++;
            } catch (Throwable $error) {
                report($error);
            }
        }
        $this->info("Sent {$sent} customer reminder(s).");
        return self::SUCCESS;
    }
}
