<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class ReleaseReturn extends Model
{
    use HasFactory;

    protected $fillable = [
        'release_id',
        'release_item_id',
        'quantity',
        'action',
        'reason',
        'operation_token',
        'user_id',
    ];

    public function release()
    {
        return $this->belongsTo(Release::class);
    }

    public function releaseItem()
    {
        return $this->belongsTo(ReleaseItem::class);
    }
}
