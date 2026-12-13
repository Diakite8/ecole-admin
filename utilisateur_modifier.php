
<?php
require_once "../includes/auth.php";
require_once "../config/database.php";

exigerRole("administrateur");

function e($valeur) {
    return htmlspecialchars((string)$valeur, ENT_QUOTES, 'UTF-8');
}

$id = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT);

if (!$id || $id <= 0) {
    header("Location: utilisateurs.php?error=" . urlencode("Identifiant invalide."));
    exit;
}

// Protection du compte administrateur principal
if ($id === 1) {
    header("Location: utilisateurs.php?error=" . urlencode("Le compte administrateur principal ne peut pas être modifié."));
    exit;
}

// Récupérer l'utilisateur
$stmt = $pdo->prepare("SELECT * FROM utilisateurs WHERE id = ?");
$stmt->execute([$id]);
$utilisateur = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$utilisateur) {
    header("Location: utilisateurs.php?error=" . urlencode("Utilisateur introuvable."));
    exit;
}

$erreurs = [];

$nom = $utilisateur['nom'];
$prenom = $utilisateur['prenom'];
$email = $utilisateur['email'];
$telephone = $utilisateur['telephone'];
$role = $utilisateur['role'];
$statut = $utilisateur['statut'];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    $nom = trim($_POST['nom'] ?? '');
    $prenom = trim($_POST['prenom'] ?? '');
    $email = trim($_POST['email'] ?? '');
    $telephone = trim($_POST['telephone'] ?? '');
    $role = $_POST['role'] ?? '';
    $statut = $_POST['statut'] ?? '';

    // Vérification des champs
    if ($nom === '' || $prenom === '' || $email === '') {
        $erreurs[] = "Veuillez remplir le nom, le prénom et l'adresse email.";
    }

    if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $erreurs[] = "L'adresse email est invalide.";
    }

    // Vérification des rôles autorisés
    $rolesAutorises = [
        'administrateur',
        'comptable',
        'secretaire'
    ];

    if (!in_array($role, $rolesAutorises, true)) {
        $erreurs[] = "Le rôle sélectionné est invalide.";
    }

    // Vérification du statut
    $statutsAutorises = ['actif', 'inactif'];

    if (!in_array($statut, $statutsAutorises, true)) {
        $erreurs[] = "Le statut sélectionné est invalide.";
    }

    // Vérifier si l'email appartient à un autre compte
    if (empty($erreurs)) {

        $verification = $pdo->prepare(
            "SELECT id FROM utilisateurs
             WHERE email = :email AND id != :id
             LIMIT 1"
        );

        $verification->execute([
            ':email' => $email,
            ':id' => $id
        ]);

        if ($verification->fetch()) {
            $erreurs[] = "Cette adresse email est déjà utilisée par un autre compte.";
        }
    }

    // Enregistrement des modifications
    if (empty($erreurs)) {

        try {

            $sql = "UPDATE utilisateurs SET
                        nom = :nom,
                        prenom = :prenom,
                        email = :email,
                        telephone = :telephone,
                        role = :role,
                        statut = :statut
                    WHERE id = :id";

            $update = $pdo->prepare($sql);

            $update->execute([
                ':nom' => $nom,
                ':prenom' => $prenom,
                ':email' => $email,
                ':telephone' => $telephone,
                ':role' => $role,
                ':statut' => $statut,
                ':id' => $id
            ]);

            header("Location: utilisateurs.php?success=" .
                urlencode("Utilisateur modifié avec succès."));
            exit;

        } catch (PDOException $e) {
            $erreurs[] = "Une erreur est survenue pendant la modification.";
        }
    }
}
?>

<!DOCTYPE html>
<html lang="fr">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">

    <title>Modifier un utilisateur</title>

    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css"
          rel="stylesheet">

    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.css"
          rel="stylesheet">
</head>

<body class="bg-light">

<div class="container py-5">

    <div class="row justify-content-center">

        <div class="col-lg-8">

            <div class="mb-4">
                <a href="utilisateurs.php" class="btn btn-outline-secondary">
                    <i class="bi bi-arrow-left"></i>
                    Retour aux utilisateurs
                </a>
            </div>

            <div class="card border-0 shadow-sm">

                <div class="card-header bg-warning py-3">
                    <h4 class="mb-0">
                        <i class="bi bi-pencil-square"></i>
                        Modifier un utilisateur
                    </h4>
                </div>

                <div class="card-body p-4">

                    <p class="text-muted">
                        Modifiez les informations du compte sélectionné.
                    </p>

                    <?php if (!empty($erreurs)): ?>
                        <div class="alert alert-danger">
                            <strong>Attention :</strong>
                            <ul class="mb-0 mt-2">
                                <?php foreach ($erreurs as $erreur): ?>
                                    <li><?= e($erreur) ?></li>
                                <?php endforeach; ?>
                            </ul>
                        </div>
                    <?php endif; ?>

                    <form method="POST">

                        <div class="row g-3">

                            <div class="col-md-6">
                                <label class="form-label">Nom *</label>
                                <input type="text"
                                       name="nom"
                                       class="form-control"
                                       value="<?= e($nom) ?>"
                                       required>
                            </div>

                            <div class="col-md-6">
                                <label class="form-label">Prénom *</label>
                                <input type="text"
                                       name="prenom"
                                       class="form-control"
                                       value="<?= e($prenom) ?>"
                                       required>
                            </div>

                            <div class="col-md-6">
                                <label class="form-label">Adresse email *</label>
                                <input type="email"
                                       name="email"
                                       class="form-control"
                                       value="<?= e($email) ?>"
                                       required>
                            </div>

                            <div class="col-md-6">
                                <label class="form-label">Téléphone</label>
                                <input type="text"
                                       name="telephone"
                                       class="form-control"
                                       value="<?= e($telephone) ?>">
                            </div>

                            <div class="col-md-6">
                                <label class="form-label">Rôle *</label>
                                <select name="role" class="form-select" required>

                                    <option value="administrateur"
                                        <?= $role === 'administrateur' ? 'selected' : '' ?>>
                                        Administrateur
                                    </option>

                                    <option value="comptable"
                                        <?= $role === 'comptable' ? 'selected' : '' ?>>
                                        Comptable
                                    </option>

                                    <option value="secretaire"
                                        <?= $role === 'secretaire' ? 'selected' : '' ?>>
                                        Secrétaire
                                    </option>

                                </select>
                            </div>

                            <div class="col-md-6">
                                <label class="form-label">Statut *</label>
                                <select name="statut" class="form-select" required>

                                    <option value="actif"
                                        <?= $statut === 'actif' ? 'selected' : '' ?>>
                                        Actif
                                    </option>

                                    <option value="inactif"
                                        <?= $statut === 'inactif' ? 'selected' : '' ?>>
                                        Inactif
                                    </option>

                                </select>
                            </div>

                        </div>

                        <hr class="my-4">

                        <div class="d-flex justify-content-end gap-2">

                            <a href="utilisateurs.php"
                               class="btn btn-outline-secondary">
                                Annuler
                            </a>

                            <button type="submit" class="btn btn-warning">
                                <i class="bi bi-save"></i>
                                Enregistrer les modifications
                            </button>

                        </div>

                    </form>

                </div>
            </div>

        </div>
    </div>

</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>

</body>
</html>
