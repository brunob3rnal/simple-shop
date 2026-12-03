# Iniciar sesión

| Campo        | Valor            |
| ------------ | ---------------- |
| Jira         | BRAVOBRAVO-12    |
| Epic         | Login y registro |
| Sprint       | Sprint 1         |
| Story points | 2                |
| Estado       | Por hacer        |

## Descripción

Permitir que un usuario registrado entre con su cuenta.

## Tecnología

- Laravel + Vue (Inertia)
- Parte del login que ya trae el starter kit (Laravel Fortify), adaptado a esta Story.

## Depende de

- Registro (BRAVOBRAVO-11): para entrar hay que tener cuenta.
- Carrito de compras (BRAVOBRAVO-14): iniciar sesión conserva el carrito y cerrar sesión lo vacía.

Lo usa: Checkout con Stripe (BRAVOBRAVO-15): si alguien sin sesión pulsa "Pagar" se le lleva a iniciar sesión y, al entrar, vuelve al carrito.

## Criterios de aceptación

Cada criterio debe poder comprobarse con sí o no, y tener al menos un test.

1. Se entra con email y contraseña.
2. Con datos incorrectos se muestra: `Uno de los campos es incorrecto. Reinténtalo`
3. Con datos correctos se redirige al catálogo.
4. Si el usuario venía de una página que pedía sesión, al entrar vuelve a esa página.
5. En la cabecera de la tienda, el usuario con sesión ve un enlace "Cerrar sesión"; el visitante no.
6. Al cerrar sesión se vuelve al catálogo.
7. Iniciar sesión conserva el carrito y cerrar sesión lo vacía (criterios 5 y 6 de `specs/carrito.md`).
8. El mismo texto se muestra si el email o la contraseña están vacíos o el email no tiene formato válido, siempre debajo del campo de email.
9. Si la persona entra con verificación en dos pasos (2FA) o con passkey, termina en el catálogo, o en la página a la que quería ir (igual que los criterios 3 y 4).
10. Un usuario con sesión que abre `/login` o `/register` va al catálogo.

## Mensajes exactos

| Situación                             | Texto literal                                  |
| ------------------------------------- | ---------------------------------------------- |
| Datos incorrectos, vacíos o inválidos | `Uno de los campos es incorrecto. Reinténtalo` |
| Enlace en la cabecera                 | `Cerrar sesión`                                |

## Fuera de alcance

- Los extras del login que trae el starter ("Remember me", "Forgot your password?", passkeys, verificación en dos pasos y "Sign up"): se mantienen tal cual, sin tocarlos. Solo se comprueba que 2FA y passkeys terminan en el catálogo (criterio 9).
- Traducir toda la interfaz: Story del Sprint 2 "Idioma de la interfaz".
- El mensaje de bloqueo por intentos fallidos: se queda como viene. Lo cubren las Stories del Sprint 2 "Protección contra fuerza bruta" e "Idioma de la interfaz".
- Restablecer la contraseña y su política: Story del Sprint 2 "Contraseña segura con 7 criterios".

## Decisiones tomadas

- Con datos correctos se redirige al catálogo. Si el usuario venía de una página que pedía sesión, vuelve a esa página.
- La cabecera de la tienda tiene un enlace "Cerrar sesión" para el usuario con sesión, y al cerrar sesión vuelve al catálogo. El enlace "Dashboard" se mantiene junto a "Cerrar sesión".
- Iniciar sesión conserva el carrito y cerrar sesión lo vacía (criterios de `specs/carrito.md`).
- Email vacío, contraseña vacía y email con formato inválido usan el mismo texto que los datos incorrectos, `Uno de los campos es incorrecto. Reinténtalo`, mostrado debajo del campo de email, como hoy.
- El formulario de login lleva `novalidate`, como el de registro, para que el navegador no muestre sus propios avisos en lugar del texto exacto.
- Los extras del starter en el login se mantienen tal cual y quedan fuera del alcance.
- El mensaje de bloqueo por intentos se queda como viene.
- La mezcla de idiomas se queda hasta la Story "Idioma de la interfaz": la cabecera mezcla "Carrito" y "Cerrar sesión" (español) con "Log in", "Register" y "Dashboard" (inglés), y el formulario de login está en inglés con el error en español.
- Un usuario con sesión que abre `/login` o `/register` va al catálogo, igual que tras iniciar sesión.

## Preguntas abiertas

Ninguna por ahora.

## Notas técnicas (verificar)

- Fortify lanza el error de credenciales con el texto `auth.failed`, hoy en inglés ("These credentials do not match our records."), debajo del campo de email, y es el mismo para un email que no existe y para una contraseña errónea (así no se revela si el email está registrado). Hay que cambiar solo ese texto.
- El `LoginRequest` de Fortify valida email y contraseña como `required|string` con mensajes en inglés por campo: una contraseña vacía salía debajo de su propio campo. Para que todo salga debajo del email con el mismo texto hace falta una request propia. Un email con formato inválido ya cae en el error de credenciales.
- El destino por defecto del login es `/dashboard` (`fortify.home`). El login normal y el reto 2FA usan `Fortify::redirects('login')` con `intended`; los passkeys copian ese valor a `passkeys.redirect`. Una sola entrada de configuración (`redirects.login = '/'`) los lleva a todos al catálogo, y `intended` sigue mandando a la página que pedía sesión (en un POST, a la página anterior).
- El middleware `guest` manda hoy a un usuario con sesión al dashboard; para el criterio 10 hay que cambiar su destino a `/`. Eso afecta también a las pantallas de recuperar contraseña.
- El login con passkey no se puede reproducir entero en un test (la criptografía WebAuthn): el test simula una verificación válida y comprueba adónde redirige la aplicación.
- `lang/en/auth.php` llevará texto en español en el idioma `en`: es temporal hasta que existan idiomas (Sprint 2).
- Las comprobaciones de la cabecera y del formulario en Vue leen el código; no abren un navegador.
