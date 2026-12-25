<details class="report-panel" @if($errors->any()) open @endif>
    <summary>Filtros y fechas</summary>
    <form method="GET" action="{{ route('reports.'.$routeSection) }}" class="report-filter-form">
        <label>Periodo
            <select name="period">
                @foreach(['hoy' => 'Hoy', 'semana' => 'Semana', 'mes' => 'Mes', 'bimestre' => 'Bimestre', 'trimestre' => 'Trimestre', 'semestre' => 'Semestre', 'anio' => 'Año', 'personalizado' => 'Personalizado'] as $code => $name)
                    <option value="{{ $code }}" @selected(old('period', $period) === $code)>{{ $name }}</option>
                @endforeach
            </select>
        </label>
        <label>Desde <input type="date" name="from" value="{{ old('from', $from) }}"></label>
        <label>Hasta <input type="date" name="to" value="{{ old('to', $to) }}"></label>
        @isset($groupBy)
            <label>Agrupar por
                <select name="group_by">
                    @foreach(['dia' => 'Día', 'semana' => 'Semana', 'mes' => 'Mes', 'bimestre' => 'Bimestre', 'trimestre' => 'Trimestre', 'semestre' => 'Semestre', 'anio' => 'Año'] as $code => $name)
                        <option value="{{ $code }}" @selected($groupBy === $code)>{{ $name }}</option>
                    @endforeach
                </select>
            </label>
        @endisset
        @if($routeSection === 'sales')
            <label>Medio de pago
                <select name="payment_method">
                    @foreach(['todos' => 'Todos', 'efectivo' => 'Efectivo', 'tarjeta' => 'Tarjeta', 'puntos' => 'Puntos VIP'] as $code => $name)
                        <option value="{{ $code }}" @selected($paymentFilter === $code)>{{ $name }}</option>
                    @endforeach
                </select>
            </label>
        @endif
        @isset($statusFilter)
            <label>Estado {{ $routeSection === 'sales' ? 'del ticket' : 'del corte' }}
                <select name="status">
                    @foreach(($routeSection === 'sales' ? ['todos' => 'Todos', 'completado' => 'Completado', 'cancelado' => 'Cancelado'] : ['todas' => 'Todos', 'abierta' => 'Abierto', 'cerrada' => 'Cerrado']) as $code => $name)
                        <option value="{{ $code }}" @selected($statusFilter === $code)>{{ $name }}</option>
                    @endforeach
                </select>
            </label>
            <label>{{ $routeSection === 'sales' ? 'Buscar en tickets' : 'Buscar en cortes' }}
                <input name="search" value="{{ $search }}" placeholder="{{ $routeSection === 'sales' ? 'Ticket, cliente o cajero' : 'Número, usuario o notas' }}">
            </label>
        @endisset
        @if(isset($filterSummary['Detalle']))
            <input type="hidden" name="detail" value="{{ request('detail') }}">
        @endif
        <button class="report-action primary" type="submit">Aplicar filtros</button>
    </form>
    <p class="report-note mt-2">Selecciona Personalizado para consultar las fechas indicadas.
        @if($routeSection === 'sales')
            El estado y la búsqueda filtran la tabla de tickets. La comparación y los KPI de venta usan fecha y medio de pago.
        @endif
    </p>
</details>
