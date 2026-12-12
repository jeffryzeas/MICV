<?php

namespace Tests\Feature;

use App\Http\Middleware\AceptaTerminos;
use App\Http\Middleware\CorreoVerificado;
use App\Models\Cliente;
use App\Models\Cyber;
use App\Models\Driver\Item;
use App\Models\Driver\Permiso;
use App\Models\JzChat;
use App\Models\JzMensaje;
use App\Models\User;
use App\Services\ChatCifrado;
use App\Services\ChatLimpieza;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Symfony\Component\Process\Process;
use Tests\TestCase;

/** Chat al estilo WhatsApp: adjuntos cifrados, subidas por partes, palomitas, reacciones, reenviar, temporales, ver una vez y Driver. */
class ChatWhatsappTest extends TestCase
{
    use RefreshDatabase;

    private array $tmp = [];

    protected function setUp(): void
    {
        parent::setUp();
        config(['app.key' => 'base64:'.base64_encode(str_repeat('x', 32)), 'chat.antivirus' => '/usr/bin/true']);
        $this->withoutMiddleware([CorreoVerificado::class, AceptaTerminos::class]);
        Storage::fake('local');
    }

    protected function tearDown(): void
    {
        foreach ($this->tmp as $f) {
            @unlink($f);
        }
        parent::tearDown();
    }

    private function usuario(string $rol = 'cliente', ?Cyber $cy = null): User
    {
        $id = Str::random(8);

        return User::create(['usuario' => 'U'.$id, 'name' => 'Usuario '.$id, 'email' => $id.'@example.test', 'password' => 'ClaveLarga12345', 'rol' => $rol, 'cyber_id' => $cy?->id, 'activo' => true]);
    }

    /** @return array{User, User, User, JzChat} admin, cliente, cyber, chat admin↔cliente */
    private function contexto(): array
    {
        $cy = Cyber::create(['codigo' => 'W-A', 'nombre' => 'Cyber A']);
        $admin = $this->usuario('admin');
        $cl = $this->usuario();
        $f = Cliente::create(['primer_nombre' => 'Ana', 'primer_apellido' => 'Prueba', 'user_id' => $cl->id, 'activo' => true]);
        $f->cybers()->attach($cy->id);
        $ag = $this->usuario('cyber', $cy);
        $ids = [$admin->id, $cl->id];
        sort($ids);

        return [$admin, $cl, $ag, JzChat::create(['uno_id' => $ids[0], 'dos_id' => $ids[1]])];
    }

    private function ffmpeg(array $args, string $ext): string
    {
        if (!is_executable((string) config('driver.ffmpeg')) || !is_executable((string) config('driver.ffprobe'))) {
            $this->markTestSkipped('Requiere ffmpeg y ffprobe.');
        }
        $f = sys_get_temp_dir().'/jz-'.Str::random(8).'.'.$ext;
        $this->tmp[] = $f;
        (new Process(array_merge([(string) config('driver.ffmpeg'), '-v', 'error', '-y'], $args, [$f])))->mustRun();

        return $f;
    }

    private function enviarTexto(User $u, JzChat $c, string $t, array $extra = []): int
    {
        return $this->actingAs($u)->postJson(route('chat.enviar', $c), ['clave' => (string) Str::uuid(), 'texto' => $t] + $extra)->assertCreated()->json('id');
    }

