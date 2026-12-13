
<?php
session_start();

require_once "../config/database.php";
require_once "../includes/auth.php";

exigerRole("administrateur");

// Protection HTML
function e($valeur)
{
    return htmlspecialchars((string)$valeur, ENT_QUOTES, "UTF-8");
}

// Format des montants
function montant($valeur)
{
    return number_format((float)$valeur, 0, ',', ' ') . " FCFA";
}

// =====================================================
// 1. ANNÉES SCOLAIRES
// =====================================================

$stmtAnnees = $pdo->query("
    SELECT id, libelle, statut
    FROM annees_scolaires
    ORDER BY date_debut DESC
");

$annees = $stmtAnnees->fetchAll(PDO::FETCH_ASSOC);

$anneeActive = 0;

foreach ($annees as $annee) {
    if ($annee["statut"] === "active") {
        $anneeActive = (int)$annee["id"];
        break;
    }
}

if ($anneeActive === 0 && !empty($annees)) {
    $anneeActive = (int)$annees[0]["id"];
}

$annee_id = isset($_GET["annee_id"])
    ? (int)$_GET["annee_id"]
    : $anneeActive;

// Vérifier l'année sélectionnée
$anneeExiste = false;
$libelleAnnee = "";

foreach ($annees as $annee) {
    if ((int)$annee["id"] === $annee_id) {
        $anneeExiste = true;
        $libelleAnnee = $annee["libelle"];
        break;
    }
}

if (!$anneeExiste) {
    $annee_id = $anneeActive;
    foreach ($annees as $annee) {
        if ((int)$annee["id"] === $annee_id) {
            $libelleAnnee = $annee["libelle"];
            break;
        }
    }
}

// =====================================================
// 2. FILTRES
// =====================================================

$recherche = trim($_GET["recherche"] ?? "");
$classe_id = (int)($_GET["classe_id"] ?? 0);

// =====================================================
// 3. CLASSES
// =====================================================

$stmtClasses = $pdo->prepare("
    SELECT id, nom, niveau
    FROM classes
    WHERE annee_scolaire_id = :annee_id
    ORDER BY nom ASC
");

$stmtClasses->execute([
    "annee_id" => $annee_id
]);

$classes = $stmtClasses->fetchAll(PDO::FETCH_ASSOC);

// Vérifier la classe
$classeExiste = false;

foreach ($classes as $classe) {
    if ((int)$classe["id"] === $classe_id) {
        $classeExiste = true;
        break;
    }
}

if (!$classeExiste) {
    $classe_id = 0;
}

// =====================================================
// 4. RÉCUPÉRER TOUS LES ÉLÈVES ET LEURS VERSEMENTS
// =====================================================

$sql = "
    SELECT
        e.id AS eleve_id,
        e.matricule,
        e.nom,
        e.prenom,
        e.telephone_parent,
        e.classe_id,

        c.nom AS classe,
        c.niveau,
        c.frais_scolarite,

        COALESCE(p.total_paye, 0) AS total_paye,

        GREATEST(
            c.frais_scolarite - COALESCE(p.total_paye, 0),
            0
        ) AS reste_a_payer

    FROM eleves e

    INNER JOIN classes c
        ON c.id = e.classe_id

    LEFT JOIN (
        SELECT
            eleve_id,
            annee_scolaire_id,
            SUM(montant) AS total_paye
        FROM paiements
        WHERE annee_scolaire_id = :annee_paiement
        GROUP BY eleve_id, annee_scolaire_id
    ) p
        ON p.eleve_id = e.id
        AND p.annee_scolaire_id = c.annee_scolaire_id

    WHERE
        c.annee_scolaire_id = :annee_id
        AND c.frais_scolarite > 0
        AND e.statut = 'actif'
";

$parametres = [
    "annee_paiement" => $annee_id,
    "annee_id" => $annee_id
];

// Filtre classe
if ($classe_id > 0) {
    $sql .= " AND e.classe_id = :classe_id";
    $parametres["classe_id"] = $classe_id;
}

// Recherche
if ($recherche !== "") {
    $sql .= "
        AND (
            e.nom LIKE :recherche_nom
            OR e.prenom LIKE :recherche_prenom
            OR e.matricule LIKE :recherche_matricule
        )
    ";

    $motCle = "%" . $recherche . "%";

    $parametres["recherche_nom"] = $motCle;
    $parametres["recherche_prenom"] = $motCle;
    $parametres["recherche_matricule"] = $motCle;
}

$sql .= " ORDER BY e.nom ASC, e.prenom ASC";

$stmt = $pdo->prepare($sql);
$stmt->execute($parametres);

$tousLesEleves = $stmt->fetchAll(PDO::FETCH_ASSOC);

// =====================================================
// 5. SÉPARER IMPAYÉS ET SOLDÉS
// =====================================================

$impayes = [];
$elevesSoldes = [];

$totalScolariteImpayes = 0;
$totalPayeImpayes = 0;
$totalReste = 0;

$totalScolariteSoldes = 0;
$totalPayeSoldes = 0;

foreach ($tousLesEleves as $eleve) {

    $frais = (float)$eleve["frais_scolarite"];
    $paye = (float)$eleve["total_paye"];
    $reste = (float)$eleve["reste_a_payer"];

    if ($reste > 0) {

        $eleve["statut_paiement"] = "Impayé";
        $impayes[] = $eleve;

        $totalScolariteImpayes += $frais;
        $totalPayeImpayes += $paye;
        $totalReste += $reste;

    } else {

        $eleve["statut_paiement"] = "Soldé";
        $elevesSoldes[] = $eleve;

        $totalScolariteSoldes += $frais;
        $totalPayeSoldes += $paye;
    }
}

$nombreImpayes = count($impayes);
$nombreSoldes = count($elevesSoldes);
$nombreTotal = count($tousLesEleves);
$nombreClasses = count($classes);

// =====================================================
// 6. PARAMÈTRES POUR LES LIENS DE PAIEMENT
// =====================================================

$queryRetour = http_build_query([
    "annee_id" => $annee_id,
    "classe_id" => $classe_id,
    "recherche" => $recherche
]);

?>

<!DOCTYPE html>
<html lang="fr">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>Gestion des impayés</title>

    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css"
          rel="stylesheet">

    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.css"
          rel="stylesheet">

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

        .page-title {
            font-weight: 700;
            color: #17365d;
        }

        .stat-card {
            border: none;
            border-radius: 12px;
            box-shadow: 0 3px 12px rgba(0,0,0,.06);
            height: 100%;
        }

        .stat-icon {
            width: 48px;
            height: 48px;
            border-radius: 10px;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 22px;
        }

        .filter-card {
            border: none;
            border-radius: 12px;
            box-shadow: 0 3px 12px rgba(0,0,0,.05);
        }

        .table thead th {
            background: #17365d;
            color: white;
            white-space: nowrap;
        }

        .table td {
            vertical-align: middle;
        }

        .montant {
            font-weight: 700;
            white-space: nowrap;
        }

        .section-card {
            border: none;
            border-radius: 12px;
            box-shadow: 0 3px 12px rgba(0,0,0,.05);
        }

        .section-title {
            color: #17365d;
            font-weight: 700;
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

            .container-fluid {
                width: 100%;
            }

            .stat-card,
            .filter-card,
            .section-card {
                box-shadow: none;
                border: 1px solid #ddd;
            }
        }
    </style>
</head>

<body>

<!-- NAVIGATION -->
<nav class="navbar navbar-expand-lg no-print">
    <div class="container-fluid">

        <a class="navbar-brand fw-bold" href="dashboard.php">
            <i class="bi bi-mortarboard-fill"></i>
            Gestion scolaire
        </a>

        <button class="navbar-toggler bg-light"
                type="button"
                data-bs-toggle="collapse"
                data-bs-target="#menu">
            <span class="navbar-toggler-icon"></span>
        </button>

        <div class="collapse navbar-collapse" id="menu">

            <ul class="navbar-nav ms-auto">

                <li class="nav-item">
                    <a class="nav-link" href="dashboard.php">
                        <i class="bi bi-speedometer2"></i>
                        Tableau de bord
                    </a>
                </li>

                <li class="nav-item">
                    <a class="nav-link" href="eleves.php">
                        <i class="bi bi-people"></i>
                        Élèves
                    </a>
                </li>

                <li class="nav-item">
                    <a class="nav-link" href="paiements.php">
                        <i class="bi bi-cash-stack"></i>
                        Paiements
                    </a>
                </li>

                <li class="nav-item">
                    <a class="nav-link active" href="impayes.php">
                        <i class="bi bi-exclamation-circle"></i>
                        Impayés
                    </a>
                </li>

                <li class="nav-item">
                    <a class="nav-link" href="../logout.php">
                        <i class="bi bi-box-arrow-right"></i>
                        Déconnexion
                    </a>
                </li>

            </ul>
        </div>
    </div>
</nav>

<div class="container-fluid px-4 py-4">

    <!-- TITRE -->
    <div class="d-flex flex-wrap justify-content-between align-items-center mb-4">

        <div>
            <h2 class="page-title">
                <i class="bi bi-exclamation-triangle-fill text-warning"></i>
                Gestion des impayés
            </h2>

            <p class="text-muted mb-0">
                Suivi des versements et des frais de scolarité.
            </p>
        </div>

        <button class="btn btn-dark no-print" onclick="window.print()">
            <i class="bi bi-printer"></i>
            Imprimer
        </button>

    </div>

    <!-- ANNÉE SCOLAIRE -->
    <div class="alert alert-primary">
        <i class="bi bi-calendar3"></i>
        Année scolaire :
        <strong><?= e($libelleAnnee) ?></strong>
    </div>

    <!-- STATISTIQUES -->
    <div class="row g-3 mb-4">

        <div class="col-md-3">
            <div class="card stat-card">
                <div class="card-body d-flex align-items-center">
                    <div class="stat-icon bg-primary-subtle text-primary me-3">
                        <i class="bi bi-people-fill"></i>
                    </div>
                    <div>
                        <div class="text-muted">Total des élèves</div>
                        <h4 class="mb-0"><?= $nombreTotal ?></h4>
                    </div>
                </div>
            </div>
        </div>

        <div class="col-md-3">
            <div class="card stat-card">
                <div class="card-body d-flex align-items-center">
                    <div class="stat-icon bg-danger-subtle text-danger me-3">
                        <i class="bi bi-exclamation-circle-fill"></i>
                    </div>
                    <div>
                        <div class="text-muted">Élèves impayés</div>
                        <h4 class="mb-0 text-danger"><?= $nombreImpayes ?></h4>
                    </div>
                </div>
            </div>
        </div>

        <div class="col-md-3">
            <div class="card stat-card">
                <div class="card-body d-flex align-items-center">
                    <div class="stat-icon bg-success-subtle text-success me-3">
                        <i class="bi bi-check-circle-fill"></i>
                    </div>
                    <div>
                        <div class="text-muted">Élèves soldés</div>
                        <h4 class="mb-0 text-success"><?= $nombreSoldes ?></h4>
                    </div>
                </div>
            </div>
        </div>

        <div class="col-md-3">
            <div class="card stat-card">
                <div class="card-body d-flex align-items-center">
                    <div class="stat-icon bg-warning-subtle text-warning me-3">
                        <i class="bi bi-wallet2"></i>
                    </div>
                    <div>
                        <div class="text-muted">Reste à recouvrer</div>
                        <h5 class="mb-0 text-danger">
                            <?= montant($totalReste) ?>
                        </h5>
                    </div>
                </div>
            </div>
        </div>

    </div>

    <!-- FILTRES -->
    <div class="card filter-card mb-4 no-print">
        <div class="card-body">

            <h5 class="mb-3">
                <i class="bi bi-funnel"></i>
                Filtrer les élèves
            </h5>

            <form method="GET" action="impayes.php">

                <div class="row g-3">

                    <div class="col-md-4">
                        <label class="form-label">Année scolaire</label>

                        <select name="annee_id"
                                class="form-select"
                                onchange="this.form.submit()">

                            <?php foreach ($annees as $annee): ?>
                                <option value="<?= (int)$annee["id"] ?>"
                                    <?= (int)$annee["id"] === $annee_id ? "selected" : "" ?>>

                                    <?= e($annee["libelle"]) ?>
                                    <?= $annee["statut"] === "active" ? "(Active)" : "" ?>

                                </option>
                            <?php endforeach; ?>

                        </select>
                    </div>

                    <div class="col-md-3">
                        <label class="form-label">Classe</label>

                        <select name="classe_id" class="form-select">
                            <option value="0">Toutes les classes</option>

                            <?php foreach ($classes as $classe): ?>
                                <option value="<?= (int)$classe["id"] ?>"
                                    <?= (int)$classe["id"] === $classe_id ? "selected" : "" ?>>

                                    <?= e($classe["nom"]) ?>
                                    <?= !empty($classe["niveau"]) ? " - " . e($classe["niveau"]) : "" ?>

                                </option>
                            <?php endforeach; ?>

                        </select>
                    </div>

                    <div class="col-md-3">
                        <label class="form-label">Rechercher un élève</label>

                        <input type="text"
                               name="recherche"
                               class="form-control"
                               placeholder="Nom, prénom ou matricule"
                               value="<?= e($recherche) ?>">
                    </div>

                    <div class="col-md-2 d-flex align-items-end">
                        <button type="submit" class="btn btn-primary w-100">
                            <i class="bi bi-search"></i>
                            Rechercher
                        </button>
                    </div>

                </div>
            </form>

        </div>
    </div>

    <!-- TABLEAU DES IMPAYÉS -->
    <div class="card section-card mb-4">

        <div class="card-header bg-white py-3">
            <h5 class="section-title mb-0">
                <i class="bi bi-exclamation-circle-fill text-danger"></i>
                Élèves ayant un reste à payer

                <span class="badge bg-danger ms-2">
                    <?= $nombreImpayes ?>
                </span>
            </h5>
        </div>

        <div class="card-body">

            <div class="table-responsive">

                <table class="table table-bordered table-hover">

                    <thead>
                        <tr>
                            <th>N°</th>
                            <th>Matricule</th>
                            <th>Nom et prénom</th>
                            <th>Classe</th>
                            <th>Frais de scolarité</th>
                            <th>Total payé</th>
                            <th>Reste à payer</th>
                            <th>Statut</th>
                            <th>Téléphone parent</th>
                            <th class="no-print">Action</th>
                        </tr>
                    </thead>

                    <tbody>

                    <?php if (!empty($impayes)): ?>

                        <?php foreach ($impayes as $index => $eleve): ?>
                            <tr>
                                <td><?= $index + 1 ?></td>

                                <td>
                                    <span class="badge bg-secondary">
                                        <?= e($eleve["matricule"]) ?>
                                    </span>
                                </td>

                                <td>
                                    <strong>
                                        <?= e($eleve["nom"] . " " . $eleve["prenom"]) ?>
                                    </strong>
                                </td>

                                <td><?= e($eleve["classe"]) ?></td>

                                <td class="montant">
                                    <?= montant($eleve["frais_scolarite"]) ?>
                                </td>

                                <td class="montant text-success">
                                    <?= montant($eleve["total_paye"]) ?>
                                </td>

                                <td class="montant text-danger">
                                    <?= montant($eleve["reste_a_payer"]) ?>
                                </td>

                                <td>
                                    <span class="badge bg-danger">
                                        Impayé
                                    </span>
                                </td>

                                <td>
                                    <?= e($eleve["telephone_parent"] ?: "Non renseigné") ?>
                                </td>

                                <td class="no-print">
                                    <a href="../paiements/ajouter.php?eleve_id=<?= (int)$eleve["eleve_id"] ?>&amp;retour=<?= urlencode($queryRetour) ?>"
                                       class="btn btn-sm btn-success">

                                        <i class="bi bi-cash"></i>
                                        Payer
                                    </a>
                                </td>
                            </tr>
                        <?php endforeach; ?>

                    <?php else: ?>

                        <tr>
                            <td colspan="10" class="text-center py-4">
                                <i class="bi bi-check-circle-fill text-success fs-3"></i>
                                <p class="mt-2 mb-0">
                                    Aucun élève impayé trouvé.
                                </p>
                            </td>
                        </tr>

                    <?php endif; ?>

                    </tbody>

                    <?php if (!empty($impayes)): ?>
                        <tfoot class="table-light">
                            <tr>
                                <th colspan="4" class="text-end">TOTAL</th>

                                <th><?= montant($totalScolariteImpayes) ?></th>

                                <th class="text-success">
                                    <?= montant($totalPayeImpayes) ?>
                                </th>

                                <th class="text-danger">
                                    <?= montant($totalReste) ?>
                                </th>

                                <th colspan="3"></th>
                            </tr>
                        </tfoot>
                    <?php endif; ?>

                </table>

            </div>
        </div>
    </div>

    <!-- TABLEAU DES SOLDÉS -->
    <div class="card section-card mb-4">

        <div class="card-header bg-white py-3">
            <h5 class="section-title mb-0">
                <i class="bi bi-check-circle-fill text-success"></i>
                Élèves ayant entièrement payé

                <span class="badge bg-success ms-2">
                    <?= $nombreSoldes ?>
                </span>
            </h5>
        </div>

        <div class="card-body">

            <div class="table-responsive">

                <table class="table table-bordered table-hover">

                    <thead>
                        <tr>
                            <th>N°</th>
                            <th>Matricule</th>
                            <th>Nom et prénom</th>
                            <th>Classe</th>
                            <th>Frais de scolarité</th>
                            <th>Total payé</th>
                            <th>Reste à payer</th>
                            <th>Statut</th>
                        </tr>
                    </thead>

                    <tbody>

                    <?php if (!empty($elevesSoldes)): ?>

                        <?php foreach ($elevesSoldes as $index => $eleve): ?>
                            <tr>
                                <td><?= $index + 1 ?></td>

                                <td>
                                    <span class="badge bg-secondary">
                                        <?= e($eleve["matricule"]) ?>
                                    </span>
                                </td>

                                <td>
                                    <strong>
                                        <?= e($eleve["nom"] . " " . $eleve["prenom"]) ?>
                                    </strong>
                                </td>

                                <td><?= e($eleve["classe"]) ?></td>

                                <td class="montant">
                                    <?= montant($eleve["frais_scolarite"]) ?>
                                </td>

                                <td class="montant text-success">
                                    <?= montant($eleve["total_paye"]) ?>
                                </td>

                                <td class="montant text-success">
                                    <?= montant(0) ?>
                                </td>

                                <td>
                                    <span class="badge bg-success">
                                        <i class="bi bi-check-circle"></i>
                                        Soldé
                                    </span>
                                </td>
                            </tr>
                        <?php endforeach; ?>

                    <?php else: ?>

                        <tr>
                            <td colspan="8" class="text-center py-4">
                                <i class="bi bi-info-circle text-primary fs-3"></i>
                                <p class="mt-2 mb-0">
                                    Aucun élève soldé pour cette sélection.
                                </p>
                            </td>
                        </tr>

                    <?php endif; ?>

                    </tbody>

                    <?php if (!empty($elevesSoldes)): ?>
                        <tfoot class="table-light">
                            <tr>
                                <th colspan="4" class="text-end">TOTAL</th>

                                <th><?= montant($totalScolariteSoldes) ?></th>

                                <th class="text-success">
                                    <?= montant($totalPayeSoldes) ?>
                                </th>

                                <th class="text-success"><?= montant(0) ?></th>

                                <th></th>
                            </tr>
                        </tfoot>
                    <?php endif; ?>

                </table>

            </div>
        </div>
    </div>

    <!-- INFORMATIONS -->
    <div class="alert alert-info">
        <i class="bi bi-info-circle-fill"></i>

        <strong>Information :</strong>
        Les statuts sont calculés automatiquement à partir des paiements
        enregistrés. Plusieurs versements sont autorisés pour un même élève.
        Lorsqu'un élève atteint le montant total de sa scolarité, il passe
        automatiquement dans la liste des élèves soldés.
    </div>

    <div class="text-muted small">
        Nombre de classes dans cette année scolaire :
        <?= $nombreClasses ?>
    </div>

</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>

</body>
</html>
