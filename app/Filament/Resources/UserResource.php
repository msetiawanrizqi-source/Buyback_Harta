<?php

namespace App\Filament\Resources;

use App\Filament\Resources\Concerns\AuthorizesFilamentResource;
use App\Filament\Resources\UserResource\Pages;
use App\Models\User;
use Filament\Forms\Components\CheckboxList;
use Filament\Forms\Components\Section;
use Filament\Forms\Components\Select;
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

class UserResource extends Resource
{
    use AuthorizesFilamentResource;

    protected static string $permissionPrefix = 'users';

    protected static ?string $model = User::class;

    protected static ?string $navigationIcon = 'heroicon-o-users';

    protected static ?string $navigationGroup = 'Manajemen Akses';

    protected static ?string $navigationLabel = 'Pengguna';

    protected static ?int $navigationSort = 3;

    public static function form(Form $form): Form
    {
        return $form
            ->schema([
                Section::make('Data pengguna')
                    ->columns(2)
                    ->schema([
                        TextInput::make('full_name')
                            ->label('Nama lengkap')
                            ->maxLength(150)
                            ->required(),
                        TextInput::make('email')
                            ->label('Email')
                            ->email()
                            ->maxLength(191)
                            ->unique(ignoreRecord: true)
                            ->required(),
                        Select::make('department_id')
                            ->label('Departemen')
                            ->relationship('department', 'department_name')
                            ->searchable()
                            ->preload()
                            ->required(),
                        CheckboxList::make('roles')
                            ->label('Role')
                            ->relationship(
                                titleAttribute: 'name',
                                modifyQueryUsing: fn (Builder $query): Builder => $query->where('status', 'active'),
                            )
                            ->visible(fn (): bool => auth()->user()?->can('users.assign-roles') ?? false)
                            ->dehydrated(fn (): bool => auth()->user()?->can('users.assign-roles') ?? false)
                            ->columns(2)
                            ->required(fn (string $operation): bool => $operation === 'create'
                                && (auth()->user()?->can('users.assign-roles') ?? false)),
                        TextInput::make('password_hash')
                            ->label('Password')
                            ->password()
                            ->revealable()
                            ->minLength(12)
                            ->maxLength(255)
                            ->required(fn (string $operation): bool => $operation === 'create')
                            ->dehydrated(fn (?string $state): bool => filled($state)),
                        Select::make('status')
                            ->label('Status')
                            ->options([
                                'active' => 'Aktif',
                                'inactive' => 'Nonaktif',
                            ])
                            ->default('active')
                            ->required(),
                    ]),
            ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(
                fn (Builder $query): Builder => $query
                    ->with(['department', 'role', 'roles'])
                    ->withCount(['buybackTransactions', 'inspections'])
            )
            ->columns([
                TextColumn::make('full_name')
                    ->label('Nama lengkap')
                    ->searchable()
                    ->sortable(),
                TextColumn::make('email')
                    ->label('Email')
                    ->searchable(),
                TextColumn::make('department.department_name')
                    ->label('Departemen'),
                TextColumn::make('roles.name')
                    ->label('Role')
                    ->badge()
                    ->separator(','),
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
                    ->visible(fn (User $record): bool => (int) $record->buyback_transactions_count === 0
                        && (int) $record->inspections_count === 0),
            ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListUsers::route('/'),
            'create' => Pages\CreateUser::route('/create'),
            'edit' => Pages\EditUser::route('/{record}/edit'),
        ];
    }
}
