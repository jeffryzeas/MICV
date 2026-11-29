<?php

namespace App\Jobs;

use App\Models\RegistroPendiente;
use App\Models\TelegramCvCuenta;
use App\Services\TelegramCvCliente;
use App\Services\TelegramCvError;
use Illuminate\Contracts\Queue\ShouldBeEncrypted;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\DB;

class EnviarCodigoRegistroTelegram implements ShouldBeEncrypted, ShouldQueue
{
    use Queueable;

    public int $tries = 1;

    public int $timeout = 250;

    public function __construct(public int $id, public string $revision, public string $cuentaRevision, private string $codigo)
    {
        $this->onConnection('telegram-cv')->onQueue('telegram-cv');
    }

    public function handle(TelegramCvCliente $telegram): void
    {
        $p = RegistroPendiente::find($this->id);
        $c = TelegramCvCuenta::where('sistema', true)->first();
        if (! $p || $p->canal !== 'telegram' || $p->entrega_revision !== $this->revision || $p->entrega_estado !== 'en_cola' || $p->expira_en->isPast()) {
            return;
        }
        if (! $c?->lista() || $c->revision !== $this->cuentaRevision) {
            $this->fallar('Telegram del sistema cambió o está desconectado. Solicite un código nuevo.');

            return;
        }
        if ($c->no_antes_de?->isFuture()) {
            $seg = now()->diffInSeconds($c->no_antes_de);
            if ($seg <= 3) {
                usleep((int) (($seg + .1) * 1000000));
            } else {
                $this->fallar('Telegram requiere una espera antes de volver a enviar.');

                return;
            }
        }
        $n = RegistroPendiente::whereKey($p->id)->where('entrega_revision', $this->revision)->where('entrega_estado', 'en_cola')->update(['entrega_estado' => 'enviando']);
        if (! $n) {
            return;
        }
        $enviando = false;
        try {
            $o = $telegram->operar($c, 'resolver', ['destino' => $p->datos['telefono_telegram'], 'contacto' => 'Registro Mi CV']);
            if (! preg_match('/^[1-9][0-9]{0,23}$/D', (string) ($o['id'] ?? '')) || ! preg_match('/^-?[0-9]{1,24}$/D', (string) ($o['access_hash'] ?? ''))) {
                throw new TelegramCvError('destino');
            }
            $vigente = DB::transaction(function () use ($p, $o) {
                $a = RegistroPendiente::whereKey($p->id)->lockForUpdate()->first();
                if (! $a || $a->entrega_revision !== $this->revision || $a->expira_en->isPast()) {
                    return false;
                }$d = $a->datos;
                $d['telegram_id'] = (string) $o['id'];
                $a->update(['datos' => $d]);

                return true;
            });
            if (! $vigente) {
                return;
            }
            $enviando = true;
            $r = $telegram->operar($c, 'enviar', ['tipo' => 'mensaje', 'peer' => ['id' => (string) $o['id'], 'access_hash' => (string) $o['access_hash']], 'mensaje' => 'Mi CV · Código de registro: '.$this->codigo."\nVence en 15 minutos. No comparta este código. Si no lo solicitó, ignore este mensaje.", 'random_id' => (string) random_int(1, PHP_INT_MAX)]);
            if (! preg_match('/^[0-9]{1,24}$/D', (string) ($r['mensaje_id'] ?? ''))) {
                throw new TelegramCvError;
            }
            RegistroPendiente::whereKey($p->id)->where('entrega_revision', $this->revision)->update(['entrega_estado' => 'enviado', 'entrega_error' => null]);
        } catch (TelegramCvError $e) {
            $this->fallar($e->getMessage(), $enviando && in_array($e->motivo, ['conexion', 'servicio', 'ocupada'], true));
        } catch (\Throwable) {
            $this->fallar('No se pudo confirmar la entrega del código. Espere antes de pedir otro.', $enviando);
        }
    }

    private function fallar(string $mensaje, bool $incierto = false): void
    {
        RegistroPendiente::whereKey($this->id)->where('entrega_revision', $this->revision)->update(['entrega_estado' => $incierto ? 'incierto' : 'error', 'entrega_error' => mb_substr($mensaje, 0, 255)]);
    }

    public function failed(?\Throwable $e): void
    {
        $this->fallar('El servicio de Telegram se interrumpió. Solicite otro código cuando esté disponible.', true);
    }
}
