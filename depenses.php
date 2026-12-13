
<?php

require_once "../includes/auth.php";
require_once "../config/database.php";

exigerRole("administrateur");

/*
|--------------------------------------------------------------------------
| Messages
|--------------------------------------------------------------------------
*/

$messageSucces = "";
$messageErreur = "";
$messageAvertissement = "";

if (isset($_GET["ajoute"]) && $_GET["ajoute"] == "1") {
    $messageSucces = "La dépense a été enregistrée avec succès.";
}

if (isset($_GET["modifie"]) && $_GET["modifie"] == "1") {
    $messageSucces = "La dépense a été modifiée avec succès.";
}

if (isset($_GET["supprime"]) && $_GET["supprime"] == "1") {
    $messageSucces = "La dépense a été supprimée avec succès.";
}

if (isset($_GET["erreur"])) {

    switch ($_GET["erreur"]) {

        case "depense_introuvable":
            $messageAvertissement = "La dépense demandée est introuvable.";
            break;

        case "suppression":
            $messageErreur = "Une erreur est survenue lors de la suppression de la dépense.";
            break;

        case "modification":
            $messageErreur = "Une erreur est survenue lors de la modification de la dépense.";
            break;

        default:
            $messageErreur = "Une erreur est survenue.";
            break;
    }
}


/*
|--------------------------------------------------------------------------
| Paramètres de recherche
|--------------------------------------------------------------------------
*/

$recherche = trim($_GET["recherche"] ?? "");
$categorie = intval($_GET["categorie"] ?? 0);
$modePaiement = $_GET["mode_paiement"] ?? "";
$dateDebut = $_GET["date_debut"] ?? "";
$dateFin = $_GET["date_fin"] ?? "";

$page = max(1, intval($_GET["page"] ?? 1));
$parPage = 10;


/*
|--------------------------------------------------------------------------
| Catégories
|--------------------------------------------------------------------------
*/

$stmt = $pdo->query("
    SELECT id, nom
    FROM categories_depenses
    ORDER BY nom ASC
");

$categories = $stmt->fetchAll();


/*
|--------------------------------------------------------------------------
| Modes de paiement
|--------------------------------------------------------------------------
*/

$modesPaiement = [
    "Especes",
    "Orange Money",
    "Moov Money",
    "Virement",
    "Cheque"
];


/*
|--------------------------------------------------------------------------
| Construction de la requête
|--------------------------------------------------------------------------
*/

$where = [];
$params = [];


/*
|--------------------------------------------------------------------------
| Recherche
|--------------------------------------------------------------------------
*/

if ($recherche !== "") {

    $where[] = "(
        d.reference LIKE :recherche
        OR d.libelle LIKE :recherche
        OR d.beneficiaire LIKE :recherche
        OR d.observation LIKE :recherche
    )";

    $params[":recherche"] = "%" . $recherche . "%";
}


/*
|--------------------------------------------------------------------------
| Catégorie
|--------------------------------------------------------------------------
*/

if ($categorie > 0) {

    $where[] = "d.categorie_id = :categorie";

    $params[":categorie"] = $categorie;
}


/*
|--------------------------------------------------------------------------
| Mode de paiement
|--------------------------------------------------------------------------
*/

if ($modePaiement !== "" && in_array($modePaiement, $modesPaiement, true)) {

    $where[] = "d.mode_paiement = :mode_paiement";

    $params[":mode_paiement"] = $modePaiement;
}


/*
|--------------------------------------------------------------------------
| Date début
|--------------------------------------------------------------------------
*/

if ($dateDebut !== "") {

    $dateValide = DateTime::createFromFormat("Y-m-d", $dateDebut);

    if ($dateValide && $dateValide->format("Y-m-d") === $dateDebut) {

        $where[] = "d.date_depense >= :date_debut";

        $params[":date_debut"] = $dateDebut;
    }
}


/*
|--------------------------------------------------------------------------
| Date fin
|--------------------------------------------------------------------------
*/

