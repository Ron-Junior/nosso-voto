<?php

return [
    'contact_email' => env('LEGAL_CONTACT_EMAIL', env('MAIL_FROM_ADDRESS', 'contato@nossovoto.com.br')),
    'entity_name' => env('LEGAL_ENTITY_NAME', env('APP_NAME', 'Nosso Voto')),
    'company_trade_name' => env('LEGAL_COMPANY_TRADE_NAME', 'Realloc Sistemas'),
    'company_legal_name' => env('LEGAL_COMPANY_LEGAL_NAME', 'Ronaldo Barros da Costa Junior'),
    'last_updated' => '25/12/2026',
];
