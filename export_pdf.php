
<?php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/auth.php';

exigerRole('administrateur');

date_default_timezone_set('Africa/Bamako');

/* =====================================================
   FONCTIONS
===================================================== */

function rapport_h($valeur)
{
    return htmlspecialchars(
        (string)($valeur ?? ''),
        ENT_QUOTES,
        'UTF-8'
    );
}

function rapport_fcfa($montant)
{
    return number_format((float)$montant, 0, ',', ' ') . ' FCFA';
}

function rapport_date($date)
{
    if (empty($date)) {
        return '-';
    }

    $timestamp = strtotime((string)$date);

    return $timestamp ? date('d/m/Y', $timestamp) : '-';
}

function rapport_colonnes(PDO $pdo, string $table): array
{
    try {
        return $pdo->query(
            "SHOW COLUMNS FROM `$table`"
        )->fetchAll(PDO::FETCH_COLUMN);
    } catch (Throwable $e) {
        return [];
    }
}

function rapport_table_existe(PDO $pdo, string $table): bool
{
    try {
        $stmt = $pdo->prepare("SHOW TABLES LIKE ?");
        $stmt->execute([$table]);

        return $stmt->fetchColumn() !== false;
    } catch (Throwable $e) {
        return false;
    }
}

function rapport_choisir_colonne(array $colonnes, array $possibilites): ?string
{
    foreach ($possibilites as $colonne) {
        if (in_array($colonne, $colonnes, true)) {
            return $colonne;
        }
    }

    return null;
}

function rapport_expression(string $alias, ?string $colonne, string $defaut = "''"): string
{
    if (!$colonne) {
        return $defaut;
    }

    return $alias . '.`' . $colonne . '`';
}

function rapport_valider_date($date): string
{
    if (!is_string($date) || $date === '') {
        return '';
    }

    $dateObj = DateTime::createFromFormat('Y-m-d', $date);

    if (
        $dateObj &&
        $dateObj->format('Y-m-d') === $date
    ) {
        return $date;
    }

    return '';
}

/* =====================================================
   IDENTITÉ DE L'ÉTABLISSEMENT
===================================================== */

$ecole = [
    'nom_ecole' => 'NOOR SALAM',
    'slogan' => 'Application de gestion scolaire et financière',
    'adresse' => '',
    'telephone' => '',
    'email' => '',
    'logo' => ''
];

