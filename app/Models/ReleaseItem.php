<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class ReleaseItem extends Model
{
    use HasFactory;

    protected $fillable = [
        'release_id',
        'item_id',
        'item_code',
        'item_description',
        'category',
        'quantity_released',
        'uom',
        'lot_number',
        'unit_cost',
        'expiry_date',
    ];

    public function release()
    {
        return $this->belongsTo(Release::class);
    }

    public function item()
    {
        return $this->belongsTo(Item::class);
    }

    public function returnTransactions()
    {
        return $this->hasMany(ReleaseReturn::class);
    }

    public function returnedQuantity(): int
    {
        if ($this->relationLoaded('returnTransactions')) {
            return max(0, (int) $this->returnTransactions->sum('quantity'));
        }

        return max(0, (int) $this->returnTransactions()->sum('quantity'));
    }
}
