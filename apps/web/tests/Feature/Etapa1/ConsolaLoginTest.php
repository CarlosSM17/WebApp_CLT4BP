<?php

namespace Tests\Feature\Etapa1;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\CreaUsuarios;
use Tests\TestCase;

class ConsolaLoginTest extends TestCase
{
    use CreaUsuarios, RefreshDatabase;

    private function login(array $datos)
    {
        return $this->postJson('/api/v1/auth/login', ['device_name' => 'pruebas', ...$datos]);
    }

    public function test_un_estudiante_no_puede_entrar_a_la_consola(): void
    {
        $e = $this->estudiante();
        $this->login(['email' => $e->email, 'password' => 'password'])->assertForbidden();
    }

    public function test_un_instructor_sin_dos_pasos_recibe_403(): void
    {
        $i = User::factory()->create();
        $i->assignRole('instructor');
        $this->login(['email' => $i->email, 'password' => 'password'])->assertForbidden();
    }

    public function test_sin_codigo_pide_el_segundo_factor(): void
    {
        [$i] = $this->instructorCon2fa();
        $this->login(['email' => $i->email, 'password' => 'password'])
            ->assertStatus(422)
            ->assertJson(['requires_two_factor' => true]);
    }

    public function test_con_codigo_valido_entrega_un_token_que_sirve(): void
    {
        [$i, $secreto] = $this->instructorCon2fa();
        $token = $this->login(['email' => $i->email, 'password' => 'password', 'code' => $this->codigoTotp($secreto)])
            ->assertOk()
            ->json('token');

        $this->withToken($token)->getJson('/api/v1/auth/me')->assertOk()->assertJsonPath('data.email', $i->email);
    }

    public function test_codigo_de_recuperacion_sirve_una_sola_vez(): void
    {
        [$i] = $this->instructorCon2fa();
        $datos = ['email' => $i->email, 'password' => 'password', 'recovery_code' => 'codigo-recuperacion-1'];

        $this->login($datos)->assertOk();
        $this->login($datos)->assertStatus(422);
    }

    public function test_un_instructor_suspendido_no_entra(): void
    {
        [$i, $secreto] = $this->instructorCon2fa();
        $i->forceFill(['suspendido_at' => now()])->save();
        $this->login(['email' => $i->email, 'password' => 'password', 'code' => $this->codigoTotp($secreto)])
            ->assertForbidden();
    }

    public function test_sin_dos_pasos_basta_la_contrasena_a_quien_nunca_la_activo(): void
    {
        config(['clt4bp.dos_pasos' => false]);
        $i = User::factory()->create();
        $i->assignRole('instructor');

        $token = $this->login(['email' => $i->email, 'password' => 'password'])->assertOk()
            ->assertJsonPath('user.requiere_dos_pasos', false)->json('token');
        $this->withToken($token)->getJson('/api/v1/auth/me')->assertOk()->assertJsonPath('data.email', $i->email);
    }

    public function test_sin_dos_pasos_no_se_pide_el_codigo_a_quien_ya_la_tenia(): void
    {
        config(['clt4bp.dos_pasos' => false]);
        [$i] = $this->instructorCon2fa();

        $token = $this->login(['email' => $i->email, 'password' => 'password'])->assertOk()->json('token');
        $this->withToken($token)->getJson('/api/v1/auth/me')->assertOk()->assertJsonPath('data.email', $i->email);
    }

    public function test_sin_dos_pasos_siguen_las_demas_reglas(): void
    {
        config(['clt4bp.dos_pasos' => false]);
        $e = $this->estudiante();
        $this->login(['email' => $e->email, 'password' => 'password'])->assertForbidden();
        $this->login(['email' => $e->email, 'password' => 'otra'])->assertStatus(422);

        $i = User::factory()->create(['suspendido_at' => now()]);
        $i->assignRole('instructor');
        $this->login(['email' => $i->email, 'password' => 'password'])->assertForbidden();
    }

    public function test_sin_dos_pasos_la_web_no_manda_al_personal_a_activarla(): void
    {
        config(['clt4bp.dos_pasos' => false]);
        $i = User::factory()->create();
        $i->assignRole('instructor');

        $this->actingAs($i)->get('/dashboard')->assertOk();

        config(['clt4bp.dos_pasos' => true]);
        $this->actingAs($i)->get('/dashboard')->assertRedirect(route('security.edit'));
    }

    public function test_sin_dos_pasos_entrar_a_la_web_no_pide_el_codigo_aunque_la_cuenta_lo_tenga(): void
    {
        config(['clt4bp.dos_pasos' => false]);
        [$i] = $this->instructorCon2fa();

        $this->post('/login', ['email' => $i->email, 'password' => 'password'])->assertRedirect(route('dashboard', absolute: false));
        $this->assertAuthenticatedAs($i);
    }

    public function test_con_dos_pasos_la_web_si_pide_el_codigo(): void
    {
        [$i] = $this->instructorCon2fa();

        $this->post('/login', ['email' => $i->email, 'password' => 'password'])->assertRedirect(route('two-factor.login'));
        $this->assertGuest();
    }

    public function test_sin_dos_pasos_seguridad_no_ofrece_activarla(): void
    {
        $i = $this->instructor();
        $this->withSession(['auth.password_confirmed_at' => time()]);

        config(['clt4bp.dos_pasos' => false]);
        $this->actingAs($i)->get('/settings/security')->assertOk()
            ->assertInertia(fn ($p) => $p->where('canManageTwoFactor', false)->missing('twoFactorEnabled'));

        config(['clt4bp.dos_pasos' => true]);
        $this->actingAs($i)->get('/settings/security')->assertOk()
            ->assertInertia(fn ($p) => $p->where('canManageTwoFactor', true));
    }
}
