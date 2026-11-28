<?php

namespace App\Console\Commands;

use App\Actions\Fortify\CreateNewUser;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

use function Laravel\Prompts\password;
use function Laravel\Prompts\text;

#[Signature('admin:setup')]
#[Description('Create an admin account.')]
class SetupAdminCommand extends Command
{
    public function handle(CreateNewUser $createNewUser): int
    {
        $input = [
            'name' => text('Name'),
            'email' => text('Email'),
            'password' => password('Password'),
            'password_confirmation' => password('Confirm password'),
        ];

        try {
            DB::transaction(function () use ($createNewUser, $input): void {
                $admin = $createNewUser->create($input);
                $admin->is_admin = true;
                $admin->save();
            });
        } catch (ValidationException $exception) {
            foreach ($exception->validator->errors()->all() as $message) {
                $this->components->error($message);
            }

            return self::FAILURE;
        }

        $this->components->info("{$input['email']} can now sign in as an admin.");

        return self::SUCCESS;
    }
}
