<?php

declare(strict_types=1);

namespace App\Http\Requests\Escrow;

use App\Enums\TransactionStatus;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class FilterTransactionsRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, list<ValidationRule|string|array<mixed>>>
     */
    public function rules(): array
    {
        $amountMaxRules = ['nullable', 'numeric', 'min:0'];

        if ($this->filled('amount_min')) {
            $amountMaxRules[] = 'gte:amount_min';
        }

        return [
            'search' => ['nullable', 'string', 'max:100'],
            'status' => ['nullable', Rule::in(TransactionStatus::values())],
            'industry' => ['nullable', 'string', 'max:64'],
            'currency' => ['nullable', Rule::in(array_keys((array) config('escrow.currencies')))],
            'created_from' => ['nullable', 'date'],
            'created_to' => ['nullable', 'date', 'after_or_equal:created_from'],
            'amount_min' => ['nullable', 'numeric', 'min:0'],
            'amount_max' => $amountMaxRules,
            'sort' => ['nullable', Rule::in(['created_at', 'amount', 'status', 'funded_at'])],
            'direction' => ['nullable', Rule::in(['asc', 'desc'])],
        ];
    }
}
