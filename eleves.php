
<?php
require_once "../includes/auth.php";
exigerUnDesRoles(["administrateur", "secretaire"]);

require_once "../config/database.php";

/* =========================================================
   CONFIGURATION ET FONCTIONS
========================================================= */

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

if (empty($_SESSION["csrf_token"])) {
    $_SESSION["csrf_token"] = bin2hex(random_bytes(32));
}

function h($valeur): string
{
    return htmlspecialchars((string)($valeur ?? ""), ENT_QUOTES, "UTF-8");
}

function redirectionEleves(string $message, string $type = "success"): void
{
    header(
        "Location: eleves.php?message=" . urlencode($message) .
        "&type=" . urlencode($type)
    );
    exit;
}

function verifierCSRF(): void
{
    $token = $_POST["csrf_token"] ?? "";

    if (
        empty($_SESSION["csrf_token"]) ||
        !hash_equals($_SESSION["csrf_token"], $token)
    ) {
        redirectionEleves("Session expirée. Veuillez réessayer.", "danger");
    }
}

function genererMatricule(PDO $pdo): string
{
    $annee = date("Y");
    $prefixe = "ELV-" . $annee . "-";

    $stmt = $pdo->prepare("
        SELECT matricule
        FROM eleves
        WHERE matricule LIKE ?
        ORDER BY id DESC
        LIMIT 1
    ");

    $stmt->execute([$prefixe . "%"]);
    $dernier = $stmt->fetchColumn();

    $numero = 1;

    if ($dernier) {
        $parties = explode("-", $dernier);
        $numero = ((int)end($parties)) + 1;
    }

    return $prefixe . str_pad((string)$numero, 4, "0", STR_PAD_LEFT);
}

function classeExiste(PDO $pdo, int $classeId): bool
{
    $stmt = $pdo->prepare("SELECT COUNT(*) FROM classes WHERE id = ?");
    $stmt->execute([$classeId]);

    return (int)$stmt->fetchColumn() > 0;
}

/* =========================================================
   TRAITEMENT DES FORMULAIRES
========================================================= */

if ($_SERVER["REQUEST_METHOD"] === "POST") {

    verifierCSRF();

    /* ---------------- AJOUTER UN ÉLÈVE ---------------- */

    if (isset($_POST["ajouter_eleve"])) {

        $nom = trim($_POST["nom"] ?? "");
        $prenom = trim($_POST["prenom"] ?? "");
        $sexe = trim($_POST["sexe"] ?? "");
        $dateNaissance = trim($_POST["date_naissance"] ?? "");
        $lieuNaissance = trim($_POST["lieu_naissance"] ?? "");
        $classeId = (int)($_POST["classe_id"] ?? 0);
        $nomParent = trim($_POST["nom_parent"] ?? "");
        $telephoneParent = trim($_POST["telephone_parent"] ?? "");
        $adresse = trim($_POST["adresse"] ?? "");
        $dateInscription = trim($_POST["date_inscription"] ?? date("Y-m-d"));
        $statut = trim($_POST["statut"] ?? "actif");

        if (
            $nom === "" ||
            $prenom === "" ||
            $classeId <= 0 ||
            $dateInscription === ""
        ) {
            redirectionEleves("Veuillez remplir les champs obligatoires.", "danger");
        }

        if (!classeExiste($pdo, $classeId)) {
            redirectionEleves("La classe sélectionnée est invalide.", "danger");
        }

        if (!in_array($sexe, ["Masculin", "Feminin"], true)) {
            redirectionEleves("Veuillez sélectionner un sexe valide.", "danger");
        }

        if (!in_array($statut, ["actif", "inactif"], true)) {
            $statut = "actif";
        }

        try {
            $matricule = genererMatricule($pdo);

            $sql = "
                INSERT INTO eleves (
                    matricule,
                    nom,
                    prenom,
                    sexe,
                    date_naissance,
                    lieu_naissance,
                    classe_id,
                    nom_parent,
                    telephone_parent,
                    adresse,
                    date_inscription,
                    statut
                ) VALUES (
                    :matricule,
                    :nom,
                    :prenom,
                    :sexe,
                    :date_naissance,
                    :lieu_naissance,
                    :classe_id,
                    :nom_parent,
                    :telephone_parent,
                    :adresse,
                    :date_inscription,
                    :statut
                )
            ";

            $stmt = $pdo->prepare($sql);

            $stmt->execute([
                ":matricule" => $matricule,
                ":nom" => $nom,
                ":prenom" => $prenom,
                ":sexe" => $sexe,
                ":date_naissance" => $dateNaissance ?: null,
                ":lieu_naissance" => $lieuNaissance ?: null,
                ":classe_id" => $classeId,
                ":nom_parent" => $nomParent ?: null,
                ":telephone_parent" => $telephoneParent ?: null,
                ":adresse" => $adresse ?: null,
                ":date_inscription" => $dateInscription,
                ":statut" => $statut
            ]);

            redirectionEleves("Élève ajouté avec succès. Matricule : " . $matricule);

        } catch (Throwable $e) {
            error_log("Erreur ajout élève : " . $e->getMessage());
            redirectionEleves("Erreur lors de l'enregistrement de l'élève.", "danger");
        }
    }

    /* ---------------- MODIFIER UN ÉLÈVE ---------------- */

    if (isset($_POST["modifier_eleve"])) {

        $id = (int)($_POST["id"] ?? 0);
        $nom = trim($_POST["nom"] ?? "");
        $prenom = trim($_POST["prenom"] ?? "");
        $sexe = trim($_POST["sexe"] ?? "");
        $dateNaissance = trim($_POST["date_naissance"] ?? "");
        $lieuNaissance = trim($_POST["lieu_naissance"] ?? "");
        $classeId = (int)($_POST["classe_id"] ?? 0);
        $nomParent = trim($_POST["nom_parent"] ?? "");
        $telephoneParent = trim($_POST["telephone_parent"] ?? "");
        $adresse = trim($_POST["adresse"] ?? "");
        $dateInscription = trim($_POST["date_inscription"] ?? "");
        $statut = trim($_POST["statut"] ?? "actif");

        if (
            $id <= 0 ||
            $nom === "" ||
            $prenom === "" ||
            $classeId <= 0 ||
            $dateInscription === ""
        ) {
            redirectionEleves("Veuillez vérifier les informations obligatoires.", "danger");
        }

        if (!classeExiste($pdo, $classeId)) {
            redirectionEleves("La classe sélectionnée est invalide.", "danger");
        }

        if (!in_array($sexe, ["Masculin", "Feminin"], true)) {
            redirectionEleves("Veuillez sélectionner un sexe valide.", "danger");
        }

        if (!in_array($statut, ["actif", "inactif"], true)) {
            $statut = "actif";
        }

        try {
            $verification = $pdo->prepare("SELECT id FROM eleves WHERE id = ?");
            $verification->execute([$id]);

            if (!$verification->fetch()) {
                redirectionEleves("Élève introuvable.", "danger");
            }

            $sql = "
                UPDATE eleves SET
                    nom = :nom,
                    prenom = :prenom,
                    sexe = :sexe,
                    date_naissance = :date_naissance,
                    lieu_naissance = :lieu_naissance,
                    classe_id = :classe_id,
                    nom_parent = :nom_parent,
                    telephone_parent = :telephone_parent,
                    adresse = :adresse,
                    date_inscription = :date_inscription,
                    statut = :statut
                WHERE id = :id
            ";

            $stmt = $pdo->prepare($sql);

            $stmt->execute([
                ":nom" => $nom,
                ":prenom" => $prenom,
                ":sexe" => $sexe,
                ":date_naissance" => $dateNaissance ?: null,
                ":lieu_naissance" => $lieuNaissance ?: null,
                ":classe_id" => $classeId,
                ":nom_parent" => $nomParent ?: null,
                ":telephone_parent" => $telephoneParent ?: null,
                ":adresse" => $adresse ?: null,
                ":date_inscription" => $dateInscription,
                ":statut" => $statut,
                ":id" => $id
            ]);

            redirectionEleves("Informations de l'élève modifiées avec succès.");

        } catch (Throwable $e) {
            error_log("Erreur modification élève : " . $e->getMessage());
            redirectionEleves("Erreur lors de la modification de l'élève.", "danger");
        }
    }

    /* ---------------- SUPPRIMER UN ÉLÈVE ---------------- */

    if (isset($_POST["supprimer_eleve"])) {

        $id = (int)($_POST["id"] ?? 0);

        if ($id <= 0) {
            redirectionEleves("Identifiant de l'élève invalide.", "danger");
        }

        try {
            $verification = $pdo->prepare("SELECT id FROM eleves WHERE id = ?");
            $verification->execute([$id]);

            if (!$verification->fetch()) {
                redirectionEleves("Élève introuvable.", "danger");
            }

            $paiements = $pdo->prepare("
                SELECT COUNT(*)
                FROM paiements
                WHERE eleve_id = ?
            ");

            $paiements->execute([$id]);

            if ((int)$paiements->fetchColumn() > 0) {
                redirectionEleves(
                    "Impossible de supprimer cet élève : des paiements sont déjà enregistrés.",
                    "warning"
                );
            }

            $suppression = $pdo->prepare("DELETE FROM eleves WHERE id = ?");
            $suppression->execute([$id]);

            redirectionEleves("Élève supprimé avec succès.");

        } catch (Throwable $e) {
            error_log("Erreur suppression élève : " . $e->getMessage());
            redirectionEleves("Erreur lors de la suppression de l'élève.", "danger");
        }
    }
}

/* =========================================================
   RÉCUPÉRATION DES CLASSES
========================================================= */

try {
    $stmtClasses = $pdo->query("
        SELECT
            c.id,
            c.nom,
            c.niveau,
            a.libelle AS annee_scolaire
        FROM classes c
        LEFT JOIN annees_scolaires a
            ON a.id = c.annee_scolaire_id
        ORDER BY a.date_debut DESC, c.nom ASC
    ");

    $classes = $stmtClasses->fetchAll(PDO::FETCH_ASSOC);

} catch (Throwable $e) {
    error_log("Erreur chargement classes : " . $e->getMessage());
    $classes = [];
}

/* =========================================================
   RECHERCHE ET FILTRES
========================================================= */

$recherche = trim($_GET["recherche"] ?? "");
$classeFiltre = (int)($_GET["classe_id"] ?? 0);

$where = [];
$params = [];

if ($recherche !== "") {
    $where[] = "(
        e.nom LIKE :recherche1
        OR e.prenom LIKE :recherche2
        OR e.matricule LIKE :recherche3
    )";

    $mot = "%" . $recherche . "%";

    $params[":recherche1"] = $mot;
    $params[":recherche2"] = $mot;
    $params[":recherche3"] = $mot;
}

if ($classeFiltre > 0) {
    $where[] = "e.classe_id = :classe_id";
    $params[":classe_id"] = $classeFiltre;
}

$whereSQL = "";

if (!empty($where)) {
    $whereSQL = " WHERE " . implode(" AND ", $where);
}

/* =========================================================
   PAGINATION
========================================================= */

$parPage = 10;
$page = max(1, (int)($_GET["page"] ?? 1));

try {
    $sqlTotal = "
        SELECT COUNT(*)
        FROM eleves e
        LEFT JOIN classes c ON c.id = e.classe_id
        $whereSQL
    ";

    $stmtTotal = $pdo->prepare($sqlTotal);

    foreach ($params as $cle => $valeur) {
        $stmtTotal->bindValue($cle, $valeur);
    }

    $stmtTotal->execute();

    $totalElevesFiltres = (int)$stmtTotal->fetchColumn();

} catch (Throwable $e) {
    error_log("Erreur comptage élèves : " . $e->getMessage());
    $totalElevesFiltres = 0;
}

$totalPages = max(1, (int)ceil($totalElevesFiltres / $parPage));

if ($page > $totalPages) {
    $page = $totalPages;
}

$debut = ($page - 1) * $parPage;

/* =========================================================
   LISTE DES ÉLÈVES
========================================================= */

try {
    $sqlEleves = "
        SELECT
            e.*,
            c.nom AS nom_classe,
            c.niveau AS niveau_classe,
            a.libelle AS annee_scolaire
        FROM eleves e
        LEFT JOIN classes c ON c.id = e.classe_id
        LEFT JOIN annees_scolaires a ON a.id = c.annee_scolaire_id
        $whereSQL
        ORDER BY e.id DESC
        LIMIT :debut, :limite
    ";

    $stmtEleves = $pdo->prepare($sqlEleves);

    foreach ($params as $cle => $valeur) {
        $stmtEleves->bindValue($cle, $valeur);
    }

    $stmtEleves->bindValue(":debut", $debut, PDO::PARAM_INT);
    $stmtEleves->bindValue(":limite", $parPage, PDO::PARAM_INT);

    $stmtEleves->execute();

    $eleves = $stmtEleves->fetchAll(PDO::FETCH_ASSOC);

} catch (Throwable $e) {
    error_log("Erreur liste élèves : " . $e->getMessage());
    $eleves = [];
}

/* =========================================================
   STATISTIQUES
========================================================= */

$totalActifs = 0;
$totalInactifs = 0;
$totalInscrits = 0;

try {
    $totalInscrits = (int)$pdo->query("
        SELECT COUNT(*) FROM eleves
    ")->fetchColumn();

    $totalActifs = (int)$pdo->query("
        SELECT COUNT(*) FROM eleves WHERE statut = 'actif'
    ")->fetchColumn();

    $totalInactifs = (int)$pdo->query("
        SELECT COUNT(*) FROM eleves WHERE statut = 'inactif'
    ")->fetchColumn();

} catch (Throwable $e) {
    error_log("Erreur statistiques élèves : " . $e->getMessage());
}

$message = $_GET["message"] ?? "";
$typeMessage = $_GET["type"] ?? "success";

if (!in_array($typeMessage, ["success", "danger", "warning", "info"], true)) {
    $typeMessage = "info";
}

$paramsPagination = [];

if ($recherche !== "") {
    $paramsPagination["recherche"] = $recherche;
}

if ($classeFiltre > 0) {
    $paramsPagination["classe_id"] = $classeFiltre;
}

function lienPage(int $numero, array $params): string
{
    $params["page"] = $numero;
    return "eleves.php?" . http_build_query($params);
}
?>

<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Gestion des élèves | Gestion scolaire</title>

    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css" rel="stylesheet">

    <style>
        body {
            background: #f4f6f9;
            font-family: Arial, sans-serif;
        }

        .navbar {
            background: #17365d;
        }

        .navbar-brand,
        .navbar .nav-link {
            color: white !important;
        }

        .navbar .nav-link:hover {
            color: #ffc107 !important;
        }

        .page-title {
            color: #17365d;
            font-weight: 700;
        }

        .stat-card {
            border: none;
            border-radius: 12px;
            box-shadow: 0 3px 12px rgba(0,0,0,.06);
        }

        .stat-icon {
            width: 48px;
            height: 48px;
            display: flex;
            align-items: center;
            justify-content: center;
            border-radius: 12px;
            font-size: 22px;
        }

        .main-card {
            border: none;
            border-radius: 12px;
            box-shadow: 0 3px 12px rgba(0,0,0,.06);
        }

        .table thead th {
            background: #17365d;
            color: white;
            white-space: nowrap;
            font-size: 13px;
        }

        .table td {
            vertical-align: middle;
            font-size: 13px;
        }

        .btn-primary {
            background: #17365d;
            border-color: #17365d;
        }

        .btn-primary:hover {
            background: #102844;
            border-color: #102844;
        }

        .modal-header {
            background: #17365d;
            color: white;
        }

        .modal-header .btn-close {
            filter: invert(1);
        }

        .form-label {
            font-weight: 600;
            font-size: 14px;
        }

        .required {
            color: #dc3545;
        }

        .pagination .page-link {
            color: #17365d;
        }

        .pagination .active .page-link {
            background: #17365d;
            border-color: #17365d;
            color: white;
        }

        @media (max-width: 768px) {
            .page-title {
                font-size: 21px;
            }
        }
    </style>
</head>

<body>

<!-- =====================================================
     NAVIGATION
===================================================== -->

<nav class="navbar navbar-expand-lg navbar-dark">
    <div class="container-fluid px-3 px-lg-4">

        <a class="navbar-brand fw-bold" href="dashboard.php">
            <i class="bi bi-mortarboard-fill me-2"></i>
            GESTION SCOLAIRE
        </a>

        <button class="navbar-toggler" type="button"
                data-bs-toggle="collapse" data-bs-target="#menuPrincipal">
            <span class="navbar-toggler-icon"></span>
        </button>

        <div class="collapse navbar-collapse" id="menuPrincipal">

            <ul class="navbar-nav me-auto mb-2 mb-lg-0">

                <li class="nav-item">
                    <a class="nav-link" href="dashboard.php">
                        <i class="bi bi-speedometer2 me-1"></i> Tableau de bord
                    </a>
                </li>

                <li class="nav-item">
                    <a class="nav-link active" href="eleves.php">
                        <i class="bi bi-people me-1"></i> Élèves
                    </a>
                </li>

                <li class="nav-item">
                    <a class="nav-link" href="classes.php">
                        <i class="bi bi-building me-1"></i> Classes
                    </a>
                </li>

                <?php if (($_SESSION["role"] ?? "") === "administrateur"): ?>
                    <li class="nav-item">
                        <a class="nav-link" href="annees_scolaires.php">
                            <i class="bi bi-calendar3 me-1"></i> Années scolaires
                        </a>
                    </li>
                <?php endif; ?>

                <li class="nav-item">
                    <a class="nav-link" href="paiements.php">
                        <i class="bi bi-cash-stack me-1"></i> Paiements
                    </a>
                </li>

                <li class="nav-item">
                    <a class="nav-link" href="soldes.php">
                        <i class="bi bi-wallet2 me-1"></i> Soldes
                    </a>
                </li>

            </ul>

            <div class="dropdown">
                <button class="btn btn-outline-light dropdown-toggle"
                        type="button" data-bs-toggle="dropdown">
                    <i class="bi bi-person-circle me-1"></i>
                    <?= h(($_SESSION["prenom"] ?? "") . " " . ($_SESSION["nom"] ?? "")) ?>
                </button>

                <ul class="dropdown-menu dropdown-menu-end">
                    <li>
                        <a class="dropdown-item" href="profil.php">
                            <i class="bi bi-person me-2"></i> Mon profil
                        </a>
                    </li>

                    <li>
                        <a class="dropdown-item" href="modifier_mot_de_passe.php">
                            <i class="bi bi-key me-2"></i> Modifier mon mot de passe
                        </a>
                    </li>

                    <li><hr class="dropdown-divider"></li>

                    <li>
                        <a class="dropdown-item text-danger" href="../auth/logout.php">
                            <i class="bi bi-box-arrow-right me-2"></i> Déconnexion
                        </a>
                    </li>
                </ul>
            </div>

        </div>
    </div>
</nav>

<!-- =====================================================
     CONTENU PRINCIPAL
===================================================== -->

<div class="container-fluid px-3 px-lg-4 py-4">

    <div class="d-flex flex-wrap justify-content-between align-items-center gap-3 mb-4">

        <div>
            <h3 class="page-title mb-1">
                <i class="bi bi-people-fill me-2"></i>
                Gestion des élèves
            </h3>
            <p class="text-muted mb-0">
                Ajouter, modifier, rechercher et gérer les élèves de l'établissement.
            </p>
        </div>

        <button class="btn btn-primary px-4"
                data-bs-toggle="modal"
                data-bs-target="#modalAjouter">
            <i class="bi bi-plus-circle me-2"></i>
            Ajouter un élève
        </button>

    </div>

    <?php if ($message !== ""): ?>
        <div class="alert alert-<?= h($typeMessage) ?> alert-dismissible fade show">
            <?= h($message) ?>
            <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
        </div>
    <?php endif; ?>

    <!-- STATISTIQUES -->

    <div class="row g-3 mb-4">

        <div class="col-md-4">
            <div class="card stat-card">
                <div class="card-body d-flex align-items-center gap-3">
                    <div class="stat-icon bg-primary-subtle text-primary">
                        <i class="bi bi-people-fill"></i>
                    </div>
                    <div>
                        <div class="text-muted small">Total des élèves</div>
                        <h4 class="fw-bold mb-0"><?= number_format($totalInscrits, 0, ",", " ") ?></h4>
                    </div>
                </div>
            </div>
        </div>

        <div class="col-md-4">
            <div class="card stat-card">
                <div class="card-body d-flex align-items-center gap-3">
                    <div class="stat-icon bg-success-subtle text-success">
                        <i class="bi bi-person-check-fill"></i>
                    </div>
                    <div>
                        <div class="text-muted small">Élèves actifs</div>
                        <h4 class="fw-bold mb-0"><?= number_format($totalActifs, 0, ",", " ") ?></h4>
                    </div>
                </div>
            </div>
        </div>

        <div class="col-md-4">
            <div class="card stat-card">
                <div class="card-body d-flex align-items-center gap-3">
                    <div class="stat-icon bg-danger-subtle text-danger">
                        <i class="bi bi-person-x-fill"></i>
                    </div>
                    <div>
                        <div class="text-muted small">Élèves inactifs</div>
                        <h4 class="fw-bold mb-0"><?= number_format($totalInactifs, 0, ",", " ") ?></h4>
                    </div>
                </div>
            </div>
        </div>

    </div>

    <!-- RECHERCHE ET FILTRES -->

    <div class="card main-card mb-4">
        <div class="card-body">

            <form method="GET" action="eleves.php" class="row g-3 align-items-end">

                <div class="col-md-5">
                    <label class="form-label">Rechercher un élève</label>
                    <div class="input-group">
                        <span class="input-group-text">
                            <i class="bi bi-search"></i>
                        </span>
                        <input type="text"
                               name="recherche"
                               class="form-control"
                               placeholder="Nom, prénom ou matricule..."
                               value="<?= h($recherche) ?>">
                    </div>
                </div>

                <div class="col-md-4">
                    <label class="form-label">Filtrer par classe</label>
                    <select name="classe_id" class="form-select">
                        <option value="0">Toutes les classes</option>

                        <?php foreach ($classes as $classe): ?>
                            <option value="<?= (int)$classe["id"] ?>"
                                <?= $classeFiltre === (int)$classe["id"] ? "selected" : "" ?>>
                                <?= h($classe["nom"]) ?>
                                <?= !empty($classe["niveau"]) ? " - " . h($classe["niveau"]) : "" ?>
                                <?= !empty($classe["annee_scolaire"]) ? " (" . h($classe["annee_scolaire"]) . ")" : "" ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <div class="col-md-3 d-flex gap-2">
                    <button type="submit" class="btn btn-primary flex-grow-1">
                        <i class="bi bi-search me-1"></i> Rechercher
                    </button>

                    <a href="eleves.php" class="btn btn-outline-secondary" title="Réinitialiser">
                        <i class="bi bi-arrow-counterclockwise"></i>
                    </a>
                </div>

            </form>

        </div>
    </div>

    <!-- TABLEAU DES ÉLÈVES -->

    <div class="card main-card">

        <div class="card-header bg-white py-3 d-flex flex-wrap justify-content-between gap-2">
            <h5 class="mb-0 fw-bold">
                <i class="bi bi-list-ul me-2"></i> Liste des élèves
            </h5>

            <span class="badge bg-primary">
                <?= $totalElevesFiltres ?> résultat(s)
            </span>
        </div>

        <div class="card-body">

            <div class="table-responsive">

                <table class="table table-hover table-bordered align-middle">

                    <thead>
                        <tr>
                            <th>N°</th>
                            <th>Matricule</th>
                            <th>Nom et prénom</th>
                            <th>Sexe</th>
                            <th>Classe</th>
                            <th>Téléphone parent</th>
                            <th>Date inscription</th>
                            <th>Statut</th>
                            <th class="text-center">Actions</th>
                        </tr>
                    </thead>

                    <tbody>

                    <?php if (empty($eleves)): ?>

                        <tr>
                            <td colspan="9" class="text-center py-5 text-muted">
                                <i class="bi bi-inbox fs-1 d-block mb-2"></i>
                                Aucun élève trouvé.
                            </td>
                        </tr>

                    <?php else: ?>

                        <?php foreach ($eleves as $index => $eleve): ?>

                            <tr>
                                <td><?= $debut + $index + 1 ?></td>

                                <td>
                                    <span class="fw-semibold text-primary">
                                        <?= h($eleve["matricule"]) ?>
                                    </span>
                                </td>

                                <td>
                                    <strong>
                                        <?= h($eleve["nom"] . " " . $eleve["prenom"]) ?>
                                    </strong>
                                </td>

                                <td><?= h($eleve["sexe"]) ?></td>

                                <td>
                                    <?= h($eleve["nom_classe"] ?? "Non attribuée") ?>
                                    <?php if (!empty($eleve["niveau_classe"])): ?>
                                        <br>
                                        <small class="text-muted">
                                            <?= h($eleve["niveau_classe"]) ?>
                                        </small>
                                    <?php endif; ?>
                                </td>

                                <td><?= h($eleve["telephone_parent"] ?? "—") ?></td>

                                <td>
                                    <?= !empty($eleve["date_inscription"])
                                        ? date("d/m/Y", strtotime($eleve["date_inscription"]))
                                        : "—" ?>
                                </td>

                                <td>
                                    <?php if (($eleve["statut"] ?? "") === "actif"): ?>
                                        <span class="badge bg-success">Actif</span>
                                    <?php else: ?>
                                        <span class="badge bg-danger">Inactif</span>
                                    <?php endif; ?>
                                </td>

                                <td class="text-center text-nowrap">

                                    <button type="button"
                                            class="btn btn-sm btn-outline-primary"
                                            data-bs-toggle="modal"
                                            data-bs-target="#modalModifier<?= (int)$eleve["id"] ?>"
                                            title="Modifier">
                                        <i class="bi bi-pencil-square"></i>
                                    </button>

                                    <button type="button"
                                            class="btn btn-sm btn-outline-danger"
                                            data-bs-toggle="modal"
                                            data-bs-target="#modalSupprimer<?= (int)$eleve["id"] ?>"
                                            title="Supprimer">
                                        <i class="bi bi-trash"></i>
                                    </button>

                                </td>
                            </tr>

                        <?php endforeach; ?>

                    <?php endif; ?>

                    </tbody>
                </table>

            </div>

            <!-- PAGINATION -->

            <?php if ($totalPages > 1): ?>

                <nav class="mt-4">
                    <ul class="pagination justify-content-center flex-wrap">

                        <li class="page-item <?= $page <= 1 ? "disabled" : "" ?>">
                            <a class="page-link"
                               href="<?= h(lienPage(max(1, $page - 1), $paramsPagination)) ?>">
                                Précédent
                            </a>
                        </li>

                        <?php for ($i = 1; $i <= $totalPages; $i++): ?>

                            <li class="page-item <?= $page === $i ? "active" : "" ?>">
                                <a class="page-link"
                                   href="<?= h(lienPage($i, $paramsPagination)) ?>">
                                    <?= $i ?>
                                </a>
                            </li>

                        <?php endfor; ?>

                        <li class="page-item <?= $page >= $totalPages ? "disabled" : "" ?>">
                            <a class="page-link"
                               href="<?= h(lienPage(min($totalPages, $page + 1), $paramsPagination)) ?>">
                                Suivant
                            </a>
                        </li>

                    </ul>
                </nav>

            <?php endif; ?>

            <div class="text-muted small text-center">
                Affichage de <?= count($eleves) ?> élève(s) sur <?= $totalElevesFiltres ?> résultat(s).
                Page <?= $page ?> sur <?= $totalPages ?>.
            </div>

        </div>
    </div>

</div>

<!-- =====================================================
     MODAL AJOUTER UN ÉLÈVE
===================================================== -->

<div class="modal fade" id="modalAjouter" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-xl modal-dialog-centered modal-dialog-scrollable">

        <div class="modal-content">

            <div class="modal-header">
                <h5 class="modal-title">
                    <i class="bi bi-person-plus-fill me-2"></i>
                    Ajouter un nouvel élève
                </h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>

            <form method="POST" action="eleves.php">

                <input type="hidden" name="csrf_token" value="<?= h($_SESSION["csrf_token"]) ?>">

                <div class="modal-body">

                    <div class="alert alert-info">
                        <i class="bi bi-info-circle me-2"></i>
                        Le matricule de l'élève sera généré automatiquement lors de son enregistrement.
                    </div>

                    <div class="row g-3">

                        <div class="col-md-6">
                            <label class="form-label">Nom <span class="required">*</span></label>
                            <input type="text" name="nom" class="form-control" required>
                        </div>

                        <div class="col-md-6">
                            <label class="form-label">Prénom <span class="required">*</span></label>
                            <input type="text" name="prenom" class="form-control" required>
                        </div>

                        <div class="col-md-4">
                            <label class="form-label">Sexe <span class="required">*</span></label>
                            <select name="sexe" class="form-select" required>
                                <option value="">Choisir...</option>
                                <option value="Masculin">Masculin</option>
                                <option value="Feminin">Féminin</option>
                            </select>
                        </div>

                        <div class="col-md-4">
                            <label class="form-label">Date de naissance</label>
                            <input type="date" name="date_naissance" class="form-control">
                        </div>

                        <div class="col-md-4">
                            <label class="form-label">Lieu de naissance</label>
                            <input type="text" name="lieu_naissance" class="form-control">
                        </div>

                        <div class="col-md-6">
                            <label class="form-label">Classe <span class="required">*</span></label>
                            <select name="classe_id" class="form-select" required>
                                <option value="">Sélectionner une classe</option>

                                <?php foreach ($classes as $classe): ?>
                                    <option value="<?= (int)$classe["id"] ?>">
                                        <?= h($classe["nom"]) ?>
                                        <?= !empty($classe["niveau"]) ? " - " . h($classe["niveau"]) : "" ?>
                                        <?= !empty($classe["annee_scolaire"]) ? " (" . h($classe["annee_scolaire"]) . ")" : "" ?>
                                    </option>
                                <?php endforeach; ?>

                            </select>
                        </div>

                        <div class="col-md-6">
                            <label class="form-label">Date d'inscription <span class="required">*</span></label>
                            <input type="date"
                                   name="date_inscription"
                                   class="form-control"
                                   value="<?= date("Y-m-d") ?>"
                                   required>
                        </div>

                        <div class="col-md-6">
                            <label class="form-label">Nom du parent / tuteur</label>
                            <input type="text" name="nom_parent" class="form-control">
                        </div>

                        <div class="col-md-6">
                            <label class="form-label">Téléphone du parent</label>
                            <input type="tel" name="telephone_parent" class="form-control">
                        </div>

                        <div class="col-md-8">
                            <label class="form-label">Adresse</label>
                            <input type="text" name="adresse" class="form-control">
                        </div>

                        <div class="col-md-4">
                            <label class="form-label">Statut</label>
                            <select name="statut" class="form-select">
                                <option value="actif" selected>Actif</option>
                                <option value="inactif">Inactif</option>
                            </select>
                        </div>

                    </div>
                </div>

                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">
                        Annuler
                    </button>

                    <button type="submit" name="ajouter_eleve" class="btn btn-primary">
                        <i class="bi bi-save me-1"></i>
                        Enregistrer l'élève
                    </button>
                </div>

            </form>

        </div>
    </div>
</div>

<!-- =====================================================
     MODALS MODIFICATION ET SUPPRESSION
===================================================== -->

<?php foreach ($eleves as $eleve): ?>

    <!-- MODIFIER -->

    <div class="modal fade"
         id="modalModifier<?= (int)$eleve["id"] ?>"
         tabindex="-1"
         aria-hidden="true">

        <div class="modal-dialog modal-xl modal-dialog-centered modal-dialog-scrollable">

            <div class="modal-content">

                <div class="modal-header">
                    <h5 class="modal-title">
                        <i class="bi bi-pencil-square me-2"></i>
                        Modifier l'élève
                    </h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>

                <form method="POST" action="eleves.php">

                    <input type="hidden" name="csrf_token" value="<?= h($_SESSION["csrf_token"]) ?>">
                    <input type="hidden" name="id" value="<?= (int)$eleve["id"] ?>">

                    <div class="modal-body">

                        <div class="alert alert-light border">
                            <strong>Matricule :</strong>
                            <span class="text-primary"><?= h($eleve["matricule"]) ?></span>
                            <br>
                            <small class="text-muted">Le matricule ne peut pas être modifié.</small>
                        </div>

                        <div class="row g-3">

                            <div class="col-md-6">
                                <label class="form-label">Nom <span class="required">*</span></label>
                                <input type="text" name="nom" class="form-control"
                                       value="<?= h($eleve["nom"]) ?>" required>
                            </div>

                            <div class="col-md-6">
                                <label class="form-label">Prénom <span class="required">*</span></label>
                                <input type="text" name="prenom" class="form-control"
                                       value="<?= h($eleve["prenom"]) ?>" required>
                            </div>

                            <div class="col-md-4">
                                <label class="form-label">Sexe <span class="required">*</span></label>
                                <select name="sexe" class="form-select" required>
                                    <option value="Masculin"
                                        <?= ($eleve["sexe"] ?? "") === "Masculin" ? "selected" : "" ?>>
                                        Masculin
                                    </option>
                                    <option value="Feminin"
                                        <?= ($eleve["sexe"] ?? "") === "Feminin" ? "selected" : "" ?>>
                                        Féminin
                                    </option>
                                </select>
                            </div>

                            <div class="col-md-4">
                                <label class="form-label">Date de naissance</label>
                                <input type="date" name="date_naissance" class="form-control"
                                       value="<?= h($eleve["date_naissance"] ?? "") ?>">
                            </div>

                            <div class="col-md-4">
                                <label class="form-label">Lieu de naissance</label>
                                <input type="text" name="lieu_naissance" class="form-control"
                                       value="<?= h($eleve["lieu_naissance"] ?? "") ?>">
                            </div>

                            <div class="col-md-6">
                                <label class="form-label">Classe <span class="required">*</span></label>
                                <select name="classe_id" class="form-select" required>

                                    <option value="">Sélectionner une classe</option>

                                    <?php foreach ($classes as $classe): ?>
                                        <option value="<?= (int)$classe["id"] ?>"
                                            <?= (int)$eleve["classe_id"] === (int)$classe["id"] ? "selected" : "" ?>>
                                            <?= h($classe["nom"]) ?>
                                            <?= !empty($classe["niveau"]) ? " - " . h($classe["niveau"]) : "" ?>
                                            <?= !empty($classe["annee_scolaire"]) ? " (" . h($classe["annee_scolaire"]) . ")" : "" ?>
                                        </option>
                                    <?php endforeach; ?>

                                </select>
                            </div>

                            <div class="col-md-6">
                                <label class="form-label">Date d'inscription <span class="required">*</span></label>
                                <input type="date" name="date_inscription" class="form-control"
                                       value="<?= h($eleve["date_inscription"] ?? "") ?>" required>
                            </div>

                            <div class="col-md-6">
                                <label class="form-label">Nom du parent / tuteur</label>
                                <input type="text" name="nom_parent" class="form-control"
                                       value="<?= h($eleve["nom_parent"] ?? "") ?>">
                            </div>

                            <div class="col-md-6">
                                <label class="form-label">Téléphone du parent</label>
                                <input type="tel" name="telephone_parent" class="form-control"
                                       value="<?= h($eleve["telephone_parent"] ?? "") ?>">
                            </div>

                            <div class="col-md-8">
                                <label class="form-label">Adresse</label>
                                <input type="text" name="adresse" class="form-control"
                                       value="<?= h($eleve["adresse"] ?? "") ?>">
                            </div>

                            <div class="col-md-4">
                                <label class="form-label">Statut</label>
                                <select name="statut" class="form-select">
                                    <option value="actif"
                                        <?= ($eleve["statut"] ?? "") === "actif" ? "selected" : "" ?>>
                                        Actif
                                    </option>
                                    <option value="inactif"
                                        <?= ($eleve["statut"] ?? "") === "inactif" ? "selected" : "" ?>>
                                        Inactif
                                    </option>
                                </select>
                            </div>

                        </div>

                    </div>

                    <div class="modal-footer">
                        <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">
                            Annuler
                        </button>

                        <button type="submit" name="modifier_eleve" class="btn btn-primary">
                            <i class="bi bi-save me-1"></i>
                            Enregistrer les modifications
                        </button>
                    </div>

                </form>

            </div>
        </div>
    </div>

    <!-- SUPPRIMER -->

    <div class="modal fade"
         id="modalSupprimer<?= (int)$eleve["id"] ?>"
         tabindex="-1"
         aria-hidden="true">

        <div class="modal-dialog modal-dialog-centered">

            <div class="modal-content">

                <div class="modal-header bg-danger">
                    <h5 class="modal-title">
                        <i class="bi bi-exclamation-triangle me-2"></i>
                        Confirmation de suppression
                    </h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>

                <form method="POST" action="eleves.php">

                    <input type="hidden" name="csrf_token" value="<?= h($_SESSION["csrf_token"]) ?>">
                    <input type="hidden" name="id" value="<?= (int)$eleve["id"] ?>">

                    <div class="modal-body">

                        <p>Voulez-vous vraiment supprimer cet élève ?</p>

                        <div class="alert alert-warning mb-0">
                            <strong><?= h($eleve["nom"] . " " . $eleve["prenom"]) ?></strong>
                            <br>
                            Matricule : <?= h($eleve["matricule"]) ?>
                            <br>
                            <small>
                                Un élève ayant des paiements enregistrés ne pourra pas être supprimé.
                            </small>
                        </div>

                    </div>

                    <div class="modal-footer">
                        <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">
                            Annuler
                        </button>

                        <button type="submit" name="supprimer_eleve" class="btn btn-danger">
                            <i class="bi bi-trash me-1"></i>
                            Confirmer la suppression
                        </button>
                    </div>

                </form>

            </div>
        </div>
    </div>

<?php endforeach; ?>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>

</body>
</html>
