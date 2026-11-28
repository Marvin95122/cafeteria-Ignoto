@extends('layouts.admin')

@section('content')
<div class="mx-auto w-full max-w-5xl space-y-4">
    <div class="flex flex-wrap items-center justify-between gap-3">
        <h1 class="font-serif text-2xl font-bold text-amber-900 sm:text-3xl">Historial de puntos VIP</h1>
        <a href="{{ route('vip.index') }}" class="rounded-xl border border-stone-200 bg-white px-4 py-3 text-sm font-bold text-stone-700">Volver a Clientes VIP</a>
    </div>
    <div class="space-y-1 rounded-xl border border-stone-200 bg-white p-4 text-sm text-stone-700">
        <p class="break-words font-bold">{{ $customer->name }}</p>
        <p>Apertura {{ number_format($customer->points_opening_balance) }} puntos · Saldo actual {{ number_format($customer->points) }} puntos</p>
        @if($customer->points_opening_at)
            <p>Fecha de apertura {{ $customer->points_opening_at->format('d/m/Y H:i') }}</p>
        @endif
        @if($customer->points_ledger_head === null)
            <p class="font-bold text-amber-900">El historial requiere revisión antes de aplicar movimientos.</p>
        @endif
    </div>
    @forelse($movements as $movement)
        <article class="space-y-1 rounded-xl border border-stone-200 bg-white p-4 text-sm text-stone-700 break-words">
            <p class="font-bold">{{ $movement->points > 0 ? '+' : '' }}{{ $movement->points }} · {{ ucfirst(str_replace('_', ' ', $movement->type)) }}</p>
            <p>{{ $movement->user->name }} · {{ $movement->created_at?->format('d/m/Y H:i') ?? 'Fecha sin registro' }} @if($movement->order_id) · Ticket #{{ $movement->order_id }} @endif</p>
            <p>{{ $movement->reason }}</p>
            @if($movement->legacy)
                <p class="font-semibold text-amber-900">Movimiento anterior a la apertura de la bitácora.</p>
            @elseif($movement->balance_before === null || $movement->balance_after === null)
                <p class="font-semibold text-amber-900">Movimiento incompleto. Requiere revisión.</p>
            @else
                <p>{{ $movement->balance_before }} → {{ $movement->balance_after }} puntos</p>
            @endif
        </article>
    @empty
        <p class="rounded-xl border border-stone-200 bg-white p-4 text-sm text-stone-700">No hay movimientos registrados.</p>
    @endforelse
    {{ $movements->links() }}
</div>
@endsection
