
<?php
require_once "../includes/auth.php";
require_once "../config/database.php";

exigerRole("administrateur");

$erreurs = [];

$nom = "";
$prenom = "";
$email = "";
$telephone = "";
$role = "secretaire";

if ($_SERVER["REQUEST_METHOD"] === "POST") {

    $nom = trim($_POST["nom"] ?? "");
    $prenom = trim($_POST["prenom"] ?? "");
    $email = trim($_POST["email"] ?? "");
    $telephone = trim($_POST["telephone"] ?? "");
    $role = $_POST["role"] ?? "secretaire";

    $mot_de_passe = $_POST["mot_de_passe"] ?? "";
    $confirmation = $_POST["confirmation"] ?? "";

    // Vérifier les champs obligatoires
    if ($nom === "" || $prenom === "" || $email === "" ||
        $mot_de_passe === "" || $confirmation === "") {
        $erreurs[] = "Veuillez remplir tous les champs obligatoires.";
    }

    // Vérifier l'adresse email
    if ($email !== "" && !filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $erreurs[] = "L'adresse email est invalide.";
    }

    // Vérifier le rôle
    $rolesAutorises = ["administrateur", "comptable", "secretaire"];

    if (!in_array($role, $rolesAutorises, true)) {
        $erreurs[] = "Le rôle sélectionné est invalide.";
    }

    // Vérifier le mot de passe
    if ($mot_de_passe !== "" && strlen($mot_de_passe) < 8) {
        $erreurs[] = "Le mot de passe doit contenir au moins 8 caractères.";
    }

    if ($mot_de_passe !== $confirmation) {
        $erreurs[] = "Les deux mots de passe ne correspondent pas.";
    }

    // Vérifier si l'email existe déjà
    if (empty($erreurs)) {

        $verification = $pdo->prepare(
            "SELECT id FROM utilisateurs WHERE email = ? LIMIT 1"
        );

        $verification->execute([$email]);

        if ($verification->fetch()) {
            $erreurs[] = "Cette adresse email est déjà utilisée.";
        }
    }

    // Enregistrer l'utilisateur
    if (empty($erreurs)) {

        $motDePasseHash = password_hash(
            $mot_de_passe,
            PASSWORD_DEFAULT
        );

        try {

            $sql = "INSERT INTO utilisateurs
                    (nom, prenom, email, telephone, mot_de_passe,
                     role, statut, date_creation)
                    VALUES
                    (:nom, :prenom, :email, :telephone, :mot_de_passe,
                     :role, 'actif', NOW())";

            $stmt = $pdo->prepare($sql);

            $stmt->execute([
                ":nom" => $nom,
                ":prenom" => $prenom,
                ":email" => $email,
                ":telephone" => $telephone,
                ":mot_de_passe" => $motDePasseHash,
                ":role" => $role
            ]);

            header("Location: utilisateurs.php?success=" .
                urlencode("Utilisateur ajouté avec succès."));
            exit;

        } catch (PDOException $e) {

            $erreurs[] = "Erreur lors de l'enregistrement. Vérifiez les informations saisies.";

        }
    }
}
?>

<!DOCTYPE html>
<html lang="fr">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">

    <title>Ajouter un utilisateur</title>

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

                <div class="card-header bg-primary text-white py-3">
                    <h4 class="mb-0">
                        <i class="bi bi-person-plus-fill"></i>
                        Ajouter un utilisateur
                    </h4>
                </div>

                <div class="card-body p-4">

                    <p class="text-muted mb-4">
                        Remplissez les informations pour créer un nouveau compte.
                    </p>

                    <?php if (!empty($erreurs)): ?>

                        <div class="alert alert-danger">
                            <strong>Veuillez corriger les erreurs :</strong>

                            <ul class="mb-0 mt-2">
                                <?php foreach ($erreurs as $erreur): ?>
                                    <li>
                                        <?= htmlspecialchars($erreur, ENT_QUOTES, 'UTF-8') ?>
                                    </li>
                                <?php endforeach; ?>
                            </ul>
                        </div>

                    <?php endif; ?>

                    <form method="POST">

                        <div class="row g-3">

                            <div class="col-md-6">
                                <label class="form-label">
                                    Nom <span class="text-danger">*</span>
                                </label>

                                <input type="text"
                                       name="nom"
                                       class="form-control"
                                       value="<?= htmlspecialchars($nom, ENT_QUOTES, 'UTF-8') ?>"
                                       required>
                            </div>

                            <div class="col-md-6">
                                <label class="form-label">
                                    Prénom <span class="text-danger">*</span>
                                </label>

                                <input type="text"
                                       name="prenom"
                                       class="form-control"
                                       value="<?= htmlspecialchars($prenom, ENT_QUOTES, 'UTF-8') ?>"
                                       required>
                            </div>

                            <div class="col-md-6">
                                <label class="form-label">
                                    Adresse email <span class="text-danger">*</span>
                                </label>

                                <input type="email"
                                       name="email"
                                       class="form-control"
                                       value="<?= htmlspecialchars($email, ENT_QUOTES, 'UTF-8') ?>"
                                       required>
                            </div>

                            <div class="col-md-6">
                                <label class="form-label">
                                    Téléphone
                                </label>

                                <input type="text"
                                       name="telephone"
                                       class="form-control"
                                       value="<?= htmlspecialchars($telephone, ENT_QUOTES, 'UTF-8') ?>">
                            </div>

                            <div class="col-md-12">
                                <label class="form-label">
                                    Rôle <span class="text-danger">*</span>
                                </label>

                                <select name="role" class="form-select" required>

                                    <option value="secretaire"
                                        <?= $role === "secretaire" ? "selected" : "" ?>>
                                        Secrétaire
                                    </option>

                                    <option value="comptable"
                                        <?= $role === "comptable" ? "selected" : "" ?>>
                                        Comptable
                                    </option>

                                    <option value="administrateur"
                                        <?= $role === "administrateur" ? "selected" : "" ?>>
                                        Administrateur
                                    </option>

                                </select>
                            </div>

                            <div class="col-md-6">
                                <label class="form-label">
                                    Mot de passe <span class="text-danger">*</span>
                                </label>

                                <input type="password"
                                       name="mot_de_passe"
                                       class="form-control"
                                       minlength="8"
                                       autocomplete="new-password"
                                       required>

                                <small class="text-muted">
                                    8 caractères minimum.
                                </small>
                            </div>

                            <div class="col-md-6">
                                <label class="form-label">
                                    Confirmer le mot de passe
                                    <span class="text-danger">*</span>
                                </label>

                                <input type="password"
                                       name="confirmation"
                                       class="form-control"
                                       minlength="8"
                                       autocomplete="new-password"
                                       required>
                            </div>

                        </div>

                        <hr class="my-4">

                        <div class="d-flex justify-content-end gap-2">

                            <a href="utilisateurs.php"
                               class="btn btn-outline-secondary">
                                Annuler
                            </a>

                            <button type="submit" class="btn btn-primary">
                                <i class="bi bi-check-circle"></i>
                                Enregistrer l'utilisateur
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
