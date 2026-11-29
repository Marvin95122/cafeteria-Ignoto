<button {{ $attributes->merge(['type' => 'submit'])->class('inline-flex items-center justify-center rounded-lg bg-red-700 px-4 py-2 text-sm font-bold text-white hover:bg-red-800 focus-visible:outline focus-visible:outline-2 focus-visible:outline-red-700') }}>
    {{ $slot }}
</button>
