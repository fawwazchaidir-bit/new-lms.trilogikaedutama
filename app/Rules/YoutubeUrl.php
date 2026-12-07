<?php

namespace App\Rules;

use App\Support\YouTube;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

/**
 * Paket C7: tautan video harus URL video YouTube (watch, youtu.be, embed, shorts, live).
 */
class YoutubeUrl implements ValidationRule
{
    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (YouTube::id(is_string($value) ? $value : null) === null) {
            $fail('Gunakan tautan video YouTube (watch, youtu.be, atau embed).');
        }
    }
}
