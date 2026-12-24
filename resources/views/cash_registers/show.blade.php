@extends('layouts.admin')

@section('content')

<div class="cash-register-page w-full max-w-[1500px] mx-auto space-y-4 sm:space-y-6">

    {{-- ENCABEZADO --}}
    <div class="flex flex-col lg:flex-row lg:items-center lg:justify-between gap-4">
        <div>
            <div class="inline-flex items-center gap-2 px-3 py-1 rounded-full bg-amber-100 text-amber-800 text-[11px] sm:text-xs font-bold mb-2 sm:mb-3">
                📂 Detalle de corte
            </div>

            <h1 class="font-serif text-2xl sm:text-3xl lg:text-4xl font-bold text-amber-900 leading-tight">
                Corte #{{ str_pad($cashRegister->id, 5, '0', STR_PAD_LEFT) }}
            </h1>

            <p class="text-sm sm:text-base text-stone-500 mt-1 leading-snug">
                Revisión completa de ventas, gastos, cancelaciones y efectivo del turno.
            </p>
        </div>

        <div class="flex flex-col sm:flex-row gap-3 w-full lg:w-auto">
            <a href="{{ route('cash_registers.index') }}"
               class="w-full sm:w-auto inline-flex items-center justify-center px-5 py-3 rounded-xl bg-white border border-stone-300 text-stone-700 font-bold hover:bg-stone-50 transition">
                ← Volver a caja
            </a>

            @if(auth()->user()->role === 'admin')
                <span class="w-full sm:w-auto inline-flex items-center justify-center px-5 py-3 rounded-xl bg-stone-900 text-white font-bold">
                    Modo administrador
                </span>
            @endif
        </div>
    </div>

    {{-- AVISOS Y ERRORES --}}
    @if ($errors->any())
        <div class="bg-red-50 border-l-4 border-red-500 text-red-800 rounded-r-2xl p-4 shadow-sm">
            <p class="font-black mb-2">
                No se pudo realizar la acción:
            </p>

            <ul class="list-disc list-inside text-sm space-y-1">
                @foreach ($errors->all() as $error)
                    <li>{{ $error }}</li>
                @endforeach
            </ul>
        </div>
    @endif

    @if(session('error'))
        <div class="bg-red-50 border-l-4 border-red-500 text-red-800 rounded-r-2xl p-4 shadow-sm">
            <p class="font-black">
                {{ session('error') }}
            </p>
        </div>
    @endif

    @if(session('info'))
        <div class="bg-blue-50 border-l-4 border-blue-500 text-blue-800 rounded-r-2xl p-4 shadow-sm">
            <p class="font-black">
                {{ session('info') }}
            </p>
        </div>
    @endif

    {{-- ESTADO DEL CORTE --}}
    <div class="min-w-0 bg-white rounded-2xl shadow-sm border border-stone-200 overflow-hidden">
        <div class="p-4 sm:p-5 flex flex-col xl:flex-row xl:items-center xl:justify-between gap-4">
            <div class="flex items-center gap-4">
                <div class="w-14 h-14 rounded-2xl {{ $cashRegister->status === 'abierta' ? 'bg-green-100 text-green-700' : 'bg-stone-100 text-stone-700' }} flex items-center justify-center text-2xl">
                    {{ $cashRegister->status === 'abierta' ? '💰' : '🔒' }}
                </div>

                <div>
                    <h2 class="font-black text-stone-800 text-lg">
                        {{ $cashRegister->status === 'abierta' ? 'Caja abierta' : 'Caja cerrada' }}
                    </h2>

                    <p class="text-sm text-stone-500">
                        Apertura:
                        <span class="font-bold">{{ $cashRegister->opened_at->format('d/m/Y h:i A') }}</span>
                        por
                        <span class="font-bold">{{ $cashRegister->user->name ?? 'Usuario no disponible' }}</span>
                    </p>

                    <p class="text-sm text-stone-500">
                        Cierre:
                        @if($cashRegister->closed_at)
                            <span class="font-bold">{{ $cashRegister->closed_at->format('d/m/Y h:i A') }}</span>
                            por
                            <span class="font-bold">{{ $cashRegister->closedBy->name ?? 'No registrado' }}</span>
                        @else
                            <span class="font-bold text-green-700">Aún no se ha cerrado</span>
                        @endif
                    </p>
                </div>
            </div>

            <div class="bg-amber-50 border border-amber-100 rounded-2xl px-4 py-3">
                <p class="text-xs font-black text-amber-700 uppercase tracking-wide">
                    Periodo revisado
                </p>

                <p class="text-sm font-bold text-amber-900">
                    {{ $start->format('d/m/Y h:i A') }}
                    -
                    {{ $cashRegister->closed_at ? $end->format('d/m/Y h:i A') : 'Actualidad' }}
                </p>
            </div>
        </div>
    </div>

    {{-- RESUMEN FINANCIERO --}}
    <div class="grid grid-cols-2 xl:grid-cols-5 gap-3 sm:gap-4 xl:gap-5">

        <div class="bg-white p-4 sm:p-4 sm:p-5 rounded-2xl shadow-sm border border-stone-200">
            <p class="text-sm font-bold text-stone-500">Fondo inicial</p>
            <h3 class="text-xl sm:text-2xl font-black text-stone-800 mt-1">
                ${{ number_format($cashRegister->opening_amount, 2) }}
            </h3>
        </div>

        <div class="bg-white p-4 sm:p-4 sm:p-5 rounded-2xl shadow-sm border border-stone-200">
            <p class="text-sm font-bold text-stone-500">Ventas efectivo</p>
            <h3 class="text-xl sm:text-2xl font-black text-green-600 mt-1">
                ${{ number_format($stats['sales_cash'], 2) }}
            </h3>
        </div>

        <div class="bg-white p-4 sm:p-4 sm:p-5 rounded-2xl shadow-sm border border-stone-200">
            <p class="text-sm font-bold text-stone-500">Tarjeta / puntos</p>
            <h3 class="text-xl sm:text-2xl font-black text-blue-600 mt-1">
                ${{ number_format($stats['sales_card'] + $stats['sales_points'], 2) }}
            </h3>

            <p class="text-xs text-stone-400 mt-1">
                Tarjeta ${{ number_format($stats['sales_card'], 2) }}
                · Puntos ${{ number_format($stats['sales_points'], 2) }}
            </p>
        </div>

        <div class="bg-white p-4 sm:p-4 sm:p-5 rounded-2xl shadow-sm border border-stone-200">
            <p class="text-sm font-bold text-stone-500">Gastos activos</p>
            <h3 class="text-xl sm:text-2xl font-black text-red-600 mt-1">
                ${{ number_format($stats['total_expenses'], 2) }}
            </h3>
        </div>

        <div class="bg-gradient-to-br from-amber-900 to-stone-900 p-5 rounded-2xl shadow-md border border-amber-800 text-white">
            <p class="text-sm font-bold text-amber-200">Efectivo esperado</p>
            <h3 class="text-xl sm:text-2xl font-black mt-1">
                ${{ number_format($stats['expected_cash'], 2) }}
            </h3>

            <p class="text-xs text-amber-200 mt-1">
                Fondo + efectivo - gastos
            </p>
        </div>
    </div>

    {{-- AUDITORÍA DE CIERRE --}}
    <div class="grid grid-cols-1 sm:grid-cols-3 gap-3 sm:gap-5">
        <div class="bg-white p-4 sm:p-4 sm:p-5 rounded-2xl shadow-sm border border-stone-200">
            <p class="text-sm font-bold text-stone-500">Efectivo contado</p>

            <h3 class="text-xl sm:text-2xl font-black text-blue-700 mt-1">
                {{ $stats['actual_cash'] !== null ? '$' . number_format($stats['actual_cash'], 2) : 'Pendiente' }}
            </h3>
        </div>

        <div class="bg-white p-4 sm:p-4 sm:p-5 rounded-2xl shadow-sm border border-stone-200">
            <p class="text-sm font-bold text-stone-500">Diferencia</p>

            @if($stats['difference'] === null)
                <h3 class="text-xl sm:text-2xl font-black text-stone-500 mt-1">
                    Pendiente
                </h3>
            @elseif($stats['difference'] == 0)
                <h3 class="text-xl sm:text-2xl font-black text-green-600 mt-1">
                    Cuadró exacto
                </h3>
            @elseif($stats['difference'] > 0)
                <h3 class="text-xl sm:text-2xl font-black text-blue-600 mt-1">
                    Sobraron ${{ number_format($stats['difference'], 2) }}
                </h3>
            @else
                <h3 class="text-xl sm:text-2xl font-black text-red-600 mt-1">
                    Faltaron ${{ number_format(abs($stats['difference']), 2) }}
                </h3>
            @endif
        </div>

        <div class="bg-white p-4 sm:p-4 sm:p-5 rounded-2xl shadow-sm border border-stone-200">
            <a href="#tickets" class="text-sm font-bold text-amber-800 underline">Tickets del corte</a>

            <h3 class="text-xl sm:text-2xl font-black text-stone-800 mt-1">
                {{ $stats['total_tickets'] }}
            </h3>

            <p class="text-xs text-stone-400 mt-1">
                {{ $stats['orders_count'] }} activos · {{ $stats['cancelled_orders_count'] }} cancelados
            </p>
        </div>
    </div>

    @include('cash_registers.movements', ['register' => $cashRegister, 'editable' => false])

    {{-- NOTAS --}}
    <div class="bg-white rounded-2xl shadow-sm border border-stone-200 p-5">
        <h3 class="font-bold text-stone-800 mb-2">
            Notas del cierre
        </h3>

        <p class="text-sm text-stone-500">
            {{ $cashRegister->notes ?: 'Sin notas registradas en este corte.' }}
        </p>
    </div>

    @if(($cashRegister->closing_snapshot['source'] ?? null) === 'cierre')
        @php($closing = $cashRegister->closing_snapshot)
        <details class="rounded-2xl border border-stone-200 bg-white p-4 text-sm text-stone-700">
            <summary class="cursor-pointer font-bold">
                Registro original del cierre
            </summary>
            <dl class="mt-3 grid gap-2 sm:grid-cols-2 lg:grid-cols-4">
                @foreach(['opening_amount' => 'Fondo', 'expected_amount' => 'Esperado', 'actual_amount' => 'Contado', 'difference_amount' => 'Diferencia'] as $field => $label)
                    <div>
                        <dt>{{ $label }}</dt>
                        <dd class="font-bold">{{ $closing[$field] === null ? 'Sin registro' : '$'.number_format($closing[$field], 2) }}</dd>
                    </div>
                @endforeach
            </dl>
            @if(filled($closing['notes']))
                <p class="mt-2 break-words">{{ $closing['notes'] }}</p>
            @endif
        </details>
    @endif

    <div class="grid grid-cols-1 xl:grid-cols-2 gap-4 sm:gap-6">

        {{-- GASTOS DEL CORTE --}}
        <div class="min-w-0 bg-white rounded-2xl shadow-sm border border-stone-200 overflow-hidden">
            <div class="bg-red-50 px-4 sm:px-6 py-3 sm:py-4 border-b border-red-100 flex items-center justify-between gap-3">
                <div>
                    <h3 class="font-bold text-red-900 flex items-center gap-2">
                        💸 Gastos del corte
                    </h3>

                    <p class="text-xs text-red-700 mt-1">
                        Salidas registradas durante este turno.
                    </p>
                </div>

                <span class="px-3 py-1 rounded-full bg-white border border-red-100 text-red-700 text-xs font-bold">
                    {{ $stats['expenses_count'] }} activo(s)
                </span>
            </div>

            <div class="max-h-[560px] overflow-auto custom-scrollbar" tabindex="0" role="region" aria-label="Gastos del corte">
                <table class="w-full min-w-[440px] text-left text-sm">
                    <thead class="bg-white text-stone-500 uppercase text-xs sticky top-0 z-10 shadow-sm">
                        <tr>
                            <th class="px-4 py-3">Hora</th>
                            <th class="px-4 py-3">Descripción</th>
                            <th class="px-4 py-3">Categoría</th>
                            <th class="px-4 py-3 text-right">Monto</th>
                            @if(auth()->user()->role === 'admin')
                                <th class="px-4 py-3 text-center">Acción</th>
                            @endif
                        </tr>
                    </thead>

                    <tbody class="divide-y divide-stone-100">
                        @forelse($expenses as $expense)
                            <tr class="hover:bg-stone-50 {{ $expense->status === 'cancelado' ? 'bg-red-50/40' : '' }}">
                                <td class="px-4 py-3 text-stone-500">
                                    {{ $expense->created_at->format('h:i A') }}
                                </td>

                                <td class="px-4 py-3">
                                    <p class="font-bold {{ $expense->status === 'cancelado' ? 'text-red-700 line-through' : 'text-stone-800' }}">
                                        {{ $expense->description }}
                                    </p>

                                    <p class="text-xs text-stone-400">
                                        Registrado por {{ $expense->user->name ?? 'Usuario' }}
                                    </p>
                                    @if($expense->refundResolution)
                                        <p class="mt-1 break-words text-xs text-stone-600">{{ $expense->refundResolution->refund->reason }}</p>
                                    @endif

                                    @if($expense->status === 'cancelado')
                                        <div class="mt-2 text-xs text-red-700 bg-red-100 p-2 rounded border border-red-200">
                                            <p>
                                                <strong>Anulado por:</strong>
                                                {{ $expense->canceller->name ?? 'Usuario no disponible' }}
                                            </p>

                                            <p>
                                                <strong>Motivo:</strong>
                                                {{ $expense->cancellation_reason }}
                                            </p>

                                            @if($expense->cancelled_at)
                                                <p>
                                                    <strong>Fecha:</strong>
                                                    {{ $expense->cancelled_at->format('d/m/Y h:i A') }}
                                                </p>
                                            @endif
                                        </div>
                                    @endif
                                </td>

                                <td class="px-4 py-3">
                                    <span class="px-2 py-1 rounded-full text-xs font-bold bg-stone-100 text-stone-600">
                                        {{ $expense->category ?? 'Sin categoría' }}
                                    </span>
                                </td>

                                <td class="px-4 py-3 text-right font-bold {{ $expense->status === 'cancelado' ? 'text-stone-400 line-through' : 'text-red-600' }}">
                                    ${{ number_format($expense->amount, 2) }}
                                </td>

                                @if(auth()->user()->role === 'admin')
                                    <td class="px-4 py-3 text-center">
                                        @if($expense->refund_resolution_exists)
                                            <span class="text-xs font-bold text-stone-600">Salida por cancelación</span>
                                        @elseif($expense->status === 'activo')
                                            <form method="POST"
                                                action="{{ route('cash_registers.cut.cancel_expense', [$cashRegister, $expense]) }}"
                                                class="inline-block">
                                                @csrf
                                                @method('DELETE')

                                                <input type="hidden" name="admin_password">
                                                <input type="hidden" name="version" value="{{ $expense->lifecycle_version }}">
                                                <input type="hidden" name="cancellation_reason">

                                                <button type="button"
                                                        onclick="confirmCancelExpenseFromCut(this.form)"
                                                        class="px-3 py-1.5 rounded-lg bg-red-50 text-red-700 text-xs font-bold border border-red-200 hover:bg-red-100 transition">
                                                    Cancelar
                                                </button>
                                            </form>
                                        @else
                                            <form method="POST"
                                                action="{{ route('cash_registers.cut.restore_expense', [$cashRegister, $expense]) }}"
                                                class="inline-block">
                                                @csrf
                                                @method('PATCH')

                                                <input type="hidden" name="admin_password">
                                                <input type="hidden" name="version" value="{{ $expense->lifecycle_version }}">
                                                <input type="hidden" name="restore_reason">

                                                <button type="button"
                                                        onclick="confirmRestoreExpenseFromCut(this.form)"
                                                        class="px-3 py-1.5 rounded-lg bg-green-50 text-green-700 text-xs font-bold border border-green-200 hover:bg-green-100 transition">
                                                    Habilitar
                                                </button>
                                            </form>
                                        @endif
                                    </td>
                                @endif
                            </tr>
                        @empty
                            <tr>
                                <td colspan="{{ auth()->user()->role === 'admin' ? 5 : 4 }}" class="px-4 py-8 text-center text-stone-400 italic">
                                    No hubo gastos en este corte.
                                </td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>

        {{-- VENTAS DEL CORTE --}}
        <div class="min-w-0 bg-white rounded-2xl shadow-sm border border-stone-200 overflow-hidden">
            <div class="bg-green-50 px-4 sm:px-6 py-3 sm:py-4 border-b border-green-100 flex items-center justify-between gap-3">
                <div>
                    <h3 class="font-bold text-green-900 flex items-center gap-2">
                        🧾 Tickets del corte
                    </h3>

                    <p class="text-xs text-green-700 mt-1">
                        Ventas cobradas, reimpresiones y cancelaciones del turno.
                    </p>
                </div>

            </div>
            <div id="tickets" class="flex flex-wrap gap-2 p-3 text-xs font-bold text-stone-700">
                <x-summary-filter :keys="['tickets']" anchor="tickets" class="bg-stone-100 px-3 py-3">Todos ({{ $stats['total_tickets'] }})</x-summary-filter>
                <x-summary-filter :keys="['tickets']" :filter="['tickets' => 'completado']" anchor="tickets" class="bg-green-50 px-3 py-3">Activos ({{ $stats['orders_count'] }})</x-summary-filter>
                <x-summary-filter :keys="['tickets']" :filter="['tickets' => 'cancelado']" anchor="tickets" class="bg-red-50 px-3 py-3">Cancelados ({{ $stats['cancelled_orders_count'] }})</x-summary-filter>
            </div>
            <div class="max-h-[560px] overflow-auto custom-scrollbar" tabindex="0" role="region" aria-label="Tickets del corte">
                <table class="w-full min-w-[510px] text-left text-sm">
                    <thead class="bg-white text-stone-500 uppercase text-xs sticky top-0 z-10 shadow-sm">
                        <tr>
                            <th class="px-4 py-3">Ticket</th>
                            <th class="px-4 py-3">Productos</th>
                            <th class="px-4 py-3 text-right">Total</th>
                            <th class="px-4 py-3 text-center">Acción</th>
                        </tr>
                    </thead>

                    <tbody class="divide-y divide-stone-100">
                        @forelse($visibleOrders as $order)
                            <tr class="hover:bg-stone-50 {{ $order->status === 'cancelado' ? 'bg-red-50/40' : '' }}">
                                <td class="px-4 py-3">
                                    <p class="font-bold {{ $order->status === 'cancelado' ? 'text-red-600 line-through' : 'text-stone-800' }}">
                                        #{{ str_pad($order->id, 5, '0', STR_PAD_LEFT) }}
                                    </p>

                                    <p class="text-xs text-stone-400">
                                        {{ $order->created_at?->format('h:i A') }}
                                    </p>

                                    <p class="text-xs text-stone-400">
                                        Cobró: {{ $order->user->name ?? 'Caja' }}
                                    </p>

                                    @if($order->customer)
                                        <p class="text-xs text-amber-700 mt-1">
                                            👑 {{ $order->customer->name }}
                                        </p>
                                    @endif
                                </td>

                                <td class="px-4 py-3">
                                    <ul class="list-disc list-inside text-xs space-y-1">
                                        @foreach($order->items as $item)
                                            <li>
                                                {{ $item->quantity }}x
                                                {{ $item->product_name ?? $item->product->name ?? 'Producto histórico' }}
                                            </li>
                                        @endforeach
                                    </ul>

                                    @if($order->status === 'cancelado')
                                        <div class="mt-2 text-xs text-red-700 bg-red-100 p-2 rounded border border-red-200 space-y-1">
                                            <div>
                                                <strong>Motivo:</strong>
                                                {{ $order->cancellation_reason }}
                                            </div>

                                            <div>
                                                <strong>Canceló:</strong>
                                                {{ $order->canceller->name ?? 'Usuario no disponible' }}
                                            </div>

                                            @if($order->cancelled_at)
                                                <div>
                                                    <strong>Fecha:</strong>
                                                    {{ $order->cancelled_at->format('d/m/Y h:i A') }}
                                                </div>
                                            @endif

                                            @if($order->cancellation_action === 'devolver')
                                                <span class="inline-flex mt-1 items-center px-2 py-1 rounded-full text-[10px] font-bold bg-green-100 text-green-700 border border-green-200">
                                                    Insumos devueltos
                                                </span>
                                            @elseif($order->cancellation_action === 'merma')
                                                <span class="inline-flex mt-1 items-center px-2 py-1 rounded-full text-[10px] font-bold bg-orange-100 text-orange-700 border border-orange-200">
                                                    Registrado como merma
                                                </span>
                                            @endif
                                        </div>
                                    @endif
                                    @include('cash_registers.order-history')
                                </td>

                                <td class="px-4 py-3 text-right">
                                    <span class="block font-black {{ $order->status === 'cancelado' ? 'text-red-600 line-through' : 'text-stone-800' }}">
                                        ${{ number_format($order->total, 2) }}
                                    </span>

                                    <span class="text-[10px] font-bold uppercase {{ $order->payment_method === 'efectivo' ? 'text-green-600' : 'text-blue-600' }}">
                                        {{ $order->payment_method }}
                                    </span>

                                    @if($order->payment_method === 'efectivo')
                                        <div class="text-[10px] text-stone-400 mt-1 leading-tight">
                                            Recibido: {{ $order->cash_received === null ? 'Sin registro' : '$'.number_format($order->cash_received, 2) }}<br>
                                            Cambio: {{ $order->cash_change === null ? 'Sin registro' : '$'.number_format($order->cash_change, 2) }}
                                        </div>
                                    @endif
                                </td>

                                <td class="px-4 py-3 text-center">
                                    <a href="{{ route('pos.ticket', $order) }}?reprint=1"
                                    target="_blank"
                                    class="inline-flex items-center justify-center px-3 py-1.5 rounded-lg bg-amber-50 text-amber-700 text-xs font-bold hover:bg-amber-100 border border-amber-100 transition">
                                        Reimprimir
                                    </a>

                                    @if(auth()->user()->role === 'admin')
                                        <div class="mt-2">
                                            @if($order->status === 'completado')
                                                @include('cash_registers.cancel-ticket-button', ['cancelRoute' => route('cash_registers.cut.cancel_order', [$cashRegister, $order]), 'canReturn' => $order->hasInventoryHistory()])
                                            @elseif($order->has_confirmed_refund)
                                                <p class="text-xs font-bold text-amber-800">Devolución de dinero registrada</p>
                                            @elseif($order->has_pending_refund)
                                                <p class="text-xs font-bold text-amber-800">La cancelación anterior requiere revisión</p>
                                            @elseif($order->lifecycle_version > 0)
                                                <form method="POST"
                                                    action="{{ route('cash_registers.cut.restore_order', [$cashRegister, $order]) }}"
                                                    data-inventory-action="{{ $order->latestStateChange?->inventory_action }}"
                                                    class="inline-block">
                                                    @csrf
                                                    @method('PATCH')

                                                    <input type="hidden" name="version" value="{{ $order->lifecycle_version }}">
                                                    <input type="hidden" name="admin_password">
                                                    <input type="hidden" name="restore_reason">

                                                    <button type="button"
                                                            onclick="confirmRestoreOrderFromCut(this.form)"
                                                            class="px-3 py-1.5 rounded-lg bg-green-50 text-green-700 text-xs font-bold border border-green-200 hover:bg-green-100 transition">
                                                        Habilitar
                                                    </button>
                                                </form>
                                            @else
                                                <p class="text-xs font-bold text-amber-800">Cancelación histórica pendiente de revisión</p>
                                            @endif
                                        </div>
                                    @endif

                                    <div class="mt-2">
                                        @if($order->status === 'completado')
                                            <span class="text-[10px] px-2 py-1 rounded-full font-bold bg-green-100 text-green-700">
                                                Completado
                                            </span>
                                        @else
                                            <span class="text-[10px] px-2 py-1 rounded-full font-bold bg-red-100 text-red-700">
                                                Cancelado
                                            </span>
                                        @endif
                                    </div>
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="4" class="px-4 py-8 text-center text-stone-400 italic">
                                    No hubo ventas en este corte.
                                </td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>
    </div>

    {{-- CORRECCIONES ADMINISTRATIVAS --}}
    @if(auth()->user()->role === 'admin')
        <div class="min-w-0 bg-white rounded-2xl shadow-sm border border-stone-200 overflow-hidden">
            <div class="bg-blue-50 px-4 sm:px-6 py-3 sm:py-4 border-b border-blue-100">
                <h3 class="font-black text-blue-900 flex items-center gap-2">
                    🛠️ Corrección administrativa
                </h3>

                <p class="text-xs text-blue-700 mt-1">
                    Solo administradores pueden modificar estos datos. Cada cambio queda guardado en auditoría.
                </p>
            </div>

            <form method="POST"
                    action="{{ route('cash_registers.adjust', $cashRegister) }}"
                    class="p-6 space-y-5"
                    onsubmit="return validateAdminCorrectionForm(event)"
                    novalidate>
                @csrf
                @method('PATCH')

                <div class="grid grid-cols-1 md:grid-cols-3 gap-4">
                    <div>
                        <label class="block text-xs font-black text-stone-500 uppercase tracking-wide mb-1">
                            Fondo inicial
                        </label>

                        <input type="number"
                            step="0.01"
                            min="0"
                            name="opening_amount"
                            value="{{ old('opening_amount', $cashRegister->opening_amount) }}"
                            class="w-full rounded-xl border-stone-300 focus:border-amber-500 focus:ring-amber-500"
                            required>
                    </div>

                    <div>
                        <label class="block text-xs font-black text-stone-500 uppercase tracking-wide mb-1">
                            Efectivo contado
                        </label>

                        <input type="number"
                            step="0.01"
                            min="0"
                            name="actual_amount"
                            value="{{ old('actual_amount', $cashRegister->actual_amount) }}"
                            class="w-full rounded-xl border-stone-300 focus:border-amber-500 focus:ring-amber-500"
                            placeholder="Pendiente">
                    </div>

                    <div>
                        <label class="block text-xs font-black text-stone-500 uppercase tracking-wide mb-1">
                            Contraseña administrador
                        </label>

                        <input type="password"
                            name="admin_password"
                            class="w-full rounded-xl border-stone-300 focus:border-red-500 focus:ring-red-500"
                            required
                            placeholder="Confirma tu contraseña">
                    </div>
                </div>

                <div>
                    <label class="block text-xs font-black text-stone-500 uppercase tracking-wide mb-1">
                        Notas del cierre
                    </label>

                    <textarea name="notes"
                            rows="3"
                            class="w-full rounded-xl border-stone-300 focus:border-amber-500 focus:ring-amber-500"
                            placeholder="Notas, observaciones o comentarios del cierre">{{ old('notes', $cashRegister->notes) }}</textarea>
                </div>

                <div>
                    <label class="block text-xs font-black text-stone-500 uppercase tracking-wide mb-1">
                        Motivo de la corrección
                    </label>

                    <textarea name="adjustment_reason"
                            rows="3"
                            class="w-full rounded-xl border-stone-300 focus:border-red-500 focus:ring-red-500"
                            required
                            placeholder="Explica por qué se realiza este ajuste administrativo">{{ old('adjustment_reason') }}</textarea>

                    <p class="text-xs text-stone-400 mt-1">
                        Este motivo quedará registrado en la auditoría del corte.
                    </p>
                </div>

                <div class="bg-amber-50 border border-amber-100 rounded-2xl p-4 text-sm text-amber-800">
                    <p class="font-black mb-1">
                        Importante
                    </p>

                    <p>
                        Al cambiar el fondo inicial, el sistema recalculará automáticamente el efectivo esperado y la diferencia usando las ventas en efectivo y los gastos activos de este corte.
                    </p>
                </div>

                <div class="flex justify-end">
                    <button type="submit"
                            class="inline-flex items-center justify-center gap-2 bg-blue-700 hover:bg-blue-800 text-white font-black px-6 py-3 rounded-xl shadow-md transition">
                        Guardar corrección
                    </button>
                </div>
            </form>
        </div>

        {{-- HISTORIAL DE AUDITORÍA --}}
        <div class="min-w-0 bg-white rounded-2xl shadow-sm border border-stone-200 overflow-hidden">
            <div class="bg-stone-900 px-4 sm:px-6 py-3 sm:py-4 border-b border-stone-800 flex items-center justify-between gap-3">
                <div>
                    <h3 class="font-black text-white flex items-center gap-2">
                        🧾 Auditoría de correcciones
                    </h3>

                    <p class="text-xs text-stone-300 mt-1">
                        Registro de cambios realizados por administradores en este corte.
                    </p>
                </div>

                <span class="px-3 py-1 rounded-full bg-white/10 text-white text-xs font-bold border border-white/10">
                    {{ $adjustments->count() }} cambio(s)
                </span>
            </div>

            <div class="overflow-x-auto">
                <table class="w-full lg:min-w-0 min-w-[720px] text-left text-sm">
                    <thead class="bg-stone-50 border-b border-stone-200">
                        <tr class="text-xs text-stone-500 uppercase tracking-wider">
                            <th class="px-5 py-3">Fecha</th>
                            <th class="px-5 py-3">Administrador</th>
                            <th class="px-5 py-3">Campo</th>
                            <th class="px-5 py-3">Valor anterior</th>
                            <th class="px-5 py-3">Valor nuevo</th>
                            <th class="px-5 py-3">Motivo</th>
                        </tr>
                    </thead>

                    <tbody class="divide-y divide-stone-100">
                        @forelse($adjustments as $adjustment)
                            <tr class="hover:bg-stone-50 transition">
                                <td class="px-5 py-4 text-stone-500 whitespace-nowrap">
                                    {{ $adjustment->created_at->format('d/m/Y h:i A') }}
                                </td>

                                <td class="px-5 py-4 font-bold text-stone-800">
                                    {{ $adjustment->user->name ?? 'Usuario no disponible' }}
                                </td>

                                <td class="px-5 py-4">
                                    <span class="px-2 py-1 rounded-full bg-blue-100 text-blue-700 text-xs font-black">
                                        {{ $adjustment->field_name }}
                                    </span>
                                </td>

                                <td class="px-5 py-4 text-red-700 text-xs">
                                    {{ $adjustment->old_value !== null && $adjustment->old_value !== '' ? $adjustment->old_value : 'Sin dato' }}
                                </td>

                                <td class="px-5 py-4 text-green-700 text-xs font-bold">
                                    {{ $adjustment->new_value !== null && $adjustment->new_value !== '' ? $adjustment->new_value : 'Sin dato' }}
                                </td>

                                <td class="px-5 py-4 text-stone-600 text-xs max-w-xs">
                                    {{ $adjustment->reason }}
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="6" class="px-5 py-10 text-center text-stone-400 italic">
                                    Este corte aún no tiene correcciones administrativas.
                                </td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>
    @endif

