<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Libros para Amazon KDP: datos, capítulos y archivos listos (interior PDF, portada PDF, EPUB). */
return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('libros')) {
            Schema::create('libros', function (Blueprint $t) {
                $t->id();
                $t->foreignId('user_id')->constrained()->cascadeOnDelete();
                $t->string('titulo', 200);
                $t->string('subtitulo', 200)->nullable();
                $t->string('autor_nombre', 100);
                $t->string('autor_apellidos', 100)->nullable();
                $t->string('serie', 150)->nullable();
                $t->string('edicion', 20)->nullable();
                $t->string('tipo', 20)->default('guia');
                $t->string('idioma', 5)->default('es');
                $t->text('tema')->nullable();
                $t->string('publico', 200)->nullable();
                $t->string('tono', 100)->nullable();
                $t->string('tamano', 10)->default('6x9');
                $t->string('papel', 10)->default('crema');
                $t->string('tipografia', 20)->default('garamond');
                $t->text('dedicatoria')->nullable();
                $t->text('epigrafe')->nullable();
                $t->text('agradecimientos')->nullable();
                $t->text('sobre_autor')->nullable();
                $t->text('contraportada')->nullable();
                $t->text('descripcion')->nullable();
                $t->json('palabras_clave')->nullable();
                $t->json('categorias')->nullable();
                $t->string('isbn', 20)->nullable();
                $t->string('portada_plantilla', 20)->default('mistico');
                $t->string('portada_color1', 7)->default('#0B3C74');
                $t->string('portada_color2', 7)->default('#C9971F');
                $t->string('portada_imagen')->nullable();
                $t->boolean('ia_texto')->default(false);
                $t->string('estado', 20)->default('borrador');
                $t->text('error')->nullable();
                $t->unsignedInteger('paginas')->nullable();
                $t->json('archivos')->nullable();
                $t->timestamp('armado_en')->nullable();
                $t->timestamps();
                $t->index(['user_id', 'updated_at']);
            });
        }
        if (!Schema::hasTable('libro_capitulos')) {
            Schema::create('libro_capitulos', function (Blueprint $t) {
                $t->id();
                $t->foreignId('libro_id')->constrained('libros')->cascadeOnDelete();
                $t->unsignedSmallInteger('orden')->default(0);
                $t->string('titulo', 200);
                $t->text('resumen')->nullable();
                $t->longText('contenido')->nullable();
                $t->string('estado', 20)->default('vacio');
                $t->text('error')->nullable();
                $t->unsignedInteger('palabras')->default(0);
                $t->boolean('ia')->default(false);
                $t->timestamps();
                $t->index(['libro_id', 'orden']);
            });
        }
        Schema::table('configuracion', function (Blueprint $t) {
            if (!Schema::hasColumn('configuracion', 'gemini_api_key')) $t->text('gemini_api_key')->nullable();
            if (!Schema::hasColumn('configuracion', 'gemini_modelo')) $t->string('gemini_modelo', 80)->nullable();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('libro_capitulos');
        Schema::dropIfExists('libros');
        foreach (['gemini_api_key', 'gemini_modelo'] as $c) {
            if (Schema::hasColumn('configuracion', $c)) Schema::table('configuracion', fn (Blueprint $t) => $t->dropColumn($c));
        }
    }
};
