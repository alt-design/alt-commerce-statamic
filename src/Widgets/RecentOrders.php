<?php

namespace AltDesign\AltCommerceStatamic\Widgets;

use AltDesign\AltCommerce\Enum\OrderStatus;
use Carbon\Carbon;
use Statamic\Contracts\Entries\Entry as EntryContract;
use Statamic\Facades\Collection;
use Statamic\Facades\Entry;
use Statamic\Facades\User;
use Statamic\Widgets\VueComponent;
use Statamic\Widgets\Widget;

class RecentOrders extends Widget
{
    public function component(): ?VueComponent
    {
        if (! User::current()->can('view alt-commerce')) {
            return null;
        }

        $collection = Collection::findByHandle('orders');

        if (! $collection) {
            return null;
        }

        $orders = Entry::query()
            ->where('collection', 'orders')
            ->where('order_status', '!=', OrderStatus::DRAFT->value)
            ->orderBy('order_date', 'desc')
            ->limit($this->config('limit', 5))
            ->get()
            ->map(fn (EntryContract $order) => [
                'number' => $order->get('order_number'),
                'status' => $order->get('order_status'),
                'date' => Carbon::parse($order->get('order_date'))->toIso8601String(),
                'total' => $order->get('total'),
                'currency' => $order->get('currency'),
                'url' => $order->editUrl(),
            ])
            ->all();

        return VueComponent::render('alt-commerce-recent-orders', [
            'orders' => $orders,
            'listingUrl' => User::current()->can('view', $collection) ? $collection->showUrl() : null,
        ]);
    }
}
