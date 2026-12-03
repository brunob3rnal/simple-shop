<?php

namespace Tests\Feature;

use App\Models\Product;
use App\Models\User;
use App\Services\Payments\StripeGateway;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Mockery\MockInterface;
use Symfony\Component\Finder\Finder;
use Tests\TestCase;

/**
 * specs/checkout.md (BRAVOBRAVO-15). Los tests no llaman a Stripe: sustituyen StripeGateway por un mock.
 */
class CheckoutTest extends TestCase
{
    use RefreshDatabase;

    private const STRIPE_URL = 'https://checkout.stripe.com/c/pay/cs_test_fake';

    protected function setUp(): void
    {
        parent::setUp();

        // Se prueba el servidor (props de Inertia), no el front compilado.
        $this->withoutVite();
    }

    private function product(int $id = 1, string $name = 'Camiseta básica', int $cents = 1999): Product
    {
        return Product::factory()->create(['id' => $id, 'name' => $name, 'price_cents' => $cents]);
    }

    private function add(Product $product): void
    {
        $this->post(route('cart.products.store', $product));
    }

    /**
     * Usuario con sesión y un producto en el carrito, con el pago ya iniciado en Stripe
     * (sesión de Stripe "cs_test_mine" guardada por el servidor).
     */
    private function startCheckout(MockInterface $stripe, ?Product $product = null): Product
    {
        $product ??= $this->product();

        $stripe->shouldReceive('createCheckout')->once()->andReturn(['id' => 'cs_test_mine', 'url' => self::STRIPE_URL]);

        $this->actingAs(User::factory()->create());
        $this->add($product);
        $this->post(route('cart.checkout.store'))->assertRedirect(self::STRIPE_URL);

        return $product;
    }

    // Criterio 1: desde el carrito hay un boton "Pagar" que inicia el pago con Stripe.
    public function test_the_cart_with_products_shows_the_pay_button()
    {
        $this->add($this->product());

        $this->get(route('cart.show'))
            ->assertInertia(fn (Assert $page) => $page
                ->component('Cart')
                ->where('payLabel', 'Pagar'));

        $cart = file_get_contents(resource_path('js/pages/Cart.vue'));

        $this->assertStringContainsString('{{ payLabel }}', $cart);
        // El boton publica en la ruta cart.checkout.store (generada por Wayfinder).
        $this->assertStringContainsString("@/routes/cart/checkout'", $cart);
        $this->assertStringContainsString('checkout.store.url()', $cart);
    }

    public function test_the_pay_button_creates_a_stripe_session_and_redirects_to_stripe()
    {
        $this->mock(StripeGateway::class, function (MockInterface $mock) {
            $mock->shouldReceive('createCheckout')
                ->once()
                ->withArgs(fn (array $lines, string $successUrl, string $cancelUrl) => str_contains($successUrl, 'session_id={CHECKOUT_SESSION_ID}')
                    && str_starts_with($successUrl, route('cart.checkout.success'))
                    && $cancelUrl === route('cart.checkout.cancel'))
                ->andReturn(['id' => 'cs_test_mine', 'url' => self::STRIPE_URL]);
        });

        $this->actingAs(User::factory()->create());
        $this->add($this->product());

        $this->post(route('cart.checkout.store'))->assertRedirect(self::STRIPE_URL);
    }

    // Criterio 2: sin sesion, "Pagar" lleva a iniciar sesion y al entrar vuelve al carrito con sus productos.
    public function test_a_guest_who_pays_logs_in_and_returns_to_the_cart_with_its_products()
    {
        $this->mock(StripeGateway::class, fn (MockInterface $mock) => $mock->shouldNotReceive('createCheckout'));

        $user = User::factory()->create();
        $this->add($this->product());

        $this->from(route('cart.show'))
            ->post(route('cart.checkout.store'))
            ->assertRedirect(route('login'));

        $this->post(route('login.store'), ['email' => $user->email, 'password' => 'password'])
            ->assertRedirect(route('cart.show'));

        $this->get(route('cart.show'))
            ->assertInertia(fn (Assert $page) => $page
                ->has('lines', 1)
                ->where('lines.0.name', 'Camiseta básica')
                ->where('payLabel', 'Pagar'));
    }

