 
<?php

require_once "../includes/auth.php";
require_once "../config/database.php";

exigerRole("administrateur");

/* =========================================================
   ANNÉES SCOLAIRES
========================================================= */

$stmt = $pdo->query("
    SELECT
        id,
        libelle,
        date_debut,
        date_fin,
        statut
    FROM annees_scolaires
    ORDER BY date_debut DESC
");

$annees = $stmt->fetchAll();

/* =========================================================
   ANNÉE SCOLAIRE SÉLECTIONNÉE
========================================================= */

$annee_id = isset($_GET["annee_id"])
    ? (int) $_GET["annee_id"]
    : 0;

/*
 * Si aucune année n'est sélectionnée,
 * on prend automatiquement l'année active.
 */

if ($annee_id <= 0) {

    foreach ($annees as $annee) {

        if ($annee["statut"] === "active") {
            $annee_id = (int) $annee["id"];
            break;
        }
    }

    /*
     * Si aucune année active n'existe,
     * prendre la première année disponible.
     */

    if ($annee_id <= 0 && !empty($annees)) {
        $annee_id = (int) $annees[0]["id"];
    }
}

/* =========================================================
   RÉCUPÉRATION DE L'ANNÉE
========================================================= */

$anneeSelectionnee = null;

foreach ($annees as $annee) {

    if ((int) $annee["id"] === $annee_id) {
        $anneeSelectionnee = $annee;
        break;
    }
}

if (!$anneeSelectionnee) {
    die("Année scolaire introuvable.");
}

$dateDebutAnnee = $anneeSelectionnee["date_debut"];
$dateFinAnnee   = $anneeSelectionnee["date_fin"];

/* =========================================================
   FILTRES
========================================================= */

$date_debut = trim($_GET["date_debut"] ?? "");
$date_fin = trim($_GET["date_fin"] ?? "");
$mois = trim($_GET["mois"] ?? "");
$mode_paiement = trim($_GET["mode_paiement"] ?? "");
$categorie = trim($_GET["categorie"] ?? "");
$recherche = trim($_GET["recherche"] ?? "");

/*
 * Les dates sont limitées aux dates de l'année scolaire.
 */

$dateDebut = $dateDebutAnnee;
$dateFin   = $dateFinAnnee;

if ($date_debut !== "") {

    if ($date_debut < $dateDebutAnnee) {
        $dateDebut = $dateDebutAnnee;
    } elseif ($date_debut > $dateFinAnnee) {
        $dateDebut = $dateFinAnnee;
    } else {
        $dateDebut = $date_debut;
    }
}

if ($date_fin !== "") {

    if ($date_fin < $dateDebutAnnee) {
        $dateFin = $dateDebutAnnee;
    } elseif ($date_fin > $dateFinAnnee) {
        $dateFin = $dateFinAnnee;
    } else {
        $dateFin = $date_fin;
    }
}

/*
 * Si la date de début est après la date de fin,
 * on réinitialise sur l'année scolaire.
 */

if ($dateDebut > $dateFin) {
    $dateDebut = $dateDebutAnnee;
    $dateFin = $dateFinAnnee;
}

/* =========================================================
   CATÉGORIES DE DÉPENSES
========================================================= */

$stmt = $pdo->query("
    SELECT
        id,
        nom
    FROM categories_depenses
    ORDER BY nom ASC
");

$categories = $stmt->fetchAll();

/* =========================================================
   MODES DE PAIEMENT
========================================================= */

$modesPaiement = [
    "Especes",
    "Orange Money",
    "Moov Money",
    "Virement",
    "Cheque"
];

/* =========================================================
   MOIS SCOLAIRES
========================================================= */

$moisScolaires = [
    "Octobre",
    "Novembre",
    "Decembre",
    "Janvier",
    "Fevrier",
    "Mars",
    "Avril",
    "Mai",
    "Juin"
];

/* =========================================================
   FILTRE PAIEMENTS
========================================================= */

$wherePaiements = [
    "c.annee_scolaire_id = ?",
    "p.date_paiement BETWEEN ? AND ?"
];

$paramsPaiements = [
    $annee_id,
    $dateDebut,
    $dateFin
];

/*
 * Filtre par mois.
 */

if ($mois !== "") {

    $wherePaiements[] = "p.mois = ?";
    $paramsPaiements[] = $mois;
}

/*
 * Filtre par mode de paiement.
 */

if ($mode_paiement !== "") {

    $wherePaiements[] = "p.mode_paiement = ?";
    $paramsPaiements[] = $mode_paiement;
}

/*
 * Recherche.
 */

if ($recherche !== "") {

    $wherePaiements[] = "
        (
            e.nom LIKE ?
            OR e.prenom LIKE ?
            OR e.matricule LIKE ?
            OR p.numero_recu LIKE ?
            OR p.reference_paiement LIKE ?
        )
    ";

    $like = "%" . $recherche . "%";

    $paramsPaiements[] = $like;
    $paramsPaiements[] = $like;
    $paramsPaiements[] = $like;
    $paramsPaiements[] = $like;
    $paramsPaiements[] = $like;
}

/* =========================================================
   REQUÊTE PAIEMENTS
========================================================= */

$sqlPaiements = "
    SELECT
        p.id,
        p.numero_recu,
        e.matricule,
        e.nom,
        e.prenom,
        c.nom AS classe,
        p.mois,
        p.montant,
        p.mode_paiement,
        p.date_paiement,
        p.reference_paiement,
        p.observation
    FROM paiements p

    INNER JOIN eleves e
        ON e.id = p.eleve_id

    INNER JOIN classes c
        ON c.id = e.classe_id

    WHERE " . implode(" AND ", $wherePaiements) . "

    ORDER BY
        p.date_paiement DESC,
        p.id DESC
";

$stmt = $pdo->prepare($sqlPaiements);
$stmt->execute($paramsPaiements);

$paiements = $stmt->fetchAll();

/* =========================================================
   FILTRE DÉPENSES
========================================================= */

$whereDepenses = [
    "d.date_depense BETWEEN ? AND ?"
];

$paramsDepenses = [
    $dateDebut,
    $dateFin
];

/*
 * Mode de paiement.
 */

if ($mode_paiement !== "") {

    $whereDepenses[] = "d.mode_paiement = ?";
    $paramsDepenses[] = $mode_paiement;
}

/*
 * Catégorie.
 */

if ($categorie !== "") {

    $whereDepenses[] = "d.categorie_id = ?";
    $paramsDepenses[] = (int) $categorie;
}

/*
 * Recherche.
 */

if ($recherche !== "") {

    $whereDepenses[] = "
        (
            d.reference LIKE ?
            OR d.libelle LIKE ?
            OR d.beneficiaire LIKE ?
            OR cd.nom LIKE ?
        )
    ";

    $like = "%" . $recherche . "%";

    $paramsDepenses[] = $like;
    $paramsDepenses[] = $like;
    $paramsDepenses[] = $like;
    $paramsDepenses[] = $like;
}

/* =========================================================
   REQUÊTE DÉPENSES
========================================================= */

$sqlDepenses = "
    SELECT
        d.id,
        d.reference,
        cd.nom AS categorie,
        d.libelle,
        d.montant,
        d.date_depense,
        d.beneficiaire,
        d.mode_paiement,
        d.observation
    FROM depenses d

    INNER JOIN categories_depenses cd
        ON cd.id = d.categorie_id

    WHERE " . implode(" AND ", $whereDepenses) . "

    ORDER BY
        d.date_depense DESC,
        d.id DESC
";

$stmt = $pdo->prepare($sqlDepenses);
$stmt->execute($paramsDepenses);

$depenses = $stmt->fetchAll();

/* =========================================================
   CALCULS GÉNÉRAUX
========================================================= */

$totalPaiements = 0;
$totalDepenses = 0;

foreach ($paiements as $paiement) {
    $totalPaiements += (float) $paiement["montant"];
}

foreach ($depenses as $depense) {
    $totalDepenses += (float) $depense["montant"];
}

$solde = $totalPaiements - $totalDepenses;

$nombrePaiements = count($paiements);
$nombreDepenses = count($depenses);
$nombreOperations = $nombrePaiements + $nombreDepenses;

/* =========================================================
   SYNTHÈSE MENSUELLE
========================================================= */

$syntheseMensuelle = [];

foreach ($moisScolaires as $nomMois) {

    $syntheseMensuelle[$nomMois] = [
        "paiements" => 0,
        "depenses" => 0
    ];
}

/*
 * Paiements par mois scolaire.
 */

$whereMensuelsPaiements = [
    "c.annee_scolaire_id = ?",
    "p.date_paiement BETWEEN ? AND ?"
];

$paramsMensuelsPaiements = [
    $annee_id,
    $dateDebut,
    $dateFin
];

if ($mode_paiement !== "") {

    $whereMensuelsPaiements[] = "p.mode_paiement = ?";
    $paramsMensuelsPaiements[] = $mode_paiement;
}

if ($recherche !== "") {

    $whereMensuelsPaiements[] = "
        (
            e.nom LIKE ?
            OR e.prenom LIKE ?
            OR e.matricule LIKE ?
            OR p.numero_recu LIKE ?
            OR p.reference_paiement LIKE ?
        )
    ";

    $like = "%" . $recherche . "%";

    for ($i = 0; $i < 5; $i++) {
        $paramsMensuelsPaiements[] = $like;
    }
}

$sqlMensuelsPaiements = "
    SELECT
        p.mois,
        COALESCE(SUM(p.montant), 0) AS total
    FROM paiements p

    INNER JOIN eleves e
        ON e.id = p.eleve_id

    INNER JOIN classes c
        ON c.id = e.classe_id

    WHERE " . implode(
        " AND ",
        $whereMensuelsPaiements
    ) . "

    GROUP BY p.mois
";

$stmt = $pdo->prepare($sqlMensuelsPaiements);
$stmt->execute($paramsMensuelsPaiements);

$mensuelsPaiements = $stmt->fetchAll();

foreach ($mensuelsPaiements as $ligne) {

    $nomMois = $ligne["mois"];

    if (isset($syntheseMensuelle[$nomMois])) {

        $syntheseMensuelle[$nomMois]["paiements"] =
            (float) $ligne["total"];
    }
}

/*
 * Dépenses par mois calendaire.
 */

$whereMensuellesDepenses = [
    "d.date_depense BETWEEN ? AND ?"
];

$paramsMensuellesDepenses = [
    $dateDebut,
    $dateFin
];

if ($mode_paiement !== "") {

    $whereMensuellesDepenses[] = "d.mode_paiement = ?";
    $paramsMensuellesDepenses[] = $mode_paiement;
}

if ($categorie !== "") {

    $whereMensuellesDepenses[] = "d.categorie_id = ?";
    $paramsMensuellesDepenses[] = (int) $categorie;
}

if ($recherche !== "") {

    $whereMensuellesDepenses[] = "
        (
            d.reference LIKE ?
            OR d.libelle LIKE ?
            OR d.beneficiaire LIKE ?
            OR cd.nom LIKE ?
        )
    ";

    $like = "%" . $recherche . "%";

    for ($i = 0; $i < 4; $i++) {
        $paramsMensuellesDepenses[] = $like;
    }
}

$sqlMensuellesDepenses = "
    SELECT
        MONTH(d.date_depense) AS numero_mois,
        COALESCE(SUM(d.montant), 0) AS total
    FROM depenses d

    INNER JOIN categories_depenses cd
        ON cd.id = d.categorie_id

    WHERE " . implode(
        " AND ",
        $whereMensuellesDepenses
    ) . "

    GROUP BY MONTH(d.date_depense)
