<?php

namespace App\Http\Controllers;

use App\Services\CartService;
use App\Services\Payments\StripeGateway;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Symfony\Component\HttpFoundation\Response;

/**
 * Checkout con Stripe en modo prueba (BRAVOBRAVO-15). Página de pago alojada por Stripe;
 * el pago se confirma al volver, preguntándole a Stripe (el webhook es BRAVOBRAVO-28).
 */
class CheckoutController extends Controller
{
    public const SUCCESS_MESSAGE = 'Compra realizada exitosamente';

    /** Id de la sesión de Stripe que creó este servidor para este usuario. */
    private const STRIPE_SESSION_KEY = 'checkout.stripe_session_id';

    public function store(Request $request, CartService $cart, StripeGateway $stripe): Response
    {
        $lines = $cart->lines();

        if ($lines->isEmpty()) {
            return redirect()->route('cart.show');
        }

        // Precios y cantidades salen del carrito en el servidor; no se lee nada del navegador.
        $checkout = $stripe->createCheckout(
            lines: $lines->map(fn (array $line): array => [
                'name' => $line['product']->name,
                'quantity' => $line['quantity'],
                'unit_amount_cents' => $line['product']->price_cents,
            ])->values()->all(),
            // Stripe sustituye el marcador {CHECKOUT_SESSION_ID}; no debe ir codificado.
            successUrl: route('cart.checkout.success').'?session_id={CHECKOUT_SESSION_ID}',
            cancelUrl: route('cart.checkout.cancel'),
        );

        $request->session()->put(self::STRIPE_SESSION_KEY, $checkout['id']);

        return Inertia::location($checkout['url']);
    }

    public function success(Request $request, CartService $cart, StripeGateway $stripe): RedirectResponse
    {
        $sessionId = $request->query('session_id');
        $expected = $request->session()->get(self::STRIPE_SESSION_KEY);

        $paid = is_string($sessionId)
            && is_string($expected)
            && $sessionId !== ''
            && hash_equals($expected, $sessionId)
            && $stripe->isPaid($sessionId);

        if (! $paid) {
            return redirect()->route('cart.show');
        }

        $cart->clear();
        $request->session()->forget(self::STRIPE_SESSION_KEY);

        return redirect()->route('cart.show')->with('checkoutMessage', self::SUCCESS_MESSAGE);
    }

    public function cancel(): RedirectResponse
    {
        return redirect()->route('cart.show');
    }
}
