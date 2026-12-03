<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class StoreHeaderTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        // Se prueba el servidor (props de Inertia), no el front compilado.
        $this->withoutVite();
    }

    private function layout(): string
    {
        return file_get_contents(resource_path('js/layouts/StoreLayout.vue'));
    }

    // Criterio 13: a la izquierda de la cabecera esta el nombre de la tienda, con enlace a /.
    public function test_the_store_name_comes_from_app_name_and_is_shared_with_every_store_page()
    {
        config(['app.name' => 'Mi Tienda']);

        foreach (['/', '/carrito'] as $path) {
            $this->get($path)->assertInertia(fn (Assert $page) => $page
                ->where('name', 'Mi Tienda'));
        }
    }

    public function test_the_store_name_is_shared_for_logged_in_users_too()
    {
        config(['app.name' => 'Mi Tienda']);

        $this->actingAs(User::factory()->create())
            ->get('/')
            ->assertInertia(fn (Assert $page) => $page->where('name', 'Mi Tienda'));
    }

    public function test_the_example_environment_names_the_store_mi_tienda()
    {
        $this->assertStringContainsString(
            'APP_NAME="Mi Tienda"',
            file_get_contents(base_path('.env.example')),
        );
    }

    public function test_the_header_shows_the_store_name_as_a_link_to_the_home_page()
    {
        $layout = $this->layout();

        // Muestra la prop compartida (APP_NAME), no un texto escrito a mano.
        $this->assertStringContainsString('{{ $page.props.name }}', $layout);
        // Enlaza a la ruta `home` (/) generada por Wayfinder.
        $this->assertMatchesRegularExpression("/import \{[^}]*\bhome\b[^}]*\} from '@\/routes';/", $layout);
        $this->assertMatchesRegularExpression('/<Link\s+:href="home\(\)"[^>]*>.*?\{\{ \$page\.props\.name \}\}\s*<\/Link>/s', $layout);
        $this->assertSame('/', route('home', absolute: false));
    }

    // Criterio 13 de specs/carrito.md: flecha de volver antes del nombre, salvo en el catalogo.
    public function test_the_store_name_has_a_back_chevron_except_on_the_catalog()
    {
        $layout = $this->layout();

        $link = substr($layout, strpos($layout, ':href="home()"'), strpos($layout, '</Link>') - strpos($layout, ':href="home()"'));

        $this->assertMatchesRegularExpression("/import \{[^}]*\bChevronLeft\b[^}]*\} from '@lucide\/vue';/", $layout);
        // La flecha va dentro del enlace a / y antes del nombre.
        $this->assertLessThan(strpos($link, '$page.props.name'), strpos($link, '<ChevronLeft'));
        $this->assertStringContainsString('v-if="$page.component !== \'Catalog\'"', $link);
        // Se desliza a la izquierda al pasar el raton, salvo con movimiento reducido.
        $this->assertStringContainsString('group-hover:-translate-x-0.5', $link);
        $this->assertStringContainsString('motion-reduce:transition-none', $link);

        // El catalogo y el carrito usan este layout, con estos nombres de componente.
        $this->get('/')->assertInertia(fn (Assert $page) => $page->component('Catalog'));
        $this->get(route('cart.show'))->assertInertia(fn (Assert $page) => $page->component('Cart'));
    }

    public function test_the_store_name_is_on_the_left_of_the_header_before_the_navigation()
    {
        $layout = $this->layout();

        $header = substr($layout, strpos($layout, '<header'), strpos($layout, '</header>') - strpos($layout, '<header'));

        $this->assertStringContainsString('justify-between', $header);
        $this->assertLessThan(strpos($header, '<nav'), strpos($header, '$page.props.name'));
        $this->assertLessThan(strpos($header, 'Carrito'), strpos($header, '$page.props.name'));
    }

    // Criterio 5 de specs/iniciar-sesion.md: "Cerrar sesion" solo para el usuario con sesion.
    public function test_the_header_has_a_log_out_link_only_for_users_with_a_session()
    {
        $layout = $this->layout();

        $this->assertStringContainsString('Cerrar sesión', $layout);
        $this->assertMatchesRegularExpression("/import \{[^}]*\blogout\b[^}]*\} from '@\/routes';/", $layout);

        $userStart = strpos($layout, 'v-if="$page.props.auth.user"');
        $guestStart = strpos($layout, '<template v-else>');
        $this->assertNotFalse($userStart);
        $this->assertNotFalse($guestStart);

        $userBlock = substr($layout, $userStart, $guestStart - $userStart);
        $guestBlock = substr($layout, $guestStart);

        // El usuario con sesion ve "Dashboard" junto a "Cerrar sesion"; el visitante no ve "Cerrar sesion".
        $this->assertStringContainsString('Dashboard', $userBlock);
        $this->assertStringContainsString('Cerrar sesión', $userBlock);
        $this->assertStringContainsString(':href="logout()"', $userBlock);
        $this->assertStringContainsString('as="button"', $userBlock);
        $this->assertStringNotContainsString('Cerrar sesión', $guestBlock);
        $this->assertStringContainsString('Log in', $guestBlock);
    }

    public function test_logging_out_from_the_header_clears_the_client_cache_like_the_dashboard_menu()
    {
        $layout = $this->layout();

        $this->assertStringContainsString('router.flushAll()', $layout);
        $this->assertStringContainsString('@click="handleLogout"', $layout);
    }

    public function test_the_store_name_does_not_depend_on_being_logged_in()
    {
        $layout = $this->layout();

        // El enlace esta fuera de los bloques v-if/v-else de sesion: lo ven todos.
        $this->assertLessThan(
            strpos($layout, 'v-if="$page.props.auth.user"'),
            strpos($layout, '$page.props.name'),
        );
        $this->assertStringNotContainsString('<template v-else>'.PHP_EOL.'                    <Link :href="home()"', $layout);
    }
}
