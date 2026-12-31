<?php

namespace App\Rules;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

class SafeEmail implements ValidationRule
{
    private const BLOCKED_DOMAINS = [
        // RFC 2606 / pruebas reservadas
        'example.com', 'example.org', 'example.net', 'test.com', 'localhost', 'invalid',
        // Correos temporales / desechables comunes
        'yopmail.com', 'yopmail.fr', 'yopmail.net', 'mailinator.com', 'guerrillamail.com',
        'guerrillamailblock.com', 'sharklasers.com', 'grr.la', 'pokemail.net', 'spam4.me',
        'tempmail.com', 'temp-mail.org', 'temp-mail.io', '10minutemail.com', '10minutemail.net',
        'throwawaymail.com', 'trashmail.com', 'trashmail.net', 'maildrop.cc', 'getnada.com',
        'dispostable.com', 'fakeinbox.com', 'mintemail.com', 'emailondeck.com', 'moakt.com',
        'mytemp.email', 'burnermail.io', 'tempr.email', 'discard.email',
    ];

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (!is_string($value)) {
            $fail('El correo electrónico no es válido.');
            return;
        }

        $email = strtolower(trim($value));
        $atPos = strrpos($email, '@');
        if ($atPos === false) {
            $fail('El correo electrónico no es válido.');
            return;
        }

        $domain = substr($email, $atPos + 1);
        if ($domain === '' || !str_contains($domain, '.')) {
            $fail('El dominio del correo electrónico no es válido.');
            return;
        }

        if (
            in_array($domain, self::BLOCKED_DOMAINS, true) ||
            str_ends_with($domain, '.example') ||
            str_ends_with($domain, '.test') ||
            str_ends_with($domain, '.invalid') ||
            str_ends_with($domain, '.localhost')
        ) {
            $fail('Por favor ingresa un correo electrónico real (no se permiten correos temporales ni de prueba).');
        }
    }
}
