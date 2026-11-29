<button type="button" onclick="openTicketCancellation(this)"
        data-cancel-ticket="{{ $order->id }}" data-action="{{ $cancelRoute }}" data-version="{{ $order->lifecycle_version }}"
        data-method="{{ $order->payment_method }}" data-total="{{ number_format($order->total, 2) }}"
        data-positive="{{ $order->total > 0 ? 'yes' : 'no' }}" data-return="{{ $canReturn ? 'yes' : 'no' }}"
        class="min-h-9 rounded-lg border border-red-200 bg-red-50 px-3 py-1.5 text-xs font-bold text-red-700 hover:bg-red-100">
    {{ $buttonLabel ?? 'Cancelar' }}
</button>
