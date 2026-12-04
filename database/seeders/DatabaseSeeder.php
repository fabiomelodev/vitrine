<?php

namespace Database\Seeders;

use App\Models\User;
use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    /**
     * Seed the application's database.
     */
    public function run(): void
    {
        // Em produção, só as perguntas frequentes: os usuários e a loja de exemplo têm a senha "password".
        if (app()->isProduction()) {
            $this->command?->warn('Produção: rodando só o FaqSeeder (usuários e loja de demonstração são só para o ambiente local).');
            $this->call(FaqSeeder::class);

            return;
        }

        User::query()->updateOrCreate(
            ['email' => 'admin@exibomais.test'],
            ['name' => 'Super Admin', 'password' => 'password', 'is_super_admin' => true],
        );

        $this->call(DemoStoreSeeder::class);
        $this->call(FaqSeeder::class);
    }
}
