<?php
declare(strict_types=1);

namespace App\Tests\Unit;

use PHPUnit\Framework\TestCase;

/**
 * Non-régression XSS des rendus JavaScript récents (rapport IA et diff d'audit).
 *
 * Les fonctions de rendu sont pures et exécutées sous Node : on vérifie que
 * les charges HTML/JS saisies dans les données métier ressortent échappées.
 */
final class AssetSecurityTest extends TestCase
{
    private function runNode(string $js): string
    {
        $fichier = tempnam(sys_get_temp_dir(), 'sm_test_') . '.mjs';
        file_put_contents($fichier, $js);
        $sortie = [];
        $code = 0;
        try {
            exec('node ' . escapeshellarg($fichier) . ' 2>&1', $sortie, $code);
        } finally {
            @unlink($fichier);
        }
        self::assertSame(0, $code, "Exécution Node en échec :\n" . implode("\n", $sortie));

        return implode("\n", $sortie);
    }

    private function moduleUrl(string $chemin): string
    {
        $absolu = str_replace('\\', '/', stockmind_test_base($chemin));

        return 'file:///' . ltrim($absolu, '/');
    }

    public function testMarkdownRendererEscapesHtml(): void
    {
        $payload = '<img src=x onerror=alert(1)></script><script>alert(2)</script>';
        $js = 'import { renderMarkdown } from ' . json_encode($this->moduleUrl('public/assets/js/ui/markdown.js'))
            . '; process.stdout.write(renderMarkdown(' . json_encode($payload) . '));';

        $sortie = $this->runNode($js);

        self::assertStringNotContainsString('<img', $sortie);
        self::assertStringNotContainsString('<script', $sortie);
        self::assertStringContainsString('&lt;img', $sortie);
        self::assertStringContainsString('&lt;/script&gt;', $sortie);
    }

    public function testAuditDiffRendererEscapesValues(): void
    {
        $js = 'import { renderAuditMeta, renderAuditDiff, renderAuditContext } from '
            . json_encode($this->moduleUrl('public/assets/js/ui/audit-diff.js')) . ';'
            . "const meta = renderAuditMeta('<img src=x onerror=alert(1)>', '</strong><script>alert(1)</script>', '<svg onload=alert(1)>', '<b>x</b>');"
            . "const diff = renderAuditDiff({ name: '<img src=x onerror=alert(1)>' }, { name: '</script><script>alert(1)</script>', '<i>k</i>': '<svg onload=alert(1)>' }, { changes: { '<u>k</u>': { avant: '<img src=x onerror=alert(1)>', apres: 'ok' } } });"
            . "const ctx = renderAuditContext({ x: '</pre><script>alert(1)</script>' });"
            . 'process.stdout.write(meta + diff + ctx);';

        $sortie = $this->runNode($js);

        foreach (['<img', '<script', '<svg', '<b>', '<i>', '<u>'] as $interdit) {
            self::assertStringNotContainsString($interdit, $sortie);
        }
        self::assertStringContainsString('&lt;img', $sortie);
    }

    public function testReportViewUsesHexJsonFlagsAndSafeRenderer(): void
    {
        $source = (string) file_get_contents(stockmind_test_base('app/views/ai/report.php'));

        self::assertStringContainsString('JSON_HEX_TAG', $source);
        self::assertStringContainsString("import { renderMarkdown } from '/assets/js/ui/markdown.js';", $source);
    }
}
