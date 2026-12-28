<?php

namespace Database\Seeders;

use App\Enums\Permission;
use App\Enums\Role;
use Illuminate\Database\Seeder;
use Spatie\Permission\Models\Permission as PermissionModel;
use Spatie\Permission\Models\Role as RoleModel;
use Spatie\Permission\PermissionRegistrar;

class RoleSeeder extends Seeder
{
    /**
     * New roles get their defaults. Existing roles only receive newly added permissions,
     * so changes made in the application are kept. Super Admin always has everything.
     */
    public function run(): void
    {
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        $added = [];

        foreach (Permission::cases() as $permission) {
            if (PermissionModel::findOrCreate($permission->value, 'web')->wasRecentlyCreated) {
                $added[] = $permission->value;
            }
        }

        foreach (Role::cases() as $role) {
            $model = RoleModel::findOrCreate($role->value, 'web');
            $defaults = array_column($this->permissionsFor($role), 'value');

            if ($model->wasRecentlyCreated || $role === Role::SuperAdmin) {
                $model->syncPermissions($defaults);
            } else {
                $model->givePermissionTo(array_intersect($defaults, $added));
            }
        }
    }

    /**
     * @return array<int, Permission>
     */
    private function permissionsFor(Role $role): array
    {
        $view = [
            Permission::CustomersView,
            Permission::ProductsView,
            Permission::OrdersView,
        ];
        $operate = [
            Permission::OrdersCreate,
            Permission::OrdersUpdate,
            Permission::RestaurantView,
            Permission::RestaurantOperate,
            Permission::KtvView,
            Permission::KtvOperate,
            Permission::GroceryView,
            Permission::GroceryOperate,
        ];

        return match ($role) {
            Role::SuperAdmin => Permission::cases(),
            Role::Admin => $this->except([
                Permission::RolesCreate,
                Permission::RolesUpdate,
                Permission::RolesDelete,
            ]),
            Role::Manager => $this->except([
                Permission::UsersCreate,
                Permission::UsersUpdate,
                Permission::UsersDelete,
                Permission::UsersAssignRoles,
                Permission::RolesView,
                Permission::RolesCreate,
                Permission::RolesUpdate,
                Permission::RolesDelete,
                Permission::CustomersDelete,
                Permission::CustomersManageCreditLimit,
                Permission::CustomersApproveCredit,
                Permission::ProductsDelete,
                Permission::PurchasesDelete,
                Permission::ReportsViewAuditLogs,
            ]),
            Role::Cashier => [...$view, ...$operate, Permission::CustomersCreate, Permission::PaymentsView, Permission::PaymentsCreate],
            Role::Staff => [...$view, ...$operate, Permission::InventoryView, Permission::InventoryRecordUsage],
            Role::Accountant => [
                ...$view,
                Permission::InventoryView,
                Permission::PurchasesView,
                Permission::PaymentsView,
                Permission::PaymentsCreate,
                Permission::ReportsView,
                Permission::ReportsViewFinancial,
                Permission::ReportsViewAuditLogs,
                Permission::ReportsExport,
            ],
        };
    }

    /**
     * @param  array<int, Permission>  $excluded
     * @return array<int, Permission>
     */
    private function except(array $excluded): array
    {
        return array_filter(Permission::cases(), fn (Permission $permission): bool => ! in_array($permission, $excluded, true));
    }
}
