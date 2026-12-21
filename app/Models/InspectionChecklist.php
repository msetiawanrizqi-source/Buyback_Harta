<?php

namespace App\Models;

use App\Models\Concerns\PreventsPrimaryKeyChanges;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Validation\ValidationException;

class InspectionChecklist extends Model
{
    use PreventsPrimaryKeyChanges;

    protected $primaryKey = 'checklist_id';

    protected $fillable = [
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
    ];

    protected function casts(): array
    {
        return [
            'is_required' => 'boolean',
            'response_options' => 'array',
            'scale_options' => 'array',
            'weight_tolerance_options' => 'array',
            'weight_percentage' => 'decimal:2',
            'sort_order' => 'integer',
        ];
    }

    /**
     * @return list<array{value: int, percentage: float|string, description: string, result: string, requires_note: bool, note_label: ?string, minimum_weight?: string, maximum_weight?: string, minimum_difference?: string, maximum_difference?: string}>
     */
    public function scaleOptionsForScoring(): array
    {
        if ($this->hasWeightToleranceOptions()) {
            return array_values($this->weight_tolerance_options);
        }

        return $this->legacyScaleOptionsForScoring();
    }

    /**
     * @return list<array{value: int, percentage: float|string, description: string, result: string, requires_note: bool, note_label: ?string, minimum_weight?: string, maximum_weight?: string}>
     */
    public function legacyScaleOptionsForScoring(): array
    {
        if (is_array($this->scale_options) && $this->scale_options !== []) {
            return array_values($this->scale_options);
        }

        $legacyOptions = $this->input_type === 'select'
            ? ($this->response_options ?? [])
            : $this->matrixOptions();

        if ($legacyOptions === []) {
            if ($this->isGoldWeightChecklist()) {
                return [
                    ['value' => 1, 'percentage' => 0.0, 'description' => 'Berat tidak sesuai standar', 'result' => 'fail', 'requires_note' => true, 'note_label' => 'Alasan ketidaksesuaian'],
                    ['value' => 2, 'percentage' => 100.0, 'description' => 'Berat sesuai standar', 'result' => 'pass', 'requires_note' => false, 'note_label' => null],
                ];
            }

            return self::defaultScaleOptions();
        }

        $passingWeights = collect($legacyOptions)
            ->filter(fn (array $option): bool => ($option['result'] ?? null) === 'pass')
            ->map(fn (array $option): float => (float) ($option['weight_percentage'] ?? 0))
            ->all();
        $maximumWeight = max($passingWeights ?: array_map(
            fn (array $option): float => (float) ($option['weight_percentage'] ?? 0),
            $legacyOptions,
        ));

        return array_values(array_map(
            fn (array $option, int $index): array => [
                'value' => $index + 1,
                'percentage' => $maximumWeight > 0
                    ? round((float) ($option['weight_percentage'] ?? 0) / $maximumWeight * 100, 2)
                    : (($option['result'] ?? null) === 'pass' ? 100.0 : 0.0),
                'description' => (string) ($option['label'] ?? ''),
                'result' => (string) ($option['result'] ?? 'pass'),
                'requires_note' => (bool) ($option['requires_note'] ?? false),
                'note_label' => $option['note_label'] ?? null,
            ],
            $legacyOptions,
            array_keys($legacyOptions),
        ));
    }

    public function isGoldWeightChecklist(): bool
    {
        return mb_strtolower(trim($this->checklist_name)) === 'berat emas';
    }

    public function hasWeightToleranceOptions(): bool
    {
        return $this->isGoldWeightChecklist()
            && is_array($this->weight_tolerance_options)
            && $this->weight_tolerance_options !== [];
    }

    /**
     * @return list<array{value: int, percentage: string, description: string, result: string, requires_note: bool, note_label: null, minimum_difference: string, maximum_difference: string}>
     */
    public static function defaultWeightToleranceOptions(): array
    {
        return [
            [
                'value' => 1,
                'minimum_difference' => '0.000',
                'maximum_difference' => '1.000',
                'percentage' => '80.00',
                'description' => 'Dalam toleransi',
                'result' => 'pass',
                'requires_note' => false,
                'note_label' => null,
            ],
            [
                'value' => 2,
                'minimum_difference' => '1.001',
                'maximum_difference' => '999999999.999',
                'percentage' => '0.00',
                'description' => 'Di luar toleransi',
                'result' => 'fail',
                'requires_note' => false,
                'note_label' => null,
            ],
        ];
    }

