<button {{ $attributes->merge(['type' => 'button'])->class('inline-flex items-center justify-center rounded-lg border border-stone-300 bg-white px-4 py-2 text-sm font-semibold text-stone-700 hover:bg-stone-50 focus-visible:outline focus-visible:outline-2 focus-visible:outline-amber-700') }}>
    {{ $slot }}
</button>
