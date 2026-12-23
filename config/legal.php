<?php

return [
    'contact_email' => env('LEGAL_CONTACT_EMAIL', env('MAIL_FROM_ADDRESS', 'contato@nossovoto.com.br')),
    'entity_name' => env('LEGAL_ENTITY_NAME', env('APP_NAME', 'Nosso Voto')),
    'last_updated' => '23/12/2026',
];
