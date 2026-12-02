<?php

namespace App\Services;

use App\Models\User;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;

/**
 * Enterprise OTP delivery service for Email (Resend HTTPS API / SMTP)
 * and WhatsApp (Meta WhatsApp Business Cloud API / Twilio WhatsApp API).
 */
class OtpDeliveryService
{
    public function isChannelConfigured(string $canal): bool
    {
        if ($canal === 'gmail') {
            if ((string) config('otp.email.brevo_api_key') !== '' || (string) config('otp.email.resend_api_key') !== '') {
                return true;
            }

            $mailer = (string) config('mail.default', 'log');
            if ($mailer === 'smtp') {
                return (string) config('mail.mailers.smtp.host') !== ''
                    && (string) config('mail.mailers.smtp.username') !== ''
                    && (string) config('mail.mailers.smtp.password') !== '';
            }

            return ! in_array($mailer, ['log', 'array', ''], true);
        }

        if ($canal === 'whatsapp') {
            $provider = (string) config('otp.whatsapp.provider', '');

            if ($provider === 'meta') {
                return (string) config('otp.whatsapp.meta_phone_number_id') !== ''
                    && (string) config('otp.whatsapp.meta_access_token') !== '';
            }

            if ($provider === 'twilio') {
                return (string) config('otp.whatsapp.twilio_account_sid') !== ''
                    && (string) config('otp.whatsapp.twilio_auth_token') !== ''
                    && (string) config('otp.whatsapp.twilio_from') !== '';
            }
        }

        return false;
    }

    /**
     * @return array{delivered: bool, provider: string, error: ?string}
     */
    public function send(User $user, string $canal, string $destino, string $code): array
    {
        if ($canal === 'gmail') {
            return $this->sendEmail($user, $destino, $code);
        }

        return $this->sendWhatsApp($user, $destino, $code);
    }

