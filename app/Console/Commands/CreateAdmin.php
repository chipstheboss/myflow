<?php

namespace App\Console\Commands;

use App\Models\Admin;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;

class CreateAdmin extends Command
{
    protected $signature = 'admin:create {email}';

    protected $description = 'Create an admin, or change their password. With -n, the password is read from the standard input';

    public function handle(): int
    {
        // Never an argument: it would stay in the history of the terminal.
        $password = $this->input->isInteractive() ? $this->secret('Password') : rtrim((string) fgets(STDIN), "\r\n");
        $data = ['email' => Str::lower($this->argument('email')), 'password' => $password];
        $check = Validator::make($data, ['email' => ['required', 'email', 'max:255'], 'password' => ['required', 'string', 'min:12', 'max:72']]);

        if ($check->fails()) {
            $this->error(implode(' ', $check->errors()->all()));

            return self::FAILURE;
        }
        $admin = Admin::updateOrCreate(['email' => $data['email']], ['password' => $data['password']]);
        $this->info($admin->wasRecentlyCreated ? 'Admin created.' : 'Password changed.');

        return self::SUCCESS;
    }
}
