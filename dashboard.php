<?php
session_start();

require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../includes/identite_ecole.php';

exigerRole('administrateur');

date_default_timezone_set('Africa/Bamako');

/* =========================================================
   FONCTIONS
========================================================= */

function dash_h($valeur)
{
    return htmlspecialchars((string)($valeur ?? ''), ENT_QUOTES, 'UTF-8');
}

function dash_fcfa($montant)
{
    return number_format((float)$montant, 0, ',', ' ') . ' FCFA';
}

function dash_colonnes(PDO $pdo, string $table)
{
    try {
        $colonnes = $pdo->query("SHOW COLUMNS FROM `$table`")->fetchAll(PDO::FETCH_COLUMN);
        return $colonnes;
    } catch (Throwable $e) {
        return [];
    }
}

function dash_table_existe(PDO $pdo, string $table)
{
    try {
        $stmt = $pdo->prepare("SHOW TABLES LIKE ?");
        $stmt->execute([$table]);
        return $stmt->fetchColumn() !== false;
    } catch (Throwable $e) {
        return false;
    }
}

/* =========================================================
   INFORMATIONS UTILISATEUR
========================================================= */

$prenom = $_SESSION['prenom'] ?? '';
$nom = $_SESSION['nom'] ?? '';
$nomUtilisateur = trim($prenom . ' ' . $nom);

if ($nomUtilisateur === '') {
    $nomUtilisateur = 'Administrateur';
}

/* =========================================================
   IDENTITÉ DE L'ÉCOLE
   Chargée depuis includes/identite_ecole.php
========================================================= */

