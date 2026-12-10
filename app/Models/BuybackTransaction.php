<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\DB;

class BuybackTransaction extends Model
{
    public const WORKFLOW_STALE_AFTER_HOURS = 24;

    /**
     * @var array<string, array{label: string, statuses: list<string>, color: string}>
     */
    public const TRANSACTION_STATUS_GROUPS = [
        'received' => [
            'label' => 'Menunggu Verifikasi',
            'statuses' => ['draft', 'received'],
            'color' => 'warning',
        ],
        'in_progress' => [
            'label' => 'Sedang Diproses',
            'statuses' => ['in_progress', 'in_inspection'],
            'color' => 'primary',
        ],
        'completed' => [
            'label' => 'Selesai',
            'statuses' => ['completed'],
            'color' => 'success',
        ],
    ];

    protected $primaryKey = 'transaction_id';

    protected $fillable = [
        'transaction_number',
        'channel_id',
        'department_id',
        'gold_type_id',
        'created_by',
        'received_date',
        'letter_number',
        'expected_item_count',
        'transaction_status',
    ];

    protected function casts(): array
    {
        return [
            'status_updated_at' => 'datetime',
        ];
    }

    protected static function booted(): void
    {
        static::creating(function (self $transaction): void {
            $transaction->status_updated_at = now();
        });

        static::updating(function (self $transaction): void {
            if ($transaction->isDirty('transaction_status')) {
                $transaction->status_updated_at = now();
            }
        });
    }

    public function channel(): BelongsTo
    {
        return $this->belongsTo(Channel::class, 'channel_id', 'channel_id');
    }

    public function department(): BelongsTo
    {
        return $this->belongsTo(Department::class, 'department_id', 'department_id');
    }

    public function goldType(): BelongsTo
    {
        return $this->belongsTo(GoldType::class, 'gold_type_id', 'gold_type_id');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by', 'user_id');
    }

    public function items(): HasMany
    {
        return $this->hasMany(BuybackItem::class, 'transaction_id', 'transaction_id');
    }

    public function scopeStale(Builder $query): Builder
    {
        $cutoff = now()->subHours(self::WORKFLOW_STALE_AFTER_HOURS);

        return $query
            ->whereIn('transaction_status', ['received', 'in_progress', 'in_inspection'])
            ->where('status_updated_at', '<', $cutoff);
    }

    public function scopeFilterByTransactionStatus(Builder $query, ?string $status): Builder
    {
        $statuses = self::TRANSACTION_STATUS_GROUPS[$status]['statuses'] ?? null;

        return $statuses === null
            ? $query
            : $query->whereIn('transaction_status', $statuses);
    }

    /**
     * @return array<string, string>
     */
    public static function transactionStatusFilterOptions(): array
    {
        return collect(self::TRANSACTION_STATUS_GROUPS)
            ->mapWithKeys(fn (array $group, string $status): array => [$status => $group['label']])
            ->all();
    }

    public static function transactionStatusLabel(?string $status): string
    {
        foreach (self::TRANSACTION_STATUS_GROUPS as $group) {
            if (in_array($status, $group['statuses'], true)) {
                return $group['label'];
            }
        }

        return filled($status) ? str($status)->headline()->toString() : '—';
    }

    public static function transactionStatusColor(?string $status): string
    {
        foreach (self::TRANSACTION_STATUS_GROUPS as $group) {
            if (in_array($status, $group['statuses'], true)) {
                return $group['color'];
            }
        }

        return 'gray';
    }

    public function isWorkflowStale(): bool
    {
        return in_array($this->transaction_status, ['received', 'in_progress', 'in_inspection'], true)
            && $this->status_updated_at?->lt(now()->subHours(self::WORKFLOW_STALE_AFTER_HOURS)) === true;
    }

    public function itemTypeTargets(): HasMany
    {
        return $this->hasMany(BuybackTransactionTypeTarget::class, 'transaction_id', 'transaction_id');
    }

