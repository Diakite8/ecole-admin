
<?php
require_once '../includes/auth.php';
require_once '../config/database.php';

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

// Sécurité : administrateur uniquement
$role = $_SESSION['role'] ?? '';

if ($role !== 'administrateur') {
    header('Location: dashboard.php');
    exit;
}

$message = '';
$typeMessage = 'success';

// Fonction de redirection après une opération
function redirigerAvecMessage($message, $type = 'success') {
    $_SESSION['flash_message'] = $message;
    $_SESSION['flash_type'] = $type;

    header('Location: annees_scolaires.php');
    exit;
}

// Récupération du message temporaire
if (isset($_SESSION['flash_message'])) {
    $message = $_SESSION['flash_message'];
    $typeMessage = $_SESSION['flash_type'] ?? 'success';

    unset($_SESSION['flash_message'], $_SESSION['flash_type']);
}

// AJOUTER UNE ANNÉE SCOLAIRE
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['ajouter'])) {

    $libelle = trim($_POST['libelle'] ?? '');
    $dateDebut = $_POST['date_debut'] ?? '';
    $dateFin = $_POST['date_fin'] ?? '';

    if ($libelle === '' || $dateDebut === '' || $dateFin === '') {
        redirigerAvecMessage('Veuillez remplir tous les champs.', 'danger');
    }

    if ($dateFin <= $dateDebut) {
        redirigerAvecMessage(
            'La date de fin doit être postérieure à la date de début.',
            'danger'
        );
    }

    $stmt = $pdo->prepare("
        SELECT COUNT(*)
        FROM annees_scolaires
        WHERE libelle = ?
    ");
    $stmt->execute([$libelle]);

    if ($stmt->fetchColumn() > 0) {
        redirigerAvecMessage('Cette année scolaire existe déjà.', 'danger');
    }

    $stmt = $pdo->prepare("
        INSERT INTO annees_scolaires
            (libelle, date_debut, date_fin, statut)
        VALUES (?, ?, ?, 'inactive')
    ");

    $stmt->execute([$libelle, $dateDebut, $dateFin]);

    redirigerAvecMessage('Année scolaire ajoutée avec succès.');
}

// MODIFIER UNE ANNÉE SCOLAIRE
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['modifier'])) {

    $id = (int)($_POST['id'] ?? 0);
    $libelle = trim($_POST['libelle'] ?? '');
    $dateDebut = $_POST['date_debut'] ?? '';
    $dateFin = $_POST['date_fin'] ?? '';

    if ($id <= 0 || $libelle === '' || $dateDebut === '' || $dateFin === '') {
        redirigerAvecMessage('Informations de modification invalides.', 'danger');
    }

    if ($dateFin <= $dateDebut) {
        redirigerAvecMessage(
            'La date de fin doit être postérieure à la date de début.',
            'danger'
        );
    }

    $stmt = $pdo->prepare("
        SELECT COUNT(*)
        FROM annees_scolaires
        WHERE libelle = ? AND id != ?
    ");
    $stmt->execute([$libelle, $id]);

    if ($stmt->fetchColumn() > 0) {
        redirigerAvecMessage('Ce libellé est déjà utilisé.', 'danger');
    }

    $stmt = $pdo->prepare("
        UPDATE annees_scolaires
        SET libelle = ?, date_debut = ?, date_fin = ?
        WHERE id = ?
    ");
    $stmt->execute([$libelle, $dateDebut, $dateFin, $id]);

    redirigerAvecMessage('Année scolaire modifiée avec succès.');
}

// ACTIVER UNE ANNÉE SCOLAIRE
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['activer'])) {

    $id = (int)($_POST['id'] ?? 0);

    try {
        $pdo->beginTransaction();

        $stmt = $pdo->prepare("
            SELECT id
            FROM annees_scolaires
            WHERE id = ?
            FOR UPDATE
        ");
        $stmt->execute([$id]);

        if (!$stmt->fetch()) {
            throw new Exception('Année scolaire introuvable.');
        }

        $pdo->exec("
            UPDATE annees_scolaires
            SET statut = 'inactive'
        ");

        $stmt = $pdo->prepare("
            UPDATE annees_scolaires
            SET statut = 'active'
            WHERE id = ?
        ");
        $stmt->execute([$id]);

        $pdo->commit();

        redirigerAvecMessage('Année scolaire activée avec succès.');

    } catch (Exception $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }

        redirigerAvecMessage(
            'Erreur lors de l’activation : ' . $e->getMessage(),
            'danger'
        );
    }
}

// SUPPRIMER UNE ANNÉE SCOLAIRE
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['supprimer'])) {

    $id = (int)($_POST['id'] ?? 0);

    try {
        $stmt = $pdo->prepare("
            SELECT statut
            FROM annees_scolaires
            WHERE id = ?
        ");
        $stmt->execute([$id]);

        $annee = $stmt->fetch(PDO::FETCH_ASSOC);

        if (!$annee) {
            throw new Exception('Année scolaire introuvable.');
        }

        if ($annee['statut'] === 'active') {
            throw new Exception('Impossible de supprimer l’année scolaire active.');
        }

        // Vérifier les classes liées
        $stmt = $pdo->prepare("
            SELECT COUNT(*)
            FROM classes
            WHERE annee_scolaire_id = ?
        ");
        $stmt->execute([$id]);

        if ((int)$stmt->fetchColumn() > 0) {
            throw new Exception(
                'Impossible de supprimer cette année : des classes y sont liées.'
            );
        }

        // Vérifier les paiements liés
        $stmt = $pdo->prepare("
            SELECT COUNT(*)
            FROM paiements
            WHERE annee_scolaire_id = ?
        ");
        $stmt->execute([$id]);

        if ((int)$stmt->fetchColumn() > 0) {
            throw new Exception(
                'Impossible de supprimer cette année : des paiements y sont liés.'
            );
        }

        $stmt = $pdo->prepare("
            DELETE FROM annees_scolaires
            WHERE id = ?
        ");
        $stmt->execute([$id]);

        redirigerAvecMessage('Année scolaire supprimée avec succès.');

    } catch (Exception $e) {
        redirigerAvecMessage($e->getMessage(), 'danger');
    }
}

// RECHERCHE
$recherche = trim($_GET['recherche'] ?? '');

$sql = "
    SELECT *
    FROM annees_scolaires
";

$params = [];

if ($recherche !== '') {
    $sql .= " WHERE libelle LIKE ?";
    $params[] = '%' . $recherche . '%';
}

$sql .= " ORDER BY date_debut DESC";

$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$annees = $stmt->fetchAll(PDO::FETCH_ASSOC);

// ANNÉE ACTIVE
$stmt = $pdo->query("
    SELECT *
    FROM annees_scolaires
    WHERE statut = 'active'
    LIMIT 1
");
$anneeActive = $stmt->fetch(PDO::FETCH_ASSOC);

// STATISTIQUES
$nombreAnnees = count($annees);

$stmt = $pdo->query("
    SELECT COUNT(*)
    FROM annees_scolaires
    WHERE statut = 'active'
");
$nombreActives = (int)$stmt->fetchColumn();

$stmt = $pdo->query("
    SELECT COUNT(*)
    FROM annees_scolaires
    WHERE statut = 'inactive'
");
$nombreInactives = (int)$stmt->fetchColumn();

function h($valeur) {
    return htmlspecialchars((string)$valeur, ENT_QUOTES, 'UTF-8');
}
?>

<!DOCTYPE html>
<html lang="fr">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>Gestion des années scolaires</title>

    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">

    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css" rel="stylesheet">

    <style>
        body {
            background: #f4f6f9;
            font-family: Arial, sans-serif;
        }

        .navbar {
            box-shadow: 0 2px 8px rgba(0,0,0,.08);
        }

        .page-title {
            font-weight: 700;
            color: #26364a;
        }

        .main-card {
            border: none;
            border-radius: 12px;
            box-shadow: 0 3px 12px rgba(0,0,0,.06);
        }

        .stat-card {
            border: none;
            border-radius: 12px;
            box-shadow: 0 3px 12px rgba(0,0,0,.05);
        }

        .stat-number {
            font-size: 27px;
            font-weight: 700;
        }

        .table th {
            background: #f8f9fa;
            white-space: nowrap;
        }

        .table td {
            vertical-align: middle;
        }

        .action-buttons {
            display: flex;
            justify-content: center;
            gap: 5px;
        }

        footer {
            color: #777;
            font-size: 13px;
        }
    </style>
</head>

<body>

<!-- NAVIGATION -->
<nav class="navbar navbar-expand-xl navbar-dark bg-dark">

    <div class="container-fluid">

        <a class="navbar-brand fw-bold" href="dashboard.php">
            <i class="bi bi-mortarboard-fill"></i>
            GESTION SCOLAIRE
        </a>

        <button class="navbar-toggler" type="button"
                data-bs-toggle="collapse"
                data-bs-target="#menuPrincipal">
            <span class="navbar-toggler-icon"></span>
        </button>

        <div class="collapse navbar-collapse" id="menuPrincipal">

            <ul class="navbar-nav me-auto mb-2 mb-xl-0">

                <li class="nav-item">
                    <a class="nav-link" href="dashboard.php">
                        <i class="bi bi-speedometer2"></i> Tableau de bord
                    </a>
                </li>

                <li class="nav-item">
                    <a class="nav-link" href="eleves.php">
                        <i class="bi bi-people"></i> Élèves
                    </a>
                </li>

                <li class="nav-item">
                    <a class="nav-link" href="classes.php">
                        <i class="bi bi-building"></i> Classes
                    </a>
                </li>

                <li class="nav-item">
                    <a class="nav-link active" href="annees_scolaires.php">
                        <i class="bi bi-calendar3"></i> Années scolaires
                    </a>
                </li>

                <li class="nav-item">
                    <a class="nav-link" href="paiements.php">
                        <i class="bi bi-cash-stack"></i> Paiements
                    </a>
                </li>

                <li class="nav-item">
                    <a class="nav-link" href="soldes.php">
                        <i class="bi bi-wallet2"></i> Situation des soldes
                    </a>
                </li>

                <li class="nav-item">
                    <a class="nav-link" href="depenses.php">
                        <i class="bi bi-arrow-down-circle"></i> Dépenses
                    </a>
                </li>

                <li class="nav-item">
                    <a class="nav-link" href="rapports.php">
                        <i class="bi bi-file-earmark-pdf"></i> Rapports
                    </a>
                </li>

                <li class="nav-item">
                    <a class="nav-link" href="graphiques.php">
                        <i class="bi bi-bar-chart"></i> Graphiques
                    </a>
                </li>

                <li class="nav-item">
                    <a class="nav-link" href="utilisateurs.php">
                        <i class="bi bi-person-gear"></i> Utilisateurs
                    </a>
                </li>

            </ul>

            <a href="../deconnexion.php" class="btn btn-outline-light btn-sm">
                <i class="bi bi-box-arrow-right"></i> Déconnexion
            </a>

        </div>
    </div>
</nav>

<!-- CONTENU -->
<div class="container-fluid px-4 py-4">

    <div class="d-flex flex-wrap justify-content-between align-items-center mb-4">

        <div>
            <h3 class="page-title">
                <i class="bi bi-calendar-range"></i>
                Gestion des années scolaires
            </h3>

            <p class="text-muted mb-0">
                Créer, modifier, activer et consulter les années scolaires.
            </p>
        </div>

        <button class="btn btn-primary mt-3 mt-md-0"
                data-bs-toggle="modal"
                data-bs-target="#modalAjout">

            <i class="bi bi-plus-circle"></i>
            Nouvelle année scolaire

        </button>

    </div>

    <!-- MESSAGE -->
    <?php if ($message !== ''): ?>

        <div class="alert alert-<?= h($typeMessage) ?> alert-dismissible fade show">

            <i class="bi bi-info-circle"></i>
            <?= h($message) ?>

            <button type="button" class="btn-close"
                    data-bs-dismiss="alert"></button>

        </div>

    <?php endif; ?>

    <!-- STATISTIQUES -->
    <div class="row g-3 mb-4">

        <div class="col-12 col-md-4">

            <div class="card stat-card">
                <div class="card-body">

                    <div class="text-muted">Années affichées</div>

                    <div class="stat-number text-primary">
                        <?= $nombreAnnees ?>
                    </div>

                </div>
            </div>

        </div>

        <div class="col-12 col-md-4">

            <div class="card stat-card">
                <div class="card-body">

                    <div class="text-muted">Années actives</div>

                    <div class="stat-number text-success">
                        <?= $nombreActives ?>
                    </div>

                </div>
            </div>

        </div>

        <div class="col-12 col-md-4">

            <div class="card stat-card">
                <div class="card-body">

                    <div class="text-muted">Années inactives</div>

                    <div class="stat-number text-secondary">
                        <?= $nombreInactives ?>
                    </div>

                </div>
            </div>

        </div>

    </div>

    <!-- ANNÉE ACTIVE -->
    <div class="card main-card mb-4">

        <div class="card-body">

            <h5 class="mb-3">
                <i class="bi bi-check-circle-fill text-success"></i>
                Année scolaire actuellement active
            </h5>

            <?php if ($anneeActive): ?>

                <div class="d-flex flex-wrap justify-content-between align-items-center">

                    <div>

                        <h4 class="text-success mb-1">
                            <?= h($anneeActive['libelle']) ?>
                        </h4>

                        <span class="text-muted">
                            Du <?= date('d/m/Y', strtotime($anneeActive['date_debut'])) ?>
                            au <?= date('d/m/Y', strtotime($anneeActive['date_fin'])) ?>
                        </span>

                    </div>

                    <span class="badge bg-success fs-6 mt-2">
                        <i class="bi bi-check-circle"></i>
                        Année active
                    </span>

                </div>

            <?php else: ?>

                <div class="alert alert-warning mb-0">
                    Aucune année scolaire n'est actuellement active.
                </div>

            <?php endif; ?>

        </div>

    </div>

    <!-- LISTE DES ANNÉES -->
    <div class="card main-card">

        <div class="card-header bg-white py-3">

            <div class="d-flex flex-wrap justify-content-between align-items-center gap-3">

                <h5 class="mb-0">
                    <i class="bi bi-list-ul"></i>
                    Liste des années scolaires
                </h5>

                <form method="GET" class="d-flex gap-2">

                    <input type="text"
                           name="recherche"
                           class="form-control"
                           placeholder="Rechercher une année..."
                           value="<?= h($recherche) ?>">

                    <button type="submit" class="btn btn-primary">
                        <i class="bi bi-search"></i>
                    </button>

                    <a href="annees_scolaires.php" class="btn btn-secondary">
                        <i class="bi bi-arrow-clockwise"></i>
                    </a>

                </form>

            </div>

        </div>

        <div class="card-body">

            <div class="table-responsive">

                <table class="table table-hover align-middle">

                    <thead>
                        <tr>
                            <th>#</th>
                            <th>Libellé</th>
                            <th>Date de début</th>
                            <th>Date de fin</th>
                            <th>Statut</th>
                            <th class="text-center">Actions</th>
                        </tr>
                    </thead>

                    <tbody>

                    <?php if (count($annees) > 0): ?>

                        <?php foreach ($annees as $index => $annee): ?>

                            <tr>

                                <td><?= $index + 1 ?></td>

                                <td class="fw-bold">
                                    <?= h($annee['libelle']) ?>
                                </td>

                                <td>
                                    <?= date('d/m/Y', strtotime($annee['date_debut'])) ?>
                                </td>

                                <td>
                                    <?= date('d/m/Y', strtotime($annee['date_fin'])) ?>
                                </td>

                                <td>

                                    <?php if ($annee['statut'] === 'active'): ?>

                                        <span class="badge bg-success">
                                            Active
                                        </span>

                                    <?php else: ?>

                                        <span class="badge bg-secondary">
                                            Inactive
                                        </span>

                                    <?php endif; ?>

                                </td>

                                <td>

                                    <div class="action-buttons">

                                        <!-- MODIFIER -->
                                        <button type="button"
                                                class="btn btn-sm btn-warning"
                                                title="Modifier"
                                                data-bs-toggle="modal"
                                                data-bs-target="#modalModifier"
                                                data-id="<?= (int)$annee['id'] ?>"
                                                data-libelle="<?= h($annee['libelle']) ?>"
                                                data-debut="<?= h($annee['date_debut']) ?>"
                                                data-fin="<?= h($annee['date_fin']) ?>">

                                            <i class="bi bi-pencil-square"></i>

                                        </button>

                                        <?php if ($annee['statut'] !== 'active'): ?>

                                            <!-- ACTIVER -->
                                            <form method="POST" class="d-inline">

                                                <input type="hidden"
                                                       name="id"
                                                       value="<?= (int)$annee['id'] ?>">

                                                <button type="submit"
                                                        name="activer"
                                                        class="btn btn-sm btn-success"
                                                        title="Activer"
                                                        onclick="return confirm('Voulez-vous activer cette année scolaire ?')">

                                                    <i class="bi bi-check-circle"></i>

                                                </button>

                                            </form>

                                            <!-- SUPPRIMER -->
                                            <form method="POST" class="d-inline">

                                                <input type="hidden"
                                                       name="id"
                                                       value="<?= (int)$annee['id'] ?>">

                                                <button type="submit"
                                                        name="supprimer"
                                                        class="btn btn-sm btn-danger"
                                                        title="Supprimer"
                                                        onclick="return confirm('Voulez-vous vraiment supprimer cette année scolaire ?')">

                                                    <i class="bi bi-trash"></i>

                                                </button>

                                            </form>

                                        <?php endif; ?>

                                    </div>

                                </td>

                            </tr>

                        <?php endforeach; ?>

                    <?php else: ?>

                        <tr>

                            <td colspan="6" class="text-center text-muted py-4">

                                <i class="bi bi-calendar-x fs-3 d-block mb-2"></i>

                                Aucune année scolaire trouvée.

                            </td>

                        </tr>

                    <?php endif; ?>

                    </tbody>

                </table>

            </div>

        </div>

    </div>

    <footer class="text-center py-4">
        &copy; <?= date('Y') ?> - Application de gestion scolaire.
        Tous droits réservés.
    </footer>

</div>

<!-- MODAL AJOUT -->
<div class="modal fade" id="modalAjout" tabindex="-1">

    <div class="modal-dialog">

        <div class="modal-content">

            <form method="POST">

                <div class="modal-header">

                    <h5 class="modal-title">
                        <i class="bi bi-plus-circle"></i>
                        Ajouter une année scolaire
                    </h5>

                    <button type="button" class="btn-close"
                            data-bs-dismiss="modal"></button>

                </div>

                <div class="modal-body">

                    <div class="mb-3">

                        <label class="form-label">
                            Libellé de l'année scolaire
                        </label>

                        <input type="text"
                               name="libelle"
                               class="form-control"
                               placeholder="Exemple : 2026-2027"
                               required>

                    </div>

                    <div class="mb-3">

                        <label class="form-label">
                            Date de début
                        </label>

                        <input type="date"
                               name="date_debut"
                               class="form-control"
                               required>

                    </div>

                    <div class="mb-3">

                        <label class="form-label">
                            Date de fin
                        </label>

                        <input type="date"
                               name="date_fin"
                               class="form-control"
                               required>

                    </div>

                </div>

                <div class="modal-footer">

                    <button type="button"
                            class="btn btn-secondary"
                            data-bs-dismiss="modal">
                        Annuler
                    </button>

                    <button type="submit"
                            name="ajouter"
                            class="btn btn-primary">

                        <i class="bi bi-save"></i>
                        Enregistrer

                    </button>

                </div>

            </form>

        </div>

    </div>

</div>

<!-- MODAL MODIFICATION -->
<div class="modal fade" id="modalModifier" tabindex="-1">

    <div class="modal-dialog">

        <div class="modal-content">

            <form method="POST">

                <div class="modal-header">

                    <h5 class="modal-title">
                        <i class="bi bi-pencil-square"></i>
                        Modifier une année scolaire
                    </h5>

                    <button type="button" class="btn-close"
                            data-bs-dismiss="modal"></button>

                </div>

                <div class="modal-body">

                    <input type="hidden"
                           name="id"
                           id="modifier_id">

                    <div class="mb-3">

                        <label class="form-label">
                            Libellé
                        </label>

                        <input type="text"
                               name="libelle"
                               id="modifier_libelle"
                               class="form-control"
                               required>

                    </div>

                    <div class="mb-3">

                        <label class="form-label">
                            Date de début
                        </label>

                        <input type="date"
                               name="date_debut"
                               id="modifier_debut"
                               class="form-control"
                               required>

                    </div>

                    <div class="mb-3">

                        <label class="form-label">
                            Date de fin
                        </label>

                        <input type="date"
                               name="date_fin"
                               id="modifier_fin"
                               class="form-control"
                               required>

                    </div>

                </div>

                <div class="modal-footer">

                    <button type="button"
                            class="btn btn-secondary"
                            data-bs-dismiss="modal">
                        Annuler
                    </button>

                    <button type="submit"
                            name="modifier"
                            class="btn btn-warning">

                        <i class="bi bi-pencil"></i>
                        Enregistrer les modifications

                    </button>

                </div>

            </form>

        </div>

    </div>

</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>

<script>
const modalModifier = document.getElementById('modalModifier');

modalModifier.addEventListener('show.bs.modal', function (event) {

    const bouton = event.relatedTarget;

    document.getElementById('modifier_id').value =
        bouton.getAttribute('data-id');

    document.getElementById('modifier_libelle').value =
        bouton.getAttribute('data-libelle');

    document.getElementById('modifier_debut').value =
        bouton.getAttribute('data-debut');

    document.getElementById('modifier_fin').value =
        bouton.getAttribute('data-fin');
});
</script>

</body>
</html>
