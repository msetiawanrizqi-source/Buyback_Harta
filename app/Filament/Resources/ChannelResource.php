<?php

namespace App\Filament\Resources;

use App\Filament\Resources\ChannelResource\Pages;
use App\Filament\Resources\Concerns\AuthorizesFilamentResource;
use App\Models\Channel;
use Filament\Forms\Components\Section;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Form;
use Filament\Resources\Resource;
use Filament\Tables\Actions\DeleteAction;
use Filament\Tables\Actions\EditAction;
use Filament\Tables\Actions\ViewAction;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

class ChannelResource extends Resource
{
    use AuthorizesFilamentResource;

    protected static string $permissionPrefix = 'channels';

    protected static ?string $model = Channel::class;

    protected static ?string $navigationIcon = 'heroicon-o-building-storefront';

    protected static ?string $navigationGroup = 'Data Master';

    protected static ?string $navigationLabel = 'Channel';

    protected static ?int $navigationSort = 3;

    public static function form(Form $form): Form
    {
        return $form
            ->schema([
                Section::make('Data channel')
                    ->columns(2)
                    ->schema([
                        TextInput::make('channel_name')
                            ->label('Nama channel')
                            ->maxLength(100)
                            ->unique(ignoreRecord: true)
                            ->required(),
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
            ->modifyQueryUsing(fn (Builder $query): Builder => $query->withCount([
                'buybackTransactions',
                'departmentMappings',
            ]))
            ->columns([
                TextColumn::make('channel_name')
                    ->label('Nama channel')
                    ->searchable()
                    ->sortable(),
                TextColumn::make('description')
                    ->label('Deskripsi')
                    ->limit(60)
                    ->placeholder('-'),
                TextColumn::make('buyback_transactions_count')
                    ->label('Transaksi')
                    ->numeric(),
                TextColumn::make('status')
                    ->label('Status')
                    ->badge(),
                TextColumn::make('usage_status')
                    ->label('Penggunaan data')
                    ->state(fn (Channel $record): string => (
                        (int) $record->buyback_transactions_count > 0
                        || (int) $record->department_mappings_count > 0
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
                ViewAction::make(),
                EditAction::make(),
                DeleteAction::make()
                    ->visible(fn (Channel $record): bool => (int) $record->buyback_transactions_count === 0
                        && (int) $record->department_mappings_count === 0),
            ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListChannels::route('/'),
            'create' => Pages\CreateChannel::route('/create'),
            'edit' => Pages\EditChannel::route('/{record}/edit'),
        ];
    }
}