";

$stmt = $pdo->prepare($sqlMensuellesDepenses);
$stmt->execute($paramsMensuellesDepenses);

$mensuellesDepenses = $stmt->fetchAll();

/*
 * Correspondance mois numérique → mois scolaire.
 */

$correspondanceMois = [
    10 => "Octobre",
    11 => "Novembre",
    12 => "Decembre",
    1  => "Janvier",
    2  => "Fevrier",
    3  => "Mars",
    4  => "Avril",
    5  => "Mai",
    6  => "Juin"
];

foreach ($mensuellesDepenses as $ligne) {

    $numeroMois = (int) $ligne["numero_mois"];

    if (isset($correspondanceMois[$numeroMois])) {

        $nomMois = $correspondanceMois[$numeroMois];

        $syntheseMensuelle[$nomMois]["depenses"] =
            (float) $ligne["total"];
    }
}

/* =========================================================
   DÉPENSES PAR CATÉGORIE
========================================================= */

$whereCategories = [
    "d.date_depense BETWEEN ? AND ?"
];

$paramsCategories = [
    $dateDebut,
    $dateFin
];

if ($mode_paiement !== "") {

    $whereCategories[] = "d.mode_paiement = ?";
    $paramsCategories[] = $mode_paiement;
}

if ($categorie !== "") {

    $whereCategories[] = "d.categorie_id = ?";
    $paramsCategories[] = (int) $categorie;
}

