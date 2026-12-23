<?php

namespace Tests\Feature;

use App\Models\BuybackItem;
use App\Models\BuybackTransaction;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use RuntimeException;
use Tests\TestCase;

class BuybackTransactionControllerTest extends TestCase
{
    use RefreshDatabase;

    public function test_resource_crud_persists_transaction_and_its_items(): void
    {
        $references = $this->createReferences();
        $payload = $this->transactionPayload($references);

        $this->getJson('/buyback-transactions/create')
            ->assertOk()
            ->assertJsonPath('data.form_options.channels.0.channel_id', $references['channel_id'])
            ->assertJsonPath('data.form_options.users.0.user_id', $references['user_id']);

        $response = $this->postJson('/buyback-transactions', $payload);

        $response->assertCreated()
            ->assertJsonPath('data.transaction_number', 'BB-001')
            ->assertJsonPath('data.items.0.identification_code', 'ABC123')
            ->assertJsonMissingPath('data.items.0.purity_snapshot');

        $transactionId = $response->json('data.transaction_id');
        $itemId = $response->json('data.items.0.item_id');

        $this->assertDatabaseHas('buyback_transactions', [
            'transaction_id' => $transactionId,
            'expected_item_count' => 1,
        ]);
        $this->assertDatabaseHas('buyback_items', [
            'item_id' => $itemId,
            'transaction_id' => $transactionId,
            'identification_code' => 'ABC123',
        ]);
        $this->assertDatabaseHas('buyback_items', [
            'item_id' => $itemId,
            'purity_snapshot' => null,
        ]);

        $this->getJson('/buyback-transactions')
            ->assertOk()
            ->assertJsonPath('data.0.transaction_id', $transactionId);

        $this->getJson("/buyback-transactions/{$transactionId}")
            ->assertOk()
            ->assertJsonPath('data.channel.channel_name', 'Retail')
            ->assertJsonPath('data.creator.full_name', 'Test User');

        $this->getJson("/buyback-transactions/{$transactionId}/edit")
            ->assertOk()
            ->assertJsonPath('data.transaction.transaction_id', $transactionId);

        $payload['letter_number'] = 'LETTER-002';
        $payload['items'][0]['identification_code'] = 'XYZ789';

        $this->putJson("/buyback-transactions/{$transactionId}", $payload)
            ->assertOk()
            ->assertJsonPath('data.letter_number', 'LETTER-002')
            ->assertJsonPath('data.items.0.identification_code', 'XYZ789');

        $this->assertDatabaseMissing('buyback_items', ['item_id' => $itemId]);
        $this->assertDatabaseHas('buyback_items', [
            'transaction_id' => $transactionId,
            'identification_code' => 'XYZ789',
        ]);

        $newItemId = DB::table('buyback_items')
            ->where('transaction_id', $transactionId)
            ->value('item_id');

        $this->deleteJson("/buyback-transactions/{$transactionId}")
            ->assertNoContent();

        $this->assertDatabaseMissing('buyback_transactions', ['transaction_id' => $transactionId]);
        $this->assertDatabaseMissing('buyback_items', ['item_id' => $newItemId]);
    }

    public function test_invalid_item_count_returns_validation_error_without_persisting_data(): void
    {
        $payload = $this->transactionPayload($this->createReferences());
        $payload['expected_item_count'] = 2;

        $this->postJson('/buyback-transactions', $payload)
            ->assertUnprocessable()
            ->assertJsonPath(
                'errors.expected_item_count.0',
                'The expected item count must match the number of items.'
            );

        $this->assertDatabaseCount('buyback_transactions', 0);
        $this->assertDatabaseCount('buyback_items', 0);
    }

