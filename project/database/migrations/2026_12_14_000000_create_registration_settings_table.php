<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('registration_settings', function (Blueprint $table) {
            $table->unsignedTinyInteger('id')->primary();
            $table->foreignId('default_role_id')->nullable()->constrained('roles')->nullOnDelete();
        });

        DB::table('registration_settings')->insert(['id' => 1]);
    }

    public function down(): void
    {
        Schema::dropIfExists('registration_settings');
    }
};
