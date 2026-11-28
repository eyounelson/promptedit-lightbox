<?php

namespace App\Console\Commands;

use App\Actions\Fortify\CreateNewUser;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

use function Laravel\Prompts\table;
use function Laravel\Prompts\text;

#[Signature('demo-users:setup')]
#[Description('Create a demo user and a demo admin.')]
class SetupDemoUsersCommand extends Command
{
    public function handle(CreateNewUser $createNewUser): int
    {
        $accounts = [];

        foreach (['User', 'Admin'] as $role) {
            $accounts[] = [
                'role' => $role,
                'name' => text("{$role}'s name"),
                'email' => text("{$role}'s email"),
                'password' => text("{$role}'s password", default: Str::password()),
            ];
        }

        try {
            DB::transaction(function () use ($createNewUser, $accounts): void {
                foreach ($accounts as $account) {
                    $user = $createNewUser->create([...$account, 'password_confirmation' => $account['password']]);
                    $user->is_admin = $account['role'] === 'Admin';
                    $user->save();
                }
            });
        } catch (ValidationException $exception) {
            foreach ($exception->validator->errors()->all() as $message) {
                $this->components->error($message);
            }

            return self::FAILURE;
        }

        table(['Role', 'Name', 'Email', 'Password'], array_map(array_values(...), $accounts));

        return self::SUCCESS;
    }
}
