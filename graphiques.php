
<?php

require_once "../includes/auth.php";
require_once "../config/database.php";

exigerRole("administrateur");

/* =========================================================
   1. ANNÉES SCOLAIRES
========================================================= */

$stmtAnnees = $pdo->query("
    SELECT id, libelle, date_debut, date_fin, statut
    FROM annees_scolaires
    ORDER BY date_debut DESC
");

$annees = $stmtAnnees->fetchAll();

/* =========================================================
   2. ANNÉE SCOLAIRE SÉLECTIONNÉE
========================================================= */

$annee_id = isset($_GET["annee_id"]) ? (int) $_GET["annee_id"] : 0;

if ($annee_id <= 0 && !empty($annees)) {
    foreach ($annees as $annee) {
        if ($annee["statut"] === "active") {
            $annee_id = (int) $annee["id"];
            break;
        }
    }

    if ($annee_id <= 0) {
        $annee_id = (int) $annees[0]["id"];
    }
}

/* =========================================================
   3. INFORMATIONS ANNÉE SCOLAIRE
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

$dateDebut = $anneeSelectionnee["date_debut"];
$dateFin   = $anneeSelectionnee["date_fin"];

/* =========================================================
   4. MOIS SCOLAIRES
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
   5. PAIEMENTS PAR MOIS
========================================================= */

$stmtPaiementsMois = $pdo->prepare("
    SELECT 
        p.mois,
        COALESCE(SUM(p.montant), 0) AS total
    FROM paiements p
    INNER JOIN eleves e
        ON e.id = p.eleve_id
    INNER JOIN classes c
        ON c.id = e.classe_id
    WHERE c.annee_scolaire_id = ?
    GROUP BY p.mois
");

$stmtPaiementsMois->execute([$annee_id]);

$paiementsParMois = [];

foreach ($stmtPaiementsMois->fetchAll() as $row) {
    $paiementsParMois[$row["mois"]] = (float) $row["total"];
}

/* =========================================================
   6. DÉPENSES PAR MOIS
========================================================= */

$stmtDepensesMois = $pdo->prepare("
    SELECT
        MONTH(date_depense) AS numero_mois,
        COALESCE(SUM(montant), 0) AS total
    FROM depenses
    WHERE date_depense BETWEEN ? AND ?
    GROUP BY MONTH(date_depense)
");

$stmtDepensesMois->execute([
    $dateDebut,
    $dateFin
]);

$depensesParMoisNumero = [];

foreach ($stmtDepensesMois->fetchAll() as $row) {
    $depensesParMoisNumero[(int) $row["numero_mois"]] =
        (float) $row["total"];
}

/*
    Correspondance année scolaire :

    Octobre  = 10
    Novembre = 11
    Décembre = 12
    Janvier  = 1
    Février  = 2
    Mars     = 3
    Avril    = 4
    Mai      = 5
    Juin     = 6
*/

$correspondanceMois = [
    "Octobre"  => 10,
    "Novembre" => 11,
    "Decembre" => 12,
    "Janvier"  => 1,
    "Fevrier"  => 2,
    "Mars"     => 3,
    "Avril"    => 4,
    "Mai"      => 5,
    "Juin"     => 6
];

$depensesParMois = [];

foreach ($moisScolaires as $mois) {

    $numero = $correspondanceMois[$mois];

    $depensesParMois[$mois] =
        $depensesParMoisNumero[$numero] ?? 0;
}

/* =========================================================
   7. DÉPENSES PAR CATÉGORIE
========================================================= */

$stmtDepensesCategories = $pdo->prepare("
    SELECT
        cd.nom,
        COALESCE(SUM(d.montant), 0) AS total
    FROM depenses d
    INNER JOIN categories_depenses cd
        ON cd.id = d.categorie_id
    WHERE d.date_depense BETWEEN ? AND ?
    GROUP BY cd.id, cd.nom
    ORDER BY total DESC
");

$stmtDepensesCategories->execute([
    $dateDebut,
    $dateFin
]);

$depensesCategories = $stmtDepensesCategories->fetchAll();

/* =========================================================
   8. TOTAL PAIEMENTS
========================================================= */

$stmtTotalPaiements = $pdo->prepare("
    SELECT COALESCE(SUM(p.montant), 0)
    FROM paiements p
    INNER JOIN eleves e
        ON e.id = p.eleve_id
    INNER JOIN classes c
        ON c.id = e.classe_id
    WHERE c.annee_scolaire_id = ?
");

$stmtTotalPaiements->execute([$annee_id]);

$totalPaiements = (float) $stmtTotalPaiements->fetchColumn();

/* =========================================================
   9. TOTAL DÉPENSES
========================================================= */

$stmtTotalDepenses = $pdo->prepare("
    SELECT COALESCE(SUM(montant), 0)
    FROM depenses
    WHERE date_depense BETWEEN ? AND ?
");

$stmtTotalDepenses->execute([
    $dateDebut,
    $dateFin
]);

$totalDepenses = (float) $stmtTotalDepenses->fetchColumn();

/* =========================================================
   10. SOLDE
========================================================= */

$solde = $totalPaiements - $totalDepenses;

/* =========================================================
   11. NOMBRE D'ÉLÈVES
========================================================= */

$stmtEleves = $pdo->prepare("
    SELECT COUNT(*)
    FROM eleves e
    INNER JOIN classes c
        ON c.id = e.classe_id
    WHERE c.annee_scolaire_id = ?
      AND e.statut = 'actif'
");

$stmtEleves->execute([$annee_id]);

$nombreEleves = (int) $stmtEleves->fetchColumn();

/* =========================================================
   12. PRÉPARATION DES DONNÉES CHART.JS
========================================================= */

$labelsJS = json_encode(
    $moisScolaires,
    JSON_UNESCAPED_UNICODE
);

$paiementsJS = [];

$depensesJS = [];

foreach ($moisScolaires as $mois) {

    $paiementsJS[] =
        $paiementsParMois[$mois] ?? 0;

    $depensesJS[] =
        $depensesParMois[$mois] ?? 0;
}

$paiementsJS = json_encode(
    $paiementsJS,
    JSON_UNESCAPED_UNICODE
);

$depensesJS = json_encode(
    $depensesJS,
    JSON_UNESCAPED_UNICODE
);

$categoriesJS = json_encode(
    array_column($depensesCategories, "nom"),
    JSON_UNESCAPED_UNICODE
);

$categoriesMontantsJS = json_encode(
    array_map(
        "floatval",
        array_column($depensesCategories, "total")
    ),
    JSON_UNESCAPED_UNICODE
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

    <title>Graphiques - Gestion Paiement École</title>

    <!-- Bootstrap -->
    <link
        href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css"
        rel="stylesheet"
    >

    <!-- Bootstrap Icons -->
    <link
        rel="stylesheet"
        href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css"
    >

    <!-- Chart.js -->
    <script
        src="https://cdn.jsdelivr.net/npm/chart.js"
    ></script>

    <!-- CSS personnalisé -->
    <link
        rel="stylesheet"
        href="../assets/css/style.css"
    >

    <style>

        body {
            background-color: #f5f7fb;
        }

        .stat-card {
            border: none;
            border-radius: 16px;
            box-shadow: 0 4px 15px rgba(0,0,0,0.06);
            transition: 0.2s;
        }

        .stat-card:hover {
            transform: translateY(-2px);
        }

        .chart-card {
            border: none;
            border-radius: 16px;
            box-shadow: 0 4px 15px rgba(0,0,0,0.06);
        }

        .chart-container {
            position: relative;
            height: 360px;
        }

        .table-card {
            border: none;
            border-radius: 16px;
            box-shadow: 0 4px 15px rgba(0,0,0,0.06);
        }

        @media print {

            .no-print,
            nav,
            .btn,
            form {
                display: none !important;
            }

            body {
                background: white;
            }

            .chart-card,
            .stat-card,
            .table-card {
                box-shadow: none;
                border: 1px solid #ddd;
            }

        }

    </style>

</head>

<body>

<!-- =====================================================
     NAVBAR
===================================================== -->

<nav class="navbar navbar-expand-lg navbar-dark bg-primary shadow-sm no-print">

    <div class="container-fluid">

        <a
            class="navbar-brand fw-bold"
            href="dashboard.php"
        >
            <i class="bi bi-mortarboard-fill"></i>
            Gestion École
        </a>

        <button
            class="navbar-toggler"
            type="button"
            data-bs-toggle="collapse"
            data-bs-target="#navbarNav"
        >
            <span class="navbar-toggler-icon"></span>
        </button>

        <div
            class="collapse navbar-collapse"
            id="navbarNav"
        >

            <ul class="navbar-nav me-auto">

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
                        <i class="bi bi-building"></i>
                        Classes
                    </a>
                </li>

                <li class="nav-item">
                    <a
                        class="nav-link"
                        href="paiements.php"
                    >
                        <i class="bi bi-cash-stack"></i>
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
                        class="nav-link"
                        href="rapports.php"
                    >
                        <i class="bi bi-bar-chart-line"></i>
                        Rapports
                    </a>
                </li>

                <li class="nav-item">
                    <a
                        class="nav-link active"
                        href="graphiques.php"
                    >
                        <i class="bi bi-graph-up"></i>
                        Graphiques
                    </a>
                </li>

            </ul>

            <div class="dropdown">

                <button
                    class="btn btn-light dropdown-toggle"
                    data-bs-toggle="dropdown"
                >
                    <i class="bi bi-person-circle"></i>

                    <?= htmlspecialchars($_SESSION["prenom"] . " " . $_SESSION["nom"]) ?>

                </button>

                <ul class="dropdown-menu dropdown-menu-end">

                    <li>
                        <a
                            class="dropdown-item"
                            href="modifier_mot_de_passe.php"
                        >
                            <i class="bi bi-key"></i>
                            Modifier mon mot de passe
                        </a>
                    </li>

                    <li>
                        <hr class="dropdown-divider">
                    </li>

                    <li>
                        <a
                            class="dropdown-item text-danger"
                            href="../auth/logout.php"
                        >
                            <i class="bi bi-box-arrow-right"></i>
                            Déconnexion
                        </a>
                    </li>

                </ul>

            </div>

        </div>

    </div>

</nav>

<!-- =====================================================
     CONTENU
===================================================== -->

<div class="container-fluid py-4">

    <div class="d-flex justify-content-between align-items-center mb-4">

        <div>

            <h2 class="fw-bold mb-1">
                <i class="bi bi-graph-up"></i>
                Graphiques financiers
            </h2>

            <p class="text-muted mb-0">
                Analyse financière de l'année scolaire
                <strong>
                    <?= htmlspecialchars($anneeSelectionnee["libelle"]) ?>
                </strong>
            </p>

        </div>

        <button
            onclick="window.print()"
            class="btn btn-dark no-print"
        >
            <i class="bi bi-printer"></i>
            Imprimer
        </button>

    </div>

    <!-- =================================================
         FILTRE ANNÉE SCOLAIRE
    ================================================== -->

    <div class="card chart-card mb-4 no-print">

        <div class="card-body">

            <form
                method="GET"
                class="row g-3 align-items-end"
            >

                <div class="col-md-5">

                    <label class="form-label fw-semibold">
                        <i class="bi bi-calendar3"></i>
                        Année scolaire
                    </label>

                    <select
                        name="annee_id"
                        class="form-select"
                        onchange="this.form.submit()"
                    >

                        <?php foreach ($annees as $annee): ?>

                            <option
                                value="<?= $annee["id"] ?>"
                                <?= ((int) $annee["id"] === $annee_id) ? "selected" : "" ?>
                            >
                                <?= htmlspecialchars($annee["libelle"]) ?>

                                <?php if ($annee["statut"] === "active"): ?>
                                    - Active
                                <?php endif; ?>

                            </option>

                        <?php endforeach; ?>

                    </select>

                </div>

                <div class="col-md-4">

                    <div class="alert alert-info mb-0">

                        <i class="bi bi-calendar-range"></i>

                        Période :

                        <strong>
                            <?= date("d/m/Y", strtotime($dateDebut)) ?>
                        </strong>

                        au

                        <strong>
                            <?= date("d/m/Y", strtotime($dateFin)) ?>
                        </strong>

                    </div>

                </div>

                <div class="col-md-3">

                    <div class="alert alert-secondary mb-0">

                        <i class="bi bi-people"></i>

                        Élèves actifs :

                        <strong>
                            <?= number_format($nombreEleves, 0, ",", " ") ?>
                        </strong>

                    </div>

                </div>

            </form>

        </div>

    </div>

    <!-- =================================================
         STATISTIQUES
    ================================================== -->

    <div class="row g-4 mb-4">

        <div class="col-md-4">

            <div class="card stat-card h-100">

                <div class="card-body">

                    <div class="d-flex justify-content-between">

                        <div>

                            <p class="text-muted mb-1">
                                Total paiements
                            </p>

                            <h3 class="fw-bold text-success">

                                <?= number_format(
                                    $totalPaiements,
                                    0,
                                    ",",
                                    " "
                                ) ?>

                                FCFA

                            </h3>

                        </div>

                        <i class="bi bi-cash-stack fs-1 text-success"></i>

                    </div>

                </div>

            </div>

        </div>

        <div class="col-md-4">

            <div class="card stat-card h-100">

                <div class="card-body">

                    <div class="d-flex justify-content-between">

                        <div>

                            <p class="text-muted mb-1">
                                Total dépenses
                            </p>

                            <h3 class="fw-bold text-danger">

                                <?= number_format(
                                    $totalDepenses,
                                    0,
                                    ",",
                                    " "
                                ) ?>

                                FCFA

                            </h3>

                        </div>

                        <i class="bi bi-wallet2 fs-1 text-danger"></i>

                    </div>

                </div>

            </div>

        </div>

        <div class="col-md-4">

            <div class="card stat-card h-100">

                <div class="card-body">

                    <div class="d-flex justify-content-between">

                        <div>

                            <p class="text-muted mb-1">
                                Solde
                            </p>

                            <h3
                                class="fw-bold <?= $solde >= 0 ? "text-primary" : "text-danger" ?>"
                            >

                                <?= number_format(
                                    $solde,
                                    0,
                                    ",",
                                    " "
                                ) ?>

                                FCFA

                            </h3>

                        </div>

                        <i class="bi bi-bank fs-1 text-primary"></i>

                    </div>

                </div>

            </div>

        </div>

    </div>

    <!-- =================================================
         GRAPHIQUES 1 ET 2
    ================================================== -->

    <div class="row g-4 mb-4">

        <div class="col-lg-6">

            <div class="card chart-card h-100">

                <div class="card-header bg-white border-0 pt-4 px-4">

                    <h5 class="fw-bold">
                        <i class="bi bi-graph-up-arrow"></i>
                        Évolution des paiements
                    </h5>

                    <small class="text-muted">
                        <?= htmlspecialchars($anneeSelectionnee["libelle"]) ?>
                    </small>

                </div>

                <div class="card-body">

                    <div class="chart-container">

                        <canvas id="paiementsChart"></canvas>

                    </div>

                </div>

            </div>

        </div>

        <div class="col-lg-6">

            <div class="card chart-card h-100">

                <div class="card-header bg-white border-0 pt-4 px-4">

                    <h5 class="fw-bold">
                        <i class="bi bi-bar-chart-fill"></i>
                        Paiements / Dépenses
                    </h5>

                    <small class="text-muted">
                        Comparaison mensuelle
                    </small>

                </div>

                <div class="card-body">

                    <div class="chart-container">

                        <canvas id="comparaisonChart"></canvas>

                    </div>

                </div>

            </div>

        </div>

    </div>

    <!-- =================================================
         GRAPHIQUE CATÉGORIES
    ================================================== -->

    <div class="row g-4 mb-4">

        <div class="col-lg-5">

            <div class="card chart-card h-100">

                <div class="card-header bg-white border-0 pt-4 px-4">

                    <h5 class="fw-bold">
                        <i class="bi bi-pie-chart-fill"></i>
                        Dépenses par catégorie
                    </h5>

                </div>

                <div class="card-body">

                    <div class="chart-container">

                        <canvas id="categoriesChart"></canvas>

                    </div>

                </div>

            </div>

        </div>

        <div class="col-lg-7">

            <div class="card table-card h-100">

                <div class="card-header bg-white border-0 pt-4 px-4">

                    <h5 class="fw-bold">
                        <i class="bi bi-table"></i>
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

                                <?php foreach ($moisScolaires as $mois): ?>

                                    <?php

                                    $paiement =
                                        $paiementsParMois[$mois] ?? 0;

                                    $depense =
                                        $depensesParMois[$mois] ?? 0;

                                    $soldeMois =
                                        $paiement - $depense;

                                    ?>

                                    <tr>

                                        <td class="fw-semibold">

                                            <?= htmlspecialchars($mois) ?>

                                        </td>

                                        <td class="text-end text-success">

                                            <?= number_format(
                                                $paiement,
                                                0,
                                                ",",
                                                " "
                                            ) ?>

                                            FCFA

                                        </td>

                                        <td class="text-end text-danger">

                                            <?= number_format(
                                                $depense,
                                                0,
                                                ",",
                                                " "
                                            ) ?>

                                            FCFA

                                        </td>

                                        <td
                                            class="text-end fw-bold <?= $soldeMois >= 0 ? "text-primary" : "text-danger" ?>"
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

                                <tr class="fw-bold">

                                    <td>
                                        TOTAL
                                    </td>

                                    <td class="text-end text-success">

                                        <?= number_format(
                                            $totalPaiements,
                                            0,
                                            ",",
                                            " "
                                        ) ?>

                                        FCFA

                                    </td>

                                    <td class="text-end text-danger">

                                        <?= number_format(
                                            $totalDepenses,
                                            0,
                                            ",",
                                            " "
                                        ) ?>

                                        FCFA

                                    </td>

                                    <td class="text-end text-primary">

                                        <?= number_format(
                                            $solde,
                                            0,
                                            ",",
                                            " "
                                        ) ?>

                                        FCFA

                                    </td>

                                </tr>

                            </tfoot>

                        </table>

                    </div>

                </div>

            </div>

        </div>

    </div>

</div>

<!-- Bootstrap JS -->
<script
    src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"
></script>

<script>

    /* =====================================================
       DONNÉES PHP → JAVASCRIPT
    ===================================================== */

    const labels = <?= $labelsJS ?>;

    const paiements = <?= $paiementsJS ?>;

    const depenses = <?= $depensesJS ?>;

    const categories = <?= $categoriesJS ?>;

    const categoriesMontants = <?= $categoriesMontantsJS ?>;

    /* =====================================================
       FORMAT FCFA
    ===================================================== */

    function formatFCFA(value) {

        return new Intl.NumberFormat(
            "fr-FR"
        ).format(value) + " FCFA";

    }

    /* =====================================================
       GRAPHIQUE PAIEMENTS
    ===================================================== */

    new Chart(
        document.getElementById("paiementsChart"),
        {
            type: "line",

            data: {

                labels: labels,

                datasets: [

                    {
                        label: "Paiements",

                        data: paiements,

                        tension: 0.3,

                        fill: true
                    }

                ]

            },

            options: {

                responsive: true,

                maintainAspectRatio: false,

                plugins: {

                    legend: {
                        display: true
                    },

                    tooltip: {

                        callbacks: {

                            label: function(context) {

                                return formatFCFA(
                                    context.raw
                                );

                            }

                        }

                    }

                },

                scales: {

                    y: {

                        beginAtZero: true,

                        ticks: {

                            callback: function(value) {

                                return new Intl.NumberFormat(
                                    "fr-FR"
                                ).format(value);

                            }

                        }

                    }

                }

            }

        }
    );

    /* =====================================================
       GRAPHIQUE COMPARAISON
    ===================================================== */

    new Chart(
        document.getElementById("comparaisonChart"),
        {
            type: "bar",

            data: {

                labels: labels,

                datasets: [

                    {
                        label: "Paiements",

                        data: paiements
                    },

                    {
                        label: "Dépenses",

                        data: depenses
                    }

                ]

            },

            options: {

                responsive: true,

                maintainAspectRatio: false,

                plugins: {

                    tooltip: {

                        callbacks: {

                            label: function(context) {

                                return context.dataset.label
                                    + " : "
                                    + formatFCFA(
                                        context.raw
                                    );

                            }

                        }

                    }

                },

                scales: {

                    y: {

                        beginAtZero: true

                    }

                }

            }

        }
    );

    /* =====================================================
       GRAPHIQUE DÉPENSES PAR CATÉGORIE
    ===================================================== */

    new Chart(
        document.getElementById("categoriesChart"),
        {
            type: "doughnut",

            data: {

                labels: categories,

                datasets: [

                    {
                        data: categoriesMontants
                    }

                ]

            },

            options: {

                responsive: true,

                maintainAspectRatio: false,

                plugins: {

                    legend: {

                        position: "bottom"

                    },

                    tooltip: {

                        callbacks: {

                            label: function(context) {

                                return context.label
                                    + " : "
                                    + formatFCFA(
                                        context.raw
                                    );

                            }

                        }

                    }

                }

            }

        }
    );

</script>

</body>

</html>
