<?php

return [
    /*
    |--------------------------------------------------------------------------
    | Datos Bancarios Oficiales (SPEI México - Banxico)
    |--------------------------------------------------------------------------
    | Configura la cuenta receptora real de tu empresa en backend/.env.
    */
    'spei' => [
        'banco' => env('BANCO_NOMBRE', 'BBVA México'),
        'titular' => env('BANCO_TITULAR', 'Apiarios del Valle S.P.R. de R.L.'),
        'clabe' => env('BANCO_CLABE', '012290001234567899'),
        'cuenta' => env('BANCO_CUENTA', '0154896321'),
        'convenio_cie' => env('BANCO_CONVENIO_CIE', ''),
        'cep_url' => 'https://www.banxico.org.mx/cep/',
    ],

    /*
    |--------------------------------------------------------------------------
    | Pasarela de Cobro en Línea: Mercado Pago México (Checkout Pro)
    |--------------------------------------------------------------------------
    | Acepta tarjetas de todos los bancos (Visa, Mastercard, Amex), OXXO y SPEI.
    | Usa credenciales TEST-... en Sandbox y APP_USR-... en Producción.
    */
    'mercadopago' => [
        'access_token' => env('MERCADOPAGO_ACCESS_TOKEN', ''),
        'webhook_secret' => env('MERCADOPAGO_WEBHOOK_SECRET', ''),
        'notification_url' => env('MERCADOPAGO_NOTIFICATION_URL', ''),
        'sandbox' => (bool) env('MERCADOPAGO_SANDBOX', true),
    ],

    'frontend_url' => env('FRONTEND_URL', 'http://localhost:4200'),
];
