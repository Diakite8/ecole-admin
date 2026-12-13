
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
    exit("Accès refusé : vous n'avez pas les droits nécessaires.");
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
   3. MESSAGES
========================================================= */

$message = "";
$type_message = "info";

if (isset($_GET["supprime"]) && $_GET["supprime"] === "1") {
    $message = "Le versement a été supprimé avec succès.";
    $type_message = "success";
}

if (isset($_GET["erreur"])) {
    switch ($_GET["erreur"]) {
        case "paiement_introuvable":
            $message = "Le paiement demandé n'existe pas.";
            $type_message = "warning";
            break;

        case "suppression":
            $message = "Une erreur est survenue lors de la suppression du paiement.";
            $type_message = "danger";
            break;

        case "acces":
            $message = "Vous n'avez pas l'autorisation d'effectuer cette action.";
            $type_message = "danger";
            break;
    }
}

/* =========================================================
   4. FILTRES
========================================================= */

$recherche = trim($_GET["recherche"] ?? "");
$mois_filtre = trim($_GET["mois"] ?? "");
$classe_filtre = trim($_GET["classe"] ?? "");

$mois_liste = [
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

if (!in_array($mois_filtre, $mois_liste, true)) {
    $mois_filtre = "";
}

/* =========================================================
   5. LISTE DES CLASSES
========================================================= */

$stmtClasses = $pdo->query("
    SELECT id, nom
    FROM classes
    ORDER BY nom ASC
");

$classes = $stmtClasses->fetchAll(PDO::FETCH_ASSOC);

/* =========================================================
   6. CONSTRUCTION DES FILTRES SQL
========================================================= */

$where = [];
$params = [];

if ($recherche !== "") {
    $where[] = "(
        p.numero_recu LIKE ?
        OR p.reference_paiement LIKE ?
        OR e.matricule LIKE ?
        OR e.nom LIKE ?
        OR e.prenom LIKE ?
    )";

    $motif = "%" . $recherche . "%";

    for ($i = 0; $i < 5; $i++) {
        $params[] = $motif;
    }
}

if ($mois_filtre !== "") {
    $where[] = "p.mois = ?";
    $params[] = $mois_filtre;
}

if (
    $classe_filtre !== "" &&
    ctype_digit($classe_filtre) &&
    (int) $classe_filtre > 0
) {
    $where[] = "e.classe_id = ?";
    $params[] = (int) $classe_filtre;
} else {
    $classe_filtre = "";
}

$where_sql = "";

if (!empty($where)) {
    $where_sql = " WHERE " . implode(" AND ", $where);
}

/* =========================================================
   7. NOMBRE TOTAL DE VERSEMENTS
========================================================= */

$sqlCount = "
    SELECT COUNT(*)
    FROM paiements p
    INNER JOIN eleves e ON p.eleve_id = e.id
    INNER JOIN classes c ON e.classe_id = c.id
    $where_sql
";

$stmtCount = $pdo->prepare($sqlCount);
$stmtCount->execute($params);

$total_paiements = (int) $stmtCount->fetchColumn();

/* =========================================================
   8. MONTANT TOTAL ENCAISSE SELON LES FILTRES
========================================================= */

$sqlTotal = "
    SELECT COALESCE(SUM(p.montant), 0)
    FROM paiements p
    INNER JOIN eleves e ON p.eleve_id = e.id
    INNER JOIN classes c ON e.classe_id = c.id
    $where_sql
";

$stmtTotal = $pdo->prepare($sqlTotal);
$stmtTotal->execute($params);

$total_montant = (float) $stmtTotal->fetchColumn();

/* =========================================================
   9. PAGINATION
========================================================= */

$par_page = 10;

$page = filter_input(INPUT_GET, "page", FILTER_VALIDATE_INT);

if (!$page || $page < 1) {
    $page = 1;
}

$total_pages = max(1, (int) ceil($total_paiements / $par_page));

if ($page > $total_pages) {
    $page = $total_pages;
}

$offset = ($page - 1) * $par_page;

/* =========================================================
   10. RECUPERATION DES PAIEMENTS ET DES CUMULS

   Le cumul concerne tous les versements de l'élève
   pendant la même année scolaire.

   Il ne dépend pas du mois sélectionné dans le filtre.
========================================================= */

$sql = "
    SELECT
        p.id,
        p.numero_recu,
        p.mois,
        p.montant,
        p.mode_paiement,
        p.date_paiement,
        p.reference_paiement,
        p.observation,
        p.annee_scolaire_id,

        e.id AS eleve_id,
        e.matricule,
        e.nom AS nom_eleve,
        e.prenom AS prenom_eleve,

        c.nom AS nom_classe,
        c.niveau,
        c.frais_scolarite,

        a.libelle AS annee_scolaire,

        u.nom AS nom_utilisateur,
        u.prenom AS prenom_utilisateur,

        COALESCE(agg.total_paye, 0) AS total_paye,
        COALESCE(agg.nombre_versements, 0) AS nombre_versements,

        GREATEST(
            COALESCE(c.frais_scolarite, 0) -
            COALESCE(agg.total_paye, 0),
            0
        ) AS reste_a_payer

    FROM paiements p

    INNER JOIN eleves e
        ON p.eleve_id = e.id

    INNER JOIN classes c
        ON e.classe_id = c.id

    LEFT JOIN annees_scolaires a
        ON p.annee_scolaire_id = a.id

    LEFT JOIN utilisateurs u
        ON p.utilisateur_id = u.id

    LEFT JOIN (
        SELECT
            eleve_id,
            annee_scolaire_id,
            SUM(montant) AS total_paye,
            COUNT(*) AS nombre_versements
        FROM paiements
        GROUP BY eleve_id, annee_scolaire_id
    ) agg
        ON agg.eleve_id = p.eleve_id
        AND agg.annee_scolaire_id = p.annee_scolaire_id

    $where_sql

    ORDER BY p.date_paiement DESC, p.id DESC

    LIMIT $par_page OFFSET $offset
";

$stmt = $pdo->prepare($sql);
$stmt->execute($params);

$paiements = $stmt->fetchAll(PDO::FETCH_ASSOC);

/* =========================================================
   11. URL DE PAGINATION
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

    <title>Gestion des paiements</title>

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

        .page-header {
            margin-bottom: 25px;
        }

        .page-header h2 {
            font-weight: 700;
        }

        .stat-card,
        .main-card,
        .filter-card {
            border: none;
            border-radius: 15px;
            box-shadow: 0 4px 15px rgba(0, 0, 0, 0.06);
        }

        .stat-icon {
            width: 55px;
            height: 55px;
            border-radius: 12px;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 25px;
        }

        .table th {
            white-space: nowrap;
            font-size: 13px;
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

        .amount {
            font-weight: 700;
            white-space: nowrap;
        }

        .balance {
            font-weight: 700;
            white-space: nowrap;
        }

        .balance-positive {
            color: #dc3545;
        }

        .balance-zero {
            color: #198754;
        }

        .action-buttons {
            white-space: nowrap;
        }

        .empty-state {
            padding: 60px 20px;
            text-align: center;
            color: #6c757d;
        }

        .empty-state i {
            font-size: 60px;
            margin-bottom: 15px;
        }

        .pagination .page-link {
            border-radius: 8px;
            margin: 0 2px;
        }

        .table-responsive {
            min-height: 200px;
        }

        .summary-label {
            font-size: 11px;
            color: #6c757d;
        }

        .summary-value {
            font-size: 13px;
            font-weight: 700;
            white-space: nowrap;
        }
    </style>
</head>

<body>

<!-- =====================================================
     NAVBAR
====================================================== -->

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
            aria-controls="navbarMenu"
            aria-expanded="false"
            aria-label="Ouvrir le menu"
        >
            <span class="navbar-toggler-icon"></span>
        </button>

        <div class="collapse navbar-collapse" id="navbarMenu">

            <ul class="navbar-nav me-auto mb-2 mb-lg-0">

                <li class="nav-item">
                    <a class="nav-link" href="dashboard.php">
                        <i class="bi bi-speedometer2"></i>
                        Tableau de bord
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

                <li class="nav-item">
                    <a class="nav-link active" href="paiements.php">
                        <i class="bi bi-cash-stack"></i>
                        Paiements
                    </a>
                </li>

            </ul>

            <div class="dropdown">

                <button
                    class="btn btn-dark dropdown-toggle"
                    type="button"
                    data-bs-toggle="dropdown"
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

<!-- =====================================================
     CONTENU
====================================================== -->

<div class="container-fluid px-4 py-4">

    <!-- En-tête -->

    <div class="page-header d-flex justify-content-between align-items-center flex-wrap gap-3">

        <div>

            <h2 class="mb-1">
                <i class="bi bi-cash-stack text-success"></i>
                Gestion des paiements
            </h2>

            <p class="text-muted mb-0">
                Consultez les versements, les cumuls et les soldes des élèves.
            </p>

        </div>

        <div>
            <a
                href="../paiements/ajouter.php"
                class="btn btn-success btn-lg"
            >
                <i class="bi bi-plus-circle"></i>
                Nouveau paiement
            </a>
        </div>

    </div>

    <!-- Messages -->

    <?php if ($message !== ""): ?>

        <div
            class="alert alert-<?= h($type_message) ?> alert-dismissible fade show"
            role="alert"
        >

            <?= h($message) ?>

            <button
                type="button"
                class="btn-close"
                data-bs-dismiss="alert"
                aria-label="Fermer"
            ></button>

        </div>

    <?php endif; ?>

    <!-- Statistiques -->

    <div class="row g-4 mb-4">

        <div class="col-md-6">

            <div class="card stat-card h-100">

                <div class="card-body">

                    <div class="d-flex align-items-center">

                        <div class="stat-icon bg-primary-subtle text-primary">
                            <i class="bi bi-receipt"></i>
                        </div>

                        <div class="ms-3">

                            <div class="text-muted small">
                                Nombre de versements
                            </div>

                            <div class="fs-3 fw-bold">
                                <?= number_format($total_paiements, 0, ",", " ") ?>
                            </div>

                        </div>

                    </div>

                </div>

            </div>

        </div>

        <div class="col-md-6">

            <div class="card stat-card h-100">

                <div class="card-body">

                    <div class="d-flex align-items-center">

                        <div class="stat-icon bg-success-subtle text-success">
                            <i class="bi bi-currency-exchange"></i>
                        </div>

                        <div class="ms-3">

                            <div class="text-muted small">
                                Montant total encaissé selon les filtres
                            </div>

                            <div class="fs-3 fw-bold">
                                <?= montantFCFA($total_montant) ?>
                            </div>

                        </div>

                    </div>

                </div>

            </div>

        </div>

    </div>

    <!-- Filtres -->

    <div class="card filter-card mb-4">

        <div class="card-body">

            <form method="GET" action="paiements.php">

                <div class="row g-3 align-items-end">

                    <div class="col-lg-5">

                        <label for="recherche" class="form-label fw-semibold">
                            Rechercher
                        </label>

                        <div class="input-group">

                            <span class="input-group-text">
                                <i class="bi bi-search"></i>
                            </span>

                            <input
                                type="text"
                                class="form-control"
                                id="recherche"
                                name="recherche"
                                value="<?= h($recherche) ?>"
                                placeholder="Reçu, matricule, nom, prénom..."
                            >

                        </div>

                    </div>

                    <div class="col-lg-2">

                        <label for="mois" class="form-label fw-semibold">
                            Mois
                        </label>

                        <select name="mois" id="mois" class="form-select">

                            <option value="">Tous les mois</option>

                            <?php foreach ($mois_liste as $mois): ?>

                                <option
                                    value="<?= h($mois) ?>"
                                    <?= $mois_filtre === $mois ? "selected" : "" ?>
                                >
                                    <?= h($mois) ?>
                                </option>

                            <?php endforeach; ?>

                        </select>

                    </div>

                    <div class="col-lg-3">

                        <label for="classe" class="form-label fw-semibold">
                            Classe
                        </label>

                        <select name="classe" id="classe" class="form-select">

                            <option value="">Toutes les classes</option>

                            <?php foreach ($classes as $classe): ?>

                                <option
                                    value="<?= (int) $classe["id"] ?>"
                                    <?= (string) $classe_filtre ===
                                        (string) $classe["id"]
                                        ? "selected"
                                        : "" ?>
                                >
                                    <?= h($classe["nom"]) ?>
                                </option>

                            <?php endforeach; ?>

                        </select>

                    </div>

                    <div class="col-lg-2">

                        <div class="d-grid gap-2">

                            <button type="submit" class="btn btn-primary">
                                <i class="bi bi-funnel"></i>
                                Filtrer
                            </button>

                            <a
                                href="paiements.php"
                                class="btn btn-outline-secondary"
                            >
                                <i class="bi bi-arrow-clockwise"></i>
                                Réinitialiser
                            </a>

                        </div>

                    </div>

                </div>

            </form>

        </div>

    </div>

    <!-- Tableau -->

    <div class="card main-card">

        <div class="card-header bg-white py-3">

            <div class="d-flex justify-content-between align-items-center flex-wrap gap-2">

                <h5 class="mb-0 fw-bold">
                    <i class="bi bi-list-ul"></i>
                    Historique des versements
                </h5>

                <div class="text-muted small">
                    <?= number_format($total_paiements, 0, ",", " ") ?>
                    résultat(s)
                </div>

            </div>

        </div>

        <div class="card-body p-0">

            <?php if (empty($paiements)): ?>

                <div class="empty-state">

                    <i class="bi bi-receipt text-muted"></i>

                    <h5>Aucun paiement trouvé</h5>

                    <p>
                        Aucun paiement ne correspond aux critères sélectionnés.
                    </p>

                    <a
                        href="../paiements/ajouter.php"
                        class="btn btn-success"
                    >
                        <i class="bi bi-plus-circle"></i>
                        Ajouter un paiement
                    </a>

                </div>

            <?php else: ?>

                <div class="table-responsive">

                    <table class="table table-hover table-bordered mb-0">

                        <thead class="table-light">

                            <tr>

                                <th class="ps-3">Reçu</th>
                                <th>Élève</th>
                                <th>Classe</th>
                                <th>Mois</th>
                                <th>Versement</th>
                                <th>Total payé</th>
                                <th>Frais scolaires</th>
                                <th>Reste à payer</th>
                                <th>Nb. versements</th>
                                <th>Mode</th>
                                <th>Date</th>
                                <th>Année scolaire</th>
                                <th class="text-center">Actions</th>

                            </tr>

                        </thead>

                        <tbody>

                            <?php foreach ($paiements as $paiement): ?>

                                <?php
                                $frais = (float) $paiement["frais_scolarite"];
                                $totalPaye = (float) $paiement["total_paye"];
                                $reste = (float) $paiement["reste_a_payer"];
                                ?>

                                <tr>

                                    <!-- Reçu -->

                                    <td class="ps-3">

                                        <span class="fw-bold">
                                            <?= h($paiement["numero_recu"]) ?>
                                        </span>

                                        <?php if (!empty($paiement["reference_paiement"])): ?>

                                            <div class="small text-muted">
                                                Réf :
                                                <?= h($paiement["reference_paiement"]) ?>
                                            </div>

                                        <?php endif; ?>

                                    </td>

                                    <!-- Élève -->

                                    <td>

                                        <div class="student-name">
                                            <?= h(
                                                $paiement["prenom_eleve"] . " " .
                                                $paiement["nom_eleve"]
                                            ) ?>
                                        </div>

                                        <div class="student-matricule">
                                            <?= h($paiement["matricule"]) ?>
                                        </div>

                                    </td>

                                    <!-- Classe -->

                                    <td>
                                        <span class="badge text-bg-light">
                                            <?= h($paiement["nom_classe"]) ?>
                                        </span>
                                    </td>

                                    <!-- Mois -->

                                    <td>
                                        <?= h($paiement["mois"]) ?>
                                    </td>

                                    <!-- Montant du versement -->

                                    <td>
                                        <span class="amount text-success">
                                            <?= montantFCFA($paiement["montant"]) ?>
                                        </span>
                                    </td>

                                    <!-- Cumul payé -->

                                    <td>
                                        <span class="amount text-primary">
                                            <?= montantFCFA($totalPaye) ?>
                                        </span>
                                    </td>

                                    <!-- Frais de scolarité -->

                                    <td>
                                        <?= montantFCFA($frais) ?>
                                    </td>

                                    <!-- Reste à payer -->

                                    <td>

                                        <span class="balance <?= $reste <= 0 ? "balance-zero" : "balance-positive" ?>">
                                            <?= montantFCFA($reste) ?>
                                        </span>

                                        <?php if ($reste <= 0): ?>
                                            <div>
                                                <span class="badge text-bg-success">
                                                    Soldé
                                                </span>
                                            </div>
                                        <?php else: ?>
                                            <div>
                                                <span class="badge text-bg-warning">
                                                    En attente
                                                </span>
                                            </div>
                                        <?php endif; ?>

                                    </td>

                                    <!-- Nombre de versements -->

                                    <td class="text-center">

                                        <span class="badge text-bg-primary">
                                            <?= (int) $paiement["nombre_versements"] ?>
                                        </span>

                                    </td>

                                    <!-- Mode -->

                                    <td>

                                        <?php
                                        $badgeMode = "secondary";

                                        switch ($paiement["mode_paiement"]) {
                                            case "Especes":
                                                $badgeMode = "success";
                                                break;

                                            case "Orange Money":
                                                $badgeMode = "warning";
                                                break;

                                            case "Moov Money":
                                                $badgeMode = "info";
                                                break;

                                            case "Virement":
                                                $badgeMode = "primary";
                                                break;

                                            case "Cheque":
                                                $badgeMode = "dark";
                                                break;
                                        }
                                        ?>

                                        <span class="badge text-bg-<?= h($badgeMode) ?>">
                                            <?= h($paiement["mode_paiement"]) ?>
                                        </span>

                                    </td>

                                    <!-- Date -->

                                    <td>
                                        <?= !empty($paiement["date_paiement"])
                                            ? date(
                                                "d/m/Y",
                                                strtotime($paiement["date_paiement"])
                                            )
                                            : "-" ?>
                                    </td>

                                    <!-- Année scolaire -->

                                    <td>
                                        <?= h($paiement["annee_scolaire"] ?? "Non renseignée") ?>
                                    </td>

                                    <!-- Actions -->

                                    <td class="text-center action-buttons">

                                        <div class="btn-group" role="group">

                                            <a
                                                href="../paiements/recu.php?id=<?= (int) $paiement["id"] ?>"
                                                class="btn btn-sm btn-outline-primary"
                                                title="Voir le reçu"
                                            >
                                                <i class="bi bi-receipt"></i>
                                            </a>

                                            <a
                                                href="../paiements/modifier.php?id=<?= (int) $paiement["id"] ?>"
                                                class="btn btn-sm btn-outline-warning"
                                                title="Modifier le versement"
                                            >
                                                <i class="bi bi-pencil-square"></i>
                                            </a>

                                            <?php if ($_SESSION["role"] === "administrateur"): ?>

                                                <a
                                                    href="../paiements/supprimer.php?id=<?= (int) $paiement["id"] ?>"
                                                    class="btn btn-sm btn-outline-danger"
                                                    title="Supprimer le versement"
                                                    onclick="return confirm('Voulez-vous vraiment supprimer ce versement ?');"
                                                >
                                                    <i class="bi bi-trash3"></i>
                                                </a>

                                            <?php endif; ?>

                                        </div>

                                    </td>

                                </tr>

                            <?php endforeach; ?>

                        </tbody>

                    </table>

                </div>

            <?php endif; ?>

        </div>

        <!-- Pagination -->

        <?php if ($total_pages > 1): ?>

            <div class="card-footer bg-white">

                <nav aria-label="Pagination">

                    <ul class="pagination justify-content-center mb-0">

                        <li class="page-item <?= $page <= 1 ? "disabled" : "" ?>">

                            <a
                                class="page-link"
                                href="<?= $page > 1
                                    ? h(urlPagination($page - 1))
                                    : "#" ?>"
                            >
                                <i class="bi bi-chevron-left"></i>
                            </a>

                        </li>

                        <?php
                        $debut = max(1, $page - 2);
                        $fin = min($total_pages, $page + 2);
                        ?>

                        <?php if ($debut > 1): ?>

                            <li class="page-item">
                                <a class="page-link" href="<?= h(urlPagination(1)) ?>">
                                    1
                                </a>
                            </li>

                            <?php if ($debut > 2): ?>
                                <li class="page-item disabled">
                                    <span class="page-link">...</span>
                                </li>
                            <?php endif; ?>

                        <?php endif; ?>

                        <?php for ($i = $debut; $i <= $fin; $i++): ?>

                            <li class="page-item <?= $i === $page ? "active" : "" ?>">

                                <a class="page-link" href="<?= h(urlPagination($i)) ?>">
                                    <?= $i ?>
                                </a>

                            </li>

                        <?php endfor; ?>

                        <?php if ($fin < $total_pages): ?>

                            <?php if ($fin < $total_pages - 1): ?>
                                <li class="page-item disabled">
                                    <span class="page-link">...</span>
                                </li>
                            <?php endif; ?>

                            <li class="page-item">
                                <a
                                    class="page-link"
                                    href="<?= h(urlPagination($total_pages)) ?>"
                                >
                                    <?= $total_pages ?>
                                </a>
                            </li>

                        <?php endif; ?>

                        <li class="page-item <?= $page >= $total_pages ? "disabled" : "" ?>">

                            <a
                                class="page-link"
                                href="<?= $page < $total_pages
                                    ? h(urlPagination($page + 1))
                                    : "#" ?>"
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
