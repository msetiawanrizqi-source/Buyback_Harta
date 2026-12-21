<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class BuybackTransactionTypeTarget extends Model
{
    protected $primaryKey = 'target_id';

    protected $fillable = [
        'transaction_id',
        'gold_type_id',
        'quantity',
        'gold_type_name_snapshot',
        'minimum_weight_snapshot',
        'maximum_weight_snapshot',
        'inspection_checklists_snapshot',
    ];

    protected function casts(): array
    {
        return [
            'quantity' => 'integer',
            'inspection_checklists_snapshot' => 'array',
        ];
    }

    protected static function booted(): void
    {
        static::creating(function (self $target): void {
            $goldType = GoldType::query()->findOrFail($target->gold_type_id);
            $target->gold_type_name_snapshot ??= $goldType->type_name;
            $target->minimum_weight_snapshot ??= $goldType->minimum_weight;
            $target->maximum_weight_snapshot ??= $goldType->maximum_weight;
            $target->inspection_checklists_snapshot ??= $goldType->inspectionChecklists()
                ->where('status', 'active')
                ->orderBy('sort_order')
                ->orderBy('display_order')
                ->orderBy('checklist_id')
                ->get([
                    'checklist_id',
                    'gold_type_id',
                    'checklist_name',
                    'description',
                    'input_type',
                    'response_options',
                    'scale_options',
                    'weight_tolerance_options',
                    'is_required',
                    'weight_percentage',
                    'display_order',
                    'sort_order',
                    'status',
                ])
                ->toArray();
        });
    }

    public function transaction(): BelongsTo
    {
        return $this->belongsTo(BuybackTransaction::class, 'transaction_id', 'transaction_id');
    }

    public function goldType(): BelongsTo
    {
        return $this->belongsTo(GoldType::class, 'gold_type_id', 'gold_type_id');
    }

    public function goldTypeNameForHistory(): ?string
    {
        return $this->gold_type_name_snapshot ?? $this->goldType?->type_name;
    }

    /**
     * @return Collection<int, InspectionChecklist>|null
     */
    public function inspectionChecklistsForHistory(): ?Collection
    {
        if ($this->inspection_checklists_snapshot === null) {
            return null;
        }

        $snapshots = array_map(static function (array $snapshot): array {
            if (is_array($snapshot['response_options'] ?? null)) {
                $snapshot['response_options'] = json_encode(
                    $snapshot['response_options'],
                    JSON_THROW_ON_ERROR,
                );
            }
            if (is_array($snapshot['scale_options'] ?? null)) {
                $snapshot['scale_options'] = json_encode(
                    $snapshot['scale_options'],
                    JSON_THROW_ON_ERROR,
                );
            }
            if (is_array($snapshot['weight_tolerance_options'] ?? null)) {
                $snapshot['weight_tolerance_options'] = json_encode(
                    $snapshot['weight_tolerance_options'],
                    JSON_THROW_ON_ERROR,
                );
            }

            return $snapshot;
        }, $this->inspection_checklists_snapshot);

        return InspectionChecklist::hydrate($snapshots);
    }
}
