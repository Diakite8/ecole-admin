
<?php

require_once "../includes/auth.php";
require_once "../config/database.php";

/* =========================================================
   1. AUTORISATIONS
========================================================= */

if (function_exists("exigerUnDesRoles")) {
    exigerUnDesRoles(["administrateur", "secretaire"]);
} else {
    exigerConnexion();

    $role = $_SESSION["role"] ?? "";

    if (!in_array($role, ["administrateur", "secretaire"], true)) {
        http_response_code(403);
        exit("Accès refusé.");
    }
}

/* =========================================================
   2. FONCTIONS
========================================================= */

function e($valeur)
{
    return htmlspecialchars(
        (string) $valeur,
        ENT_QUOTES,
        "UTF-8"
    );
}

function redirectionClasses($message, $type = "success")
{
    header(
        "Location: classes.php?message="
        . urlencode($message)
        . "&type="
        . urlencode($type)
    );
    exit;
}

function verifierCsrfClasses()
{
    $token = $_POST["csrf_token"] ?? "";

    if (
        !is_string($token)
        || empty($_SESSION["csrf_classes"])
        || !hash_equals($_SESSION["csrf_classes"], $token)
    ) {
        http_response_code(403);
        exit("Erreur de sécurité : formulaire invalide. Rechargez la page.");
    }
}

function montantValide($montant)
{
    return $montant !== ""
        && is_numeric($montant)
        && is_finite((float) $montant)
        && (float) $montant >= 0;
}

function paginationUrlClasses($page, $recherche)
{
    return "?page=" . (int) $page
        . "&recherche=" . urlencode($recherche);
}

/* =========================================================
   3. CONFIGURATION CSRF
========================================================= */

if (empty($_SESSION["csrf_classes"])) {
    $_SESSION["csrf_classes"] = bin2hex(random_bytes(32));
}

$csrf_token = $_SESSION["csrf_classes"];

/* =========================================================
   4. MESSAGES
========================================================= */

$message = $_GET["message"] ?? "";

$types_autorises = [
    "success",
    "danger",
    "warning",
    "info"
];

$type_message = $_GET["type"] ?? "info";

if (!in_array($type_message, $types_autorises, true)) {
    $type_message = "info";
}

/* =========================================================
   5. AJOUTER UNE CLASSE
========================================================= */

