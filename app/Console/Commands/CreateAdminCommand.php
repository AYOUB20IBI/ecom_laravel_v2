<?php

namespace App\Console\Commands;

use App\Models\User;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;

use function Laravel\Prompts\password;
use function Laravel\Prompts\text;

#[Signature('admin:create {--name=} {--email=} {--password=}')]
#[Description('Créer le propriétaire de la boutique (accès complet)')]
class CreateAdminCommand extends Command
{
    public function handle(): int
    {
        $data = [
            'name' => $this->option('name') ?: text('Nom', required: true),
            'email' => Str::lower($this->option('email') ?: text('Email', required: true)),
            'password' => $this->option('password') ?: password('Mot de passe (8 caractères min.)', required: true),
        ];

        $validator = Validator::make($data, [
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'email', 'max:255', 'unique:users,email'],
            'password' => ['required', 'string', 'min:8'],
        ]);

        if ($validator->fails()) {
            foreach ($validator->errors()->all() as $error) {
                $this->error($error);
            }

            return self::FAILURE;
        }

        $user = new User($data);
        $user->forceFill(['is_owner' => true, 'is_active' => true, 'email_verified_at' => now()])->save();

        $this->info("Propriétaire créé: {$user->email}");

        return self::SUCCESS;
    }
}
