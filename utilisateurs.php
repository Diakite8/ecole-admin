
<?php
require_once "../includes/auth.php";
require_once "../config/database.php";

exigerRole("administrateur");

// Fonction de protection contre les injections HTML
function e($valeur) {
    return htmlspecialchars((string)$valeur, ENT_QUOTES, 'UTF-8');
}

// --------------------------------------------------
// CHANGER LE STATUT D'UN UTILISATEUR
// --------------------------------------------------

if (
    $_SERVER['REQUEST_METHOD'] === 'POST'
    && isset($_POST['changer_statut'])
) {

    $idUtilisateur = filter_var(
        $_POST['id_utilisateur'] ?? null,
        FILTER_VALIDATE_INT
    );

    $nouveauStatut = $_POST['nouveau_statut'] ?? '';

    if (!$idUtilisateur || $idUtilisateur <= 0) {

        header("Location: utilisateurs.php?error=" .
            urlencode("Identifiant utilisateur invalide."));
        exit;
    }

    if (!in_array($nouveauStatut, ['actif', 'inactif'], true)) {

        header("Location: utilisateurs.php?error=" .
            urlencode("Statut invalide."));
        exit;
    }

    // Protection du compte administrateur principal
    if ($idUtilisateur === 1) {

        header("Location: utilisateurs.php?error=" .
            urlencode("Le compte administrateur principal est protégé."));
        exit;
    }

    // Empêcher la désactivation de son propre compte
    if (
        $idUtilisateur === (int)$_SESSION['utilisateur_id']
        && $nouveauStatut === 'inactif'
    ) {

        header("Location: utilisateurs.php?error=" .
            urlencode("Vous ne pouvez pas désactiver votre propre compte."));
        exit;
    }

    try {

        $updateStatut = $pdo->prepare(
            "UPDATE utilisateurs
             SET statut = :statut
             WHERE id = :id"
        );

        $updateStatut->execute([
            ':statut' => $nouveauStatut,
            ':id' => $idUtilisateur
        ]);

        header("Location: utilisateurs.php?success=" .
            urlencode("Statut de l'utilisateur modifié avec succès."));
        exit;

    } catch (PDOException $e) {

        header("Location: utilisateurs.php?error=" .
            urlencode("Erreur lors du changement de statut."));
        exit;
    }
}

// --------------------------------------------------
// RECHERCHE
// --------------------------------------------------

$recherche = trim($_GET['recherche'] ?? '');

$where = "";
$params = [];

if ($recherche !== '') {

    $where = "WHERE nom LIKE :nom
              OR prenom LIKE :prenom
              OR email LIKE :email
              OR telephone LIKE :telephone";

    $params = [
        ':nom' => "%$recherche%",
        ':prenom' => "%$recherche%",
        ':email' => "%$recherche%",
        ':telephone' => "%$recherche%"
    ];
}

// --------------------------------------------------
// PAGINATION
// --------------------------------------------------

$parPage = 10;

$page = max(1, (int)($_GET['page'] ?? 1));

$debut = ($page - 1) * $parPage;

// --------------------------------------------------
// NOMBRE TOTAL D'UTILISATEURS
// --------------------------------------------------

$sqlTotal = "SELECT COUNT(*)
             FROM utilisateurs
             $where";

$stmtTotal = $pdo->prepare($sqlTotal);
$stmtTotal->execute($params);

$totalUtilisateurs = (int)$stmtTotal->fetchColumn();

$totalPages = max(1, (int)ceil($totalUtilisateurs / $parPage));

// Corriger la page si elle dépasse le nombre de pages
if ($page > $totalPages) {

    $page = $totalPages;
    $debut = ($page - 1) * $parPage;
}

// --------------------------------------------------
// RÉCUPÉRER LES UTILISATEURS
// --------------------------------------------------

$sql = "SELECT
            id,
            nom,
            prenom,
            email,
            telephone,
            role,
            statut,
            date_creation
        FROM utilisateurs
        $where
        ORDER BY id DESC
        LIMIT :limite OFFSET :debut";

$stmt = $pdo->prepare($sql);

foreach ($params as $cle => $valeur) {
    $stmt->bindValue($cle, $valeur, PDO::PARAM_STR);
}

$stmt->bindValue(':limite', $parPage, PDO::PARAM_INT);
$stmt->bindValue(':debut', $debut, PDO::PARAM_INT);

$stmt->execute();

$utilisateurs = $stmt->fetchAll(PDO::FETCH_ASSOC);

// --------------------------------------------------
// LIBELLÉS DES RÔLES
// --------------------------------------------------

$roles = [
    'administrateur' => 'Administrateur',
    'comptable' => 'Comptable',
    'secretaire' => 'Secrétaire'
];

?>

<!DOCTYPE html>
<html lang="fr">