    public function test_video_por_partes_cifrado_en_disco_y_reproducible_por_rangos(): void
    {
        [$admin, $cl, , $chat] = $this->contexto();
        $video = $this->ffmpeg(['-f', 'lavfi', '-i', 'testsrc=size=320x240:rate=25:duration=2', '-f', 'lavfi', '-i', 'sine=frequency=500:duration=2',
            '-c:v', 'libx264', '-pix_fmt', 'yuv420p', '-c:a', 'aac', '-shortest', '-movflags', '+faststart'], 'mp4');
        $tam = filesize($video);
        $ini = $this->actingAs($cl)->postJson(route('chat.subidas', $chat), ['nombre' => 'Paseo.mp4', 'tamano' => $tam])->assertOk();
        $id = $ini->json('subida');
        // En partes de 20 KB (como si Nginx aceptara poco por petición).
        $h = fopen($video, 'rb');
        $k = 0;
        while (!feof($h) && ($b = fread($h, 20000)) !== '') {
            $p = sys_get_temp_dir().'/jz-parte-'.Str::random(6);
            $this->tmp[] = $p;
            file_put_contents($p, $b);
            $this->postJson(route('chat.subidas.trozo', $id), ['indice' => $k, 'trozo' => new UploadedFile($p, 'trozo', null, null, true)])->assertOk();
            if ($k === 0) { // reintento de la misma parte: no duplica
                $this->postJson(route('chat.subidas.trozo', $id), ['indice' => 0, 'trozo' => new UploadedFile($p, 'trozo', null, null, true)])->assertOk()->assertJsonPath('trozos', 1);
            }
            $k++;
        }
        fclose($h);
        $this->postJson(route('chat.enviar', $chat), ['clave' => (string) Str::uuid(), 'subida' => $id, 'texto' => 'Mire'])->assertCreated();
        $m = JzMensaje::firstOrFail();
        $this->assertSame('video', $m->tipo);
        $this->assertSame(320, $m->meta['ancho']);
        $this->assertNotNull($m->miniatura);
        $this->assertArrayNotHasKey('procesando', $m->meta);
        // En disco no está el video: está cifrado.
        $disco = Storage::disk('local')->path($m->archivo);
        $this->assertNotSame(hash_file('sha256', $video), hash_file('sha256', $disco));
        $this->assertStringNotContainsString('ftyp', file_get_contents($disco, false, null, 0, 64));
        $this->assertStringNotContainsString($m->llave, (string) \DB::table('jz_mensajes')->value('llave'));
        // El admin no es miembro de este chat… sí lo es aquí: el otro miembro lo reproduce por rangos.
        $r = $this->actingAs($admin)->get(route('chat.archivo', $m), ['Range' => 'bytes=100-1099']);
        $r->assertStatus(206)->assertHeader('Content-Range', 'bytes 100-1099/'.$tam);
        $this->assertSame(file_get_contents($video, false, null, 100, 1000), $r->streamedContent());
        $completo = $this->get(route('chat.archivo', $m))->assertOk();
        $this->assertSame(hash_file('sha256', $video), hash('sha256', $completo->streamedContent()));
        $this->get(route('chat.archivo', [$m, 'mini' => 1]))->assertOk()->assertHeader('Content-Type', 'image/jpeg');
        // Un tercero no puede.
        $otro = $this->usuario();
        $this->actingAs($otro)->get(route('chat.archivo', $m))->assertForbidden();
        $this->assertDatabaseCount('jz_subidas', 0);
    }

    public function test_subidas_rechazan_tipos_y_tamanos_y_partes_fuera_de_orden(): void
    {
        [, $cl, , $chat] = $this->contexto();
        $this->actingAs($cl)->postJson(route('chat.subidas', $chat), ['nombre' => 'virus.exe', 'tamano' => 10])->assertJsonValidationErrors('archivo');
        $this->postJson(route('chat.subidas', $chat), ['nombre' => 'largo.mp4', 'tamano' => 2 * 1024 ** 3])->assertJsonValidationErrors('archivo');
        $id = $this->postJson(route('chat.subidas', $chat), ['nombre' => 'a.mp3', 'tamano' => 100])->json('subida');
        $p = sys_get_temp_dir().'/jz-p'.Str::random(5);
        $this->tmp[] = $p;
        file_put_contents($p, str_repeat('a', 50));
        $this->postJson(route('chat.subidas.trozo', $id), ['indice' => 3, 'trozo' => new UploadedFile($p, 't', null, null, true)])
            ->assertStatus(409)->assertJsonPath('recibido', 0);
        // Otra persona no puede escribir en mi subida.
        $this->actingAs($this->usuario())->postJson(route('chat.subidas.trozo', $id), ['indice' => 0, 'trozo' => new UploadedFile($p, 't', null, null, true)])->assertNotFound();
        // Enviar una subida incompleta falla y no crea mensaje.
        $this->actingAs($cl)->postJson(route('chat.enviar', $chat), ['clave' => (string) Str::uuid(), 'subida' => $id])->assertJsonValidationErrors('archivo');
        $this->assertDatabaseCount('jz_mensajes', 0);
    }

