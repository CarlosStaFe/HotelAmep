<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('pasajeros', function (Blueprint $table) {
            $table->string('telefono', 50)->nullable()->change();
            $table->string('direccion', 100)->nullable()->change();
            $table->foreignId('cod_postal_id')->nullable()->change();
        });
    }

    public function down(): void
    {
        if (DB::table('pasajeros')->whereNull('telefono')->orWhereNull('direccion')->orWhereNull('cod_postal_id')->exists()) {
            throw new \RuntimeException('No se puede revertir la migración mientras haya pasajeros con datos opcionales vacíos.');
        }

        Schema::table('pasajeros', function (Blueprint $table) {
            $table->string('telefono', 50)->nullable(false)->change();
            $table->string('direccion', 100)->nullable(false)->change();
            $table->foreignId('cod_postal_id')->nullable(false)->change();
        });
    }
};
