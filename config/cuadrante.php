<?php

return [
    /** Dominio de los emails de Supabase Auth: {usuario}@dominio. */
    'auth_email_domain' => env('CUADRANTE_AUTH_EMAIL_DOMAIN', 'plsapobla.local'),

    /** Zona horaria para "hoy" y el mes por defecto. */
    'timezone' => env('CUADRANTE_TIMEZONE', 'Europe/Madrid'),

    /** PIN de las consultas sin sesión: el cuadrante (/vista) y las farmacias de guardia (/farmacias). Vacío: quedan abiertas. */
    'pin_vista' => (string) env('PIN_VISTA', ''),
];
