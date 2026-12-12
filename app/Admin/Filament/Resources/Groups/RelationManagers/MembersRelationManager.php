<?php

declare(strict_types=1);

namespace App\Admin\Filament\Resources\Groups\RelationManagers;

use App\Admin\AccessControl\GroupAdmin;
use App\Admin\Authorization\AdminGate;
use App\Admin\Filament\Concerns\AdminActions;
use App\Authorization\Contracts\AccessSubject;
use App\Authorization\Models\AccessGroup;
use App\Models\User;
use Filament\Actions\Action;
use Filament\Forms\Components\Select;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Model;

/** Membership through AccessControl::addMember()/removeMember() (audited, tenant-checked). */
class MembersRelationManager extends RelationManager
{
    protected static string $relationship = 'users';

    protected static ?string $title = 'Members';

    public static function canViewForRecord(Model $ownerRecord, string $pageClass): bool
    {
        return app(AdminGate::class)->can('groups.view', $ownerRecord);
    }

    public function table(Table $table): Table
    {
        $gate = app(AdminGate::class);
        $group = $this->getOwnerRecord();
        $canManage = fn (): bool => $gate->can('groups.manage', $group);

        return $table
            ->recordTitleAttribute('email')
            ->columns([
                TextColumn::make('name')->searchable(),
                TextColumn::make('email')->searchable(),
                TextColumn::make('pivot.created_at')->label('Member since')->dateTime(),
            ])
            ->headerActions([
                Action::make('addMember')->label('Add member')->visible($canManage)
                    ->schema([
                        Select::make('user_id')->label('User')->required()->searchable()
                            ->getSearchResultsUsing(fn (string $search): array => $this->candidates($search)),
                        AdminActions::reasonField(),
                    ])
                    ->action(function (array $data): void {
                        $user = $this->findUser($data['user_id'] ?? null);
                        $group = $this->getOwnerRecord();
                        if ($user !== null && $group instanceof AccessGroup) {
                            AdminActions::attempt(fn () => app(GroupAdmin::class)->addMember(AdminActions::admin(), AdminActions::reason($data), $group, $user), 'Member added');
                        }
                    }),
            ])
            ->recordActions([
                Action::make('remove')->color('danger')->requiresConfirmation()->visible($canManage)
                    ->schema([AdminActions::reasonField()])
                    ->action(function (Model $record, array $data): void {
                        $group = $this->getOwnerRecord();
                        if ($record instanceof AccessSubject && $group instanceof AccessGroup) {
                            AdminActions::attempt(fn () => app(GroupAdmin::class)->removeMember(AdminActions::admin(), AdminActions::reason($data), $group, $record), 'Member removed');
                        }
                    }),
            ]);
    }

    /**
     * Users of the group's tenant matching the search.
     *
     * @return array<int|string, string>
     */
    private function candidates(string $search): array
    {
        /** @var class-string<Model> $model */
        $model = config('admin-panel.user_model', User::class);
        $tenant = $this->getOwnerRecord()->getAttribute('tenant_id');
        $column = (string) config('abac.tenancy.subject_attribute', 'tenant_id');

        return $model::query()
            ->when($tenant === null, fn ($q) => $q->whereNull($column), fn ($q) => $q->where($column, $tenant))
            ->where(fn ($q) => $q->where('email', 'like', '%'.addcslashes($search, '%_\\').'%')->orWhere('name', 'like', '%'.addcslashes($search, '%_\\').'%'))
            ->limit(20)->pluck('email', 'id')->all();
    }

    private function findUser(mixed $id): (Model&AccessSubject)|null
    {
        /** @var class-string<Model> $model */
        $model = config('admin-panel.user_model', User::class);
        $user = is_scalar($id) ? $model::query()->find($id) : null;

        return $user instanceof AccessSubject ? $user : null;
    }
}