if ($recherche !== "") {

    $whereCategories[] = "
        (
            d.reference LIKE ?
            OR d.libelle LIKE ?
            OR d.beneficiaire LIKE ?
            OR cd.nom LIKE ?
        )
    ";

    $like = "%" . $recherche . "%";

    for ($i = 0; $i < 4; $i++) {
        $paramsCategories[] = $like;
    }
}

$sqlCategories = "
    SELECT
        cd.nom AS categorie,
        COUNT(d.id) AS nombre,
        COALESCE(SUM(d.montant), 0) AS total
    FROM depenses d

    INNER JOIN categories_depenses cd
        ON cd.id = d.categorie_id

    WHERE " . implode(
        " AND ",
        $whereCategories
    ) . "

    GROUP BY d.categorie_id, cd.nom

    ORDER BY total DESC
";

$stmt = $pdo->prepare($sqlCategories);
$stmt->execute($paramsCategories);

$depensesParCategorie = $stmt->fetchAll();

/* =========================================================
   PARAMÈTRES POUR LES EXPORTS
========================================================= */

$parametresExport = [
    "annee_id" => $annee_id,
    "date_debut" => $date_debut,
    "date_fin" => $date_fin,
    "mois" => $mois,
    "mode_paiement" => $mode_paiement,
    "categorie" => $categorie,
    "recherche" => $recherche
];

$queryExport = http_build_query(
    $parametresExport
);

?>
<!DOCTYPE html>

<html lang="fr">

<head>

    <meta charset="UTF-8">

    <meta
        name="viewport"
        content="width=device-width, initial-scale=1.0"
    >

    <title>Rapports - Gestion Paiement École</title>

    <link
        href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css"
        rel="stylesheet"
    >

    <link
        rel="stylesheet"
        href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css"
    >

    <link
        rel="stylesheet"
        href="../assets/css/style.css"
    >

    <style>

        body {
            background: #f5f7fb;
        }

        .page-header {
            background: #ffffff;
            border-radius: 15px;
            padding: 25px;
            box-shadow: 0 4px 15px rgba(0,0,0,.06);
            margin-bottom: 25px;
        }

        .stat-card {
            border: none;
            border-radius: 15px;
            box-shadow: 0 4px 15px rgba(0,0,0,.06);
            height: 100%;
        }

        .stat-icon {
            width: 50px;
            height: 50px;
            border-radius: 12px;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 24px;
        }

        .report-card {
            border: none;
            border-radius: 15px;
            box-shadow: 0 4px 15px rgba(0,0,0,.06);
        }

        .table thead th {
            white-space: nowrap;
        }

        .filter-title {
            font-weight: 600;
        }

        .badge-solde {
            font-size: 1rem;
        }

        @media print {

            .no-print,
            nav,
            footer,
            .btn,
            .filter-section {
                display: none !important;
            }

            body {
                background: white !important;
            }

            .report-card,
            .page-header,
            .stat-card {
                box-shadow: none !important;
                border: 1px solid #ddd !important;
            }

            .container-fluid {
                width: 100% !important;
                max-width: 100% !important;
            }
        }

    </style>

