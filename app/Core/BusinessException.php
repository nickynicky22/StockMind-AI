<?php
declare(strict_types=1);

namespace App\Core;

/**
 * BusinessException — violation d'une règle métier ou ressource absente.
 *
 * Un service qui refuse une opération parce que l'état des données ne le
 * permet pas (stock insuffisant, commande déjà expédiée, ressource
 * introuvable…) lève cette exception. Le client reçoit alors un code HTTP
 * exploitable — 409 CONFLICT ou 404 NOT_FOUND — au lieu du 500 générique
 * réservé aux véritables pannes.
 *
 * Sans cette distinction, toute règle métier se présente comme une panne
 * serveur : le frontend affiche une erreur inattendue au lieu du message
 * métier, et la supervision déclenche de fausses alertes d'incident.
 */
final class BusinessException extends \RuntimeException
{
    public function __construct(
        string $message,
        private readonly int $status = 409,
        private readonly string $errorCode = 'BUSINESS_RULE_VIOLATION'
    ) {
        parent::__construct($message, $status);
    }

    /** Ressource absente : HTTP 404. */
    public static function notFound(string $message): self
    {
        return new self($message, 404, 'NOT_FOUND');
    }

    /** État incompatible avec l'opération demandée : HTTP 409. */
    public static function conflict(string $message): self
    {
        return new self($message, 409, 'BUSINESS_RULE_VIOLATION');
    }

    /** Argument inutilisable pour l'opération demandée : HTTP 422. */
    public static function invalid(string $message): self
    {
        return new self($message, 422, 'INVALID_ARGUMENT');
    }

    public function status(): int
    {
        return $this->status;
    }

    public function errorCode(): string
    {
        return $this->errorCode;
    }

    public function response(): Response
    {
        return Response::error($this->errorCode, $this->getMessage(), $this->status);
    }
}
