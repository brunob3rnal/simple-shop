<?php

namespace Tests\Feature\Auth;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Laravel\Fortify\Features;
use Laravel\Passkeys\Contracts\PasskeyLoginResponse;
use Laravel\Passkeys\Http\Controllers\PasskeyLoginController;
use PHPUnit\Framework\Attributes\DataProvider;
use ReflectionMethod;
use Tests\TestCase;

class AuthenticationTest extends TestCase
{
    use RefreshDatabase;

    private const INCORRECT = 'Uno de los campos es incorrecto. Reinténtalo';

    protected function setUp(): void
    {
        parent::setUp();

        // Se prueba el servidor (props de Inertia), no el front compilado.
        $this->withoutVite();
    }

    /**
     * @return array<string, array{0: mixed, 1: mixed}>
     */
    public static function invalidOrEmptyCredentials(): array
    {
        return [
            'email vacio' => ['', 'password'],
            'email ausente' => [null, 'password'],
            'contraseña vacia' => ['alguien@example.com', ''],
            'contraseña ausente' => ['alguien@example.com', null],
            'los dos vacios' => ['', ''],
            'email con formato invalido' => ['no-es-un-email', 'password'],
            'email con formato invalido y contraseña vacia' => ['no-es-un-email', ''],
        ];
    }

    // Criterio 1: se entra con email y contrasena.
    public function test_login_screen_can_be_rendered()
    {
        $response = $this->get(route('login'));

        $response->assertOk();
    }

    public function test_the_login_screen_still_asks_for_email_and_password()
    {
        $form = file_get_contents(resource_path('js/pages/auth/Login.vue'));

        $this->assertStringContainsString('name="email"', $form);
        $this->assertStringContainsString('name="password"', $form);
    }

    // Criterio 3: con datos correctos se redirige al catalogo.
    public function test_users_can_authenticate_using_the_login_screen()
    {
        $user = User::factory()->create();

        $response = $this->post(route('login.store'), [
            'email' => $user->email,
            'password' => 'password',
        ]);

        $this->assertAuthenticated();
        $response->assertRedirect(route('home'));
    }

    // Criterio 4: si venia de una pagina que pedia sesion, vuelve a ella.
    public function test_a_guest_sent_to_login_from_a_protected_page_returns_to_it_after_logging_in()
    {
        $user = User::factory()->create();

        $this->get(route('dashboard'))->assertRedirect(route('login'));

        $this->post(route('login.store'), ['email' => $user->email, 'password' => 'password'])
            ->assertRedirect(route('dashboard'));

        $this->assertAuthenticated();
    }

    public function test_a_guest_whose_post_came_from_the_cart_returns_to_the_cart_after_logging_in()
    {
        $user = User::factory()->create();

        // Una accion protegida lanzada desde /carrito (como el "Pagar" de checkout.md).
        $this->from('/carrito')
            ->patch(route('profile.update'), ['name' => 'Alguien', 'email' => 'alguien@example.com'])
            ->assertRedirect(route('login'));

        $this->post(route('login.store'), ['email' => $user->email, 'password' => 'password'])
            ->assertRedirect(url('/carrito'));
    }

    public function test_without_a_page_that_asked_for_a_session_the_login_goes_to_the_catalog()
    {
        $user = User::factory()->create();

        $this->get(route('login'))->assertOk();

        $this->post(route('login.store'), ['email' => $user->email, 'password' => 'password'])
            ->assertRedirect(route('home'));
    }

    // Criterio 2: datos incorrectos => mensaje exacto, debajo del campo de email.
    public function test_users_can_not_authenticate_with_invalid_password()
    {
        $user = User::factory()->create();

        $this->post(route('login.store'), [
            'email' => $user->email,
            'password' => 'wrong-password',
        ])->assertSessionHasErrors(['email' => self::INCORRECT]);

        $this->assertGuest();
    }

    public function test_an_unknown_email_shows_the_same_message_so_it_does_not_reveal_who_is_registered()
    {
        $this->post(route('login.store'), [
            'email' => 'nadie@example.com',
            'password' => 'password',
        ])->assertSessionHasErrors(['email' => self::INCORRECT]);

        $this->assertGuest();
    }

    public function test_the_message_is_shown_under_the_email_field_and_not_under_the_password_field()
    {
        $user = User::factory()->create();

        $this->post(route('login.store'), ['email' => $user->email, 'password' => 'wrong-password'])
            ->assertSessionHasErrors('email')
            ->assertSessionDoesntHaveErrors('password');
    }

    // Criterio 8: vacios o con formato invalido => el mismo texto, siempre bajo el email.
    #[DataProvider('invalidOrEmptyCredentials')]
    public function test_empty_or_malformed_fields_show_the_same_message_under_the_email_field(mixed $email, mixed $password)
    {
        $this->post(route('login.store'), ['email' => $email, 'password' => $password])
            ->assertSessionHasErrors(['email' => self::INCORRECT])
            ->assertSessionDoesntHaveErrors('password');

        $this->assertGuest();
    }

    public function test_a_login_without_any_field_shows_the_same_message()
    {
        $this->post(route('login.store'), [])
            ->assertSessionHasErrors(['email' => self::INCORRECT])
            ->assertSessionDoesntHaveErrors('password');
    }

    public function test_the_login_form_does_not_let_the_browser_replace_the_exact_message()
    {
        $form = file_get_contents(resource_path('js/pages/auth/Login.vue'));

        $this->assertStringContainsString('novalidate', $form);
    }

