<?php

namespace LaraSlice\Slices\Roles\Services;

use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use LaraSlice\Core\Audit\AuditLogger;
use LaraSlice\Core\Base\BaseSliceService;
use LaraSlice\Core\Contracts\IBusinessObject;
use LaraSlice\Core\Security\Access;
use LaraSlice\Slices\Audit\AuditEvents;
use LaraSlice\Slices\Roles\Contracts\RoleFormBusinessObject;
use LaraSlice\Slices\Roles\Contracts\RoleListingBusinessObject;
use LaraSlice\Slices\Roles\Models\Permission;
use LaraSlice\Slices\Roles\Models\Role;

class RoleSliceService extends BaseSliceService
{
    protected function getModelClass(): string
    {
        return Role::class;
    }

    protected function newQuery(): Builder
    {
        // Listing rows show both counts; load them in the listing query
        return parent::newQuery()->withCount(['users', 'permissions'])->with('permissions');
    }

    protected function mapToForm(Model $model): IBusinessObject
    {
        /** @var Role $model */
        $form = new RoleFormBusinessObject;
        $form->id = $model->id;
        $form->name = $model->name;
        $form->slug = $model->slug;
        $form->description = $model->description;

        $permIds = $model->permissions ? $model->permissions->pluck('id')->toArray() : [];
        if (self::isSuperRole($model->slug) && empty($permIds) && class_exists(Permission::class)) {
            $permIds = Permission::pluck('id')->toArray();
        }
        $form->permissions = $permIds;
        $form->permissionIds = $permIds;

        return $form;
    }

    protected function mapToListing(Model $model): IBusinessObject
    {
        /** @var Role $model */
        $listing = new RoleListingBusinessObject;
        $listing->id = $model->id;
        $listing->name = $model->name;
        $listing->slug = $model->slug;
        $listing->description = $model->description;
        $listing->usersCount = (int) ($model->users_count ?? $model->users()->count());
        $listing->permissionsCount = (int) ($model->permissions_count ?? $model->permissions()->count());
        $listing->createdAt = $model->created_at ? $model->created_at->toIso8601String() : null;

        return $listing;
    }

    protected function beforeSave(IBusinessObject $form, Model $model, bool $isNew): void
    {
        /** @var RoleFormBusinessObject $form */
        /** @var Role $model */
        if (empty($form->slug)) {
            $model->slug = Str::slug($form->name);
        } else {
            $model->slug = Str::slug($form->slug);
        }
    }

    protected function afterSave(IBusinessObject $form, Model $model, bool $isNew): void
    {
        /** @var RoleFormBusinessObject $form */
        /** @var Role $model */
        $scopes = request()->input('permission_scopes', []);

        // The permission_type_id pivot column is optional (see the
        // Roles form view): only attach it where the schema has it.
        $hasScopeColumn = Schema::hasColumn('permission_role', 'permission_type_id');

        if (! empty($scopes) && is_array($scopes)) {
            $syncData = [];
            foreach ($scopes as $pId => $scopeId) {
                $sId = (int) $scopeId;
                if ($sId !== 5) { // 5 is 'none'
                    $syncData[(int) $pId] = $hasScopeColumn ? ['permission_type_id' => $sId] : [];
                }
            }
            if (method_exists($model, 'permissions')) {
                $model->permissions()->sync($syncData);
            }
            $this->auditPermissionChange($model, array_map('intval', array_keys($syncData)));

            return;
        }

        $permList = ! empty($form->permissions) ? $form->permissions : (! empty($form->permissionIds) ? $form->permissionIds : []);

        if (self::isSuperRole($model->slug) && empty($permList) && class_exists(Permission::class)) {
            $permList = Permission::pluck('id')->toArray();
        }

        if (method_exists($model, 'permissions')) {
            $syncData = [];
            foreach ((array) $permList as $pId) {
                $syncData[(int) $pId] = $hasScopeColumn ? ['permission_type_id' => 4] : []; // Default 'all'
            }
            $model->permissions()->sync($syncData);
            $this->auditPermissionChange($model, array_map('intval', array_keys($syncData)));
        }
    }

