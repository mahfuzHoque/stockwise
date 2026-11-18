<?php

namespace App\Models\Procurement;

use Illuminate\Database\Eloquent\Model;

/**
 * Feature 22 - approval tiers.
 *
 * A PO whose total is at or above min_amount needs a user holding required_role.
 * When several tiers match, the one with the highest min_amount wins.
 */
class ApprovalThreshold extends Model
{
    public const ROLE_APPROVER = 'approver';

    public const ROLE_SENIOR_MANAGER = 'senior_manager';

    /** Allowed values for required_role => label. */
    public const ROLES = [
        self::ROLE_APPROVER => 'Approver / Manager',
        self::ROLE_SENIOR_MANAGER => 'Senior Manager',
    ];

    protected $fillable = ['min_amount', 'required_role'];

    protected function casts(): array
    {
        return [
            'min_amount' => 'decimal:2',
        ];
    }

    public function roleLabel(): string
    {
        return self::ROLES[$this->required_role] ?? $this->required_role;
    }

    /**
     * The tier that applies to a PO total (highest min_amount <= total), or null
     * when the total is below every threshold.
     */
    public static function tierFor(string|int|float $total): ?self
    {
        return static::query()
            ->where('min_amount', '<=', Budget::normalize($total))
            ->orderByDesc('min_amount')
            ->first();
    }

    /** The most senior tier (highest min_amount), or null when none are configured. */
    public static function highestTier(): ?self
    {
        return static::query()->orderByDesc('min_amount')->first();
    }
}