</head>

<body>

<!-- =====================================================
     NAVBAR
===================================================== -->

<nav class="navbar navbar-expand-lg navbar-dark bg-dark no-print">

    <div class="container-fluid">

        <a
            class="navbar-brand fw-bold"
            href="dashboard.php"
        >
            <i class="bi bi-cash-stack"></i>
            Gestion Paiement École
        </a>

        <button
            class="navbar-toggler"
            type="button"
            data-bs-toggle="collapse"
            data-bs-target="#navbarMenu"
        >
            <span class="navbar-toggler-icon"></span>
        </button>

        <div
            class="collapse navbar-collapse"
            id="navbarMenu"
        >

            <ul class="navbar-nav me-auto mb-2 mb-lg-0">

                <li class="nav-item">

                    <a
                        class="nav-link"
                        href="dashboard.php"
                    >
                        <i class="bi bi-speedometer2"></i>
                        Dashboard
                    </a>

                </li>

                <li class="nav-item">

                    <a
                        class="nav-link"
                        href="eleves.php"
                    >
                        <i class="bi bi-people"></i>
                        Élèves
                    </a>

                </li>

                <li class="nav-item">

                    <a
                        class="nav-link"
                        href="classes.php"
                    >
                        <i class="bi bi-mortarboard"></i>
                        Classes
                    </a>

                </li>

                <li class="nav-item">

                    <a
                        class="nav-link"
                        href="paiements.php"
                    >
                        <i class="bi bi-credit-card"></i>
                        Paiements
                    </a>

                </li>

                <li class="nav-item">

                    <a
                        class="nav-link"
                        href="depenses.php"
                    >
                        <i class="bi bi-wallet2"></i>
                        Dépenses
                    </a>

                </li>

                <li class="nav-item">

                    <a
                        class="nav-link active"
                        href="rapports.php"
                    >
                        <i class="bi bi-bar-chart-line"></i>
                        Rapports
                    </a>

                </li>

                <li class="nav-item">

                    <a
                        class="nav-link"
                        href="graphiques.php"
                    >
                        <i class="bi bi-graph-up"></i>
                        Graphiques
                    </a>

                </li>

            </ul>

            <div class="d-flex align-items-center text-white">

                <span class="me-3">

                    <i class="bi bi-person-circle"></i>

                    <?= htmlspecialchars(
                        ($_SESSION["prenom"] ?? "")
                        . " "
                        . ($_SESSION["nom"] ?? "")
                    ) ?>

                </span>

                <a
                    href="../auth/logout.php"
                    class="btn btn-outline-light btn-sm"
                >
                    <i class="bi bi-box-arrow-right"></i>
                    Déconnexion
                </a>

            </div>

        </div>

    </div>

</nav>


<!-- =====================================================
     CONTENU
===================================================== -->

