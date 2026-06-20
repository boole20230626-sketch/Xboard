<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class ClientOrderIdempotency extends Model
{
    protected $table = 'v2_client_order_idempotency';
    protected $dateFormat = 'U';
    protected $guarded = ['id'];
    protected $casts = [
        'created_at' => 'timestamp',
        'updated_at' => 'timestamp',
    ];
}
