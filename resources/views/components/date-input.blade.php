@props([
    'name',
    'id' => null,
    'value' => '',
    'mode' => 'date',
    'placeholder' => null,
    'min' => null,
    'max' => null,
    'required' => false,
    'disabled' => false,
    'readonly' => false,
    'hiddenModel' => null,
    'wrapperClass' => '',
])

@php
    $inputId = $id ?? $name;
    $isDateTime = ($mode === 'datetime');
    $resolvedPlaceholder = $placeholder ?? ($isDateTime ? 'dd/mm/yyyy HH:mm' : 'dd/mm/yyyy');
    $maxLen = $isDateTime ? 16 : 10;

    $rawStr = is_string($value) ? trim($value) : $value;
    if ($isDateTime) {
        if ($value instanceof \DateTimeInterface) {
            $isoValue = \Carbon\Carbon::instance($value)->setTimezone(school_timezone())->format('Y-m-d\TH:i');
            $displayValue = \Carbon\Carbon::instance($value)->setTimezone(school_timezone())->format('d/m/Y H:i');
        } elseif (!empty($rawStr)) {
            $parsedUtc = parseDateTime($rawStr);
            if ($parsedUtc !== null) {
                $localDt = to_school_time($parsedUtc);
                $isoValue = preg_match('/^\d{4}-\d{2}-\d{2}[T\s]\d{2}:\d{2}/', (string) $rawStr)
                    ? str_replace(' ', 'T', substr((string) $rawStr, 0, 16))
                    : ($localDt ? $localDt->format('Y-m-d\TH:i') : '');
                $displayValue = preg_match('/^\d{4}-\d{2}-\d{2}[T\s]\d{2}:\d{2}/', (string) $rawStr)
                    ? \Carbon\Carbon::createFromFormat('Y-m-d\TH:i', $isoValue)->format('d/m/Y H:i')
                    : ($localDt ? $localDt->format('d/m/Y H:i') : '');
            } else {
                $isoValue = '';
                $displayValue = (string) $rawStr;
            }
        } else {
            $isoValue = '';
            $displayValue = '';
        }
    } else {
        if (!empty($rawStr) || $rawStr === '0') {
            $parsedIso = parseDate($rawStr);
            if ($parsedIso !== null) {
                $isoValue = $parsedIso;
                $displayValue = formatDate($parsedIso, '');
            } else {
                $isoValue = '';
                $displayValue = (string) $rawStr;
            }
        } else {
            $isoValue = '';
            $displayValue = '';
        }
    }

    $minIso = $min ? parseDate($min) : null;
    $maxIso = $max ? parseDate($max) : null;
@endphp

<div class="relative {{ $wrapperClass ?: 'w-full' }}"
     data-date-wrapper
     data-date-mode="{{ $mode }}"
     @if($minIso) data-date-min="{{ $minIso }}" @endif
     @if($maxIso) data-date-max="{{ $maxIso }}" @endif
     @if($hiddenModel) x-effect="window.__syncDateWrapperFromModel && window.__syncDateWrapperFromModel($el, {{ $hiddenModel }})" @endif>
    <input
        type="text"
        inputmode="numeric"
        autocomplete="off"
        maxlength="{{ $maxLen }}"
        id="{{ $inputId }}"
        value="{{ $displayValue }}"
        placeholder="{{ $resolvedPlaceholder }}"
        data-date-display
        @if($required) required @endif
        @if($disabled) disabled @endif
        @if($readonly) readonly @endif
        {{ $attributes->merge(['class' => 'w-full bg-white border border-slate-300 rounded-xl px-4 py-2.5 text-slate-900 focus:outline-none transition-all']) }}
        style="padding-right: 2.5rem;"
    >

    <input
        type="hidden"
        name="{{ $name }}"
        value="{{ $isoValue }}"
        data-date-hidden
        @if($hiddenModel) x-model="{{ $hiddenModel }}" @endif
        @if($disabled) disabled @endif
    >

    @if(!$disabled && !$readonly)
        <button
            type="button"
            data-date-trigger
            title="Pilih dari kalender"
            aria-label="Pilih tanggal dari kalender"
            style="position: absolute; right: 0.55rem; top: 50%; transform: translateY(-50%); background: transparent; border: 0; padding: 0.35rem; color: #64748b; cursor: pointer; line-height: 1; display: inline-flex; align-items: center; justify-content: center; border-radius: 0.5rem;"
            class="hover:text-slate-800 focus:outline-none">
            <i class="far fa-calendar-alt" aria-hidden="true"></i>
        </button>

        <input
            type="{{ $isDateTime ? 'datetime-local' : 'date' }}"
            value="{{ $isoValue }}"
            @if($minIso) min="{{ $isDateTime ? ($minIso . 'T00:00') : $minIso }}" @endif
            @if($maxIso) max="{{ $isDateTime ? ($maxIso . 'T23:59') : $maxIso }}" @endif
            tabindex="-1"
            aria-hidden="true"
            data-date-native
            style="position: absolute; right: 0; top: 0; width: 2.25rem; height: 100%; opacity: 0; pointer-events: none;"
        >
    @endif
