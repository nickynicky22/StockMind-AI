<?php
declare(strict_types=1);

namespace App\Core;

/**
 * ValidationException — transport d'une erreur de validation (HTTP 422)
 * depuis un service jusqu'au gestionnaire global d'exceptions.
 */
final class ValidationException extends \RuntimeException
{
    public function __construct(private readonly Response $response)
    {
        parent::__construct('Validation échouée', 422);
    }

    public function response(): Response
    {
        return $this->response;
    }
}
