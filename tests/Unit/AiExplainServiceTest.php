<?php
declare(strict_types=1);

namespace App\Tests\Unit;

use App\Core\AiGuard;
use App\Core\BusinessException;
use App\Services\Ai\AiDataTools;
use App\Services\Ai\AiExplainService;
use App\Services\Ai\AiProvider;
use PHPUnit\Framework\TestCase;

/**
 * Explication des graphiques et périmètre des outils de données.
 *
 * Ces tests n'ouvrent aucune connexion : ils vérifient la construction de la
 * réponse à partir de faits fournis, le repli local quand le fournisseur est
 * en panne, le message quand une donnée manque, et le filtrage par rôle.
 */
final class AiExplainServiceTest extends TestCase
{
    private const FAITS = [
        ['label' => 'Références en rupture', 'value' => '3', 'source' => 'v_stock_availability'],
        ['label' => 'Produit SKU-001', 'value' => 'stock 4 unités, seuil 10', 'source' => 'stock_items'],
    ];

    /** Fournisseur factice : aucune requête réseau. */
    private function fournisseur(bool $configured, ?string $texte, ?\Throwable $erreur = null): AiProvider
    {
        return new class ($configured, $texte, $erreur) implements AiProvider {
            public function __construct(
                private bool $configured,
                private ?string $texte,
                private ?\Throwable $erreur
            ) {
            }

            public function name(): string
            {
                return 'faux';
            }

            public function model(): string
            {
                return 'faux-modele';
            }

            public function isConfigured(): bool
            {
                return $this->configured;
            }

            public function chat(array $messages, ?string $systemInstruction = null, array $options = []): array
            {
                if ($this->erreur !== null) {
                    throw $this->erreur;
                }

                return [
                    'text'          => (string) $this->texte,
                    'tokens_input'  => 10,
                    'tokens_output' => 10,
                    'latency_ms'    => 5,
                    'model'         => 'faux-modele',
                ];
            }

            public function embed(string $text): ?array
            {
                return null;
            }

            public function healthCheck(): array
            {
                return ['ok' => $this->configured, 'message' => 'test'];
            }
        };
    }

    public function testLExplicationLocaleCiteLesChiffresEtLeurSource(): void
    {
        $texte = AiExplainService::localExplanation('ruptures', self::FAITS);

        self::assertStringContainsString('Références en rupture : 3', $texte);
        self::assertStringContainsString('source : v_stock_availability', $texte);
        self::assertStringContainsString('Ce qu\'il faut faire', $texte);
    }

    public function testUnGraphiqueInconnuEstRefuse(): void
    {
        $this->expectException(BusinessException::class);

        AiExplainService::localExplanation('graphique_inexistant', self::FAITS);
    }

    public function testSansDonneeLExplicationLeDitClairement(): void
    {
        $service = new AiExplainService($this->fournisseur(true, 'inutilisé'));
        $resultat = $service->explainFacts('ruptures', []);

        self::assertTrue($resultat['degraded']);
        self::assertStringContainsString("données nécessaires ne sont pas disponibles", $resultat['answer']);
        self::assertSame('aucun', $resultat['provider']);
    }

    public function testLeTexteDuFournisseurEstUtiliseQuandIlRepond(): void
    {
        $service = new AiExplainService($this->fournisseur(true, 'Trois produits sont en rupture.'));
        $resultat = $service->explainFacts('ruptures', self::FAITS);

        self::assertFalse($resultat['degraded']);
        self::assertSame('faux', $resultat['provider']);
        self::assertSame('Trois produits sont en rupture.', $resultat['answer']);
        self::assertContains('v_stock_availability', $resultat['sources']);
    }

    public function testUnePanneDuFournisseurDonneUneReponseLocale(): void
    {
        $service = new AiExplainService($this->fournisseur(true, null, new \RuntimeException('Gemini : quota dépassé')));
        $resultat = $service->explainFacts('ruptures', self::FAITS);

        self::assertTrue($resultat['degraded']);
        self::assertSame('moteur-local', $resultat['provider']);
        self::assertStringContainsString('Références en rupture : 3', $resultat['answer']);
    }

    public function testUnFournisseurNonConfigureNeBloquePasLaReponse(): void
    {
        $service = new AiExplainService($this->fournisseur(false, null));
        $resultat = $service->explainFacts('stock_value', self::FAITS);

        self::assertTrue($resultat['degraded']);
        self::assertStringContainsString('Ce que montre ce graphique', $resultat['answer']);
    }

    public function testLeCatalogueFiltreLesOutilsSelonLesPermissions(): void
    {
        $magasinier = AiDataTools::allowedTools(['stock.view', 'movements.view']);

        self::assertContains('stock', $magasinier);
        self::assertContains('ruptures', $magasinier);
        self::assertNotContains('ventes', $magasinier);
        self::assertNotContains('utilisateurs', $magasinier);

        $direction = AiDataTools::allowedTools(['*']);
        self::assertContains('ventes', $direction);
        self::assertContains('utilisateurs', $direction);

        $admin = AiDataTools::allowedTools([], true);
        self::assertCount(count(AiDataTools::TOOLS), $admin);
    }

    public function testLesJokersDePermissionOuvrentLeModule(): void
    {
        $outils = AiDataTools::allowedTools(['ai.*']);

        self::assertContains('anomalies', $outils);
    }

    public function testLeGardeFouLimiteLeNombreDeDemandes(): void
    {
        $scope = 'test-' . bin2hex(random_bytes(4));
        $utilisateur = random_int(100000, 999999);

        self::assertNull(AiGuard::attempt($scope, $utilisateur, 2, 60));
        self::assertNull(AiGuard::attempt($scope, $utilisateur, 2, 60));

        $attente = AiGuard::attempt($scope, $utilisateur, 2, 60);
        self::assertIsInt($attente);
        self::assertGreaterThan(0, $attente);
    }

    public function testLeMessageDErreurEstComprehensible(): void
    {
        $message = AiGuard::friendlyError(new \RuntimeException('Gemini : quota d\'utilisation dépassé.'));

        self::assertStringContainsString('limite d\'utilisation', $message);
        self::assertStringContainsString('données', $message);
    }
}
