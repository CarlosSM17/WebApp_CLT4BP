<?php

namespace Database\Seeders;

/**
 * Solo los instructores de prueba (instructor01 a instructor03@clt4bp.test), sin estudiantes ni curso. El arranque en
 * Railway lo corre si CLT4BP_PRUEBA_PASSWORD está definida; se puede repetir y no cambia contraseñas.
 */
class InstructoresPruebaSeeder extends CuentasPruebaSeeder
{
    public function run(): void
    {
        $this->instructores($this->password());
    }
}
