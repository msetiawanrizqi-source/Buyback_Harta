<?php

namespace App\Filament\Pages;

use App\Models\BuybackTransaction;
use App\Models\Channel;
use App\Models\Department;
use App\Models\GoldType;
use App\Models\User;
use Filament\Actions\Action;
use Filament\Forms\Components\Actions\Action as FormAction;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Section;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Concerns\InteractsWithForms;
use Filament\Forms\Contracts\HasForms;
use Filament\Forms\Form;
use Filament\Forms\Get;
use Filament\Forms\Set;
use Filament\Pages\Page;
use Filament\Support\Enums\Alignment;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Unique;
use Illuminate\Validation\ValidationException;
use Livewire\Features\SupportRedirects\Redirector;

class ReceiveBuybackTransaction extends Page implements HasForms
{
    use InteractsWithForms;

    protected static ?string $title = 'Informasi Penerimaan';

    protected static ?string $slug = 'informasi-penerimaan';

    protected static bool $shouldRegisterNavigation = false;

    protected static string $view = 'filament.pages.receive-buyback-transaction';

    public ?array $data = [];

    public function mount(): void
    {
        abort_unless(auth()->user()?->can('buyback.receive'), 403);

        $departmentId = $this->initialDepartmentId();
        $channelOptions = $this->activeChannelOptionsForDepartment($departmentId);

        $this->form->fill([
            'department_id' => $departmentId,
            'channel_id' => count($channelOptions) === 1 ? array_key_first($channelOptions) : null,
            'received_date' => now()->toDateString(),
            'item_type_targets' => [[
                'quantity' => null, 
                'gold_type_id' => null,
            ]],
        ]);
    }

    public function form(Form $form): Form
    {
        return $form
            ->schema([
                Section::make('Form penerimaan')
                    ->columns(2)
                    ->schema([
                        Select::make('department_id')
                            ->label('Departemen')
                            ->options(fn (): array => $this->availableDepartments())
                            ->searchable()
                            ->native(false)
                            ->hidden(fn (): bool => ! $this->isDepartmentAdministrator())
                            ->dehydrated()
                            ->required()
                            ->live()
                            ->afterStateUpdated(function (Set $set, mixed $state): void {
                                $set('channel_id', $this->singleChannelIdForDepartment($state));
                            }),
                        Select::make('channel_id')
                            ->label('Channel penerimaan')
                            ->options(fn (Get $get): array => $this->activeChannelOptionsForDepartment(
                                $this->effectiveDepartmentId($get('department_id')),
                            ))
                            ->searchable()
                            ->native(false)
                            ->helperText(fn (Get $get): ?string => $this->channelConfigurationMessage(
                                $this->effectiveDepartmentId($get('department_id')),
                            ))
                            ->required(),
                        DatePicker::make('received_date')
                            ->label('Tanggal penerimaan')
                            ->native(false)
                            ->required(),
                        TextInput::make('letter_number')
                            ->label('Nomor surat')
                            ->maxLength(100)
                            ->required()
                            ->unique(ignoreRecord: true, modifyRuleUsing: fn (Unique $rule) => $rule->whereNull('deleted_at'))
                            ->validationMessages([
                                'unique' => 'Nomor surat sudah digunakan untuk transaksi lain. Gunakan nomor yang berbeda.',
                            ]),
                        Repeater::make('item_type_targets')
                            ->label('Jumlah barang per tipe')
                            ->schema([
                                Select::make('gold_type_id')
                                    ->label('Tipe barang')
                                    ->options(fn (): array => $this->availableItemTypes())
                                    ->rules(fn (): array => [
                                        'required',
                                        Rule::in(array_keys($this->availableItemTypes())),
                                    ])
                                    ->placeholder('Pilih tipe barang')
                                    ->native(false)
                                    ->required(),
                                TextInput::make('quantity')
                                    ->label('Jumlah barang')
                                    ->numeric()
                                    ->integer()
                                    ->minValue(1)
                                    ->maxValue(2147483647)
                                    ->required(),
                            ])
                            ->columns(2)
                            ->defaultItems(1)
                            ->minItems(1)
                            ->addActionLabel('Tambah tipe barang')
                            ->addActionAlignment(Alignment::Start)
                            ->deleteAction(fn (FormAction $action): FormAction => $action->label('Hapus tipe barang'))
                            ->deletable()
                            ->reorderable(false)
                            ->columnSpanFull()
                            ->extraAttributes(['class' => 'compact-item-type-targets'])
                            ->required(),
                    ]),
            ])
            ->statePath('data');
    }