    public function test_nota_de_voz_con_ondas_y_escuchado(): void
    {
        [$admin, $cl, , $chat] = $this->contexto();
        $ogg = $this->ffmpeg(['-f', 'lavfi', '-i', 'sine=frequency=300:duration=2', '-c:a', 'libopus'], 'ogg');
        $this->actingAs($cl)->post(route('chat.enviar', $chat), [
            'clave' => (string) Str::uuid(), 'voz' => 1, 'ondas' => [10, 50, 100, 20],
            'archivo' => new UploadedFile($ogg, 'nota-de-voz.ogg', 'audio/ogg', null, true),
        ], ['Accept' => 'application/json'])->assertCreated();
        $m = JzMensaje::firstOrFail();
        $this->assertSame('voz', $m->tipo);
        $this->assertSame([10, 50, 100, 20], $m->meta['ondas']);
        $this->assertEqualsWithDelta(2, $m->meta['duracion'], 0.2);
        $h = $this->actingAs($cl)->getJson(route('chat.historial', $chat))->assertOk();
        $h->assertJsonPath('mensajes.0.tipo', 'voz')->assertJsonPath('mensajes.0.escuchado', false)->assertJsonPath('mensajes.0.estado', 'enviado');
        // El que envía no la marca como escuchada.
        $this->postJson(route('chat.mensaje.escuchado', $m))->assertOk();
        $this->assertNull($m->fresh()->escuchado_en);
        $this->actingAs($admin)->postJson(route('chat.mensaje.escuchado', $m))->assertOk();
        $this->assertNotNull($m->fresh()->escuchado_en);
    }

    public function test_palomitas_enviado_entregado_leido_y_escribiendo(): void
    {
        [$admin, $cl, , $chat] = $this->contexto();
        $this->enviarTexto($cl, $chat, 'Hola');
        $this->actingAs($cl)->getJson(route('chat.historial', $chat))->assertJsonPath('mensajes.0.estado', 'enviado');
        // Al admin le llega (abre la lista): doble palomita gris.
        $this->actingAs($admin)->getJson(route('chat.lista'))->assertOk();
        $this->actingAs($cl)->getJson(route('chat.historial', $chat))->assertJsonPath('mensajes.0.estado', 'entregado');
        $this->actingAs($admin)->postJson(route('chat.estado', $chat), ['estado' => 'escribiendo'])->assertOk();
        $this->actingAs($cl)->getJson(route('chat.historial', $chat))->assertJsonPath('estado', 'escribiendo');
        $this->actingAs($cl)->getJson(route('chat.lista'))->assertJsonPath('chats.0.estado', 'escribiendo')->assertJsonPath('chats.0.ultimo_estado', 'entregado');
        $this->actingAs($admin)->postJson(route('chat.leer', $chat), ['hasta' => 999])->assertOk();
        $this->actingAs($cl)->getJson(route('chat.historial', $chat))->assertJsonPath('mensajes.0.estado', 'leido');
    }

