<?php

namespace App\Filament\Resources;

use App\Filament\Resources\Concerns\AuthorizesFilamentResource;
use App\Filament\Resources\GoldTypeResource\Pages;
use App\Models\GoldType;
use Closure;
use Filament\Forms\Components\Section;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Form;
use Filament\Forms\Get;
use Filament\Resources\Resource;
use Filament\Tables\Actions\DeleteAction;
use Filament\Tables\Actions\EditAction;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

class GoldTypeResource extends Resource
{
    use AuthorizesFilamentResource;

    protected static string $permissionPrefix = 'gold-types';

    protected static ?string $model = GoldType::class;

    protected static ?string $navigationIcon = 'heroicon-o-tag';

    protected static ?string $navigationGroup = 'Data Master';

    protected static ?string $navigationLabel = 'Jenis Emas';

    protected static ?int $navigationSort = 2;

    public static function form(Form $form): Form
    {
        return $form
            ->schema([
                Section::make('Data jenis emas')
                    ->columns(2)
                    ->schema([
                        TextInput::make('type_name')
                            ->label('Nama jenis')
                            ->maxLength(100)
                            ->unique(ignoreRecord: true)
                            ->required(),
                        TextInput::make('minimum_weight')
                            ->label('Berat minimum')
                            ->formatStateUsing(fn (?string $state): ?string => is_numeric($state)
                                ? rtrim(rtrim(number_format((float) $state, 3, '.', ''), '0'), '.')
                                : $state)
                            ->helperText('Batas berat bawah untuk mengelompokkan barang hasil scan, dalam gram.')
                            ->suffix('gram')
                            ->numeric()
                            ->minValue(0)
                            ->maxValue(999999999.999)
                            ->step(0.001)
                            ->rules([
                                'nullable',
                                'numeric',
                                'decimal:0,3',
                                fn (Get $get): Closure => function (string $attribute, mixed $value, Closure $fail) use ($get): void {
                                    $maximumWeight = $get('maximum_weight');

                                    if (filled($value) !== filled($maximumWeight)) {
                                        $fail('Isi berat minimum dan maksimum secara bersamaan.');
                                    } elseif (filled($value) && (float) $value > (float) $maximumWeight) {
                                        $fail('Berat minimum tidak boleh melebihi berat maksimum.');
                                    }
                                },
                            ]),
                        TextInput::make('maximum_weight')
                            ->label('Berat maksimum')
                            ->formatStateUsing(fn (?string $state): ?string => is_numeric($state)
                                ? rtrim(rtrim(number_format((float) $state, 3, '.', ''), '0'), '.')
                                : $state)
                            ->helperText('Batas berat atas untuk mengelompokkan barang hasil scan, dalam gram.')
                            ->suffix('gram')
                            ->numeric()
                            ->minValue(0)
                            ->maxValue(999999999.999)
                            ->step(0.001)
                            ->rules([
                                'nullable',
                                'numeric',
                                'decimal:0,3',
                                fn (Get $get): Closure => function (string $attribute, mixed $value, Closure $fail) use ($get): void {
                                    $minimumWeight = $get('minimum_weight');

                                    if (filled($value) !== filled($minimumWeight)) {
                                        $fail('Isi berat minimum dan maksimum secara bersamaan.');
                                    } elseif (filled($value) && (float) $value < (float) $minimumWeight) {
                                        $fail('Berat maksimum tidak boleh kurang dari berat minimum.');
                                    }
                                },
                            ]),
                        Select::make('status')
                            ->label('Status')
                            ->options([
                                'active' => 'Aktif',
                                'inactive' => 'Nonaktif',
                            ])
                            ->default('active')
                            ->required(),
                        Textarea::make('description')
                            ->label('Deskripsi')
                            ->maxLength(255)
                            ->columnSpanFull(),
                    ]),
            ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(
                fn (Builder $query): Builder => $query->withCount([
                    'products',
                    'buybackItems',
                    'buybackTransactions',
                    'transactionTargets',
                    'inspectionChecklists',
                ])
            )
            ->columns([
                TextColumn::make('type_name')
                    ->label('Nama jenis')
                    ->searchable()
                    ->sortable(),
                TextColumn::make('description')
                    ->label('Deskripsi')
                    ->limit(60)
                    ->placeholder('-'),
                TextColumn::make('minimum_weight')
                    ->label('Rentang berat (gram)')
                    ->formatStateUsing(fn (?string $state, GoldType $record): string => is_numeric($state)
                        && is_numeric($record->maximum_weight)
                        ? rtrim(rtrim(number_format((float) $state, 3, ',', '.'), '0'), ',').' – '
                            .rtrim(rtrim(number_format((float) $record->maximum_weight, 3, ',', '.'), '0'), ',')
                        : '—'),
                TextColumn::make('status')
                    ->label('Status')
                    ->badge(),
                TextColumn::make('usage_status')
                    ->label('Penggunaan data')
                    ->state(fn (GoldType $record): string => (
                        (int) $record->products_count > 0
                        || (int) $record->buyback_items_count > 0
                        || (int) $record->buyback_transactions_count > 0
                        || (int) $record->transaction_targets_count > 0
                        || (int) $record->inspection_checklists_count > 0
                    ) ? 'Sudah digunakan; tidak dapat dihapus.' : 'Belum digunakan'),
            ])
            ->filters([
                SelectFilter::make('status')
                    ->options([
                        'active' => 'Aktif',
                        'inactive' => 'Nonaktif',
                    ]),
            ])
            ->actions([
                EditAction::make(),
                DeleteAction::make()
                    ->visible(fn (GoldType $record): bool => (
                        (int) $record->products_count === 0
                        && (int) $record->buyback_items_count === 0
                        && (int) $record->buyback_transactions_count === 0
                        && (int) $record->transaction_targets_count === 0
                        && (int) $record->inspection_checklists_count === 0
                    )),
            ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListGoldTypes::route('/'),
            'create' => Pages\CreateGoldType::route('/create'),
            'edit' => Pages\EditGoldType::route('/{record}/edit'),
        ];
    }
}
