<?php

namespace App\Filament\Resources;

use App\Filament\Resources\ChannelResource\Pages;
use App\Filament\Resources\Concerns\AuthorizesFilamentResource;
use App\Models\Channel;
use App\Models\Department;
use Filament\Forms\Components\Repeater;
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
use Illuminate\Validation\Rule;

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
                Section::make('Penugasan departemen')
                    ->description('Atur departemen yang dapat menggunakan channel ini dan status penugasannya.')
                    ->schema([
                        Repeater::make('department_assignments')
                            ->label('Departemen')
                            ->schema([
                                Select::make('department_id')
                                    ->label('Departemen')
                                    ->options(fn (): array => Department::query()
                                        ->orderBy('department_name')
                                        ->pluck('department_name', 'department_id')
                                        ->all())
                                    ->searchable()
                                    ->native(false)
                                    ->distinct()
                                    ->rules([Rule::exists('departments', 'department_id')])
                                    ->required(),
                                Select::make('status')
                                    ->label('Status penugasan')
                                    ->options([
                                        'active' => 'Aktif',
                                        'inactive' => 'Nonaktif',
                                    ])
                                    ->rules([Rule::in(['active', 'inactive'])])
                                    ->default('active')
                                    ->required(),
                            ])
                            ->columns(2)
                            ->default([])
                            ->addActionLabel('Tambah departemen')
                            ->reorderable(false)
                            ->columnSpanFull(),
                    ]),
            ]);
    }

    /**
     * @param  array<int, array{department_id: int|string, status: string}>  $assignments
     * @return array<int, array{status: string}>
     */
    public static function departmentAssignmentsForSync(array $assignments): array
    {
        return collect($assignments)
            ->mapWithKeys(fn (array $assignment): array => [
                (int) $assignment['department_id'] => ['status' => $assignment['status']],
            ])
            ->all();
    }

    /**
     * @return array<int, array{department_id: string, status: string}>
     */
    public static function departmentAssignmentsForForm(Channel $channel): array
    {
        return $channel->departments()
            ->orderBy('department_name')
            ->get()
            ->map(fn (Department $department): array => [
                'department_id' => (string) $department->department_id,
                'status' => $department->pivot->status,
            ])
            ->all();
    }

    public static function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query): Builder => $query->withCount('buybackTransactions'))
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
                    ->visible(fn (Channel $record): bool => (int) $record->buyback_transactions_count === 0),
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
