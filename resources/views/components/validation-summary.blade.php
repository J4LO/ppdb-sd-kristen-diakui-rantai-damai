@props([
    'title' => 'Mohon periksa kembali input Anda:',
    'bag' => 'default',
])

@php
    $errorBag = $errors->getBag($bag);
@endphp

@if ($errorBag->any())
<div id="form-error-summary" class="bg-red-50 border border-red-200 text-red-800 px-6 py-4 rounded-2xl mb-4" role="alert">
    <h4 class="text-sm font-bold text-red-800 mb-1">{{ $title }}</h4>
    <ul class="list-disc pl-5 text-xs text-red-700 space-y-1">
        @foreach ($errorBag->all() as $error)
            <li>{{ $error }}</li>
        @endforeach
    </ul>
</div>
<script>
    document.addEventListener('DOMContentLoaded', function () {
        document.getElementById('form-error-summary')?.scrollIntoView({ behavior: 'smooth', block: 'center' });
    });
</script>
@endif
