<?php
declare(strict_types=1);

namespace App\Core;

/**
 * Response — réponses HTTP normalisées.
 *
 * Format d'erreur unique pour toute l'API :
 *   { "error": { "code": "VALIDATION_ERROR", "message": "...", "details": {...} } }
 */
final class Response
{
/**
 * @param array<string,mixed> $headers
 */
    public function __construct(
        public readonly int $status = 200,
        public readonly mixed $payload = null,
        public array $headers = []
    ) {
    }

    /** Set a header value */
    public function setHeader(string $name, string $value): void
    {
        $this->headers[$name] = $value;
    }

    public static function json(mixed $data, int $status = 200, array $headers = []): self
    {
        return new self($status, $data, $headers + ['Content-Type' => 'application/json; charset=utf-8']);
    }

    public static function success(mixed $data = null, ?string $message = null, int $status = 200): self
    {
        $payload = ['success' => true];
        if ($message !== null) {
            $payload['message'] = $message;
        }
        if ($data !== null) {
            $payload['data'] = $data;
        }
        return self::json($payload, $status);
    }

    public static function paginated(array $result, ?string $message = null): self
    {
        $payload = [
            'success' => true,
            'data'    => $result['data'] ?? [],
            'meta'    => $result['meta'] ?? [],
        ];
        if ($message !== null) {
            $payload['message'] = $message;
        }
        return self::json($payload);
    }

    public static function created(mixed $data = null, ?string $message = null): self
    {
        return self::success($data, $message ?? 'Ressource créée avec succès.', 201);
    }

    public static function noContent(): self
    {
        return new self(204, null, []);
    }

    public static function error(
        string $code,
        string $message,
        int $status = 400,
        array $details = []
    ): self {
        $error = ['code' => $code, 'message' => $message];
        if ($details !== []) {
            $error['details'] = $details;
        }
        return self::json(['success' => false, 'error' => $error], $status);
    }

    public static function notFound(string $message = 'Ressource introuvable.'): self
    {
        return self::error('NOT_FOUND', $message, 404);
    }

    public static function unauthorized(string $message = 'Authentification requise.'): self
    {
        return self::error('UNAUTHENTICATED', $message, 401);
    }

    public static function forbidden(string $message = "Vous n'avez pas la permission d'effectuer cette action."): self
    {
        return self::error('FORBIDDEN', $message, 403);
    }

    public static function validation(array $errors, string $message = 'Les données fournies sont invalides.'): self
    {
        return self::error('VALIDATION_ERROR', $message, 422, $errors);
    }

    public static function conflict(string $message): self
    {
        return self::error('CONFLICT', $message, 409);
    }

    public static function serverError(string $message = 'Une erreur interne est survenue.'): self
    {
        return self::error('SERVER_ERROR', $message, 500);
    }

    /** @return array{0:int,1:string} Statut et corps sérialisé */
    public function render(): array
    {
        if ($this->status === 204 || $this->payload === null) {
            return [$this->status, ''];
        }

        $body = $this->payload;

        // Réponse HTML brute (pages)
        if (is_string($body)) {
            return [$this->status, $body];
        }

        $json = json_encode($body, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE);
        return [$this->status, $json === false ? '{}' : $json];
    }

    public function contentType(): string
    {
        if (is_string($this->payload)) {
            return $this->headers['Content-Type'] ?? 'text/html; charset=utf-8';
        }
        return $this->headers['Content-Type'] ?? 'application/json; charset=utf-8';
    }
}
