<?php

namespace App\Console\Commands;

use App\Enums\Role;
use App\Models\User;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;

use function Laravel\Prompts\password;
use function Laravel\Prompts\select;
use function Laravel\Prompts\text;

/**
 * Public sign-up is closed (HR creates the accounts), so this is how a new login is made:
 *
 *   php artisan hris:user                      (asks for everything)
 *   php artisan hris:user dewi@company.co.id --name="Dewi Lestari" --role=hr
 *
 * The password is always typed in (never passed as an option, so it doesn't end up in the
 * shell history). The address is marked as verified, because HR created it.
 */
#[Signature('hris:user {email? : Work email} {--name= : Full name} {--role= : admin, hr or viewer}')]
#[Description('Create a login for an HR user, or change the role of an existing one')]
class CreateHrisUser extends Command
{
    public function handle(): int
    {
        $email = strtolower(trim((string) ($this->argument('email') ?? text('Work email', required: true))));
        $existing = User::where('email', $email)->first();

        $role = $this->option('role') !== null ? strtolower(trim((string) $this->option('role'))) : select(
            'Role',
            collect(Role::cases())->mapWithKeys(fn (Role $r) => [$r->value => $r->label()])->all(),
            default: $existing?->role->value ?? Role::Hr->value,
        );

        if (! Role::tryFrom((string) $role)) {
            $this->error('The role must be admin, hr or viewer.');

            return self::FAILURE;
        }

        if ($existing) {
            $lastAdmin = $existing->role === Role::Admin && $role !== Role::Admin->value
                && User::where('role', Role::Admin->value)->count() === 1;
            if ($lastAdmin) {
                $this->error("{$existing->email} is the only admin. Make someone else admin first.");

                return self::FAILURE;
            }

            $changes = ['role' => $role];
            if (filled($this->option('name'))) {
                $changes['name'] = trim((string) $this->option('name'));
            }
            $existing->update($changes);
            $this->info("{$existing->email} ({$existing->name}) is now ".Role::from($role)->label().'. The password was not changed.');

            return self::SUCCESS;
        }

        $name = trim((string) ($this->option('name') ?? text('Full name', required: true)));
        $password = password('Password (at least 8 characters)', required: true);

        $validator = Validator::make(
            ['email' => $email, 'name' => $name, 'password' => $password],
            [
                'email' => ['required', 'email', 'max:255', Rule::unique('users')],
                'name' => ['required', 'string', 'max:255'],
                'password' => ['required', Password::defaults(), 'min:8'],
            ],
        );

        if ($validator->fails()) {
            foreach ($validator->errors()->all() as $message) {
                $this->error($message);
            }

            return self::FAILURE;
        }

        $user = User::create(['email' => $email, 'name' => $name, 'password' => $password, 'role' => $role]);
        $user->forceFill(['email_verified_at' => now()])->save();

        $this->info("Created {$user->email} ({$user->role->label()}). They can log in now.");

        return self::SUCCESS;
    }
}
