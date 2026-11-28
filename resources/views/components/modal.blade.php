@props(['name', 'show' => false, 'maxWidth' => '2xl', 'focusable' => false])

@php
    $size = match ($maxWidth) {
        'sm' => 'max-w-sm',
        'md' => 'max-w-md',
        'lg' => 'max-w-lg',
        'xl' => 'max-w-xl',
        default => 'max-w-2xl',
    };
@endphp

<div x-data="{
        open: @js($show),
        previousFocus: null,
        controls() {
            return [...this.$refs.panel.querySelectorAll('button, a[href], input:not([type=hidden]), select, textarea, [tabindex]')]
                .filter(control => !control.disabled && control.tabIndex >= 0 && control.getClientRects().length);
        },
        activate() {
            this.previousFocus = document.activeElement;
            this.open = true;
            this.$nextTick(() => (@js($focusable) ? this.controls()[0] : this.$refs.panel)?.focus());
        },
        close() {
            if (!this.open) return;
            this.open = false;
            this.previousFocus?.focus();
        },
        keepFocus(event) {
            if (!this.open) return;
            const controls = this.controls();
            if (!controls.length) {
                event.preventDefault();
                return;
            }
            const edge = event.shiftKey ? controls[0] : controls.at(-1);
            if (document.activeElement === edge || document.activeElement === this.$refs.panel) {
                event.preventDefault();
                (event.shiftKey ? controls.at(-1) : controls[0]).focus();
            }
        }
     }"
     x-init="if (open) activate()"
     x-on:open-modal.window="if ($event.detail === @js($name)) activate()"
     x-on:close-modal.window="if ($event.detail === @js($name)) close()"
     @close="close()" @keydown.escape.stop="close()" @keydown.tab="keepFocus($event)"
     x-show="open" x-cloak @click.self="close()"
     {{ $attributes->class('fixed inset-0 z-50 flex items-center justify-center overflow-y-auto bg-stone-900/60 p-4') }}>
    <section x-ref="panel" role="dialog" aria-modal="true" aria-label="{{ $name }}" tabindex="-1"
             class="max-h-[90vh] w-full overflow-y-auto rounded-2xl bg-white shadow-xl {{ $size }}">
        {{ $slot }}
    </section>
</div>