    // Criterio 3: el monto sale del servidor, con los precios de la base de datos y una linea por producto.
    public function test_stripe_gets_one_line_per_product_with_database_prices_in_cents()
    {
        $shirt = $this->product(1, 'Camiseta básica', 1999);
        $mug = $this->product(2, 'Taza de cerámica', 950);

        $this->mock(StripeGateway::class, function (MockInterface $mock) {
            $mock->shouldReceive('createCheckout')
                ->once()
                ->withArgs(fn (array $lines) => $lines === [
                    // El precio de la camiseta cambio en la base de datos despues de agregarla.
                    ['name' => 'Camiseta básica', 'quantity' => 2, 'unit_amount_cents' => 2500],
                    ['name' => 'Taza de cerámica', 'quantity' => 1, 'unit_amount_cents' => 950],
                ])
                ->andReturn(['id' => 'cs_test_mine', 'url' => self::STRIPE_URL]);
        });

        $this->actingAs(User::factory()->create());
        $this->add($shirt);
        $this->add($shirt);
        $this->add($mug);

        $shirt->forceFill(['price_cents' => 2500])->save();

        // Un precio enviado por el navegador se ignora.
        $this->post(route('cart.checkout.store'), [
            'amount' => 1,
            'price_cents' => 1,
            'lines' => [['name' => 'Camiseta básica', 'quantity' => 2, 'unit_amount_cents' => 1]],
        ])->assertRedirect(self::STRIPE_URL);
    }

    // Criterio 4: con la tarjeta aprobada se muestra el mensaje exacto (arriba del carrito).
    public function test_a_paid_session_shows_the_exact_success_message_on_the_cart_page()
    {
        $stripe = $this->mock(StripeGateway::class);
        $this->startCheckout($stripe);
        $stripe->shouldReceive('isPaid')->with('cs_test_mine')->once()->andReturn(true);

        $this->get(route('cart.checkout.success', ['session_id' => 'cs_test_mine']))
            ->assertRedirect(route('cart.show'));

        $this->get(route('cart.show'))
            ->assertInertia(fn (Assert $page) => $page
                ->component('Cart')
                ->where('checkoutMessage', 'Compra realizada exitosamente'));

        $this->assertStringContainsString('{{ checkoutMessage }}', file_get_contents(resource_path('js/pages/Cart.vue')));
    }

    public function test_the_success_message_is_shown_only_once()
    {
        $stripe = $this->mock(StripeGateway::class);
        $this->startCheckout($stripe);
        $stripe->shouldReceive('isPaid')->with('cs_test_mine')->once()->andReturn(true);

        $this->get(route('cart.checkout.success', ['session_id' => 'cs_test_mine']));
        $this->get(route('cart.show'));

        $this->get(route('cart.show'))
            ->assertInertia(fn (Assert $page) => $page->where('checkoutMessage', null));
    }

    // Criterio 5: con la tarjeta rechazada (sesion sin pagar) no hay mensaje y el carrito queda igual.
    public function test_an_unpaid_session_shows_no_message_and_keeps_the_cart()
    {
        $stripe = $this->mock(StripeGateway::class);
        $product = $this->startCheckout($stripe);
        $stripe->shouldReceive('isPaid')->with('cs_test_mine')->once()->andReturn(false);

        $this->get(route('cart.checkout.success', ['session_id' => 'cs_test_mine']))
            ->assertRedirect(route('cart.show'));

        $this->assertSame([$product->id => 1], session('cart'));

        $this->get(route('cart.show'))
            ->assertInertia(fn (Assert $page) => $page
                ->where('checkoutMessage', null)
                ->has('lines', 1));
    }

