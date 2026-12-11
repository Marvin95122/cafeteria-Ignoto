<style>#ticket-cancellation [hidden] { display: none !important; }</style>
<dialog id="ticket-cancellation" aria-labelledby="ticket-cancellation-title"
        class="w-11/12 max-w-lg max-h-[90vh] overflow-y-auto rounded-2xl border border-red-200 bg-white shadow-2xl backdrop:bg-stone-900/60"
        data-open-register="{{ $payoutRegister?->id }}">
    <div class="flex items-center justify-between gap-3 border-b border-red-100 bg-red-50 p-4">
        <h2 id="ticket-cancellation-title" class="font-serif text-xl font-bold text-red-900">Cancelar ticket #<span data-ticket-number></span></h2>
        <button type="button" onclick="this.closest('dialog').close()" aria-label="Cerrar" class="h-10 w-10 rounded-full text-lg font-bold text-stone-600 hover:bg-white">×</button>
    </div>
    <form method="POST" class="space-y-4 p-4 sm:p-5">
        @csrf
        <input type="hidden" name="version">
        <input type="hidden" name="payout_register_id" value="{{ $payoutRegister?->id }}">
        <p data-cancel-blocked role="alert" class="rounded-lg bg-red-50 p-3 text-sm font-bold text-red-800" hidden></p>
        <p data-payment-note class="rounded-lg border border-amber-200 bg-amber-50 p-3 text-sm text-stone-800" hidden></p>

        <label class="block text-sm font-bold text-stone-700">
            Inventario
            <select name="action_type" aria-describedby="ticket-cancellation-stock" required class="mt-1 w-full rounded-lg border-stone-300">
                <option value="" disabled selected>Selecciona una opción</option>
                <option value="devolver">Devolver insumos al inventario</option>
                <option value="merma">Registrar como merma</option>
            </select>
        </label>
        <p id="ticket-cancellation-stock" class="text-sm text-stone-600"></p>
        <label class="block text-sm font-bold text-stone-700">
            Motivo de cancelación
            <textarea name="cancellation_reason" rows="2" required minlength="5" maxlength="255" class="mt-1 w-full rounded-lg border-stone-300 text-base"></textarea>
        </label>
        <label class="block text-sm font-bold text-stone-700">
            Tu contraseña
            <input type="password" name="admin_password" autocomplete="current-password" required class="mt-1 w-full rounded-lg border-stone-300 text-base">
        </label>
        <div class="flex flex-wrap justify-end gap-2">
            <button type="button" onclick="this.closest('dialog').close()" class="rounded-xl bg-stone-100 px-4 py-3 text-sm font-bold text-stone-700">Volver</button>
            <button type="submit" class="rounded-xl bg-red-700 px-4 py-3 text-sm font-bold text-white hover:bg-red-800 disabled:cursor-not-allowed disabled:opacity-50">Cancelar ticket</button>
        </div>
    </form>
</dialog>
<script>
    function openTicketCancellation(button) {
        const dialog = document.getElementById('ticket-cancellation');
        const form = dialog.querySelector('form');
        const submit = form.querySelector('[type=submit]');
        const openRegister = dialog.dataset.openRegister;
        const data = button.dataset;
        const cash = data.method === 'efectivo' && data.positive === 'yes';
        const card = data.method === 'tarjeta' && data.positive === 'yes';
        const points = data.method === 'puntos' && data.positive === 'yes';
        const canReturn = data.return === 'yes';
        const stock = form.elements.action_type;

        form.reset();
        form.action = data.action;
        form.elements.version.value = data.version;
        form.elements.payout_register_id.disabled = !cash || !openRegister;
        stock.querySelector('[value=devolver]').disabled = !canReturn;
        stock.value = canReturn ? '' : 'merma';

        dialog.querySelector('[data-ticket-number]').textContent = data.cancelTicket;
        dialog.querySelector('#ticket-cancellation-stock').textContent = canReturn
            ? 'Devuelve insumos recuperables. Si el producto ya se preparó, registra una merma y conserva el consumo de la venta.'
            : 'Este ticket solo permite registrar merma porque su consumo histórico no es verificable.';

        const note = dialog.querySelector('[data-payment-note]');
        note.hidden = !(cash && openRegister) && !card && !points;
        note.textContent = cash
            ? `Se registrará la salida de $${data.total} en la caja #${openRegister}.`
            : card ? `Devuelve $${data.total} en la terminal externa antes de cancelar.`
                : 'Se restituirán los puntos VIP del canje.';

        const issue = cash && !openRegister ? 'Abre una caja para poder devolver el efectivo y cancelar este ticket.' : '';
        const warning = dialog.querySelector('[data-cancel-blocked]');
        warning.textContent = issue;
        warning.hidden = !issue;
        submit.disabled = Boolean(issue);
        form.onsubmit = () => { submit.disabled = true; };
        dialog.showModal();
    }
</script>
