@props([
    'name',
    'id' => null,
    'value' => '',
    'placeholder' => '',
])

@php
    $inputId = $id ?? $name;
    $rawString = trim((string) ($value ?? ''));
    $digitsOnly = preg_replace('/\D/', '', $rawString);
    if ($digitsOnly !== '') {
        $trimmedZero = ltrim($digitsOnly, '0');
        $formattedValue = $trimmedZero === '' ? '0' : number_format((int) $trimmedZero, 0, ',', '.');
    } else {
        $formattedValue = '';
    }
@endphp

<input
    type="text"
    inputmode="numeric"
    autocomplete="off"
    name="{{ $name }}"
    id="{{ $inputId }}"
    value="{{ $formattedValue }}"
    placeholder="{{ $placeholder }}"
    data-rupiah-input
    {{ $attributes->merge(['class' => 'w-full bg-white border border-slate-300 rounded-xl px-4 py-2.5 text-slate-900 focus:outline-none transition-all']) }}
>

@once
    @push('scripts')
    <script>
        (function () {
            if (window.__rupiahInputInitialized) return;
            window.__rupiahInputInitialized = true;

            function formatRupiahDigits(rawDigits) {
                if (!rawDigits) return '';
                const normalized = rawDigits.length > 1 ? (rawDigits.replace(/^0+/, '') || '0') : rawDigits;
                return normalized.replace(/\B(?=(\d{3})+(?!\d))/g, '.');
            }

            function handleRupiahInput(el) {
                const rawVal = el.value || '';
                const caret = typeof el.selectionStart === 'number' ? el.selectionStart : rawVal.length;
                const digitsBeforeCaret = rawVal.slice(0, caret).replace(/\D/g, '').length;

                const allDigits = rawVal.replace(/\D/g, '');
                const formatted = formatRupiahDigits(allDigits);
                if (el.value === formatted) return;

                el.value = formatted;

                if (typeof el.setSelectionRange === 'function') {
                    let seenDigits = 0;
                    let nextCaret = 0;
                    for (let i = 0; i < formatted.length; i++) {
                        if (seenDigits >= digitsBeforeCaret) break;
                        if (/\d/.test(formatted[i])) seenDigits++;
                        nextCaret = i + 1;
                    }
                    el.setSelectionRange(nextCaret, nextCaret);
                }
            }

            document.addEventListener('input', function (event) {
                if (event.target && event.target.matches('[data-rupiah-input]')) {
                    handleRupiahInput(event.target);
                }
            });
        })();
    </script>
    @endpush
@endonce