    public function test_responder_reaccionar_y_reenviar(): void
    {
        [$admin, $cl, $ag, $chat] = $this->contexto();
        $a = $this->enviarTexto($admin, $chat, '¿Viene mañana?');
        $b = $this->enviarTexto($cl, $chat, 'Sí, a las 8', ['respuesta_id' => $a]);
        $this->actingAs($cl)->getJson(route('chat.historial', $chat))
            ->assertJsonPath('mensajes.1.respuesta.id', $a)
            ->assertJsonPath('mensajes.1.respuesta.texto', '¿Viene mañana?');
        // No se puede responder a un mensaje de otro chat.
        $otro = JzChat::create(['uno_id' => min($cl->id, $ag->id), 'dos_id' => max($cl->id, $ag->id)]);
        $this->postJson(route('chat.enviar', $otro), ['clave' => (string) Str::uuid(), 'texto' => 'x', 'respuesta_id' => $a])->assertStatus(422);
        $this->postJson(route('chat.mensaje.reaccion', $a), ['emoji' => '👍'])->assertOk();
        $this->postJson(route('chat.mensaje.reaccion', $a), ['emoji' => '❤️'])->assertOk(); // cambia, no suma
        $this->postJson(route('chat.mensaje.reaccion', $a), ['emoji' => '<b>'])->assertStatus(422);
        $this->postJson(route('chat.mensaje.reaccion', $a), ['emoji' => 'hola'])->assertStatus(422);
        $this->actingAs($admin)->postJson(route('chat.mensaje.reaccion', $a), ['emoji' => '❤️'])->assertOk();
        $this->postJson(route('chat.sincronizar', $chat), ['ids' => [$a]])
            ->assertJsonPath('mensajes.0.reacciones.0.emoji', '❤️')->assertJsonPath('mensajes.0.reacciones.0.n', 2)->assertJsonPath('mensajes.0.reacciones.0.mia', true);
        $this->actingAs($cl)->postJson(route('chat.mensaje.reaccion', $a), ['emoji' => null])->assertOk();
        $this->postJson(route('chat.sincronizar', $chat), ['ids' => [$a]])->assertJsonPath('mensajes.0.reacciones.0.n', 1);
        // Reenviar al agente de su cyber.
        $this->postJson(route('chat.reenviar'), ['mensajes' => [$b], 'destinos' => [$ag->id]])->assertOk()->assertJsonPath('enviados', 1);
        $this->assertTrue(JzMensaje::where('chat_id', $otro->id)->where('reenviado', true)->where('user_id', $cl->id)->exists());
        // A alguien fuera de sus contactos, no.
        $this->postJson(route('chat.reenviar'), ['mensajes' => [$b], 'destinos' => [$this->usuario()->id]])->assertForbidden();
        // Un mensaje de un chat ajeno, tampoco.
        $this->actingAs($ag)->postJson(route('chat.reenviar'), ['mensajes' => [$a], 'destinos' => [$cl->id]])->assertForbidden();
    }

    public function test_editar_y_borrar_para_todos_tienen_tiempo_limite(): void
    {
        [$admin, $cl, , $chat] = $this->contexto();
        $id = $this->enviarTexto($cl, $chat, 'Texto');
        $this->patchJson(route('chat.mensaje.editar', $id), ['texto' => 'Corregido'])->assertOk();
        JzMensaje::whereKey($id)->update(['created_at' => now()->subMinutes(20)]);
        $this->patchJson(route('chat.mensaje.editar', $id), ['texto' => 'Tarde'])->assertStatus(422);
        JzMensaje::whereKey($id)->update(['created_at' => now()->subDays(3)]);
        $this->deleteJson(route('chat.mensaje.eliminar', $id), ['para' => 'todos'])->assertStatus(422);
        $this->deleteJson(route('chat.mensaje.eliminar', $id), ['para' => 'mi'])->assertOk();
    }

    public function test_mensajes_temporales_desaparecen(): void
    {
        [$admin, $cl, , $chat] = $this->contexto();
        $this->actingAs($cl)->patchJson(route('chat.temporal', $chat), ['segundos' => 3600])->assertJsonValidationErrors('segundos');
        $this->patchJson(route('chat.temporal', $chat), ['segundos' => 86400])->assertOk();
        $h = $this->getJson(route('chat.historial', $chat))->assertJsonPath('temporal', 86400);
        $this->assertStringContainsString('Usted activó los mensajes temporales', $h->json('mensajes.0.texto'));
        $this->actingAs($admin)->getJson(route('chat.historial', $chat))->assertJsonPath('mensajes.0.texto', fn ($t) => str_contains($t, 'Ana Prueba activó') && str_contains($t, '24 horas'));
        $id = $this->enviarTexto($cl, $chat, 'Esto se borra');
        $m = JzMensaje::find($id);
        $this->assertEqualsWithDelta(now()->addDay()->timestamp, $m->expira_en->timestamp, 5);
        $this->travel(25)->hours();
        $this->getJson(route('chat.historial', $chat))->assertJsonMissing(['id' => $id]);
        $this->postJson(route('chat.sincronizar', $chat), ['ids' => [$id]])->assertJsonPath('quitar.0', $id);
        ChatLimpieza::ejecutar();
        $this->assertNull(JzMensaje::find($id));
    }