if ($dateFin !== "") {

    $dateValide = DateTime::createFromFormat("Y-m-d", $dateFin);

    if ($dateValide && $dateValide->format("Y-m-d") === $dateFin) {

        $where[] = "d.date_depense <= :date_fin";

        $params[":date_fin"] = $dateFin;
    }
}


/*
|--------------------------------------------------------------------------
| WHERE
|--------------------------------------------------------------------------
*/

$whereSQL = "";

if (!empty($where)) {
    $whereSQL = " WHERE " . implode(" AND ", $where);
}


/*
|--------------------------------------------------------------------------
| Nombre total de dépenses
|--------------------------------------------------------------------------
*/

$sqlCount = "
    SELECT COUNT(*)
    FROM depenses d
    $whereSQL
";

$stmtCount = $pdo->prepare($sqlCount);
$stmtCount->execute($params);

$totalDepenses = (int) $stmtCount->fetchColumn();


/*
|--------------------------------------------------------------------------
| Montant total
|--------------------------------------------------------------------------
*/

$sqlTotal = "
    SELECT COALESCE(SUM(d.montant), 0)
    FROM depenses d
    $whereSQL
";

$stmtTotal = $pdo->prepare($sqlTotal);
$stmtTotal->execute($params);

$totalMontant = (float) $stmtTotal->fetchColumn();


/*
|--------------------------------------------------------------------------
| Pagination
|--------------------------------------------------------------------------
*/

$totalPages = max(1, ceil($totalDepenses / $parPage));

if ($page > $totalPages) {
    $page = $totalPages;
}

$offset = ($page - 1) * $parPage;


/*
|--------------------------------------------------------------------------
| Liste des dépenses
|--------------------------------------------------------------------------
*/

$sql = "
    SELECT
        d.id,
        d.reference,
        d.libelle,
        d.montant,
        d.date_depense,
        d.beneficiaire,
        d.mode_paiement,
        d.observation,
        c.nom AS categorie_nom,
        u.nom AS utilisateur_nom,
        u.prenom AS utilisateur_prenom
    FROM depenses d

    INNER JOIN categories_depenses c
        ON c.id = d.categorie_id

    INNER JOIN utilisateurs u
        ON u.id = d.utilisateur_id

    $whereSQL

    ORDER BY d.date_depense DESC, d.id DESC

    LIMIT :limit OFFSET :offset
";

$stmt = $pdo->prepare($sql);

foreach ($params as $key => $value) {
    $stmt->bindValue($key, $value);
}

$stmt->bindValue(":limit", $parPage, PDO::PARAM_INT);
$stmt->bindValue(":offset", $offset, PDO::PARAM_INT);

$stmt->execute();

$depenses = $stmt->fetchAll();


/*
|--------------------------------------------------------------------------
| Fonction pagination
|--------------------------------------------------------------------------
*/

function urlPaginationDepenses($page)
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

    <meta
        name="viewport"
        content="width=device-width, initial-scale=1.0"
    >

    <title>Gestion des dépenses - Gestion scolaire</title>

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

    <!-- CSS personnalisé -->
    <link
        rel="stylesheet"
        href="../assets/css/style.css"
    >

</head>

<body class="bg-light">


<!-- ==========================================================
     NAVBAR
========================================================== -->