    public function resolveGoldTypeIdForNextScannedItem(
        ?int $preferredGoldTypeId = null,
        ?float $weight = null,
    ): ?int {
        $allTargets = $this->itemTypeTargets()
            ->with('goldType')
            ->orderBy('target_id')
            ->get();

        if ($weight !== null) {
            $typeName = mb_strtolower(self::goldTypeNameForWeight($weight) ?? '');

            if ($typeName === '') {
                return null;
            }

            if ($allTargets->isEmpty()) {
                $goldTypeId = GoldType::query()
                    ->whereRaw('LOWER(TRIM(type_name)) = ?', [$typeName])
                    ->value('gold_type_id');

                return $goldTypeId === null ? null : (int) $goldTypeId;
            }

            $target = $allTargets->first(
                fn (BuybackTransactionTypeTarget $target): bool => mb_strtolower(
                    trim($target->goldType?->type_name ?? ''),
                ) === $typeName,
            );

            if ($target === null) {
                return null;
            }

            $itemCount = $this->items()
                ->where('gold_type_id', $target->gold_type_id)
                ->count();

            return $itemCount < $target->quantity
                ? (int) $target->gold_type_id
                : null;
        }

        $targets = $allTargets
            ->filter(fn (BuybackTransactionTypeTarget $target): bool => $this->isScannableType($target->goldType));

        if ($allTargets->isEmpty()) {
            $goldTypeId = $preferredGoldTypeId ?? $this->gold_type_id;

            if ($goldTypeId === null) {
                return null;
            }

            $goldType = GoldType::query()->find($goldTypeId);

            return $this->isScannableType($goldType) ? (int) $goldTypeId : null;
        }

        if ($targets->isEmpty()) {
            return null;
        }

        $itemCounts = $this->items()
            ->selectRaw('gold_type_id, COUNT(*) as item_count')
            ->groupBy('gold_type_id')
            ->pluck('item_count', 'gold_type_id');

        if ($preferredGoldTypeId !== null) {
            $target = $targets->firstWhere('gold_type_id', $preferredGoldTypeId);

            return $target !== null
                && (int) $itemCounts->get($preferredGoldTypeId, 0) < $target->quantity
                    ? $preferredGoldTypeId
                    : null;
        }

        foreach ($targets as $target) {
            if ((int) $itemCounts->get($target->gold_type_id, 0) < $target->quantity) {
                return (int) $target->gold_type_id;
            }
        }

        return null;
    }

    public static function goldTypeNameForWeight(?float $weight): ?string
    {
        if ($weight === null) {
            return null;
        }

        $configuredTypes = GoldType::query()
            ->whereNotNull('minimum_weight')
            ->whereNotNull('maximum_weight')
            ->orderBy('gold_type_id')
            ->get(['type_name', 'minimum_weight', 'maximum_weight']);

        if ($configuredTypes->isNotEmpty()) {
            return $configuredTypes
                ->first(fn (GoldType $goldType): bool => $weight >= (float) $goldType->minimum_weight
                    && $weight <= (float) $goldType->maximum_weight)
                ?->type_name;
        }

        return match (true) {
            $weight >= 0.1 && $weight <= 0.25 => 'Micro Minted',
            $weight >= 0.5 && $weight <= 100 => 'Minted',
            $weight >= 125 && $weight <= 1000 => 'Kilobar',
            default => null,
        };
    }

    public static function goldTypeLabelForWeight(?float $weight): ?string
    {
        return match (self::goldTypeNameForWeight($weight)) {
            'Micro Minted' => 'Micro Goldbar',
            'Minted' => 'Small Goldbar',
            'Kilobar' => 'Goldbar',
            default => null,
        };
    }

    public static function goldTypeLabel(?string $typeName, ?float $weight): ?string
    {
        return self::goldTypeLabelForWeight($weight) ?? match (mb_strtolower(trim($typeName ?? ''))) {
            'micro minted' => 'Micro Goldbar',
            'minted' => 'Small Goldbar',
            'kilobar' => 'Goldbar',
            default => $typeName,
        };
    }

    private function isScannableType(?GoldType $goldType): bool
    {
        return in_array(
            mb_strtolower(trim($goldType?->type_name ?? '')),
            ['minted', 'micro minted'],
            true,
        );
    }

    public function hasReachedItemTarget(): bool
    {
        return $this->expected_item_count > 0
            && $this->items()->count() === (int) $this->expected_item_count;
    }

    public function hasReachedScannableItemTarget(): bool
    {
        $targets = $this->itemTypeTargets()
            ->with('goldType')
            ->get()
            ->filter(fn (BuybackTransactionTypeTarget $target): bool => $this->isScannableType($target->goldType));

        if ($targets->isEmpty()) {
            return $this->hasReachedItemTarget();
        }

        $expectedScannableCount = $targets->sum('quantity');

        if ($expectedScannableCount === 0) {
            return false;
        }

        return $this->items()
            ->whereIn('gold_type_id', $targets->pluck('gold_type_id'))
            ->count() >= $expectedScannableCount;
    }

    public function canProceedToCompletion(): bool
    {
        if (! $this->hasReachedItemTarget()) {
            return false;
        }

        return $this->items()
            ->with('inspection.details')
            ->get()
            ->every(fn (BuybackItem $item): bool => in_array($item->item_status, ['approved', 'rejected'], true)
                && $item->inspection?->result_status === $item->item_status);
    }

    public function deleteWithItems(): bool
    {
        return DB::transaction(function (): bool {
            $transaction = static::query()
                ->whereKey($this->getKey())
                ->lockForUpdate()
                ->firstOrFail();

            $itemIds = $transaction->items()
                ->lockForUpdate()
                ->pluck('item_id');

            if ($itemIds->isNotEmpty()) {
                $inspectionIds = Inspection::query()
                    ->whereIn('item_id', $itemIds)
                    ->lockForUpdate()
                    ->pluck('inspection_id');

                if ($inspectionIds->isNotEmpty()) {
                    InspectionDetail::query()
                        ->whereIn('inspection_id', $inspectionIds)
                        ->delete();

                    Inspection::query()
                        ->whereIn('inspection_id', $inspectionIds)
                        ->delete();
                }
            }

            $transaction->items()->delete();

            return (bool) $transaction->delete();
        });
    }
}
