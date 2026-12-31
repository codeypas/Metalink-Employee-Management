<?php

namespace App\Console\Commands;

use App\Enums\Role;
use App\Models\ActivityLog;
use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\Password;

use function Laravel\Prompts\password;
use function Laravel\Prompts\text;

class CreateAdmin extends Command
{
    /**
     * @var string
     */
    protected $signature = 'hr:create-admin
        {--name= : Full name}
        {--email= : Work email}
        {--role=super_admin : super_admin or hr_admin}';

    /**
     * @var string
     */
    protected $description = 'Create the first administrator account (no default passwords are ever seeded)';

    public function handle(): int
    {
        $role = Role::tryFrom((string) $this->option('role'));
        if (! $role || ! $role->isAdmin()) {
            $this->error('The role must be super_admin or hr_admin.');

            return self::FAILURE;
        }

        $name = $this->option('name') ?: text('Full name', required: true);
        $email = Str::lower($this->option('email') ?: text('Work email', required: true));
        $generated = ! $this->input->isInteractive();
        $secret = $generated ? Str::password(16) : password('Password', required: true, hint: 'At least 10 characters, with letters and numbers');

        $validator = Validator::make(
            ['name' => $name, 'email' => $email, 'password' => $secret],
            ['name' => ['required', 'string', 'max:255'], 'email' => ['required', 'email', 'unique:users,email'], 'password' => [Password::defaults()]],
        );

        if ($validator->fails()) {
            foreach ($validator->errors()->all() as $error) {
                $this->error($error);
            }

            return self::FAILURE;
        }

        $user = User::query()->create([
            'name' => $name,
            'email' => $email,
            'password' => $secret,
            'role' => $role,
            'employee_code' => User::nextEmployeeCode(),
            'job_title' => $role->label(),
            'join_date' => today(),
            'employment_type' => 'full_time',
            'contract_hours' => 40,
            'status' => 'active',
        ]);
        $user->forceFill(['email_verified_at' => now()])->save();
        ActivityLog::record('employee.created', $user, ['via' => 'console']);

        $this->info("{$role->label()} {$email} created.");
        if ($generated) {
            $this->warn("Temporary password (shown once): {$secret}");
            $this->line('Sign in and change it from My profile.');
        }

        return self::SUCCESS;
    }
}
