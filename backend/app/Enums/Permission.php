<?php

namespace App\Enums;

enum Permission: string
{
    case UsersView = 'users.view';
    case UsersCreate = 'users.create';
    case UsersUpdate = 'users.update';
    case UsersDelete = 'users.delete';
    case UsersAssignRoles = 'users.assign_roles';

    case RolesView = 'roles.view';
    case RolesCreate = 'roles.create';
    case RolesUpdate = 'roles.update';
    case RolesDelete = 'roles.delete';

    case CustomersView = 'customers.view';
    case CustomersCreate = 'customers.create';
    case CustomersUpdate = 'customers.update';
    case CustomersDelete = 'customers.delete';
    case CustomersManageCreditLimit = 'customers.manage_credit_limit';
    case CustomersApproveCredit = 'customers.approve_credit';

    case ProductsView = 'products.view';
    case ProductsCreate = 'products.create';
    case ProductsUpdate = 'products.update';
    case ProductsDelete = 'products.delete';
    case ProductsManagePrices = 'products.manage_prices';

    case InventoryView = 'inventory.view';
    case InventoryAdjust = 'inventory.adjust';
    case InventoryRecordUsage = 'inventory.record_usage';

    case PurchasesView = 'purchases.view';
    case PurchasesCreate = 'purchases.create';
    case PurchasesUpdate = 'purchases.update';
    case PurchasesDelete = 'purchases.delete';
    case PurchasesReceive = 'purchases.receive';
    case PurchasesCancel = 'purchases.cancel';
    case PurchasesReturn = 'purchases.return';

    case OrdersView = 'orders.view';
    case OrdersCreate = 'orders.create';
    case OrdersUpdate = 'orders.update';
    case OrdersCancel = 'orders.cancel';
    case OrdersVoid = 'orders.void';
    case OrdersDiscount = 'orders.discount';

    case PaymentsView = 'payments.view';
    case PaymentsCreate = 'payments.create';
    case PaymentsReverse = 'payments.reverse';

    case RestaurantView = 'restaurant.view';
    case RestaurantOperate = 'restaurant.operate';
    case RestaurantManageMenu = 'restaurant.manage_menu';
    case RestaurantManageTables = 'restaurant.manage_tables';

    case KtvView = 'ktv.view';
    case KtvOperate = 'ktv.operate';
    case KtvManageRooms = 'ktv.manage_rooms';
    case KtvManageCompanions = 'ktv.manage_companions';

    case GroceryView = 'grocery.view';
    case GroceryOperate = 'grocery.operate';
    case GroceryManage = 'grocery.manage';

    case ReportsView = 'reports.view';
    case ReportsViewFinancial = 'reports.view_financial';
    case ReportsViewAuditLogs = 'reports.view_audit_logs';
    case ReportsExport = 'reports.export';
}
