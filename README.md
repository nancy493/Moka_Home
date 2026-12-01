# MokaHome — Aplicación Web Orientada a Modelos (MDE / MDD / MDA)

Aplicación web full-stack para la cafetería **MokaHome**, desarrollada con **PHP 8.2**, **PDO** y **MySQL/MariaDB** (sin frameworks), siguiendo principios de **Ingeniería Dirigida por Modelos (MDE / MDD / MDA)** a partir del modelo DSL en `modelo/menu.json` y generadores de transformación M2M / M2T.

---

## 1. Arquitectura dirigida por modelos (MDE / MDD / MDA)

- **Modelo de dominio (DSL):** `modelo/menu.json` define categorías, productos, opciones de personalización, relaciones producto-opción, configuración general, horarios semanales y anuncios.
- **Transformaciones M2M / M2T:** Generadores de esquema SQL (`sql/mokahome.sql`) y formularios/listados CRUD base (`admin/`), manteniendo una separación clara entre la especificación declarativa del catálogo/reglas y la implementación operativa en PHP.
- **Máquina de estados y reglas de negocio:** Centralizada en `includes/estados.php`, validando las **11 reglas de negocio (RN-01 a RN-11)** y **15 transiciones de estado** del ciclo de pedidos, pagos, cocina, entregas y reembolsos.
- **Identidad visual:** Paleta cafetera cálida (café espresso, tostado, dorado moka y crema), tipografía serif para títulos, diseño *responsive* y logotipo propio en `assets/img/logo.svg`.

---

## 2. Requisitos e instalación en XAMPP

### Requisitos previos
- **XAMPP** con **Apache** y **MySQL/MariaDB** (PHP 8.2+).
- Cuenta de pruebas en **Stripe** (modo test `sk_test_...`) y opcionalmente **Stripe CLI** para reenviar *webhooks* en local.
- Cuenta en **Facturapi** (modo Sandbox `sk_test_...`) para emisión y descarga de CFDI (PDF/XML).

### Pasos de instalación
1. Coloca el proyecto en `C:\xampp\htdocs\Moka_Home\`.
2. Inicia los módulos **Apache** y **MySQL** desde el panel de control de XAMPP.
3. Abre **phpMyAdmin** (`http://localhost/phpmyadmin`), crea la base de datos `mokahome` (cotejamiento `utf8mb4_general_ci` o `utf8mb4_unicode_ci`) e importa `sql/mokahome.sql` (o ejecuta el generador SQL desde el modelo).
4. Copia `config/claves.example.php` a `config/claves.php` y completa tus credenciales:
   - `DB_HOST`, `DB_NAME` (`mokahome`), `DB_USER` (`root`), `DB_PASS`
   - `STRIPE_SECRET_KEY` (`sk_test_...`), `STRIPE_PUBLISHABLE_KEY` (`pk_test_...`), `STRIPE_WEBHOOK_SECRET` (`whsec_...`)
   - `FACTURAPI_SECRET_KEY` (`sk_test_...`)
   - `BASE_URL` (`http://localhost/Moka_Home`)
5. Accede a `http://localhost/Moka_Home/index.php`.

---

## 3. Usuarios de prueba y credenciales

Asegúrate de que las contraseñas en la tabla `usuarios` estén generadas con `password_hash()` de PHP (por ejemplo, usando `password_hash('Moka2026!', PASSWORD_DEFAULT)`):

| Rol | Correo | Contraseña de prueba | Panel / Ruta principal |
| :--- | :--- | :--- | :--- |
| **Administrador** | `admin@mokahome.mx` | `Moka2026!` | `admin/panel.php` |
| **Colaborador** | `colaborador@mokahome.mx` | `Moka2026!` | `tienda/panel.php` |
| **Cocinero** | `cocinero@mokahome.mx` | `Moka2026!` | `cocina/cola.php` |
| **Repartidor** | `repartidor@mokahome.mx` | `Moka2026!` | `reparto/pedidos.php` |
| **Cliente** | `cliente@mokahome.mx` | `Moka2026!` | `index.php` / `mis_pedidos.php` |

---

## 4. Pruebas de Stripe Checkout, Webhook y Facturapi

### Stripe Checkout y Webhook en local
- En `pago.php`, se crea la sesión de Stripe Checkout vía cURL (`[https://api.stripe.com/v1/checkout/sessions](https://api.stripe.com/v1/checkout/sessions)`).
- Al regresar a `confirmacion.php`, se verifica la sesión con Stripe (`payment_status === 'paid'`), se asigna folio `MK-...`, se registra la forma de pago SAT (`04` crédito o `28` débito) y el pedido pasa a `Recibido`.
- Para probar *webhooks* en local con Stripe CLI:

```powershell
stripe listen --events checkout.session.completed,checkout.session.expired --forward-to http://localhost/Moka_Home/api/stripe_webhook.php