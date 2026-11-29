<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('registros_pendientes', function (Blueprint $t) {
            $t->string('canal', 12)->default('correo');
            $t->uuid('entrega_revision')->nullable();
            $t->string('entrega_estado', 20)->nullable();
            $t->string('entrega_error', 255)->nullable();
        });
        Schema::table('users', function (Blueprint $t) {
            $t->text('telegram_telefono')->nullable();
            $t->string('telegram_telefono_hash', 64)->nullable()->unique();
            $t->string('telegram_verificado_id', 24)->nullable()->unique();
            $t->timestamp('telegram_verificado_en')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('registros_pendientes', fn (Blueprint $t) => $t->dropColumn(['canal', 'entrega_revision', 'entrega_estado', 'entrega_error']));
        Schema::table('users', function (Blueprint $t) {
            $t->dropUnique(['telegram_telefono_hash']);
            $t->dropUnique(['telegram_verificado_id']);
            $t->dropColumn(['telegram_telefono', 'telegram_telefono_hash', 'telegram_verificado_id', 'telegram_verificado_en']);
        });
    }
};
