<?php

namespace Database\Seeders;

use App\Models\User;
use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;
use Illuminate\Support\Str;

class DatabaseSeeder extends Seeder
{
    use WithoutModelEvents;

    public function run(): void
    {
        if (app()->isProduction()) {
            $this->command?->error('Le seeder de démonstration est désactivé en production.');

            return;
        }

        $password = (string) env('SEED_PASSWORD', '');
        if ($password === '') {
            $password = Str::password(16);
            $this->command?->warn('SEED_PASSWORD absent : un mot de passe local a été généré pour les comptes de démo.');
            $this->command?->info('Mot de passe de démo : '.$password);
        }

        $superAdmin = User::firstOrCreate(
            ['email' => 'admin@ecopoche.com'],
            [
                'prenom' => 'Super',
                'nom' => 'Admin',
                'name' => 'Super Admin',
                'password' => $password,
                'role' => 'super_admin',
                'is_active' => true,
                'devise' => 'FCFA',
                'email_verified_at' => now(),
            ]
        );

        $accounts = [
            [
                'email' => 'admin2@ecopoche.com',
                'prenom' => 'Marie',
                'nom' => 'Admin',
                'name' => 'Marie Admin',
                'role' => 'admin',
                'is_active' => true,
            ],
            [
                'email' => 'user@ecopoche.com',
                'prenom' => 'Paul',
                'nom' => 'Utilisateur',
                'name' => 'Paul Utilisateur',
                'role' => 'user',
                'is_active' => true,
            ],
            [
                'email' => 'suspendu@ecopoche.com',
                'prenom' => 'Jean',
                'nom' => 'Suspendu',
                'name' => 'Jean Suspendu',
                'role' => 'user',
                'is_active' => false,
            ],
        ];

        foreach ($accounts as $account) {
            User::firstOrCreate(
                ['email' => $account['email']],
                array_merge($account, [
                    'password' => $password,
                    'devise' => 'FCFA',
                    'email_verified_at' => now(),
                    'created_by' => $superAdmin->id,
                ])
            );
        }

        $this->call(CategorieSeeder::class);
    }
}
