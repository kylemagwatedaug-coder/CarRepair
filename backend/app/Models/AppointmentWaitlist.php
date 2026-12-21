<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class AppointmentWaitlist extends Model
{
    protected $table = 'appointment_waitlist';
    protected $fillable = ['customer_id', 'vehicle_id', 'service_id', 'preferred_date', 'time_slot', 'status', 'note'];
    protected $casts = ['preferred_date' => 'date'];
    public function customer() { return $this->belongsTo(Customer::class); }
    public function vehicle() { return $this->belongsTo(Vehicle::class); }
    public function service() { return $this->belongsTo(Service::class); }
}
