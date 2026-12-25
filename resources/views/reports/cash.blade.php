@extends('layouts.admin')

@section('title', 'Reporte de caja · Ignoto Café')
@section('content')

<script src="https://cdn.jsdelivr.net/npm/apexcharts"></script>

<div class="report-executive">
    @include('reports.partials.heading', ['heading' => 'Reporte de caja', 'routeSection' => 'cash'])
    @include('reports.partials.filters', ['routeSection' => 'cash'])
    @include('reports.partials.metrics')
    <p class="report-observation">{{ $executiveSummary }}</p>
    @include('reports.partials.comparison')

    <details class="report-panel">
        <summary>Movimientos de turno ({{ $movementEntries->count() }})</summary>
        <dl class="report-context mt-3">
            <div><dt>Movimientos de efectivo</dt><dd>${{ $movementCash }}</dd></div>
            <div><dt>Movimientos de tarjeta</dt><dd>${{ $movementCard }}</dd></div>
            <div><dt>Saldo interno de tarjeta</dt><dd>${{ $cardBalance }}</dd></div>
        </dl>
        <div class="max-h-96 overflow-auto mt-3" tabindex="0" role="region" aria-label="Movimientos de turno">
            @include('reports.movement-rows')
        </div>
    </details>

    <details class="report-panel">
        <summary>Otros indicadores de caja</summary>
        <dl class="report-context mt-3">
            <div><dt>Cortes registrados</dt><dd class="flex flex-wrap gap-2">
                <x-summary-filter class="px-2 py-3">{{ $statusFilter === 'todas' ? "Todos ($totalCuts)" : 'Ver todos' }}</x-summary-filter>
                @if($statusFilter !== 'abierta')
                    <x-summary-filter :filter="['status' => 'cerrada']" class="px-2 py-3">{{ $closedCuts }} cerrados</x-summary-filter>
                @endif
                @if($statusFilter !== 'cerrada')
                    <x-summary-filter :filter="['status' => 'abierta']" class="px-2 py-3">{{ $openCuts }} abiertos</x-summary-filter>
                @endif
            </dd></div>
            <div><dt>Flujo neto de efectivo</dt><dd>${{ number_format($cashFlow, 2) }}</dd><dd>Cobros en efectivo - salidas de caja + movimientos de efectivo</dd></div>
            <div><dt>Gastos activos</dt><dd>${{ number_format($expensesTotal, 2) }}</dd></div>
            <div><dt>Ventas en efectivo</dt><dd>${{ number_format($salesCashTotal, 2) }}</dd></div>
            <div><dt>Tickets</dt><dd>{{ $completedOrdersCount }} completados · {{ $cancelledOrdersCount }} cancelados</dd></div>
            <div><dt>Correcciones</dt><dd>{{ $adjustmentsCount }}</dd></div>
        </dl>
    </details>

    <section class="space-y-3 rounded-2xl border border-stone-200 bg-white p-4">
        <h2 class="font-serif text-xl font-bold text-amber-900">Devoluciones de dinero registradas</h2>
        <p class="text-sm text-stone-700">Por fecha de registro · Efectivo ${{ $cashRefundTotal }} · Tarjeta ${{ $cardRefundTotal }}</p>
        <p class="text-xs text-stone-600">Este detalle se filtra por fecha de confirmación; los cortes se filtran por fecha de apertura. Una devolución puede aparecer aunque su turno de pago se haya abierto fuera del periodo. Las salidas en efectivo ya pertenecen a los gastos del turno que las pagó y no se suman dos veces. Las devoluciones con tarjeta se realizan en la terminal externa.</p>
        @if($refundEntries->isNotEmpty())
            <div class="max-h-80 overflow-auto" role="region" aria-label="Detalle de reembolsos" tabindex="0">
                @include('reports.refund-rows')
            </div>
        @endif
    </section>

    {{-- GRÁFICAS --}}
    <div class="grid grid-cols-1 xl:grid-cols-3 gap-6">
        <div class="xl:col-span-2 bg-white rounded-2xl shadow-sm border border-stone-200 p-6">
            <h3 class="font-serif text-xl font-black text-stone-800">
                Caja por periodo
            </h3>

            <p class="text-sm text-stone-500 mb-4">
                Esperado y contado de cortes cerrados, efectivo pendiente en cortes abiertos y diferencias agrupadas por {{ $groupBy }}.
            </p>

            <div id="cash-period-chart" class="min-h-[320px]"></div>
        </div>

        <div class="bg-white rounded-2xl shadow-sm border border-stone-200 p-6">
            <h3 class="font-serif text-xl font-black text-stone-800">
                Estado de cortes
            </h3>

            <p class="text-sm text-stone-500 mb-4">
                Cortes abiertos y cerrados en el periodo.
            </p>

            <div id="cash-status-chart" class="min-h-[280px]"></div>
        </div>
    </div>

    <div class="grid grid-cols-1 xl:grid-cols-2 gap-6">
        <div class="bg-white rounded-2xl shadow-sm border border-stone-200 p-6">
            <h3 class="font-serif text-xl font-black text-stone-800">
                Mayores diferencias
            </h3>

            <p class="text-sm text-stone-500 mb-4">
                Cortes con mayor diferencia absoluta entre efectivo contado y esperado.
            </p>

            <div class="overflow-x-auto">
                <table class="w-full text-left text-sm">
                    <thead class="bg-stone-50 text-stone-500 uppercase text-xs border-b border-stone-200">
                        <tr>
                            <th class="px-4 py-3">Corte</th>
                            <th class="px-4 py-3">Fecha</th>
                            <th class="px-4 py-3 text-right">Esperado</th>
                            <th class="px-4 py-3 text-right">Contado</th>
                            <th class="px-4 py-3 text-right">Diferencia</th>
                        </tr>
                    </thead>

                    <tbody class="divide-y divide-stone-100">
                        @forelse($topDifferences as $row)
                            <tr class="hover:bg-stone-50">
                                <td class="px-4 py-3 font-black text-stone-800">#{{ $row['id'] }}</td>
                                <td class="px-4 py-3 text-stone-500">{{ $row['opened_at']->format('d/m/Y h:i A') }}</td>
                                <td class="px-4 py-3 text-right">${{ number_format($row['expected_cash'], 2) }}</td>
                                <td class="px-4 py-3 text-right">
                                    {{ $row['actual_cash'] !== null ? '$' . number_format($row['actual_cash'], 2) : 'Pendiente' }}
                                </td>
                                <td class="px-4 py-3 text-right font-black {{ $row['difference'] < 0 ? 'text-red-600' : 'text-green-700' }}">
                                    {{ $row['difference'] === null ? 'Pendiente' : '$'.number_format($row['difference'], 2) }}
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="5" class="px-4 py-8 text-center text-stone-400 italic">
                                    No hay diferencias registradas.
                                </td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>

        <div class="bg-white rounded-2xl shadow-sm border border-stone-200 p-6">
            <h3 class="font-serif text-xl font-black text-stone-800">
                Gastos por categoría
            </h3>

            <p class="text-sm text-stone-500 mb-4">
                Distribución de gastos activos asociados a los cortes consultados.
            </p>

            <div id="cash-expenses-chart" class="min-h-[300px]"></div>
        </div>
    </div>

    {{-- AUDITORÍA --}}
    <div class="bg-white rounded-2xl shadow-sm border border-stone-200 overflow-hidden">
        <div class="bg-purple-900 px-6 py-4 border-b border-purple-800">
            <h3 class="font-bold text-white flex items-center gap-2">
                🛠️ Correcciones administrativas recientes
            </h3>

            <p class="text-xs text-purple-100 mt-1">
                Últimos cambios registrados en los cortes dentro del periodo consultado.
            </p>
        </div>

        <div class="overflow-x-auto">
            <table class="w-full text-left text-sm">
                <thead class="bg-white text-stone-500 uppercase text-xs border-b border-stone-200">
                    <tr>
                        <th class="px-5 py-4">Fecha</th>
                        <th class="px-5 py-4">Corte</th>
                        <th class="px-5 py-4">Administrador</th>
                        <th class="px-5 py-4">Campo</th>
                        <th class="px-5 py-4">Anterior</th>
                        <th class="px-5 py-4">Nuevo</th>
                        <th class="px-5 py-4">Motivo</th>
                    </tr>
                </thead>

                <tbody class="divide-y divide-stone-100">
                    @forelse($recentAdjustments as $adjustment)
                        <tr class="hover:bg-stone-50">
                            <td class="px-5 py-4 text-stone-500 whitespace-nowrap">
                                {{ $adjustment->created_at->format('d/m/Y h:i A') }}
                            </td>
                            <td class="px-5 py-4 font-black text-stone-800">
                                #{{ $adjustment->cash_register_id }}
                            </td>
                            <td class="px-5 py-4">
                                {{ $adjustment->user->name ?? 'Usuario no disponible' }}
                            </td>
                            <td class="px-5 py-4">
                                <span class="px-2 py-1 rounded-full bg-purple-100 text-purple-700 text-xs font-black">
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
                            <td colspan="7" class="px-5 py-10 text-center text-stone-400 italic">
                                No hay correcciones administrativas en este periodo.
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>

    {{-- TABLA DE CORTES --}}
    <div class="bg-white rounded-2xl shadow-sm border border-stone-200 overflow-hidden">
        <div class="bg-stone-900 px-6 py-4 border-b border-stone-800 flex flex-col lg:flex-row lg:items-center lg:justify-between gap-3">
            <div>
                <h3 class="font-bold text-white flex items-center gap-2">
                    🧾 Cortes encontrados
                </h3>

                <p class="text-xs text-stone-300 mt-1">
                    Resultado según filtros. Puedes abrir el detalle completo del corte.
                </p>
            </div>

            <span class="px-3 py-1 rounded-full bg-white/10 text-white text-xs font-bold border border-white/10">
                {{ $cashRegisters->total() }} resultado(s)
            </span>
        </div>

        <div class="overflow-x-auto">
            <table class="w-full text-left text-sm">
                <thead class="bg-white text-stone-500 uppercase text-xs border-b border-stone-200">
                    <tr>
                        <th class="px-5 py-4">Corte</th>
                        <th class="px-5 py-4">Apertura / Cierre</th>
                        <th class="px-5 py-4">Usuarios</th>
                        <th class="px-5 py-4 text-right">Tarjeta interna</th>
                        <th class="px-5 py-4 text-right">Esperado</th>
                        <th class="px-5 py-4 text-right">Contado</th>
                        <th class="px-5 py-4 text-right">Diferencia</th>
                        <th class="px-5 py-4 text-center">Estado</th>
                        <th class="px-5 py-4 text-center">Acción</th>
                    </tr>
                </thead>

                <tbody class="divide-y divide-stone-100">
                    @forelse($paginatedCutRows as $row)
                        <tr class="hover:bg-stone-50">
                            <td class="px-5 py-4">
                                <p class="font-black text-stone-800">
                                    #{{ $row['id'] }}
                                </p>

                                <p class="text-xs text-stone-400 mt-1">
                                    {{ $row['completed_orders_count'] }} ticket(s) · {{ $row['active_expenses_count'] }} gasto(s)
                                </p>
                            </td>

                            <td class="px-5 py-4">
                                <p class="font-bold text-stone-700">
                                    {{ $row['opened_at']->format('d/m/Y h:i A') }}
                                </p>

                                <p class="text-xs text-stone-400">
                                    Cierre:
                                    {{ $row['closed_at'] ? $row['closed_at']->format('d/m/Y h:i A') : 'Caja abierta' }}
                                </p>
                            </td>

                            <td class="px-5 py-4">
                                <p class="text-sm text-stone-700">
                                    Abrió: <span class="font-bold">{{ $row['opened_by'] }}</span>
                                </p>
                                <p class="text-xs text-stone-400">
                                    Cerró: {{ $row['closed_by'] }}
                                </p>
                            </td>

                            <td class="px-5 py-4 text-right font-bold">
                                ${{ \App\Support\Decimal::format($row['card_balance_cents']) }}
                            </td>
                            <td class="px-5 py-4 text-right font-black text-blue-700">
                                ${{ number_format($row['expected_cash'], 2) }}
                            </td>

                            <td class="px-5 py-4 text-right font-black text-green-700">
                                {{ $row['actual_cash'] !== null ? '$' . number_format($row['actual_cash'], 2) : 'Pendiente' }}
                            </td>

                            <td class="px-5 py-4 text-right font-black {{ $row['difference'] < 0 ? 'text-red-600' : 'text-green-700' }}">
                                {{ $row['difference'] === null ? 'Pendiente' : '$'.number_format($row['difference'], 2) }}
                            </td>

                            <td class="px-5 py-4 text-center">
                                @if($row['status'] === 'abierta')
                                    <span class="px-3 py-1 rounded-full bg-blue-100 text-blue-700 text-xs font-black">
                                        Abierta
                                    </span>
                                @else
                                    <span class="px-3 py-1 rounded-full bg-green-100 text-green-700 text-xs font-black">
                                        Cerrada
                                    </span>
                                @endif
                            </td>

                            <td class="px-5 py-4 text-center">
                                <a href="{{ route('cash_registers.show', $row['id']) }}"
                                   class="inline-flex items-center justify-center px-3 py-1.5 rounded-lg bg-amber-50 text-amber-700 text-xs font-bold hover:bg-amber-100 border border-amber-100 transition">
                                    Ver corte
                                </a>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="9" class="px-6 py-10 text-center text-stone-400 italic">
                                No se encontraron cortes con los filtros seleccionados.
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        @if($cashRegisters->hasPages())
            <div class="px-6 py-4 border-t border-stone-100 bg-stone-50">
                {{ $cashRegisters->links() }}
            </div>
        @endif
    </div>

