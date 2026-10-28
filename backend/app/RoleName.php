<?php

namespace App;

enum RoleName: string
{
    case Root = 'root';
    case Administrator = 'administrator';
    case Manager = 'manager';
    case SalesAgent = 'sales_agent';
    case WarehouseOperator = 'warehouse_operator';
    case Accountant = 'accountant';
    case Viewer = 'viewer';

    public function teamSlug(): string
    {
        return match ($this) {
            self::Root => 'product', self::Administrator => 'store-administration',
            self::Manager => 'management', self::SalesAgent => 'sales',
            self::WarehouseOperator => 'warehouse', self::Accountant => 'accounting',
            self::Viewer => 'viewers',
        };
    }

    /** @return list<string> */
    public function permissions(): array
    {
        $operational = ['orders.view', 'orders.manage', 'customers.view', 'customers.manage',
            'catalog.view', 'catalog.manage', 'inventory.view', 'inventory.manage', 'reports.operations.view'];
        $financial = ['payments.view', 'payments.manage', 'expenses.view', 'expenses.manage',
            'refunds.view', 'refunds.manage', 'reports.financial.view'];

        return ['teams.own.view', ...match ($this) {
            self::Root => ['root.access', 'users.view', 'users.manage', ...$operational, ...$financial, 'shipments.view', 'shipments.manage'],
            self::Administrator => ['users.view', 'users.manage', ...$operational, ...$financial, 'shipments.view', 'shipments.manage'],
            self::Manager => $operational,
            self::SalesAgent => ['orders.view', 'orders.manage', 'customers.view', 'customers.manage'],
            self::WarehouseOperator => ['inventory.view', 'inventory.manage', 'shipments.view', 'shipments.manage'],
            self::Accountant => $financial,
            self::Viewer => [],
        }];
    }
}