    /**
     * @return array{delivered: bool, provider: string, error: ?string}
     */
    private function sendEmail(User $user, string $destino, string $code): array
    {
        $ttl = (int) config('otp.ttl_minutes', 15);
        $appName = (string) config('app.name', 'Apiarios del Valle');
        $fromAddress = (string) config('otp.email.from_address');
        $fromName = (string) config('otp.email.from_name', $appName);
        $subject = "Código de recuperación ({$code}) - {$appName}";

        $plainText = "Hola {$user->nombre},\n\n"
            ."Recibimos una solicitud para restablecer la contraseña de tu cuenta en {$appName}.\n\n"
            ."Tu código de verificación de 6 dígitos es: {$code}\n"
            ."Este código vence en {$ttl} minutos y es de un solo uso.\n\n"
            ."Si no solicitaste este cambio, ignora este mensaje y reporta el incidente al administrador.";

        $html = "<div style=\"font-family:Arial,sans-serif;max-width:520px;margin:0 auto;padding:24px;border:1px solid #e5e7eb;border-radius:12px;\">"
            ."<h2 style=\"color:#0f172a;margin-top:0;\">{$appName}</h2>"
            ."<p style=\"color:#334155;\">Hola <strong>".e($user->nombre)."</strong>,</p>"
            ."<p style=\"color:#334155;\">Usa el siguiente código de verificación para restablecer tu contraseña:</p>"
            ."<div style=\"background:#fef3c7;border:1px solid #f59e0b;border-radius:8px;padding:16px;text-align:center;font-size:28px;font-weight:bold;letter-spacing:6px;color:#0f172a;margin:20px 0;\">{$code}</div>"
            ."<p style=\"color:#64748b;font-size:13px;\">Válido por {$ttl} minutos · Uso único. Nunca compartas este código con terceros.</p>"
            ."</div>";

        // 1. Brevo Transactional Email HTTPS API (300/día gratis a cualquier destinatario sin comprar dominio)
        $brevoKey = (string) config('otp.email.brevo_api_key', '');
        if ($brevoKey !== '') {
            try {
                $response = Http::timeout(10)
                    ->withHeaders(['api-key' => $brevoKey])
                    ->acceptJson()
                    ->post('https://api.brevo.com/v3/smtp/email', [
                        'sender' => ['name' => $fromName, 'email' => $fromAddress],
                        'to' => [['email' => $destino, 'name' => $user->nombre]],
                        'subject' => $subject,
                        'textContent' => $plainText,
                        'htmlContent' => $html,
                    ]);

                if ($response->successful()) {
                    return ['delivered' => true, 'provider' => 'brevo', 'error' => null];
                }

                $err = $response->json('message') ?? $response->body();
                Log::error('Error enviando OTP vía Brevo API', ['status' => $response->status(), 'error' => $err]);

                return ['delivered' => false, 'provider' => 'brevo', 'error' => 'El proveedor de correo rechazó el envío.'];
            } catch (\Throwable $e) {
                Log::error('Excepción enviando OTP vía Brevo API', ['error' => $e->getMessage()]);

                return ['delivered' => false, 'provider' => 'brevo', 'error' => 'No se pudo conectar con el servidor de correo.'];
            }
        }

        // 2. Resend HTTPS API (never blocked by cloud SMTP egress firewalls like Railway)
        $resendKey = (string) config('otp.email.resend_api_key', '');
        if ($resendKey !== '') {
            try {
                $response = Http::timeout(10)
                    ->withToken($resendKey)
                    ->acceptJson()
                    ->post('https://api.resend.com/emails', [
                        'from' => "{$fromName} <{$fromAddress}>",
                        'to' => [$destino],
                        'subject' => $subject,
                        'text' => $plainText,
                        'html' => $html,
                    ]);

                if ($response->successful()) {
                    return ['delivered' => true, 'provider' => 'resend', 'error' => null];
                }

                $err = $response->json('message') ?? $response->body();
                Log::error('Error enviando OTP vía Resend API', ['status' => $response->status(), 'error' => $err]);

                return ['delivered' => false, 'provider' => 'resend', 'error' => 'El proveedor de correo rechazó el envío.'];
            } catch (\Throwable $e) {
                Log::error('Excepción enviando OTP vía Resend API', ['error' => $e->getMessage()]);

                return ['delivered' => false, 'provider' => 'resend', 'error' => 'No se pudo conectar con el servidor de correo.'];
            }
        }

        // 2. Standard Laravel Mailer (SMTP / Mailgun / SES / Postmark)
        $mailer = (string) config('mail.default', 'log');
        if (in_array($mailer, ['log', 'array', ''], true)) {
            if (app()->environment(['local', 'testing'])) {
                Log::info('OTP generado en entorno local/testing (correo simulado en log).', ['user_id' => $user->id]);

                return ['delivered' => true, 'provider' => $mailer ?: 'log', 'error' => null];
            }

            Log::error('MAIL_MAILER está en modo "log" o sin configurar en producción; no se enviará correo real.');

            return [
                'delivered' => false,
                'provider' => 'unconfigured',
                'error' => 'El servicio de correo electrónico aún no está configurado en el servidor. Contacta al administrador.',
            ];
        }

        try {
            Mail::raw($plainText, function ($message) use ($destino, $subject) {
                $message->to($destino)->subject($subject);
            });

            return ['delivered' => true, 'provider' => $mailer, 'error' => null];
        } catch (\Throwable $e) {
            Log::error('Fallo SMTP enviando OTP por correo', ['mailer' => $mailer, 'error' => $e->getMessage()]);

            return [
                'delivered' => false,
                'provider' => $mailer,
                'error' => 'No se pudo enviar el correo de verificación en este momento. Intenta más tarde o contacta al administrador.',
            ];
        }
    }