    public function test_a_stripe_session_that_this_server_did_not_create_is_not_accepted()
    {
        $stripe = $this->mock(StripeGateway::class);
        $product = $this->startCheckout($stripe);
        // Aunque la sesion ajena este pagada, ni siquiera se le pregunta a Stripe.
        $stripe->shouldNotReceive('isPaid');

        $this->get(route('cart.checkout.success', ['session_id' => 'cs_test_someone_else']))
            ->assertRedirect(route('cart.show'));
        $this->get(route('cart.checkout.success'))
            ->assertRedirect(route('cart.show'));

        $this->assertSame([$product->id => 1], session('cart'));
        $this->get(route('cart.show'))
            ->assertInertia(fn (Assert $page) => $page->where('checkoutMessage', null));
    }

    // Criterio 6: con el carrito vacio no hay boton "Pagar" ni se crea un pago.
    public function test_an_empty_cart_has_no_pay_button()
    {
        $this->get(route('cart.show'))
            ->assertInertia(fn (Assert $page) => $page
                ->has('lines', 0)
                ->where('payLabel', null));

        $this->assertStringContainsString('v-if="payLabel"', file_get_contents(resource_path('js/pages/Cart.vue')));
    }

    public function test_paying_an_empty_cart_does_not_call_stripe()
    {
        $this->mock(StripeGateway::class, fn (MockInterface $mock) => $mock->shouldNotReceive('createCheckout'));

        $this->actingAs(User::factory()->create())
            ->post(route('cart.checkout.store'))
            ->assertRedirect(route('cart.show'));
    }

    // Criterio 7: si se cancela el pago en Stripe, se vuelve al carrito sin cambios.
    public function test_cancelling_returns_to_the_cart_without_changes()
    {
        $product = $this->startCheckout($this->mock(StripeGateway::class));

        $this->get(route('cart.checkout.cancel'))
            ->assertRedirect(route('cart.show'));

        $this->assertSame([$product->id => 1], session('cart'));
    }

    // Criterio 8: tras una compra exitosa el carrito queda vacio.
    public function test_a_successful_purchase_empties_the_cart()
    {
        $stripe = $this->mock(StripeGateway::class);
        $this->startCheckout($stripe);
        $stripe->shouldReceive('isPaid')->with('cs_test_mine')->once()->andReturn(true);

        $this->get(route('cart.checkout.success', ['session_id' => 'cs_test_mine']));

        $this->assertNull(session('cart'));
        $this->get(route('cart.show'))
            ->assertInertia(fn (Assert $page) => $page
                ->has('lines', 0)
                ->where('payLabel', null));
    }

    // Criterio 9: las claves de Stripe solo existen en .env.
    public function test_the_stripe_key_comes_only_from_the_environment()
    {
        $this->assertStringContainsString("env('STRIPE_SECRET')", file_get_contents(config_path('services.php')));
        $this->assertMatchesRegularExpression('/^STRIPE_SECRET=$/m', file_get_contents(base_path('.env.example')));
        $this->assertMatchesRegularExpression('/^\.env$/m', file_get_contents(base_path('.gitignore')));
    }

    public function test_no_stripe_key_is_hardcoded_in_the_repository()
    {
        // El patron se arma por partes para que este archivo no coincida consigo mismo.
        $pattern = '/(sk|pk|rk)_'.'(test|live)_[A-Za-z0-9]+/';

        $files = Finder::create()
            ->files()
            ->in([base_path('app'), base_path('config'), base_path('routes'), base_path('resources'), base_path('tests'), base_path('database')])
            ->append([base_path('.env.example'), base_path('README.md')]);

        foreach ($files as $file) {
            $this->assertDoesNotMatchRegularExpression(
                $pattern,
                $file->getContents(),
                "Posible clave de Stripe en {$file->getRelativePathname()}",
            );
        }
    }
}
