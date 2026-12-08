<?php

namespace App\Rules;

use App\Models\Provider;
use App\Models\User;
use App\Support\PhoneNumber;
use Closure;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Support\Facades\Validator;

class UniqueAccountContact implements ValidationRule
{
    public function __construct(private readonly ?int $exceptUserId = null) {}

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (! is_string($value)) {
            return;
        }

        $users = User::query()->when($this->exceptUserId !== null, fn ($query) => $query->whereKeyNot($this->exceptUserId));
        $providers = Provider::withTrashed()->when($this->exceptUserId !== null, fn ($query) => $query->where('user_id', '!=', $this->exceptUserId));

        if ($attribute === 'email') {
            $email = mb_strtolower(trim($value));
            $taken = $users->whereRaw('LOWER(email) = ?', [$email])->exists()
                || $providers->whereRaw('LOWER(email) = ?', [$email])->exists();
        } else {
            $phone = PhoneNumber::tryParse($value)?->e164;
            $taken = $phone !== null && ($users->where('phone', $phone)->exists()
                || $providers->where(fn ($query) => $query->where('phone', $phone)->orWhere('whatsapp_phone', $phone))->exists());
        }

        if ($taken) {
            $fail('validation.unique')->translate();
        }
    }

    public function ensureAvailable(array $attributes): void
    {
        Validator::make($attributes, [
            'email' => ['nullable', $this],
            'phone' => ['nullable', $this],
            'whatsapp_phone' => ['nullable', $this],
        ])->validate();
    }
}