try {

    if (rapport_table_existe($pdo, 'parametres_ecole')) {

        $stmt = $pdo->query("
            SELECT *
            FROM parametres_ecole
            ORDER BY id ASC
            LIMIT 1
        ");

        $parametres = $stmt->fetch(PDO::FETCH_ASSOC);

        if ($parametres) {

            foreach ($ecole as $cle => $valeur) {

                if (
                    isset($parametres[$cle]) &&
                    trim((string)$parametres[$cle]) !== ''
                ) {
                    $ecole[$cle] = $parametres[$cle];
                }
            }
        }
    }

} catch (Throwable $e) {
    // Le nom NOOR SALAM est conservé par défaut.
}

/* =====================================================
   LOGO
===================================================== */

$logoUrl = '';

if (!empty($ecole['logo'])) {

    $logoNom = basename((string)$ecole['logo']);

    $logoChemin = __DIR__ .
        '/../uploads/ecole/' .
        $logoNom;

    if (is_file($logoChemin)) {

        $logoUrl = '../uploads/ecole/' .
            rawurlencode($logoNom);
    }
}

/* =====================================================
   ANNÉES SCOLAIRES
===================================================== */

$annees = [];
$anneeActive = null;
$anneeId = 0;

try {

    $stmt = $pdo->query("
        SELECT id, libelle, date_debut, date_fin, statut
        FROM annees_scolaires
        ORDER BY date_debut DESC, id DESC
    ");

    $annees = $stmt->fetchAll(PDO::FETCH_ASSOC);

    foreach ($annees as $annee) {

        if (($annee['statut'] ?? '') === 'active') {
            $anneeActive = $annee;
            break;
        }
    }

    $anneeDemandee = (int)($_GET['annee_id'] ?? 0);

    if ($anneeDemandee > 0) {

        foreach ($annees as $annee) {

            if ((int)$annee['id'] === $anneeDemandee) {
                $anneeActive = $annee;
                break;
            }
        }
    }

    if (!$anneeActive && !empty($annees)) {
        $anneeActive = $annees[0];
    }

    if ($anneeActive) {
        $anneeId = (int)$anneeActive['id'];
    }

} catch (Throwable $e) {
    $annees = [];
}

$libelleAnnee = $anneeActive['libelle'] ?? 'Aucune année scolaire';

/* =====================================================
   FILTRES
===================================================== */

$moisDisponibles = [
    'Octobre',
    'Novembre',
    'Decembre',
    'Janvier',
    'Fevrier',
    'Mars',
    'Avril',
    'Mai',
    'Juin'
];

$modesDisponibles = [
    'Especes',
    'Orange Money',
    'Moov Money',
    'Virement',
    'Cheque'
];

$dateDebut = rapport_valider_date($_GET['date_debut'] ?? '');
$dateFin = rapport_valider_date($_GET['date_fin'] ?? '');

$moisFiltre = trim((string)($_GET['mois'] ?? ''));

$modeFiltre = trim(
    (string)($_GET['mode_paiement'] ?? '')
);

$recherche = trim((string)($_GET['recherche'] ?? ''));

$categorieFiltre = trim(
    (string)($_GET['categorie'] ?? $_GET['categorie_id'] ?? '')
);

if (!in_array($moisFiltre, $moisDisponibles, true)) {
    $moisFiltre = '';
}

if (!in_array($modeFiltre, $modesDisponibles, true)) {
    $modeFiltre = '';
}

if (
    $categorieFiltre !== '' &&
    (!ctype_digit($categorieFiltre) || (int)$categorieFiltre <= 0)
) {
    $categorieFiltre = '';
}

$recherche = mb_substr($recherche, 0, 120, 'UTF-8');

/* =====================================================
   CATÉGORIES DE DÉPENSES
===================================================== */

$categories = [];

$colonnesCategories = rapport_colonnes(
    $pdo,
    'categories_depenses'
);

$idCategorieColonne = rapport_choisir_colonne(
    $colonnesCategories,
    ['id']
);

$nomCategorieColonne = rapport_choisir_colonne(
    $colonnesCategories,
    ['nom', 'libelle', 'designation', 'nom_categorie']
);

if (
    rapport_table_existe($pdo, 'categories_depenses') &&
    $idCategorieColonne &&
    $nomCategorieColonne
) {

    try {

        $stmt = $pdo->query("
            SELECT
                `$idCategorieColonne` AS id,
                `$nomCategorieColonne` AS nom
            FROM categories_depenses
            ORDER BY `$nomCategorieColonne` ASC
        ");

        $categories = $stmt->fetchAll(PDO::FETCH_ASSOC);

    } catch (Throwable $e) {
        $categories = [];
    }
}

$nomCategorieFiltre = '';

foreach ($categories as $categorie) {

    if ((string)$categorie['id'] === $categorieFiltre) {
        $nomCategorieFiltre = $categorie['nom'];
        break;
    }
}

/* =====================================================
   PAIEMENTS
===================================================== */

$paiements = [];
$totalPaiements = 0;

$colonnesPaiements = rapport_colonnes(
    $pdo,
    'paiements'
);

$colonnesClasses = rapport_colonnes(
    $pdo,
    'classes'
);

if (rapport_table_existe($pdo, 'paiements')) {

    try {

        $colAnneePaiement = rapport_choisir_colonne(
            $colonnesPaiements,
            ['annee_scolaire_id']
        );

        $colAnneeClasse = rapport_choisir_colonne(
            $colonnesClasses,
            ['annee_scolaire_id']
        );

        $colNumeroRecu = rapport_choisir_colonne(
            $colonnesPaiements,
            ['numero_recu']
        );

        $colReferencePaiement = rapport_choisir_colonne(
            $colonnesPaiements,
            ['reference_paiement', 'reference']
        );

        $colAnneeFiltre = null;
        $aliasAnnee = '';

        if ($colAnneePaiement) {
            $colAnneeFiltre = $colAnneePaiement;
            $aliasAnnee = 'p';
        } elseif ($colAnneeClasse) {
            $colAnneeFiltre = $colAnneeClasse;
            $aliasAnnee = 'c';
        }

        $sqlPaiements = "
            SELECT
                p.id,
                " . rapport_expression('p', $colNumeroRecu) . " AS numero_recu,
                p.mois,
                p.montant,
                p.mode_paiement,
                p.date_paiement,
                " . rapport_expression('p', $colReferencePaiement) . " AS reference_paiement,

                e.matricule,
                e.nom AS nom_eleve,
                e.prenom AS prenom_eleve,

                c.nom AS nom_classe

            FROM paiements p

            INNER JOIN eleves e
                ON e.id = p.eleve_id

            LEFT JOIN classes c
                ON c.id = e.classe_id

            WHERE 1=1
        ";

        $paramsPaiements = [];

        if ($anneeId > 0 && $colAnneeFiltre) {

            $sqlPaiements .= "
                AND `$aliasAnnee`.`$colAnneeFiltre` = ?
            ";

            $paramsPaiements[] = $anneeId;
        }

        if ($dateDebut !== '') {

            $sqlPaiements .= "
                AND DATE(p.date_paiement) >= ?
            ";

            $paramsPaiements[] = $dateDebut;
        }

        if ($dateFin !== '') {

            $sqlPaiements .= "
                AND DATE(p.date_paiement) <= ?
            ";

            $paramsPaiements[] = $dateFin;
        }

        if ($moisFiltre !== '') {

            $sqlPaiements .= "
                AND p.mois = ?
            ";

            $paramsPaiements[] = $moisFiltre;
        }

        if ($modeFiltre !== '') {

            $sqlPaiements .= "
                AND p.mode_paiement = ?
            ";

            $paramsPaiements[] = $modeFiltre;
        }

        if ($recherche !== '') {

            $conditionsRecherche = [
                'e.nom LIKE ?',
                'e.prenom LIKE ?',
                'e.matricule LIKE ?'
            ];

            if ($colNumeroRecu) {
                $conditionsRecherche[] = 'p.`' . $colNumeroRecu . '` LIKE ?';
            }

            if ($colReferencePaiement) {
                $conditionsRecherche[] = 'p.`' . $colReferencePaiement . '` LIKE ?';
            }

            $sqlPaiements .= "
                AND (" . implode(' OR ', $conditionsRecherche) . ")
            ";

            foreach ($conditionsRecherche as $condition) {
                $paramsPaiements[] = '%' . $recherche . '%';
            }
        }

        $sqlPaiements .= "
            ORDER BY p.date_paiement DESC, p.id DESC
        ";

        $stmt = $pdo->prepare($sqlPaiements);
        $stmt->execute($paramsPaiements);

        $paiements = $stmt->fetchAll(PDO::FETCH_ASSOC);

        foreach ($paiements as $paiement) {
            $totalPaiements += (float)$paiement['montant'];
        }

    } catch (Throwable $e) {

        die(
            'Erreur lors du chargement des paiements : ' .
            rapport_h($e->getMessage())
        );
    }
}

/* =====================================================
   DÉPENSES
===================================================== */

$depenses = [];
$totalDepenses = 0;

$colonnesDepenses = rapport_colonnes(
    $pdo,
    'depenses'
);

$colMontantDepense = rapport_choisir_colonne(
    $colonnesDepenses,
    ['montant', 'montant_depense', 'montant_total']
);

$colDateDepense = rapport_choisir_colonne(
    $colonnesDepenses,
    ['date_depense', 'date', 'date_creation', 'created_at']
);

$colAnneeDepense = rapport_choisir_colonne(
    $colonnesDepenses,
    ['annee_scolaire_id', 'annee_id']
);

$colModeDepense = rapport_choisir_colonne(
    $colonnesDepenses,
    ['mode_paiement', 'mode', 'moyen_paiement']
);

$colCategorieDepense = rapport_choisir_colonne(
    $colonnesDepenses,
    ['categorie_id', 'category_id']
);

$colDescriptionDepense = rapport_choisir_colonne(
    $colonnesDepenses,
    ['description', 'libelle', 'motif', 'designation']
);

$colReferenceDepense = rapport_choisir_colonne(
    $colonnesDepenses,
    ['reference', 'reference_depense', 'numero_piece']
);

$colCategorieDirecte = rapport_choisir_colonne(
    $colonnesDepenses,
    ['categorie', 'category', 'type_depense']
);

$jointureCategorie = (
    rapport_table_existe($pdo, 'categories_depenses') &&
    $colCategorieDepense &&
    $idCategorieColonne &&
    $nomCategorieColonne
);

if (
    rapport_table_existe($pdo, 'depenses') &&
    $colMontantDepense
) {

    try {

        $expressionDate = rapport_expression(
            'd',
            $colDateDepense
        );

        $expressionMode = rapport_expression(
            'd',
            $colModeDepense
        );

        $expressionDescription = rapport_expression(
            'd',
            $colDescriptionDepense
        );

        $expressionReference = rapport_expression(
            'd',
            $colReferenceDepense
        );

        if ($jointureCategorie) {

            $expressionCategorie = "
                COALESCE(
                    cd.`$nomCategorieColonne`,
                    'Non précisée'
                )
            ";

            $jointureSQL = "
                LEFT JOIN categories_depenses cd
                    ON cd.`$idCategorieColonne` =
                       d.`$colCategorieDepense`
            ";

        } elseif ($colCategorieDirecte) {

            $expressionCategorie = "
                COALESCE(
                    d.`$colCategorieDirecte`,
                    'Non précisée'
                )
            ";

            $jointureSQL = '';

        } else {

            $expressionCategorie = "'Non précisée'";
            $jointureSQL = '';

        }

        $sqlDepenses = "
            SELECT
                d.id,
                $expressionDate AS date_depense,
                $expressionDescription AS description,
                d.`$colMontantDepense` AS montant,
                $expressionMode AS mode_paiement,
                $expressionReference AS reference_depense,
                $expressionCategorie AS categorie

            FROM depenses d

            $jointureSQL

            WHERE 1=1
        ";

        $paramsDepenses = [];

        /* Année scolaire */

        if ($anneeId > 0 && $colAnneeDepense) {

            $sqlDepenses .= "
                AND d.`$colAnneeDepense` = ?
            ";

            $paramsDepenses[] = $anneeId;

        } elseif (
            $anneeId > 0 &&
            $colDateDepense &&
            $anneeActive &&
            !empty($anneeActive['date_debut']) &&
            !empty($anneeActive['date_fin'])
        ) {

            $sqlDepenses .= "
                AND DATE(d.`$colDateDepense`)
                BETWEEN ? AND ?
            ";

            $paramsDepenses[] = $anneeActive['date_debut'];
            $paramsDepenses[] = $anneeActive['date_fin'];
        }

        /* Date début */

        if ($dateDebut !== '' && $colDateDepense) {

            $sqlDepenses .= "
                AND DATE(d.`$colDateDepense`) >= ?
            ";

            $paramsDepenses[] = $dateDebut;
        }

        /* Date fin */

        if ($dateFin !== '' && $colDateDepense) {

            $sqlDepenses .= "
                AND DATE(d.`$colDateDepense`) <= ?
            ";

            $paramsDepenses[] = $dateFin;
        }

        /* Mode de paiement */

        if ($modeFiltre !== '' && $colModeDepense) {

            $sqlDepenses .= "
                AND d.`$colModeDepense` = ?
            ";

            $paramsDepenses[] = $modeFiltre;
        }

        /* Catégorie */

        if ($categorieFiltre !== '') {

            if ($colCategorieDepense) {

                $sqlDepenses .= "
                    AND d.`$colCategorieDepense` = ?
                ";

                $paramsDepenses[] = (int)$categorieFiltre;

            } elseif ($colCategorieDirecte) {

                if ($nomCategorieFiltre !== '') {
                    $sqlDepenses .= "
                        AND d.`$colCategorieDirecte` = ?
                    ";

                    $paramsDepenses[] = $nomCategorieFiltre;
                }
            }
        }

        /* Recherche */

        if ($recherche !== '') {

            $conditionsRecherche = [];

            if ($colDescriptionDepense) {
                $conditionsRecherche[] =
                    'd.`' . $colDescriptionDepense . '` LIKE ?';
            }

            if ($colReferenceDepense) {
                $conditionsRecherche[] =
                    'd.`' . $colReferenceDepense . '` LIKE ?';
            }

            if ($colCategorieDirecte) {
                $conditionsRecherche[] =
                    'd.`' . $colCategorieDirecte . '` LIKE ?';
            }

            if ($jointureCategorie) {
                $conditionsRecherche[] =
                    'cd.`' . $nomCategorieColonne . '` LIKE ?';
            }

            if (!empty($conditionsRecherche)) {

                $sqlDepenses .= "
                    AND (" . implode(' OR ', $conditionsRecherche) . ")
                ";

                foreach ($conditionsRecherche as $condition) {
                    $paramsDepenses[] = '%' . $recherche . '%';
                }
            }
        }

        if ($colDateDepense) {
            $sqlDepenses .= "
                ORDER BY d.`$colDateDepense` DESC, d.id DESC
            ";
        } else {
            $sqlDepenses .= " ORDER BY d.id DESC";
        }

        $stmt = $pdo->prepare($sqlDepenses);
        $stmt->execute($paramsDepenses);

        $depenses = $stmt->fetchAll(PDO::FETCH_ASSOC);

        foreach ($depenses as $depense) {
            $totalDepenses += (float)$depense['montant'];
        }

    } catch (Throwable $e) {

        die(
            'Erreur lors du chargement des dépenses : ' .
            rapport_h($e->getMessage())
        );
    }
}

/* =====================================================
   CALCUL DU SOLDE
===================================================== */

$solde = $totalPaiements - $totalDepenses;

/* =====================================================
   PRÉSENTATION DE LA PÉRIODE
===================================================== */

if ($dateDebut && $dateFin) {

    $periode = rapport_date($dateDebut) .
        ' au ' .
        rapport_date($dateFin);

} elseif ($dateDebut) {

    $periode = 'À partir du ' . rapport_date($dateDebut);

} elseif ($dateFin) {

    $periode = "Jusqu'au " . rapport_date($dateFin);

} elseif ($anneeActive) {

    $periode = rapport_date($anneeActive['date_debut'] ?? '') .
        ' au ' .
        rapport_date($anneeActive['date_fin'] ?? '');

} else {

    $periode = 'Toutes périodes';
}

/* =====================================================
   RÉCAPITULATIF DES FILTRES
===================================================== */

$filtresActifs = [];

$filtresActifs[] = 'Année scolaire : ' . $libelleAnnee;

if ($dateDebut || $dateFin) {
    $filtresActifs[] = 'Période : ' . $periode;
}

if ($moisFiltre) {
    $filtresActifs[] = 'Mois : ' . $moisFiltre;
}

if ($modeFiltre) {
    $filtresActifs[] = 'Mode : ' . $modeFiltre;
}

if ($categorieFiltre) {
    $filtresActifs[] = 'Catégorie : ' .
        ($nomCategorieFiltre ?: $categorieFiltre);
}

if ($recherche !== '') {
    $filtresActifs[] = 'Recherche : ' . $recherche;
}

?>

<!DOCTYPE html>
<html lang="fr">

<head>

<meta charset="UTF-8">

<meta name="viewport" content="width=device-width, initial-scale=1.0">

<title>
Rapport financier - <?= rapport_h($ecole['nom_ecole']) ?>
</title>

<style>

/* =====================================================
   STYLE GÉNÉRAL
===================================================== */

* {
    box-sizing: border-box;
}

body {
    margin: 0;
    padding: 20px;
    background: #eef1f3;
    color: #20252b;
    font-family: Arial, Helvetica, sans-serif;
    font-size: 12px;
}

.toolbar {
    max-width: 1120px;
    margin: 0 auto 15px;
    display: flex;
    justify-content: space-between;
    gap: 10px;
}

.toolbar a,
.toolbar button {
    border: 0;
    border-radius: 6px;
    padding: 10px 16px;
    text-decoration: none;
    cursor: pointer;
    font-weight: 700;
    font-size: 13px;
}

.btn-back {
    background: #e2e7eb;
    color: #25313a;
}

.btn-print {
    background: #176b45;
    color: #fff;
}

/* DOCUMENT */

.report {
    max-width: 1120px;
    margin: 0 auto;
    background: #fff;
    padding: 28px;
    border: 1px solid #dce1e5;
}

/* =====================================================
   EN-TÊTE OFFICIEL NOOR SALAM
===================================================== */

.school-header {
    display: flex;
    align-items: center;
    justify-content: center;
    gap: 20px;
    text-align: center;
    border-bottom: 3px solid #176b45;
    padding-bottom: 16px;
    margin-bottom: 18px;
}

.school-logo {
    width: 90px;
    height: 90px;
    object-fit: contain;
    flex-shrink: 0;
}

.logo-placeholder {
    width: 90px;
    height: 90px;
    background: #176b45;
    color: #fff;
    border-radius: 50%;
    display: flex;
    align-items: center;
    justify-content: center;
    font-size: 30px;
    font-weight: 800;
    flex-shrink: 0;
}

.school-info {
    flex: 1;
}

.school-info h1 {
    color: #176b45;
    font-size: 25px;
    margin: 0 0 5px;
    font-weight: 800;
    text-transform: uppercase;
}

.school-info p {
    margin: 3px 0;
    font-size: 11px;
}

.school-slogan {
    font-weight: 700;
}

/* =====================================================
   TITRE DU RAPPORT
===================================================== */

.report-title {
    text-align: center;
    margin: 16px 0 12px;
}

.report-title h2 {
    margin: 0 0 5px;
    font-size: 19px;
    text-transform: uppercase;
}

.report-title p {
    margin: 0;
    color: #626c75;
}

/* =====================================================
   INFORMATIONS ET FILTRES
===================================================== */

.meta {
    display: flex;
    justify-content: space-between;
    flex-wrap: wrap;
    gap: 8px 20px;
    padding: 9px 12px;
    background: #f4f7f5;
    border: 1px solid #e1e9e3;
    margin-bottom: 12px;
}

.filters {
    margin: 8px 0 15px;
    color: #454d54;
    line-height: 1.6;
}

/* =====================================================
   STATISTIQUES
===================================================== */

.stats {
    display: grid;
    grid-template-columns: repeat(3, 1fr);
    gap: 12px;
    margin: 12px 0 20px;
}

.stat {
    border: 1px solid #dfe5e1;
    border-left: 4px solid #176b45;
    padding: 12px;
    background: #fbfcfb;
}

.stat.expenses {
    border-left-color: #d68a20;
}

.stat.balance {
    border-left-color: #2671a8;
}

.stat span {
    display: block;
    color: #68717a;
    margin-bottom: 7px;
}

.stat strong {
    font-size: 16px;
}

/* =====================================================
   TABLEAUX
===================================================== */

h3.section-title {
    font-size: 14px;
    margin: 20px 0 9px;
    padding-bottom: 7px;
    border-bottom: 1px solid #dce2de;
    color: #176b45;
    text-transform: uppercase;
}

table {
    width: 100%;
    border-collapse: collapse;
    margin-bottom: 14px;
}

th,
td {
    border: 1px solid #d9dfe3;
    padding: 7px 8px;
    text-align: left;
    vertical-align: top;
}

th {
    background: #f1f5f2;
    font-size: 10px;
    text-transform: uppercase;
}

td {
    font-size: 10px;
}

.num {
    text-align: right;
    white-space: nowrap;
}

.total-row td {
    font-weight: 800;
    background: #f4f7f5;
}

.empty {
    text-align: center;
    color: #6b747b;
    padding: 18px;
}

/* =====================================================
   PIED DE PAGE
===================================================== */

.footer {
    border-top: 1px solid #dce2de;
    margin-top: 22px;
    padding-top: 10px;
    text-align: center;
    color: #68717a;
    font-size: 10px;
}

/* =====================================================
   IMPRESSION
===================================================== */

@page {
    size: A4 landscape;
    margin: 10mm;
}

@media print {

    body {
        background: #fff;
        padding: 0;
    }

    .toolbar {
        display: none !important;
    }

    .report {
        max-width: none;
        margin: 0;
        padding: 0;
        border: 0;
    }

    .school-header {
        display: flex !important;
    }

    .stat,
    .meta,
    th,
    .total-row td {
        -webkit-print-color-adjust: exact;
        print-color-adjust: exact;
    }

    thead {
        display: table-header-group;
    }

    tr {
        page-break-inside: avoid;
    }
}

@media(max-width: 700px) {

    body {
        padding: 8px;
    }

    .report {
        padding: 13px;
    }

    .school-header {
        flex-direction: column;
    }

    .stats {
        grid-template-columns: 1fr;
    }

    table {
        min-width: 700px;
    }

    .table-wrap {
        overflow-x: auto;
    }
}

</style>

</head>

<body>

<!-- BARRE D'ACTIONS -->

<div class="toolbar">

    <a class="btn-back" href="rapports.php">
        ← Retour aux rapports
    </a>

    <button
        class="btn-print"
        type="button"
        onclick="window.print()"
    >
        Imprimer / Enregistrer en PDF
    </button>

</div>

<!-- DOCUMENT -->

<main class="report">

    <!-- EN-TÊTE DE L'ÉTABLISSEMENT -->

    <header class="school-header">

        <?php if ($logoUrl !== ''): ?>

            <img
                class="school-logo"
                src="<?= rapport_h($logoUrl) ?>"
                alt="Logo <?= rapport_h($ecole['nom_ecole']) ?>"
            >

        <?php else: ?>

            <div class="logo-placeholder">
                NS
            </div>

        <?php endif; ?>

        <div class="school-info">

            <h1>
                <?= rapport_h($ecole['nom_ecole']) ?>
            </h1>

            <p class="school-slogan">
                <?= rapport_h($ecole['slogan']) ?>
            </p>

            <?php if (!empty($ecole['adresse'])): ?>
                <p>
                    Adresse :
                    <?= rapport_h($ecole['adresse']) ?>
                </p>
            <?php endif; ?>

            <?php if (!empty($ecole['telephone'])): ?>
                <p>
                    Téléphone :
                    <?= rapport_h($ecole['telephone']) ?>
                </p>
            <?php endif; ?>

            <?php if (!empty($ecole['email'])): ?>
                <p>
                    Email :
                    <?= rapport_h($ecole['email']) ?>
                </p>
            <?php endif; ?>

        </div>

    </header>

    <!-- TITRE -->

    <div class="report-title">

        <h2>Rapport financier scolaire</h2>

        <p>
            Année scolaire :
            <strong><?= rapport_h($libelleAnnee) ?></strong>
        </p>

    </div>

    <!-- MÉTADONNÉES -->

    <div class="meta">

        <div>
            <strong>Période :</strong>
            <?= rapport_h($periode) ?>
        </div>

        <div>
            <strong>Date d'édition :</strong>
            <?= date('d/m/Y à H:i') ?>
        </div>

        <div>
            <strong>Document :</strong>
            Rapport financier
        </div>

    </div>

    <!-- FILTRES -->

    <div class="filters">

        <strong>Filtres appliqués :</strong>

        <?= rapport_h(implode(' | ', $filtresActifs)) ?>

    </div>

    <!-- STATISTIQUES -->

    <section class="stats">

        <div class="stat">

            <span>Total des paiements encaissés</span>

            <strong>
                <?= rapport_h(rapport_fcfa($totalPaiements)) ?>
            </strong>

        </div>

        <div class="stat expenses">

            <span>Total des dépenses</span>

            <strong>
                <?= rapport_h(rapport_fcfa($totalDepenses)) ?>
            </strong>

        </div>

        <div class="stat balance">

            <span>Solde : paiements - dépenses</span>

            <strong>
                <?= rapport_h(rapport_fcfa($solde)) ?>
            </strong>

        </div>

    </section>

    <!-- TABLEAU DES PAIEMENTS -->

    <h3 class="section-title">
        Détail des paiements
    </h3>

    <div class="table-wrap">

        <table>

            <thead>

                <tr>
                    <th>N° reçu</th>
                    <th>Date</th>
                    <th>Matricule</th>
                    <th>Élève</th>
                    <th>Classe</th>
                    <th>Mois</th>
                    <th>Mode de paiement</th>
                    <th>Référence</th>
                    <th class="num">Montant</th>
                </tr>

            </thead>

            <tbody>

                <?php if (!empty($paiements)): ?>

                    <?php foreach ($paiements as $paiement): ?>

                        <tr>

                            <td>
                                <?= rapport_h(
                                    $paiement['numero_recu'] ?: ('REC-' . $paiement['id'])
                                ) ?>
                            </td>

                            <td>
                                <?= rapport_h(
                                    rapport_date($paiement['date_paiement'])
                                ) ?>
                            </td>

                            <td>
                                <?= rapport_h($paiement['matricule']) ?>
                            </td>

                            <td>
                                <?= rapport_h(
                                    trim(
                                        ($paiement['nom_eleve'] ?? '') . ' ' .
                                        ($paiement['prenom_eleve'] ?? '')
                                    )
                                ) ?>
                            </td>

                            <td>
                                <?= rapport_h($paiement['nom_classe'] ?? '-') ?>
                            </td>

                            <td>
                                <?= rapport_h($paiement['mois']) ?>
                            </td>

                            <td>
                                <?= rapport_h($paiement['mode_paiement']) ?>
                            </td>

                            <td>
                                <?= rapport_h(
                                    $paiement['reference_paiement'] ?: '-'
                                ) ?>
                            </td>

                            <td class="num">
                                <?= rapport_h(
                                    rapport_fcfa($paiement['montant'])
                                ) ?>
                            </td>

                        </tr>

                    <?php endforeach; ?>

                    <tr class="total-row">

                        <td colspan="8">
                            TOTAL DES PAIEMENTS
                        </td>

                        <td class="num">
                            <?= rapport_h(
                                rapport_fcfa($totalPaiements)
                            ) ?>
                        </td>

                    </tr>

                <?php else: ?>

                    <tr>
                        <td colspan="9" class="empty">
                            Aucun paiement trouvé avec les filtres sélectionnés.
                        </td>
                    </tr>

                <?php endif; ?>

            </tbody>

        </table>

    </div>

    <!-- TABLEAU DES DÉPENSES -->

    <h3 class="section-title">
        Détail des dépenses
    </h3>

    <div class="table-wrap">

        <table>

            <thead>

                <tr>
                    <th>Date</th>
                    <th>Catégorie</th>
                    <th>Description</th>
                    <th>Mode de paiement</th>
                    <th>Référence</th>
                    <th class="num">Montant</th>
                </tr>

            </thead>

            <tbody>

                <?php if (!empty($depenses)): ?>

                    <?php foreach ($depenses as $depense): ?>

                        <tr>

                            <td>
                                <?= rapport_h(
                                    rapport_date($depense['date_depense'])
                                ) ?>
                            </td>

                            <td>
                                <?= rapport_h($depense['categorie']) ?>
                            </td>

                            <td>
                                <?= rapport_h(
                                    $depense['description'] ?: '-'
                                ) ?>
                            </td>

                            <td>
                                <?= rapport_h(
                                    $depense['mode_paiement'] ?: '-'
                                ) ?>
                            </td>

                            <td>
                                <?= rapport_h(
                                    $depense['reference_depense'] ?: '-'
                                ) ?>
                            </td>

                            <td class="num">
                                <?= rapport_h(
                                    rapport_fcfa($depense['montant'])
                                ) ?>
                            </td>

                        </tr>

                    <?php endforeach; ?>

                    <tr class="total-row">

                        <td colspan="5">
                            TOTAL DES DÉPENSES
                        </td>

                        <td class="num">
                            <?= rapport_h(
                                rapport_fcfa($totalDepenses)
                            ) ?>
                        </td>

                    </tr>

                <?php else: ?>

                    <tr>
                        <td colspan="6" class="empty">
                            Aucune dépense trouvée avec les filtres sélectionnés.
                        </td>
                    </tr>

                <?php endif; ?>

            </tbody>

        </table>

    </div>

    <!-- PIED DU DOCUMENT -->

    <footer class="footer">

        <strong>
            <?= rapport_h($ecole['nom_ecole']) ?>
        </strong>

        <br>

        <?= rapport_h($ecole['slogan']) ?>

        <br>

        Rapport généré le <?= date('d/m/Y à H:i') ?>.

        Document destiné à un usage administratif.

    </footer>

</main>

</body>
</html>
