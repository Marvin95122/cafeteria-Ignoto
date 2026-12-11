<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <title>Reporte de ventas</title>

    <style>
        * {
            box-sizing: border-box;
        }

        body {
            font-family: DejaVu Sans, Arial, sans-serif;
            font-size: 10px;
            color: #1c1917;
            margin: 0;
            padding: 0;
            background: #ffffff;
        }

        .page {
            width: 100%;
            padding: 14px 18px;
        }

        .header {
            width: 100%;
            border-bottom: 3px solid #715587;
            padding-bottom: 10px;
            margin-bottom: 12px;
        }

        .header-table {
            width: 100%;
            border-collapse: collapse;
        }

        .logo-cell {
            width: 70px;
            vertical-align: middle;
        }

        .logo-circle {
            width: 56px;
            height: 56px;
            border-radius: 50%;
            overflow: hidden;
            border: 1px solid #d6d3d1;
            background: #fff;
            text-align: center;
        }

        .logo-circle img {
            width: 56px;
            height: 56px;
            object-fit: cover;
        }

        .title-cell {
            vertical-align: middle;
        }

        .report-title {
            font-size: 24px;
            color: #715587;
            font-weight: bold;
            margin: 0;
            line-height: 1.1;
        }

        .report-subtitle {
            margin: 4px 0 0;
            color: #57534e;
            font-size: 10px;
        }

        .meta-cell {
            width: 280px;
            text-align: right;
            vertical-align: middle;
            font-size: 9px;
            color: #57534e;
        }

        .section {
            margin-bottom: 12px;
            page-break-inside: avoid;
        }

        .section-title {
            background: #715587;
            color: #fff;
            padding: 7px 9px;
            font-weight: bold;
            font-size: 11px;
            border-radius: 4px 4px 0 0;
        }

        .box {
            border: 1px solid #e7e5e4;
            border-top: none;
            padding: 9px;
            border-radius: 0 0 4px 4px;
        }

        .summary-table {
            width: 100%;
            border-collapse: collapse;
        }

        .summary-table td {
            width: 20%;
            border: 1px solid #e7e5e4;
            padding: 8px;
            vertical-align: top;
        }

        .metric-label {
            font-size: 8px;
            color: #78716c;
            text-transform: uppercase;
            font-weight: bold;
            margin-bottom: 4px;
        }

        .metric-value {
            font-size: 15px;
            font-weight: bold;
            color: #1c1917;
        }

        .metric-help {
            font-size: 8px;
            color: #78716c;
            margin-top: 3px;
        }

        .green { color: #15803d; }
        .red { color: #dc2626; }
        .blue { color: #1d4ed8; }
        .purple { color: #7e22ce; }
        .amber { color: #715587; }

        .two-columns {
            width: 100%;
            border-collapse: collapse;
        }

        .two-columns > tbody > tr > td,
        .two-columns > tr > td {
            width: 50%;
            vertical-align: top;
            padding: 0 5px;
        }

        .data-table {
            width: 100%;
            border-collapse: collapse;
            font-size: 9px;
        }

        .data-table th {
            background: #f5f5f4;
            color: #44403c;
            text-transform: uppercase;
            font-size: 8px;
            padding: 6px;
            border: 1px solid #e7e5e4;
            text-align: left;
        }

        .data-table td {
            padding: 5px 6px;
            border: 1px solid #e7e5e4;
            vertical-align: top;
        }

        .text-right {
            text-align: right;
        }

        .text-center {
            text-align: center;
        }

        .badge {
            display: inline-block;
            padding: 2px 5px;
            border-radius: 10px;
            font-size: 8px;
            font-weight: bold;
        }

        .badge-green {
            background: #dcfce7;
            color: #166534;
        }

        .badge-red {
            background: #fee2e2;
            color: #991b1b;
        }

        .badge-blue {
            background: #dbeafe;
            color: #1e40af;
        }

        .badge-purple {
            background: #f3e8ff;
            color: #6b21a8;
        }

        .bar-row {
            margin-bottom: 7px;
        }

        .bar-label {
            font-size: 9px;
            margin-bottom: 2px;
        }

        .bar-track {
            height: 12px;
            background: #f5f5f4;
            border: 1px solid #e7e5e4;
            border-radius: 8px;
            overflow: hidden;
        }

        .bar-fill {
            height: 12px;
            background: #715587;
        }

        .bar-fill-green { background: #16a34a; }
        .bar-fill-blue { background: #49678c; }
        .bar-fill-purple { background: #7c3aed; }
        .bar-fill-red { background: #dc2626; }

        .small-muted {
            color: #78716c;
            font-size: 8px;
        }

        .footer {
            position: fixed;
            bottom: 8px;
            left: 18px;
            right: 18px;
            border-top: 1px solid #e7e5e4;
            padding-top: 4px;
            font-size: 8px;
            color: #78716c;
            text-align: center;
        }
    </style>
    @include('reports.partials.pdf-style')
</head>

<body>

<div class="footer">
    Cafetería Ignoto · Reporte generado por {{ $generatedBy }} · {{ $generatedAt }}
</div>

<div class="page">

    @include('reports.partials.pdf-heading', ['heading' => 'Reporte de ventas'])

    {{-- RESUMEN --}}
    <div class="section">
        <div class="section-title">Resumen ejecutivo</div>
        <div class="box">
            <table class="summary-table">
                <tr>
                    <td>
                        <div class="metric-label">Ventas operadas</div>
                        <div class="metric-value amber">${{ number_format($totalOperatedSales, 2) }}</div>
                        <div class="metric-help">Efectivo + tarjeta + puntos</div>
                    </td>

                    <td>
                        <div class="metric-label">Ingresos reales</div>
                        <div class="metric-value green">${{ number_format($realIncome, 2) }}</div>
                        <div class="metric-help">Efectivo + tarjeta</div>
                    </td>

                    <td>
                        <div class="metric-label">Gastos activos</div>
                        <div class="metric-value red">${{ number_format($expensesTotal, 2) }}</div>
                        <div class="metric-help">{{ $expensesCount }} gasto(s)</div>
                    </td>

                    <td>
                        <div class="metric-label">Utilidad operativa estimada</div>
                        <div class="metric-value blue">{{ \App\Support\ExecutiveReport::format($operatingProfit, 'money') }}</div>
                        <div class="metric-help">Periodo completo</div>
                    </td>

                    <td>
                        <div class="metric-label">Ticket promedio</div>
                        <div class="metric-value">${{ number_format($averageTicket, 2) }}</div>
                        <div class="metric-help">{{ $completedOrdersCount }} completado(s)</div>
                    </td>
                </tr>

                <tr>
                    <td>
                        <div class="metric-label">Ventas efectivo</div>
                        <div class="metric-value green">${{ number_format($salesCash, 2) }}</div>
                        <div class="metric-help">{{ $cashOrdersCount }} ticket(s)</div>
                    </td>

                    <td>
                        <div class="metric-label">Ventas tarjeta</div>
                        <div class="metric-value blue">${{ number_format($salesCard, 2) }}</div>
                        <div class="metric-help">{{ $cardOrdersCount }} ticket(s)</div>
                    </td>

                    <td>
                        <div class="metric-label">Ventas puntos</div>
                        <div class="metric-value purple">${{ number_format($salesPoints, 2) }}</div>
                        <div class="metric-help">{{ $pointsOrdersCount }} ticket(s)</div>
                    </td>

                    <td>
                        <div class="metric-label">Tickets cancelados</div>
                        <div class="metric-value red">{{ $cancelledOrdersCount }}</div>
                        <div class="metric-help">${{ number_format($cancelledOrdersAmount, 2) }}</div>
                    </td>

                    <td>
                        <div class="metric-label">Puntos VIP</div>
                        <div class="metric-value purple">{{ number_format($pointsEarned) }}</div>
                        <div class="metric-help">{{ number_format($pointsUsed) }} usados</div>
                    </td>
                </tr>
            </table>
        </div>
    </div>

    @include('reports.partials.pdf-comparison')

    {{-- INTERPRETACIÓN --}}
    <div class="section">
        <div class="section-title">Interpretación ejecutiva</div>
        <div class="box">
            {{ $executiveSummary }}
        </div>
    </div>

    {{-- ANÁLISIS --}}
    <table class="two-columns">
        <tr>
            <td>
                <div class="section">
                    <div class="section-title">Ventas por periodo</div>
                    <div class="box">
                        @php
                            $chartRows = $salesByPeriod->filter(fn ($row) => $row['orders'] > 0)->take(-12);
                            $maxSales = max(1, $chartRows->max('sales'));
                        @endphp
                        <p class="small-muted">Hasta los 12 intervalos más recientes con ventas.</p>
                        @forelse($chartRows as $row)
                            <div class="bar-row">
                                <div class="bar-label">
                                    <strong>{{ $row['label'] }}</strong>
                                    · ${{ number_format($row['sales'], 2) }}
                                    · {{ $row['orders'] }} ticket(s)
                                </div>
                                <div class="bar-track">
                                    <div class="bar-fill" style="width: {{ $row['sales'] / $maxSales * 100 }}%;"></div>
                                </div>
                            </div>
                        @empty
                            <p class="small-muted">No hay ventas en el periodo.</p>
                        @endforelse
                    </div>
                </div>
            </td>

            <td>
                <div class="section">
                    <div class="section-title">Métodos de pago</div>
                    <div class="box">
                        @foreach($paymentBreakdown as $payment)
                            <div class="bar-row">
                                <div class="bar-label">
                                    <strong>{{ $payment['label'] }}</strong>
                                    · ${{ number_format($payment['amount'], 2) }}
                                    · {{ $payment['count'] }} ticket(s)
                                    · {{ number_format($payment['percentage'], 1) }}%
                                </div>
                                <div class="bar-track">
                                    <div class="bar-fill
                                        {{ $payment['key'] === 'efectivo' ? 'bar-fill-green' : '' }}
                                        {{ $payment['key'] === 'tarjeta' ? 'bar-fill-blue' : '' }}
                                        {{ $payment['key'] === 'puntos' ? 'bar-fill-purple' : '' }}"
                                        style="width: {{ $payment['percentage'] }}%;">
                                    </div>
                                </div>
                            </div>
                        @endforeach
                    </div>
                </div>
            </td>
        </tr>
    </table>

    <table class="data-table detail-table">
        <thead>
            @include('reports.partials.pdf-table-heading', ['title' => 'Productos más vendidos', 'columns' => 4])
            <tr>
                <th>Producto</th>
                <th class="text-center">Unidades</th>
                <th class="text-right">Ingreso</th>
                <th class="text-right">Part.</th>
            </tr>
        </thead>

        <tbody>
            @forelse($topProducts as $product)
                <tr>
                    <td>{{ $product->name }}</td>
                    <td class="text-center">{{ $product->total_sold }}</td>
                    <td class="text-right">${{ number_format($product->total_revenue, 2) }}</td>
                    <td class="text-right">{{ number_format($product->percentage, 1) }}%</td>
                </tr>
            @empty
                <tr>
                    <td colspan="4" class="text-center small-muted">Sin productos vendidos.</td>
                </tr>
            @endforelse
        </tbody>
    </table>

    <table class="data-table detail-table">
        <thead>
            @include('reports.partials.pdf-table-heading', ['title' => 'Gastos por categoría', 'columns' => 4])
            <tr>
                <th>Categoría</th>
                <th class="text-center">Gastos</th>
                <th class="text-right">Monto</th>
                <th class="text-right">Part.</th>
            </tr>
        </thead>

        <tbody>
            @forelse($expensesByCategory as $expenseCategory)
                <tr>
                    <td>{{ $expenseCategory['category'] }}</td>
                    <td class="text-center">{{ $expenseCategory['count'] }}</td>
                    <td class="text-right">${{ number_format($expenseCategory['amount'], 2) }}</td>
                    <td class="text-right">{{ number_format($expenseCategory['percentage'], 1) }}%</td>
                </tr>
            @empty
                <tr>
                    <td colspan="4" class="text-center small-muted">Sin gastos activos.</td>
                </tr>
            @endforelse
        </tbody>
    </table>

    <table class="data-table detail-table">
        <thead>
            @include('reports.partials.pdf-table-heading', ['title' => 'Detalle de tickets', 'columns' => 7])
            <tr>
                <th>Ticket</th>
                <th>Fecha</th>
                <th>Cajero</th>
                <th>Cliente</th>
                <th>Método</th>
                <th>Estado</th>
                <th class="text-right">Total</th>
            </tr>
        </thead>

        <tbody>
            @forelse($orders as $order)
                <tr>
                    <td>#{{ str_pad($order->id, 5, '0', STR_PAD_LEFT) }}</td>
                    <td>{{ $order->created_at->format('d/m/Y h:i A') }}</td>
                    <td>{{ $order->user->name ?? 'Caja' }}</td>
                    <td>{{ $order->customer->name ?? 'Público general' }}</td>
                    <td>{{ strtoupper($order->payment_method) }}</td>
                    <td>
                        @if($order->status === 'completado')
                            <span class="badge badge-green">Completado</span>
                        @else
                            <span class="badge badge-red">Cancelado</span>
                        @endif
                    </td>
                    <td class="text-right">
                        ${{ number_format($order->total, 2) }}
                        @if($order->discount_percent)
                            <br><small>Subtotal ${{ number_format($order->subtotalBeforeDiscount(), 2) }}
                            · Descuento {{ $order->discount_percent }}% (−${{ number_format($order->discount_amount, 2) }})</small>
                        @endif
                    </td>
                </tr>
            @empty
                <tr>
                    <td colspan="7" class="text-center small-muted">No se encontraron tickets.</td>
                </tr>
            @endforelse
        </tbody>
    </table>

    <table class="data-table detail-table">
        <thead>
            @include('reports.partials.pdf-table-heading', ['title' => 'Cancelaciones', 'columns' => 7])
            <tr>
                <th>Ticket</th>
                <th>Fecha</th>
                <th>Cajero</th>
                <th>Canceló</th>
                <th>Acción</th>
                <th>Motivo</th>
                <th class="text-right">Monto</th>
            </tr>
        </thead>

        <tbody>
            @forelse($cancelledOrders as $order)
                <tr>
                    <td>#{{ str_pad($order->id, 5, '0', STR_PAD_LEFT) }}</td>
                    <td>{{ $order->created_at->format('d/m/Y h:i A') }}</td>
                    <td>{{ $order->user->name ?? 'Caja' }}</td>
                    <td>{{ $order->canceller->name ?? 'No registrado' }}</td>
                    <td>{{ $order->cancellation_action ?? 'Sin acción' }}</td>
                    <td>{{ $order->cancellation_reason ?? 'Sin motivo' }}</td>
                    <td class="text-right">${{ number_format($order->total, 2) }}</td>
                </tr>
            @empty
                <tr>
                    <td colspan="7" class="text-center small-muted">No hubo cancelaciones.</td>
                </tr>
            @endforelse
        </tbody>
    </table>

    <table class="data-table detail-table">
        <thead>
            @include('reports.partials.pdf-table-heading', ['title' => 'Gastos del periodo', 'columns' => 6])
            <tr>
                <th>Fecha</th>
                <th>Registró</th>
                <th>Categoría</th>
                <th>Descripción</th>
                <th>Estado</th>
                <th class="text-right">Monto</th>
            </tr>
        </thead>

        <tbody>
            @forelse($expenses as $expense)
                <tr>
                    <td>{{ $expense->created_at->format('d/m/Y h:i A') }}</td>
                    <td>{{ $expense->user->name ?? 'Usuario' }}</td>
                    <td>{{ $expense->category ?? 'Sin categoría' }}</td>
                    <td>{{ $expense->description }}</td>
                    <td>{{ strtoupper($expense->status) }}</td>
                    <td class="text-right">${{ number_format($expense->amount, 2) }}</td>
                </tr>
            @empty
                <tr>
                    <td colspan="6" class="text-center small-muted">No hubo gastos en este periodo.</td>
                </tr>
            @endforelse
        </tbody>
    </table>

    <table class="pdf-table">
        <thead>
            @include('reports.partials.pdf-table-heading', ['title' => 'Detalle de ventas por intervalo', 'columns' => 3])
            <tr>
                <th scope="col">Intervalo</th>
                <th scope="col" class="number">Ventas operadas</th>
                <th scope="col" class="number">Tickets</th>
            </tr>
        </thead>
        <tbody>
            @foreach($salesByPeriod as $row)
                <tr>
                    <td>{{ $row['label'] }}</td>
                    <td class="number">{{ \App\Support\ExecutiveReport::format($row['sales'], 'money') }}</td>
                    <td class="number">{{ $row['orders'] }}</td>
                </tr>
            @endforeach
        </tbody>
    </table>


</div>

</body>
</html>
