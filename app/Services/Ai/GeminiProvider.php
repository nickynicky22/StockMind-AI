<?php
declare(strict_types=1);

namespace App\Services\Ai;

use App\Core\Config;
use App\Core\Logger;

/**
 * GeminiProvider — implémentation de l'API Gemini (Google AI Studio).
 *
 * Sécurité :
 *  - la clé API provient exclusivement du fichier .env, côté serveur ;
 *  - elle n'est jamais transmise au navigateur ni écrite dans les journaux ;
 *  - les erreurs du fournisseur sont traduites en messages exploitables
 *    sans divulguer la clé ni la requête complète.
 *
 * L'appel est effectué en cURL avec un délai borné, afin qu'une indisponibilité
 * du fournisseur ne bloque jamais l'application : l'appelant bascule alors sur
 * le moteur analytique local.
 */
final class GeminiProvider implements AiProvider
{
    private const MAX_HISTORY_MESSAGES = 20;

    public function name(): string
    {
        return 'gemini';
    }

    public function model(): string
    {
        return Config::string('GEMINI_MODEL', 'gemini-3.5-flash-lite');
    }

    public function isConfigured(): bool
    {
        return Config::isAiConfigured();
    }

    public function chat(array $messages, ?string $systemInstruction = null, array $options = []): array
    {
        if (!$this->isConfigured()) {
            throw new \RuntimeException(
                "Le fournisseur d'IA n'est pas configuré. Renseignez GEMINI_API_KEY dans le fichier .env."
            );
        }

        $started = microtime(true);

        $contents = [];
        foreach (array_slice($messages, -self::MAX_HISTORY_MESSAGES) as $message) {
            $role = strtolower((string) ($message['role'] ?? 'user'));
            $contents[] = [
                // Gemini attend « user » ou « model »
                'role'  => $role === 'assistant' ? 'model' : 'user',
                'parts' => [['text' => (string) $message['content']]],
            ];
        }

        $payload = [
            'contents' => $contents,
            'generationConfig' => [
                'temperature'     => $options['temperature'] ?? 0.35,
                'maxOutputTokens' => (int) ($options['maxTokens'] ?? Config::int('AI_MAX_TOKENS', 2048)),
                'topP'            => $options['topP'] ?? 0.95,
            ],
            'safetySettings' => [
                ['category' => 'HARM_CATEGORY_HARASSMENT', 'threshold' => 'BLOCK_MEDIUM_AND_ABOVE'],
                ['category' => 'HARM_CATEGORY_HATE_SPEECH', 'threshold' => 'BLOCK_MEDIUM_AND_ABOVE'],
                ['category' => 'HARM_CATEGORY_SEXUALLY_EXPLICIT', 'threshold' => 'BLOCK_MEDIUM_AND_ABOVE'],
                ['category' => 'HARM_CATEGORY_DANGEROUS_CONTENT', 'threshold' => 'BLOCK_MEDIUM_AND_ABOVE'],
            ],
        ];

        if ($systemInstruction !== null && $systemInstruction !== '') {
            $payload['systemInstruction'] = ['parts' => [['text' => $systemInstruction]]];
        }

        $url = sprintf(
            '%s/%s:generateContent?key=%s',
            rtrim(Config::string('GEMINI_ENDPOINT'), '/'),
            $this->model(),
            rawurlencode(Config::string('GEMINI_API_KEY'))
        );

        $response = $this->request($url, $payload, Config::int('AI_TIMEOUT', 45));
        $latency  = (int) round((microtime(true) - $started) * 1000);

        if (isset($response['error'])) {
            $message = (string) ($response['error']['message'] ?? 'Erreur inconnue du fournisseur.');
            throw new \RuntimeException('Gemini : ' . $this->translateError($message));
        }

        $candidate = $response['candidates'][0] ?? null;
        if ($candidate === null) {
            $blockReason = $response['promptFeedback']['blockReason'] ?? null;
            throw new \RuntimeException(
                $blockReason !== null
                    ? "Réponse bloquée par les filtres de sécurité du fournisseur ({$blockReason})."
                    : "Le fournisseur n'a retourné aucune réponse exploitable."
            );
        }

        $text = '';
        foreach ($candidate['content']['parts'] ?? [] as $part) {
            $text .= (string) ($part['text'] ?? '');
        }

        $text = trim($text);
        if ($text === '') {
            throw new \RuntimeException('Réponse vide du fournisseur (finishReason : ' . ($candidate['finishReason'] ?? 'inconnu') . ').');
        }

        return [
            'text'          => $text,
            'tokens_input'  => isset($response['usageMetadata']['promptTokenCount']) ? (int) $response['usageMetadata']['promptTokenCount'] : null,
            'tokens_output' => isset($response['usageMetadata']['candidatesTokenCount']) ? (int) $response['usageMetadata']['candidatesTokenCount'] : null,
            'latency_ms'    => $latency,
            'model'         => $this->model(),
            'finish_reason' => $candidate['finishReason'] ?? null,
        ];
    }

    public function embed(string $text): ?array
    {
        if (!$this->isConfigured()) {
            return null;
        }

        $model = Config::string('GEMINI_EMBED_MODEL', 'text-embedding-004');

        $url = sprintf(
            '%s/%s:embedContent?key=%s',
            rtrim(Config::string('GEMINI_ENDPOINT'), '/'),
            $model,
            rawurlencode(Config::string('GEMINI_API_KEY'))
        );

        try {
            $response = $this->request($url, [
                'model'   => 'models/' . $model,
                'content' => ['parts' => [['text' => mb_substr($text, 0, 8000)]]],
            ], Config::int('AI_TIMEOUT', 45));

            $values = $response['embedding']['values'] ?? null;
            return is_array($values) ? array_map('floatval', $values) : null;
        } catch (\Throwable $e) {
            // L'embedding est une optimisation : son échec ne doit pas bloquer le RAG
            Logger::warning('Calcul d\'embedding indisponible', ['error' => $e->getMessage()]);
            return null;
        }
    }

