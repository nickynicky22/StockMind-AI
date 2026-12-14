<?php
declare(strict_types=1);

namespace App\Tests\Unit;

use App\Services\ExportService;
use PHPUnit\Framework\TestCase;

/**
 * Neutralisation des formules dans les exports.
 *
 * Une cellule texte commençant par =, +, -, @, tabulation ou retour chariot
 * peut être exécutée par Excel. Elle doit être forcée en texte.
 */
final class ExportServiceTest extends TestCase
{
    public function testLeCsvNeutraliseLesFormules(): void
    {
        $response = ExportService::asCsv('test', ['A', 'B', 'C'], [
            ['=2+2', '+cmd', '@SUM(A1)'],
            ['-1+cmd', '-42', 'texte normal'],
        ]);

        $csv = (string) $response->payload;

        self::assertStringContainsString("'=2+2", $csv);
        self::assertStringContainsString("'+cmd", $csv);
        self::assertStringContainsString("'@SUM(A1)", $csv);
        self::assertStringContainsString("'-1+cmd", $csv);
        self::assertStringContainsString(';-42;', $csv);
        self::assertStringContainsString('texte normal', $csv);
    }

    public function testLeClasseurNeutraliseLesFormules(): void
    {
        $response = ExportService::asExcel('test', ['A', 'B'], [
            ['=2+2', '=HYPERLINK("http://evil.invalid")'],
        ]);

        $xml = (string) $response->payload;

        self::assertStringNotContainsString('<Data ss:Type="String">=2+2</Data>', $xml);
        self::assertStringNotContainsString('<Data ss:Type="String">=HYPERLINK', $xml);
        self::assertStringContainsString('<Data ss:Type="String">\'=2+2</Data>', $xml);
    }
}
