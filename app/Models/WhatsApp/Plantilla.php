<?php

namespace App\Models\WhatsApp;

use Illuminate\Database\Eloquent\Model;

class Plantilla extends Model
{
    protected $table = 'whatsapp_plantillas';

    protected $guarded = ['id'];

    public const ESTADOS = ['APPROVED' => 'Aprobada', 'PENDING' => 'En revisión', 'REJECTED' => 'Rechazada', 'PAUSED' => 'Pausada', 'DISABLED' => 'Desactivada', 'IN_APPEAL' => 'En apelación', 'PENDING_DELETION' => 'Borrándose', 'LIMIT_EXCEEDED' => 'Límite excedido', 'ARCHIVED' => 'Archivada'];

    public const CATEGORIAS = ['UTILITY' => 'Servicio (avisos, recordatorios, entregas)', 'MARKETING' => 'Promoción', 'AUTHENTICATION' => 'Códigos de verificación'];

    protected function casts(): array
    {
        return ['botones' => 'array', 'variables' => 'array'];
    }

    /** Plantillas que el sistema crea y usa solo. */
    public const SISTEMA = ['codigo' => 'micv_codigo_acceso', 'aviso' => 'micv_documento_listo',
        // Reciclaje: resumen del día al jefe (con PDF) y felicitación de cumpleaños
        'rec_resumen' => 'micv_resumen_reciclaje', 'cumple' => 'micv_cumpleanos',
        // Entrar en conversación: «buenos días… tiene un mensaje» + botón «Ver mensaje»; al tocarlo sale lo que usted escribió
        'saludo' => 'micv_inicio_conversacion'];

    /** La plantilla del sistema aprobada, si ya está lista. */
    public static function delSistema(string $cual): ?self
    {
        return static::where('nombre', self::SISTEMA[$cual])->where('estado', 'APPROVED')->orderByRaw("CASE WHEN idioma = 'es' THEN 0 ELSE 1 END")->first();
    }

    public function esDelSistema(): bool
    {
        return in_array($this->nombre, self::SISTEMA, true);
    }

    public function aprobada(): bool
    {
        return $this->estado === 'APPROVED';
    }

    /** Plantillas de ejemplo de Meta: solo salen desde los números de prueba, nunca desde un número real. */
    public function deEjemplo(): bool
    {
        return $this->nombre === 'hello_world';
    }

    /** Se puede mandar a clientes desde el número real. */
    public function enviable(): bool
    {
        // Las del sistema las usa el sistema solo; la de cumpleaños también se puede mandar a mano.
        return $this->aprobada() && !$this->deEjemplo() && (!$this->esDelSistema() || $this->nombre === self::SISTEMA['cumple']);
    }

    /** Cantidad de variables {{1}}, {{2}}… del cuerpo. */
    public function cantidadVariables(): int
    {
        preg_match_all('/\{\{(\d+)\}\}/', $this->cuerpo, $m);

        return $m[1] ? max(array_map('intval', $m[1])) : 0;
    }
}