<nav class="navbar navbar-expand-lg navbar-dark bg-primary shadow-sm">

    <div class="container-fluid">

        <a
            class="navbar-brand fw-bold"
            href="dashboard.php"
        >
            <i class="bi bi-mortarboard-fill me-2"></i>
            Gestion Paiement École
        </a>


        <button
            class="navbar-toggler"
            type="button"
            data-bs-toggle="collapse"
            data-bs-target="#navbarMenu"
            aria-controls="navbarMenu"
            aria-expanded="false"
            aria-label="Menu"
        >
            <span class="navbar-toggler-icon"></span>
        </button>


        <div
            class="collapse navbar-collapse"
            id="navbarMenu"
        >

            <ul class="navbar-nav me-auto mb-2 mb-lg-0">

                <!-- Dashboard -->

                <li class="nav-item">

                    <a
                        class="nav-link"
                        href="dashboard.php"
                    >
                        <i class="bi bi-speedometer2 me-1"></i>
                        Tableau de bord
                    </a>

                </li>


                <!-- Élèves -->

                <li class="nav-item">

                    <a
                        class="nav-link"
                        href="eleves.php"
                    >
                        <i class="bi bi-people me-1"></i>
                        Élèves
                    </a>

                </li>


                <!-- Classes -->

                <li class="nav-item">

                    <a
                        class="nav-link"
                        href="classes.php"
                    >
                        <i class="bi bi-building me-1"></i>
                        Classes
                    </a>

                </li>


                <!-- Paiements -->

                <li class="nav-item">

                    <a
                        class="nav-link"
                        href="paiements.php"
                    >
                        <i class="bi bi-cash-stack me-1"></i>
                        Paiements
                    </a>

                </li>


                <!-- Dépenses -->

                <li class="nav-item">

                    <a
                        class="nav-link active"
                        href="depenses.php"
                    >
                        <i class="bi bi-wallet2 me-1"></i>
                        Dépenses
                    </a>

                </li>

            </ul>


            <!-- Utilisateur -->

            <div class="dropdown">

                <button
                    class="btn btn-light dropdown-toggle"
                    type="button"
                    data-bs-toggle="dropdown"
                    aria-expanded="false"
                >

                    <i class="bi bi-person-circle me-1"></i>

                    <?= htmlspecialchars(
                        ($_SESSION["prenom"] ?? "") . " " . ($_SESSION["nom"] ?? "")
                    ) ?>

                </button>


                <ul class="dropdown-menu dropdown-menu-end">

                    <li>

                        <a
                            class="dropdown-item"
                            href="modifier_mot_de_passe.php"
                        >

                            <i class="bi bi-key me-2"></i>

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

                            <i class="bi bi-box-arrow-right me-2"></i>

                            Déconnexion

                        </a>

                    </li>

                </ul>

            </div>

        </div>

    </div>

</nav>


<!-- ==========================================================
     CONTENU PRINCIPAL
========================================================== -->

