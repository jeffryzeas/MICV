<?php

namespace Tests;

use Illuminate\Foundation\Testing\TestCase as BaseTestCase;

abstract class TestCase extends BaseTestCase
{
    //

    /** Otro administrador activo: el sistema no deja quitar al último. */
    protected function otroAdmin(): \App\Models\User
    {
        return \App\Models\User::forceCreate(['name' => 'Respaldo', 'usuario' => 'RESPALDO', 'email' => 'respaldo@x.test', 'password' => 'Prueba12345678', 'rol' => 'admin', 'activo' => true, 'email_verified_at' => now()]);
    }
}