    /**
     * B7 security-event matrix: a role's permission set change is
     * a permission change on the trail (inside save()'s
     * transaction, so it commits atomically with it).
     */
    private function auditPermissionChange(Model $model, array $permissionIds): void
    {
        AuditLogger::record([
            'slice' => 'roles',
            'action' => AuditEvents::PERMISSION_CHANGED,
            'entity_type' => 'role',
            'entity_id' => $model->getKey(),
            'metadata' => ['permission_ids' => $permissionIds, 'change' => 'permission_set'],
        ]);
    }

    /**
     * The platform (super) role slugs. Both are guarded identically
     * everywhere in this service (audit B11): the rules that have
     * always protected `super-admin` apply to `super-dev` alike.
     *
     * @return array<int, string>
     */
    public static function superRoleSlugs(): array
    {
        return [Access::SUPER_ADMIN_ROLE, Access::SUPER_DEV_ROLE];
    }

    public static function isSuperRole(?string $slug): bool
    {
        return $slug !== null && in_array($slug, self::superRoleSlugs(), true);
    }

    protected function validate(IBusinessObject $form): void
    {
        /** @var RoleFormBusinessObject $form */
        $this->guardSuperRoleSave($form);
    }

    /**
     * Super-role guard (audit B11) — the single source both the web
     * and API controllers funnel through via save():
     *
     * - Editing a role that IS a super role — including renaming an
     *   ordinary role TO a super slug or a super role AWAY from one —
     *   requires the actor to hold that very super role. Holding the
     *   other super role alone is not enough: this mirrors
     *   UserSliceService::guardRoleAssignment(), where only a
     *   super-admin may modify a super-admin account and only a
     *   super-dev a super-dev account.
     * - Creating a NEW super role requires holding at least one
     *   super role (a stricter same-role rule could never be
     *   satisfied: the slug is unique, so a same-slug role the
     *   actor could hold cannot coexist with the create).
     * - Ordinary (non-super) roles are unaffected.
     * - Console commands and seeders run without an actor and are
     *   exempt, exactly as in the user guard (provisioning creates
     *   the super roles before any actor can hold them).
     */
    protected function guardSuperRoleSave(RoleFormBusinessObject $form): void
    {
        $actor = auth()->user();

        if (! $actor) {
            return;
        }

        if (! empty($form->id)) {
            $existing = Role::find($form->id);
            if ($existing && self::isSuperRole($existing->slug)) {
                $this->assertActorHoldsSuperRole($actor, (string) $existing->slug);
            }
        }

        $effectiveSlug = Str::slug((string) ($form->slug ?: $form->name));
        if (self::isSuperRole($effectiveSlug)) {
            if (empty($form->id)) {
                // Create: any super holder may provision a super role.
                if (! Access::isSuperAdmin($actor) && ! Access::isSuperDev($actor)) {
                    throw new AuthorizationException("Only a super-admin or super-dev can create the {$effectiveSlug} role.");
                }
            } else {
                $this->assertActorHoldsSuperRole($actor, $effectiveSlug);
            }
        }
    }

    private function assertActorHoldsSuperRole(mixed $actor, string $slug): void
    {
        $allowed = $slug === Access::SUPER_DEV_ROLE
            ? Access::isSuperDev($actor)
            : Access::isSuperAdmin($actor);

        if (! $allowed) {
            throw new AuthorizationException("Only a {$slug} can create or modify the {$slug} role.");
        }
    }

    protected function beforeDelete(Model $model): void
    {
        /** @var Role $model */
        // System protection is absolute (it predates B11 for
        // super-admin and now covers super-dev symmetrically):
        // neither super role can be deleted by anyone, not even by
        // an actor holding that role.
        if ($model->slug === Access::SUPER_ADMIN_ROLE) {
            throw new \DomainException('The Super Administrator role is system-protected and cannot be deleted.');
        }
        if ($model->slug === Access::SUPER_DEV_ROLE) {
            throw new \DomainException('The Platform Developer role is system-protected and cannot be deleted.');
        }
    }

    protected function applySearch(Builder $query, string $search): void
    {
        $query->where(function ($q) use ($search) {
            $q->where('name', 'LIKE', "%{$search}%")
                ->orWhere('slug', 'LIKE', "%{$search}%");
        });
    }
}
