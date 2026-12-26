<?php

namespace App\Enums;

/**
 * The StockWise user roles. Stored as a string in users.role.
 */
enum Role: string
{
    case Admin = 'admin';
    case WarehouseStaff = 'warehouse_staff';
    case ProcurementOfficer = 'procurement_officer';
    case Approver = 'approver';
    case SeniorManager = 'senior_manager';
    case Auditor = 'auditor';

    public function label(): string
    {
        return match ($this) {
            self::Admin => 'Admin',
            self::WarehouseStaff => 'Warehouse Staff',
            self::ProcurementOfficer => 'Procurement Officer',
            self::Approver => 'Approver / Manager',
            self::SeniorManager => 'Senior Manager',
            self::Auditor => 'Auditor (read-only)',
        };
    }
}