<div class="container-fluid py-4">


    <!-- ======================================================
         EN-TÊTE
    ======================================================= -->

    <div class="d-flex flex-wrap justify-content-between align-items-center gap-3 mb-4">

        <div>

            <h2 class="fw-bold mb-1">

                <i class="bi bi-wallet2 text-primary me-2"></i>

                Gestion des dépenses

            </h2>

            <p class="text-muted mb-0">

                Enregistrez et suivez les dépenses de l'établissement.

            </p>

        </div>


        <div>

            <a
                href="../depenses/ajouter.php"
                class="btn btn-primary"
            >

                <i class="bi bi-plus-circle me-1"></i>

                Ajouter une dépense

            </a>

        </div>

    </div>


    <!-- ======================================================
         MESSAGES
    ======================================================= -->

    <?php if ($messageSucces !== ""): ?>

        <div
            class="alert alert-success alert-dismissible fade show"
            role="alert"
        >

            <i class="bi bi-check-circle-fill me-2"></i>

            <?= htmlspecialchars($messageSucces) ?>

            <button
                type="button"
                class="btn-close"
                data-bs-dismiss="alert"
                aria-label="Fermer"
            ></button>

        </div>

    <?php endif; ?>


    <?php if ($messageAvertissement !== ""): ?>

        <div
            class="alert alert-warning alert-dismissible fade show"
            role="alert"
        >

            <i class="bi bi-exclamation-triangle-fill me-2"></i>

            <?= htmlspecialchars($messageAvertissement) ?>

            <button
                type="button"
                class="btn-close"
                data-bs-dismiss="alert"
                aria-label="Fermer"
            ></button>

        </div>

    <?php endif; ?>


    <?php if ($messageErreur !== ""): ?>

        <div
            class="alert alert-danger alert-dismissible fade show"
            role="alert"
        >

            <i class="bi bi-x-circle-fill me-2"></i>

            <?= htmlspecialchars($messageErreur) ?>

            <button
                type="button"
                class="btn-close"
                data-bs-dismiss="alert"
                aria-label="Fermer"
            ></button>

        </div>

    <?php endif; ?>


    <!-- ======================================================
         STATISTIQUES
    ======================================================= -->

    <div class="row g-3 mb-4">


        <!-- Nombre dépenses -->

        <div class="col-md-6 col-xl-4">

            <div class="card border-0 shadow-sm h-100">

                <div class="card-body">

                    <div class="d-flex justify-content-between align-items-center">

                        <div>

                            <div class="text-muted small">
                                Nombre de dépenses
                            </div>

                            <h3 class="fw-bold mb-0">
                                <?= number_format(
                                    $totalDepenses,
                                    0,
                                    ",",
                                    " "
                                ) ?>
                            </h3>

                        </div>


                        <div
                            class="bg-primary text-white rounded-circle d-flex align-items-center justify-content-center"
                            style="width:55px;height:55px;"
                        >

                            <i class="bi bi-receipt fs-4"></i>

                        </div>

                    </div>

                </div>

            </div>

        </div>


        <!-- Montant total -->

        <div class="col-md-6 col-xl-4">

            <div class="card border-0 shadow-sm h-100">

                <div class="card-body">

                    <div class="d-flex justify-content-between align-items-center">

                        <div>

                            <div class="text-muted small">
                                Montant total
                            </div>

                            <h3 class="fw-bold mb-0">

                                <?= number_format(
                                    $totalMontant,
                                    0,
                                    ",",
                                    " "
                                ) ?>

                                <small class="fs-6 text-muted">
                                    FCFA
                                </small>

                            </h3>

                        </div>


                        <div
                            class="bg-danger text-white rounded-circle d-flex align-items-center justify-content-center"
                            style="width:55px;height:55px;"
                        >

                            <i class="bi bi-cash-stack fs-4"></i>

                        </div>

                    </div>

                </div>

            </div>

        </div>


        <!-- Année -->

        <div class="col-md-12 col-xl-4">

            <div class="card border-0 shadow-sm h-100">

                <div class="card-body">

                    <div class="d-flex justify-content-between align-items-center">

                        <div>

                            <div class="text-muted small">
                                Période
                            </div>

                            <h3 class="fw-bold mb-0">
                                <?= date("Y") ?>
                            </h3>

                        </div>


                        <div
                            class="bg-success text-white rounded-circle d-flex align-items-center justify-content-center"
                            style="width:55px;height:55px;"
                        >

                            <i class="bi bi-calendar3 fs-4"></i>

                        </div>

                    </div>

                </div>

            </div>

        </div>

    </div>


    <!-- ======================================================
         FILTRES
    ======================================================= -->

    <div class="card border-0 shadow-sm mb-4">

        <div class="card-header bg-white py-3">

            <h5 class="mb-0 fw-bold">

                <i class="bi bi-funnel me-2 text-primary"></i>

                Rechercher et filtrer

            </h5>

        </div>


        <div class="card-body">

            <form
                method="GET"
                action="depenses.php"
            >

                <div class="row g-3">


                    <!-- Recherche -->

                    <div class="col-md-6 col-lg-3">

                        <label
                            for="recherche"
                            class="form-label fw-semibold"
                        >
                            Recherche
                        </label>

                        <div class="input-group">

                            <span class="input-group-text">
                                <i class="bi bi-search"></i>
                            </span>

                            <input
                                type="text"
                                name="recherche"
                                id="recherche"
                                class="form-control"
                                placeholder="Référence, libellé..."
                                value="<?= htmlspecialchars($recherche) ?>"
                            >

                        </div>

                    </div>


                    <!-- Catégorie -->

                    <div class="col-md-6 col-lg-2">

                        <label
                            for="categorie"
                            class="form-label fw-semibold"
                        >
                            Catégorie
                        </label>

                        <select
                            name="categorie"
                            id="categorie"
                            class="form-select"
                        >

                            <option value="">
                                Toutes
                            </option>

                            <?php foreach ($categories as $cat): ?>

                                <option
                                    value="<?= $cat["id"] ?>"
                                    <?= $categorie == $cat["id"] ? "selected" : "" ?>
                                >

                                    <?= htmlspecialchars($cat["nom"]) ?>

                                </option>

                            <?php endforeach; ?>

                        </select>

                    </div>


                    <!-- Mode -->

                    <div class="col-md-6 col-lg-2">

                        <label
                            for="mode_paiement"
                            class="form-label fw-semibold"
                        >
                            Mode de paiement
                        </label>

                        <select
                            name="mode_paiement"
                            id="mode_paiement"
                            class="form-select"
                        >

                            <option value="">
                                Tous
                            </option>

                            <?php foreach ($modesPaiement as $mode): ?>

                                <option
                                    value="<?= htmlspecialchars($mode) ?>"
                                    <?= $modePaiement === $mode ? "selected" : "" ?>
                                >

                                    <?= htmlspecialchars($mode) ?>

                                </option>

                            <?php endforeach; ?>

                        </select>

                    </div>


                    <!-- Date début -->

                    <div class="col-md-6 col-lg-2">

                        <label
                            for="date_debut"
                            class="form-label fw-semibold"
                        >
                            Du
                        </label>

                        <input
                            type="date"
                            name="date_debut"
                            id="date_debut"
                            class="form-control"
                            value="<?= htmlspecialchars($dateDebut) ?>"
                        >

                    </div>


                    <!-- Date fin -->

                    <div class="col-md-6 col-lg-2">

                        <label
                            for="date_fin"
                            class="form-label fw-semibold"
                        >
                            Au
                        </label>

                        <input
                            type="date"
                            name="date_fin"
                            id="date_fin"
                            class="form-control"
                            value="<?= htmlspecialchars($dateFin) ?>"
                        >

                    </div>


                    <!-- Boutons -->

                    <div class="col-md-12 col-lg-1 d-flex align-items-end">

                        <button
                            type="submit"
                            class="btn btn-primary w-100"
                            title="Rechercher"
                        >

                            <i class="bi bi-search"></i>

                        </button>

                    </div>

                </div>


                <!-- Réinitialiser -->

                <?php if (
                    $recherche !== ""
                    || $categorie > 0
                    || $modePaiement !== ""
                    || $dateDebut !== ""
                    || $dateFin !== ""
                ): ?>

                    <div class="mt-3">

                        <a
                            href="depenses.php"
                            class="btn btn-sm btn-outline-secondary"
                        >

                            <i class="bi bi-arrow-counterclockwise me-1"></i>

                            Réinitialiser les filtres

                        </a>

                    </div>

                <?php endif; ?>

            </form>

        </div>

    </div>


    <!-- ======================================================
         TABLEAU
    ======================================================= -->

    <div class="card border-0 shadow-sm">

        <div class="card-header bg-white py-3">

            <div class="d-flex justify-content-between align-items-center">

                <h5 class="mb-0 fw-bold">

                    <i class="bi bi-list-ul me-2 text-primary"></i>

                    Liste des dépenses

                </h5>

                <span class="badge bg-primary">

                    <?= number_format(
                        $totalDepenses,
                        0,
                        ",",
                        " "
                    ) ?>

                    dépense(s)

                </span>

            </div>

        </div>


        <div class="card-body p-0">

            <?php if (!empty($depenses)): ?>

                <div class="table-responsive">

                    <table class="table table-hover align-middle mb-0">

                        <thead class="table-light">

                            <tr>

                                <th class="px-3">
                                    Référence
                                </th>

                                <th>
                                    Libellé
                                </th>

                                <th>
                                    Catégorie
                                </th>

                                <th>
                                    Bénéficiaire
                                </th>

                                <th>
                                    Montant
                                </th>

                                <th>
                                    Mode
                                </th>

                                <th>
                                    Date
                                </th>

                                <th class="text-center">
                                    Actions
                                </th>

                            </tr>

                        </thead>


                        <tbody>

                            <?php foreach ($depenses as $depense): ?>

                                <tr>

                                    <!-- Référence -->

                                    <td class="px-3">

                                        <span class="badge bg-secondary">

                                            <?= htmlspecialchars(
                                                $depense["reference"]
                                            ) ?>

                                        </span>

                                    </td>


                                    <!-- Libellé -->

                                    <td>

                                        <div class="fw-semibold">

                                            <?= htmlspecialchars(
                                                $depense["libelle"]
                                            ) ?>

                                        </div>

                                        <?php if (
                                            !empty($depense["observation"])
                                        ): ?>

                                            <small class="text-muted">

                                                <i class="bi bi-chat-left-text me-1"></i>

                                                <?= htmlspecialchars(
                                                    $depense["observation"]
                                                ) ?>

                                            </small>

                                        <?php endif; ?>

                                    </td>


                                    <!-- Catégorie -->

                                    <td>

                                        <span class="badge bg-info text-dark">

                                            <?= htmlspecialchars(
                                                $depense["categorie_nom"]
                                            ) ?>

                                        </span>

                                    </td>


                                    <!-- Bénéficiaire -->

                                    <td>

                                        <?php if (
                                            !empty($depense["beneficiaire"])
                                        ): ?>

                                            <i class="bi bi-person me-1 text-muted"></i>

                                            <?= htmlspecialchars(
                                                $depense["beneficiaire"]
                                            ) ?>

                                        <?php else: ?>

                                            <span class="text-muted">
                                                —
                                            </span>

                                        <?php endif; ?>

                                    </td>


                                    <!-- Montant -->

                                    <td>

                                        <span class="fw-bold text-danger">

                                            <?= number_format(
                                                $depense["montant"],
                                                0,
                                                ",",
                                                " "
                                            ) ?>

                                            FCFA

                                        </span>

                                    </td>


                                    <!-- Mode -->

                                    <td>

                                        <?php

                                        $iconeMode = "bi-cash";

                                        if ($depense["mode_paiement"] === "Orange Money") {
                                            $iconeMode = "bi-phone";
                                        } elseif ($depense["mode_paiement"] === "Moov Money") {
                                            $iconeMode = "bi-phone";
                                        } elseif ($depense["mode_paiement"] === "Virement") {
                                            $iconeMode = "bi-bank";
                                        } elseif ($depense["mode_paiement"] === "Cheque") {
                                            $iconeMode = "bi-file-earmark-text";
                                        }

                                        ?>

                                        <span class="badge bg-light text-dark border">

                                            <i class="bi <?= $iconeMode ?> me-1"></i>

                                            <?= htmlspecialchars(
                                                $depense["mode_paiement"]
                                            ) ?>

                                        </span>

                                    </td>


                                    <!-- Date -->

                                    <td>

                                        <span class="text-nowrap">

                                            <i class="bi bi-calendar3 me-1 text-muted"></i>

                                            <?= date(
                                                "d/m/Y",
                                                strtotime($depense["date_depense"])
                                            ) ?>

                                        </span>

                                    </td>


                                    <!-- Actions -->

                                    <td class="text-center">

                                        <div class="btn-group">

                                            <!-- Modifier -->

                                            <a
                                                href="../depenses/modifier.php?id=<?= (int)$depense["id"] ?>"
                                                class="btn btn-sm btn-outline-primary"
                                                title="Modifier"
                                            >

                                                <i class="bi bi-pencil-square"></i>

                                            </a>


                                            <!-- Supprimer -->

                                            <a
                                                href="../depenses/supprimer.php?id=<?= (int)$depense["id"] ?>"
                                                class="btn btn-sm btn-outline-danger"
                                                title="Supprimer"
                                            >

                                                <i class="bi bi-trash"></i>

                                            </a>

                                        </div>

                                    </td>

                                </tr>

                            <?php endforeach; ?>

                        </tbody>

                    </table>

                </div>


                <!-- ==================================================
                     PAGINATION
                =================================================== -->

                <?php if ($totalPages > 1): ?>

                    <div class="card-footer bg-white">

                        <nav aria-label="Pagination">

                            <ul class="pagination justify-content-center mb-0">


                                <!-- Première page -->

                                <li
                                    class="page-item <?= $page <= 1 ? "disabled" : "" ?>"
                                >

                                    <a
                                        class="page-link"
                                        href="<?= $page > 1
                                            ? urlPaginationDepenses(1)
                                            : "#" ?>"
                                    >

                                        <i class="bi bi-chevron-double-left"></i>

                                    </a>

                                </li>


                                <!-- Page précédente -->

                                <li
                                    class="page-item <?= $page <= 1 ? "disabled" : "" ?>"
                                >

                                    <a
                                        class="page-link"
                                        href="<?= $page > 1
                                            ? urlPaginationDepenses($page - 1)
                                            : "#" ?>"
                                    >

                                        <i class="bi bi-chevron-left"></i>

                                    </a>

                                </li>


                                <?php

                                $debut = max(1, $page - 2);
                                $fin = min($totalPages, $page + 2);

                                ?>


                                <?php for (
                                    $i = $debut;
                                    $i <= $fin;
                                    $i++
                                ): ?>

                                    <li
                                        class="page-item <?= $i == $page ? "active" : "" ?>"
                                    >

                                        <a
                                            class="page-link"
                                            href="<?= urlPaginationDepenses($i) ?>"
                                        >

                                            <?= $i ?>

                                        </a>

                                    </li>

                                <?php endfor; ?>


                                <!-- Page suivante -->

                                <li
                                    class="page-item <?= $page >= $totalPages ? "disabled" : "" ?>"
                                >

                                    <a
                                        class="page-link"
                                        href="<?= $page < $totalPages
                                            ? urlPaginationDepenses($page + 1)
                                            : "#" ?>"
                                    >

                                        <i class="bi bi-chevron-right"></i>

                                    </a>

                                </li>


                                <!-- Dernière page -->

                                <li
                                    class="page-item <?= $page >= $totalPages ? "disabled" : "" ?>"
                                >

                                    <a
                                        class="page-link"
                                        href="<?= $page < $totalPages
                                            ? urlPaginationDepenses($totalPages)
                                            : "#" ?>"
                                    >

                                        <i class="bi bi-chevron-double-right"></i>

                                    </a>

                                </li>

                            </ul>

                        </nav>

                    </div>

                <?php endif; ?>


            <?php else: ?>

                <!-- ==================================================
                     AUCUNE DÉPENSE
                =================================================== -->

                <div class="text-center py-5">

                    <div
                        class="bg-light rounded-circle d-inline-flex align-items-center justify-content-center mb-3"
                        style="width:80px;height:80px;"
                    >

                        <i class="bi bi-wallet2 fs-1 text-muted"></i>

                    </div>


                    <h5 class="fw-bold">
                        Aucune dépense trouvée
                    </h5>


                    <p class="text-muted mb-4">

                        Aucune dépense ne correspond aux critères sélectionnés.

                    </p>


                    <a
                        href="../depenses/ajouter.php"
                        class="btn btn-primary"
                    >

                        <i class="bi bi-plus-circle me-1"></i>

                        Ajouter une dépense

                    </a>

                </div>

            <?php endif; ?>

        </div>

    </div>


</div>


<!-- ==========================================================
     FOOTER
========================================================== -->

<footer class="text-center text-muted py-4">

    <small>

        Gestion Paiement École &copy; <?= date("Y") ?>

    </small>

</footer>


<!-- Bootstrap JS -->

<script
    src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"
></script>


<!-- ==========================================================
     JAVASCRIPT
========================================================== -->

<script>

document.addEventListener("DOMContentLoaded", function () {

    /*
    |--------------------------------------------------------------------------
    | Confirmation avant suppression
    |--------------------------------------------------------------------------
    */

    const liensSuppression = document.querySelectorAll(
        'a[href*="../depenses/supprimer.php"]'
    );

    liensSuppression.forEach(function (lien) {

        lien.addEventListener("click", function (event) {

            const confirmation = confirm(
                "Voulez-vous vraiment supprimer cette dépense ?"
            );

            if (!confirmation) {

                event.preventDefault();

            }

        });

    });

});

</script>

</body>
</html>

