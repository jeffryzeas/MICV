<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** Iglesia: pastor registrado, fondos separados, recaudos, asistencia dominical, privilegios, aseo, inventario y usuario por directiva. */
return new class extends Migration
{
    private function columnas(string $tabla, array $cols): void
    {
        foreach ($cols as $c => $f) {
            if (!Schema::hasColumn($tabla, $c)) {
                Schema::table($tabla, fn (Blueprint $t) => $f($t));
            }
        }
    }

    private function crear(string $tabla, callable $f): void
    {
        if (!Schema::hasTable($tabla)) {
            Schema::create($tabla, function (Blueprint $t) use ($f, $tabla) {
                $t->id();
                $t->foreignId('cyber_id')->constrained('cybers')->cascadeOnDelete();
                $t->foreignId('campo_id')->nullable()->constrained('igl_campos')->restrictOnDelete();
                $f($t);
                $t->timestamps();
                $t->index(['cyber_id', 'campo_id'], 'ix_'.$tabla.'_neg');
            });
        }
    }

    public function up(): void
    {
        $this->columnas('igl_perfiles', [
            'pastor_id' => fn ($t) => $t->foreignId('pastor_id')->nullable()->constrained('igl_miembros')->nullOnDelete(),
            'presbiterio' => fn ($t) => $t->string('presbiterio', 150)->nullable(),
        ]);
        $this->columnas('igl_miembros', ['lugar_nacimiento' => fn ($t) => $t->string('lugar_nacimiento', 150)->nullable()]);
        $this->columnas('igl_ninos', [
            'codigo' => fn ($t) => $t->string('codigo', 20)->nullable(),
            'lugar_nacimiento' => fn ($t) => $t->string('lugar_nacimiento', 150)->nullable(),
            'padre_id' => fn ($t) => $t->foreignId('padre_id')->nullable()->constrained('igl_miembros')->nullOnDelete(),
            'madre_id' => fn ($t) => $t->foreignId('madre_id')->nullable()->constrained('igl_miembros')->nullOnDelete(),
        ]);
        $this->columnas('users', ['iglesia_directiva_id' => fn ($t) => $t->foreignId('iglesia_directiva_id')->nullable()->constrained('igl_directivas')->restrictOnDelete()]);

        $this->crear('igl_recaudos', function (Blueprint $t) {
            $t->foreignId('directiva_id')->nullable()->constrained('igl_directivas')->nullOnDelete();
            $t->string('nombre', 150);
            $t->string('motivo', 500)->nullable();
            $t->decimal('meta', 14, 2);
            $t->string('moneda', 3);
            $t->date('desde');
            $t->date('hasta')->nullable();
            $t->dateTime('cerrado_en')->nullable();
            $t->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
        });
        if (!Schema::hasTable('igl_recaudo_miembros')) {
            Schema::create('igl_recaudo_miembros', function (Blueprint $t) {
                $t->id();
                $t->foreignId('recaudo_id')->constrained('igl_recaudos')->cascadeOnDelete();
                $t->foreignId('miembro_id')->constrained('igl_miembros')->cascadeOnDelete();
                $t->decimal('cuota', 14, 2);
                $t->unique(['recaudo_id', 'miembro_id'], 'uq_igl_rec_miembro');
            });
        }
        $this->columnas('igl_movimientos', [
            'fondo' => fn ($t) => $t->string('fondo', 12)->default('iglesia'),
            'categoria' => fn ($t) => $t->string('categoria', 30)->nullable(),
            'detalle' => fn ($t) => $t->json('detalle')->nullable(),       // renglones de una compra o de una donación material
            'comprobante' => fn ($t) => $t->string('comprobante')->nullable(), // foto de la factura
            'recaudo_id' => fn ($t) => $t->foreignId('recaudo_id')->nullable()->constrained('igl_recaudos')->restrictOnDelete(),
        ]);
        // Lo ya registrado se reparte en su fondo: el diezmo es del pastor y lo recibido en especie no es dinero.
        DB::table('igl_movimientos')->where('tipo', 'diezmo')->update(['fondo' => 'pastor']);
        DB::table('igl_movimientos')->whereNotNull('directiva_id')->where('tipo', '!=', 'diezmo')->update(['fondo' => 'directiva']);
        DB::table('igl_movimientos')->where('metodo', 'especie')->where('salida', false)->update(['fondo' => 'material', 'tipo' => 'material']);

        $this->crear('igl_cultos', function (Blueprint $t) {
            $t->date('fecha');
            $t->string('tipo', 20)->default('dominical');
            $t->unsignedInteger('visitas')->default(0);
            $t->unsignedInteger('amigos')->default(0);
            $t->string('tema', 200)->nullable();
            $t->string('director', 150)->nullable();
            $t->string('nota', 500)->nullable();
            $t->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $t->index(['cyber_id', 'fecha'], 'ix_igl_culto_fecha');
        });
        if (!Schema::hasTable('igl_culto_personas')) {
            Schema::create('igl_culto_personas', function (Blueprint $t) {
                $t->id();
                $t->foreignId('culto_id')->constrained('igl_cultos')->cascadeOnDelete();
                $t->foreignId('miembro_id')->nullable()->constrained('igl_miembros')->cascadeOnDelete();
                $t->foreignId('nino_id')->nullable()->constrained('igl_ninos')->cascadeOnDelete();
                $t->boolean('presente')->default(false);
                $t->unique(['culto_id', 'miembro_id'], 'uq_igl_culto_miembro');
                $t->unique(['culto_id', 'nino_id'], 'uq_igl_culto_nino');
            });
        }
        $this->crear('igl_roles', function (Blueprint $t) {
            $t->string('clase', 12); // privilegio | aseo
            $t->date('fecha');
            $t->string('nota', 500)->nullable();
            $t->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $t->index(['cyber_id', 'clase', 'fecha'], 'ix_igl_rol_fecha');
        });
        if (!Schema::hasTable('igl_rol_tareas')) {
            Schema::create('igl_rol_tareas', function (Blueprint $t) {
                $t->id();
                $t->foreignId('rol_id')->constrained('igl_roles')->cascadeOnDelete();
                $t->string('tarea', 80);
                $t->foreignId('miembro_id')->nullable()->constrained('igl_miembros')->nullOnDelete();
                $t->string('nombre', 150)->nullable();
                $t->unsignedSmallInteger('orden')->default(0);
            });
        }
        $this->crear('igl_bienes', function (Blueprint $t) {
            $t->string('codigo', 20);
            $t->string('nombre', 150);
            $t->string('categoria', 30)->default('otro');
            $t->unsignedInteger('cantidad')->default(1);
            $t->string('estado', 12)->default('bueno');
            $t->string('marca', 120)->nullable();
            $t->string('serie', 80)->nullable();
            $t->string('ubicacion', 150)->nullable();
            $t->foreignId('responsable_id')->nullable()->constrained('igl_miembros')->nullOnDelete();
            $t->foreignId('directiva_id')->nullable()->constrained('igl_directivas')->nullOnDelete();
            $t->foreignId('movimiento_id')->nullable()->constrained('igl_movimientos')->nullOnDelete();
            $t->string('origen', 12)->default('compra');
            $t->string('donante', 150)->nullable();
            $t->date('adquirido_en')->nullable();
            $t->decimal('valor', 14, 2)->nullable();
            $t->string('moneda', 3)->default('NIO');
            $t->string('foto')->nullable();
            $t->string('notas', 1000)->nullable();
            $t->date('baja_en')->nullable();
            $t->string('baja_motivo', 255)->nullable();
            $t->unique(['cyber_id', 'codigo'], 'uq_igl_bien_codigo');
        });

        // Código para los niños que ya estaban, siguiendo la serie de cada iglesia.
        foreach (DB::table('igl_ninos')->whereNull('codigo')->orderBy('id')->get(['id', 'cyber_id']) as $n) {
            DB::table('igl_ninos')->where('id', $n->id)->update(['codigo' => \App\Models\Iglesia\Perfil::siguiente($n->cyber_id, 'nino', 'N', 4, false)]);
        }

        // Las iglesias que ya trabajan reciben los módulos nuevos, y su personal según lo que ya hacía.
        $nuevos = ['igl_asistencia', 'igl_roles', 'igl_recaudos', 'igl_inventario'];
        foreach (DB::table('cybers')->where('modulos', 'like', '%igl_miembros%')->get(['id', 'modulos']) as $c) {
            DB::table('cybers')->where('id', $c->id)->update(['modulos' => json_encode(array_values(array_unique(array_merge((array) json_decode($c->modulos, true), $nuevos))))]);
        }
        foreach (DB::table('users')->where('permisos', 'like', '%igl_%')->get(['id', 'permisos']) as $u) {
            $p = (array) json_decode($u->permisos, true);
            in_array('igl_miembros', $p, true) && array_push($p, 'igl_asistencia', 'igl_roles');
            in_array('igl_finanzas', $p, true) && array_push($p, 'igl_recaudos');
            DB::table('users')->where('id', $u->id)->update(['permisos' => json_encode(array_values(array_unique($p)))]);
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('igl_bienes');
        Schema::dropIfExists('igl_rol_tareas');
        Schema::dropIfExists('igl_roles');
        Schema::dropIfExists('igl_culto_personas');
        Schema::dropIfExists('igl_cultos');
        foreach (['igl_movimientos' => ['recaudo_id'], 'users' => ['iglesia_directiva_id'], 'igl_ninos' => ['padre_id', 'madre_id'], 'igl_perfiles' => ['pastor_id']] as $tabla => $cols) {
            foreach ($cols as $c) {
                if (Schema::hasColumn($tabla, $c)) {
                    Schema::table($tabla, fn (Blueprint $t) => $t->dropConstrainedForeignId($c));
                }
            }
        }
        Schema::dropIfExists('igl_recaudo_miembros');
        Schema::dropIfExists('igl_recaudos');
        foreach (['igl_movimientos' => ['fondo', 'categoria', 'detalle', 'comprobante'], 'igl_ninos' => ['codigo', 'lugar_nacimiento'], 'igl_miembros' => ['lugar_nacimiento'], 'igl_perfiles' => ['presbiterio']] as $tabla => $cols) {
            foreach ($cols as $c) {
                if (Schema::hasColumn($tabla, $c)) {
                    Schema::table($tabla, fn (Blueprint $t) => $t->dropColumn($c));
                }
            }
        }
    }
};
