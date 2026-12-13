
<?php
require_once "../includes/auth.php";
require_once "../config/database.php";

/* =========================================================
   1. VERIFICATION DES DROITS
========================================================= */

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

if (function_exists("exigerConnexion")) {
    exigerConnexion();
} elseif (empty($_SESSION["utilisateur_id"])) {
    header("Location: ../auth/login.php");
    exit;
}

$rolesAutorises = ["administrateur", "comptable"];

if (
    !isset($_SESSION["role"]) ||
    !in_array($_SESSION["role"], $rolesAutorises, true)
) {
    http_response_code(403);
    exit("Accès refusé.");
}

/* =========================================================
   2. FONCTIONS
========================================================= */

if (!function_exists("h")) {
    function h($valeur)
    {
        return htmlspecialchars((string) $valeur, ENT_QUOTES, "UTF-8");
    }
}

if (!function_exists("montantFCFA")) {
    function montantFCFA($montant)
    {
        return number_format((float) $montant, 0, ",", " ") . " FCFA";
    }
}

/* =========================================================
   3. RECUPERATION DE L'ANNEE SCOLAIRE ACTIVE
========================================================= */

$stmtAnnee = $pdo->query("
    SELECT id, libelle
    FROM annees_scolaires
    WHERE statut = 'active'
    ORDER BY id DESC
    LIMIT 1
");

$anneeActive = $stmtAnnee->fetch(PDO::FETCH_ASSOC);

if (!$anneeActive) {
    exit("
        <div style='font-family:Arial;padding:30px'>
            <h3>Aucune année scolaire active</h3>
            <p>Veuillez activer une année scolaire avant de consulter les soldes.</p>
            <a href='dashboard.php'>Retour au tableau de bord</a>
        </div>
    ");
}

$anneeId = (int) $anneeActive["id"];

/* =========================================================
   4. FILTRES
========================================================= */

$recherche = trim($_GET["recherche"] ?? "");
$classeFiltre = trim($_GET["classe"] ?? "");
$situation = $_GET["situation"] ?? "";

if (!in_array($situation, ["solde", "partiel", "impaye", ""], true)) {
    $situation = "";
}

if (
    $classeFiltre !== "" &&
    (!ctype_digit($classeFiltre) || (int) $classeFiltre < 1)
) {
    $classeFiltre = "";
}

/* =========================================================
   5. LISTE DES CLASSES DE L'ANNEE ACTIVE
========================================================= */

$stmtClasses = $pdo->prepare("
    SELECT id, nom
    FROM classes
    WHERE annee_scolaire_id = ?
    ORDER BY nom ASC
");

$stmtClasses->execute([$anneeId]);
$classes = $stmtClasses->fetchAll(PDO::FETCH_ASSOC);

/* =========================================================
   6. REQUETE DE BASE

   LEFT JOIN permet d'afficher aussi les élèves
   qui n'ont effectué aucun versement.
========================================================= */

$sqlBase = "
    FROM eleves e

    INNER JOIN classes c
        ON e.classe_id = c.id

    LEFT JOIN (
        SELECT
            eleve_id,
            annee_scolaire_id,
            SUM(montant) AS total_paye,
            COUNT(*) AS nombre_versements
        FROM paiements
        WHERE annee_scolaire_id = ?
        GROUP BY eleve_id, annee_scolaire_id
    ) p
        ON p.eleve_id = e.id
        AND p.annee_scolaire_id = c.annee_scolaire_id

    WHERE c.annee_scolaire_id = ?
      AND e.statut = 'actif'
";

$paramsBase = [$anneeId, $anneeId];

/* =========================================================
   7. APPLICATION DES FILTRES
========================================================= */

$whereSupplementaire = "";
$paramsFiltre = [];

if ($recherche !== "") {
    $whereSupplementaire .= "
        AND (
            e.matricule LIKE ?
            OR e.nom LIKE ?
            OR e.prenom LIKE ?
        )
    ";

    $motif = "%" . $recherche . "%";

    $paramsFiltre[] = $motif;
    $paramsFiltre[] = $motif;
    $paramsFiltre[] = $motif;
}

if ($classeFiltre !== "") {
    $whereSupplementaire .= " AND e.classe_id = ?";
    $paramsFiltre[] = (int) $classeFiltre;
}

/* Situation financière */

if ($situation === "solde") {
    $whereSupplementaire .= "
        AND COALESCE(p.total_paye, 0) >= COALESCE(c.frais_scolarite, 0)
    ";
}

if ($situation === "partiel") {
    $whereSupplementaire .= "
        AND COALESCE(p.total_paye, 0) > 0
        AND COALESCE(p.total_paye, 0) < COALESCE(c.frais_scolarite, 0)
    ";
}

if ($situation === "impaye") {
    $whereSupplementaire .= "
        AND COALESCE(p.total_paye, 0) = 0
        AND COALESCE(c.frais_scolarite, 0) > 0
    ";
}

/* =========================================================
   8. STATISTIQUES GENERALES

   Les statistiques concernent tous les élèves actifs
   de l'année scolaire sélectionnée, sans les filtres.
========================================================= */

$sqlStats = "
    SELECT
        COUNT(*) AS nombre_eleves,

        SUM(
            CASE
                WHEN COALESCE(p.total_paye, 0) >= COALESCE(c.frais_scolarite, 0)
                THEN 1 ELSE 0
            END
        ) AS eleves_soldes,

        SUM(
            CASE
                WHEN COALESCE(p.total_paye, 0) > 0
                 AND COALESCE(p.total_paye, 0) < COALESCE(c.frais_scolarite, 0)
                THEN 1 ELSE 0
            END
        ) AS eleves_partiels,

        SUM(
            CASE
                WHEN COALESCE(p.total_paye, 0) = 0
                 AND COALESCE(c.frais_scolarite, 0) > 0
                THEN 1 ELSE 0
            END
        ) AS eleves_impayes,

        COALESCE(SUM(c.frais_scolarite), 0) AS total_frais,

        COALESCE(SUM(p.total_paye), 0) AS total_encaisse,

        COALESCE(
            SUM(
                GREATEST(
                    c.frais_scolarite - COALESCE(p.total_paye, 0),
                    0
                )
            ),
            0
        ) AS total_restant

    $sqlBase
";

$stmtStats = $pdo->prepare($sqlStats);
$stmtStats->execute($paramsBase);

$stats = $stmtStats->fetch(PDO::FETCH_ASSOC);

/* =========================================================
   9. NOMBRE D'ELEVES SELON LES FILTRES
========================================================= */

$sqlCount = "
    SELECT COUNT(*)
    $sqlBase
    $whereSupplementaire
";

$stmtCount = $pdo->prepare($sqlCount);
$stmtCount->execute(array_merge($paramsBase, $paramsFiltre));

$totalEleves = (int) $stmtCount->fetchColumn();

/* =========================================================
   10. PAGINATION
========================================================= */

$parPage = 15;

$page = filter_input(INPUT_GET, "page", FILTER_VALIDATE_INT);

if (!$page || $page < 1) {
    $page = 1;
}

$totalPages = max(1, (int) ceil($totalEleves / $parPage));

if ($page > $totalPages) {
    $page = $totalPages;
}

$offset = ($page - 1) * $parPage;

/* =========================================================
   11. LISTE DES ELEVES ET LEURS SOLDES
========================================================= */

$sqlEleves = "
    SELECT
        e.id,
        e.matricule,
        e.nom,
        e.prenom,

        c.nom AS nom_classe,
        c.niveau,
        c.frais_scolarite,

        COALESCE(p.total_paye, 0) AS total_paye,
        COALESCE(p.nombre_versements, 0) AS nombre_versements,

        GREATEST(
            COALESCE(c.frais_scolarite, 0) -
            COALESCE(p.total_paye, 0),
            0
        ) AS reste_a_payer

    $sqlBase
    $whereSupplementaire

    ORDER BY e.nom ASC, e.prenom ASC

    LIMIT $parPage OFFSET $offset
";

$stmtEleves = $pdo->prepare($sqlEleves);
$stmtEleves->execute(array_merge($paramsBase, $paramsFiltre));

$eleves = $stmtEleves->fetchAll(PDO::FETCH_ASSOC);

/* =========================================================
   12. PAGINATION
========================================================= */

function urlPagination($page)
{
    $params = $_GET;
    $params["page"] = $page;

    return "?" . http_build_query($params);
}

?>

<!DOCTYPE html>
<html lang="fr">

<head>

    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>Situation financière des élèves</title>

    <link
        href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css"
        rel="stylesheet"
    >

    <link
        rel="stylesheet"
        href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css"
    >

    <style>

        body {
            background: #f4f6f9;
        }

        .navbar-brand {
            font-weight: 700;
        }

        .page-title {
            font-weight: 700;
        }

        .stat-card,
        .main-card,
        .filter-card {
            border: none;
            border-radius: 15px;
            box-shadow: 0 4px 15px rgba(0,0,0,.06);
        }

        .stat-icon {
            width: 52px;
            height: 52px;
            border-radius: 12px;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 23px;
        }

        .stat-value {
            font-size: 20px;
            font-weight: 700;
        }

        .table th {
            font-size: 13px;
            white-space: nowrap;
        }

        .table td {
            vertical-align: middle;
        }

        .student-name {
            font-weight: 600;
        }

        .student-matricule {
            font-size: 12px;
            color: #6c757d;
        }

        .money {
            font-weight: 700;
            white-space: nowrap;
        }

        .reste {
            color: #dc3545;
            font-weight: 700;
            white-space: nowrap;
        }

        .solde {
            color: #198754;
            font-weight: 700;
            white-space: nowrap;
        }

        .empty-state {
            padding: 60px 20px;
            text-align: center;
            color: #6c757d;
        }

        .empty-state i {
            font-size: 55px;
        }

        .pagination .page-link {
            border-radius: 8px;
            margin: 0 2px;
        }

    </style>

</head>

<body>

<!-- NAVBAR -->

<nav class="navbar navbar-expand-lg navbar-dark bg-dark shadow-sm">

    <div class="container-fluid px-4">

        <a class="navbar-brand" href="dashboard.php">
            <i class="bi bi-mortarboard-fill"></i>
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

        <div class="collapse navbar-collapse" id="navbarMenu">

            <ul class="navbar-nav me-auto">

                <li class="nav-item">
                    <a class="nav-link" href="dashboard.php">
                        <i class="bi bi-speedometer2"></i>
                        Tableau de bord
                    </a>
                </li>

                <li class="nav-item">
                    <a class="nav-link" href="paiements.php">
                        <i class="bi bi-cash-stack"></i>
                        Paiements
                    </a>
                </li>

                <li class="nav-item">
                    <a class="nav-link active" href="soldes.php">
                        <i class="bi bi-wallet2"></i>
                        Soldes
                    </a>
                </li>

                <?php if ($_SESSION["role"] === "administrateur"): ?>

                    <li class="nav-item">
                        <a class="nav-link" href="eleves.php">
                            <i class="bi bi-people"></i>
                            Élèves
                        </a>
                    </li>

                    <li class="nav-item">
                        <a class="nav-link" href="classes.php">
                            <i class="bi bi-building"></i>
                            Classes
                        </a>
                    </li>

                <?php endif; ?>

            </ul>

            <div class="dropdown">

                <button
                    class="btn btn-dark dropdown-toggle"
                    data-bs-toggle="dropdown"
                    type="button"
                >
                    <i class="bi bi-person-circle"></i>

                    <?= h(
                        ($_SESSION["prenom"] ?? "") . " " .
                        ($_SESSION["nom"] ?? "")
                    ) ?>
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

                    <li><hr class="dropdown-divider"></li>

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

<!-- CONTENU -->

<div class="container-fluid px-4 py-4">

    <div class="d-flex justify-content-between align-items-center flex-wrap gap-3 mb-4">

        <div>

            <h2 class="page-title mb-1">
                <i class="bi bi-wallet2 text-success"></i>
                Situation financière des élèves
            </h2>

            <p class="text-muted mb-0">
                Année scolaire :
                <strong><?= h($anneeActive["libelle"]) ?></strong>
            </p>

        </div>

        <a href="paiements.php" class="btn btn-outline-primary">
            <i class="bi bi-clock-history"></i>
            Historique des versements
        </a>

    </div>

    <!-- STATISTIQUES -->

    <div class="row g-3 mb-4">

        <div class="col-sm-6 col-xl-3">

            <div class="card stat-card h-100">

                <div class="card-body d-flex align-items-center">

                    <div class="stat-icon bg-primary-subtle text-primary">
                        <i class="bi bi-people"></i>
                    </div>

                    <div class="ms-3">

                        <div class="text-muted small">
                            Élèves actifs
                        </div>

                        <div class="stat-value">
                            <?= number_format((int) $stats["nombre_eleves"], 0, ",", " ") ?>
                        </div>

                    </div>

                </div>

            </div>

        </div>

        <div class="col-sm-6 col-xl-3">

            <div class="card stat-card h-100">

                <div class="card-body d-flex align-items-center">

                    <div class="stat-icon bg-success-subtle text-success">
                        <i class="bi bi-check-circle"></i>
                    </div>

                    <div class="ms-3">

                        <div class="text-muted small">
                            Élèves soldés
                        </div>

                        <div class="stat-value">
                            <?= number_format((int) $stats["eleves_soldes"], 0, ",", " ") ?>
                        </div>

                    </div>

                </div>

            </div>

        </div>

        <div class="col-sm-6 col-xl-3">

            <div class="card stat-card h-100">

                <div class="card-body d-flex align-items-center">

                    <div class="stat-icon bg-warning-subtle text-warning">
                        <i class="bi bi-hourglass-split"></i>
                    </div>

                    <div class="ms-3">

                        <div class="text-muted small">
                            Paiements partiels
                        </div>

                        <div class="stat-value">
                            <?= number_format((int) $stats["eleves_partiels"], 0, ",", " ") ?>
                        </div>

                    </div>

                </div>

            </div>

        </div>

        <div class="col-sm-6 col-xl-3">

            <div class="card stat-card h-100">

                <div class="card-body d-flex align-items-center">

                    <div class="stat-icon bg-danger-subtle text-danger">
                        <i class="bi bi-exclamation-circle"></i>
                    </div>

                    <div class="ms-3">

                        <div class="text-muted small">
                            Aucun versement
                        </div>

                        <div class="stat-value">
                            <?= number_format((int) $stats["eleves_impayes"], 0, ",", " ") ?>
                        </div>

                    </div>

                </div>

            </div>

        </div>

    </div>

    <!-- RECAPITULATIF FINANCIER -->

    <div class="row g-3 mb-4">

        <div class="col-md-4">

            <div class="card stat-card h-100">

                <div class="card-body">

                    <div class="text-muted small">
                        Total des frais de scolarité
                    </div>

                    <div class="fs-4 fw-bold text-primary">
                        <?= montantFCFA($stats["total_frais"]) ?>
                    </div>

                </div>

            </div>

        </div>

        <div class="col-md-4">

            <div class="card stat-card h-100">

                <div class="card-body">

                    <div class="text-muted small">
                        Total encaissé
                    </div>

                    <div class="fs-4 fw-bold text-success">
                        <?= montantFCFA($stats["total_encaisse"]) ?>
                    </div>

                </div>

            </div>

        </div>

        <div class="col-md-4">

            <div class="card stat-card h-100">

                <div class="card-body">

                    <div class="text-muted small">
                        Total restant à encaisser
                    </div>

                    <div class="fs-4 fw-bold text-danger">
                        <?= montantFCFA($stats["total_restant"]) ?>
                    </div>

                </div>

            </div>

        </div>

    </div>

    <!-- FILTRES -->

    <div class="card filter-card mb-4">

        <div class="card-body">

            <form method="GET" action="soldes.php">

                <div class="row g-3 align-items-end">

                    <div class="col-lg-5">

                        <label class="form-label fw-semibold">
                            Rechercher un élève
                        </label>

                        <input
                            type="text"
                            name="recherche"
                            class="form-control"
                            value="<?= h($recherche) ?>"
                            placeholder="Matricule, nom ou prénom..."
                        >

                    </div>

                    <div class="col-lg-3">

                        <label class="form-label fw-semibold">
                            Classe
                        </label>

                        <select name="classe" class="form-select">

                            <option value="">Toutes les classes</option>

                            <?php foreach ($classes as $classe): ?>

                                <option
                                    value="<?= (int) $classe["id"] ?>"
                                    <?= (string) $classeFiltre === (string) $classe["id"] ? "selected" : "" ?>
                                >
                                    <?= h($classe["nom"]) ?>
                                </option>

                            <?php endforeach; ?>

                        </select>

                    </div>

                    <div class="col-lg-2">

                        <label class="form-label fw-semibold">
                            Situation
                        </label>

                        <select name="situation" class="form-select">

                            <option value="">Toutes</option>

                            <option value="solde" <?= $situation === "solde" ? "selected" : "" ?>>
                                Soldé
                            </option>

                            <option value="partiel" <?= $situation === "partiel" ? "selected" : "" ?>>
                                Paiement partiel
                            </option>

                            <option value="impaye" <?= $situation === "impaye" ? "selected" : "" ?>>
                                Aucun paiement
                            </option>

                        </select>

                    </div>

                    <div class="col-lg-2">

                        <div class="d-grid gap-2">

                            <button class="btn btn-primary" type="submit">
                                <i class="bi bi-search"></i>
                                Rechercher
                            </button>

                            <a href="soldes.php" class="btn btn-outline-secondary">
                                Réinitialiser
                            </a>

                        </div>

                    </div>

                </div>

            </form>

        </div>

    </div>

    <!-- TABLEAU DES SOLDES -->

    <div class="card main-card">

        <div class="card-header bg-white py-3">

            <h5 class="fw-bold mb-0">
                <i class="bi bi-list-check"></i>
                Liste des situations financières
            </h5>

            <div class="text-muted small mt-1">
                <?= number_format($totalEleves, 0, ",", " ") ?>
                élève(s) trouvé(s)
            </div>

        </div>

        <div class="card-body p-0">

            <?php if (empty($eleves)): ?>

                <div class="empty-state">

                    <i class="bi bi-people"></i>

                    <h5 class="mt-3">
                        Aucun élève trouvé
                    </h5>

                    <p>
                        Modifiez vos critères de recherche.
                    </p>

                </div>

            <?php else: ?>

                <div class="table-responsive">

                    <table class="table table-hover table-bordered mb-0">

                        <thead class="table-light">

                            <tr>

                                <th class="ps-3">Matricule</th>
                                <th>Élève</th>
                                <th>Classe</th>
                                <th>Frais scolaires</th>
                                <th>Total payé</th>
                                <th>Reste à payer</th>
                                <th>Versements</th>
                                <th>Situation</th>
                                <th>Actions</th>

                            </tr>

                        </thead>

                        <tbody>

                            <?php foreach ($eleves as $eleve): ?>

                                <?php
                                $frais = (float) $eleve["frais_scolarite"];
                                $paye = (float) $eleve["total_paye"];
                                $reste = (float) $eleve["reste_a_payer"];

                                if ($reste <= 0) {
                                    $statut = "Soldé";
                                    $badge = "success";
                                } elseif ($paye > 0) {
                                    $statut = "Partiel";
                                    $badge = "warning";
                                } else {
                                    $statut = "Impayé";
                                    $badge = "danger";
                                }
                                ?>

                                <tr>

                                    <td class="ps-3">
                                        <strong><?= h($eleve["matricule"]) ?></strong>
                                    </td>

                                    <td>
                                        <div class="student-name">
                                            <?= h($eleve["prenom"] . " " . $eleve["nom"]) ?>
                                        </div>
                                    </td>

                                    <td>
                                        <span class="badge text-bg-light">
                                            <?= h($eleve["nom_classe"]) ?>
                                        </span>
                                    </td>

                                    <td class="money">
                                        <?= montantFCFA($frais) ?>
                                    </td>

                                    <td class="money text-success">
                                        <?= montantFCFA($paye) ?>
                                    </td>

                                    <td>
                                        <span class="<?= $reste <= 0 ? "solde" : "reste" ?>">
                                            <?= montantFCFA($reste) ?>
                                        </span>
                                    </td>

                                    <td class="text-center">
                                        <span class="badge text-bg-primary">
                                            <?= (int) $eleve["nombre_versements"] ?>
                                        </span>
                                    </td>

                                    <td>
                                        <span class="badge text-bg-<?= $badge ?>">
                                            <?= h($statut) ?>
                                        </span>
                                    </td>

                                    <td class="text-center">

                                        <a
                                            href="paiements.php?recherche=<?= urlencode($eleve["matricule"]) ?>"
                                            class="btn btn-sm btn-outline-primary"
                                            title="Voir les versements"
                                        >
                                            <i class="bi bi-eye"></i>
                                            Historique
                                        </a>

                                    </td>

                                </tr>

                            <?php endforeach; ?>

                        </tbody>

                    </table>

                </div>

            <?php endif; ?>

        </div>

        <!-- PAGINATION -->

        <?php if ($totalPages > 1): ?>

            <div class="card-footer bg-white">

                <nav aria-label="Pagination">

                    <ul class="pagination justify-content-center mb-0">

                        <li class="page-item <?= $page <= 1 ? "disabled" : "" ?>">

                            <a
                                class="page-link"
                                href="<?= $page > 1 ? h(urlPagination($page - 1)) : "#" ?>"
                            >
                                <i class="bi bi-chevron-left"></i>
                            </a>

                        </li>

                        <?php
                        $debut = max(1, $page - 2);
                        $fin = min($totalPages, $page + 2);
                        ?>

                        <?php for ($i = $debut; $i <= $fin; $i++): ?>

                            <li class="page-item <?= $i === $page ? "active" : "" ?>">

                                <a
                                    class="page-link"
                                    href="<?= h(urlPagination($i)) ?>"
                                >
                                    <?= $i ?>
                                </a>

                            </li>

                        <?php endfor; ?>

                        <li class="page-item <?= $page >= $totalPages ? "disabled" : "" ?>">

                            <a
                                class="page-link"
                                href="<?= $page < $totalPages ? h(urlPagination($page + 1)) : "#" ?>"
                            >
                                <i class="bi bi-chevron-right"></i>
                            </a>

                        </li>

                    </ul>

                </nav>

            </div>

        <?php endif; ?>

    </div>

</div>

<script
    src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"
></script>

</body>
</html>
