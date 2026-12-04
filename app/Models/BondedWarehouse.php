<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Guarded;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

#[Guarded([])]
class BondedWarehouse extends Model
{
    use SoftDeletes;

    public function items() {
        return $this->hasMany(BondedItem::class);
    }
    public function senderWarehouse(): BelongsTo
    {
        return $this->belongsTo(Warehouse::class, 'transferred_by');
    }

    public function recipientWarehouse(): BelongsTo
    {
        return $this->belongsTo(Warehouse::class, 'transferred_to');
    }
    public function transfer() {
        return $this->hasOne(Transfer::class);
    }

    public function decidedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'decided_by');
    }

}
