<?php

namespace App\Filament\Pages;

use App\Models\BuybackTransaction;
use App\Models\Channel;
use App\Models\GoldType;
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
use Filament\Pages\Page;
use Filament\Support\Enums\Alignment;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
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

        $this->form->fill([
            'channel_id' => Channel::query()
                ->where('status', 'active')
                ->orderBy('channel_name')
                ->value('channel_id'),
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
                        Select::make('channel_id')
                            ->label('Channel penerimaan')
                            ->options(fn (): array => Channel::query()
                                ->where('status', 'active')
                                ->orderBy('channel_name')
                                ->get(['channel_id', 'channel_name'])
                                ->mapWithKeys(fn (Channel $channel): array => [
                                    $channel->channel_id => mb_strtolower($channel->channel_name) === 'e-commerce'
                                        ? 'E-commerce'
                                        : $channel->channel_name,
                                ])
                                ->all())
                            ->searchable()
                            ->native(false)
                            ->helperText('Pilih channel penerimaan: BSI, E-commerce, atau Mandiri.')
                            ->required(),
                        DatePicker::make('received_date')
                            ->label('Tanggal penerimaan')
                            ->native(false)
                            ->required(),
                        TextInput::make('letter_number')
                            ->label('Nomor surat')
                            ->maxLength(100)
                            ->required()
                            ->unique(ignoreRecord: true, modifyRuleUsing: fn (\Illuminate\Validation\Rules\Unique $rule) => $rule->whereNull('deleted_at'))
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
            ->whereRaw('LOWER(TRIM(type_name)) IN (?, ?, ?)', ['micro minted', 'minted', 'kilobar'])
            ->get(['gold_type_id', 'type_name', 'minimum_weight', 'maximum_weight'])
            ->keyBy(fn (GoldType $goldType): string => mb_strtolower(trim($goldType->type_name)));
        $options = [];

        foreach (['micro minted', 'minted', 'kilobar'] as $name) {
            $goldType = $goldTypes->get($name);

            if ($goldType !== null) {
                $label = BuybackTransaction::goldTypeLabel($goldType->type_name, null)
                    ?? $goldType->type_name;
                $weightRange = is_numeric($goldType->minimum_weight) && is_numeric($goldType->maximum_weight)
                    ? ' ('.rtrim(rtrim(number_format((float) $goldType->minimum_weight, 3, '.', ','), '0'), '.')
                        .'–'.rtrim(rtrim(number_format((float) $goldType->maximum_weight, 3, '.', ','), '0'), '.').' gr)'
                    : '';

                $options[$goldType->gold_type_id] = $label.$weightRange;
            }
        }

        return $options;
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

        $transaction = DB::transaction(function () use ($data, $targetsByGoldType, $expectedItemCount): BuybackTransaction {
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
                'created_by' => auth()->id(),
                'received_date' => $data['received_date'],
                'letter_number' => $data['letter_number'],
                'expected_item_count' => $expectedItemCount,
                'transaction_status' => 'received',
            ]);

            foreach ($targetsByGoldType as $goldTypeId => $quantity) {
                $transaction->itemTypeTargets()->create([
                    'gold_type_id' => $goldTypeId,
                    'quantity' => $quantity,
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
