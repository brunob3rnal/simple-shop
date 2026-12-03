# Tienda

Laravel + Vue (Inertia). Moneda USD; los precios se manejan como enteros en centavos.
Las specs están en `specs/` (Spec-Driven Development).

El nombre de la tienda que se ve a la izquierda de la cabecera (`Mi Tienda`) sale de `APP_NAME` en el `.env`. Como lleva un espacio, el valor va **entre comillas**: `APP_NAME="Mi Tienda"` (sin comillas, Laravel no puede leer el `.env`).

## Catálogo (BRAVOBRAVO-13)

El catálogo está en `/` y se ve sin iniciar sesión. Lista los productos ordenados por id, con el precio en USD (`$19.99`); se guardan como enteros en centavos (`price_cents`).

Para cargar los 3 productos:

```
php artisan migrate
php artisan db:seed
```

`php artisan db:seed` se puede ejecutar varias veces sin fallar ni duplicar nada: los productos tienen ids fijos 1 a 3 (se actualizan) y el usuario de prueba (`test@example.com`, contraseña `password`) solo se crea si no existe. Ninguno de los dos seeders usa Faker.

En la demo conviene cargar solo los productos, para no crear un usuario con contraseña conocida:

```
php artisan db:seed --class=ProductSeeder
```

Si no hay productos, el catálogo muestra `No hay productos disponibles`.

## Carrito (BRAVOBRAVO-14)

Cada producto del catálogo tiene un botón "Agregar al carrito". El carrito se ve en `/carrito` (enlace "Carrito" en la cabecera) y lo puede usar cualquier visitante, sin iniciar sesión.

- **Dónde vive:** en la sesión de Laravel (Sprint 1); en el Sprint 2 pasará a la base de datos. Toda la lógica está en `App\Services\CartService`.
- **Qué guarda:** solo el id del producto y la cantidad. Los precios, subtotales y el total se calculan siempre en el servidor con los precios de la base de datos, en centavos USD.
- **Cantidades:** agregar un producto que ya está en el carrito sube su cantidad en 1, sin máximo. Quitar productos y cambiar cantidades no está en el Sprint 1.
- **Sesión:** al iniciar sesión el carrito se conserva; al cerrar sesión se vacía. El carrito de un visitante se pierde a los 120 minutos sin actividad (`SESSION_LIFETIME`).

## Registro (BRAVOBRAVO-11)

El formulario de `/register` pide nombre, edad (entero de 1 a 120), email y contraseña (con su confirmación). Solo el registro exige mínimo 8 caracteres y ninguna otra regla; restablecer y cambiar la contraseña siguen con las reglas del starter hasta la Story del Sprint 2 "Contraseña segura con 7 criterios".

- **Mensajes:** los errores de nombre, edad, email y contraseña salen en español con el texto exacto de `specs/registro.md`. El formulario lleva `novalidate` para que el navegador no los tape con sus propios avisos. El resto de la pantalla sigue en inglés (traducción completa: Story del Sprint 2 "Idioma de la interfaz").
- **Tras registrarse** no se inicia sesión: se redirige al login con el mensaje `Cuenta creada`. El carrito del visitante se conserva (vive en la sesión) hasta que inicia sesión.
- **Edad:** columna `age` (opcional en la base de datos, obligatoria en el formulario).
- **Verificación de email desactivada** en el Sprint 1: ninguna ruta pide el email verificado y el registro no envía ningún correo. La columna `email_verified_at` se queda en la base de datos.

## Iniciar sesión (BRAVOBRAVO-12)

Se entra con email y contraseña desde `/login` (enlace "Log in" de la cabecera).

- **Destino:** con datos correctos va al catálogo (`/`); si venía de una página que pedía sesión, vuelve a ella. Lo mismo vale para el reto de verificación en dos pasos (2FA) y para los passkeys. El destino se configura en `config/fortify.php` (`redirects.login`) y los passkeys lo heredan.
- **Errores:** datos incorrectos, email o contraseña vacíos y email con formato inválido muestran el mismo texto, `Uno de los campos es incorrecto. Reinténtalo`, debajo del campo de email. El texto está en `lang/en/auth.php` (clave `failed`, en español hasta la Story del Sprint 2 "Idioma de la interfaz"). El formulario lleva `novalidate` para que el navegador no muestre sus propios avisos. El mensaje de bloqueo por intentos fallidos no se ha tocado.
- **Cabecera:** el usuario con sesión ve "Dashboard" y "Cerrar sesión"; al cerrar sesión vuelve al catálogo y el carrito se vacía. Iniciar sesión conserva el carrito.
- **Con sesión iniciada**, abrir `/login` o `/register` redirige al catálogo.
- Siguen igual que en el starter: "Remember me", "Forgot your password?", passkeys, 2FA y "Sign up".

## Checkout con Stripe (BRAVOBRAVO-15)

Pago del carrito con **Stripe Checkout alojado** en **modo prueba**. Para pagar hay que iniciar sesión; el catálogo y el carrito funcionan sin sesión.

### Claves necesarias

| Variable        | Qué es                                      | Dónde se obtiene                                       |
| --------------- | ------------------------------------------- | ------------------------------------------------------ |
| `STRIPE_SECRET` | Clave secreta **de prueba** (`sk_test_...`) | Stripe Dashboard (modo prueba) → Developers → API keys |

- Va solo en el `.env` local. Está vacía en `.env.example`. **Nunca** se sube al repo.
- No hacen falta la clave publicable, el Stripe CLI ni webhooks: el usuario es redirigido a la página de pago de Stripe.

### Cómo funciona

1. En `/carrito` el botón **Pagar** (solo si hay productos) hace `POST /carrito/pagar`. Sin sesión, lleva a iniciar sesión y al entrar vuelve al carrito.
2. El servidor crea una sesión de Checkout con **una línea por producto**: nombre, cantidad y precio unitario en centavos USD, tomados de `CartService` y de la base de datos. El navegador no envía ningún precio. El id de esa sesión se guarda en la sesión de Laravel y se redirige a Stripe.
3. Al pagar, Stripe vuelve a `/carrito/pagar/exito?session_id=cs_test_...`. El servidor solo acepta el id que guardó y **le pregunta a Stripe** si quedó pagada (`payment_status === 'paid'`). Entonces vacía el carrito y muestra `Compra realizada exitosamente` arriba del carrito.
4. Con la tarjeta rechazada, Stripe muestra el error en su página y el usuario puede reintentar o cancelar. Al cancelar, Stripe vuelve a `/carrito/pagar/cancelar`, que lleva al carrito sin cambios.

El pago se confirma al volver de Stripe: si el usuario cierra la pestaña antes de volver, la app no se entera del pago. La confirmación con webhook es la Story BRAVOBRAVO-28. El pedido todavía no se guarda en la base de datos (BRAVOBRAVO-16).

### Tarjetas de prueba

Cualquier fecha futura y cualquier CVC.

| Tarjeta               | Resultado                                           |
| --------------------- | --------------------------------------------------- |
| `4242 4242 4242 4242` | Aprobada                                            |
| `4000 0000 0000 0002` | Rechazada (el error lo muestra Stripe en su página) |

### Tests

```
php artisan test --filter=CheckoutTest
```

Los tests no llaman a Stripe: sustituyen `StripeGateway` por un mock.
