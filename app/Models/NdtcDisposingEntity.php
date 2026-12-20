<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class NdtcDisposingEntity extends Model
{
    protected $fillable = [
        'name', 'yard_name', 'address_line_1', 'address_line_2', 'city', 'state',
        'zip', 'county', 'phone_number', 'phone_type', 'created_by',
    ];

    protected $appends = ['display_name'];

    // "Copart - NY - Newburgh"
    public function getDisplayNameAttribute(): string
    {
        return implode(' - ', array_filter([$this->name, $this->state, $this->yard_name]));
    }
}
