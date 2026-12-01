<?php
// config/claves.example.php
// Plantilla de configuración sensible. Copia este archivo como config/claves.php
// y coloca tus credenciales reales. config/claves.php está excluido en .gitignore.

// Base de datos MySQL (XAMPP)
define('DB_HOST', '127.0.0.1');
define('DB_NAME', 'mokahome');
define('DB_USER', 'root');
define('DB_PASS', '');
define('DB_CHARSET', 'utf8mb4');

// Stripe Checkout (Modo de prueba)
define('STRIPE_SECRET_KEY', 'sk_test_REEMPLAZAR_CON_TU_LLAVE_STRIPE');
define('STRIPE_PUBLISHABLE_KEY', 'pk_test_REEMPLAZAR_CON_TU_LLAVE_PUBLICA');
define('STRIPE_WEBHOOK_SECRET', 'whsec_REEMPLAZAR_CON_TU_SECRETO_WEBHOOK');

// Facturapi (Modo Sandbox)
define('FACTURAPI_SECRET_KEY', 'sk_test_REEMPLAZAR_CON_TU_LLAVE_FACTURAPI');

// Configuración fiscal y de URL base
// SUPUESTO: Los precios del menú ya incluyen IVA (16%). Facturapi usa tax_included = true.
define('IVA_INCLUIDO', true);
define('IVA_TASA', 0.16);
define('BASE_URL', 'http://localhost/Moka_Home');