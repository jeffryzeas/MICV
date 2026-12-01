<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('pos_conteos', function (Blueprint $t) {
            $t->uuid('id')->primary();
            $t->foreignId('cyber_id')->constrained('cybers')->cascadeOnDelete();
            $t->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $t->string('motivo', 120);
            $t->json('lineas');
            $t->timestamps();
            $t->index(['cyber_id', 'created_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('pos_conteos');
    }
};
