<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Supplier extends Model
{
    protected $fillable = ['name', 'contact_no', 'email', 'address'];

    public function parts()
    {
        return $this->hasMany(Part::class);
    }
}
