<ui-widget title="Low stock" icon="package-box-crate">
    <template #actions>
        <span class="text-xs text-gray-600 dark:text-gray-400">At or below {{ $threshold }}</span>
    </template>

    @if ($products->isEmpty())
        <p class="p-4 text-sm text-gray-600 dark:text-gray-400">Nothing is low on stock.</p>
    @else
        <ul class="px-4 py-2">
            @foreach ($products as $product)
                <li class="flex items-center justify-between py-2">
                    <a v-pre href="{{ $product['edit_url'] }}" class="font-medium">{{ $product['title'] }}</a>
                    <span class="font-medium {{ $product['on_hand'] <= 0 ? 'text-red-600 dark:text-red-400' : '' }}">{{ $product['on_hand'] }}</span>
                </li>
            @endforeach
        </ul>
    @endif
</ui-widget>
