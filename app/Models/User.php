<?php

namespace App\Models;

// use Illuminate\Contracts\Auth\MustVerifyEmail;
use App\Enums\Role;
use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;

#[Fillable(['name', 'email', 'password'])]
#[Hidden(['password', 'remember_token'])]
class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, Notifiable;

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'role' => Role::class,
        ];
    }

    /**
     * True when the user holds any of the given roles (Role cases or their string values).
     * A user with no role (NULL) never matches.
     */
    public function hasRole(Role|string ...$roles): bool
    {
        if ($this->role === null) {
            return false;
        }

        foreach ($roles as $role) {
            $role = $role instanceof Role ? $role : Role::tryFrom($role);

            if ($role === $this->role) {
                return true;
            }
        }

        return false;
    }
    public function canManageProducts(): bool
{
    return $this->hasRole(
        Role::Admin,
        Role::WarehouseStaff,
        Role::ProcurementOfficer
    );
}

    /** Feature 7: create/edit/activate suppliers and manage their products. */
    public function canManageSuppliers(): bool
    {
        return $this->hasRole(Role::Admin, Role::ProcurementOfficer);
    }

    /** Feature 7: read-only access (Auditor can view but not change). */
    public function canViewSuppliers(): bool
    {
        return $this->hasRole(Role::Admin, Role::ProcurementOfficer, Role::Auditor);
    }

    public function canManagePurchaseOrders(): bool
    {
        return $this->hasRole(Role::Admin, Role::ProcurementOfficer);
    }

    public function canViewPurchaseOrders(): bool
    {
        return $this->canManagePurchaseOrders() || $this->hasRole(Role::Approver, Role::SeniorManager, Role::Auditor);
    }

    /** Feature 12: see inspections. Recording and releasing needs canManageLedger(). */
    public function canViewInspections(): bool
    {
        return $this->canManageLedger() || $this->canViewPurchaseOrders();
    }

    /** Feature 22: create/edit/deactivate budgets and configure approval thresholds. */
    public function canManageBudgets(): bool
    {
        return $this->hasRole(Role::Admin, Role::Approver);
    }

    /** Feature 22: view budgets and the overview. */
    public function canViewBudgets(): bool
    {
        return $this->hasRole(Role::Admin, Role::Approver, Role::ProcurementOfficer, Role::Auditor);
    }

    /** Feature 3: post manual ledger entries and reversals. */
    public function canManageLedger(): bool
    {
        return $this->hasRole(Role::Admin, Role::WarehouseStaff);
    }

    /** Feature 3: view ledger entries and stock on hand (read-only). */
    public function canViewLedger(): bool
    {
        return $this->hasRole(Role::Admin, Role::WarehouseStaff, Role::Auditor, Role::Approver);
    }

    public function canViewStockAvailability(): bool
    {
        return $this->hasRole(
            Role::Admin,
            Role::WarehouseStaff,
            Role::ProcurementOfficer,
            Role::Approver,
            Role::SeniorManager,
            Role::Auditor,
        );
    }

    public function canManageAlerts(): bool
    {
        return $this->hasRole(Role::Admin, Role::WarehouseStaff, Role::ProcurementOfficer);
    }

    public function canViewAlerts(): bool
    {
        return $this->hasRole(
            Role::Admin,
            Role::WarehouseStaff,
            Role::ProcurementOfficer,
            Role::Approver,
            Role::SeniorManager,
            Role::Auditor,
        );
    }
}
