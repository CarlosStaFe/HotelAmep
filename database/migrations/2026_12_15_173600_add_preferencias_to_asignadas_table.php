<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('asignadas', function (Blueprint $table) {
            $table->string('pension', 10)->nullable();
            $table->boolean('celiaco')->default(false);
            $table->boolean('vegano')->default(false);
        });
    }

    public function down(): void
    {
        Schema::table('asignadas', function (Blueprint $table) {
            $table->dropColumn(['pension', 'celiaco', 'vegano']);
        });
    }
};
