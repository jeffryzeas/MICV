<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** Módulos de iglesia evangélica. Todo lleva cyber_id (la iglesia madre) y, donde aplica, campo_id. */
return new class extends Migration
{
    private function crear(string $tabla, callable $f, bool $campo = false): void
    {
        if (Schema::hasTable($tabla)) {
            return;
        }
        Schema::create($tabla, function (Blueprint $t) use ($f, $campo, $tabla) {
            $t->id();
            $t->foreignId('cyber_id')->constrained('cybers')->cascadeOnDelete();
            if ($campo) {
                $t->foreignId('campo_id')->nullable()->constrained('igl_campos')->restrictOnDelete();
            }
            $f($t);
            $t->timestamps();
            if ($campo) {
                $t->index(['cyber_id', 'campo_id'], 'ix_'.$tabla.'_neg');
            }
        });
    }

    public function up(): void
    {
        $this->crear('igl_perfiles', function (Blueprint $t) {
            foreach (['nombre' => 150, 'denominacion' => 150, 'lema' => 200, 'personeria' => 80, 'direccion' => 255, 'municipio' => 100, 'departamento' => 100, 'telefono' => 40,
                'correo' => 150, 'redes' => 200, 'horarios' => 255, 'pastor_nombre' => 150, 'secretario_nombre' => 150, 'logo' => 255, 'firma_pastor' => 255, 'firma_secretario' => 255, 'sello' => 255] as $c => $n) {
                $t->string($c, $n)->nullable();
            }
            $t->string('moneda', 3)->default('NIO');
            $t->json('contadores')->nullable();
            $t->unique('cyber_id', 'uq_igl_perfil');
        });
        $this->crear('igl_campos', function (Blueprint $t) {
            $t->string('nombre', 150);
            foreach (['direccion' => 255, 'municipio' => 100, 'departamento' => 100, 'telefono' => 40, 'horarios' => 255] as $c => $n) {
                $t->string($c, $n)->nullable();
            }
            $t->unsignedBigInteger('obrero_id')->nullable(); // miembro asignado
            $t->date('fundado_en')->nullable();
            $t->boolean('activo')->default(true);
            $t->text('notas')->nullable();
            $t->index('cyber_id', 'ix_igl_campos_neg');
        });
        if (!Schema::hasColumn('users', 'iglesia_campo_id')) {
            Schema::table('users', fn (Blueprint $t) => $t->foreignId('iglesia_campo_id')->nullable()->constrained('igl_campos')->restrictOnDelete());
        }
        $this->crear('igl_miembros', function (Blueprint $t) {
            $t->foreignId('cliente_id')->nullable()->constrained('clientes')->nullOnDelete();
            $t->boolean('cliente_propio')->default(false); // la ficha de Mi CV la creó esta iglesia
            $t->string('codigo', 20);
            $t->string('primer_nombre', 60);
            $t->string('segundo_nombre', 60)->nullable();
            $t->string('primer_apellido', 60);
            $t->string('segundo_apellido', 60)->nullable();
            $t->string('sexo', 1)->nullable();
            $t->date('fecha_nacimiento')->nullable();
            $t->string('pais', 2)->default('NI');
            $t->string('tipo_documento', 30)->nullable();
            $t->string('numero_documento', 40)->nullable();
            $t->string('estado_civil', 40)->nullable();
            $t->unsignedBigInteger('conyuge_id')->nullable();
            $t->string('conyuge', 150)->nullable();
            $t->string('telefono_codigo', 8)->nullable();
            $t->string('telefono', 40)->nullable();
            $t->string('correo', 150)->nullable();
            $t->string('direccion', 255)->nullable();
            $t->string('municipio', 100)->nullable();
            $t->string('departamento', 100)->nullable();
            $t->string('profesion', 120)->nullable();
            $t->string('foto')->nullable();
            $t->string('estado', 20)->default('activo');
            $t->date('fecha_conversion')->nullable();
            $t->date('fecha_ingreso')->nullable();
            $t->string('procedencia', 200)->nullable();
            $t->date('bautizado_en')->nullable();
            $t->string('bautismo_lugar', 200)->nullable();
            $t->boolean('espiritu_santo')->default(false);
            $t->date('espiritu_santo_en')->nullable();
            $t->string('ministerio', 200)->nullable();
            $t->text('notas')->nullable(); // cifrado
            $t->softDeletes();
            $t->unique(['cyber_id', 'codigo'], 'uq_igl_miembro_codigo');
            $t->index(['cyber_id', 'estado'], 'ix_igl_miembro_estado');
            $t->index(['cyber_id', 'numero_documento'], 'ix_igl_miembro_doc');
        }, true);
        $this->crear('igl_historial', function (Blueprint $t) {
            $t->foreignId('miembro_id')->constrained('igl_miembros')->cascadeOnDelete();
            $t->string('tipo', 30);
            $t->date('fecha');
            $t->text('detalle')->nullable(); // cifrado
            $t->string('estado_antes', 20)->nullable();
            $t->string('estado_despues', 20)->nullable();
            $t->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $t->index(['miembro_id', 'fecha'], 'ix_igl_historial');
        });
        $this->crear('igl_cargos', function (Blueprint $t) {
            $t->foreignId('miembro_id')->constrained('igl_miembros')->cascadeOnDelete();
            $t->string('cargo', 80);
            $t->date('desde')->nullable();
            $t->date('hasta')->nullable();
        }, true);
        $this->crear('igl_directivas', function (Blueprint $t) {
            $t->string('nombre', 150);
            $t->string('tipo', 30)->default('general');
            $t->date('desde')->nullable();
            $t->date('hasta')->nullable();
            $t->boolean('activa')->default(true);
            $t->text('notas')->nullable();
        }, true);
        $this->crear('igl_directiva_miembros', function (Blueprint $t) {
            $t->foreignId('directiva_id')->constrained('igl_directivas')->cascadeOnDelete();
            $t->foreignId('miembro_id')->constrained('igl_miembros')->cascadeOnDelete();
            $t->string('cargo', 80);
            $t->unsignedSmallInteger('orden')->default(0);
            $t->unique(['directiva_id', 'miembro_id'], 'uq_igl_dir_miembro');
        });
        $this->crear('igl_movimientos', function (Blueprint $t) {
            $t->string('numero', 30);
            $t->string('tipo', 20);
            $t->boolean('salida')->default(false);
            $t->foreignId('miembro_id')->nullable()->constrained('igl_miembros')->nullOnDelete();
            $t->foreignId('directiva_id')->nullable()->constrained('igl_directivas')->nullOnDelete();
            $t->string('nombre', 150)->nullable();
            $t->decimal('monto', 14, 2);
            $t->string('moneda', 3);
            $t->string('metodo', 20)->default('efectivo');
            $t->date('fecha');
            $t->string('concepto', 255)->nullable();
            $t->string('referencia', 80)->nullable();
            $t->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $t->dateTime('anulado_en')->nullable();
            $t->string('motivo_anulacion', 255)->nullable();
            $t->unique(['cyber_id', 'numero'], 'uq_igl_mov_numero');
            $t->index(['cyber_id', 'fecha'], 'ix_igl_mov_fecha');
        }, true);
        $this->crear('igl_clases', function (Blueprint $t) {
            $t->string('nombre', 120);
            $t->unsignedTinyInteger('edad_desde')->nullable();
            $t->unsignedTinyInteger('edad_hasta')->nullable();
            $t->string('horario', 120)->nullable();
            $t->foreignId('maestro_id')->nullable()->constrained('igl_miembros')->nullOnDelete();
            $t->foreignId('maestro_user_id')->nullable()->constrained('users')->nullOnDelete();
            $t->boolean('activa')->default(true);
        }, true);
        $this->crear('igl_ninos', function (Blueprint $t) {
            $t->foreignId('clase_id')->nullable()->constrained('igl_clases')->nullOnDelete();
            $t->foreignId('miembro_id')->nullable()->constrained('igl_miembros')->nullOnDelete(); // cuando pasa a membresía
            $t->string('nombres', 120);
            $t->string('apellidos', 120);
            $t->string('sexo', 1)->nullable();
            $t->date('fecha_nacimiento')->nullable();
            $t->text('codigo_nacimiento')->nullable(); // cifrado: código del certificado de nacimiento
            $t->string('codigo_hash', 64)->nullable();  // para no repetir al mismo niño
            $t->string('foto')->nullable();
            foreach (['padre', 'madre', 'responsable'] as $c) {
                $t->string($c, 150)->nullable();
            }
            $t->string('parentesco', 40)->nullable();
            $t->string('telefono', 40)->nullable();
            $t->string('direccion', 255)->nullable();
            $t->text('salud')->nullable();     // cifrado: alergias y cuidados
            $t->string('retiran', 255)->nullable(); // quién puede retirarlo
            $t->date('presentado_en')->nullable();
            $t->date('acepto_en')->nullable();
            $t->boolean('activo')->default(true);
            $t->text('notas')->nullable();
            $t->unique(['cyber_id', 'codigo_hash'], 'uq_igl_nino_codigo');
        }, true);
        $this->crear('igl_asistencias', function (Blueprint $t) {
            $t->foreignId('nino_id')->constrained('igl_ninos')->cascadeOnDelete();
            $t->foreignId('clase_id')->constrained('igl_clases')->cascadeOnDelete();
            $t->date('fecha');
            $t->boolean('presente')->default(false);
            $t->boolean('biblia')->default(false);
            $t->boolean('versiculo')->default(false);
            $t->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $t->unique(['nino_id', 'clase_id', 'fecha'], 'uq_igl_asistencia');
            $t->index(['clase_id', 'fecha'], 'ix_igl_asistencia');
        });
        $this->crear('igl_seguimientos', function (Blueprint $t) {
            $t->foreignId('nino_id')->constrained('igl_ninos')->cascadeOnDelete();
            $t->string('tipo', 20);
            $t->date('fecha');
            $t->text('detalle'); // cifrado
            $t->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
        });
        $this->crear('igl_ceremonias', function (Blueprint $t) {
            $t->string('tipo', 20); // bautismo | presentacion | matrimonio
            $t->string('numero', 30);
            $t->date('fecha');
            $t->string('lugar', 200)->nullable();
            $t->string('ministro', 150)->nullable();
            $t->foreignId('miembro_id')->nullable()->constrained('igl_miembros')->nullOnDelete();
            $t->foreignId('miembro2_id')->nullable()->constrained('igl_miembros')->nullOnDelete();
            $t->foreignId('nino_id')->nullable()->constrained('igl_ninos')->nullOnDelete();
            $t->string('nombre', 150);           // bautizado, niño o esposo
            $t->string('nombre2', 150)->nullable(); // esposa
            $t->string('documento', 60)->nullable();
            $t->string('documento2', 60)->nullable();
            $t->date('nacimiento')->nullable();
            $t->string('padre', 150)->nullable();
            $t->string('madre', 150)->nullable();
            $t->json('testigos')->nullable();
            $t->string('libro', 20)->nullable();
            $t->string('folio', 20)->nullable();
            $t->string('acta_civil', 120)->nullable();
            $t->text('notas')->nullable();
            $t->unique(['cyber_id', 'numero'], 'uq_igl_cer_numero');
            $t->index(['cyber_id', 'tipo', 'fecha'], 'ix_igl_cer_fecha');
        }, true);
        $this->crear('igl_documentos', function (Blueprint $t) {
            $t->string('tipo', 40);
            $t->string('numero', 30);
            $t->string('codigo', 20); // código público de validación
            $t->foreignId('miembro_id')->nullable()->constrained('igl_miembros')->nullOnDelete();
            $t->foreignId('ceremonia_id')->nullable()->constrained('igl_ceremonias')->nullOnDelete();
            $t->foreignId('directiva_id')->nullable()->constrained('igl_directivas')->nullOnDelete();
            $t->string('titular', 200);
            $t->date('fecha');
            $t->date('vence_en')->nullable();
            $t->json('datos'); // copia fija de lo que dice el documento
            $t->dateTime('anulado_en')->nullable();
            $t->string('motivo_anulacion', 255)->nullable();
            $t->unsignedInteger('consultas')->default(0);
            $t->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $t->unique('codigo', 'uq_igl_doc_codigo');
            $t->unique(['cyber_id', 'numero'], 'uq_igl_doc_numero');
        }, true);
        $this->crear('igl_actas', function (Blueprint $t) {
            $t->foreignId('directiva_id')->nullable()->constrained('igl_directivas')->nullOnDelete();
            $t->string('numero', 30);
            $t->string('titulo', 200);
            $t->string('clase', 20)->default('ordinaria');
            $t->date('fecha');
            $t->string('hora_inicio', 5)->nullable();
            $t->string('hora_fin', 5)->nullable();
            $t->string('lugar', 200)->nullable();
            $t->string('preside', 150)->nullable();
            $t->string('secretario', 150)->nullable();
            $t->json('asistentes')->nullable();
            $t->json('agenda')->nullable();
            $t->longText('desarrollo')->nullable();
            $t->json('acuerdos')->nullable();
            $t->dateTime('cerrada_en')->nullable();
            $t->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $t->unique(['cyber_id', 'numero'], 'uq_igl_acta_numero');
        }, true);
        $this->crear('igl_afiches', function (Blueprint $t) {
            $t->string('nombre', 150);
            $t->string('diseno', 30);
            $t->string('formato', 20)->default('cuadrado');
            $t->json('datos');
            $t->string('imagen')->nullable();
            $t->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
        }, true);
    }

    public function down(): void
    {
        if (Schema::hasColumn('users', 'iglesia_campo_id')) {
            Schema::table('users', function (Blueprint $t) {
                $t->dropConstrainedForeignId('iglesia_campo_id');
            });
        }
        foreach (['afiches', 'actas', 'documentos', 'ceremonias', 'seguimientos', 'asistencias', 'ninos', 'clases', 'movimientos', 'directiva_miembros', 'directivas', 'cargos', 'historial', 'miembros', 'campos', 'perfiles'] as $t) {
            Schema::dropIfExists('igl_'.$t);
        }
    }
};