if (
    $_SERVER["REQUEST_METHOD"] === "POST"
    && isset($_POST["ajouter_classe"])
) {
    verifierCsrfClasses();

    $nom = trim($_POST["nom"] ?? "");
    $niveau = trim($_POST["niveau"] ?? "");
    $frais = trim($_POST["frais_scolarite"] ?? "");

    $annee_id = filter_var(
        $_POST["annee_scolaire_id"] ?? null,
        FILTER_VALIDATE_INT
    );

    if (
        $nom === ""
        || $niveau === ""
        || !montantValide($frais)
        || !$annee_id
        || $annee_id <= 0
    ) {
        redirectionClasses(
            "Veuillez remplir correctement tous les champs.",
            "danger"
        );
    }

    if (
        mb_strlen($nom) > 100
        || mb_strlen($niveau) > 100
    ) {
        redirectionClasses(
            "Le nom et le niveau ne doivent pas dépasser 100 caractères.",
            "danger"
        );
    }

    try {
        $pdo->beginTransaction();

        // Vérifier l'année scolaire
        $stmt = $pdo->prepare("
            SELECT id
            FROM annees_scolaires
            WHERE id = ?
        ");
        $stmt->execute([$annee_id]);

        if (!$stmt->fetch()) {
            $pdo->rollBack();

            redirectionClasses(
                "L'année scolaire sélectionnée n'existe pas.",
                "danger"
            );
        }

        // Vérifier les doublons
        $stmt = $pdo->prepare("
            SELECT id
            FROM classes
            WHERE nom = ?
            AND annee_scolaire_id = ?
            LIMIT 1
        ");

        $stmt->execute([$nom, $annee_id]);

        if ($stmt->fetch()) {
            $pdo->rollBack();

            redirectionClasses(
                "Cette classe existe déjà pour cette année scolaire.",
                "warning"
            );
        }

        // Insertion
        $stmt = $pdo->prepare("
            INSERT INTO classes (
                nom,
                niveau,
                frais_scolarite,
                annee_scolaire_id
            )
            VALUES (?, ?, ?, ?)
        ");

        $stmt->execute([
            $nom,
            $niveau,
            $frais,
            $annee_id
        ]);

        $pdo->commit();

        redirectionClasses(
            "Classe ajoutée avec succès.",
            "success"
        );

    } catch (PDOException $ex) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }

        error_log("Ajout classe : " . $ex->getMessage());

        redirectionClasses(
            "Erreur lors de l'ajout de la classe.",
            "danger"
        );
    }
}

/* =========================================================
   6. MODIFIER UNE CLASSE
========================================================= */

if (
    $_SERVER["REQUEST_METHOD"] === "POST"
    && isset($_POST["modifier_classe"])
) {
    verifierCsrfClasses();

    $id = filter_var(
        $_POST["id"] ?? null,
        FILTER_VALIDATE_INT
    );

    $nom = trim($_POST["nom"] ?? "");
    $niveau = trim($_POST["niveau"] ?? "");
    $frais = trim($_POST["frais_scolarite"] ?? "");

    $annee_id = filter_var(
        $_POST["annee_scolaire_id"] ?? null,
        FILTER_VALIDATE_INT
    );

    if (
        !$id || $id <= 0
        || $nom === ""
        || $niveau === ""
        || !montantValide($frais)
        || !$annee_id
        || $annee_id <= 0
    ) {
        redirectionClasses(
            "Veuillez remplir correctement tous les champs.",
            "danger"
        );
    }

    if (
        mb_strlen($nom) > 100
        || mb_strlen($niveau) > 100
    ) {
        redirectionClasses(
            "Le nom et le niveau ne doivent pas dépasser 100 caractères.",
            "danger"
        );
    }

    try {
        // Vérifier la classe
        $stmt = $pdo->prepare("
            SELECT id
            FROM classes
            WHERE id = ?
        ");
        $stmt->execute([$id]);

        if (!$stmt->fetch()) {
            redirectionClasses(
                "Cette classe n'existe pas.",
                "danger"
            );
        }

        // Vérifier l'année scolaire
        $stmt = $pdo->prepare("
            SELECT id
            FROM annees_scolaires
            WHERE id = ?
        ");
        $stmt->execute([$annee_id]);

        if (!$stmt->fetch()) {
            redirectionClasses(
                "L'année scolaire sélectionnée n'existe pas.",
                "danger"
            );
        }

        // Vérifier les doublons
        $stmt = $pdo->prepare("
            SELECT id
            FROM classes
            WHERE nom = ?
            AND annee_scolaire_id = ?
            AND id != ?
            LIMIT 1
        ");

        $stmt->execute([
            $nom,
            $annee_id,
            $id
        ]);

        if ($stmt->fetch()) {
            redirectionClasses(
                "Une autre classe porte déjà ce nom pour cette année scolaire.",
                "warning"
            );
        }

        // Vérifier si des élèves ou des paiements sont liés
        $stmt = $pdo->prepare("
            SELECT COUNT(*)
            FROM eleves
            WHERE classe_id = ?
        ");
        $stmt->execute([$id]);

        $nombre_eleves = (int) $stmt->fetchColumn();

        // Si la classe contient des élèves, éviter de changer son année
        $stmt = $pdo->prepare("
            SELECT annee_scolaire_id
            FROM classes
            WHERE id = ?
        ");
        $stmt->execute([$id]);

        $ancienne_annee = (int) $stmt->fetchColumn();

        if (
            $nombre_eleves > 0
            && $ancienne_annee !== (int) $annee_id
        ) {
            redirectionClasses(
                "Impossible de changer l'année scolaire : cette classe contient déjà des élèves. Créez une nouvelle classe pour la nouvelle année.",
                "warning"
            );
        }

        // Mise à jour
        $stmt = $pdo->prepare("
            UPDATE classes
            SET
                nom = ?,
                niveau = ?,
                frais_scolarite = ?,
                annee_scolaire_id = ?
            WHERE id = ?
        ");

        $stmt->execute([
            $nom,
            $niveau,
            $frais,
            $annee_id,
            $id
        ]);

        redirectionClasses(
            "Classe modifiée avec succès.",
            "success"
        );

    } catch (PDOException $ex) {
        error_log("Modification classe : " . $ex->getMessage());

        redirectionClasses(
            "Erreur lors de la modification de la classe.",
            "danger"
        );
    }
}

/* =========================================================
   7. SUPPRIMER UNE CLASSE
========================================================= */

if (
    $_SERVER["REQUEST_METHOD"] === "POST"
    && isset($_POST["supprimer_classe"])
) {
    verifierCsrfClasses();

    $id = filter_var(
        $_POST["id"] ?? null,
        FILTER_VALIDATE_INT
    );

    if (!$id || $id <= 0) {
        redirectionClasses(
            "Identifiant de classe invalide.",
            "danger"
        );
    }

    try {
        $stmt = $pdo->prepare("
            SELECT id
            FROM classes
            WHERE id = ?
        ");
        $stmt->execute([$id]);

        if (!$stmt->fetch()) {
            redirectionClasses(
                "Cette classe n'existe pas.",
                "danger"
            );
        }

        // Vérifier les élèves
        $stmt = $pdo->prepare("
            SELECT COUNT(*)
            FROM eleves
            WHERE classe_id = ?
        ");
        $stmt->execute([$id]);

        $nombre_eleves = (int) $stmt->fetchColumn();

        if ($nombre_eleves > 0) {
            redirectionClasses(
                "Suppression impossible : "
                . $nombre_eleves
                . " élève(s) sont encore inscrits dans cette classe.",
                "danger"
            );
        }

        // Vérifier les paiements liés aux élèves de cette classe
        $stmt = $pdo->prepare("
            SELECT COUNT(*)
            FROM paiements p
            INNER JOIN eleves e ON e.id = p.eleve_id
            WHERE e.classe_id = ?
        ");
        $stmt->execute([$id]);

        $nombre_paiements = (int) $stmt->fetchColumn();

        if ($nombre_paiements > 0) {
            redirectionClasses(
                "Suppression impossible : des paiements sont associés à des élèves de cette classe.",
                "danger"
            );
        }

        $stmt = $pdo->prepare("
            DELETE FROM classes
            WHERE id = ?
        ");
        $stmt->execute([$id]);

        redirectionClasses(
            "Classe supprimée avec succès.",
            "success"
        );

    } catch (PDOException $ex) {
        error_log("Suppression classe : " . $ex->getMessage());

        redirectionClasses(
            "Erreur lors de la suppression de la classe.",
            "danger"
        );
    }
}

/* =========================================================
   8. RÉCUPÉRER LES ANNÉES SCOLAIRES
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

$annees_scolaires = $stmt->fetchAll(PDO::FETCH_ASSOC);

/* =========================================================
   9. RECHERCHE
========================================================= */

$recherche = trim($_GET["recherche"] ?? "");

if (mb_strlen($recherche) > 100) {
    $recherche = mb_substr($recherche, 0, 100);
}

/* =========================================================
   10. PAGINATION
========================================================= */

$par_page = 10;

$page = filter_var(
    $_GET["page"] ?? 1,
    FILTER_VALIDATE_INT
);

if (!$page || $page < 1) {
    $page = 1;
}

/* =========================================================
   11. COMPTER LES CLASSES
========================================================= */

if ($recherche !== "") {
    $stmt = $pdo->prepare("
        SELECT COUNT(*)
        FROM classes c
        INNER JOIN annees_scolaires a
            ON c.annee_scolaire_id = a.id
        WHERE
            c.nom LIKE :recherche1
            OR c.niveau LIKE :recherche2
            OR a.libelle LIKE :recherche3
    ");

    $mot = "%" . $recherche . "%";

    $stmt->execute([
        "recherche1" => $mot,
        "recherche2" => $mot,
        "recherche3" => $mot
    ]);

} else {
    $stmt = $pdo->query("
        SELECT COUNT(*)
        FROM classes
    ");
}

$total_classes = (int) $stmt->fetchColumn();

$total_pages = max(
    1,
    (int) ceil($total_classes / $par_page)
);

$page = min($page, $total_pages);

$debut = ($page - 1) * $par_page;

/* =========================================================
   12. RÉCUPÉRER LES CLASSES
========================================================= */

$sql_classes = "
    SELECT
        c.id,
        c.nom,
        c.niveau,
        c.frais_scolarite,
        c.annee_scolaire_id,
        a.libelle AS annee_scolaire,
        a.statut AS statut_annee,
        COUNT(e.id) AS nombre_eleves
    FROM classes c
    INNER JOIN annees_scolaires a
        ON c.annee_scolaire_id = a.id
    LEFT JOIN eleves e
        ON e.classe_id = c.id
";

if ($recherche !== "") {
    $sql_classes .= "
        WHERE
            c.nom LIKE :recherche1
            OR c.niveau LIKE :recherche2
            OR a.libelle LIKE :recherche3
    ";
}

$sql_classes .= "
    GROUP BY
        c.id,
        c.nom,
        c.niveau,
        c.frais_scolarite,
        c.annee_scolaire_id,
        a.libelle,
        a.statut
    ORDER BY c.id DESC
    LIMIT :debut, :limite
";

$stmt = $pdo->prepare($sql_classes);

if ($recherche !== "") {
    $mot = "%" . $recherche . "%";

    $stmt->bindValue(":recherche1", $mot, PDO::PARAM_STR);
    $stmt->bindValue(":recherche2", $mot, PDO::PARAM_STR);
    $stmt->bindValue(":recherche3", $mot, PDO::PARAM_STR);
}

$stmt->bindValue(":debut", $debut, PDO::PARAM_INT);
$stmt->bindValue(":limite", $par_page, PDO::PARAM_INT);

$stmt->execute();

$classes = $stmt->fetchAll(PDO::FETCH_ASSOC);

?>

<!DOCTYPE html>
<html lang="fr">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">

    <title>Gestion des classes - Gestion Scolaire</title>

    <link
        href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css"
        rel="stylesheet"
    >

    <link
        rel="stylesheet"
        href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css"
    >

    <link rel="stylesheet" href="../assets/css/style.css">

    <style>
        body {
            background: #f4f6f9;
        }

        .page-title {
            font-weight: 700;
        }

        .class-icon {
            width: 44px;
            height: 44px;
            display: flex;
            align-items: center;
            justify-content: center;
            border-radius: 10px;
            font-size: 1.3rem;
        }

        .card {
            border: 0;
            border-radius: 12px;
        }

        .table th {
            white-space: nowrap;
        }

        .modal-content {
            border: 0;
            border-radius: 14px;
            overflow: hidden;
        }

        .form-control,
        .form-select {
            min-height: 44px;
        }

        .input-group-text {
            min-width: 44px;
            justify-content: center;
        }
    </style>
</head>

<body>

<!-- NAVBAR -->

<nav class="navbar navbar-dark bg-primary shadow-sm">
    <div class="container-fluid">

        <a href="dashboard.php" class="navbar-brand fw-bold">
            <i class="bi bi-building me-2"></i>
            Gestion Scolaire
        </a>

        <div class="dropdown">
            <button
                class="btn btn-primary dropdown-toggle"
                data-bs-toggle="dropdown"
                type="button"
            >
                <i class="bi bi-person-circle me-1"></i>
                <?= e($_SESSION["prenom"] ?? "") ?>
                <?= e($_SESSION["nom"] ?? "") ?>
            </button>

            <ul class="dropdown-menu dropdown-menu-end">

                <li>
                    <a class="dropdown-item" href="dashboard.php">
                        <i class="bi bi-speedometer2 me-2"></i>
                        Tableau de bord
                    </a>
                </li>

                <li>
                    <a class="dropdown-item" href="eleves.php">
                        <i class="bi bi-people me-2"></i>
                        Gestion des élèves
                    </a>
                </li>

                <li>
                    <a class="dropdown-item active" href="classes.php">
                        <i class="bi bi-mortarboard me-2"></i>
                        Gestion des classes
                    </a>
                </li>

                <?php if (($_SESSION["role"] ?? "") === "administrateur"): ?>
                    <li>
                        <a class="dropdown-item" href="annees_scolaires.php">
                            <i class="bi bi-calendar3 me-2"></i>
                            Années scolaires
                        </a>
                    </li>

                    <li>
                        <a class="dropdown-item" href="utilisateurs.php">
                            <i class="bi bi-person-gear me-2"></i>
                            Utilisateurs
                        </a>
                    </li>
                <?php endif; ?>

                <li>
                    <a class="dropdown-item" href="modifier_mot_de_passe.php">
                        <i class="bi bi-key me-2"></i>
                        Modifier mon mot de passe
                    </a>
                </li>

                <li><hr class="dropdown-divider"></li>

                <li>
                    <a class="dropdown-item text-danger" href="../auth/logout.php">
                        <i class="bi bi-box-arrow-right me-2"></i>
                        Déconnexion
                    </a>
                </li>

            </ul>
        </div>
    </div>
</nav>

<!-- CONTENU -->

<div class="container-fluid py-4">

    <div class="d-flex flex-wrap justify-content-between align-items-center gap-3 mb-4">

        <div>
            <h2 class="page-title mb-1">
                <i class="bi bi-mortarboard-fill text-primary me-2"></i>
                Gestion des classes
            </h2>

            <p class="text-muted mb-0">
                Gérez les classes, les niveaux, les frais et les années scolaires.
            </p>
        </div>

        <button
            class="btn btn-primary px-4"
            type="button"
            data-bs-toggle="modal"
            data-bs-target="#modalAjouter"
        >
            <i class="bi bi-plus-circle me-2"></i>
            Ajouter une classe
        </button>

    </div>

    <!-- MESSAGE -->

    <?php if ($message !== ""): ?>
        <div class="alert alert-<?= e($type_message) ?> alert-dismissible fade show shadow-sm">
            <i class="bi bi-info-circle-fill me-2"></i>
            <?= e($message) ?>

            <button
                type="button"
                class="btn-close"
                data-bs-dismiss="alert"
            ></button>
        </div>
    <?php endif; ?>

    <!-- RECHERCHE -->

    <div class="card shadow-sm mb-4">
        <div class="card-body">

            <form method="GET" action="classes.php" class="row g-2">

                <div class="col-md-10">
                    <div class="input-group">

                        <span class="input-group-text">
                            <i class="bi bi-search"></i>
                        </span>

                        <input
                            type="text"
                            name="recherche"
                            class="form-control"
                            placeholder="Rechercher une classe, un niveau ou une année..."
                            value="<?= e($recherche) ?>"
                        >
                    </div>
                </div>

                <div class="col-md-2 d-grid">
                    <button class="btn btn-primary">
                        <i class="bi bi-search me-1"></i>
                        Rechercher
                    </button>
                </div>

            </form>

        </div>
    </div>

    <!-- TABLEAU -->

    <div class="card shadow-sm">

        <div class="card-header bg-white py-3">
            <div class="d-flex justify-content-between align-items-center">

                <h5 class="fw-bold mb-0">
                    <i class="bi bi-list-ul me-2"></i>
                    Liste des classes
                </h5>

                <span class="badge bg-primary rounded-pill">
                    <?= $total_classes ?> classe(s)
                </span>

            </div>
        </div>

        <div class="card-body p-0">

            <div class="table-responsive">

                <table class="table table-hover align-middle mb-0">

                    <thead class="table-light">
                        <tr>
                            <th class="ps-3">N°</th>
                            <th>Classe</th>
                            <th>Niveau</th>
                            <th>Frais de scolarité</th>
                            <th>Année scolaire</th>
                            <th>Élèves</th>
                            <th>Statut année</th>
                            <th class="text-center">Actions</th>
                        </tr>
                    </thead>

                    <tbody>

                    <?php if (!empty($classes)): ?>

                        <?php foreach ($classes as $classe): ?>

                            <tr>

                                <td class="ps-3">
                                    <?= (int) $classe["id"] ?>
                                </td>

                                <td>
                                    <div class="d-flex align-items-center gap-2">
                                        <div class="class-icon bg-primary-subtle text-primary">
                                            <i class="bi bi-mortarboard-fill"></i>
                                        </div>

                                        <strong>
                                            <?= e($classe["nom"]) ?>
                                        </strong>
                                    </div>
                                </td>

                                <td>
                                    <span class="badge bg-info text-dark">
                                        <?= e($classe["niveau"]) ?>
                                    </span>
                                </td>

                                <td>
                                    <strong>
                                        <?= number_format(
                                            (float) $classe["frais_scolarite"],
                                            0,
                                            ",",
                                            " "
                                        ) ?> FCFA
                                    </strong>
                                </td>

                                <td>
                                    <i class="bi bi-calendar3 text-primary me-1"></i>
                                    <?= e($classe["annee_scolaire"]) ?>
                                </td>

                                <td>
                                    <span class="badge bg-secondary">
                                        <i class="bi bi-people-fill me-1"></i>
                                        <?= (int) $classe["nombre_eleves"] ?>
                                    </span>
                                </td>

                                <td>
                                    <?php if ($classe["statut_annee"] === "active"): ?>
                                        <span class="badge bg-success">
                                            <i class="bi bi-check-circle me-1"></i>
                                            Active
                                        </span>
                                    <?php else: ?>
                                        <span class="badge bg-secondary">
                                            <i class="bi bi-archive me-1"></i>
                                            Inactive
                                        </span>
                                    <?php endif; ?>
                                </td>

                                <td class="text-center">

                                    <button
                                        type="button"
                                        class="btn btn-sm btn-warning"
                                        data-bs-toggle="modal"
                                        data-bs-target="#modalModifier<?= (int) $classe["id"] ?>"
                                        title="Modifier"
                                    >
                                        <i class="bi bi-pencil-square"></i>
                                    </button>

                                    <?php if (($_SESSION["role"] ?? "") === "administrateur"): ?>

                                        <form
                                            method="POST"
                                            action="classes.php"
                                            class="d-inline"
                                            onsubmit="return confirm('Voulez-vous vraiment supprimer cette classe ?');"
                                        >
                                            <input
                                                type="hidden"
                                                name="csrf_token"
                                                value="<?= e($csrf_token) ?>"
                                            >

                                            <input
                                                type="hidden"
                                                name="id"
                                                value="<?= (int) $classe["id"] ?>"
                                            >

                                            <button
                                                type="submit"
                                                name="supprimer_classe"
                                                value="1"
                                                class="btn btn-sm btn-danger"
                                                title="Supprimer"
                                            >
                                                <i class="bi bi-trash"></i>
                                            </button>
                                        </form>

                                    <?php endif; ?>

                                </td>

                            </tr>

                        <?php endforeach; ?>

                    <?php else: ?>

                        <tr>
                            <td colspan="8" class="text-center py-5">
                                <i class="bi bi-mortarboard fs-1 text-muted"></i>

                                <p class="text-muted mt-3 mb-0">
                                    Aucune classe trouvée.
                                </p>
                            </td>
                        </tr>

                    <?php endif; ?>

                    </tbody>

                </table>

            </div>
        </div>

        <!-- PAGINATION -->

        <?php if ($total_pages > 1): ?>

            <div class="card-footer bg-white">

                <div class="d-flex justify-content-between align-items-center flex-wrap gap-3">

                    <span class="text-muted small">
                        Page <?= $page ?> sur <?= $total_pages ?>
                    </span>

                    <nav>
                        <ul class="pagination mb-0">

                            <li class="page-item <?= $page <= 1 ? "disabled" : "" ?>">
                                <a
                                    class="page-link"
                                    href="<?= e(paginationUrlClasses(max(1, $page - 1), $recherche)) ?>"
                                >
                                    <i class="bi bi-chevron-left"></i>
                                </a>
                            </li>

                            <?php
                            $premiere_page = max(1, $page - 2);
                            $derniere_page = min($total_pages, $page + 2);
                            ?>

                            <?php for ($i = $premiere_page; $i <= $derniere_page; $i++): ?>

                                <li class="page-item <?= $i === $page ? "active" : "" ?>">
                                    <a
                                        class="page-link"
                                        href="<?= e(paginationUrlClasses($i, $recherche)) ?>"
                                    >
                                        <?= $i ?>
                                    </a>
                                </li>

                            <?php endfor; ?>

                            <li class="page-item <?= $page >= $total_pages ? "disabled" : "" ?>">
                                <a
                                    class="page-link"
                                    href="<?= e(paginationUrlClasses(min($total_pages, $page + 1), $recherche)) ?>"
                                >
                                    <i class="bi bi-chevron-right"></i>
                                </a>
                            </li>

                        </ul>
                    </nav>

                </div>
            </div>

        <?php endif; ?>

    </div>

</div>

<!-- =====================================================
     MODAL AJOUTER
===================================================== -->

<div
    class="modal fade"
    id="modalAjouter"
    tabindex="-1"
    aria-hidden="true"
>
    <div class="modal-dialog modal-lg modal-dialog-centered">

        <div class="modal-content">

            <div class="modal-header bg-primary text-white">

                <div>
                    <h5 class="modal-title fw-bold">
                        <i class="bi bi-plus-circle me-2"></i>
                        Ajouter une classe
                    </h5>

                    <small class="opacity-75">
                        Enregistrer une nouvelle classe scolaire
                    </small>
                </div>

                <button
                    type="button"
                    class="btn-close btn-close-white"
                    data-bs-dismiss="modal"
                ></button>

            </div>

            <form method="POST" action="classes.php">

                <input
                    type="hidden"
                    name="csrf_token"
                    value="<?= e($csrf_token) ?>"
                >

                <input
                    type="hidden"
                    name="ajouter_classe"
                    value="1"
                >

                <div class="modal-body p-4">

                    <div class="row g-4">

                        <div class="col-md-6">
                            <label class="form-label fw-semibold">
                                Nom de la classe *
                            </label>

                            <div class="input-group">
                                <span class="input-group-text">
                                    <i class="bi bi-mortarboard"></i>
                                </span>

                                <input
                                    type="text"
                                    name="nom"
                                    class="form-control"
                                    placeholder="Ex : 6ème A"
                                    maxlength="100"
                                    required
                                >
                            </div>
                        </div>

                        <div class="col-md-6">
                            <label class="form-label fw-semibold">
                                Niveau *
                            </label>

                            <div class="input-group">
                                <span class="input-group-text">
                                    <i class="bi bi-bar-chart"></i>
                                </span>

                                <input
                                    type="text"
                                    name="niveau"
                                    class="form-control"
                                    placeholder="Ex : Collège"
                                    maxlength="100"
                                    required
                                >
                            </div>
                        </div>

                        <div class="col-md-6">
                            <label class="form-label fw-semibold">
                                Frais de scolarité *
                            </label>

                            <div class="input-group">
                                <span class="input-group-text">
                                    <i class="bi bi-cash-stack"></i>
                                </span>

                                <input
                                    type="number"
                                    name="frais_scolarite"
                                    class="form-control"
                                    placeholder="Ex : 225000"
                                    min="0"
                                    step="0.01"
                                    required
                                >

                                <span class="input-group-text">FCFA</span>
                            </div>
                        </div>

                        <div class="col-md-6">
                            <label class="form-label fw-semibold">
                                Année scolaire *
                            </label>

                            <div class="input-group">
                                <span class="input-group-text">
                                    <i class="bi bi-calendar3"></i>
                                </span>

                                <select
                                    name="annee_scolaire_id"
                                    class="form-select"
                                    required
                                >
                                    <option value="">
                                        Sélectionner une année
                                    </option>

                                    <?php foreach ($annees_scolaires as $annee): ?>
                                        <option value="<?= (int) $annee["id"] ?>">
                                            <?= e($annee["libelle"]) ?>
                                            —
                                            <?= $annee["statut"] === "active"
                                                ? "Active"
                                                : "Inactive" ?>
                                        </option>
                                    <?php endforeach; ?>

                                </select>
                            </div>
                        </div>

                        <div class="col-12">
                            <div class="alert alert-info mb-0">
                                <i class="bi bi-info-circle-fill me-2"></i>
                                Une classe ne peut pas avoir le même nom deux fois pour une même année scolaire.
                            </div>
                        </div>

                    </div>
                </div>

                <div class="modal-footer bg-light">

                    <button
                        type="button"
                        class="btn btn-outline-secondary"
                        data-bs-dismiss="modal"
                    >
                        Annuler
                    </button>

                    <button type="submit" class="btn btn-primary px-4">
                        <i class="bi bi-save me-1"></i>
                        Enregistrer la classe
                    </button>

                </div>

            </form>

        </div>
    </div>
</div>

<!-- =====================================================
     MODALS MODIFIER
===================================================== -->

<?php foreach ($classes as $classe): ?>

    <div
        class="modal fade"
        id="modalModifier<?= (int) $classe["id"] ?>"
        tabindex="-1"
        aria-hidden="true"
    >
        <div class="modal-dialog modal-lg modal-dialog-centered">

            <div class="modal-content">

                <div class="modal-header bg-warning">

                    <div>
                        <h5 class="modal-title fw-bold">
                            <i class="bi bi-pencil-square me-2"></i>
                            Modifier la classe
                        </h5>

                        <small>
                            Modifier les informations de la classe
                        </small>
                    </div>

                    <button
                        type="button"
                        class="btn-close"
                        data-bs-dismiss="modal"
                    ></button>

                </div>

                <form method="POST" action="classes.php">

                    <input
                        type="hidden"
                        name="csrf_token"
                        value="<?= e($csrf_token) ?>"
                    >

                    <input
                        type="hidden"
                        name="modifier_classe"
                        value="1"
                    >

                    <input
                        type="hidden"
                        name="id"
                        value="<?= (int) $classe["id"] ?>"
                    >

                    <div class="modal-body p-4">

                        <div class="row g-4">

                            <div class="col-md-6">
                                <label class="form-label fw-semibold">
                                    Nom de la classe *
                                </label>

                                <input
                                    type="text"
                                    name="nom"
                                    class="form-control"
                                    value="<?= e($classe["nom"]) ?>"
                                    maxlength="100"
                                    required
                                >
                            </div>

                            <div class="col-md-6">
                                <label class="form-label fw-semibold">
                                    Niveau *
                                </label>

                                <input
                                    type="text"
                                    name="niveau"
                                    class="form-control"
                                    value="<?= e($classe["niveau"]) ?>"
                                    maxlength="100"
                                    required
                                >
                            </div>

                            <div class="col-md-6">
                                <label class="form-label fw-semibold">
                                    Frais de scolarité *
                                </label>

                                <div class="input-group">
                                    <input
                                        type="number"
                                        name="frais_scolarite"
                                        class="form-control"
                                        value="<?= e($classe["frais_scolarite"]) ?>"
                                        min="0"
                                        step="0.01"
                                        required
                                    >

                                    <span class="input-group-text">FCFA</span>
                                </div>
                            </div>

                            <div class="col-md-6">
                                <label class="form-label fw-semibold">
                                    Année scolaire *
                                </label>

                                <select
                                    name="annee_scolaire_id"
                                    class="form-select"
                                    required
                                >

                                    <?php foreach ($annees_scolaires as $annee): ?>

                                        <option
                                            value="<?= (int) $annee["id"] ?>"
                                            <?= (int) $classe["annee_scolaire_id"] === (int) $annee["id"]
                                                ? "selected"
                                                : "" ?>
                                        >
                                            <?= e($annee["libelle"]) ?>
                                            —
                                            <?= $annee["statut"] === "active"
                                                ? "Active"
                                                : "Inactive" ?>
                                        </option>

                                    <?php endforeach; ?>

                                </select>
                            </div>

                            <div class="col-12">
                                <div class="alert alert-light border mb-0">

                                    <i class="bi bi-info-circle text-primary me-2"></i>

                                    <strong>Classe actuelle :</strong>
                                    <?= e($classe["nom"]) ?>

                                    <br>

                                    <small class="text-muted">
                                        <?= (int) $classe["nombre_eleves"] ?>
                                        élève(s) inscrit(s).
                                    </small>

                                </div>
                            </div>

                        </div>
                    </div>

                    <div class="modal-footer bg-light">

                        <button
                            type="button"
                            class="btn btn-outline-secondary"
                            data-bs-dismiss="modal"
                        >
                            Annuler
                        </button>

                        <button type="submit" class="btn btn-warning px-4">
                            <i class="bi bi-save me-1"></i>
                            Enregistrer les modifications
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
