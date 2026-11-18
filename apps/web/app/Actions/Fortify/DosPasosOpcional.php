<?php

namespace App\Actions\Fortify;

use Laravel\Fortify\Actions\RedirectIfTwoFactorAuthenticatable;

/**
 * El paso del inicio de sesión que pide el código. Con la verificación en dos pasos apagada (CLT4BP_DOS_PASOS, en
 * config/clt4bp.php) se entra solo con la contraseña, aunque la cuenta la hubiera activado antes.
 */
class DosPasosOpcional extends RedirectIfTwoFactorAuthenticatable
{
    public function handle($request, $next)
    {
        return config('clt4bp.dos_pasos') ? parent::handle($request, $next) : $next($request);
    }
}
