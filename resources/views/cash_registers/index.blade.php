@extends('layouts.admin')

@section('content')
<div class="cash-register-page w-full max-w-[1500px] mx-auto space-y-4 sm:space-y-6">

    <div class="flex flex-col lg:flex-row lg:items-center lg:justify-between gap-4">
        <div>
            <div class="inline-flex items-center gap-2 px-3 py-1 rounded-full bg-amber-100 text-amber-800 text-[11px] sm:text-xs font-bold mb-2 sm:mb-3">
                💰 Administración de caja
            </div>

            <h1 class="font-serif text-2xl sm:text-3xl lg:text-4xl font-bold text-amber-900 leading-tight">
                Control de Caja
            </h1>

            <p class="text-sm sm:text-base text-stone-500 mt-1 leading-snug">
                Administra apertura, gastos, ventas del turno, cancelaciones y cierre de caja.
            </p>
        </div>

        @if($activeRegister)
            <div class="w-full lg:w-auto bg-green-50 text-green-800 px-4 sm:px-5 py-3 sm:py-4 rounded-2xl font-bold flex items-center gap-3 border border-green-200 shadow-sm">
                <span class="w-3 h-3 rounded-full bg-green-500 animate-pulse shrink-0"></span>

                <div>
                    <p class="text-sm">
                        Caja abierta
                    </p>
                    <p class="text-xs text-green-700 font-normal">
                        Apertura por {{ $activeRegister->user->name ?? 'Usuario' }}
                        · {{ $activeRegister->opened_at->format('d/m/Y h:i A') }}
                    </p>
                </div>
            </div>
        @else
            <div class="w-full lg:w-auto bg-red-50 text-red-800 px-4 sm:px-5 py-3 sm:py-4 rounded-2xl font-bold flex items-center gap-3 border border-red-200 shadow-sm">
                <span class="w-3 h-3 rounded-full bg-red-500 shrink-0"></span>

                <div>
                    <p class="text-sm">
                        Caja cerrada
                    </p>
                    <p class="text-xs text-red-700 font-normal">
                        Abre un turno para comenzar a registrar ventas y gastos.
                    </p>
                </div>
            </div>
        @endif
    </div>

    @if($errors->any())
        <div role="alert" class="rounded-xl border border-red-200 bg-red-50 p-3 text-sm text-red-800">
            {{ $errors->first() }}
        </div>
    @endif

    {{-- SI LA CAJA ESTÁ CERRADA --}}
    @if(!$activeRegister)
        <div class="bg-white p-4 sm:p-8 rounded-3xl shadow-sm border border-stone-200 max-w-xl mx-auto text-center mt-6 sm:mt-10 mb-6 sm:mb-10">
            <div class="w-20 h-20 sm:w-24 sm:h-24 bg-amber-100 rounded-full flex items-center justify-center mx-auto mb-5 shadow-inner">
                <span class="text-4xl sm:text-5xl">💰</span>
            </div>

            <div class="inline-flex items-center gap-2 px-3 py-1 rounded-full bg-red-100 text-red-700 text-xs font-bold mb-4">
                Caja sin turno activo
            </div>

            <h2 class="text-2xl sm:text-3xl font-serif font-bold text-amber-900 mb-2">
                Abrir Turno de Caja
            </h2>

            <p class="text-stone-500 mb-6 text-sm max-w-md mx-auto">
                Ingresa el fondo inicial con el que comenzará el turno. Este monto servirá para calcular el efectivo esperado al cerrar caja.
            </p>
            
            <form action="{{ route('cash_registers.open') }}" method="POST" class="space-y-5">
                @csrf

                <div class="relative text-left">
                    <label class="block text-sm font-bold text-stone-700 mb-2">
                        Fondo inicial
                    </label>

                    <span class="absolute left-4 top-[42px] flex items-center text-stone-500 font-bold text-xl">$</span>

                    <input type="number"
                        name="opening_amount"
                        step="0.01"
                        min="0"
                        required
                        placeholder="0.00"
                        class="w-full pl-10 pr-4 py-4 border-stone-300 rounded-2xl text-xl sm:text-2xl font-black focus:border-amber-500 focus:ring-amber-200 bg-stone-50">
                </div>

                <button type="submit"
                        class="w-full bg-amber-800 hover:bg-amber-900 text-white font-bold py-4 rounded-2xl shadow-md transition">
                    Abrir caja registradora
                </button>
            </form>

            <p class="text-xs text-stone-400 mt-5">
                Solo debe existir una caja abierta a la vez para mantener el control del turno.
            </p>
        </div>
    
    {{-- SI LA CAJA ESTÁ ABIERTA --}}
    @else
        
        {{-- ESTADO Y RESUMEN DEL TURNO --}}
        <div class="grid grid-cols-2 xl:grid-cols-5 gap-3 sm:gap-4 xl:gap-5">

            <div class="bg-white p-4 sm:p-4 sm:p-5 rounded-2xl shadow-sm border border-stone-200 hover:shadow-md transition">
                <div class="flex items-center justify-between">
                    <div>
                        <p class="text-sm font-bold text-stone-500">Fondo inicial</p>
                        <h3 class="text-xl sm:text-2xl font-black text-stone-800 mt-1">
                            ${{ number_format($activeRegister->opening_amount, 2) }}
                        </h3>
                        <p class="text-xs text-stone-400 mt-1">
                            {{ $activeRegister->opened_at->format('h:i A') }}
                        </p>
                    </div>

                    <div class="w-12 h-12 rounded-xl bg-blue-100 text-blue-700 flex items-center justify-center text-2xl">
                        🏦
                    </div>
                </div>
            </div>

            <div class="bg-white p-4 sm:p-4 sm:p-5 rounded-2xl shadow-sm border border-stone-200 hover:shadow-md transition">
                <div class="flex items-center justify-between">
                    <div>
                        <p class="text-sm font-bold text-stone-500">Ventas efectivo</p>
                        <h3 class="text-xl sm:text-2xl font-black text-green-600 mt-1">
                            +${{ number_format($stats['sales_cash'], 2) }}
                        </h3>
                        <p class="text-xs text-stone-400 mt-1">
                            {{ $stats['orders_count'] }} venta(s) activas
                        </p>
                    </div>

                    <div class="w-12 h-12 rounded-xl bg-green-100 text-green-700 flex items-center justify-center text-2xl">
                        💵
                    </div>
                </div>
            </div>

            <div class="bg-white p-4 sm:p-4 sm:p-5 rounded-2xl shadow-sm border border-stone-200 hover:shadow-md transition">
                <div class="flex items-center justify-between">
                    <div>
                        <p class="text-sm font-bold text-stone-500">Pagos no efectivos</p>
                        <h3 class="text-xl sm:text-2xl font-black text-blue-600 mt-1">
                            ${{ number_format($stats['sales_card'] + $stats['sales_points'], 2) }}
                        </h3>
                        <p class="text-xs text-stone-400 mt-1">
                            Tarjeta: ${{ number_format($stats['sales_card'], 2) }} · Puntos: ${{ number_format($stats['sales_points'], 2) }}
                        </p>
                    </div>

                    <div class="w-12 h-12 rounded-xl bg-blue-100 text-blue-700 flex items-center justify-center text-2xl">
                        💳
                    </div>
                </div>
            </div>

            <div class="bg-white p-4 sm:p-4 sm:p-5 rounded-2xl shadow-sm border border-stone-200 hover:shadow-md transition">
                <div class="flex items-center justify-between">
                    <div>
                        <p class="text-sm font-bold text-stone-500">Gastos activos</p>
                        <h3 class="text-xl sm:text-2xl font-black text-red-600 mt-1">
                            -${{ number_format($stats['total_expenses'], 2) }}
                        </h3>
                        <p class="text-xs text-stone-400 mt-1">
                            {{ $stats['expenses_count'] }} activo(s), {{ $stats['cancelled_expenses_count'] }} anulado(s)
                        </p>
                    </div>

                    <div class="w-12 h-12 rounded-xl bg-red-100 text-red-700 flex items-center justify-center text-2xl">
                        💸
                    </div>
                </div>
            </div>

            <div class="bg-gradient-to-br from-amber-900 to-stone-900 p-5 rounded-2xl shadow-md border border-amber-800 relative overflow-hidden text-white hover:shadow-lg transition">
                <div class="absolute right-[-6px] top-[-8px] text-6xl opacity-20">
                    💰
                </div>

                <p class="text-sm font-bold text-amber-200">
                    Efectivo esperado
                </p>

                <h3 class="text-2xl sm:text-3xl font-black mt-1">
                    ${{ number_format($stats['expected_cash'], 2) }}
                </h3>

                <p class="text-xs text-amber-200 mt-1">
                    Fondo + cobros − salidas + movimientos de efectivo
                </p>
            </div>
        </div>

        {{-- ACCIONES PRINCIPALES --}}
        <div class="bg-white rounded-2xl shadow-sm border border-stone-200 p-4 sm:p-5 flex flex-col lg:flex-row lg:items-center lg:justify-between gap-4">
            <div>
                <h3 class="font-bold text-stone-800 text-lg">
                    Acciones del turno
                </h3>
                <p class="text-sm text-stone-500 mt-1">
                    Registra gastos y movimientos o realiza el corte cuando finalice el turno.
                </p>
            </div>

            <div class="flex flex-col sm:flex-row sm:flex-wrap gap-3 w-full lg:w-auto lg:justify-end">
                <button onclick="document.getElementById('modal-expense').classList.remove('hidden')" 
                        class="w-full sm:w-auto inline-flex items-center justify-center gap-2 bg-white border border-stone-300 text-stone-700 hover:bg-stone-50 font-bold py-3 px-5 sm:px-6 rounded-xl shadow-sm transition">
                    <span>💸</span>
                    Registrar gasto
                </button>
                
                <button type="button" id="open-movement-modal" x-data
                        x-on:click="$dispatch('open-modal', 'Registrar movimiento')"
                        aria-haspopup="dialog" aria-controls="modal-movement"
                        class="w-full sm:w-auto inline-flex items-center justify-center gap-2 bg-amber-100 border border-amber-200 text-amber-900 hover:bg-amber-200 font-bold py-3 px-5 sm:px-6 rounded-xl shadow-sm transition focus-visible:ring-2 focus-visible:ring-amber-500 focus-visible:ring-offset-2">
                    <span aria-hidden="true">⇄</span>
                    Registrar movimiento
                </button>

                <button onclick="document.getElementById('modal-close').classList.remove('hidden')" 
                        class="w-full sm:w-auto inline-flex items-center justify-center gap-2 bg-amber-800 hover:bg-amber-900 text-white font-bold py-3 px-5 sm:px-6 rounded-xl shadow-md transition">
                    <span>🔐</span>
                    Hacer corte de caja
                </button>
            </div>
        </div>

        <div class="grid grid-cols-1 lg:grid-cols-2 gap-4 sm:gap-6 xl:gap-8 mb-4 sm:mb-8">
            {{-- SECCIÓN: GASTOS DEL TURNO --}}
            <div class="min-w-0 bg-white rounded-2xl shadow-sm border border-stone-200 overflow-hidden">
                <div class="bg-red-50 px-4 sm:px-6 py-3 sm:py-4 border-b border-red-100 flex items-center justify-between gap-3">
                    <div>
                        <h3 class="font-bold text-red-900 flex items-center gap-2">
                            💸 Gastos registrados
                        </h3>
                        <p class="text-xs text-red-700 mt-1">
                            Salidas de dinero durante el turno actual.
                        </p>
                    </div>

                    <div class="flex flex-wrap gap-2">
                        <span class="px-3 py-1 rounded-full bg-white border border-red-100 text-red-700 text-xs font-bold">
                            {{ $stats['expenses_count'] }} activo(s)
                        </span>

                        <span class="px-3 py-1 rounded-full bg-white border border-stone-200 text-stone-600 text-xs font-bold">
                            {{ $stats['cancelled_expenses_count'] }} anulado(s)
                        </span>
                    </div>
                </div>
                <div class="max-h-[420px] overflow-auto" tabindex="0" role="region" aria-label="Gastos del turno">
                    <table class="w-full text-left text-sm">
                        <thead class="bg-stone-50 border-b border-stone-200">
                            <tr class="text-xs text-stone-500 uppercase tracking-wider">
                                <th class="px-4 py-3 font-bold">Hora</th>
                                <th class="px-4 py-3 font-bold">Descripción</th>
                                <th class="px-4 py-3 font-bold">Categoría</th>
                                <th class="px-4 py-3 font-bold text-right">Monto</th>
                                <th class="px-4 py-3 font-bold text-center">Acción</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-stone-100">
                            @forelse($expenses as $expense)
                                <tr class="hover:bg-stone-50 transition {{ $expense->status === 'cancelado' ? 'bg-red-50/30' : '' }}">
                                    <td class="px-4 py-3 text-sm text-stone-500">{{ $expense->created_at->format('h:i A') }}</td>
                                    <td class="px-4 py-3">
                                        <div class="text-sm font-bold {{ $expense->status === 'cancelado' ? 'text-red-700 line-through' : 'text-stone-800' }}">
                                            {{ $expense->description }}
                                        </div>
                                        
                                        {{-- NUEVO: Quién registró el gasto originalmente --}}
                                        <div class="text-xs text-stone-500 mt-1 flex items-center gap-1">
                                            <svg class="w-3 h-3" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M16 7a4 4 0 11-8 0 4 4 0 018 0zM12 14a7 7 0 00-7 7h14a7 7 0 00-7-7z"></path></svg>
                                            Registrado por: <span class="font-bold">{{ $expense->user->name ?? 'Usuario' }}</span>
                                        </div>
                                        @if($expense->refundResolution)
                                            <p class="mt-1 break-words text-xs text-stone-600">{{ $expense->refundResolution->refund->reason }}</p>
                                        @endif
                                        
                                        {{-- NUEVO: Motivo de cancelación visible y elegante abajo --}}
                                        @if($expense->status === 'cancelado')
                                            <div class="mt-2 bg-red-100/50 p-2 rounded-lg border border-red-100 inline-block w-full">
                                                <div class="text-xs text-red-800 font-bold mb-0.5">
                                                    ⚠️ Anulado por {{ $expense->canceller->name ?? 'Admin' }}
                                                </div>

                                                <div class="text-xs text-red-600 italic">
                                                    "{{ $expense->cancellation_reason }}"
                                                </div>

                                                @if($expense->cancelled_at)
                                                    <div class="text-[10px] text-red-500 mt-1">
                                                        Fecha de anulación: {{ $expense->cancelled_at->format('d/m/Y h:i A') }}
                                                    </div>
                                                @endif
                                            </div>
                                        @endif
                                    </td>
                                    <td class="px-4 py-3">
                                        <span class="px-2 py-1 rounded-full text-xs font-bold bg-stone-100 text-stone-600">{{ $expense->category ?? 'Sin categoría' }}</span>
                                    </td>
                                    <td class="px-4 py-3 text-sm font-bold text-right {{ $expense->status === 'cancelado' ? 'text-stone-400 line-through' : 'text-red-600' }}">
                                        -${{ number_format($expense->amount, 2) }}
                                    </td>
                                    <td class="px-4 py-3 text-center">
                                        @if($expense->refund_resolution_exists)
                                            <span class="text-xs font-bold text-stone-600">Salida por cancelación</span>
                                        @elseif($expense->status === 'cancelado')
                                            <span class="px-3 py-1.5 rounded-full text-xs font-bold bg-red-100 text-red-700 border border-red-200">Cancelado</span>
                                        @else
                                            {{-- NUEVO: Botón "Cancelar" idéntico al de la tabla de ventas --}}
                                            <button onclick="deleteExpenseSecure({{ $expense->id }}, {{ $expense->lifecycle_version }})" class="px-3 py-1.5 bg-red-50 text-red-600 rounded-lg text-xs font-bold hover:bg-red-100 border border-red-200 transition shadow-sm">
                                                Cancelar
                                            </button>
                                        @endif
                                    </td>
                                </tr>
                            @empty
                                <tr>
                                    <td colspan="5" class="px-4 py-8 text-center text-stone-400 text-sm">No hay gastos registrados en este turno.</td>
                                </tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </div>

            {{-- SECCION: VENTAS DEL TURNO --}}
            <div class="min-w-0 bg-white rounded-2xl shadow-sm border border-stone-200 overflow-hidden">
                <div class="bg-green-50 px-4 sm:px-6 py-3 sm:py-4 border-b border-green-100 flex items-center justify-between gap-3">
                    <div>
                        <h3 class="font-bold text-green-900 flex items-center gap-2">
                            🧾 Ventas registradas
                        </h3>
                        <p class="text-xs text-green-700 mt-1">
                            Tickets cobrados, cancelados y auditados durante el turno.
                        </p>
                    </div>

                </div>
                <div id="tickets" class="flex flex-wrap gap-2 p-3 text-xs font-bold text-stone-700">
                    <x-summary-filter :keys="['tickets']" anchor="tickets" class="bg-stone-100 px-3 py-3">Todos ({{ $stats['total_tickets'] }})</x-summary-filter>
                    <x-summary-filter :keys="['tickets']" :filter="['tickets' => 'completado']" anchor="tickets" class="bg-green-50 px-3 py-3">Activos ({{ $stats['orders_count'] }})</x-summary-filter>
                    <x-summary-filter :keys="['tickets']" :filter="['tickets' => 'cancelado']" anchor="tickets" class="bg-red-50 px-3 py-3">Cancelados ({{ $stats['cancelled_orders_count'] }})</x-summary-filter>
                </div>
                <div class="max-h-[520px] overflow-auto" tabindex="0" role="region" aria-label="Tickets del turno">
                    <table class="w-full min-w-[510px] text-left text-sm">
                        <thead class="bg-white text-stone-500 uppercase text-xs sticky top-0 z-10 shadow-sm">
                            <tr>
                                <th class="px-4 py-3">Hora/Cajero</th>
                                <th class="px-4 py-3">Productos Vendidos</th>
                                <th class="px-4 py-3 text-right">Total</th>
                                <th class="px-4 py-3 text-center">Acciones</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-stone-200">
                            @forelse($visibleOrders as $order)
                                <tr class="hover:bg-stone-50 {{ $order->status === 'cancelado' ? 'bg-red-50/50 opacity-75' : '' }}">
                                    <td class="px-4 py-3">
                                        <span class="block font-bold {{ $order->status === 'cancelado' ? 'line-through text-red-500' : 'text-stone-800' }}">#{{ $order->id }} - {{ $order->created_at?->format('h:i A') }}</span>
                                        <span class="block text-xs text-stone-400">Cobró: {{ $order->user->name ?? 'N/A' }}</span>
                                    </td>
                                    <td class="px-4 py-3">
                                        <ul class="list-disc list-inside text-xs space-y-1 mb-1">
                                            @foreach($order->items as $item)
                                                <li>{{ $item->quantity }}x {{ $item->product_name ?? $item->product->name ?? 'Producto histórico' }}</li>
                                            @endforeach
                                        </ul>
                                        @if($order->status === 'cancelado')
                                            <div class="mt-2 text-xs text-red-700 bg-red-100 p-2 rounded border border-red-200 space-y-1">
                                                <div>
                                                    <strong>Motivo:</strong> {{ $order->cancellation_reason }}
                                                </div>

                                                <div>
                                                    <strong>Canceló:</strong> {{ $order->canceller->name ?? 'Usuario no disponible' }}
                                                </div>

                                                @if($order->cancelled_at)
                                                    <div>
                                                        <strong>Fecha:</strong> {{ $order->cancelled_at->format('d/m/Y h:i A') }}
                                                    </div>
                                                @endif

                                                <div class="mt-2">
                                                    @if($order->cancellation_action === 'devolver')
                                                        <span class="inline-flex items-center px-2 py-1 rounded-full text-[10px] font-bold bg-green-100 text-green-700 border border-green-200">
                                                            Insumos devueltos al inventario
                                                        </span>
                                                    @elseif($order->cancellation_action === 'merma')
                                                        <span class="inline-flex items-center px-2 py-1 rounded-full text-[10px] font-bold bg-orange-100 text-orange-700 border border-orange-200">
                                                            Merma registrada
                                                        </span>
                                                    @else
                                                        <span class="inline-flex items-center px-2 py-1 rounded-full text-[10px] font-bold bg-stone-100 text-stone-600 border border-stone-200">
                                                            Acción no registrada
                                                        </span>
                                                    @endif
                                                </div>
                                            </div>
                                        @endif
                                        @include('cash_registers.order-history')
                                    </td>
                                    <td class="px-4 py-3 text-right">
                                        <span class="block font-bold text-stone-800">
                                            ${{ number_format($order->total, 2) }}
                                        </span>

                                        <span class="text-[10px] font-bold uppercase {{ $order->payment_method == 'efectivo' ? 'text-green-600' : 'text-blue-600' }}">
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
                                        <div class="flex flex-col sm:flex-row justify-center items-center gap-2">
                                            <a href="{{ route('pos.ticket', $order) }}?reprint=1"
                                            target="_blank"
                                            class="text-xs bg-amber-50 text-amber-700 hover:bg-amber-100 font-bold py-1 px-3 rounded transition border border-amber-200">
                                                Reimprimir
                                            </a>

                                            @if($order->status === 'completado')
                                                @include('cash_registers.cancel-ticket-button', ['cancelRoute' => route('cash_registers.cancel_order', $order), 'canReturn' => $order->hasInventoryHistory()])
                                            @else
                                                <span class="text-xs font-bold text-red-500">
                                                    CANCELADO ❌
                                                </span>
                                            @endif
                                        </div>
                                    </td>
                                </tr>
                            @empty
                                <tr><td colspan="4" class="px-4 py-8 text-center text-stone-400 italic">No hay tickets para esta selección.</td></tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
            </div>
        </div>

        @include('cash_registers.movements', ['register' => $activeRegister, 'editable' => true])

        @include('cash_registers.movement-dialog', ['register' => $activeRegister])

        {{-- MODALES DE GASTO Y CIERRE --}}
        <div id="modal-expense" class="fixed inset-0 bg-stone-900/50 backdrop-blur-sm z-50 hidden flex items-center justify-center p-4">
            <div class="bg-white rounded-2xl shadow-2xl w-full max-w-md max-h-[90vh] overflow-y-auto">
                <div class="p-5 border-b border-stone-100 flex justify-between items-center bg-stone-50">
                    <h3 class="font-bold text-base sm:text-lg text-stone-800">Registrar Salida de Dinero</h3>
                    <button onclick="document.getElementById('modal-expense').classList.add('hidden')" class="text-stone-400 hover:text-red-500">✖</button>
                </div>
                <form action="{{ route('cash_registers.expense') }}" method="POST" class="p-4 sm:p-5">
                    @csrf
                    <input type="hidden" name="cash_register_id" value="{{ $activeRegister->id }}">
                    <div class="mb-4">
                        <label class="block text-sm font-bold text-stone-700 mb-1">Descripción</label>
                        <input type="text" name="description" required class="w-full border-stone-300 rounded-lg focus:ring-amber-500">
                    </div>
                    <div class="mb-4">
                        <label class="block text-sm font-bold text-stone-700 mb-1">Monto retirado</label>
                        <input type="number" name="amount" step="0.01" min="1" required class="w-full border-stone-300 rounded-lg focus:ring-amber-500 text-red-600 font-bold">
                    </div>
                    <div class="mb-6">
                        <label class="block text-sm font-bold text-stone-700 mb-1">Categoría</label>
                        <select name="category" class="w-full border-stone-300 rounded-lg focus:ring-amber-500">
                            <option value="Insumos">Insumos urgentes</option>
                            <option value="Servicios">Pago de Servicios</option>
                            <option value="Otros">Otros</option>
                        </select>
                    </div>
                    <button type="submit" class="w-full bg-stone-800 hover:bg-stone-900 text-white font-bold py-3 rounded-xl">Registrar Gasto</button>
                </form>
            </div>
        </div>

        <div id="modal-close" class="fixed inset-0 bg-stone-900/50 backdrop-blur-sm z-50 hidden flex items-center justify-center p-4">
            <div class="bg-white rounded-2xl shadow-2xl w-full max-w-md max-h-[90vh] overflow-y-auto">
                <div class="p-5 border-b border-stone-100 flex justify-between items-center bg-amber-50">
                    <h3 class="font-bold text-lg text-amber-900">Corte de Caja Final</h3>
                    <button onclick="document.getElementById('modal-close').classList.add('hidden')" class="text-stone-400 hover:text-red-500">✖</button>
                </div>
                <form action="{{ route('cash_registers.close') }}" method="POST" class="p-4 sm:p-5">
                    @csrf
                    <input type="hidden" name="cash_register_id" value="{{ $activeRegister->id }}">
                    <div class="bg-stone-100 p-4 rounded-lg text-center mb-6">
                        <p class="text-sm text-stone-500 mb-1">Efectivo esperado al abrir este formulario</p>
                        <p class="text-2xl sm:text-3xl font-black text-stone-800">${{ number_format($stats['expected_cash'], 2) }}</p>
                    </div>
                    <div class="mb-4">
                        <label class="block text-sm font-bold text-stone-700 mb-1">¿Cuánto dinero contaste FÍSICAMENTE en el cajón?</label>
                        <div class="relative">
                            <span class="absolute inset-y-0 left-0 pl-3 flex items-center text-stone-500 font-bold">$</span>
                            <input type="number" name="actual_amount" step="0.01" min="0" required class="w-full pl-8 border-stone-300 rounded-lg focus:ring-amber-500 text-xl font-bold">
                        </div>
                    </div>
                    <div class="mb-6">
                        <label class="block text-sm text-stone-700 mb-1">Notas (Opcional - ¿Sobra o falta dinero?)</label>
                        <textarea name="notes" rows="2" class="w-full border-stone-300 rounded-lg focus:ring-amber-500"></textarea>
                    </div>
                    <button type="submit" onclick="return confirm('¿Seguro de cerrar la caja?')" class="w-full bg-amber-800 hover:bg-amber-900 text-white font-bold py-3 rounded-xl">Confirmar y Cerrar Caja</button>
                </form>
            </div>
        </div>
    @endif

    {{-- HISTORIAL COMPLETO DE CORTES --}}
    <div class="bg-white rounded-2xl shadow-sm border border-stone-200 overflow-hidden mt-8">
        <div class="bg-stone-800 px-4 sm:px-6 py-3 sm:py-4 flex flex-col lg:flex-row lg:items-center lg:justify-between gap-4">
            <div>
                <h3 class="font-bold text-white text-base sm:text-lg flex items-center gap-2">
                    <span>📂</span> Historial completo de Cortes de Caja
                </h3>

                <p class="text-stone-300 text-xs mt-1">
                    Consulta cortes anteriores, filtra por fecha y revisa el detalle completo de cada turno.
                </p>
            </div>

            <span class="px-3 py-1 rounded-full bg-white/10 text-white text-xs font-bold border border-white/10">
                {{ $history->total() }} resultado(s)
            </span>
        </div>

        {{-- FILTROS --}}
        <form method="GET" action="{{ route('cash_registers.index') }}" class="p-4 sm:p-5 bg-stone-50 border-b border-stone-200">
            <div class="grid grid-cols-1 sm:grid-cols-2 xl:grid-cols-4 gap-3 sm:gap-4">
                <div>
                    <label class="block text-xs font-black text-stone-500 uppercase tracking-wide mb-1">
                        Desde
                    </label>

                    <input type="date"
                        name="from"
                        value="{{ $from }}"
                        class="w-full rounded-xl border-stone-300 focus:border-amber-500 focus:ring-amber-500">
                </div>

                <div>
                    <label class="block text-xs font-black text-stone-500 uppercase tracking-wide mb-1">
                        Hasta
                    </label>

                    <input type="date"
                        name="to"
                        value="{{ $to }}"
                        class="w-full rounded-xl border-stone-300 focus:border-amber-500 focus:ring-amber-500">
                </div>

                <div>
                    <label class="block text-xs font-black text-stone-500 uppercase tracking-wide mb-1">
                        Estado
                    </label>

                    <select name="status"
                            class="w-full rounded-xl border-stone-300 focus:border-amber-500 focus:ring-amber-500">
                        <option value="cerrada" {{ $statusFilter === 'cerrada' ? 'selected' : '' }}>
                            Solo cerradas
                        </option>

                        <option value="abierta" {{ $statusFilter === 'abierta' ? 'selected' : '' }}>
                            Solo abiertas
                        </option>

                        <option value="todos" {{ $statusFilter === 'todos' ? 'selected' : '' }}>
                            Todas
                        </option>
                    </select>
                </div>

                <div class="flex flex-col sm:flex-row sm:items-end gap-2">
                    <button type="submit"
                            class="w-full sm:flex-1 bg-amber-800 hover:bg-amber-900 text-white font-bold py-2.5 px-4 rounded-xl transition">
                        Buscar
                    </button>

                    <a href="{{ route('cash_registers.index') }}"
                    class="w-full sm:w-auto text-center bg-white border border-stone-300 hover:bg-stone-100 text-stone-700 font-bold py-2.5 px-4 rounded-xl transition">
                        Limpiar
                    </a>
                </div>
            </div>
        </form>

        <div class="overflow-x-auto">
            <table class="w-full lg:min-w-0 min-w-[760px] text-left text-sm text-stone-600">
                <thead class="bg-white text-stone-500 uppercase text-xs border-b border-stone-200">
                    <tr>
                        <th class="px-4 sm:px-6 py-3 sm:py-4">Fecha / Responsables</th>
                        <th class="px-4 sm:px-6 py-3 sm:py-4">Estado</th>
                        <th class="px-4 sm:px-6 py-3 sm:py-4 text-right">Fondo Inicial</th>
                        <th class="px-4 sm:px-6 py-3 sm:py-4 text-right">Esperado</th>
                        <th class="px-4 sm:px-6 py-3 sm:py-4 text-right">Físico</th>
                        <th class="px-4 sm:px-6 py-3 sm:py-4 text-center">Diferencia</th>
                        <th class="px-4 sm:px-6 py-3 sm:py-4 text-center">Acción</th>
                    </tr>
                </thead>

                <tbody class="divide-y divide-stone-200">
                    @forelse($history as $reg)
                        @php
                            $diferencia = $reg->difference_amount;

                            if ($diferencia === null && $reg->actual_amount !== null && $reg->expected_amount !== null) {
                                $diferencia = $reg->actual_amount - $reg->expected_amount;
                            }
                        @endphp

                        <tr class="hover:bg-stone-50 transition">
                            <td class="px-4 sm:px-6 py-3 sm:py-4">
                                <span class="block font-bold text-stone-800">
                                    Corte #{{ str_pad($reg->id, 5, '0', STR_PAD_LEFT) }}
                                </span>

                                <span class="block text-xs text-stone-500 mt-1">
                                    📅 {{ $reg->opened_at->format('d/m/Y') }}
                                </span>

                                <span class="block text-xs text-stone-500">
                                    🟢 Abrió: {{ $reg->user->name ?? 'Usuario no disponible' }}
                                </span>

                                <span class="block text-xs text-stone-500">
                                    🔒 Cerró: {{ $reg->closedBy->name ?? 'No registrado' }}
                                </span>

                                <span class="block text-xs text-stone-400 mt-1">
                                    {{ $reg->opened_at->format('h:i A') }}
                                    -
                                    {{ $reg->closed_at ? $reg->closed_at->format('h:i A') : 'Caja abierta' }}
                                </span>
                            </td>

                            <td class="px-4 sm:px-6 py-3 sm:py-4">
                                @if($reg->status === 'abierta')
                                    <span class="px-3 py-1 rounded-full bg-green-100 text-green-700 text-xs font-black border border-green-200">
                                        Abierta
                                    </span>
                                @else
                                    <span class="px-3 py-1 rounded-full bg-stone-100 text-stone-700 text-xs font-black border border-stone-200">
                                        Cerrada
                                    </span>
                                @endif
                            </td>

                            <td class="px-4 sm:px-6 py-3 sm:py-4 text-right text-stone-600">
                                ${{ number_format($reg->opening_amount, 2) }}
                            </td>

                            <td class="px-4 sm:px-6 py-3 sm:py-4 text-right font-bold text-stone-800">
                                ${{ number_format($reg->id === $activeRegister?->id ? $stats['expected_cash'] : ($reg->expected_amount ?? 0), 2) }}
                            </td>

                            <td class="px-4 sm:px-6 py-3 sm:py-4 text-right font-bold text-blue-700">
                                {{ $reg->actual_amount !== null ? '$' . number_format($reg->actual_amount, 2) : 'Pendiente' }}
                            </td>

                            <td class="px-4 sm:px-6 py-3 sm:py-4 text-center">
                                @if($reg->status === 'abierta')
                                    <span class="bg-green-100 text-green-700 px-2 py-1 rounded text-xs font-bold">
                                        En turno
                                    </span>
                                @elseif($diferencia === null)
                                    <span class="bg-stone-100 text-stone-600 px-2 py-1 rounded text-xs font-bold">
                                        Sin dato
                                    </span>
                                @elseif($diferencia == 0)
                                    <span class="bg-green-100 text-green-700 px-2 py-1 rounded text-xs font-bold">
                                        Cuadró exacto
                                    </span>
                                @elseif($diferencia > 0)
                                    <span class="bg-blue-100 text-blue-700 px-2 py-1 rounded text-xs font-bold">
                                        Sobró +${{ number_format($diferencia, 2) }}
                                    </span>
                                @else
                                    <span class="bg-red-100 text-red-700 px-2 py-1 rounded text-xs font-bold">
                                        Faltó -${{ number_format(abs($diferencia), 2) }}
                                    </span>
                                @endif
                            </td>

                            <td class="px-4 sm:px-6 py-3 sm:py-4 text-center">
                                <a href="{{ route('cash_registers.show', $reg) }}"
                                class="inline-flex items-center justify-center px-4 py-2 rounded-xl bg-amber-50 text-amber-800 text-xs font-black border border-amber-100 hover:bg-amber-100 transition">
                                    Ver detalle
                                </a>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="7" class="px-6 py-10 text-center text-stone-400 italic">
                                No se encontraron cortes con los filtros seleccionados.
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        @if($history->hasPages())
            <div class="px-4 sm:px-6 py-3 sm:py-4 border-t border-stone-100 bg-stone-50">
                {{ $history->links() }}
            </div>
        @endif
    </div>

    @if($unassigned && $unassigned->total() > 0)
        <section class="rounded-2xl border border-amber-200 bg-white p-4" aria-labelledby="unassigned-title">
            <h2 id="unassigned-title" class="font-bold text-amber-900">Tickets sin turno verificable</h2>
            <p class="mt-1 text-sm text-stone-600">Estos tickets se pueden consultar. Su importe queda fuera de los cortes.</p>
            <ul class="divide-y divide-stone-100">
                @foreach($unassigned as $order)
                    <li class="flex flex-wrap items-center justify-between gap-3 py-3">
                        <div class="min-w-0">
                            <p class="text-sm font-bold">Ticket #{{ $order->id }} · ${{ number_format($order->total, 2) }}</p>
                            <p class="text-xs text-stone-600">{{ $order->created_at?->format('d/m/Y H:i') }} · {{ ucfirst($order->status) }}</p>
                            @include('cash_registers.order-history')
                        </div>
                        <div class="flex flex-wrap gap-2 text-sm font-bold">
                            <a class="rounded-lg bg-amber-50 px-3 py-2 text-amber-800" href="{{ route('pos.ticket', $order) }}?reprint=1">Consultar</a>
                            @if($order->status === 'completado')
                                @if($order->payment_method === 'puntos')
                                    @include('cash_registers.cancel-ticket-button', ['cancelRoute' => route('cash_registers.cancel_order', $order), 'canReturn' => false, 'buttonLabel' => 'Cancelar como merma'])
                                @else
                                    <p class="text-xs font-bold text-stone-600">El turno de origen requiere revisión.</p>
                                @endif
                            @endif
                        </div>
                    </li>
                @endforeach
            </ul>
            {{ $unassigned->links() }}
        </section>
    @endif

    @include('cash_registers.cancel-ticket-dialog', ['payoutRegister' => $activeRegister])

        
        <script>
            function deleteExpenseSecure(expenseId, version) {
                Swal.fire({
                    title: '🔐 Anular Gasto',
                    html: `
                        <p class="text-sm text-stone-500 mb-4">Ingresa tu contraseña y el motivo para anular este gasto de la caja.</p>
                        <input type="password" id="swal-password" class="w-full border-stone-300 rounded-lg mb-3 focus:border-red-500 focus:ring-red-200" placeholder="Contraseña de autorización...">
                        <textarea id="swal-reason" rows="2" class="w-full border-stone-300 rounded-lg focus:border-red-500 focus:ring-red-200" placeholder="Motivo de la anulación..."></textarea>
                    `,
                    icon: 'warning',
                    showCancelButton: true,
                    confirmButtonColor: '#dc2626',
                    cancelButtonColor: '#6b7280',
                    confirmButtonText: 'Confirmar y Anular',
                    cancelButtonText: 'Cancelar',
                    preConfirm: () => {
                        const password = document.getElementById('swal-password').value;
                        const reason = document.getElementById('swal-reason').value;
                        if (!password || !reason) {
                            Swal.showValidationMessage('La contraseña y el motivo son obligatorios');
                        }
                        return { password: password, reason: reason };
                    }
                }).then((result) => {
                    if (result.isConfirmed) {
                        const form = document.createElement('form');
                        form.method = 'POST';
                        form.action = `/caja/gasto/${expenseId}`;

                        const csrfToken = document.querySelector('meta[name="csrf-token"]').getAttribute('content');
                        
                        const fields = {
                            _token: csrfToken,
                            _method: 'DELETE',
                            version,
                            admin_password: result.value.password,
                            cancellation_reason: result.value.reason,
                        };
                        for (const [name, value] of Object.entries(fields)) {
                            const input = document.createElement('input');
                            input.type = 'hidden';
                            input.name = name;
                            input.value = value;
                            form.appendChild(input);
                        }

                        document.body.appendChild(form);
                        form.submit();
                    }
                });
            }
        </script>
</div>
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

@endsection
