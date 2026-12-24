@extends('layouts.admin')

@section('title', 'Reporte de ventas · Ignoto Café')
@section('content')

<script src="https://cdn.jsdelivr.net/npm/apexcharts"></script>

<div class="report-executive">
    @include('reports.partials.heading', ['heading' => 'Reporte de ventas', 'routeSection' => 'sales'])
    @include('reports.partials.filters', ['routeSection' => 'sales'])
    @include('reports.partials.metrics')
    <p class="report-observation">{{ $executiveSummary }}</p>
    @include('reports.partials.comparison')

    <details class="report-panel">
        <summary>Otros indicadores de ventas</summary>
        <dl class="report-context mt-3">
            <div><dt>Gastos activos</dt><dd>${{ number_format($expensesTotal, 2) }} · {{ $expensesCount }} gastos</dd></div>
            <div><dt>Tickets cancelados</dt><dd>
                @if($search === '')
                    <x-summary-filter :filter="['status' => 'cancelado']" class="px-2 py-3" anchor="tickets">{{ $cancelledOrdersCount }} · ${{ number_format($cancelledOrdersAmount, 2) }}</x-summary-filter>
                @else
                    {{ $cancelledOrdersCount }} · ${{ number_format($cancelledOrdersAmount, 2) }} en el periodo
                @endif
            </dd></div>
            <div><dt>Efectivo recibido</dt><dd>${{ number_format($cashReceived, 2) }} · Cambio ${{ number_format($cashChange, 2) }}</dd></div>
            <div><dt>Puntos VIP</dt><dd>{{ number_format($pointsEarned) }} ganados · {{ number_format($pointsUsed) }} usados</dd></div>
        </dl>
    </details>

    {{-- GRÁFICAS --}}
    <div class="grid grid-cols-1 xl:grid-cols-3 gap-6">

        <div class="xl:col-span-2 bg-white rounded-2xl shadow-sm border border-stone-200 p-6">
            <div class="flex items-start justify-between gap-4 mb-4">
                <div>
                    <h3 class="font-serif text-xl font-black text-stone-800">
                        Ventas por periodo
                    </h3>

                    <p class="text-sm text-stone-500">
                        Agrupación seleccionada:
                        <span class="font-bold">{{ ucfirst($groupBy) }}</span>
                    </p>
                </div>
            </div>

            <div id="sales-period-chart" class="min-h-[320px]"></div>
        </div>

        <div class="bg-white rounded-2xl shadow-sm border border-stone-200 p-6">
            <h3 class="font-serif text-xl font-black text-stone-800 mb-1">
                Métodos de pago
            </h3>

            <p class="text-sm text-stone-500 mb-4">
                Distribución de ventas operadas.
            </p>

            <div id="payment-chart" class="min-h-[280px]"></div>
        </div>
    </div>

    <div class="grid grid-cols-1 xl:grid-cols-2 gap-6">

        <div class="bg-white rounded-2xl shadow-sm border border-stone-200 p-6">
            <h3 class="font-serif text-xl font-black text-stone-800 mb-1">
                Productos más vendidos
            </h3>

            <p class="text-sm text-stone-500 mb-4">
                Ranking por unidades vendidas e ingreso generado.
            </p>

            <div id="top-products-chart" class="min-h-[340px]"></div>
        </div>

        <div class="bg-white rounded-2xl shadow-sm border border-stone-200 p-6">
            <h3 class="font-serif text-xl font-black text-stone-800 mb-1">
                Gastos por categoría
            </h3>

            <p class="text-sm text-stone-500 mb-4">
                Distribución de gastos activos del periodo.
            </p>

            <div id="expenses-category-chart" class="min-h-[340px]"></div>
        </div>
    </div>

    {{-- MÉTODOS DE PAGO --}}
    <div class="grid grid-cols-1 md:grid-cols-3 gap-4">
        @foreach($paymentBreakdown as $payment)
            <div class="rounded-2xl border p-5 {{ $payment['class'] }}">
                <div class="flex items-center justify-between gap-3">
                    <div>
                        <p class="font-black">
                            {{ $payment['emoji'] }} {{ $payment['label'] }}
                        </p>

                        <p class="text-xs opacity-80 mt-1">
                            {{ $payment['count'] }} ticket(s)
                        </p>
                    </div>

                    <div class="text-right">
                        <p class="font-black text-xl">
                            ${{ number_format($payment['amount'], 2) }}
                        </p>

                        <p class="text-xs font-bold">
                            {{ number_format($payment['percentage'], 1) }}%
                        </p>
                    </div>
                </div>
            </div>
        @endforeach
    </div>

    {{-- PRODUCTOS --}}
    <div class="bg-white rounded-2xl shadow-sm border border-stone-200 overflow-hidden">
        <div class="bg-amber-50 px-6 py-4 border-b border-amber-100">
            <h3 class="font-black text-amber-900">
                🏆 Productos más vendidos
            </h3>
            <p class="text-xs text-amber-700 mt-1">
                Productos con mayor movimiento dentro del periodo analizado.
            </p>
        </div>

        <div class="overflow-x-auto">
            <table class="w-full text-left text-sm">
                <thead class="bg-white text-stone-500 uppercase text-xs border-b border-stone-200">
                    <tr>
                        <th class="px-6 py-4">Producto</th>
                        <th class="px-6 py-4 text-center">Unidades</th>
                        <th class="px-6 py-4 text-right">Ingreso</th>
                        <th class="px-6 py-4 text-right">Participación</th>
                    </tr>
                </thead>

                <tbody class="divide-y divide-stone-100">
                    @forelse($topProducts as $product)
                        <tr class="hover:bg-stone-50">
                            <td class="px-6 py-4 font-bold text-stone-800">
                                {{ $product->name }}
                            </td>

                            <td class="px-6 py-4 text-center">
                                <span class="px-3 py-1 rounded-full bg-amber-100 text-amber-800 text-xs font-black">
                                    {{ $product->total_sold }}
                                </span>
                            </td>

                            <td class="px-6 py-4 text-right font-black text-green-700">
                                ${{ number_format($product->total_revenue, 2) }}
                            </td>

                            <td class="px-6 py-4 text-right font-bold text-stone-600">
                                {{ number_format($product->percentage, 1) }}%
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="4" class="px-6 py-10 text-center text-stone-400 italic">
                                No hay productos vendidos en este periodo.
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>

    {{-- TABLA DE TICKETS --}}
    <div id="tickets"></div>
    <div class="bg-white rounded-2xl shadow-sm border border-stone-200 overflow-hidden">
        <div class="bg-stone-900 px-6 py-4 border-b border-stone-800 flex flex-col lg:flex-row lg:items-center lg:justify-between gap-3">
            <div>
                <h3 class="font-bold text-white flex items-center gap-2">
                    🧾 Tickets encontrados
                </h3>

                <p class="text-xs text-stone-300 mt-1">
                    Resultado según filtros. Puedes reimprimir cualquier ticket.
                </p>
            </div>

            <span class="px-3 py-1 rounded-full bg-white/10 text-white text-xs font-bold border border-white/10">
                {{ $orders->total() }} resultado(s)
            </span>
        </div>

        <div class="overflow-x-auto">
            <table class="w-full text-left text-sm">
                <thead class="bg-white text-stone-500 uppercase text-xs border-b border-stone-200">
                    <tr>
                        <th class="px-5 py-4">Ticket</th>
                        <th class="px-5 py-4">Fecha / Cajero</th>
                        <th class="px-5 py-4">Cliente</th>
                        <th class="px-5 py-4">Método</th>
                        <th class="px-5 py-4 text-right">Total</th>
                        <th class="px-5 py-4 text-center">Estado</th>
                        <th class="px-5 py-4 text-center">Acción</th>
                    </tr>
                </thead>

                <tbody class="divide-y divide-stone-100">
                    @forelse($orders as $order)
                        <tr class="hover:bg-stone-50 {{ $order->status === 'cancelado' ? 'bg-red-50/40' : '' }}">
                            <td class="px-5 py-4">
                                <p class="font-black {{ $order->status === 'cancelado' ? 'text-red-600 line-through' : 'text-stone-800' }}">
                                    #{{ str_pad($order->id, 5, '0', STR_PAD_LEFT) }}
                                </p>

                                @if($order->status === 'cancelado' && $order->cancellation_reason)
                                    <p class="text-xs text-red-600 mt-1 max-w-xs">
                                        {{ $order->cancellation_reason }}
                                    </p>
                                @endif
                            </td>

                            <td class="px-5 py-4">
                                <p class="font-bold text-stone-700">
                                    {{ $order->created_at->format('d/m/Y h:i A') }}
                                </p>

                                <p class="text-xs text-stone-400">
                                    {{ $order->user->name ?? 'Caja' }}
                                </p>
                            </td>

                            <td class="px-5 py-4">
                                @if($order->customer)
                                    <span class="text-amber-700 font-bold">
                                        👑 {{ $order->customer->name }}
                                    </span>
                                @else
                                    <span class="text-stone-400">
                                        Público general
                                    </span>
                                @endif
                            </td>

                            <td class="px-5 py-4">
                                <span class="px-3 py-1 rounded-full text-xs font-black uppercase
                                    {{ $order->payment_method === 'efectivo' ? 'bg-green-100 text-green-700' : '' }}
                                    {{ $order->payment_method === 'tarjeta' ? 'bg-blue-100 text-blue-700' : '' }}
                                    {{ $order->payment_method === 'puntos' ? 'bg-purple-100 text-purple-700' : '' }}">
                                    {{ $order->payment_method }}
                                </span>

                                @if($order->payment_method === 'efectivo')
                                    <p class="text-[10px] text-stone-400 mt-2 leading-tight">
                                        Recibido: ${{ number_format($order->cash_received ?? $order->total, 2) }}<br>
                                        Cambio: ${{ number_format($order->cash_change ?? 0, 2) }}
                                    </p>
                                @endif
                            </td>

                            <td class="px-5 py-4 text-right font-black {{ $order->status === 'cancelado' ? 'text-red-600 line-through' : 'text-stone-800' }}">
                                ${{ number_format($order->total, 2) }}
                                @if($order->hasDiscount())
                                    <br><small>Subtotal ${{ number_format($order->subtotalBeforeDiscount(), 2) }}
                                    · {{ $order->discountLabel() }} (−${{ number_format($order->discount_amount, 2) }})</small>
                                @endif
                            </td>

                            <td class="px-5 py-4 text-center">
                                @if($order->status === 'completado')
                                    <span class="px-3 py-1 rounded-full bg-green-100 text-green-700 text-xs font-black">
                                        Completado
                                    </span>
                                @else
                                    <span class="px-3 py-1 rounded-full bg-red-100 text-red-700 text-xs font-black">
                                        Cancelado
                                    </span>
                                @endif
                            </td>

                            <td class="px-5 py-4 text-center">
                                <a href="{{ route('pos.ticket', $order) }}?reprint=1"
                                   target="_blank"
                                   class="inline-flex items-center justify-center px-3 py-1.5 rounded-lg bg-amber-50 text-amber-700 text-xs font-bold hover:bg-amber-100 border border-amber-100 transition">
                                    Reimprimir
                                </a>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="7" class="px-6 py-10 text-center text-stone-400 italic">
                                No se encontraron tickets con los filtros seleccionados.
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        @if($orders->hasPages())
            <div class="px-6 py-4 border-t border-stone-100 bg-stone-50">
                {{ $orders->links() }}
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

        const salesByPeriod = @json($salesByPeriod);
        const paymentBreakdown = @json($paymentBreakdown);
        const topProducts = @json($topProducts);
        const expensesByCategory = @json($expensesByCategory);

        const periodLabels = salesByPeriod.map(item => item.label);
        const periodSales = salesByPeriod.map(item => Number(item.sales || 0));
        const periodOrders = salesByPeriod.map(item => Number(item.orders || 0));

        new ApexCharts(document.querySelector("#sales-period-chart"), {
            chart: {
                type: 'area',
                height: 320,
                toolbar: { show: true },
                fontFamily: 'inherit'
            },
            series: [
                {
                    name: 'Ventas',
                    data: periodSales
                },
                {
                    name: 'Tickets',
                    data: periodOrders
                }
            ],
            xaxis: {
                categories: periodLabels
            },
            yaxis: [
                {
                    labels: {
                        formatter: function(value) {
                            return '$' + Math.round(value);
                        }
                    }
                },
                {
                    opposite: true,
                    labels: {
                        formatter: function(value) {
                            return Math.round(value);
                        }
                    }
                }
            ],
            stroke: {
                curve: 'smooth',
                width: 3
            },
            fill: {
                opacity: 0.25
            },
            colors: ['#715587', '#49678c'],
            dataLabels: {
                enabled: false
            },
            tooltip: {
                y: [
                    {
                        formatter: function(value) {
                            return moneyFormatter.format(value);
                        }
                    },
                    {
                        formatter: function(value) {
                            return value + ' ticket(s)';
                        }
                    }
                ]
            }
        }).render();

        new ApexCharts(document.querySelector("#payment-chart"), {
            chart: {
                type: 'donut',
                height: 280,
                fontFamily: 'inherit'
            },
            labels: paymentBreakdown.map(item => item.label),
            series: paymentBreakdown.map(item => Number(item.amount || 0)),
            colors: ['#16a34a', '#49678c', '#715587'],
            legend: {
                position: 'bottom'
            },
            dataLabels: {
                formatter: function(value) {
                    return value.toFixed(1) + '%';
                }
            },
            tooltip: {
                y: {
                    formatter: function(value) {
                        return moneyFormatter.format(value);
                    }
                }
            }
        }).render();

        new ApexCharts(document.querySelector("#top-products-chart"), {
            chart: {
                type: 'bar',
                height: 340,
                fontFamily: 'inherit',
                toolbar: { show: false }
            },
            series: [
                {
                    name: 'Unidades',
                    data: topProducts.map(item => Number(item.total_sold || 0))
                }
            ],
            xaxis: {
                categories: topProducts.map(item => item.name)
            },
            plotOptions: {
                bar: {
                    horizontal: true,
                    borderRadius: 6
                }
            },
            colors: ['#715587'],
            dataLabels: {
                enabled: true
            }
        }).render();

        new ApexCharts(document.querySelector("#expenses-category-chart"), {
            chart: {
                type: 'bar',
                height: 340,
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