    /**
     * @return array<int, string>
     */
    private function availableItemTypes(): array
    {
        $goldTypes = GoldType::query()
            ->where('status', 'active')
            ->orderBy('gold_type_id')
            ->get(['gold_type_id', 'type_name', 'minimum_weight', 'maximum_weight']);
        $options = [];

        foreach ($goldTypes as $goldType) {
            $label = BuybackTransaction::goldTypeLabel($goldType->type_name, null)
                ?? $goldType->type_name;
            $weightRange = is_numeric($goldType->minimum_weight) && is_numeric($goldType->maximum_weight)
                ? ' ('.rtrim(rtrim(number_format((float) $goldType->minimum_weight, 3, '.', ','), '0'), '.')
                    .'–'.rtrim(rtrim(number_format((float) $goldType->maximum_weight, 3, '.', ','), '0'), '.').' gr)'
                : '';

            $options[$goldType->gold_type_id] = $label.$weightRange;
        }

        return $options;
    }

    /**
     * @return array<int, string>
     */
    private function availableDepartments(): array
    {
        $departments = Department::query()
            ->where('status', 'active')
            ->when(
                ! $this->isDepartmentAdministrator(),
                fn (Builder $query): Builder => $query->whereKey(auth()->user()?->department_id),
            )
            ->orderBy('department_name')
            ->get(['department_id', 'department_name']);

        return $departments
            ->mapWithKeys(fn (Department $department): array => [
                $department->department_id => $department->department_name,
            ])
            ->all();
    }

    /**
     * @return array<int, string>
     */
    private function activeChannelOptionsForDepartment(?int $departmentId): array
    {
        if ($departmentId === null) {
            return [];
        }

        return Channel::query()
            ->where('status', 'active')
            ->whereHas('departments', fn (Builder $query): Builder => $query
                ->where('departments.department_id', $departmentId)
                ->where('departments.status', 'active')
                ->where('channel_department.status', 'active'))
            ->orderBy('channel_name')
            ->get(['channel_id', 'channel_name'])
            ->mapWithKeys(fn (Channel $channel): array => [
                $channel->channel_id => mb_strtolower($channel->channel_name) === 'e-commerce'
                    ? 'E-commerce'
                    : $channel->channel_name,
            ])
            ->all();
    }

    private function initialDepartmentId(): ?int
    {
        if ($this->isDepartmentAdministrator()) {
            return null;
        }

        $departmentId = auth()->user()?->department_id;

        return $departmentId === null ? null : (int) $departmentId;
    }

    private function effectiveDepartmentId(mixed $selectedDepartmentId): ?int
    {
        if (! $this->isDepartmentAdministrator()) {
            return $this->initialDepartmentId();
        }

        return is_numeric($selectedDepartmentId) && (int) $selectedDepartmentId > 0
            ? (int) $selectedDepartmentId
            : null;
    }

    private function singleChannelIdForDepartment(mixed $departmentId): int|string|null
    {
        $options = $this->activeChannelOptionsForDepartment(
            $this->effectiveDepartmentId($departmentId),
        );

        return count($options) === 1 ? array_key_first($options) : null;
    }

    private function channelConfigurationMessage(?int $departmentId): ?string
    {
        if ($departmentId === null) {
            return $this->isDepartmentAdministrator()
                ? 'Pilih departemen terlebih dahulu untuk melihat channel yang tersedia.'
                : 'Departemen akun belum tersedia atau tidak aktif.';
        }

        $channelCount = count($this->activeChannelOptionsForDepartment($departmentId));

        if ($channelCount === 0) {
            return 'Belum ada channel aktif yang ditugaskan ke departemen ini.';
        }

        return $channelCount === 1
            ? 'Satu channel aktif tersedia dan dipilih otomatis.'
            : 'Pilih channel yang ditugaskan untuk departemen ini.';
    }

