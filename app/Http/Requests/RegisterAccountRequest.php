<?php

namespace App\Http\Requests;

use App\Enums\ProviderType;
use App\Rules\UniqueAccountContact;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class RegisterAccountRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        return true;
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        $uniqueContact = new UniqueAccountContact;
        $mobileFormat = 'regex:/\A5[0-9]{7}\z/';

        return [
            'provider_type' => ['required', Rule::enum(ProviderType::class)],
            'name' => ['required', 'string', 'min:2', 'max:120'],
            'phone' => ['bail', 'required', 'string', $mobileFormat, $uniqueContact],
            'whatsapp_phone' => ['bail', 'nullable', 'string', $mobileFormat, $uniqueContact],
            'email' => ['bail', 'required', 'email:rfc', 'max:180', $uniqueContact],
        ];
    }

    public function messages(): array
    {
        return [
            'phone.regex' => __('validation.registration_mobile'),
            'whatsapp_phone.regex' => __('validation.registration_mobile'),
        ];
    }

    protected function prepareForValidation(): void
    {
        $this->merge(array_filter([
            'email' => is_string($this->input('email')) ? mb_strtolower(trim($this->input('email'))) : null,
        ]));
    }
}