/* =========================================================
   ANNÉES SCOLAIRES
========================================================= */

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
        if ($annee['statut'] === 'active') {
            $anneeActive = $annee;
            break;
        }
    }

    if (isset($_GET['annee_id']) && (int)$_GET['annee_id'] > 0) {
        foreach ($annees as $annee) {
            if ((int)$annee['id'] === (int)$_GET['annee_id']) {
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

/* =========================================================
   STATISTIQUES ÉLÈVES ET CLASSES
========================================================= */

$totalEleves = 0;
$totalClasses = 0;
$totalFraisAttendus = 0;

try {
    if ($anneeId > 0) {
        $stmt = $pdo->prepare("
            SELECT
                COUNT(e.id) AS total_eleves,
                COUNT(DISTINCT c.id) AS total_classes,
                
                COALESCE(
    SUM(
        CASE
            WHEN e.id IS NOT NULL THEN COALESCE(c.frais_scolarite, 0)
            ELSE 0
        END
    ), 0
) AS frais_attendus

            FROM classes c
            LEFT JOIN eleves e ON e.classe_id = c.id
            WHERE c.annee_scolaire_id = ?
              AND (e.statut = 'actif' OR e.id IS NULL)
        ");

        $stmt->execute([$anneeId]);
        $statsEleves = $stmt->fetch(PDO::FETCH_ASSOC);

        if ($statsEleves) {
            $totalEleves = (int)$statsEleves['total_eleves'];
            $totalClasses = (int)$statsEleves['total_classes'];
            $totalFraisAttendus = (float)$statsEleves['frais_attendus'];
        }
    }
} catch (Throwable $e) {
    // Statistiques élèves indisponibles
}

/* =========================================================
   STATISTIQUES PAIEMENTS
========================================================= */

$totalPaiements = 0;
$nombrePaiements = 0;

try {
    if ($anneeId > 0) {
        $stmt = $pdo->prepare("
            SELECT
                COALESCE(SUM(montant), 0) AS total_paiements,
                COUNT(*) AS nombre_paiements
            FROM paiements
            WHERE annee_scolaire_id = ?
        ");

        $stmt->execute([$anneeId]);
        $statsPaiements = $stmt->fetch(PDO::FETCH_ASSOC);

        if ($statsPaiements) {
            $totalPaiements = (float)$statsPaiements['total_paiements'];
            $nombrePaiements = (int)$statsPaiements['nombre_paiements'];
        }
    }
} catch (Throwable $e) {
    // Statistiques paiements indisponibles
}

$resteScolarite = max(0, $totalFraisAttendus - $totalPaiements);

/* =========================================================
   STATISTIQUES DÉPENSES
   Détection des colonnes pour éviter les erreurs de noms
========================================================= */

$totalDepenses = 0;
$nombreDepenses = 0;

$colonnesDepenses = dash_colonnes($pdo, 'depenses');

$colMontantDepense = null;
$colDateDepense = null;
$colAnneeDepense = null;

foreach (['montant', 'montant_depense', 'montant_total'] as $col) {
    if (in_array($col, $colonnesDepenses, true)) {
        $colMontantDepense = $col;
        break;
    }
}

foreach (['date_depense', 'date', 'date_creation', 'created_at'] as $col) {
    if (in_array($col, $colonnesDepenses, true)) {
        $colDateDepense = $col;
        break;
    }
}

foreach (['annee_scolaire_id', 'annee_id'] as $col) {
    if (in_array($col, $colonnesDepenses, true)) {
        $colAnneeDepense = $col;
        break;
}
}
if (dash_table_existe($pdo, 'depenses') && $colMontantDepense) {
    try {
        $sqlDepenses = "
            SELECT
                COALESCE(SUM(d.`$colMontantDepense`), 0) AS total_depenses,
                COUNT(*) AS nombre_depenses
            FROM depenses d
            WHERE 1=1
        ";

        $paramsDepenses = [];

        if ($anneeId > 0 && $colAnneeDepense) {
            $sqlDepenses .= " AND d.`$colAnneeDepense` = ?";
            $paramsDepenses[] = $anneeId;
        } elseif (
            $anneeActive &&
            $colDateDepense &&
            !empty($anneeActive['date_debut']) &&
            !empty($anneeActive['date_fin'])
        ) {
            $sqlDepenses .= " AND DATE(d.`$colDateDepense`) BETWEEN ? AND ?";
            $paramsDepenses[] = $anneeActive['date_debut'];
            $paramsDepenses[] = $anneeActive['date_fin'];
        }

        $stmt = $pdo->prepare($sqlDepenses);
        $stmt->execute($paramsDepenses);
        $statsDepenses = $stmt->fetch(PDO::FETCH_ASSOC);

        if ($statsDepenses) {
            $totalDepenses = (float)$statsDepenses['total_depenses'];
            $nombreDepenses = (int)$statsDepenses['nombre_depenses'];
        }
    } catch (Throwable $e) {
        // Statistiques dépenses indisponibles
    }
}

/* =========================================================
   SOLDE FINANCIER
========================================================= */

$soldeFinancier = $totalPaiements - $totalDepenses;

/* =========================================================
   PAIEMENTS RÉCENTS
========================================================= */

$paiementsRecents = [];

try {
    if ($anneeId > 0) {
        $stmt = $pdo->prepare("
            SELECT
                p.id,
                p.numero_recu,
                p.mois,
                p.montant,
                p.mode_paiement,
                p.date_paiement,
                e.matricule,
                e.nom,
                e.prenom
            FROM paiements p
            INNER JOIN eleves e ON e.id = p.eleve_id
            WHERE p.annee_scolaire_id = ?
            ORDER BY p.date_paiement DESC, p.id DESC
            LIMIT 8
        ");

        $stmt->execute([$anneeId]);
        $paiementsRecents = $stmt->fetchAll(PDO::FETCH_ASSOC);
    }
} catch (Throwable $e) {
    $paiementsRecents = [];
}

/* =========================================================
   RÉPARTITION DES PAIEMENTS PAR MOIS
========================================================= */

$moisScolaires = [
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

$paiementsParMois = array_fill_keys($moisScolaires, 0);

try {
    if ($anneeId > 0) {
        $stmt = $pdo->prepare("
            SELECT mois, COALESCE(SUM(montant), 0) AS total
            FROM paiements
            WHERE annee_scolaire_id = ?
            GROUP BY mois
        ");

        $stmt->execute([$anneeId]);

        foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $ligne) {
            if (isset($paiementsParMois[$ligne['mois']])) {
                $paiementsParMois[$ligne['mois']] = (float)$ligne['total'];
            }
        }
    }
} catch (Throwable $e) {
    // Graphique mensuel indisponible
}

/* =========================================================
   CALCUL BARRES
========================================================= */

$maximumMois = max(array_values($paiementsParMois));
if ($maximumMois <= 0) {
    $maximumMois = 1;
}

/* =========================================================
   LOGO DE L'ÉCOLE
========================================================= */

$logoUrl = $ecoleLogoUrl;

/* =========================================================
   ANNÉE SCOLAIRE TEXTE
========================================================= */

$libelleAnnee = $anneeActive['libelle'] ?? 'Aucune année scolaire';
?>

<!DOCTYPE html>
<html lang="fr">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">

<title>Dashboard - <?= dash_h($ecole['nom_ecole']) ?></title>

<link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">

<link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css" rel="stylesheet">

<style>
:root {
    --vert: #176b45;
    --vert-fonce: #105234;
    --vert-clair: #e8f2ec;
    --fond: #f5f7f8;
    --texte: #30343b;
}

* {
    box-sizing: border-box;
}

body {
    margin: 0;
    font-family: Arial, Helvetica, sans-serif;
    background: var(--fond);
    color: var(--texte);
}

/* =========================================================
   BARRE LATÉRALE
========================================================= */

.sidebar {
    width: 255px;
    height: 100vh;
    position: fixed;
    top: 0;
    left: 0;

    background: #fff;
    border-right: 1px solid #e5e7eb;

    display: flex;
    flex-direction: column;

    padding: 14px 12px;
    z-index: 1000;
    overflow-y: auto;
}

.sidebar-brand {
    display: flex;
    align-items: center;
    gap: 11px;
    padding: 12px 9px 20px;
    border-bottom: 1px solid #eeeeee;
    margin-bottom: 14px;
}

.sidebar-logo {
    width: 43px;
    height: 43px;
    flex-shrink: 0;

    background: var(--vert);
    color: #fff;
    border-radius: 12px;

    display: flex;
    align-items: center;
    justify-content: center;

    overflow: hidden;
    font-size: 23px;
}

.sidebar-logo img {
    width: 100%;
    height: 100%;
    object-fit: cover;
}

.sidebar-brand-text h4 {
    font-size: 16px;
    font-weight: 800;
    color: var(--vert);
    margin: 0;
}

.sidebar-brand-text small {
    font-size: 11px;
    color: #777;
}

.sidebar-menu {
    display: flex;
    flex-direction: column;
    gap: 4px;
}

.menu-item {
    display: flex;
    align-items: center;
    justify-content: flex-start;

    gap: 12px;
    width: 100%;
    padding: 11px 13px;
    min-height: 45px;

    border-radius: 9px;
    text-decoration: none;
    color: #444;
    font-size: 14px;

    transition: .2s;
}

.menu-item i {
    font-size: 19px;
    width: 23px;
    min-width: 23px;
    text-align: center;
}

.menu-item:hover {
    background: #f1f5f2;
    color: var(--vert);
}

.menu-item.active {
    background: var(--vert-clair);
    color: var(--vert);
    font-weight: 700;
}

.sidebar-bottom {
    margin-top: auto;
    padding-top: 13px;
    border-top: 1px solid #eeeeee;
}

.logout-item {
    color: #c0392b;
}

.logout-item:hover {
    background: #fff1f0;
    color: #a93226;
}

/* =========================================================
   CONTENU PRINCIPAL
========================================================= */

.main-content {
    margin-left: 255px;
    min-height: 100vh;
    padding: 25px;
}

/* =========================================================
   EN-TÊTE
========================================================= */

.top-header {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 15px;
    flex-wrap: wrap;

    margin-bottom: 25px;
}

.header-title h2 {
    font-size: 24px;
    font-weight: 800;
    margin: 0 0 5px;
}

.header-title p {
    margin: 0;
    color: #777;
    font-size: 14px;
}

.user-box {
    display: flex;
    align-items: center;
    gap: 10px;
    background: #fff;
    border: 1px solid #eee;
    border-radius: 12px;
    padding: 9px 14px;
}

.user-avatar {
    width: 38px;
    height: 38px;
    border-radius: 50%;
    background: var(--vert-clair);
    color: var(--vert);

    display: flex;
    align-items: center;
    justify-content: center;
    font-weight: 800;
}

/* =========================================================
   FILTRE ANNÉE
========================================================= */

.year-card {
    background: #fff;
    border: 1px solid #e9ecef;
    border-radius: 14px;
    padding: 16px 18px;
    margin-bottom: 22px;

    display: flex;
    align-items: center;
    justify-content: space-between;
    flex-wrap: wrap;
    gap: 12px;
}

.year-label {
    display: flex;
    align-items: center;
    gap: 10px;
    color: var(--vert);
    font-weight: 700;
}

.year-label i {
    font-size: 22px;
}

.year-form {
    display: flex;
    gap: 8px;
    align-items: center;
}

.year-form select {
    min-width: 200px;
}

/* =========================================================
   CARTES STATISTIQUES
========================================================= */

.stats-grid {
    display: grid;
    grid-template-columns: repeat(4, minmax(0, 1fr));
    gap: 17px;
    margin-bottom: 22px;
}

.stat-card {
    background: #fff;
    border: 1px solid #e9ecef;
    border-radius: 15px;
    padding: 19px;
    min-height: 150px;
    box-shadow: 0 3px 12px rgba(0,0,0,.025);
}

.stat-top {
    display: flex;
    justify-content: space-between;
    align-items: flex-start;
    gap: 10px;
}

.stat-icon {
    width: 45px;
    height: 45px;
    border-radius: 12px;

    display: flex;
    align-items: center;
    justify-content: center;

    font-size: 21px;
}

.icon-green {
    background: #e6f4ea;
    color: #1e8449;
}

.icon-blue {
    background: #e8f1ff;
    color: #2671d9;
}

.icon-orange {
    background: #fff1df;
    color: #dc8618;
}

.icon-red {
    background: #ffebeb;
    color: #d64545;
}

.stat-title {
    color: #777;
    font-size: 13px;
    margin-top: 14px;
}

.stat-value {
    font-size: 23px;
    font-weight: 800;
    margin-top: 5px;
    word-break: break-word;
}

.stat-footer {
    font-size: 12px;
    color: #888;
    margin-top: 5px;
}

/* =========================================================
   PANNEAUX
========================================================= */

.content-grid {
    display: grid;
    grid-template-columns: 1.4fr 1fr;
    gap: 18px;
    margin-bottom: 20px;
}

.panel {
    background: #fff;
    border: 1px solid #e9ecef;
    border-radius: 15px;
    padding: 20px;
}

.panel-header {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 10px;
    margin-bottom: 20px;
}

.panel-header h5 {
    margin: 0;
    font-weight: 800;
    font-size: 16px;
}

.panel-header small {
    color: #888;
}

/* =========================================================
   GRAPHIQUE MENSUEL
========================================================= */

.month-chart {
    display: flex;
    align-items: flex-end;
    gap: 9px;
    height: 230px;
    padding-top: 10px;
}

.month-column {
    flex: 1;
    min-width: 0;
    height: 100%;

    display: flex;
    flex-direction: column;
    align-items: center;
    justify-content: flex-end;
}

.month-bar-area {
    width: 100%;
    flex: 1;

    display: flex;
    align-items: flex-end;
    justify-content: center;
}

.month-bar {
    width: 70%;
    min-height: 3px;
    background: linear-gradient(180deg, #37a56b, #176b45);
    border-radius: 6px 6px 0 0;
    transition: .3s;
}

.month-bar:hover {
    opacity: .75;
}

.month-name {
    font-size: 10px;
    color: #777;
    margin-top: 8px;
    white-space: nowrap;
}

.month-amount {
    font-size: 10px;
    color: #555;
    margin-bottom: 4px;
}

/* =========================================================
   RÉSUMÉ FINANCIER
========================================================= */

.finance-line {
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 12px;

    padding: 14px 0;
    border-bottom: 1px solid #f0f0f0;
}

.finance-line:last-child {
    border-bottom: none;
}

.finance-label {
    display: flex;
    align-items: center;
    gap: 10px;
    color: #555;
    font-size: 14px;
}

.finance-label i {
    font-size: 18px;
}

.finance-value {
    font-weight: 800;
    text-align: right;
}

.finance-total {
    background: var(--vert-clair);
    padding: 14px;
    border-radius: 10px;
    margin-top: 13px;
}

.finance-total .finance-value {
    color: var(--vert);
}

/* =========================================================
   TABLEAU PAIEMENTS
========================================================= */

.table-panel {
    background: #fff;
    border: 1px solid #e9ecef;
    border-radius: 15px;
    padding: 20px;
    margin-bottom: 20px;
}

.table-panel .table {
    margin-bottom: 0;
    vertical-align: middle;
}

.table thead th {
    background: #f8f9fa;
    color: #666;
    font-size: 12px;
    font-weight: 700;
    white-space: nowrap;
    padding: 12px;
}

.table tbody td {
    font-size: 13px;
    padding: 12px;
}

.badge-mode {
    background: #e8f2ec;
    color: #176b45;
    padding: 6px 9px;
    border-radius: 20px;
    font-size: 11px;
}

.empty-state {
    text-align: center;
    padding: 35px 15px;
    color: #888;
}

.empty-state i {
    display: block;
    font-size: 35px;
    margin-bottom: 10px;
}

/* =========================================================
   RESPONSIVE
========================================================= */

@media(max-width: 1200px) {
    .stats-grid {
        grid-template-columns: repeat(2, minmax(0, 1fr));
    }

    .content-grid {
        grid-template-columns: 1fr;
    }
}

@media(max-width: 768px) {
    .sidebar {
        width: 220px;
    }

    .main-content {
        margin-left: 220px;
        padding: 15px;
    }

    .header-title h2 {
        font-size: 20px;
    }

    .stats-grid {
        grid-template-columns: 1fr;
    }

    .year-form {
        width: 100%;
    }

    .year-form select {
        min-width: 0;
        flex: 1;
    }
}

@media(max-width: 560px) {
    .sidebar {
        width: 72px;
        padding: 12px 8px;
    }

    .sidebar-brand {
        justify-content: center;
        padding: 10px 0 15px;
    }

    .sidebar-brand-text,
    .menu-item span {
        display: none;
    }

    .menu-item {
        justify-content: center;
        padding: 13px 5px;
    }

    .menu-item i {
        font-size: 21px;
    }

    .main-content {
        margin-left: 72px;
        padding: 12px;
    }

    .stat-value {
        font-size: 20px;
    }

    .month-chart {
        gap: 4px;
    }

    .month-name {
        font-size: 8px;
    }
}
</style>
</head>

<body>

<!-- =====================================================
     MENU LATÉRAL
===================================================== -->

<aside class="sidebar">

    <div class="sidebar-brand">

        <div class="sidebar-logo">
            <?php if ($logoUrl): ?>
                <img src="<?= dash_h($logoUrl) ?>" alt="Logo école">
            <?php else: ?>
                <i class="bi bi-mortarboard-fill"></i>
            <?php endif; ?>
        </div>

        <div class="sidebar-brand-text">
            <h4><?= dash_h($ecole['nom_ecole']) ?></h4>
            <small><?= dash_h($ecole['slogan']) ?></small>
        </div>

    </div>

    <nav class="sidebar-menu">

        <a href="dashboard.php" class="menu-item active">
            <i class="bi bi-grid-1x2"></i>
            <span>Dashboard</span>
        </a>

        <a href="eleves.php" class="menu-item">
            <i class="bi bi-people"></i>
            <span>Élèves</span>
        </a>

        <a href="classes.php" class="menu-item">
            <i class="bi bi-building"></i>
            <span>Classes</span>
        </a>

        <a href="annees_scolaires.php" class="menu-item">
            <i class="bi bi-calendar3"></i>
            <span>Années scolaires</span>
        </a>

        <a href="paiements.php" class="menu-item">
            <i class="bi bi-cash-stack"></i>
            <span>Paiements</span>
        </a>

        <a href="soldes.php" class="menu-item">
            <i class="bi bi-wallet2"></i>
            <span>Soldes</span>
        </a>

        <a href="impayes.php" class="menu-item">
            <i class="bi bi-exclamation-circle"></i>
            <span>Impayés</span>
        </a>

        <a href="depenses.php" class="menu-item">
            <i class="bi bi-receipt"></i>
            <span>Dépenses</span>
        </a>

        <a href="rapports.php" class="menu-item">
            <i class="bi bi-file-earmark-text"></i>
            <span>Rapports</span>
        </a>

        <a href="graphiques.php" class="menu-item">
            <i class="bi bi-bar-chart-line"></i>
            <span>Graphiques</span>
        </a>

        <a href="parametres.php" class="menu-item">
            <i class="bi bi-gear"></i>
            <span>Paramètres</span>
        </a>

    </nav>

    <div class="sidebar-bottom">

        <a href="../deconnexion.php" class="menu-item logout-item">
            <i class="bi bi-box-arrow-right"></i>
            <span>Déconnexion</span>
        </a>

    </div>

</aside>

<!-- =====================================================
     CONTENU PRINCIPAL
===================================================== -->

<main class="main-content">

    <!-- EN-TÊTE -->

    <header class="top-header">

        <div class="header-title">
            <h2>Tableau de bord</h2>
            <p>Bienvenue sur votre espace de gestion scolaire.</p>
        </div>

        <div class="user-box">

            <div class="user-avatar">
                <?= dash_h(mb_strtoupper(mb_substr($prenom ?: 'A', 0, 1))) ?>
            </div>

            <div>
                <strong><?= dash_h($nomUtilisateur) ?></strong>
                <div class="text-muted small">Administrateur</div>
            </div>

        </div>

    </header>

    <!-- SÉLECTEUR ANNÉE SCOLAIRE -->

    <section class="year-card">

        <div class="year-label">
            <i class="bi bi-calendar-check"></i>
            <div>
                <div>Année scolaire sélectionnée</div>
                <small class="text-muted"><?= dash_h($libelleAnnee) ?></small>
            </div>
        </div>

        <form method="GET" class="year-form">

            <select name="annee_id" class="form-select">

                <?php foreach ($annees as $annee): ?>
                    <option
                        value="<?= (int)$annee['id'] ?>"
                        <?= (int)$annee['id'] === $anneeId ? 'selected' : '' ?>
                    >
                        <?= dash_h($annee['libelle']) ?>
                        <?= $annee['statut'] === 'active' ? '(Active)' : '' ?>
                    </option>
                <?php endforeach; ?>

            </select>

            <button type="submit" class="btn btn-success">
                <i class="bi bi-arrow-repeat"></i>
                Actualiser
            </button>

        </form>

    </section>

    <!-- STATISTIQUES PRINCIPALES -->

    <section class="stats-grid">

        <!-- ÉLÈVES -->

        <div class="stat-card">

            <div class="stat-top">
                <div class="stat-icon icon-green">
                    <i class="bi bi-people"></i>
                </div>
            </div>

            <div class="stat-title">Élèves actifs</div>
            <div class="stat-value"><?= number_format($totalEleves, 0, ',', ' ') ?></div>
            <div class="stat-footer">Inscrits pour cette année scolaire</div>

        </div>

        <!-- CLASSES -->

        <div class="stat-card">

            <div class="stat-top">
                <div class="stat-icon icon-blue">
                    <i class="bi bi-building"></i>
                </div>
            </div>

            <div class="stat-title">Classes</div>
            <div class="stat-value"><?= number_format($totalClasses, 0, ',', ' ') ?></div>
            <div class="stat-footer">Classes de l'année sélectionnée</div>

        </div>

        <!-- PAIEMENTS -->

        <div class="stat-card">

            <div class="stat-top">
                <div class="stat-icon icon-green">
                    <i class="bi bi-cash-stack"></i>
                </div>
            </div>

            <div class="stat-title">Total encaissé</div>
            <div class="stat-value"><?= dash_fcfa($totalPaiements) ?></div>
            <div class="stat-footer"><?= number_format($nombrePaiements, 0, ',', ' ') ?> versements enregistrés</div>

        </div>

        <!-- DÉPENSES -->

        <div class="stat-card">

            <div class="stat-top">
                <div class="stat-icon icon-orange">
                    <i class="bi bi-receipt"></i>
                </div>
            </div>

            <div class="stat-title">Total dépenses</div>
            <div class="stat-value"><?= dash_fcfa($totalDepenses) ?></div>
            <div class="stat-footer"><?= number_format($nombreDepenses, 0, ',', ' ') ?> dépenses enregistrées</div>

        </div>

    </section>

    <!-- DEUX COLONNES : GRAPHIQUE + RÉSUMÉ FINANCIER -->

    <section class="content-grid">

        <!-- PAIEMENTS PAR MOIS -->

        <div class="panel">

            <div class="panel-header">
                <h5><i class="bi bi-bar-chart me-2 text-success"></i>Paiements par mois</h5>
                <small><?= dash_h($libelleAnnee) ?></small>
            </div>

            <div class="month-chart">

                <?php foreach ($paiementsParMois as $mois => $montant): ?>

                    <?php
                    $hauteur = ($montant / $maximumMois) * 100;
                    if ($montant > 0 && $hauteur < 5) {
                        $hauteur = 5;
                    }
                    ?>

                    <div class="month-column">

                        <div class="month-amount">
                            <?php if ($montant > 0): ?>
                                <?= number_format($montant / 1000, 0, ',', ' ') ?>k
                            <?php endif; ?>
                        </div>

                        <div class="month-bar-area">

                            <div
                                class="month-bar"
                                style="height: <?= $hauteur ?>%;"
                                title="<?= dash_h($mois) ?> : <?= dash_h(dash_fcfa($montant)) ?>"
                            ></div>

                        </div>

                        <div class="month-name">
                            <?= dash_h(mb_substr($mois, 0, 3)) ?>
                        </div>

                    </div>

                <?php endforeach; ?>

            </div>

        </div>

        <!-- RÉSUMÉ FINANCIER -->

        <div class="panel">

            <div class="panel-header">
                <h5><i class="bi bi-wallet2 me-2 text-success"></i>Résumé financier</h5>
            </div>

            <div class="finance-line">
                <div class="finance-label">
                    <i class="bi bi-cash text-success"></i>
                    Total encaissé
                </div>
                <div class="finance-value text-success">
                    <?= dash_fcfa($totalPaiements) ?>
                </div>
            </div>

            <div class="finance-line">
                <div class="finance-label">
                    <i class="bi bi-receipt text-warning"></i>
                    Total dépenses
                </div>
                <div class="finance-value text-warning">
                    <?= dash_fcfa($totalDepenses) ?>
                </div>
            </div>

            <div class="finance-line">
                <div class="finance-label">
                    <i class="bi bi-book text-primary"></i>
                    Frais de scolarité attendus
                </div>
                <div class="finance-value">
                    <?= dash_fcfa($totalFraisAttendus) ?>
                </div>
            </div>

            <div class="finance-line">
                <div class="finance-label">
                    <i class="bi bi-hourglass-split text-danger"></i>
                    Reste scolarité
                </div>
                <div class="finance-value text-danger">
                    <?= dash_fcfa($resteScolarite) ?>
                </div>
            </div>

            <div class="finance-total">

                <div class="finance-line mb-0">
                    <div class="finance-label fw-bold">
                        <i class="bi bi-bank"></i>
                        Solde caisse
                    </div>

                    <div class="finance-value">
                        <?= dash_fcfa($soldeFinancier) ?>
                    </div>
                </div>

            </div>

        </div>

    </section>

    <!-- DERNIERS PAIEMENTS -->

    <section class="table-panel">

        <div class="panel-header">

            <h5>
                <i class="bi bi-clock-history me-2 text-success"></i>
                Derniers paiements
            </h5>

            <a href="paiements.php" class="btn btn-sm btn-outline-success">
                Voir tous les paiements
                <i class="bi bi-arrow-right"></i>
            </a>

        </div>

        <div class="table-responsive">

            <table class="table table-hover">

                <thead>
                    <tr>
                        <th>Reçu</th>
                        <th>Élève</th>
                        <th>Mois</th>
                        <th>Mode paiement</th>
                        <th>Date</th>
                        <th class="text-end">Montant</th>
                    </tr>
                </thead>

                <tbody>

                <?php if (!empty($paiementsRecents)): ?>

                    <?php foreach ($paiementsRecents as $paiement): ?>

                        <tr>

                            <td>
                                <strong><?= dash_h($paiement['numero_recu']) ?></strong>
                            </td>

                            <td>
                                <?= dash_h($paiement['nom'] . ' ' . $paiement['prenom']) ?>
                                <div class="small text-muted">
                                    <?= dash_h($paiement['matricule']) ?>
                                </div>
                            </td>

                            <td><?= dash_h($paiement['mois']) ?></td>

                            <td>
                                <span class="badge-mode">
                                    <?= dash_h($paiement['mode_paiement']) ?>
                                </span>
                            </td>

                            <td>
                                <?= !empty($paiement['date_paiement'])
                                    ? date('d/m/Y', strtotime($paiement['date_paiement']))
                                    : '-' ?>
                            </td>

                            <td class="text-end fw-bold">
                                <?= dash_fcfa($paiement['montant']) ?>
                            </td>

                        </tr>

                    <?php endforeach; ?>

                <?php else: ?>

                    <tr>
                        <td colspan="6">
                            <div class="empty-state">
                                <i class="bi bi-inbox"></i>
                                Aucun paiement trouvé pour cette année scolaire.
                            </div>
                        </td>
                    </tr>

                <?php endif; ?>

                </tbody>

            </table>

        </div>

    </section>

    <!-- RACCOURCIS -->

    <section class="panel mb-4">

        <div class="panel-header">
            <h5><i class="bi bi-lightning-charge me-2 text-warning"></i>Accès rapide</h5>
        </div>

        <div class="d-flex flex-wrap gap-2">

            <a href="eleves.php" class="btn btn-outline-success">
                <i class="bi bi-person-plus me-1"></i>
                Ajouter un élève
            </a>

            <a href="paiements.php" class="btn btn-outline-success">
                <i class="bi bi-cash-coin me-1"></i>
                Enregistrer un paiement
            </a>

            <a href="depenses.php" class="btn btn-outline-warning">
                <i class="bi bi-plus-circle me-1"></i>
                Ajouter une dépense
            </a>

            <a href="impayes.php" class="btn btn-outline-danger">
                <i class="bi bi-exclamation-circle me-1"></i>
                Consulter les impayés
            </a>

            <a href="rapports.php" class="btn btn-outline-primary">
                <i class="bi bi-file-earmark-pdf me-1"></i>
                Rapports
            </a>

        </div>

    </section>

    <!-- PIED -->

    <footer class="text-center text-muted py-3 small">
        &copy; <?= date('Y') ?> <?= dash_h($ecole['nom_ecole']) ?> —
        <?= dash_h($ecole['slogan']) ?>
    </footer>

</main>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>

</body>
</html>