<?php
declare(strict_types=1);

namespace App\Services\Ai;

use App\Core\Audit;
use App\Core\Response;
use App\Services\PdfReportService;

/**
 * AiExportService — export d'une analyse IA en texte ou en PDF.
 *
 * Le texte est un fichier Markdown téléchargeable : il reprend la synthèse,
 * les points du briefing et leurs sources de données. Le PDF réutilise le
 * générateur de rapports de pilotage de la plateforme (aucune dépendance).
 */
final class AiExportService
{
    /**
     * Export texte (Markdown) d'un briefing ou d'une analyse.
     *
     * @param array{generated_at?:string,points?:list<array>,synthese?:string,provider?:string} $briefing
     */
    public static function briefingText(array $briefing, string $title = 'Briefing IA quotidien'): Response
    {
        $lignes = ['# ' . $title, ''];
        $lignes[] = '> Généré le ' . date('d/m/Y à H:i') . ' · source : '
            . (($briefing['provider'] ?? 'moteur-local') === 'gemini' ? 'Gemini + données réelles' : 'moteur local + données réelles')
            . ' · aucune valeur estimée';
        $lignes[] = '';

        if (($briefing['synthese'] ?? '') !== '') {
            $lignes[] = '## Synthèse';
            $lignes[] = '';
            $lignes[] = (string) $briefing['synthese'];
            $lignes[] = '';
        }

        $lignes[] = '## Points clés';
        $lignes[] = '';
        foreach ($briefing['points'] ?? [] as $index => $point) {
            $lignes[] = '### ' . ($index + 1) . '. ' . ($point['titre'] ?? 'Point');
            $lignes[] = '';
            $lignes[] = '- Niveau : ' . ($point['niveau'] ?? 'INFO');
            $lignes[] = '- Constat : ' . ($point['detail'] ?? '');
            $lignes[] = '- Page concernée : ' . ($point['lien'] ?? '');
            $lignes[] = '';
        }

        $lignes[] = '## Limites';
        $lignes[] = '';
        $lignes[] = 'Les chiffres proviennent de la base de la plateforme à la date indiquée. '
            . 'Si une donnée manque, elle est signalée et n\'est pas estimée. '
            . 'Les recommandations ne sont pas des ordres d\'exécution.';

        $contenu = implode("\n", $lignes);
        $nom = 'stockmind-briefing-ia-' . date('Ymd-Hi') . '.md';

        Audit::log('EXPORT', 'ai_briefing', 'briefing', 'Export texte du briefing IA', 'ai', 'INFO', null, null, ['format' => 'md']);

        return new Response(200, $contenu, [
            'Content-Type'           => 'text/markdown; charset=utf-8',
            'Content-Disposition'    => 'attachment; filename="' . $nom . '"',
            'Cache-Control'          => 'no-store, no-cache, must-revalidate',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    /**
     * Export PDF d'un briefing.
     *
     * @param array{generated_at?:string,points?:list<array>,synthese?:string,provider?:string} $briefing
     */
    public static function briefingPdf(array $briefing): Response
    {
        $kpis = [];
        $lignesTable = [];

        foreach ($briefing['points'] ?? [] as $index => $point) {
            $lignesTable[] = [
                'numero' => (string) ($index + 1),
                'niveau' => (string) ($point['niveau'] ?? 'INFO'),
                'titre'  => (string) ($point['titre'] ?? ''),
                'detail' => (string) ($point['detail'] ?? ''),
            ];
        }

        $donnees = [
            'titre'      => 'Briefing IA quotidien — Supply Chain',
            'sousTitre'  => (string) ($briefing['synthese'] ?? ''),
            'kpis'       => [
                ['label' => 'Points clés', 'value' => (string) count($lignesTable), 'hint' => 'calculés sur les données réelles'],
                ['label' => 'Source', 'value' => (string) (($briefing['provider'] ?? 'moteur-local') === 'gemini' ? 'Gemini' : 'Moteur local'), 'hint' => 'aucune valeur estimée'],
            ],
            'alertes'    => [],
            'tables'     => [[
                'titre'    => 'Points du briefing',
                'colonnes' => [
                    ['key' => 'numero', 'label' => 'N°', 'format' => 'text'],
                    ['key' => 'niveau', 'label' => 'Niveau', 'format' => 'text'],
                    ['key' => 'titre', 'label' => 'Point', 'format' => 'text'],
                    ['key' => 'detail', 'label' => 'Constat', 'format' => 'text'],
                ],
                'lignes'  => $lignesTable,
                'vide'    => 'Aucun point pour cette date.',
            ]],
        ];

        return PdfReportService::document($donnees, 'ai-briefing', 'Briefing IA');
    }
}
