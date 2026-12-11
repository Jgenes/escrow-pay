<?php

namespace App\Services;

class NidaMockService
{
    /**
     * @return array{name: string, date_of_birth: string}|null
     */
    public function findProfile(string $identifier): ?array
    {
        if (! app()->environment(['local', 'testing']) || config('services.nida.driver') !== 'mock') {
            return null;
        }

        $profile = config('services.nida.mock_records.'.strtoupper(trim($identifier)));

        if (! is_array($profile) || ! isset($profile['name'], $profile['date_of_birth'])) {
            return null;
        }

        return [
            'name' => (string) $profile['name'],
            'date_of_birth' => (string) $profile['date_of_birth'],
        ];
    }
}