<head>

    <meta charset="UTF-8">

    <meta name="viewport"
          content="width=device-width, initial-scale=1">

    <title>Gestion des utilisateurs</title>

    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css"
          rel="stylesheet">

    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.css"
          rel="stylesheet">

    <style>

        body {
            background-color: #f4f6f9;
        }

        .page-title {
            font-weight: 700;
            color: #263445;
        }

        .card {
            border: none;
            border-radius: 12px;
        }

        .table th {
            white-space: nowrap;
            font-size: 13px;
        }

        .table td {
            vertical-align: middle;
            font-size: 14px;
        }

        .action-buttons {
            display: flex;
            justify-content: center;
            gap: 5px;
            flex-wrap: wrap;
        }

        .stat-card {
            border-left: 4px solid #0d6efd;
        }

    </style>

</head>

<body>

<div class="container-fluid px-4 py-4">

    <!-- EN-TÊTE -->

    <div class="d-flex flex-wrap justify-content-between align-items-center mb-4">

        <div>

            <h3 class="page-title mb-1">
                <i class="bi bi-people-fill text-primary"></i>
                Gestion des utilisateurs
            </h3>

            <p class="text-muted mb-0">
                Gestion des comptes administrateurs, comptables et secrétaires.
            </p>

        </div>

        <div class="mt-3 mt-md-0">

            <a href="utilisateur_ajouter.php"
               class="btn btn-primary">

                <i class="bi bi-person-plus-fill"></i>
                Ajouter un utilisateur

            </a>

        </div>

    </div>

    <!-- MESSAGES -->

    <?php if (isset($_GET['success'])): ?>

        <div class="alert alert-success alert-dismissible fade show">

            <i class="bi bi-check-circle-fill"></i>

            <?= e($_GET['success']) ?>

            <button type="button"
                    class="btn-close"
                    data-bs-dismiss="alert">
            </button>

        </div>

    <?php endif; ?>


    <?php if (isset($_GET['error'])): ?>

        <div class="alert alert-danger alert-dismissible fade show">

            <i class="bi bi-exclamation-triangle-fill"></i>

            <?= e($_GET['error']) ?>

            <button type="button"
                    class="btn-close"
                    data-bs-dismiss="alert">
            </button>

        </div>

    <?php endif; ?>


    <!-- STATISTIQUE -->

    <div class="row mb-4">

        <div class="col-md-4">

            <div class="card shadow-sm stat-card">

                <div class="card-body">

                    <div class="text-muted small">
                        Nombre total d'utilisateurs
                    </div>

                    <h3 class="fw-bold mb-0">
                        <?= $totalUtilisateurs ?>
                    </h3>

                </div>

            </div>

        </div>

    </div>


    <!-- TABLEAU PRINCIPAL -->

    <div class="card shadow-sm">

        <div class="card-body p-4">

            <!-- RECHERCHE -->

            <form method="GET" class="row g-2 mb-4">

                <div class="col-md-6">

                    <input
                        type="text"
                        name="recherche"
                        class="form-control"
                        placeholder="Rechercher par nom, prénom, email ou téléphone..."
                        value="<?= e($recherche) ?>"
                    >

                </div>

                <div class="col-auto">

                    <button type="submit"
                            class="btn btn-primary">

                        <i class="bi bi-search"></i>
                        Rechercher

                    </button>

                </div>

                <div class="col-auto">

                    <a href="utilisateurs.php"
                       class="btn btn-outline-secondary">

                        <i class="bi bi-arrow-counterclockwise"></i>
                        Réinitialiser

                    </a>

                </div>

            </form>


            <!-- TABLEAU -->

            <div class="table-responsive">

                <table class="table table-hover align-middle">

                    <thead class="table-dark">

                        <tr>

                            <th>ID</th>
                            <th>Nom et prénom</th>
                            <th>Email</th>
                            <th>Téléphone</th>
                            <th>Rôle</th>
                            <th>Statut</th>
                            <th>Date de création</th>
                            <th class="text-center">Actions</th>

                        </tr>

                    </thead>

                    <tbody>

                    <?php if (!empty($utilisateurs)): ?>

                        <?php foreach ($utilisateurs as $u): ?>

                            <tr>

                                <!-- IDENTIFIANT -->

                                <td>
                                    <?= (int)$u['id'] ?>
                                </td>


                                <!-- NOM ET PRÉNOM -->

                                <td class="fw-semibold">

                                    <?= e($u['nom']) ?>
                                    <?= e($u['prenom']) ?>

                                    <?php if ((int)$u['id'] === 1): ?>

                                        <span class="badge bg-dark">
                                            Principal
                                        </span>

                                    <?php endif; ?>

                                </td>


                                <!-- EMAIL -->

                                <td>
                                    <?= e($u['email']) ?>
                                </td>


                                <!-- TÉLÉPHONE -->

                                <td>
                                    <?= e($u['telephone']) ?>
                                </td>


                                <!-- RÔLE -->

                                <td>

                                    <?php
                                    $role = $u['role'];
                                    ?>

                                    <span class="badge bg-primary">

                                        <?= e($roles[$role] ?? $role) ?>

                                    </span>

                                </td>


                                <!-- STATUT -->

                                <td>

                                    <?php if ($u['statut'] === 'actif'): ?>

                                        <span class="badge bg-success">
                                            Actif
                                        </span>

                                    <?php else: ?>

                                        <span class="badge bg-secondary">
                                            Inactif
                                        </span>

                                    <?php endif; ?>

                                </td>


                                <!-- DATE -->

                                <td>
                                    <?= e($u['date_creation']) ?>
                                </td>


                                <!-- ACTIONS -->

                                <td>

                                    <div class="action-buttons">

                                        <!-- MODIFIER -->

                                        <a
                                            href="utilisateur_modifier.php?id=<?= (int)$u['id'] ?>"
                                            class="btn btn-sm btn-warning"
                                            title="Modifier"
                                        >

                                            <i class="bi bi-pencil-square"></i>

                                        </a>


                                        <!-- MOT DE PASSE -->

                                        <a
                                            href="utilisateur_mot_de_passe.php?id=<?= (int)$u['id'] ?>"
                                            class="btn btn-sm btn-info text-white"
                                            title="Réinitialiser le mot de passe"
                                        >

                                            <i class="bi bi-key-fill"></i>

                                        </a>


                                        <?php if (
                                            (int)$u['id'] !== 1
                                            && (int)$u['id'] !== (int)$_SESSION['utilisateur_id']
                                        ): ?>


                                            <!-- ACTIVER / DÉSACTIVER -->

                                            <form
                                                method="POST"
                                                class="d-inline"
                                            >

                                                <input
                                                    type="hidden"
                                                    name="id_utilisateur"
                                                    value="<?= (int)$u['id'] ?>"
                                                >

                                                <input
                                                    type="hidden"
                                                    name="nouveau_statut"
                                                    value="<?= $u['statut'] === 'actif' ? 'inactif' : 'actif' ?>"
                                                >

                                                <button
                                                    type="submit"
                                                    name="changer_statut"
                                                    class="btn btn-sm <?= $u['statut'] === 'actif' ? 'btn-secondary' : 'btn-success' ?>"
                                                    title="<?= $u['statut'] === 'actif' ? 'Désactiver' : 'Activer' ?>"
                                                    onclick="return confirm('Voulez-vous vraiment changer le statut de cet utilisateur ?')"
                                                >

                                                    <i class="bi <?= $u['statut'] === 'actif' ? 'bi-person-slash' : 'bi-person-check' ?>"></i>

                                                </button>

                                            </form>


                                            <!-- SUPPRIMER -->

                                            <a
                                                href="utilisateur_supprimer.php?id=<?= (int)$u['id'] ?>"
                                                class="btn btn-sm btn-danger"
                                                title="Supprimer"
                                            >

                                                <i class="bi bi-trash"></i>

                                            </a>

                                        <?php endif; ?>

                                    </div>

                                </td>

                            </tr>

                        <?php endforeach; ?>

                    <?php else: ?>

                        <tr>

                            <td colspan="8"
                                class="text-center py-5 text-muted">

                                <i class="bi bi-people fs-1 d-block mb-2"></i>

                                Aucun utilisateur trouvé.

                            </td>

                        </tr>

                    <?php endif; ?>

                    </tbody>

                </table>

            </div>


            <!-- PAGINATION -->

            <?php if ($totalPages > 1): ?>

                <nav aria-label="Pagination des utilisateurs">

                    <ul class="pagination justify-content-center mt-4">

                        <!-- PAGE PRÉCÉDENTE -->

                        <li class="page-item <?= $page <= 1 ? 'disabled' : '' ?>">

                            <a class="page-link"
                               href="?page=<?= max(1, $page - 1) ?>&recherche=<?= urlencode($recherche) ?>">

                                Précédent

                            </a>

                        </li>


                        <!-- NUMÉROS DES PAGES -->

                        <?php for ($i = 1; $i <= $totalPages; $i++): ?>

                            <li class="page-item <?= $page === $i ? 'active' : '' ?>">

                                <a class="page-link"
                                   href="?page=<?= $i ?>&recherche=<?= urlencode($recherche) ?>">

                                    <?= $i ?>

                                </a>

                            </li>

                        <?php endfor; ?>


                        <!-- PAGE SUIVANTE -->

                        <li class="page-item <?= $page >= $totalPages ? 'disabled' : '' ?>">

                            <a class="page-link"
                               href="?page=<?= min($totalPages, $page + 1) ?>&recherche=<?= urlencode($recherche) ?>">

                                Suivant

                            </a>

                        </li>

                    </ul>

                </nav>

            <?php endif; ?>

        </div>

    </div>


    <!-- PIED DE PAGE -->

    <div class="d-flex justify-content-between mt-3 text-muted small">

        <span>
            Total : <strong><?= $totalUtilisateurs ?></strong> utilisateur(s)
        </span>

        <span>
            Page <?= $page ?> sur <?= $totalPages ?>
        </span>

    </div>

</div>


<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>

</body>
</html>