<div class="container-fluid py-4">

    <!-- =================================================
         EN-TÊTE
    ================================================== -->

    <div class="page-header">

        <div
            class="d-flex justify-content-between align-items-center flex-wrap gap-3"
        >

            <div>

                <h2 class="fw-bold mb-1">

                    <i class="bi bi-bar-chart-line text-primary"></i>

                    Rapports financiers

                </h2>

                <p class="text-muted mb-0">

                    Année scolaire :

                    <strong>
                        <?= htmlspecialchars(
                            $anneeSelectionnee["libelle"]
                        ) ?>
                    </strong>

                </p>

            </div>


            <!-- =================================================
                 BOUTONS EXPORT
            ================================================== -->

            <div class="d-flex gap-2 flex-wrap no-print">

                <a
                    href="export_pdf.php?<?= $queryExport ?>"
                    class="btn btn-danger"
                    target="_blank"
                >

                    <i class="bi bi-file-earmark-pdf"></i>

                    Exporter PDF

                </a>


                <button
                    type="button"
                    onclick="window.print()"
                    class="btn btn-dark"
                >

                    <i class="bi bi-printer"></i>

                    Imprimer

                </button>

            </div>

        </div>

    </div>


    <!-- =================================================
         FILTRES
    ================================================== -->

    <div class="card report-card mb-4 filter-section">

        <div class="card-body">

            <div class="filter-title mb-3">

                <i class="bi bi-funnel text-primary"></i>

                Filtres du rapport

            </div>


            <form
                method="GET"
                action="rapports.php"
            >

                <div class="row g-3">


                    <!-- ANNÉE SCOLAIRE -->

                    <div class="col-md-4">

                        <label class="form-label fw-semibold">

                            Année scolaire

                        </label>

                        <select
                            name="annee_id"
                            class="form-select"
                            onchange="this.form.submit()"
                        >

                            <?php foreach ($annees as $annee): ?>

                                <option
                                    value="<?= (int) $annee["id"] ?>"
                                    <?= (
                                        (int) $annee["id"]
                                        === $annee_id
                                    )
                                        ? "selected"
                                        : ""
                                    ?>
                                >

                                    <?= htmlspecialchars(
                                        $annee["libelle"]
                                    ) ?>

                                    <?php if (
                                        $annee["statut"]
                                        === "active"
                                    ): ?>

                                        — Active

                                    <?php endif; ?>

                                </option>

                            <?php endforeach; ?>

                        </select>

                    </div>


                    <!-- DATE DÉBUT -->

                    <div class="col-md-4">

                        <label class="form-label fw-semibold">

                            Date début

                        </label>

                        <input
                            type="date"
                            name="date_debut"
                            class="form-control"
                            value="<?= htmlspecialchars(
                                $date_debut
                            ) ?>"
                            min="<?= htmlspecialchars(
                                $dateDebutAnnee
                            ) ?>"
                            max="<?= htmlspecialchars(
                                $dateFinAnnee
                            ) ?>"
                        >

                    </div>


                    <!-- DATE FIN -->

                    <div class="col-md-4">

                        <label class="form-label fw-semibold">

                            Date fin

                        </label>

                        <input
                            type="date"
                            name="date_fin"
                            class="form-control"
                            value="<?= htmlspecialchars(
                                $date_fin
                            ) ?>"
                            min="<?= htmlspecialchars(
                                $dateDebutAnnee
                            ) ?>"
                            max="<?= htmlspecialchars(
                                $dateFinAnnee
                            ) ?>"
                        >

                    </div>


                    <!-- MOIS -->

                    <div class="col-md-3">

                        <label class="form-label fw-semibold">

                            Mois

                        </label>

                        <select
                            name="mois"
                            class="form-select"
                        >

                            <option value="">
                                Tous les mois
                            </option>

                            <?php foreach (
                                $moisScolaires
                                as $nomMois
                            ): ?>

                                <option
                                    value="<?= htmlspecialchars(
                                        $nomMois
                                    ) ?>"
                                    <?= $mois === $nomMois
                                        ? "selected"
                                        : ""
                                    ?>
                                >

                                    <?= htmlspecialchars(
                                        $nomMois
                                    ) ?>

                                </option>

                            <?php endforeach; ?>

                        </select>

                    </div>


                    <!-- MODE -->

                    <div class="col-md-3">

                        <label class="form-label fw-semibold">

                            Mode de paiement

                        </label>

                        <select
                            name="mode_paiement"
                            class="form-select"
                        >

                            <option value="">
                                Tous les modes
                            </option>

                            <?php foreach (
                                $modesPaiement
                                as $mode
                            ): ?>

                                <option
                                    value="<?= htmlspecialchars(
                                        $mode
                                    ) ?>"
                                    <?= $mode_paiement === $mode
                                        ? "selected"
                                        : ""
                                    ?>
                                >

                                    <?= htmlspecialchars(
                                        $mode
                                    ) ?>

                                </option>

                            <?php endforeach; ?>

                        </select>

                    </div>


                    <!-- CATÉGORIE -->

                    <div class="col-md-3">

                        <label class="form-label fw-semibold">

                            Catégorie de dépense

                        </label>

                        <select
                            name="categorie"
                            class="form-select"
                        >

                            <option value="">
                                Toutes les catégories
                            </option>

                            <?php foreach (
                                $categories
                                as $cat
                            ): ?>

                                <option
                                    value="<?= (int) $cat["id"] ?>"
                                    <?= (
                                        (string) $categorie
                                        === (string) $cat["id"]
                                    )
                                        ? "selected"
                                        : ""
                                    ?>
                                >

                                    <?= htmlspecialchars(
                                        $cat["nom"]
                                    ) ?>

                                </option>

                            <?php endforeach; ?>

                        </select>

                    </div>


                    <!-- RECHERCHE -->

                    <div class="col-md-3">

                        <label class="form-label fw-semibold">

                            Recherche

                        </label>

                        <input
                            type="text"
                            name="recherche"
                            class="form-control"
                            placeholder="Élève, reçu, référence..."
                            value="<?= htmlspecialchars(
                                $recherche
                            ) ?>"
                        >

                    </div>


                    <!-- BOUTONS -->

                    <div
                        class="col-12 d-flex gap-2 flex-wrap"
                    >

                        <button
                            type="submit"
                            class="btn btn-primary"
                        >

                            <i class="bi bi-search"></i>

                            Appliquer les filtres

                        </button>


                        <a
                            href="rapports.php?annee_id=<?= $annee_id ?>"
                            class="btn btn-outline-secondary"
                        >

                            <i class="bi bi-arrow-clockwise"></i>

                            Réinitialiser

                        </a>

                    </div>

                </div>

            </form>

        </div>

    </div>


    <!-- =================================================
         STATISTIQUES
    ================================================== -->

    <div class="row g-4 mb-4">


        <!-- PAIEMENTS -->

        <div class="col-xl-3 col-md-6">

            <div class="card stat-card">

                <div class="card-body">

                    <div
                        class="d-flex justify-content-between align-items-center"
                    >

                        <div>

                            <div class="text-muted small">
                                Total paiements
                            </div>

                            <h4 class="fw-bold mb-0">

                                <?= number_format(
                                    $totalPaiements,
                                    0,
                                    ",",
                                    " "
                                ) ?>

                                FCFA

                            </h4>

                        </div>

                        <div class="stat-icon bg-success-subtle text-success">

                            <i class="bi bi-cash-stack"></i>

                        </div>

                    </div>

                </div>

            </div>

        </div>


        <!-- DÉPENSES -->

        <div class="col-xl-3 col-md-6">

            <div class="card stat-card">

                <div class="card-body">

                    <div
                        class="d-flex justify-content-between align-items-center"
                    >

                        <div>

                            <div class="text-muted small">
                                Total dépenses
                            </div>

                            <h4 class="fw-bold mb-0">

                                <?= number_format(
                                    $totalDepenses,
                                    0,
                                    ",",
                                    " "
                                ) ?>

                                FCFA

                            </h4>

                        </div>

                        <div class="stat-icon bg-danger-subtle text-danger">

                            <i class="bi bi-wallet2"></i>

                        </div>

                    </div>

                </div>

            </div>

        </div>


        <!-- SOLDE -->

        <div class="col-xl-3 col-md-6">

            <div class="card stat-card">

                <div class="card-body">

                    <div
                        class="d-flex justify-content-between align-items-center"
                    >

                        <div>

                            <div class="text-muted small">
                                Solde
                            </div>

                            <h4
                                class="fw-bold mb-0
                                <?= $solde >= 0
                                    ? "text-success"
                                    : "text-danger"
                                ?>"
                            >

                                <?= number_format(
                                    $solde,
                                    0,
                                    ",",
                                    " "
                                ) ?>

                                FCFA

                            </h4>

                        </div>

                        <div
                            class="stat-icon
                            <?= $solde >= 0
                                ? "bg-success-subtle text-success"
                                : "bg-danger-subtle text-danger"
                            ?>"
                        >

                            <i class="bi bi-bank"></i>

                        </div>

                    </div>

                </div>

            </div>

        </div>


        <!-- OPÉRATIONS -->

        <div class="col-xl-3 col-md-6">

            <div class="card stat-card">

                <div class="card-body">

                    <div
                        class="d-flex justify-content-between align-items-center"
                    >

                        <div>

                            <div class="text-muted small">
                                Opérations
                            </div>

                            <h4 class="fw-bold mb-0">

                                <?= number_format(
                                    $nombreOperations,
                                    0,
                                    ",",
                                    " "
                                ) ?>

                            </h4>

                        </div>

                        <div class="stat-icon bg-primary-subtle text-primary">

                            <i class="bi bi-list-check"></i>

                        </div>

                    </div>

                </div>

            </div>

        </div>

    </div>


    <!-- =================================================
         SYNTHÈSE MENSUELLE
    ================================================== -->

    <div class="card report-card mb-4">

        <div class="card-header bg-white py-3">

            <h5 class="mb-0 fw-bold">

                <i class="bi bi-calendar3 text-primary"></i>

                Synthèse mensuelle

            </h5>

        </div>

        <div class="card-body">

            <div class="table-responsive">

                <table class="table table-hover align-middle">

                    <thead class="table-light">

                        <tr>

                            <th>Mois</th>

                            <th class="text-end">
                                Paiements
                            </th>

                            <th class="text-end">
                                Dépenses
                            </th>

                            <th class="text-end">
                                Solde
                            </th>

                        </tr>

                    </thead>

                    <tbody>

                        <?php foreach (
                            $syntheseMensuelle
                            as $nomMois => $valeurs
                        ): ?>

                            <?php

                            $soldeMois =
                                $valeurs["paiements"]
                                - $valeurs["depenses"];

                            ?>

                            <tr>

                                <td class="fw-semibold">

                                    <?= htmlspecialchars(
                                        $nomMois
                                    ) ?>

                                </td>

                                <td class="text-end text-success">

                                    <?= number_format(
                                        $valeurs["paiements"],
                                        0,
                                        ",",
                                        " "
                                    ) ?>

                                    FCFA

                                </td>

                                <td class="text-end text-danger">

                                    <?= number_format(
                                        $valeurs["depenses"],
                                        0,
                                        ",",
                                        " "
                                    ) ?>

                                    FCFA

                                </td>

                                <td
                                    class="text-end fw-bold
                                    <?= $soldeMois >= 0
                                        ? "text-success"
                                        : "text-danger"
                                    ?>"
                                >

                                    <?= number_format(
                                        $soldeMois,
                                        0,
                                        ",",
                                        " "
                                    ) ?>

                                    FCFA

                                </td>

                            </tr>

                        <?php endforeach; ?>

                    </tbody>

                    <tfoot class="table-light">

                        <tr>

                            <th>Total</th>

                            <th class="text-end text-success">

                                <?= number_format(
                                    $totalPaiements,
                                    0,
                                    ",",
                                    " "
                                ) ?>

                                FCFA

                            </th>

                            <th class="text-end text-danger">

                                <?= number_format(
                                    $totalDepenses,
                                    0,
                                    ",",
                                    " "
                                ) ?>

                                FCFA

                            </th>

                            <th
                                class="text-end
                                <?= $solde >= 0
                                    ? "text-success"
                                    : "text-danger"
                                ?>"
                            >

                                <?= number_format(
                                    $solde,
                                    0,
                                    ",",
                                    " "
                                ) ?>

                                FCFA

                            </th>

                        </tr>

                    </tfoot>

                </table>

            </div>

        </div>

    </div>


    <!-- =================================================
         DÉPENSES PAR CATÉGORIE
    ================================================== -->

    <div class="card report-card mb-4">

        <div class="card-header bg-white py-3">

            <h5 class="mb-0 fw-bold">

                <i class="bi bi-pie-chart text-danger"></i>

                Dépenses par catégorie

            </h5>

        </div>

        <div class="card-body">

            <?php if (empty($depensesParCategorie)): ?>

                <div class="alert alert-info mb-0">

                    <i class="bi bi-info-circle"></i>

                    Aucune dépense trouvée pour les critères sélectionnés.

                </div>

            <?php else: ?>

                <div class="table-responsive">

                    <table class="table table-hover">

                        <thead class="table-light">

                            <tr>

                                <th>Catégorie</th>

                                <th>Nombre</th>

                                <th class="text-end">
                                    Montant total
                                </th>

                            </tr>

                        </thead>

                        <tbody>

                            <?php foreach (
                                $depensesParCategorie
                                as $ligne
                            ): ?>

                                <tr>

                                    <td>

                                        <?= htmlspecialchars(
                                            $ligne["categorie"]
                                        ) ?>

                                    </td>

                                    <td>

                                        <?= (int) $ligne["nombre"] ?>

                                    </td>

                                    <td class="text-end fw-semibold">

                                        <?= number_format(
                                            $ligne["total"],
                                            0,
                                            ",",
                                            " "
                                        ) ?>

                                        FCFA

                                    </td>

                                </tr>

                            <?php endforeach; ?>

                        </tbody>

                    </table>

                </div>

            <?php endif; ?>

        </div>

    </div>


    <!-- =================================================
         LISTE DES PAIEMENTS
    ================================================== -->

    <div class="card report-card mb-4">

        <div class="card-header bg-white py-3">

            <div
                class="d-flex justify-content-between align-items-center"
            >

                <h5 class="mb-0 fw-bold">

                    <i class="bi bi-credit-card text-success"></i>

                    Détail des paiements

                </h5>

                <span class="badge bg-success">

                    <?= $nombrePaiements ?>

                    paiement(s)

                </span>

            </div>

        </div>

        <div class="card-body">

            <?php if (empty($paiements)): ?>

                <div class="alert alert-info mb-0">

                    <i class="bi bi-info-circle"></i>

                    Aucun paiement trouvé pour les critères sélectionnés.

                </div>

            <?php else: ?>

                <div class="table-responsive">

                    <table class="table table-hover align-middle">

                        <thead class="table-light">

                            <tr>

                                <th>N° reçu</th>

                                <th>Élève</th>

                                <th>Classe</th>

                                <th>Mois</th>

                                <th>Date</th>

                                <th>Mode</th>

                                <th class="text-end">
                                    Montant
                                </th>

                                <th class="no-print">
                                    Action
                                </th>

                            </tr>

                        </thead>

                        <tbody>

                            <?php foreach (
                                $paiements
                                as $paiement
                            ): ?>

                                <tr>

                                    <td>

                                        <span class="fw-semibold">

                                            <?= htmlspecialchars(
                                                $paiement[
                                                    "numero_recu"
                                                ]
                                            ) ?>

                                        </span>

                                    </td>

                                    <td>

                                        <div class="fw-semibold">

                                            <?= htmlspecialchars(
                                                $paiement["prenom"]
                                                . " "
                                                . $paiement["nom"]
                                            ) ?>

                                        </div>

                                        <small class="text-muted">

                                            <?= htmlspecialchars(
                                                $paiement["matricule"]
                                            ) ?>

                                        </small>

                                    </td>

                                    <td>

                                        <?= htmlspecialchars(
                                            $paiement["classe"]
                                        ) ?>

                                    </td>

                                    <td>

                                        <span class="badge bg-primary">

                                            <?= htmlspecialchars(
                                                $paiement["mois"]
                                            ) ?>

                                        </span>

                                    </td>

                                    <td>

                                        <?= date(
                                            "d/m/Y",
                                            strtotime(
                                                $paiement[
                                                    "date_paiement"
                                                ]
                                            )
                                        ) ?>

                                    </td>

                                    <td>

                                        <?= htmlspecialchars(
                                            $paiement[
                                                "mode_paiement"
                                            ]
                                        ) ?>

                                    </td>

                                    <td
                                        class="text-end fw-bold text-success"
                                    >

                                        <?= number_format(
                                            $paiement["montant"],
                                            0,
                                            ",",
                                            " "
                                        ) ?>

                                        FCFA

                                    </td>

                                    <td class="no-print">

                                        <a
                                            href="../paiements/recu.php?id=<?= (int) $paiement["id"] ?>"
                                            target="_blank"
                                            class="btn btn-sm btn-outline-primary"
                                            title="Voir le reçu"
                                        >

                                            <i class="bi bi-receipt"></i>

                                        </a>

                                    </td>

                                </tr>

                            <?php endforeach; ?>

                        </tbody>

                        <tfoot class="table-light">

                            <tr>

                                <th colspan="6">
                                    Total
                                </th>

                                <th
                                    class="text-end text-success"
                                >

                                    <?= number_format(
                                        $totalPaiements,
                                        0,
                                        ",",
                                        " "
                                    ) ?>

                                    FCFA

                                </th>

                                <th class="no-print"></th>

                            </tr>

                        </tfoot>

                    </table>

                </div>

            <?php endif; ?>

        </div>

    </div>


    <!-- =================================================
         LISTE DES DÉPENSES
    ================================================== -->

    <div class="card report-card mb-4">

        <div class="card-header bg-white py-3">

            <div
                class="d-flex justify-content-between align-items-center"
            >

                <h5 class="mb-0 fw-bold">

                    <i class="bi bi-wallet2 text-danger"></i>

                    Détail des dépenses

                </h5>

                <span class="badge bg-danger">

                    <?= $nombreDepenses ?>

                    dépense(s)

                </span>

            </div>

        </div>

        <div class="card-body">

            <?php if (empty($depenses)): ?>

                <div class="alert alert-info mb-0">

                    <i class="bi bi-info-circle"></i>

                    Aucune dépense trouvée pour les critères sélectionnés.

                </div>

            <?php else: ?>

                <div class="table-responsive">

                    <table class="table table-hover align-middle">

                        <thead class="table-light">

                            <tr>

                                <th>Référence</th>

                                <th>Catégorie</th>

                                <th>Libellé</th>

                                <th>Date</th>

                                <th>Bénéficiaire</th>

                                <th>Mode</th>

                                <th class="text-end">
                                    Montant
                                </th>

                            </tr>

                        </thead>

                        <tbody>

                            <?php foreach (
                                $depenses
                                as $depense
                            ): ?>

                                <tr>

                                    <td>

                                        <span class="fw-semibold">

                                            <?= htmlspecialchars(
                                                $depense[
                                                    "reference"
                                                ]
                                            ) ?>

                                        </span>

                                    </td>

                                    <td>

                                        <span class="badge bg-secondary">

                                            <?= htmlspecialchars(
                                                $depense[
                                                    "categorie"
                                                ]
                                            ) ?>

                                        </span>

                                    </td>

                                    <td>

                                        <?= htmlspecialchars(
                                            $depense["libelle"]
                                        ) ?>

                                    </td>

                                    <td>

                                        <?= date(
                                            "d/m/Y",
                                            strtotime(
                                                $depense[
                                                    "date_depense"
                                                ]
                                            )
                                        ) ?>

                                    </td>

                                    <td>

                                        <?= htmlspecialchars(
                                            $depense[
                                                "beneficiaire"
                                            ] ?? ""
                                        ) ?>

                                    </td>

                                    <td>

                                        <?= htmlspecialchars(
                                            $depense[
                                                "mode_paiement"
                                            ]
                                        ) ?>

                                    </td>

                                    <td
                                        class="text-end fw-bold text-danger"
                                    >

                                        <?= number_format(
                                            $depense["montant"],
                                            0,
                                            ",",
                                            " "
                                        ) ?>

                                        FCFA

                                    </td>

                                </tr>

                            <?php endforeach; ?>

                        </tbody>

                        <tfoot class="table-light">

                            <tr>

                                <th colspan="6">
                                    Total
                                </th>

                                <th class="text-end text-danger">

                                    <?= number_format(
                                        $totalDepenses,
                                        0,
                                        ",",
                                        " "
                                    ) ?>

                                    FCFA

                                </th>

                            </tr>

                        </tfoot>

                    </table>

                </div>

            <?php endif; ?>

        </div>

    </div>


    <!-- =================================================
         RÉSUMÉ FINAL
    ================================================== -->

    <div class="card report-card mb-4">

        <div class="card-body">

            <div class="row align-items-center">

                <div class="col-md-8">

                    <h5 class="fw-bold">

                        <i class="bi bi-calculator"></i>

                        Résumé financier

                    </h5>

                    <p class="text-muted mb-0">

                        Résultat pour l'année scolaire
                        <strong>
                            <?= htmlspecialchars(
                                $anneeSelectionnee[
                                    "libelle"
                                ]
                            ) ?>
                        </strong>

                        sur la période du

                        <strong>
                            <?= date(
                                "d/m/Y",
                                strtotime($dateDebut)
                            ) ?>
                        </strong>

                        au

                        <strong>
                            <?= date(
                                "d/m/Y",
                                strtotime($dateFin)
                            ) ?>
                        </strong>.

                    </p>

                </div>

                <div class="col-md-4 text-md-end mt-3 mt-md-0">

                    <div class="text-muted">
                        Solde disponible
                    </div>

                    <div
                        class="display-6 fw-bold
                        <?= $solde >= 0
                            ? "text-success"
                            : "text-danger"
                        ?>"
                    >

                        <?= number_format(
                            $solde,
                            0,
                            ",",
                            " "
                        ) ?>

                        FCFA

                    </div>

                    <span
                        class="badge
                        <?= $solde >= 0
                            ? "bg-success"
                            : "bg-danger"
                        ?>"
                    >

                        <?= $solde >= 0
                            ? "Situation positive"
                            : "Déficit"
                        ?>

                    </span>

                </div>

            </div>

        </div>

    </div>

</div>


<!-- =====================================================
     FOOTER
===================================================== -->

<footer class="text-center py-4 text-muted no-print">

    <small>

        Gestion Paiement École

        &copy;

        <?= date("Y") ?>

        — Tous droits réservés.

    </small>

</footer>


<script
    src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"
></script>

</body>

</html>