    /**
     * @return list<array{value: int, percentage: float, description: string, result: string, requires_note: bool, note_label: ?string}>
     */
    public static function defaultScaleOptions(): array
    {
        return [
            ['value' => 1, 'percentage' => 0.0, 'description' => 'Di bawah standar', 'result' => 'fail', 'requires_note' => true, 'note_label' => 'Catatan QC'],
            ['value' => 2, 'percentage' => 25.0, 'description' => 'Kurang sesuai', 'result' => 'fail', 'requires_note' => true, 'note_label' => 'Catatan QC'],
            ['value' => 3, 'percentage' => 50.0, 'description' => 'Cukup sesuai', 'result' => 'pass', 'requires_note' => false, 'note_label' => null],
            ['value' => 4, 'percentage' => 75.0, 'description' => 'Sesuai', 'result' => 'pass', 'requires_note' => false, 'note_label' => null],
            ['value' => 5, 'percentage' => 100.0, 'description' => 'Sangat sesuai', 'result' => 'pass', 'requires_note' => false, 'note_label' => null],
        ];
    }

    /**
     * @return array<int, array{label: string, value: string, result: string, weight_percentage?: string|float|int|null, requires_note: bool, note_label: string|null}>
     */
    public function matrixOptions(): array
    {
        if ($this->input_type === 'select') {
            return array_map(
                fn (array $option): array => [
                    'label' => $option['label'],
                    'value' => $option['label'],
                    'result' => $option['result'],
                    'weight_percentage' => $option['weight_percentage'] ?? $this->weight_percentage,
                    'requires_note' => (bool) ($option['requires_note'] ?? false),
                    'note_label' => $option['note_label'] ?? null,
                ],
                $this->response_options ?? [],
            );
        }

        if ($this->input_type === 'checkbox' && mb_strtolower(trim($this->checklist_name)) === 'bullionprotect') {
            return [
                ['label' => 'Ada dan kondisi baik', 'value' => 'present', 'result' => 'pass', 'requires_note' => false, 'note_label' => null],
                ['label' => 'Ada, tetapi rusak', 'value' => 'damaged', 'result' => 'fail', 'requires_note' => true, 'note_label' => 'Alasan kerusakan'],
                ['label' => 'Tidak ada', 'value' => 'missing', 'result' => 'fail', 'requires_note' => true, 'note_label' => 'Alasan tidak ada'],
            ];
        }

        if ($this->input_type === 'checkbox') {
            return [
                ['label' => 'Sesuai', 'value' => '1', 'result' => 'pass', 'requires_note' => false, 'note_label' => null],
                ['label' => 'Tidak sesuai', 'value' => '0', 'result' => 'fail', 'requires_note' => false, 'note_label' => null],
            ];
        }

        return [];
    }

    public function goldType(): BelongsTo
    {
        return $this->belongsTo(GoldType::class, 'gold_type_id', 'gold_type_id');
    }

    public function inspectionDetails(): HasMany
    {
        return $this->hasMany(InspectionDetail::class, 'checklist_id', 'checklist_id');
    }

    public function canBeDeleted(): bool
    {
        return ! $this->inspectionDetails()->exists()
            && ! BuybackTransactionTypeTarget::query()
                ->whereNotNull('inspection_checklists_snapshot')
                ->whereJsonContains('inspection_checklists_snapshot', [
                    'checklist_id' => (int) $this->getKey(),
                ])
                ->exists();
    }

    protected static function booted(): void
    {
        static::creating(function (self $checklist): void {
            $checklist->sort_order ??= $checklist->display_order
                ?? ((int) static::query()
                    ->where('gold_type_id', $checklist->gold_type_id)
                    ->max('sort_order')) + 1;
        });

        static::deleting(function (self $checklist): void {
            if (! $checklist->canBeDeleted()) {
                throw ValidationException::withMessages([
                    'record' => 'Checklist sudah digunakan pada hasil pemeriksaan sehingga tidak dapat dihapus.',
                ]);
            }
        });
    }
}