    public function test_delete_with_items_rejects_a_transaction_that_has_been_used(): void
    {
        $references = $this->createReferences();
        $transaction = BuybackTransaction::query()->create([
            'transaction_number' => 'BB-DELETE-001',
            'channel_id' => $references['channel_id'],
            'created_by' => $references['user_id'],
            'received_date' => '2026-10-19',
            'letter_number' => 'LETTER-DELETE-001',
            'expected_item_count' => 1,
            'transaction_status' => 'draft',
        ]);
        $item = BuybackItem::query()->create([
            'transaction_id' => $transaction->transaction_id,
            'gold_type_id' => $references['gold_type_id'],
            'identification_method' => 'barcode',
            'identification_code' => 'DELETE-INSPECTED-ITEM',
        ]);

        $inspectionId = DB::table('inspections')->insertGetId([
            'item_id' => $item->item_id,
            'inspected_by' => $references['user_id'],
            'result_status' => 'approved',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        $checklistId = DB::table('inspection_checklists')->insertGetId([
            'gold_type_id' => $references['gold_type_id'],
            'checklist_name' => 'BullionProtect',
            'is_required' => true,
            'display_order' => 1,
            'status' => 'active',
            'created_at' => now(),
            'updated_at' => now(),
        ], 'checklist_id');
        DB::table('inspection_details')->insert([
            'inspection_id' => $inspectionId,
            'checklist_id' => $checklistId,
            'checklist_name_snapshot' => 'BullionProtect',
            'result' => 'pass',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        try {
            $transaction->deleteIfUnused();
            $this->fail('A transaction with recorded items should not be deletable.');
        } catch (ValidationException) {
            $this->assertDatabaseHas('inspection_details', ['inspection_id' => $inspectionId]);
            $this->assertDatabaseHas('inspections', ['inspection_id' => $inspectionId]);
            $this->assertDatabaseHas('buyback_items', ['item_id' => $item->item_id]);
            $this->assertDatabaseHas('buyback_transactions', [
                'transaction_id' => $transaction->transaction_id,
            ]);
        }
    }

    public function test_item_persistence_failure_rolls_back_the_transaction(): void
    {
        $payload = $this->transactionPayload($this->createReferences());

        BuybackItem::creating(static function (): void {
            throw new RuntimeException('Simulated item persistence failure.');
        });

        $this->postJson('/buyback-transactions', $payload)
            ->assertStatus(500);

        $this->assertDatabaseCount('buyback_transactions', 0);
        $this->assertDatabaseCount('buyback_items', 0);
    }

    /**
     * @return array{channel_id: int, user_id: int, gold_type_id: int}
     */
    private function createReferences(): array
    {
        $now = now();
        $departmentId = DB::table('departments')->insertGetId([
            'department_name' => 'Buyback',
            'status' => 'active',
            'created_at' => $now,
            'updated_at' => $now,
        ], 'department_id');
        $roleId = DB::table('roles')->insertGetId([
            'role_name' => 'Operator',
            'status' => 'active',
            'created_at' => $now,
            'updated_at' => $now,
        ], 'role_id');
        $userId = DB::table('users')->insertGetId([
            'department_id' => $departmentId,
            'role_id' => $roleId,
            'full_name' => 'Test User',
            'email' => 'test@example.test',
            'password_hash' => 'hashed',
            'status' => 'active',
            'created_at' => $now,
            'updated_at' => $now,
        ], 'user_id');
        $channelId = DB::table('channels')->insertGetId([
            'channel_name' => 'Retail',
            'status' => 'active',
            'created_at' => $now,
            'updated_at' => $now,
        ], 'channel_id');
        $goldTypeId = DB::table('gold_types')->insertGetId([
            'type_name' => 'Ring',
            'status' => 'active',
            'created_at' => $now,
            'updated_at' => $now,
        ], 'gold_type_id');

        return [
            'channel_id' => $channelId,
            'user_id' => $userId,
            'gold_type_id' => $goldTypeId,
        ];
    }

    /**
     * @param  array{channel_id: int, user_id: int, gold_type_id: int}  $references
     * @return array<string, mixed>
     */
    private function transactionPayload(array $references): array
    {
        return [
            'transaction_number' => 'BB-001',
            'channel_id' => $references['channel_id'],
            'created_by' => $references['user_id'],
            'received_date' => '2026-10-19',
            'letter_number' => 'LETTER-001',
            'expected_item_count' => 1,
            'transaction_status' => 'draft',
            'items' => [
                [
                    'gold_type_id' => $references['gold_type_id'],
                    'identification_method' => 'barcode',
                    'identification_code' => 'ABC123',
                    'production_code_snapshot' => 'PROD-001',
                    'weight_snapshot' => '10.500',
                    'purity_snapshot' => '99.900',
                ],
            ],
        ];
    }
}