    public function healthCheck(): array
    {
        if (!$this->isConfigured()) {
            return [
                'ok'      => false,
                'message' => 'Clé API absente : le copilote fonctionne en mode analytique local.',
            ];
        }

        try {
            $result = $this->chat(
                [['role' => 'user', 'content' => 'Réponds uniquement par le mot OK.']],
                'Tu es un test de connectivité. Réponds de manière minimale.',
                ['maxTokens' => 16, 'temperature' => 0]
            );

            return [
                'ok'      => true,
                'message' => 'Connexion au fournisseur établie.',
                'model'   => $result['model'],
                'latency_ms' => $result['latency_ms'],
            ];
        } catch (\Throwable $e) {
            return ['ok' => false, 'message' => $e->getMessage()];
        }
    }

    /**
     * Appel HTTP générique vers l'API.
     * Le délai est borné et le corps de réponse est validé avant usage.
     */
    private function request(string $url, array $payload, int $timeout): array
    {
        $json = json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        if ($json === false) {
            throw new \RuntimeException('Sérialisation de la requête impossible.');
        }

        $caBundle = $this->caBundlePath();

        $handle = curl_init($url);
        curl_setopt_array($handle, [
            CURLOPT_POST           => true,
            CURLOPT_POSTFIELDS     => $json,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_CONNECTTIMEOUT => 10,
            CURLOPT_TIMEOUT        => max(5, $timeout),
            CURLOPT_HTTPHEADER     => [
                'Content-Type: application/json',
                'Accept: application/json',
            ],
            CURLOPT_SSL_VERIFYPEER => true,
            CURLOPT_SSL_VERIFYHOST => 2,
            CURLOPT_USERAGENT      => 'StockMind-AI/1.0',
        ]);

        // Bundle CA explicite : PHP n'a souvent aucun magasin CA configuré
        // (curl.cainfo / openssl.cafile vides sous Windows).
        if ($caBundle !== null) {
            curl_setopt($handle, CURLOPT_CAINFO, $caBundle);
        }

        $body     = curl_exec($handle);
        $status   = (int) curl_getinfo($handle, CURLINFO_HTTP_CODE);
        $curlErr  = curl_error($handle);
        $curlCode = curl_errno($handle);
        curl_close($handle);

        if ($body === false || $curlCode !== 0) {
            Logger::error('Appel au fournisseur IA en échec', ['code' => $curlCode, 'error' => $curlErr]);

            throw new \RuntimeException(match (true) {
                $curlCode === 28    => 'Le fournisseur d\'IA n\'a pas répondu dans le délai imparti.',
                $curlCode === 6     => 'Nom de domaine du fournisseur d\'IA introuvable (vérifiez la connexion réseau).',
                $curlCode === 7     => 'Connexion au fournisseur d\'IA impossible.',
                $curlCode === 60    => 'Certificat TLS du fournisseur non validable.',
                default             => 'Communication avec le fournisseur d\'IA impossible : ' . $curlErr,
            });
        }

        $decoded = json_decode((string) $body, true);

        if (!is_array($decoded)) {
            throw new \RuntimeException("Réponse illisible du fournisseur d'IA (HTTP {$status}).");
        }

        if ($status >= 400 && !isset($decoded['error'])) {
            $decoded['error'] = ['message' => "Erreur HTTP {$status}"];
        }

        return $decoded;
    }

    /**
     * Chemin absolu du bundle CA, ou null s'il n'est pas disponible.
     * Un chemin relatif est résolu depuis la racine du projet.
     */
    private function caBundlePath(): ?string
    {
        $path = trim(Config::string('AI_CA_BUNDLE', 'storage/certs/cacert.pem'));
        if ($path === '') {
            return null;
        }

        if (!preg_match('/^([A-Za-z]:[\\\\\/]|[\\\\\/])/', $path)) {
            $path = dirname(__DIR__, 3) . DIRECTORY_SEPARATOR . str_replace(['/', '\\'], DIRECTORY_SEPARATOR, ltrim($path, '/\\'));
        }

        return is_file($path) && is_readable($path) ? $path : null;
    }

    /** Traduit les erreurs du fournisseur en messages actionnables. */
    private function translateError(string $message): string
    {
        return match (true) {
            str_contains($message, 'API key not valid'),
            str_contains($message, 'API_KEY_INVALID')     => 'clé API invalide. Vérifiez GEMINI_API_KEY dans le fichier .env.',
            str_contains($message, 'quota'),
            str_contains($message, 'RESOURCE_EXHAUSTED')  => 'quota d\'utilisation dépassé. Réessayez ultérieurement ou changez de modèle.',
            str_contains($message, 'not found'),
            str_contains($message, 'NOT_FOUND')           => 'modèle indisponible. Vérifiez GEMINI_MODEL dans le fichier .env.',
            str_contains($message, 'permission'),
            str_contains($message, 'PERMISSION_DENIED')   => 'accès refusé. La clé API n\'autorise pas ce modèle.',
            default                                        => $message,
        };
    }
}
