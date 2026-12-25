<?php

namespace App\Models;

use App\Support\Money;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Order extends Model
{
    use HasFactory;
    protected $fillable = ['client_id', 'total_amount', 'status'];
    protected $casts = ['client_id' => 'integer', 'total_amount' => 'decimal:2'];

    public function client(): BelongsTo
    {
        return $this->belongsTo(Client::class);
    }

    public function items(): HasMany
    {
        return $this->hasMany(OrderItem::class);
    }

    public function products(): BelongsToMany
    {
        return $this->belongsToMany(Product::class, 'order_items')
            ->withPivot('quantity', 'unit_price')->withTimestamps();
    }

    public function recalculateTotal(): void
    {
        $total = $this->items()->get()->sum(
            fn (OrderItem $item) => Money::toCents($item->unit_price) * $item->quantity
        );
        $this->update(['total_amount' => Money::fromCents($total)]);
    }
}
