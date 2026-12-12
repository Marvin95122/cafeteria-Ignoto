<dialog id="discount-dialog" aria-labelledby="discount-title"
        class="m-auto w-[min(25rem,94vw)] max-h-[94dvh] overflow-y-auto rounded-3xl bg-white p-5 text-stone-800 shadow-2xl backdrop:bg-stone-950/55 backdrop:backdrop-blur-sm sm:p-6">
    <h2 id="discount-title" class="text-center text-2xl font-bold text-amber-950">Descuento a la orden</h2>

    <div class="mt-4 grid grid-cols-2 gap-1 rounded-xl bg-stone-100 p-1" role="group" aria-label="Tipo de descuento">
        @foreach(['percent' => '% Porcentaje', 'fixed' => '$ Importe fijo'] as $mode => $label)
            <button type="button" data-mode="{{ $mode }}" class="min-h-11 rounded-lg text-sm font-bold text-stone-600 aria-pressed:bg-white aria-pressed:text-amber-900 aria-pressed:shadow-sm">
                {{ $label }}
            </button>
        @endforeach
    </div>

    <div class="mt-3 rounded-2xl bg-amber-900 px-4 py-3 text-white tabular-nums" aria-live="polite">
        <div class="flex items-center justify-between gap-1">
            <output id="discount-preview" class="text-2xl font-black sm:text-3xl"></output>
            <button type="button" data-key="clear" class="min-h-11 px-2 text-sm font-bold underline underline-offset-4">Limpiar</button>
        </div>
        <div class="flex justify-between gap-2 border-t border-white/20 pt-2 text-sm">
            <span>Subtotal</span><span id="discount-base"></span>
        </div>
        <div class="flex justify-between gap-2 text-sm text-amber-100">
            <span>Descuento</span><span id="discount-savings"></span>
        </div>
        <div class="mt-1 flex justify-between gap-2 font-bold">
            <span>Total</span><span id="discount-net"></span>
        </div>
    </div>

    <div class="mt-4 grid touch-manipulation grid-cols-3 gap-2.5">
        @foreach([1, 2, 3, 4, 5, 6, 7, 8, 9, '.', 0, 'back'] as $key)
            <button type="button" data-key="{{ $key }}"
                    @if($key === 'back') aria-label="Borrar último dígito" @endif
                    class="flex h-12 items-center justify-center rounded-xl border border-stone-200 font-bold shadow-sm transition active:scale-95 focus-visible:ring-2 focus-visible:ring-amber-500 disabled:text-stone-500 disabled:cursor-not-allowed sm:h-14
                           {{ is_int($key) ? 'bg-stone-50 text-2xl hover:bg-amber-100' : 'bg-amber-100 text-2xl text-amber-900 hover:bg-amber-200' }}">
                @if($key === 'back')
                    <svg class="h-7 w-7" aria-hidden="true" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round">
                        <path d="M9 5h11a2 2 0 0 1 2 2v10a2 2 0 0 1-2 2H9l-7-7 7-7Z M12 9l6 6m0-6-6 6"/>
                    </svg>
                @else
                    {{ $key }}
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
        const modes = dialog.querySelectorAll('[data-mode]');
        let fixed = false;
        let draft = '0';
        let replace = true;

        function amount() {
            return hundredths(draft.replace(/\.$/, ''));
        }

        function preview() {
            const savings = fixed ? amount() : discountCents(Number(draft));
            document.getElementById('discount-preview').textContent = fixed ? '$' + draft : draft + '%';
            document.getElementById('discount-savings').textContent = '−$' + formatPrice(savings);
            document.getElementById('discount-base').textContent = '$' + formatPrice(cartSubtotal);
            document.getElementById('discount-net').textContent = '$' + formatPrice(cartSubtotal - savings);
            for (const button of modes) {
                button.setAttribute('aria-pressed', String((button.dataset.mode === 'fixed') === fixed));
            }
            for (const button of keys) {
                const key = button.dataset.key;
                if (key === '.') {
                    button.disabled = !fixed || (!replace && draft.includes('.'));
                } else if (/^[0-9]$/.test(key)) {
                    const next = (replace ? '' : draft) + key;
                    const cents = hundredths(next);
                    button.disabled = fixed ? cents === null || cents > cartSubtotal : Number(next) > 100;
                }
            }
        }

        document.getElementById('open-discount').addEventListener('click', () => {
            if (checkoutInProgress || !cart.length) return;
            fixed = discountFixed > 0;
            draft = fixed ? formatPrice(discountFixed) : String(discountPercent);
            replace = true;
            preview();
            dialog.showModal();
        });

        for (const button of modes) {
            button.addEventListener('click', () => {
                if (button.getAttribute('aria-pressed') === 'true') return;
                fixed = button.dataset.mode === 'fixed';
                draft = '0';
                replace = true;
                preview();
            });
        }

        for (const button of keys) {
            button.addEventListener('click', () => {
                const key = button.dataset.key;
                if (key === 'clear') {
                    draft = '0';
                } else if (key === 'back') {
                    draft = draft.slice(0, -1) || '0';
                } else if (key === '.') {
                    draft = (replace ? '0' : draft) + '.';
                } else {
                    draft = (replace || draft === '0' ? '' : draft) + key;
                }
                replace = false;
                preview();
            });
        }

        document.getElementById('apply-discount').addEventListener('click', () => {
            discountPercent = fixed ? 0 : Number(draft);
            discountFixed = fixed ? amount() : 0;
            dialog.close();
            updateCartTotals();
        });
    })();
</script>