    public function test_ver_una_vez_solo_quien_recibe_y_una_sola_vez(): void
    {
        [$admin, $cl, , $chat] = $this->contexto();
        $foto = sys_get_temp_dir().'/jz-'.Str::random(6).'.png';
        $this->tmp[] = $foto;
        $img = imagecreatetruecolor(40, 30);
        imagepng($img, $foto);
        $modules = config('micv.pdf.node_modules', base_path('node_modules'));
        if (!is_dir($modules.'/sharp')) {
            $this->markTestSkipped('Requiere sharp.');
        }
        $this->actingAs($admin)->post(route('chat.enviar', $chat), ['clave' => (string) Str::uuid(), 'una_vez' => 1, 'archivo' => new UploadedFile($foto, 'f.png', 'image/png', null, true)], ['Accept' => 'application/json'])->assertCreated();
        $m = JzMensaje::firstOrFail();
        $this->assertTrue($m->una_vez);
        $this->getJson(route('chat.historial', $chat))->assertJsonPath('mensajes.0.archivo', null)->assertJsonPath('mensajes.0.miniatura', null);
        $this->get(route('chat.archivo', $m))->assertForbidden();
        $this->postJson(route('chat.mensaje.abrir', $m))->assertForbidden();
        $this->actingAs($cl)->get(route('chat.archivo', $m))->assertStatus(410);
        $this->postJson(route('chat.reenviar'), ['mensajes' => [$m->id], 'destinos' => [$admin->id]])->assertStatus(422);
        $this->postJson(route('chat.mensaje.abrir', $m))->assertOk();
        $this->get(route('chat.archivo', $m))->assertOk();
        $this->get(route('chat.archivo', [$m, 'descargar' => 1]))->assertForbidden();
        $this->postJson(route('chat.mensaje.abrir', $m))->assertStatus(410);
        $this->travel(4)->minutes();
        $this->get(route('chat.archivo', $m))->assertStatus(410);
        ChatLimpieza::ejecutar();
        $this->assertNull($m->fresh()->archivo);
        $this->getJson(route('chat.historial', $chat))->assertJsonPath('mensajes.0.abierto', true);
    }

