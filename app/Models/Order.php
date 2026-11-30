<?php

namespace App\Models;

use App\Enums\MarketplaceEventType;
use App\Observers\OrderObserver;
use Illuminate\Database\Eloquent\Attributes\ObservedBy;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[ObservedBy(OrderObserver::class)]
#[Fillable(['external_id', 'store', 'value', 'status', 'status_changed_at'])]
class Order extends Model
{
    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'value' => 'decimal:2',
            'status' => MarketplaceEventType::class,
            'status_changed_at' => 'datetime',
        ];
    }

    /**
     * @return HasMany<MarketplaceEvent, $this>
     */
    public function events(): HasMany
    {
        return $this->hasMany(MarketplaceEvent::class)->orderBy('occurred_at');
    }

    /**
     * @return HasMany<Payment, $this>
     */
    public function payments(): HasMany
    {
        return $this->hasMany(Payment::class);
    }
}