    /**
     * @return array{delivered: bool, provider: string, error: ?string}
     */
    private function sendWhatsApp(User $user, string $destino, string $code): array
    {
        $provider = (string) config('otp.whatsapp.provider', '');
        $ttl = (int) config('otp.ttl_minutes', 15);
        $appName = (string) config('app.name', 'Apiarios del Valle');
        $e164Digits = $this->normalizePhoneDigits($destino);
        $bodyText = "{$appName}: Tu código de seguridad para restablecer contraseña es {$code}. Vence en {$ttl} minutos. No lo compartas.";

        if ($provider === 'meta') {
            $phoneId = (string) config('otp.whatsapp.meta_phone_number_id');
            $token = (string) config('otp.whatsapp.meta_access_token');
            $apiVersion = (string) config('otp.whatsapp.meta_api_version', 'v21.0');
            $templateName = (string) config('otp.whatsapp.meta_template_name', '');
            $templateLang = (string) config('otp.whatsapp.meta_template_lang', 'es_MX');

            if ($phoneId === '' || $token === '') {
                return ['delivered' => false, 'provider' => 'meta', 'error' => 'WhatsApp Business API no está completamente configurado.'];
            }

            $payload = $templateName !== ''
                ? [
                    'messaging_product' => 'whatsapp',
                    'to' => $e164Digits,
                    'type' => 'template',
                    'template' => [
                        'name' => $templateName,
                        'language' => ['code' => $templateLang],
                        'components' => [
                            [
                                'type' => 'body',
                                'parameters' => [
                                    ['type' => 'text', 'text' => $code],
                                ],
                            ],
                        ],
                    ],
                ]
                : [
                    'messaging_product' => 'whatsapp',
                    'to' => $e164Digits,
                    'type' => 'text',
                    'text' => ['body' => $bodyText],
                ];

            try {
                $response = Http::timeout(10)
                    ->withToken($token)
                    ->acceptJson()
                    ->post("https://graph.facebook.com/{$apiVersion}/{$phoneId}/messages", $payload);

                if ($response->successful()) {
                    Log::info('WhatsApp OTP aceptado por Meta Cloud API', [
                        'wamid' => $response->json('messages.0.id'),
                        'template' => $templateName !== '' ? $templateName : 'text_24h_window',
                    ]);

                    return ['delivered' => true, 'provider' => 'meta', 'error' => null];
                }

                Log::error('Error enviando OTP vía Meta WhatsApp Cloud API', [
                    'status' => $response->status(),
                    'body' => $response->body(),
                ]);

                return ['delivered' => false, 'provider' => 'meta', 'error' => 'No se pudo entregar el código por WhatsApp.'];
            } catch (\Throwable $e) {
                Log::error('Excepción enviando OTP vía Meta WhatsApp Cloud API', ['error' => $e->getMessage()]);

                return ['delivered' => false, 'provider' => 'meta', 'error' => 'No se pudo conectar con el servicio de WhatsApp.'];
            }
        }

        if ($provider === 'twilio') {
            $sid = (string) config('otp.whatsapp.twilio_account_sid');
            $authToken = (string) config('otp.whatsapp.twilio_auth_token');
            $from = (string) config('otp.whatsapp.twilio_from');

            if ($sid === '' || $authToken === '' || $from === '') {
                return ['delivered' => false, 'provider' => 'twilio', 'error' => 'Twilio WhatsApp no está completamente configurado.'];
            }

            $fromFormatted = str_starts_with($from, 'whatsapp:') ? $from : "whatsapp:{$from}";

            try {
                $response = Http::timeout(10)
                    ->withBasicAuth($sid, $authToken)
                    ->asForm()
                    ->post("https://api.twilio.com/2010-04-01/Accounts/{$sid}/Messages.json", [
                        'From' => $fromFormatted,
                        'To' => "whatsapp:+{$e164Digits}",
                        'Body' => $bodyText,
                    ]);

                if ($response->successful()) {
                    return ['delivered' => true, 'provider' => 'twilio', 'error' => null];
                }

                Log::error('Error enviando OTP vía Twilio WhatsApp', [
                    'status' => $response->status(),
                    'body' => $response->body(),
                ]);

                return ['delivered' => false, 'provider' => 'twilio', 'error' => 'No se pudo entregar el código por WhatsApp.'];
            } catch (\Throwable $e) {
                Log::error('Excepción enviando OTP vía Twilio WhatsApp', ['error' => $e->getMessage()]);

                return ['delivered' => false, 'provider' => 'twilio', 'error' => 'No se pudo conectar con Twilio WhatsApp.'];
            }
        }

        // Local/testing fallback without external WhatsApp provider
        if (app()->environment(['local', 'testing'])) {
            return ['delivered' => true, 'provider' => 'local_simulation', 'error' => null];
        }

        Log::error('WHATSAPP_PROVIDER no configurado en producción; imposible enviar OTP real por WhatsApp.');

        return [
            'delivered' => false,
            'provider' => 'unconfigured',
            'error' => 'El envío automático por WhatsApp aún no está configurado en el servidor (requiere Meta WhatsApp Cloud API o Twilio). Intenta por correo electrónico o contacta al administrador.',
        ];
    }

    public function normalizePhoneDigits(string $phone): string
    {
        $digits = preg_replace('/\D+/', '', $phone) ?? '';
        $defaultCountry = (string) config('otp.whatsapp.default_country_code', '52');
        if (strlen($digits) === 10 && $defaultCountry !== '') {
            return $defaultCountry.$digits;
        }

        return $digits;
    }
}
