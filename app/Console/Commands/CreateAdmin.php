<?php

namespace App\Console\Commands;

use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rules\Password;

class CreateAdmin extends Command
{
    protected $signature = 'admin:create';

    protected $description = 'Securely create an active administrator account';

    public function handle(): int
    {
        if (! $this->input->isInteractive()) {
            $this->error('Run admin:create interactively to enter a password securely.');

            return self::FAILURE;
        }
        $name = $this->ask('Name');
        $email = $this->ask('Email');
        $password = $this->secret('Password (12+ characters, upper/lowercase and a number)', false);
        $confirmation = $this->secret('Confirm password', false);
        $data = ['name' => $name, 'email' => is_string($email) ? mb_strtolower(trim($email)) : $email, 'password' => $password, 'password_confirmation' => $confirmation];
        $validator = Validator::make($data, [
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'email', 'max:255', 'unique:users,email'],
            'password' => ['required', 'string', 'max:255', 'confirmed', Password::min(12)->mixedCase()->numbers()],
        ]);
        if ($validator->fails()) {
            foreach ($validator->errors()->all() as $error) {
                $this->error($error);
            }

            return self::FAILURE;
        }
        User::create(['name' => $name, 'email' => $data['email'], 'password' => $password, 'role' => User::ROLE_ADMIN, 'active' => true]);
        $this->info('Administrator created successfully.');

        return self::SUCCESS;
    }
}
