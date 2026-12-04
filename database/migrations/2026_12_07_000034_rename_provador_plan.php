<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    // O plano criado no início se chamava "Provador" (nome antigo da plataforma).
    // Renomeia só se ainda estiver com esse nome: se o admin já mudou, fica como está.
    public function up(): void
    {
        DB::table('plans')->where('name', 'Provador')->update(['name' => 'ExiboMais', 'updated_at' => now()]);
    }

    public function down(): void
    {
        // Sem volta: não dá para saber se o nome foi trocado aqui ou pelo admin.
    }
};
