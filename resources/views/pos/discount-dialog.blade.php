<dialog id="discount-dialog" aria-labelledby="discount-title"
        class="m-auto w-[min(25rem,94vw)] max-h-[94dvh] overflow-y-auto rounded-3xl bg-white p-5 text-stone-800 shadow-2xl backdrop:bg-stone-950/55 backdrop:backdrop-blur-sm sm:p-6">
    <h2 id="discount-title" class="text-center text-2xl font-bold text-amber-950">Descuento a la orden</h2>

    <div class="mt-4 rounded-2xl bg-amber-900 px-5 py-4 text-white tabular-nums" aria-live="polite">
        <div class="flex items-center justify-between gap-2">
            <output id="discount-preview" class="text-4xl font-black"></output>
            <div class="text-right">
                <p class="text-xs font-bold text-amber-200">Descuento</p>
                <p id="discount-savings" class="text-xl font-bold"></p>
            </div>
        </div>
        <div class="mt-3 flex justify-between gap-2 border-t border-white/20 pt-3 text-sm">
            <span>Subtotal <span id="discount-base"></span></span>
            <strong>Total <span id="discount-net"></span></strong>
        </div>
    </div>

    <div class="mt-4 grid touch-manipulation grid-cols-3 gap-2.5">
        @foreach([1, 2, 3, 4, 5, 6, 7, 8, 9, 'clear', 0, 'back'] as $key)
            <button type="button" data-key="{{ $key }}"
                    @if($key === 'back') aria-label="Borrar último dígito" @endif
                    class="flex h-14 items-center justify-center rounded-xl border border-stone-200 font-bold shadow-sm transition active:scale-95 focus-visible:ring-2 focus-visible:ring-amber-500 disabled:text-stone-500 disabled:cursor-not-allowed sm:h-16
                           {{ is_int($key) ? 'bg-stone-50 text-2xl hover:bg-amber-100' : 'bg-amber-100 text-sm text-amber-900 hover:bg-amber-200' }}">
                @if($key === 'back')
                    <svg class="h-7 w-7" aria-hidden="true" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round">
                        <path d="M9 5h11a2 2 0 0 1 2 2v10a2 2 0 0 1-2 2H9l-7-7 7-7Z M12 9l6 6m0-6-6 6"/>
                    </svg>
                @else
                    {{ $key === 'clear' ? 'Limpiar' : $key }}
                @endif
            </button>
        @endforeach
    </div>

    <div class="mt-5 grid grid-cols-2 gap-3">
        <button type="button" onclick="this.closest('dialog').close()"
                class="h-12 rounded-xl border border-stone-300 font-bold hover:bg-stone-100">Cancelar</button>
        <button type="button" id="apply-discount"
                class="h-12 rounded-xl bg-amber-800 font-bold text-white hover:bg-amber-900">Aplicar</button>
    </div>
</dialog>

<script>
    (() => {
        const dialog = document.getElementById('discount-dialog');
        const keys = dialog.querySelectorAll('[data-key]');
        let draft = 0;
        let replace = true;

        function preview() {
            const savings = discountCents(draft);
            document.getElementById('discount-preview').textContent = `${draft}%`;
            document.getElementById('discount-savings').textContent = `−$${formatPrice(savings)}`;
            document.getElementById('discount-base').textContent = `$${formatPrice(cartSubtotal)}`;
            document.getElementById('discount-net').textContent = `$${formatPrice(cartSubtotal - savings)}`;
            for (const button of keys) {
                const digit = Number(button.dataset.key);
                button.disabled = Number.isInteger(digit) && !replace && draft * 10 + digit > 100;
            }
        }

        document.getElementById('open-discount').addEventListener('click', () => {
            if (checkoutInProgress || !cart.length) return;
            draft = discountPercent;
            replace = true;
            preview();
            dialog.showModal();
        });

        for (const button of keys) {
            button.addEventListener('click', () => {
                const key = button.dataset.key;
                if (key === 'clear') {
                    draft = 0;
                } else if (key === 'back') {
                    draft = Math.floor(draft / 10);
                } else {
                    draft = (replace ? 0 : draft * 10) + Number(key);
                }
                replace = false;
                preview();
            });
        }

        document.getElementById('apply-discount').addEventListener('click', () => {
            discountPercent = draft;
            dialog.close();
            updateCartTotals();
        });
    })();
</script>
