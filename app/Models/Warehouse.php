<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Warehouse extends Model
{
    use HasFactory;

    protected $fillable = ['name', 'code', 'status'];

    public function locations(): HasMany
    {
        return $this->hasMany(Location::class);
    }

    // Business rule: Prevent deletion if storage locations are attached
    protected static function booted()
    {
        static::deleting(function ($warehouse) {
            if ($warehouse->locations()->count() > 0) {
                throw new \Exception('Cannot delete warehouse containing storage locations.');
            }
        });
    }
}
