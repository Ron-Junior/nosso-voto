<?php

namespace App\Exceptions;

use RuntimeException;

class InstagramAccountNotFoundException extends RuntimeException
{
    public function __construct(
        string $message = 'Nenhuma conta profissional do Instagram foi encontrada. Verifique se sua conta é Profissional (Comercial ou Criador) e selecione-a ao conectar.',
    ) {
        parent::__construct($message);
    }
}
