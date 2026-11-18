<?php

namespace Database\Seeders;

use App\Enums\Role;
use App\Models\User;
use Illuminate\Database\Seeder;

/**
 * One demo user per role (password: "password"). Safe to run repeatedly.
 */
class RoleUserSeeder extends Seeder
{
    public function run(): void
    {
        foreach (Role::cases() as $role) {
            $user = User::firstOrNew(['email' => str_replace('_', '.', $role->value).'@stockwise.test']);

            if (! $user->exists) {
                $user->name = $role->label();
                $user->password = 'password'; // hashed by the model cast
                $user->email_verified_at = now();
            }

            $user->role = $role; // not mass-assignable on purpose
            $user->save();
        }
    }
}
