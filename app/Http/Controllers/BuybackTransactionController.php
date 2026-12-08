<?php

namespace App\Http\Controllers;

use App\Http\Requests\BuybackTransactionRequest;
use App\Models\BuybackTransaction;
use App\Models\Channel;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;

class BuybackTransactionController extends Controller
{
    public function index(): JsonResponse
    {
        $transactions = BuybackTransaction::query()
            ->with($this->transactionRelations())
            ->orderByDesc('received_date')
            ->orderByDesc('transaction_id')
            ->paginate();

        return response()->json($transactions);
    }

    public function create(): JsonResponse
    {
        return response()->json([
            'data' => [
                'form_options' => $this->formOptions(),
            ],
        ]);
    }

    public function store(BuybackTransactionRequest $request): JsonResponse
    {
        $validated = $request->validated();
        $items = $validated['items'];
        unset($validated['items']);

        $transaction = DB::transaction(function () use ($validated, $items): BuybackTransaction {
            $transaction = BuybackTransaction::query()->create($validated);
            $transaction->items()->createMany($items);

            return $transaction;
        });

        return response()->json([
            'data' => $transaction->load($this->transactionRelations()),
        ], 201);
    }

    public function show(BuybackTransaction $buybackTransaction): JsonResponse
    {
        return response()->json([
            'data' => $buybackTransaction->load($this->transactionRelations()),
        ]);
    }

    public function edit(BuybackTransaction $buybackTransaction): JsonResponse
    {
        return response()->json([
            'data' => [
                'transaction' => $buybackTransaction->load($this->transactionRelations()),
                'form_options' => $this->formOptions(),
            ],
        ]);
    }

    public function update(
        BuybackTransactionRequest $request,
        BuybackTransaction $buybackTransaction
    ): JsonResponse {
        $validated = $request->validated();
        $items = $validated['items'];
        unset($validated['items']);

        $updated = DB::transaction(function () use ($buybackTransaction, $validated, $items): bool {
            if ($buybackTransaction->items()->whereHas('inspection')->exists()) {
                return false;
            }

            $buybackTransaction->fill($validated)->save();
            $buybackTransaction->items()->delete();
            $buybackTransaction->items()->createMany($items);

            return true;
        });

        if (! $updated) {
            return response()->json([
                'message' => 'A transaction with inspected items cannot be updated.',
            ], 409);
        }

        return response()->json([
            'data' => $buybackTransaction->refresh()->load($this->transactionRelations()),
        ]);
    }

    public function destroy(BuybackTransaction $buybackTransaction): JsonResponse
    {
        $buybackTransaction->deleteWithItems();

        return response()->json(null, 204);
    }

    /**
     * @return array<int, string>
     */
    private function transactionRelations(): array
    {
        return [
            'channel:channel_id,channel_name',
            'creator:user_id,full_name,email',
            'items',
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function formOptions(): array
    {
        return [
            'channels' => Channel::query()
                ->where('status', 'active')
                ->orderBy('channel_name')
                ->get(['channel_id', 'channel_name']),
            'users' => User::query()
                ->where('status', 'active')
                ->orderBy('full_name')
                ->get(['user_id', 'full_name']),
        ];
    }
}
