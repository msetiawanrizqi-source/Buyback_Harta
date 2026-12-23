<?php

namespace App\Filament\Resources;

use App\Filament\Resources\Concerns\AuthorizesFilamentResource;
use App\Filament\Resources\DepartmentResource\Pages;
use App\Models\Department;
use Filament\Forms\Components\Section;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Form;
use Filament\Resources\Resource;
use Filament\Tables\Actions\DeleteAction;
use Filament\Tables\Actions\EditAction;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

class DepartmentResource extends Resource
{
    use AuthorizesFilamentResource;

    protected static string $permissionPrefix = 'departments';

    protected static ?string $model = Department::class;

    protected static ?string $navigationIcon = 'heroicon-o-building-office-2';

    protected static ?string $navigationGroup = 'Manajemen Akses';

    protected static ?string $navigationLabel = 'Departemen';

    protected static ?int $navigationSort = 1;

    public static function form(Form $form): Form
    {
        return $form
            ->schema([
                Section::make('Data departemen')
                    ->columns(2)
                    ->schema([
                        TextInput::make('department_name')
                            ->label('Nama departemen')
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
                    ]),
            ]);
    }

    public static function canDelete(Model $record): bool
    {
        return auth()->user()?->isAdministrator() === true
            && $record instanceof Department
            && $record->canBeDeleted();
    }

    public static function canDeleteAny(): bool
    {
        return auth()->user()?->isAdministrator() ?? false;
    }

    public static function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query): Builder => $query->withCount('users'))
            ->columns([
                TextColumn::make('department_name')
                    ->label('Nama departemen')
                    ->searchable()
                    ->sortable(),
                TextColumn::make('users_count')
                    ->label('Pengguna')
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
                EditAction::make(),
                DeleteAction::make()
                    ->visible(fn (Department $record): bool => static::canDelete($record)),
            ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => Pages\ListDepartments::route('/'),
            'create' => Pages\CreateDepartment::route('/create'),
            'edit' => Pages\EditDepartment::route('/{record}/edit'),
        ];
    }
}
