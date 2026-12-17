<?php

return [
    /** Dominio de los emails de Supabase Auth: {usuario}@dominio. */
    'auth_email_domain' => env('CUADRANTE_AUTH_EMAIL_DOMAIN', 'plsapobla.local'),

    /** Zona horaria para "hoy" y el mes por defecto. */
    'timezone' => env('CUADRANTE_TIMEZONE', 'Europe/Madrid'),

    /** PIN de la vista del cuadrante sin sesión (/vista). Vacío: la vista queda abierta. */
    'pin_vista' => (string) env('PIN_VISTA', ''),
];
