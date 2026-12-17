<script>
import { FieldtypeMixin as Fieldtype } from '@statamic/cms';
import OrderStatusBadge from '../components/OrderStatusBadge.vue';

export default {
    mixins: [Fieldtype],
    components: { OrderStatusBadge },
};
</script>

<template>
    <div>
        <OrderStatusBadge :value="value" />
    </div>
</template>
