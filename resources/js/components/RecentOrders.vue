<script setup>
import { DateFormatter } from '@statamic/cms';
import { Widget } from '@statamic/cms/ui';
import OrderStatusBadge from './OrderStatusBadge.vue';
import Price from './Price.vue';

defineProps({
    orders: Array,
    listingUrl: String,
});
</script>

<template>
    <Widget title="Recent orders" icon="shopping-cart" :href="listingUrl">
        <p v-if="!orders.length" class="p-4 text-sm text-gray-600 dark:text-gray-400">No orders yet.</p>
        <ul v-else class="px-4 py-2">
            <li v-for="order in orders" :key="order.url" class="recent-order">
                <div>
                    <a :href="order.url" class="font-medium">{{ order.number }}</a>
                    <time class="block text-xs text-gray-600 dark:text-gray-400" :datetime="order.date">{{ DateFormatter.format(order.date, { dateStyle: 'short', timeStyle: 'short' }) }}</time>
                </div>
                <OrderStatusBadge :value="order.status" />
                <Price class="recent-order-total" :amount="order.total" :currency="order.currency" />
            </li>
        </ul>
    </Widget>
</template>

<style scoped>
.recent-order {
    display: grid;
    grid-template-columns: 1fr auto 6rem;
    align-items: center;
    gap: 1rem;
    padding: 0.5rem 0;
}
.recent-order-total {
    text-align: right;
}
</style>
