<?php

namespace AltDesign\AltCommerceStatamic\Models;

use Illuminate\Database\Eloquent\Model;
use Statamic\Facades\Entry;
use Statamic\Facades\User;

/**
 * @property string $product_id
 * @property string|null $sku
 * @property int $quantity
 * @property string|null $reason
 * @property string|null $reference
 * @property string|null $note
 * @property string|null $user_id
 */
class StockMovement extends Model
{
    protected $guarded = [];

    protected $casts = [
        'quantity' => 'integer',
    ];

    /**
     * The latest movements of a product. The order behind each one is named only for a user who can see orders.
     *
     * @return array<int, array<string, mixed>>
     */
    public static function recentFor(string $productId): array
    {
        $canSeeOrders = (bool) User::current()?->can('view alt-commerce');

        return static::query()
            ->where('product_id', $productId)
            ->latest('id')
            ->limit(5)
            ->get()
            ->map(function (self $movement) use ($canSeeOrders) {
                $order = $canSeeOrders && $movement->reason === 'order' ? Entry::find($movement->reference) : null;

                return [
                    ...$movement->only(['quantity', 'reason', 'note', 'created_at']),
                    'order_number' => $order?->get('order_number'),
                    'order_url' => $order?->editUrl(),
                ];
            })
            ->all();
    }
}