</div>

<script>
    function validateAdminCorrectionForm(event) {
        const form = event.target;
        const password = form.querySelector('input[name="admin_password"]').value;
        const reason = form.querySelector('textarea[name="adjustment_reason"]').value.trim();

        if (!password) {
            event.preventDefault();

            Swal.fire({
                icon: 'warning',
                title: 'Contraseña requerida',
                text: 'Debes escribir tu contraseña de administrador para guardar la corrección.',
                confirmButtonColor: '#b45309'
            });

            return false;
        }

        if (!reason || reason.length < 5) {
            event.preventDefault();

            Swal.fire({
                icon: 'warning',
                title: 'Motivo requerido',
                text: 'Debes escribir un motivo válido para guardar la corrección.',
                confirmButtonColor: '#b45309'
            });

            return false;
        }

        event.preventDefault();

        Swal.fire({
            icon: 'question',
            title: 'Confirmar corrección',
            text: '¿Confirmas guardar esta corrección administrativa? El cambio quedará auditado.',
            showCancelButton: true,
            confirmButtonText: 'Sí, guardar',
            cancelButtonText: 'Cancelar',
            confirmButtonColor: '#1d4ed8'
        }).then((result) => {
            if (result.isConfirmed) {
                form.submit();
            }
        });

        return false;
    }

    function fillAdminFields(form, password, reason, reasonFieldName) {
        form.querySelector('input[name="admin_password"]').value = password;
        form.querySelector(`input[name="${reasonFieldName}"]`).value = reason;
    }

    function confirmCancelExpenseFromCut(form) {
        Swal.fire({
            title: 'Cancelar gasto',
            html: `
                <p class="text-sm text-stone-500 mb-3">
                    Esta acción hará que el gasto deje de contar en el corte anterior.
                </p>

                <input type="password" id="admin-password" class="swal2-input" placeholder="Contraseña de administrador">

                <textarea id="admin-reason" class="swal2-textarea" placeholder="Motivo de la cancelación"></textarea>
            `,
            icon: 'warning',
            showCancelButton: true,
            confirmButtonText: 'Cancelar gasto',
            cancelButtonText: 'Volver',
            confirmButtonColor: '#dc2626',
            preConfirm: () => {
                const password = document.getElementById('admin-password').value;
                const reason = document.getElementById('admin-reason').value.trim();

                if (!password) {
                    Swal.showValidationMessage('Debes escribir tu contraseña de administrador.');
                    return false;
                }

                if (!reason || reason.length < 5) {
                    Swal.showValidationMessage('Debes escribir un motivo válido.');
                    return false;
                }

                return { password, reason };
            }
        }).then((result) => {
            if (result.isConfirmed) {
                fillAdminFields(form, result.value.password, result.value.reason, 'cancellation_reason');
                form.submit();
            }
        });
    }

    function confirmRestoreExpenseFromCut(form) {
        Swal.fire({
            title: 'Habilitar gasto',
            html: `
                <p class="text-sm text-stone-500 mb-3">
                    Esta acción hará que el gasto vuelva a contar en el corte anterior.
                </p>

                <input type="password" id="admin-password" class="swal2-input" placeholder="Contraseña de administrador">

                <textarea id="admin-reason" class="swal2-textarea" placeholder="Motivo para habilitar el gasto"></textarea>
            `,
            icon: 'question',
            showCancelButton: true,
            confirmButtonText: 'Habilitar gasto',
            cancelButtonText: 'Volver',
            confirmButtonColor: '#16a34a',
            preConfirm: () => {
                const password = document.getElementById('admin-password').value;
                const reason = document.getElementById('admin-reason').value.trim();

                if (!password) {
                    Swal.showValidationMessage('Debes escribir tu contraseña de administrador.');
                    return false;
                }

                if (!reason || reason.length < 5) {
                    Swal.showValidationMessage('Debes escribir un motivo válido.');
                    return false;
                }

                return { password, reason };
            }
        }).then((result) => {
            if (result.isConfirmed) {
                fillAdminFields(form, result.value.password, result.value.reason, 'restore_reason');
                form.submit();
            }
        });
    }

    function confirmRestoreOrderFromCut(form) {
        const stockNote = form.dataset.inventoryAction === 'merma'
            ? 'Se conservará el consumo de inventario de la venta.'
            : 'Se descontarán los insumos que volvieron al inventario.';
        Swal.fire({
            title: 'Habilitar ticket',
            html: `
                <p class="text-sm text-stone-500 mb-3">
                    ${stockNote} Se aplicarán los puntos VIP que correspondan al ticket.
                </p>

                <input type="password" id="admin-password" class="swal2-input" placeholder="Contraseña de administrador">

                <textarea id="admin-reason" class="swal2-textarea" placeholder="Motivo para habilitar el ticket"></textarea>
            `,
            icon: 'question',
            showCancelButton: true,
            confirmButtonText: 'Habilitar ticket',
            cancelButtonText: 'Volver',
            confirmButtonColor: '#16a34a',
            preConfirm: () => {
                const password = document.getElementById('admin-password').value;
                const reason = document.getElementById('admin-reason').value.trim();

                if (!password) {
                    Swal.showValidationMessage('Debes escribir tu contraseña de administrador.');
                    return false;
                }

                if (!reason || reason.length < 5) {
                    Swal.showValidationMessage('Debes escribir un motivo válido.');
                    return false;
                }

                return { password, reason };
            }
        }).then((result) => {
            if (result.isConfirmed) {
                fillAdminFields(form, result.value.password, result.value.reason, 'restore_reason');
                form.submit();
            }
        });
    }
</script>

<style>
    .cash-register-page {
        padding-bottom: calc(1.5rem + env(safe-area-inset-bottom, 0px));
    }

    .cash-register-page table {
        border-collapse: separate;
        border-spacing: 0;
    }

    @media (max-width: 767px) {
        .cash-register-page .custom-scrollbar,
        .cash-register-page .overflow-y-auto {
            -webkit-overflow-scrolling: touch;
        }

        .cash-register-page input,
        .cash-register-page select,
        .cash-register-page textarea {
            font-size: 16px;
        }
    }
</style>

@include('cash_registers.cancel-ticket-dialog')
@endsection
