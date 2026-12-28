<?php

namespace App\Console\Commands;

use App\Enums\Role;
use App\Models\User;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rules\Password;
use Spatie\Permission\Models\Role as RoleModel;

use function Laravel\Prompts\password;
use function Laravel\Prompts\text;

#[Signature('app:create-super-admin')]
#[Description('Create a Super Admin account')]
class CreateSuperAdmin extends Command
{
    public function handle(): int
    {
        if (RoleModel::where('name', Role::SuperAdmin->value)->doesntExist()) {
            $this->error('Roles are missing. Run php artisan db:seed first.');

            return self::FAILURE;
        }

        $data = [
            'name' => text('Name', required: true),
            'email' => text('Email', required: true),
            'password' => password('Password (at least 12 characters)', required: true),
            'password_confirmation' => password('Confirm password', required: true),
        ];

        $validator = Validator::make($data, [
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'email', 'max:255', 'unique:users'],
            'password' => ['required', 'confirmed', Password::min(12)],
        ]);

        if ($validator->fails()) {
            foreach ($validator->errors()->all() as $error) {
                $this->error($error);
            }

            return self::FAILURE;
        }

        User::create($validator->safe()->only(['name', 'email', 'password']))->assignRole(Role::SuperAdmin->value);
        $this->info('Super Admin created.');

        return self::SUCCESS;
    }
}