</div>

<script>
    document.addEventListener('DOMContentLoaded', function () {
        if (typeof ApexCharts !== 'function') {
            return;
        }

        const moneyFormatter = new Intl.NumberFormat('es-MX', {
            style: 'currency',
            currency: 'MXN'
        });

        const cashByPeriod = @json($cashByPeriod);
        const statusBreakdown = @json($cashStatusBreakdown);
        const expensesByCategory = @json($expensesByCategory);

        new ApexCharts(document.querySelector("#cash-period-chart"), {
            chart: {
                type: 'line',
                height: 320,
                toolbar: { show: true },
                fontFamily: 'inherit'
            },
            series: [
                {
                    name: 'Esperado (cortes cerrados)',
                    data: cashByPeriod.map(item => Number(item.expected_closed || 0))
                },
                {
                    name: 'Contado (cortes cerrados)',
                    data: cashByPeriod.map(item => item.actual === null ? null : Number(item.actual))
                },
                {
                    name: 'Pendiente (cortes abiertos)',
                    data: cashByPeriod.map(item => Number(item.pending_open || 0))
                },
                {
                    name: 'Diferencia (cortes cerrados)',
                    data: cashByPeriod.map(item => item.difference === null ? null : Number(item.difference))
                }
            ],
            xaxis: {
                categories: cashByPeriod.map(item => item.label)
            },
            stroke: {
                curve: 'smooth',
                width: 3
            },
            colors: ['#49678c', '#16a34a', '#784f3d', '#dc2626'],
            dataLabels: {
                enabled: false
            },
            tooltip: {
                y: {
                    formatter: function(value) {
                        return moneyFormatter.format(value);
                    }
                }
            },
            yaxis: {
                labels: {
                    formatter: function(value) {
                        return '$' + Math.round(value);
                    }
                }
            }
        }).render();

        new ApexCharts(document.querySelector("#cash-status-chart"), {
            chart: {
                type: 'donut',
                height: 280,
                fontFamily: 'inherit'
            },
            labels: statusBreakdown.map(item => item.label),
            series: statusBreakdown.map(item => Number(item.count || 0)),
            colors: ['#49678c', '#16a34a'],
            legend: {
                position: 'bottom'
            },
            dataLabels: {
                formatter: function(value) {
                    return value.toFixed(1) + '%';
                }
            }
        }).render();

        new ApexCharts(document.querySelector("#cash-expenses-chart"), {
            chart: {
                type: 'bar',
                height: 300,
                fontFamily: 'inherit',
                toolbar: { show: false }
            },
            series: [
                {
                    name: 'Gastos',
                    data: expensesByCategory.map(item => Number(item.amount || 0))
                }
            ],
            xaxis: {
                categories: expensesByCategory.map(item => item.category)
            },
            plotOptions: {
                bar: {
                    borderRadius: 6
                }
            },
            colors: ['#dc2626'],
            dataLabels: {
                enabled: false
            },
            tooltip: {
                y: {
                    formatter: function(value) {
                        return moneyFormatter.format(value);
                    }
                }
            }
        }).render();
    });
</script>

@endsection
