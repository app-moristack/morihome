<?php

namespace App\Actions\Providers;

use App\Models\Provider;
use App\Rules\UniqueAccountContact;
use App\Support\PhoneNumber;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

class UpdateProviderProfile
{
    public function __construct(private readonly SyncProviderServiceCategories $syncServiceCategories) {}

    public function handle(Provider $provider, array $input): Provider
    {
        $update = fn () => DB::transaction(function () use ($provider, $input): Provider {
            (new UniqueAccountContact($provider->user_id))->ensureAvailable($input);
            $provider->update($this->normalizePhones($input));

            if (array_key_exists('service_categories', $input)) {
                $this->syncServiceCategories->handle($provider, $input['service_categories']);
            }

            return $provider->refresh();
        });

        return array_intersect_key($input, array_flip(['email', 'phone', 'whatsapp_phone'])) === []
            ? $update()
            : Cache::lock('account-contact-write', 30)->block(5, $update);
    }

    private function normalizePhones(array $input): array
    {
        foreach (['phone', 'whatsapp_phone'] as $field) {
            if (array_key_exists($field, $input)) {
                $input[$field] = PhoneNumber::tryParse($input[$field])?->e164;
            }
        }

        return array_filter($input, fn (string $key) => $key !== 'service_categories', ARRAY_FILTER_USE_KEY);
    }
}