</div>

@once
    @push('scripts')
    <script>
        (function () {
            if (window.__dateInputComponentReady) return;
            window.__dateInputComponentReady = true;

            const pad2 = (n) => String(n).padStart(2, '0');

            function maskDateDigits(raw, isDateTime) {
                const digits = String(raw || '').replace(/\D/g, '').slice(0, isDateTime ? 12 : 8);
                let out = '';
                for (let i = 0; i < digits.length; i++) {
                    if (i === 2 || i === 4) out += '/';
                    if (isDateTime && i === 8) out += ' ';
                    if (isDateTime && i === 10) out += ':';
                    out += digits[i];
                }
                return out;
            }

            function parseDisplayToIso(displayVal, isDateTime) {
                const str = String(displayVal || '').trim();
                if (!str) return { empty: true, valid: true, iso: '' };

                if (isDateTime) {
                    const m = str.match(/^(\d{2})\/(\d{2})\/(\d{4})\s+(\d{2}):(\d{2})$/);
                    if (!m) return { empty: false, valid: false, iso: '', reason: 'Format tanggal & jam harus dd/mm/yyyy HH:mm.' };
                    const iso = window.DateUtils ? window.DateUtils.parseDateTime(str) : '';
                    if (!iso) return { empty: false, valid: false, iso: '', reason: 'Tanggal atau jam kalender tidak valid.' };
                    return { empty: false, valid: true, iso };
                }

                // Izinkan paste ISO yyyy-mm-dd secara langsung
                if (/^\d{4}-\d{2}-\d{2}$/.test(str)) {
                    const iso = window.DateUtils ? window.DateUtils.parseDate(str) : str;
                    if (!iso) return { empty: false, valid: false, iso: '', reason: 'Tanggal tidak valid.' };
                    return { empty: false, valid: true, iso };
                }

                const m = str.match(/^(\d{2})\/(\d{2})\/(\d{4})$/);
                if (!m) {
                    return { empty: false, valid: false, iso: '', reason: 'Format tanggal harus dd/mm/yyyy (contoh: 05/03/2008).' };
                }
                const iso = window.DateUtils ? window.DateUtils.parseDate(str) : '';
                if (!iso) {
                    return { empty: false, valid: false, iso: '', reason: 'Tanggal tidak valid secara kalender.' };
                }
                return { empty: false, valid: true, iso };
            }

            function checkBounds(wrapper, iso, isDateTime) {
                if (!iso) return '';
                const datePart = iso.slice(0, 10);
                const minIso = wrapper.dataset.dateMin || '';
                const maxIso = wrapper.dataset.dateMax || '';
                const fmtMin = window.DateUtils ? window.DateUtils.formatDate(minIso, minIso) : minIso;
                const fmtMax = window.DateUtils ? window.DateUtils.formatDate(maxIso, maxIso) : maxIso;

                if (minIso && datePart < minIso) {
                    return 'Tanggal tidak boleh sebelum ' + fmtMin + '.';
                }
                if (maxIso && datePart > maxIso) {
                    return 'Tanggal tidak boleh lebih dari ' + fmtMax + '.';
                }
                return '';
            }

            function syncWrapperFromInput(wrapper, enforceValidity) {
                const isDateTime = wrapper.dataset.dateMode === 'datetime';
                const displayEl = wrapper.querySelector('[data-date-display]');
                const hiddenEl = wrapper.querySelector('[data-date-hidden]');
                const nativeEl = wrapper.querySelector('[data-date-native]');
                if (!displayEl || !hiddenEl) return true;

                const parsed = parseDisplayToIso(displayEl.value, isDateTime);

                if (parsed.empty) {
                    hiddenEl.value = '';
                    if (nativeEl) nativeEl.value = '';
                    displayEl.setCustomValidity('');
                    hiddenEl.dispatchEvent(new Event('input', { bubbles: true }));
                    hiddenEl.dispatchEvent(new Event('change', { bubbles: true }));
                    return true;
                }

                if (!parsed.valid) {
                    hiddenEl.value = displayEl.value.trim();
                    if (enforceValidity) {
                        displayEl.setCustomValidity(parsed.reason);
                    } else {
                        displayEl.setCustomValidity('');
                    }
                    hiddenEl.dispatchEvent(new Event('input', { bubbles: true }));
                    return false;
                }

                const boundErr = checkBounds(wrapper, parsed.iso, isDateTime);
                if (boundErr) {
                    hiddenEl.value = parsed.iso;
                    if (nativeEl) nativeEl.value = parsed.iso;
                    if (enforceValidity) {
                        displayEl.setCustomValidity(boundErr);
                    } else {
                        displayEl.setCustomValidity('');
                    }
                    hiddenEl.dispatchEvent(new Event('input', { bubbles: true }));
                    hiddenEl.dispatchEvent(new Event('change', { bubbles: true }));
                    return false;
                }

                hiddenEl.value = parsed.iso;
                if (nativeEl) nativeEl.value = parsed.iso;
                displayEl.setCustomValidity('');
                hiddenEl.dispatchEvent(new Event('input', { bubbles: true }));
                hiddenEl.dispatchEvent(new Event('change', { bubbles: true }));
                return true;
            }

            window.__syncDateWrapperFromModel = function (wrapper, modelIso) {
                if (!wrapper) return;
                const isDateTime = wrapper.dataset.dateMode === 'datetime';
                const displayEl = wrapper.querySelector('[data-date-display]');
                const hiddenEl = wrapper.querySelector('[data-date-hidden]');
                const nativeEl = wrapper.querySelector('[data-date-native]');
                if (!displayEl || !hiddenEl) return;

                const nextIso = String(modelIso || '').trim();
                if (!nextIso) {
                    if (hiddenEl.value !== '') hiddenEl.value = '';
                    if (displayEl.value !== '' && document.activeElement !== displayEl) displayEl.value = '';
                    if (nativeEl) nativeEl.value = '';
                    return;
                }

                const formatted = isDateTime
                    ? (window.DateUtils ? window.DateUtils.formatDateTime(nextIso, '') : nextIso)
                    : (window.DateUtils ? window.DateUtils.formatDate(nextIso, '') : nextIso);

                if (formatted && displayEl.value !== formatted && document.activeElement !== displayEl) {
                    displayEl.value = formatted;
                    hiddenEl.value = nextIso;
                    if (nativeEl) nativeEl.value = nextIso;
                    displayEl.setCustomValidity('');
                }
            };

            document.addEventListener('input', function (e) {
                const displayEl = e.target && e.target.closest ? e.target.closest('[data-date-display]') : null;
                if (!displayEl) return;
                const wrapper = displayEl.closest('[data-date-wrapper]');
                if (!wrapper) return;
                const isDateTime = wrapper.dataset.dateMode === 'datetime';

                const rawVal = displayEl.value || '';
                if (/^\d{4}-\d{2}-\d{2}$/.test(rawVal.trim()) && !isDateTime && window.DateUtils) {
                    const fmt = window.DateUtils.formatDate(rawVal.trim(), '');
                    if (fmt) {
                        displayEl.value = fmt;
                        syncWrapperFromInput(wrapper, false);
                        return;
                    }
                }

                const caret = typeof displayEl.selectionStart === 'number' ? displayEl.selectionStart : rawVal.length;
                const digitsBeforeCaret = rawVal.slice(0, caret).replace(/\D/g, '').length;
                const masked = maskDateDigits(rawVal, isDateTime);
                displayEl.value = masked;

                if (typeof displayEl.setSelectionRange === 'function') {
                    let seen = 0;
                    let nextPos = 0;
                    for (let i = 0; i < masked.length; i++) {
                        if (seen >= digitsBeforeCaret) break;
                        if (/\d/.test(masked[i])) seen++;
                        nextPos = i + 1;
                    }
                    displayEl.setSelectionRange(nextPos, nextPos);
                }

                syncWrapperFromInput(wrapper, false);
            });

            document.addEventListener('blur', function (e) {
                const displayEl = e.target && e.target.closest ? e.target.closest('[data-date-display]') : null;
                if (!displayEl) return;
                const wrapper = displayEl.closest('[data-date-wrapper]');
                if (wrapper) {
                    syncWrapperFromInput(wrapper, true);
                }
            }, true);

            document.addEventListener('click', function (e) {
                const btn = e.target && e.target.closest ? e.target.closest('[data-date-trigger]') : null;
                if (!btn) return;
                const wrapper = btn.closest('[data-date-wrapper]');
                if (!wrapper) return;
                const nativeEl = wrapper.querySelector('[data-date-native]');
                const hiddenEl = wrapper.querySelector('[data-date-hidden]');
                if (!nativeEl) return;
                if (hiddenEl && /^\d{4}-\d{2}-\d{2}/.test(hiddenEl.value || '')) {
                    nativeEl.value = hiddenEl.value;
                }
                if (typeof nativeEl.showPicker === 'function') {
                    try {
                        nativeEl.showPicker();
                        return;
                    } catch (_) {}
                }
                nativeEl.focus();
                nativeEl.click();
            });

            document.addEventListener('change', function (e) {
                const nativeEl = e.target && e.target.closest ? e.target.closest('[data-date-native]') : null;
                if (!nativeEl) return;
                const wrapper = nativeEl.closest('[data-date-wrapper]');
                if (!wrapper) return;
                const isDateTime = wrapper.dataset.dateMode === 'datetime';
                const displayEl = wrapper.querySelector('[data-date-display]');
                const hiddenEl = wrapper.querySelector('[data-date-hidden]');
                if (!displayEl || !hiddenEl) return;

                const iso = nativeEl.value || '';
                if (!iso) {
                    displayEl.value = '';
                    hiddenEl.value = '';
                } else {
                    const fmt = isDateTime
                        ? (window.DateUtils ? window.DateUtils.formatDateTime(iso, '') : iso)
                        : (window.DateUtils ? window.DateUtils.formatDate(iso, '') : iso);
                    displayEl.value = fmt;
                    hiddenEl.value = iso;
                }
                syncWrapperFromInput(wrapper, true);
            });

            document.addEventListener('submit', function (e) {
                const form = e.target;
                if (!form || !form.querySelectorAll) return;
                const wrappers = form.querySelectorAll('[data-date-wrapper]');
                let firstInvalid = null;
                wrappers.forEach(function (wrapper) {
                    const displayEl = wrapper.querySelector('[data-date-display]');
                    if (!displayEl || displayEl.disabled) return;
                    const ok = syncWrapperFromInput(wrapper, true);
                    if (!ok && !firstInvalid) {
                        firstInvalid = displayEl;
                    }
                });
                if (firstInvalid) {
                    e.preventDefault();
                    firstInvalid.reportValidity();
                    firstInvalid.focus();
                }
            });
        })();
    </script>
    @endpush
@endonce
