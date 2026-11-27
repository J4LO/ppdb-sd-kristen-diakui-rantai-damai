<?php

namespace App\Rules;

use App\Services\TurnstileService;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

class TurnstileRule implements ValidationRule
{
    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        $ok = app(TurnstileService::class)->verify(
            is_string($value) ? $value : null,
            request()->ip()
        );

        if (!$ok) {
            $fail('Verifikasi keamanan gagal, silakan coba lagi.');
        }
    }
}
