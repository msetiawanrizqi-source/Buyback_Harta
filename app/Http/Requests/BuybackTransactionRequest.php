<?php

namespace App\Http\Requests;

use App\Models\BuybackTransaction;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Arr;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class BuybackTransactionRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        $items = $this->input('items');

        if (! is_array($items)) {
            return;
        }

        $this->merge([
            'items' => array_map(
                fn (mixed $item): mixed => is_array($item) ? Arr::except($item, 'purity_snapshot') : $item,
                $items,
            ),
        ]);
    }

    public function rules(): array
    {
        $transactionNumber = Rule::unique('buyback_transactions', 'transaction_number');
        $transaction = $this->route('buyback_transaction');

        if ($transaction instanceof BuybackTransaction) {
            $transactionNumber->ignore($transaction);
        }

        return [
            'transaction_number' => ['nullable', 'string', 'max:50', $transactionNumber],
            'channel_id' => ['required', 'integer', 'exists:channels,channel_id'],
            'created_by' => ['required', 'integer', 'exists:users,user_id'],
            'received_date' => ['required', 'date'],
            'letter_number' => ['required', 'string', 'max:100'],
            'expected_item_count' => ['required', 'integer', 'min:1'],
            'transaction_status' => ['sometimes', 'string', 'max:30'],
            'items' => ['required', 'array', 'min:1'],
            'items.*' => [
                'required',
                'array:gold_product_id,gold_type_id,identification_method,identification_code,production_code_snapshot,ema_code_snapshot,weight_snapshot,authenticity_snapshot,item_status',
            ],
            'items.*.gold_product_id' => ['nullable', 'integer', 'exists:gold_products,gold_product_id'],
            'items.*.gold_type_id' => ['required', 'integer', 'exists:gold_types,gold_type_id'],
            'items.*.identification_method' => ['required', 'string', 'max:30'],
            'items.*.identification_code' => ['required', 'string', 'max:191'],
            'items.*.production_code_snapshot' => ['nullable', 'string', 'max:100'],
            'items.*.ema_code_snapshot' => ['nullable', 'string', 'max:100'],
            'items.*.weight_snapshot' => ['nullable', 'numeric', 'decimal:0,3', 'max:999999999.999'],
            'items.*.authenticity_snapshot' => ['nullable', 'string', 'max:30'],
            'items.*.item_status' => ['sometimes', 'string', 'max:30'],
        ];
    }

    /**
     * @return array<int, \Closure(Validator): void>
     */
    public function after(): array
    {
        return [
            function (Validator $validator): void {
                $items = $this->input('items');
                $expectedItemCount = $this->input('expected_item_count');

                if (
                    is_array($items)
                    && is_numeric($expectedItemCount)
                    && (int) $expectedItemCount !== count($items)
                ) {
                    $validator->errors()->add(
                        'expected_item_count',
                        'The expected item count must match the number of items.'
                    );
                }
            },
        ];
    }
}
