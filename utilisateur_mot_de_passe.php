
<?php
require_once "../includes/auth.php";
require_once "../config/database.php";

exigerRole("administrateur");

function e($valeur) {
    return htmlspecialchars((string)$valeur, ENT_QUOTES, 'UTF-8');
}

// Récupérer l'identifiant
$id = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT);

if (!$id || $id <= 0) {
    header("Location: utilisateurs.php?error=" . urlencode("Identifiant invalide."));
    exit;
}

// Récupérer l'utilisateur
$stmt = $pdo->prepare(
    "SELECT id, nom, prenom, email, role
     FROM utilisateurs
     WHERE id = ?"
);
$stmt->execute([$id]);

$utilisateur = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$utilisateur) {
    header("Location: utilisateurs.php?error=" . urlencode("Utilisateur introuvable."));
    exit;
}

$erreurs = [];

if ($_SERVER["REQUEST_METHOD"] === "POST") {

    $motDePasse = $_POST["mot_de_passe"] ?? "";
    $confirmation = $_POST["confirmation"] ?? "";

    if ($motDePasse === "" || $confirmation === "") {
        $erreurs[] = "Veuillez remplir les deux champs.";
    }

    if (strlen($motDePasse) < 8) {
        $erreurs[] = "Le mot de passe doit contenir au moins 8 caractères.";
    }

    if ($motDePasse !== $confirmation) {
        $erreurs[] = "Les deux mots de passe ne correspondent pas.";
    }

    if (empty($erreurs)) {

        try {

            $hash = password_hash($motDePasse, PASSWORD_DEFAULT);

            $update = $pdo->prepare(
                "UPDATE utilisateurs
                 SET mot_de_passe = :mot_de_passe
                 WHERE id = :id"
            );

            $update->execute([
                ':mot_de_passe' => $hash,
                ':id' => $id
            ]);

            header("Location: utilisateurs.php?success=" .
                urlencode("Mot de passe réinitialisé avec succès."));
            exit;

        } catch (PDOException $e) {

            $erreurs[] = "Erreur lors de la modification du mot de passe.";

        }
    }
}
?>

<!DOCTYPE html>
<html lang="fr">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">

    <title>Réinitialiser le mot de passe</title>

    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css"
          rel="stylesheet">

    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.css"
          rel="stylesheet">
</head>

<body class="bg-light">

<div class="container py-5">

    <div class="row justify-content-center">

        <div class="col-lg-7">

            <div class="mb-4">
                <a href="utilisateurs.php" class="btn btn-outline-secondary">
                    <i class="bi bi-arrow-left"></i>
                    Retour aux utilisateurs
                </a>
            </div>

            <div class="card border-0 shadow-sm">

                <div class="card-header bg-info text-white py-3">
                    <h4 class="mb-0">
                        <i class="bi bi-key-fill"></i>
                        Réinitialiser le mot de passe
                    </h4>
                </div>

                <div class="card-body p-4">

                    <div class="alert alert-light border">
                        <strong>Utilisateur :</strong>
                        <?= e($utilisateur['nom'] . ' ' . $utilisateur['prenom']) ?>
                        <br>

                        <strong>Email :</strong>
                        <?= e($utilisateur['email']) ?>
                        <br>

                        <strong>Rôle :</strong>
                        <?= e($utilisateur['role']) ?>
                    </div>

                    <?php if (!empty($erreurs)): ?>
                        <div class="alert alert-danger">
                            <ul class="mb-0">
                                <?php foreach ($erreurs as $erreur): ?>
                                    <li><?= e($erreur) ?></li>
                                <?php endforeach; ?>
                            </ul>
                        </div>
                    <?php endif; ?>

                    <form method="POST">

                        <div class="mb-3">
                            <label class="form-label">
                                Nouveau mot de passe *
                            </label>

                            <input type="password"
                                   name="mot_de_passe"
                                   class="form-control"
                                   minlength="8"
                                   autocomplete="new-password"
                                   required>
                        </div>

                        <div class="mb-4">
                            <label class="form-label">
                                Confirmer le nouveau mot de passe *
                            </label>

                            <input type="password"
                                   name="confirmation"
                                   class="form-control"
                                   minlength="8"
                                   autocomplete="new-password"
                                   required>
                        </div>

                        <div class="alert alert-warning">
                            <i class="bi bi-exclamation-triangle"></i>
                            Le nouveau mot de passe remplacera définitivement
                            l'ancien mot de passe de cet utilisateur.
                        </div>

                        <div class="d-flex justify-content-end gap-2">

                            <a href="utilisateurs.php"
                               class="btn btn-outline-secondary">
                                Annuler
                            </a>

                            <button type="submit" class="btn btn-info text-white">
                                <i class="bi bi-check-circle"></i>
                                Modifier le mot de passe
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
