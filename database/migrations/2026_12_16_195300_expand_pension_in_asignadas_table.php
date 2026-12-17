<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('asignadas', function (Blueprint $table) {
            $table->string('pension', 20)->nullable()->change();
        });
    }

    public function down(): void
    {
        foreach (DB::table('asignadas')->whereNotNull('pension')->select('pension')->cursor() as $asignada) {
            if (mb_strlen($asignada->pension) > 10) {
                throw new RuntimeException('No se puede reducir la columna de pensión: existen valores de más de 10 caracteres.');
            }
        }

        Schema::table('asignadas', function (Blueprint $table) {
            $table->string('pension', 10)->nullable()->change();
        });
    }
};
