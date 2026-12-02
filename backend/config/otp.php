<?php

return [
    'ttl_minutes' => (int) env('OTP_TTL_MINUTES', 15),
    'resend_cooldown_seconds' => (int) env('OTP_RESEND_COOLDOWN_SECONDS', 60),
    'max_verify_attempts' => (int) env('OTP_MAX_VERIFY_ATTEMPTS', 5),

    'login_max_attempts' => (int) env('LOGIN_MAX_ATTEMPTS', 5),
    'login_lockout_minutes' => (int) env('LOGIN_LOCKOUT_MINUTES', 15),

    'email' => [
        // Prioridad: 1) Brevo API HTTPS (300/día gratis a cualquier correo sin dominio propio)
        //            2) Resend API HTTPS (requiere dominio verificado para múltiples destinatarios)
        //            3) Laravel Mail (SMTP tradicional)
        'brevo_api_key' => env('BREVO_API_KEY', ''),
        'resend_api_key' => env('RESEND_API_KEY', ''),
        'from_address' => env('MAIL_FROM_ADDRESS', 'no-reply@apiariosdelvalle.mx'),
        'from_name' => env('MAIL_FROM_NAME', env('APP_NAME', 'Apiarios del Valle')),
    ],

    'whatsapp' => [
        // Valores soportados: 'meta', 'twilio', o '' (deshabilitado)
        'provider' => strtolower((string) env('WHATSAPP_PROVIDER', '')),

        // Meta WhatsApp Business Cloud API
        'meta_api_version' => env('WHATSAPP_META_API_VERSION', 'v21.0'),
        'meta_phone_number_id' => env('WHATSAPP_PHONE_NUMBER_ID', ''),
        'meta_access_token' => env('WHATSAPP_ACCESS_TOKEN', ''),
        'meta_template_name' => env('WHATSAPP_TEMPLATE_NAME', ''),
        'meta_template_lang' => env('WHATSAPP_TEMPLATE_LANG', 'es_MX'),

        // Twilio WhatsApp API
        'twilio_account_sid' => env('TWILIO_ACCOUNT_SID', ''),
        'twilio_auth_token' => env('TWILIO_AUTH_TOKEN', ''),
        'twilio_from' => env('TWILIO_WHATSAPP_FROM', ''),

        // Código de país por defecto para números locales de 10 dígitos (México = 52)
        'default_country_code' => env('WHATSAPP_DEFAULT_COUNTRY_CODE', '52'),
    ],
];
