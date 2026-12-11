<?php
declare(strict_types=1);

namespace App\Services\Ai;

/**
 * AiProvider — contrat que doit respecter tout fournisseur d'IA.
 *
 * La plateforme dépend de cette interface, jamais de Gemini directement.
 * Cette séparation permettra de substituer, sans toucher au reste du code,
 * les futurs modèles propriétaires entraînés sur les données métier
 * (architecture hybride : Gemini + modèles spécialisés + RAG + moteur de décision).
 */
interface AiProvider
{
    /** Nom technique du fournisseur (ex. « gemini »). */
    public function name(): string;

    /** Modèle utilisé (ex. « gemini-2.5-flash »). */
    public function model(): string;

    /** Indique si le fournisseur est correctement configuré (clé présente). */
    public function isConfigured(): bool;

    /**
     * Envoie une conversation au modèle et retourne sa réponse texte.
     *
     * @param array<int,array{role:string,content:string}> $messages Historique de conversation
     * @param string|null $systemInstruction Instructions système (rôle, règles métier)
     * @param array<string,mixed> $options Options de génération (temperature, maxTokens…)
     * @return array{text:string,tokens_input:?int,tokens_output:?int,latency_ms:int,model:string}
     */
    public function chat(array $messages, ?string $systemInstruction = null, array $options = []): array;

    /**
     * Calcule l'embedding d'un texte (utilisé par le RAG documentaire).
     *
     * @return float[]|null Vecteur, ou null si non supporté
     */
    public function embed(string $text): ?array;

    /**
     * Vérifie l'état de la connexion au fournisseur.
     * @return array{ok:bool,message:string,model?:string}
     */
    public function healthCheck(): array;
}
