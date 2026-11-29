@extends('layouts.admin')
@section('title', 'Reportes ejecutivos · Ignoto Café')

@section('content')
<div class="report-executive">
    <header class="report-head">
        <div>
            <h1>Reportes ejecutivos</h1>
            <p>Consulta indicadores por periodo y descarga los resultados en PDF o Excel.</p>
        </div>
    </header>

    @php
        $reports = [
            'sales' => ['ventas', 'Ventas', 'Ingresos, métodos de pago, tickets y utilidad estimada.'],
            'cash' => ['caja', 'Caja', 'Efectivo esperado y contado, salidas y conciliación.'],
            ...\App\Services\ExecutiveOperations::ROUTES,
        ];
    @endphp
    <div class="grid grid-cols-1 gap-4 md:grid-cols-2 xl:grid-cols-3" aria-label="Reportes disponibles">
        @foreach($reports as $section => [, $title, $description])
            <a href="{{ route('reports.'.$section) }}" class="report-menu-card">
                <h2>{{ $title }}</h2>
                <p class="report-note">{{ $description }}</p>
                <span class="report-action-label">Abrir reporte <span aria-hidden="true">→</span></span>
            </a>
        @endforeach
    </div>
</div>
@endsection
