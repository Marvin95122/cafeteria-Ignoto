<button {{ $attributes->merge(['type' => 'submit'])->class('inline-flex items-center justify-center rounded-lg bg-amber-800 px-4 py-2 text-sm font-bold text-white hover:bg-amber-900 focus-visible:outline focus-visible:outline-2 focus-visible:outline-amber-700 disabled:opacity-50') }}>
    {{ $slot }}
</button>