    private function isDepartmentAdministrator(): bool
    {
        $user = auth()->user();

        if (! $user instanceof User) {
            return false;
        }

        $roleTable = config('permission.table_names.roles');
        $hasActiveAdministratorRole = $user->roles()
            ->where("{$roleTable}.status", 'active')
            ->whereIn("{$roleTable}.name", ['Admin', 'Administrator'])
            ->exists();
        $legacyRole = $user->role;

        return $hasActiveAdministratorRole
            || (
                $legacyRole?->status === 'active'
                && in_array($legacyRole->role_name, ['Admin', 'Administrator'], true)
            );
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('backToDashboard')
                ->label('Kembali ke dashboard')
                ->icon('heroicon-o-arrow-left')
                ->color('gray')
                ->url(Dashboard::getUrl()),
        ];
    }

    public function save(): Redirector
    {
        abort_unless(auth()->user()?->can('buyback.receive'), 403);

        $data = $this->form->getState();
        $user = auth()->user();

        if (! $user instanceof User) {
            abort(403);
        }

        $departmentId = $this->isDepartmentAdministrator()
            ? $this->effectiveDepartmentId($data['department_id'] ?? null)
            : (int) $user->department_id;

        if ($departmentId === null) {
            throw ValidationException::withMessages([
                'data.department_id' => 'Pilih departemen aktif sebelum menyimpan transaksi.',
            ]);
        }

        $targetsByGoldType = [];

        foreach ($data['item_type_targets'] as $target) {
            $goldTypeId = (int) $target['gold_type_id'];
            $targetsByGoldType[$goldTypeId] = ($targetsByGoldType[$goldTypeId] ?? 0) + (int) $target['quantity'];
        }

        $expectedItemCount = array_sum($targetsByGoldType);

        if ($expectedItemCount > 2147483647) {
            throw ValidationException::withMessages([
                'data.item_type_targets' => 'Jumlah barang melebihi batas yang diizinkan.',
            ]);
        }

        $transaction = DB::transaction(function () use (
            $data,
            $departmentId,
            $targetsByGoldType,
            $expectedItemCount,
        ): BuybackTransaction {
            $activeDepartment = Department::query()
                ->whereKey($departmentId)
                ->where('status', 'active')
                ->lockForUpdate()
                ->first(['department_id', 'department_name']);

            if ($activeDepartment === null) {
                throw ValidationException::withMessages([
                    'data.department_id' => 'Departemen tidak aktif atau tidak tersedia.',
                ]);
            }

            $channel = Channel::query()
                ->whereKey((int) $data['channel_id'])
                ->where('status', 'active')
                ->whereHas('departments', fn (Builder $query): Builder => $query
                    ->where('departments.department_id', $departmentId)
                    ->where('departments.status', 'active')
                    ->where('channel_department.status', 'active'))
                ->lockForUpdate()
                ->first(['channel_id', 'channel_name']);

            if ($channel === null) {
                throw ValidationException::withMessages([
                    'data.channel_id' => 'Channel tidak aktif atau tidak ditugaskan ke departemen yang dipilih.',
                ]);
            }

            $activeGoldTypes = GoldType::query()
                ->whereIn('gold_type_id', array_keys($targetsByGoldType))
                ->where('status', 'active')
                ->lockForUpdate()
                ->get(['gold_type_id', 'type_name', 'minimum_weight', 'maximum_weight'])
                ->keyBy('gold_type_id');

            if ($activeGoldTypes->count() !== count($targetsByGoldType)) {
                throw ValidationException::withMessages([
                    'data.item_type_targets' => 'Jenis emas tidak aktif atau tidak tersedia. Perbarui pilihan sebelum menyimpan.',
                ]);
            }

            $duplicateLetterNumber = BuybackTransaction::query()
                ->whereRaw('LOWER(TRIM(letter_number)) = ?', [mb_strtolower(trim((string) $data['letter_number']))])
                ->exists();

            if ($duplicateLetterNumber) {
                throw ValidationException::withMessages([
                    'data.letter_number' => 'Nomor surat sudah digunakan untuk transaksi lain. Gunakan nomor yang berbeda.',
                ]);
            }

            $transaction = BuybackTransaction::query()->create([
                'channel_id' => $data['channel_id'],
                'department_id' => $departmentId,
                'channel_name_snapshot' => $channel->channel_name,
                'department_name_snapshot' => $activeDepartment->department_name,
                'created_by' => auth()->id(),
                'received_date' => $data['received_date'],
                'letter_number' => $data['letter_number'],
                'expected_item_count' => $expectedItemCount,
                'transaction_status' => 'received',
            ]);

            foreach ($targetsByGoldType as $goldTypeId => $quantity) {
                $goldType = $activeGoldTypes->get($goldTypeId);

                $transaction->itemTypeTargets()->create([
                    'gold_type_id' => $goldTypeId,
                    'quantity' => $quantity,
                    'gold_type_name_snapshot' => $goldType->type_name,
                    'minimum_weight_snapshot' => $goldType->minimum_weight,
                    'maximum_weight_snapshot' => $goldType->maximum_weight,
                ]);
            }

            $transaction->update([
                'transaction_number' => sprintf(
                    'BB-%s-%05d',
                    Carbon::parse($data['received_date'])->format('Ymd'),
                    $transaction->getKey()
                ),
            ]);

            return $transaction;
        });

        session()->flash('sweet-alert', [
            'icon' => 'success',
            'title' => 'Informasi penerimaan tersimpan',
            'text' => $this->containsOnlyGoldbar($targetsByGoldType)
                ? 'Lanjutkan ke pemeriksaan Goldbar.'
                : 'Tambahkan barang buyback untuk melanjutkan verifikasi.',
        ]);

        if ($this->containsOnlyGoldbar($targetsByGoldType)) {
            return redirect()->to(InspectBuyback::getUrl([
                'transaction' => $transaction->getKey(),
            ]));
        }

        return redirect()->to(VerifyBuyback::getUrl([
            'transaction' => $transaction->getKey(),
        ]));
    }

    /**
     * @param  array<int, int>  $targetsByGoldType
     */
    private function containsOnlyGoldbar(array $targetsByGoldType): bool
    {
        return $targetsByGoldType !== []
            && GoldType::query()
                ->whereIn('gold_type_id', array_keys($targetsByGoldType))
                ->whereRaw('LOWER(TRIM(type_name)) != ?', ['kilobar'])
                ->doesntExist();
    }
}
