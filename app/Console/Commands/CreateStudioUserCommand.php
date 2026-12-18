<?php

namespace App\Console\Commands;

use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rules\Password;

class CreateStudioUserCommand extends Command
{
    protected $signature = 'studio:user:create
        {--first_name= : User first name}
        {--surname= : User surname}
        {--email= : User email address}
        {--force_number= : Force number}
        {--phone_number= : Phone number}
        {--role=PHOTOGRAPHER : User role ADMIN|PHOTOGRAPHER}
        {--is_active=1 : Whether the user is active}';

    protected $description = 'Create a user that matches the studio users schema';

    public function handle(): int
    {
        $firstName = trim((string) $this->option('first_name'));
        $surname = trim((string) $this->option('surname'));
        $email = trim((string) $this->option('email'));

        if ($firstName === '' || $surname === '' || $email === '') {
            $this->error('The following options are required: --first_name, --surname, --email');

            return self::FAILURE;
        }

        if (mb_strlen($firstName) > 100 || mb_strlen($surname) > 100) {
            $this->error('First and last names must be no more than 100 characters.');

            return self::FAILURE;
        }

        if (! filter_var($email, FILTER_VALIDATE_EMAIL) || mb_strlen($email) > 255) {
            $this->error('A valid email address of no more than 255 characters is required.');

            return self::FAILURE;
        }

        $email = mb_strtolower($email);

        if (User::query()->where('email', $email)->exists()) {
            $this->error("A user with the email {$email} already exists.");

            return self::FAILURE;
        }

        $role = strtoupper((string) $this->option('role'));
        if (! in_array($role, ['ADMIN', 'PHOTOGRAPHER'], true)) {
            $this->error('Role must be either ADMIN or PHOTOGRAPHER.');

            return self::FAILURE;
        }

        if (! $this->input->isInteractive()) {
            $this->error('User creation requires an interactive session to safely enter a password.');

            return self::FAILURE;
        }

        $password = (string) $this->secret('Password');

        if ($password !== (string) $this->secret('Confirm password')) {
            $this->error('The passwords do not match.');

            return self::FAILURE;
        }

        if (! Validator::make(['password' => $password], ['password' => Password::defaults()])->passes()) {
            $this->error('Password must be at least 16 characters and include upper- and lowercase letters, a number, and a symbol.');

            return self::FAILURE;
        }

        $forceNumber = trim((string) $this->option('force_number'));
        if (mb_strlen($forceNumber) > 50) {
            $this->error('Force number must be no more than 50 characters.');

            return self::FAILURE;
        }

        $phoneNumber = trim((string) $this->option('phone_number'));
        if ($phoneNumber !== '' && (
            mb_strlen($phoneNumber) > 50
            || ! preg_match('/^(?:\+263|00263|0)7[1-8]\d{7}$/', $phoneNumber)
        )) {
            $this->error('Phone number must be a valid Zimbabwe mobile number.');

            return self::FAILURE;
        }

        $isActive = filter_var($this->option('is_active'), FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE);
        if ($isActive === null) {
            $this->error('--is_active must be true or false.');

            return self::FAILURE;
        }

        // The model's "hashed" cast hashes the password.
        $user = User::query()->create([
            'force_number' => $forceNumber ?: null,
            'first_name' => $firstName,
            'surname' => $surname,
            'email' => $email,
            'phone_number' => $phoneNumber ?: null,
            'role' => $role,
            'password' => $password,
            'is_active' => $isActive,
        ]);

        $this->info("User created successfully: {$user->email}");

        return self::SUCCESS;
    }
}