    public function test_enviar_desde_driver_da_permiso_de_ver_al_que_recibe(): void
    {
        [$admin, $cl, $ag, $chat] = $this->contexto();
        $item = Item::create(['owner_id' => $admin->id, 'tipo' => 'archivo', 'nombre' => 'Contrato.pdf', 'ext' => 'pdf', 'clase' => 'pdf', 'mime' => 'application/pdf', 'tamano' => 1234]);
        $secreto = Item::create(['owner_id' => $admin->id, 'tipo' => 'archivo', 'nombre' => 'Secreto.pdf', 'ext' => 'pdf', 'clase' => 'pdf', 'tamano' => 5]);
        // El cliente no tiene Driver: no puede usar esta opción.
        $this->actingAs($cl)->postJson(route('chat.driver', $chat), ['items' => [$item->uuid]])->assertForbidden();
        $this->actingAs($admin)->postJson(route('chat.driver', $chat), ['items' => [$item->uuid], 'texto' => 'Revíselo'])->assertCreated();
        $this->assertTrue(Permiso::where('item_id', $item->id)->where('user_id', $cl->id)->where('rol', 'ver')->exists());
        $this->assertFalse(Permiso::where('item_id', $secreto->id)->exists());
        $this->actingAs($cl)->getJson(route('chat.historial', $chat))
            ->assertJsonPath('mensajes.0.tipo', 'driver')
            ->assertJsonPath('mensajes.0.driver.nombre', 'Contrato.pdf')
            ->assertJsonPath('mensajes.0.driver.acceso', true)
            ->assertJsonPath('mensajes.0.texto', 'Revíselo');
        // Ahora el cliente sí entra al Driver, pero solo puede enviar lo que ya ve y a quien también lo ve.
        $chat2 = JzChat::create(['uno_id' => min($cl->id, $ag->id), 'dos_id' => max($cl->id, $ag->id)]);
        $this->actingAs($cl)->postJson(route('chat.driver', $chat2), ['items' => [$item->uuid]])->assertJsonValidationErrors('items');
        $this->postJson(route('chat.driver', $chat2), ['items' => [$secreto->uuid]])->assertForbidden();
        $this->assertFalse(Permiso::where('item_id', $item->id)->where('user_id', $ag->id)->exists());
        // Si el admin borra el archivo, la tarjeta queda sin acceso.
        $item->update(['eliminado_en' => now()]);
        $this->getJson(route('chat.historial', $chat))->assertJsonPath('mensajes.0.driver.acceso', false)->assertJsonPath('mensajes.0.driver.url', null);
    }

    public function test_foto_pierde_metadatos_gps(): void
    {
        [$admin, $cl, , $chat] = $this->contexto();
        if (!is_dir(config('micv.pdf.node_modules', base_path('node_modules')).'/sharp')) {
            $this->markTestSkipped('Requiere sharp.');
        }
        $jpg = $this->ffmpeg(['-f', 'lavfi', '-i', 'color=c=red:s=64x48', '-frames:v', '1'], 'jpg');
        $txt = 'GPS-SECRETO-9.93';
        $b = file_get_contents($jpg);
        file_put_contents($jpg, substr($b, 0, 2)."\xFF\xFE".pack('n', strlen($txt) + 2).$txt.substr($b, 2)); // comentario con datos privados
        $this->assertStringContainsString('GPS-SECRETO', file_get_contents($jpg));
        $this->actingAs($cl)->post(route('chat.enviar', $chat), ['clave' => (string) Str::uuid(), 'archivo' => new UploadedFile($jpg, 'foto.jpg', 'image/jpeg', null, true)], ['Accept' => 'application/json'])->assertCreated();
        $m = JzMensaje::firstOrFail();
        $plano = sys_get_temp_dir().'/jz-'.Str::random(6);
        $this->tmp[] = $plano;
        ChatCifrado::descifrarA(Storage::disk('local')->path($m->archivo), $m->llave, $plano);
        $this->assertStringNotContainsString('GPS-SECRETO', file_get_contents($plano));
        $this->assertSame([64, 48], array_slice(getimagesize($plano), 0, 2));
    }

    public function test_video_no_compatible_se_convierte_a_mp4(): void
    {
        [, $cl, , $chat] = $this->contexto();
        $avi = $this->ffmpeg(['-f', 'lavfi', '-i', 'testsrc=size=160x120:rate=10:duration=1', '-c:v', 'mpeg4'], 'mp4');
        $this->actingAs($cl)->post(route('chat.enviar', $chat), ['clave' => (string) Str::uuid(), 'archivo' => new UploadedFile($avi, 'viejo.mp4', 'video/mp4', null, true)], ['Accept' => 'application/json'])->assertCreated();
        $m = JzMensaje::firstOrFail();
        $this->assertArrayNotHasKey('procesando', $m->meta);
        $this->assertArrayNotHasKey('error_video', $m->meta);
        $plano = sys_get_temp_dir().'/jz-'.Str::random(6);
        $this->tmp[] = $plano;
        ChatCifrado::descifrarA(Storage::disk('local')->path($m->archivo), $m->llave, $plano);
        $p = \App\Services\ChatAdjunto::probar($plano);
        $this->assertSame('h264', $p['streams'][0]['codec_name']);
    }
}
