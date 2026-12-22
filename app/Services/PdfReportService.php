<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\Audit;
use App\Core\Response;

/**
 * PdfReportService — rapports de pilotage téléchargeables au format PDF.
 *
 * Les quatre tableaux de bord par rôle partagent une structure normalisée
 * (titre, sous-titre, KPI, alertes, tableaux). Ce service la transforme en
 * document A4 paginé, sans dépendance externe ni moteur de rendu HTML.
 *
 * Le PDF est écrit directement (PDF 1.4, Helvetica standard, WinAnsi) : les
 * accents français et l'euro sont rendus sans embarquer de police. Chaque page
 * porte un en-tête, un pied et un numéro ; un tableau qui continue sur la page
 * suivante réaffiche son en-tête.
 */
final class PdfReportService
{
    private const LARGEUR = 595.28;
    private const HAUTEUR = 841.89;
    private const MARGE   = 42.0;
    private const BAS     = 62.0;
    private const COULEUR = [0.07, 0.33, 0.42];

    /** @var list<string> */
    private array $pages = [];
    private string $contenu = '';
    private float $y = 0.0;
    private string $titre = '';

    /** @param array<string,mixed> $donnees */
    public static function dashboard(array $donnees, string $code, string $label): Response
    {
        $rapport = new self();
        $pdf = $rapport->construire($donnees, $label);

        Audit::log(
            'EXPORT', 'dashboard_report', $code,
            'Rapport PDF du tableau de bord ' . $label,
            'general', 'INFO', null, null,
            ['format' => 'pdf', 'rapport' => $code]
        );

        $nom = 'stockmind-rapport-' . preg_replace('/[^a-z0-9-]+/', '-', $code) . '-' . date('Ymd') . '.pdf';

        return new Response(200, $pdf, [
            'Content-Type'           => 'application/pdf',
            'Content-Disposition'    => 'attachment; filename="' . $nom . '"',
            'Cache-Control'          => 'no-store, no-cache, must-revalidate',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    /**
     * Document générique : mêmes blocs que les rapports de tableau de bord
     * (titre, sous-titre, KPI, alertes, tableaux). Utilisé pour exporter une
     * analyse IA en PDF.
     *
     * @param array<string,mixed> $donnees
     */
    public static function document(array $donnees, string $code, string $label): Response
    {
        $rapport = new self();
        $pdf = $rapport->construire($donnees, $label);

        Audit::log(
            'EXPORT', 'ai_document', $code,
            'Export PDF : ' . $label,
            'general', 'INFO', null, null,
            ['format' => 'pdf', 'rapport' => $code]
        );

        $nom = 'stockmind-' . preg_replace('/[^a-z0-9-]+/', '-', $code) . '-' . date('Ymd') . '.pdf';

        return new Response(200, $pdf, [
            'Content-Type'           => 'application/pdf',
            'Content-Disposition'    => 'attachment; filename="' . $nom . '"',
            'Cache-Control'          => 'no-store, no-cache, must-revalidate',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    /** @param array<string,mixed> $donnees */
    private function construire(array $donnees, string $label): string
    {
        $this->titre = (string) ($donnees['titre'] ?? ('Rapport de pilotage — ' . $label));

        $this->nouvellePage();
        $this->entete($donnees, $label);
        $this->kpis((array) ($donnees['kpis'] ?? []));
        $this->alertes((array) ($donnees['alertes'] ?? []));
        $this->tableaux((array) ($donnees['tables'] ?? []));
        $this->fermerPage();

        return $this->assembler();
    }

    private function nouvellePage(): void
    {
        $this->contenu = '';
        $this->y = self::HAUTEUR - 30;

        $this->rectangle(0, self::HAUTEUR - 28, self::LARGEUR, 28, self::COULEUR);
        $this->texte(self::MARGE, self::HAUTEUR - 18.5, 'STOCKMIND AI', 9, true, [1, 1, 1]);
        $this->texte(self::LARGEUR - self::MARGE - 150, self::HAUTEUR - 18.5, 'RAPPORT DE PILOTAGE', 7.5, false, [0.88, 0.94, 0.96]);

        $this->y = self::HAUTEUR - 52;
    }

    private function fermerPage(): void
    {
        if ($this->contenu === '') {
            return;
        }

        $numero = count($this->pages) + 1;
        $this->ligne(self::MARGE, 44, self::LARGEUR - self::MARGE, 44, 0.4, [0.82, 0.84, 0.86]);
        $this->texte(self::MARGE, 32, 'StockMind AI · ' . $this->titre, 7, false, [0.42, 0.46, 0.50]);
        $this->texte(self::LARGEUR - self::MARGE - 80, 32, 'Page ' . $numero, 7, false, [0.42, 0.46, 0.50]);

        $this->pages[] = $this->contenu;
        $this->contenu = '';
    }

    /** @param array<string,mixed> $donnees */
    private function entete(array $donnees, string $label): void
    {
        $this->texte(self::MARGE, $this->y, $this->titre, 19, true, self::COULEUR);
        $this->y -= 20;

        $sousTitre = trim((string) ($donnees['sousTitre'] ?? ''));
        if ($sousTitre !== '') {
            foreach ($this->couper($sousTitre, self::LARGEUR - 2 * self::MARGE, 9.5) as $ligne) {
                $this->texte(self::MARGE, $this->y, $ligne, 9.5, false, [0.32, 0.36, 0.40]);
                $this->y -= 13;
            }
        }

        $this->y -= 4;
        $this->ligne(self::MARGE, $this->y, self::LARGEUR - self::MARGE, $this->y, 1.2, self::COULEUR);
        $this->y -= 14;

        $meta = 'Rapport ' . $label . ' · généré le ' . date('d/m/Y à H:i') . ' · données réelles de la plateforme';
        $this->texte(self::MARGE, $this->y, $meta, 7.8, false, [0.45, 0.49, 0.53]);
        $this->y -= 18;
    }

    private function kpis(array $kpis): void
    {
        if ($kpis === []) {
            return;
        }

        $this->titreSection('Indicateurs clés');
        $gap = 10.0;
        $largeur = (self::LARGEUR - 2 * self::MARGE - $gap) / 2;
        $hauteur = 52.0;
        $col = 0;

        foreach ($kpis as $kpi) {
            if ($col === 0) {
                $this->garantir($hauteur + 8);
            }

            $x = self::MARGE + $col * ($largeur + $gap);
            $yBoite = $this->y - $hauteur;

            $this->rectangle($x, $yBoite, $largeur, $hauteur, [0.972, 0.976, 0.980]);
            $this->ligne($x, $yBoite, $x + $largeur, $yBoite, 0.5, [0.87, 0.89, 0.91]);

            $this->texte($x + 10, $yBoite + $hauteur - 15, mb_strtoupper((string) ($kpi['label'] ?? '')), 7, true, [0.44, 0.48, 0.52]);
            $valeur = $this->tronquer((string) ($kpi['value'] ?? '—'), $largeur - 20, 14, true);
            $this->texte($x + 10, $yBoite + 20, $valeur, 14, true, [0.10, 0.14, 0.18]);

            $hint = (string) ($kpi['hint'] ?? '');
            if ($hint !== '') {
                $this->texte($x + 10, $yBoite + 8, $this->tronquer($hint, $largeur - 20, 7.2), 7.2, false, [0.46, 0.50, 0.54]);
            }

            $col++;
            if ($col === 2) {
                $col = 0;
                $this->y -= $hauteur + 8;
            }
        }

        if ($col !== 0) {
            $this->y -= $hauteur + 8;
        }

        $this->y -= 6;
    }

    private function alertes(array $alertes): void
    {
        if ($alertes === []) {
            return;
        }

        $this->titreSection('Alertes prioritaires');

        foreach (array_slice($alertes, 0, 6) as $alerte) {
            $severite = strtoupper((string) ($alerte['severity'] ?? 'INFO'));
            $couleur = match ($severite) {
                'CRITICAL', 'HIGH', 'DANGER' => [0.70, 0.14, 0.11],
                'MEDIUM', 'WARNING', 'WARN'  => [0.66, 0.40, 0.05],
                default                      => [0.10, 0.38, 0.60],
            };

            $titre   = (string) ($alerte['title'] ?? 'Alerte');
            $message = (string) ($alerte['message'] ?? '');
            $meta    = (string) ($alerte['meta'] ?? '');
            $lignes  = array_slice($this->couper($message, self::LARGEUR - 2 * self::MARGE - 26, 8.2), 0, 2);
            $hauteur = max(30, 16 + count($lignes) * 10 + ($meta !== '' ? 10 : 0));

            $this->garantir($hauteur + 6);
            $yBoite = $this->y - $hauteur;

            $this->rectangle(self::MARGE, $yBoite, self::LARGEUR - 2 * self::MARGE, $hauteur, [0.985, 0.985, 0.985]);
            $this->rectangle(self::MARGE, $yBoite, 3, $hauteur, $couleur);

            $this->texte(self::MARGE + 12, $this->y - 13, $this->tronquer($titre, self::LARGEUR - 2 * self::MARGE - 30, 9, true), 9, true, [0.18, 0.21, 0.25]);
            $yy = $this->y - 24;
            foreach ($lignes as $ligne) {
                $this->texte(self::MARGE + 12, $yy, $ligne, 8.2, false, [0.32, 0.36, 0.40]);
                $yy -= 10;
            }
            if ($meta !== '') {
                $this->texte(self::MARGE + 12, $yy, $this->tronquer($meta, self::LARGEUR - 2 * self::MARGE - 30, 7), 7, false, [0.48, 0.52, 0.56]);
            }

            $this->y -= $hauteur + 6;
        }

        $this->y -= 4;
    }

    private function tableaux(array $tables): void
    {
        foreach ($tables as $table) {
            $colonnes = (array) ($table['colonnes'] ?? []);
            $lignes   = (array) ($table['lignes'] ?? []);
            if ($colonnes === []) {
                continue;
            }

            $this->garantir(70);
            $this->titreSection((string) ($table['titre'] ?? 'Détail'));

            if ($lignes === []) {
                $this->texte(self::MARGE, $this->y - 10, (string) ($table['vide'] ?? 'Aucune donnée.'), 8.5, false, [0.48, 0.52, 0.56]);
                $this->y -= 24;
                continue;
            }

            $this->enteteTableau($colonnes);
            foreach ($lignes as $index => $ligne) {
                $this->ligneTableau($colonnes, $ligne, $index);
            }

            $this->y -= 8;
        }
    }

    private function enteteTableau(array $colonnes): void
    {
        $hauteur = 18.0;
        $largeur = self::LARGEUR - 2 * self::MARGE;
        $cellule = $largeur / max(1, count($colonnes));

        $this->garantir($hauteur + 4);
        $this->rectangle(self::MARGE, $this->y - $hauteur, $largeur, $hauteur, self::COULEUR);

        $x = self::MARGE;
        foreach ($colonnes as $colonne) {
            $this->texte($x + 5, $this->y - 12, $this->tronquer(mb_strtoupper((string) ($colonne['label'] ?? '')), $cellule - 10, 7, true), 7, true, [1, 1, 1]);
            $x += $cellule;
        }

        $this->y -= $hauteur;
    }

    private function ligneTableau(array $colonnes, array $ligne, int $index): void
    {
        $largeur = self::LARGEUR - 2 * self::MARGE;
        $cellule = $largeur / max(1, count($colonnes));

        $valeurs = [];
        $hauteurLigne = 1;
        foreach ($colonnes as $position => $colonne) {
            $cle = (string) ($colonne['key'] ?? '');
            $format = (string) ($colonne['format'] ?? 'text');
            $valeur = $this->formater($ligne[$cle] ?? null, $format);
            $lignes = $this->couper($valeur, $cellule - 10, 7.6);
            $valeurs[$position] = $lignes;
            $hauteurLigne = max($hauteurLigne, count($lignes));
        }

        $hauteur = $hauteurLigne * 9.2 + 6;
        if ($this->y - $hauteur < self::BAS + 4) {
            // Fermer la page avant d'en ouvrir une autre : sans cela, le
            // contenu déjà écrit (titre, KPI, alertes, premières lignes du
            // tableau) était écrasé et le document perdait sa première page.
            $this->fermerPage();
            $this->nouvellePage();
            $this->enteteTableau($colonnes);
        }

        if ($index % 2 === 1) {
            $this->rectangle(self::MARGE, $this->y - $hauteur, $largeur, $hauteur, [0.968, 0.974, 0.978]);
        }

        $this->ligne(self::MARGE, $this->y - $hauteur, self::MARGE + $largeur, $this->y - $hauteur, 0.3, [0.90, 0.91, 0.92]);

        foreach ($valeurs as $position => $lignes) {
            $x = self::MARGE + $position * $cellule + 5;
            $yy = $this->y - 11;
            foreach ($lignes as $texte) {
                $this->texte($x, $yy, $texte, 7.6, false, [0.18, 0.22, 0.26]);
                $yy -= 9.2;
            }
        }

        $this->y -= $hauteur;
    }

    private function titreSection(string $titre): void
    {
        $this->garantir(32);
        $this->y -= 4;
        $this->texte(self::MARGE, $this->y, $titre, 11.5, true, self::COULEUR);
        $this->y -= 7;
        $this->ligne(self::MARGE, $this->y, self::LARGEUR - self::MARGE, $this->y, 0.6, [0.82, 0.85, 0.87]);
        $this->y -= 12;
    }

    private function garantir(float $hauteur): void
    {
        if ($this->y - $hauteur < self::BAS) {
            $this->fermerPage();
            $this->nouvellePage();
        }
    }

    private function texte(float $x, float $y, string $texte, float $taille = 9, bool $gras = false, array $couleur = [0.1, 0.1, 0.1]): void
    {
        if ($texte === '') {
            return;
        }

        $police = $gras ? 'F2' : 'F1';
        $this->contenu .= sprintf(
            "BT /%s %.2F Tf %.3F %.3F %.3F rg 1 0 0 1 %.2F %.2F Tm (%s) Tj ET\n",
            $police, $taille,
            $couleur[0], $couleur[1], $couleur[2],
            $x, $y, $this->chaine($texte)
        );
    }

    private function ligne(float $x1, float $y1, float $x2, float $y2, float $epaisseur = 0.5, array $couleur = [0.8, 0.8, 0.8]): void
    {
        $this->contenu .= sprintf(
            "%.3F %.3F %.3F RG %.2F w %.2F %.2F m %.2F %.2F l S\n",
            $couleur[0], $couleur[1], $couleur[2], $epaisseur, $x1, $y1, $x2, $y2
        );
    }

    private function rectangle(float $x, float $y, float $largeur, float $hauteur, array $couleur = [0.9, 0.9, 0.9]): void
    {
        $this->contenu .= sprintf(
            "%.3F %.3F %.3F rg %.2F %.2F %.2F %.2F re f\n",
            $couleur[0], $couleur[1], $couleur[2], $x, $y, $largeur, $hauteur
        );
    }

    private function chaine(string $texte): string
    {
        $texte = str_replace(["\u{202F}", "\u{00A0}", "\r"], [' ', ' ', ''], $texte);
        $texte = mb_convert_encoding($texte, 'Windows-1252', 'UTF-8');
        $bs = chr(92);
        return str_replace([$bs, '(', ')', "\n"], [$bs . $bs, $bs . '(', $bs . ')', ' '], $texte);
    }

    /** @return list<string> */
    private function couper(string $texte, float $largeur, float $taille): array
    {
        $texte = trim((string) preg_replace('/\s+/u', ' ', $texte));
        if ($texte === '') {
            return [''];
        }

        $max = max(8, (int) floor($largeur / ($taille * 0.52)));
        $lignes = [];
        $courante = '';

        foreach (explode(' ', $texte) as $mot) {
            if (mb_strlen($mot) > $max) {
                if ($courante !== '') {
                    $lignes[] = $courante;
                    $courante = '';
                }
                while ($mot !== '') {
                    $lignes[] = mb_substr($mot, 0, $max);
                    $mot = mb_substr($mot, $max);
                }
                continue;
            }

            $essai = $courante === '' ? $mot : $courante . ' ' . $mot;
            if (mb_strlen($essai) <= $max) {
                $courante = $essai;
            } else {
                $lignes[] = $courante;
                $courante = $mot;
            }
        }

        if ($courante !== '') {
            $lignes[] = $courante;
        }

        return $lignes === [] ? [''] : $lignes;
    }

    private function tronquer(string $texte, float $largeur, float $taille, bool $gras = false): string
    {
        $max = max(6, (int) floor($largeur / ($taille * ($gras ? 0.56 : 0.52))));
        return mb_strlen($texte) <= $max ? $texte : mb_substr($texte, 0, max(1, $max - 3)) . '...';
    }

    private function formater(mixed $valeur, string $format): string
    {
        if ($valeur === null || $valeur === '') {
            return '—';
        }

        return match ($format) {
            'money'   => money((float) $valeur),
            'int'     => number_format((float) $valeur, 0, ',', ' '),
            'percent' => percent($valeur),
            'jours'   => number_format((float) $valeur, 1, ',', ' ') . ' j',
            'minutes' => number_format((float) $valeur, 0, ',', ' ') . ' min',
            'score'   => number_format((float) $valeur, 1, ',', ' '),
            'date'    => substr((string) $valeur, 0, 10),
            'pill'    => str_replace('_', ' ', (string) $valeur),
            default   => (string) $valeur,
        };
    }

    private function assembler(): string
    {
        $total = count($this->pages);
        $font1 = 3 + 2 * $total;
        $font2 = $font1 + 1;
        $info  = $font2 + 1;

        $objets = [1 => '<< /Type /Catalog /Pages 2 0 R >>'];
        $kids = [];

        for ($i = 0; $i < $total; $i++) {
            $page    = 3 + $i;
            $contenu = 3 + $total + $i;
            $kids[]  = $page . ' 0 R';

            $objets[$page] = sprintf(
                '<< /Type /Page /Parent 2 0 R /MediaBox [0 0 %.2F %.2F] /Resources << /Font << /F1 %d 0 R /F2 %d 0 R >> >> /Contents %d 0 R >>',
                self::LARGEUR, self::HAUTEUR, $font1, $font2, $contenu
            );

            $flux = $this->pages[$i];
            $objets[$contenu] = '<< /Length ' . strlen($flux) . " >>\nstream\n" . $flux . "endstream";
        }

        $objets[2] = '<< /Type /Pages /Kids [ ' . implode(' ', $kids) . ' ] /Count ' . $total . ' >>';
        $objets[$font1] = '<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica /Encoding /WinAnsiEncoding >>';
        $objets[$font2] = '<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica-Bold /Encoding /WinAnsiEncoding >>';
        $objets[$info]  = sprintf(
            '<< /Title (%s) /Author (StockMind AI) /Creator (StockMind AI) /Producer (StockMind AI) /CreationDate (D:%sZ) >>',
            $this->chaine($this->titre), date('YmdHis')
        );

        ksort($objets);

        $pdf = "%PDF-1.4\n%\xE2\xE3\xCF\xD3\n";
        $offsets = [];
        foreach ($objets as $numero => $objet) {
            $offsets[$numero] = strlen($pdf);
            $pdf .= $numero . " 0 obj\n" . $objet . "\nendobj\n";
        }

        $xref = strlen($pdf);
        $pdf .= "xref\n0 " . (count($objets) + 1) . "\n";
        $pdf .= "0000000000 65535 f \n";
        for ($i = 1; $i <= count($objets); $i++) {
            $pdf .= sprintf("%010d 00000 n \n", $offsets[$i] ?? 0);
        }

        $pdf .= "trailer\n<< /Size " . (count($objets) + 1) . " /Root 1 0 R /Info " . $info . " 0 R >>\n";
        $pdf .= "startxref\n" . $xref . "\n%%EOF\n";

        return $pdf;
    }
}
