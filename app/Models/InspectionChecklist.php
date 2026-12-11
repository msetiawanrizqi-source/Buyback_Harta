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
        'is_required',
        'weight_percentage',
        'display_order',
        'status',
    ];

    protected function casts(): array
    {
        return [
            'is_required' => 'boolean',
            'response_options' => 'array',
            'weight_percentage' => 'decimal:2',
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
        return ! $this->inspectionDetails()->exists();
    }

    protected static function booted(): void
    {
        static::deleting(function (self $checklist): void {
            if (! $checklist->canBeDeleted()) {
                throw ValidationException::withMessages([
                    'record' => 'Checklist sudah digunakan pada hasil pemeriksaan sehingga tidak dapat dihapus.',
                ]);
            }
        });
    }
}