    // El bloqueo por intentos se queda como viene (Sprint 2).
    public function test_users_are_rate_limited()
    {
        $user = User::factory()->create();

        RateLimiter::increment(md5('login'.implode('|', [$user->email, '127.0.0.1'])), amount: 5);

        $response = $this->post(route('login.store'), [
            'email' => $user->email,
            'password' => 'wrong-password',
        ]);

        $response->assertTooManyRequests();
    }

    // Criterio 6: al cerrar sesion se vuelve al catalogo.
    public function test_users_can_logout()
    {
        $user = User::factory()->create();

        $response = $this->actingAs($user)->post(route('logout'));

        $response->assertRedirect(route('home'));

        $this->assertGuest();
    }

    // Criterio 10: un usuario con sesion que abre /login o /register va al catalogo.
    public function test_a_logged_in_user_opening_the_login_screen_goes_to_the_catalog()
    {
        $this->actingAs(User::factory()->create())
            ->get(route('login'))
            ->assertRedirect(route('home'));
    }

    public function test_a_logged_in_user_opening_the_registration_screen_goes_to_the_catalog()
    {
        $this->skipUnlessFortifyHas(Features::registration());

        $this->actingAs(User::factory()->create())
            ->get(route('register'))
            ->assertRedirect(route('home'));
    }

    // Criterio 9: con 2FA o con passkey tambien se termina en el catalogo (o en intended).
    public function test_users_with_two_factor_enabled_are_redirected_to_two_factor_challenge()
    {
        $this->skipUnlessFortifyHas(Features::twoFactorAuthentication());

        Features::twoFactorAuthentication([
            'confirm' => true,
            'confirmPassword' => true,
        ]);

        $user = User::factory()->withTwoFactor()->create();

        $response = $this->post(route('login'), [
            'email' => $user->email,
            'password' => 'password',
        ]);

        $response->assertRedirect(route('two-factor.login'));
        $response->assertSessionHas('login.id', $user->id);
        $this->assertGuest();
    }

    public function test_after_the_two_factor_challenge_the_user_ends_in_the_catalog()
    {
        $this->skipUnlessFortifyHas(Features::twoFactorAuthentication());

        $user = User::factory()->withTwoFactor()->create();

        $this->post(route('login.store'), ['email' => $user->email, 'password' => 'password'])
            ->assertRedirect(route('two-factor.login'));

        $this->post(route('two-factor.login.store'), ['recovery_code' => 'recovery-code-1'])
            ->assertRedirect(route('home'));

        $this->assertAuthenticatedAs($user);
    }

    public function test_after_the_two_factor_challenge_the_user_returns_to_the_page_that_asked_for_a_session()
    {
        $this->skipUnlessFortifyHas(Features::twoFactorAuthentication());

        $user = User::factory()->withTwoFactor()->create();

        $this->get(route('dashboard'))->assertRedirect(route('login'));

        $this->post(route('login.store'), ['email' => $user->email, 'password' => 'password'])
            ->assertRedirect(route('two-factor.login'));

        $this->post(route('two-factor.login.store'), ['recovery_code' => 'recovery-code-1'])
            ->assertRedirect(route('dashboard'));

        $this->assertAuthenticatedAs($user);
    }

    public function test_the_passkey_login_goes_to_the_catalog_because_it_shares_the_login_destination()
    {
        $this->skipUnlessFortifyHas(Features::passkeys());

        // Fortify copia Fortify::redirects('login') a passkeys.redirect.
        $this->assertSame('/', config('passkeys.redirect'));

        // El controlador del login con passkey responde con el contrato PasskeyLoginResponse.
        $returnType = (new ReflectionMethod(PasskeyLoginController::class, 'store'))->getReturnType();
        $this->assertSame(PasskeyLoginResponse::class, (string) $returnType);
    }

    public function test_the_passkey_login_response_redirects_to_the_catalog_in_the_browser_and_in_json()
    {
        $this->skipUnlessFortifyHas(Features::passkeys());

        $browser = app(PasskeyLoginResponse::class)->toResponse(Request::create('/passkeys/login', 'POST'));
        $this->assertSame(url('/'), $browser->headers->get('Location'));
        $this->assertSame(url('/'), route('home'));

        $json = app(PasskeyLoginResponse::class)->toResponse(
            Request::create('/passkeys/login', 'POST', server: ['HTTP_ACCEPT' => 'application/json']),
        );
        $this->assertInstanceOf(JsonResponse::class, $json);
        $this->assertSame(['redirect' => route('home')], $json->getData(true));
    }

    public function test_the_passkey_login_response_returns_to_the_page_that_asked_for_a_session()
    {
        $this->skipUnlessFortifyHas(Features::passkeys());

        $this->withSession(['url.intended' => url('/carrito')]);
        $browser = app(PasskeyLoginResponse::class)->toResponse(Request::create('/passkeys/login', 'POST'));
        $this->assertSame(url('/carrito'), $browser->headers->get('Location'));

        $this->withSession(['url.intended' => url('/dashboard')]);
        $json = app(PasskeyLoginResponse::class)->toResponse(
            Request::create('/passkeys/login', 'POST', server: ['HTTP_ACCEPT' => 'application/json']),
        );
        $this->assertSame(['redirect' => url('/dashboard')], $json->getData(true));
    }
}
