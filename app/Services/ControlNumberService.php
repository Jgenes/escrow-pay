<?php

namespace App\Services;

use App\Models\User;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use RuntimeException;

class ControlNumberService
{
    public function generateFor(User $user): string
    {
        for ($attempt = 0; $attempt < 10; $attempt++) {
            $candidate = (string) random_int(100_000_000_000, 999_999_999_999);

            try {
                $controlNumber = DB::transaction(function () use ($user, $candidate): ?string {
                    $account = User::query()
                        ->lockForUpdate()
                        ->findOrFail($user->getKey());

                    if ($account->control_number !== null) {
                        return $account->control_number;
                    }

                    if (User::query()->where('control_number', $candidate)->exists()) {
                        return null;
                    }

                    $account->control_number = $candidate;
                    $account->save();

                    return $candidate;
                }, attempts: 3);
            } catch (UniqueConstraintViolationException $exception) {
                if (! User::query()->where('control_number', $candidate)->exists()) {
                    throw $exception;
                }

                continue;
            }

            if ($controlNumber !== null) {
                return $controlNumber;
            }
        }

        throw new RuntimeException('Unable to allocate a unique control number after several attempts.');
    }
}
