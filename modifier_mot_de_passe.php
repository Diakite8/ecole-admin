
<?php
session_start();

require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../includes/auth.php';

exigerRole('administrateur');

$message = '';
$typeMessage = '';
$erreurs = [];

if (!isset($_SESSION['utilisateur_id'])) {
    header('Location: ../auth/login.php');
    exit;
}

$utilisateurId = (int) $_SESSION['utilisateur_id'];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $ancienMotDePasse = $_POST['ancien_mot_de_passe'] ?? '';
    $nouveauMotDePasse = $_POST['nouveau_mot_de_passe'] ?? '';
    $confirmation = $_POST['confirmation_mot_de_passe'] ?? '';

    if (
        $ancienMotDePasse === '' ||
        $nouveauMotDePasse === '' ||
        $confirmation === ''
    ) {
        $erreurs[] = 'Tous les champs sont obligatoires.';
    }

    if (
        $nouveauMotDePasse !== '' &&
        strlen($nouveauMotDePasse) < 8
    ) {
        $erreurs[] = 'Le nouveau mot de passe doit contenir au moins 8 caractères.';
    }

    if (
        $nouveauMotDePasse !== '' &&
        $nouveauMotDePasse !== $confirmation
    ) {
        $erreurs[] = 'La confirmation ne correspond pas au nouveau mot de passe.';
    }

    if (
        empty($erreurs) &&
        $ancienMotDePasse === $nouveauMotDePasse
    ) {
        $erreurs[] = 'Le nouveau mot de passe doit être différent de l’ancien.';
    }

    if (empty($erreurs)) {
        try {
            // Récupérer le compte administrateur connecté.
            $requete = $pdo->prepare("
                SELECT id, mot_de_passe
                FROM utilisateurs
                WHERE id = :id
                  AND role = 'administrateur'
                  AND statut = 'actif'
                LIMIT 1
            ");

            $requete->execute([
                ':id' => $utilisateurId
            ]);

            $administrateur = $requete->fetch(PDO::FETCH_ASSOC);

            if (!$administrateur) {
                $erreurs[] = 'Compte administrateur introuvable ou inactif.';
            } elseif (
                !password_verify(
                    $ancienMotDePasse,
                    $administrateur['mot_de_passe']
                )
            ) {
                $erreurs[] = 'L’ancien mot de passe est incorrect.';
            } else {
                $nouveauHash = password_hash(
                    $nouveauMotDePasse,
                    PASSWORD_DEFAULT
                );

                $miseAJour = $pdo->prepare("
                    UPDATE utilisateurs
                    SET mot_de_passe = :mot_de_passe
                    WHERE id = :id
                      AND role = 'administrateur'
                ");

                $miseAJour->execute([
                    ':mot_de_passe' => $nouveauHash,
                    ':id' => $utilisateurId
                ]);

                // Vérifier le nouveau hash enregistré.
                $verification = $pdo->prepare("
                    SELECT mot_de_passe
                    FROM utilisateurs
                    WHERE id = :id
                    LIMIT 1
                ");

                $verification->execute([
                    ':id' => $utilisateurId
                ]);

                $hashEnregistre = $verification->fetchColumn();

                if (
                    $hashEnregistre &&
                    password_verify($nouveauMotDePasse, $hashEnregistre)
                ) {
                    $message = 'Votre mot de passe a été modifié avec succès.';
                    $typeMessage = 'success';
                } else {
                    $erreurs[] = 'La vérification du nouveau mot de passe a échoué.';
                }
            }
        } catch (PDOException $e) {
            error_log('Modification du mot de passe : ' . $e->getMessage());
            $erreurs[] = 'Une erreur de base de données est survenue.';
        }
    }
}
?>
<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Modifier mon mot de passe</title>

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
            background: #f2f5f9;
            min-height: 100vh;
        }

        .carte-mot-de-passe {
            max-width: 650px;
            margin: 45px auto;
            border: none;
            border-radius: 16px;
            box-shadow: 0 8px 28px rgba(0, 0, 0, .08);
        }

        .entete-carte {
            background: #17365d;
            color: white;
            padding: 24px;
            border-radius: 16px 16px 0 0;
        }

        .form-label {
            font-weight: 600;
        }

        .champ-mot-de-passe {
            position: relative;
        }

        .champ-mot-de-passe input {
            padding-right: 45px;
        }

        .afficher-mot-de-passe {
            position: absolute;
            right: 10px;
            top: 50%;
            transform: translateY(-50%);
            border: none;
            background: transparent;
            color: #555;
        }
    </style>
</head>
<body>

<div class="container px-3">
    <div class="card carte-mot-de-passe">

        <div class="entete-carte">
            <h3 class="mb-2">
                <i class="bi bi-shield-lock"></i>
                Modifier mon mot de passe
            </h3>
            <p class="mb-0">
                Sécurisez l’accès à votre espace administrateur.
            </p>
        </div>

        <div class="card-body p-4 p-md-5">

            <?php if (!empty($erreurs)): ?>
                <div class="alert alert-danger">
                    <strong>La modification a échoué :</strong>
                    <ul class="mb-0 mt-2">
                        <?php foreach ($erreurs as $erreur): ?>
                            <li><?= htmlspecialchars($erreur, ENT_QUOTES, 'UTF-8') ?></li>
                        <?php endforeach; ?>
                    </ul>
                </div>
            <?php endif; ?>

            <?php if ($message !== ''): ?>
                <div class="alert alert-success">
                    <i class="bi bi-check-circle-fill"></i>
                    <?= htmlspecialchars($message, ENT_QUOTES, 'UTF-8') ?>
                </div>
            <?php endif; ?>

            <form method="POST" action="" autocomplete="off">

                <div class="mb-4">
                    <label for="ancien_mot_de_passe" class="form-label">
                        Ancien mot de passe
                    </label>

                    <div class="champ-mot-de-passe">
                        <input
                            type="password"
                            class="form-control"
                            id="ancien_mot_de_passe"
                            name="ancien_mot_de_passe"
                            autocomplete="current-password"
                            required
                        >
                        <button
                            type="button"
                            class="afficher-mot-de-passe"
                            data-cible="ancien_mot_de_passe"
                            aria-label="Afficher ou masquer le mot de passe"
                        >
                            <i class="bi bi-eye"></i>
                        </button>
                    </div>
                </div>

                <div class="mb-4">
                    <label for="nouveau_mot_de_passe" class="form-label">
                        Nouveau mot de passe
                    </label>

                    <div class="champ-mot-de-passe">
                        <input
                            type="password"
                            class="form-control"
                            id="nouveau_mot_de_passe"
                            name="nouveau_mot_de_passe"
                            minlength="8"
                            autocomplete="new-password"
                            required
                        >
                        <button
                            type="button"
                            class="afficher-mot-de-passe"
                            data-cible="nouveau_mot_de_passe"
                            aria-label="Afficher ou masquer le mot de passe"
                        >
                            <i class="bi bi-eye"></i>
                        </button>
                    </div>

                    <div class="form-text">
                        8 caractères minimum.
                    </div>
                </div>

                <div class="mb-4">
                    <label for="confirmation_mot_de_passe" class="form-label">
                        Confirmer le nouveau mot de passe
                    </label>

                    <div class="champ-mot-de-passe">
                        <input
                            type="password"
                            class="form-control"
                            id="confirmation_mot_de_passe"
                            name="confirmation_mot_de_passe"
                            minlength="8"
                            autocomplete="new-password"
                            required
                        >
                        <button
                            type="button"
                            class="afficher-mot-de-passe"
                            data-cible="confirmation_mot_de_passe"
                            aria-label="Afficher ou masquer le mot de passe"
                        >
                            <i class="bi bi-eye"></i>
                        </button>
                    </div>
                </div>

                <div class="d-grid gap-2">
                    <button type="submit" class="btn btn-primary btn-lg">
                        <i class="bi bi-check-circle"></i>
                        Enregistrer le nouveau mot de passe
                    </button>

                    <a href="dashboard.php" class="btn btn-outline-secondary">
                        <i class="bi bi-arrow-left"></i>
                        Retour au tableau de bord
                    </a>
                </div>

            </form>
        </div>
    </div>
</div>

<script>
document.querySelectorAll('.afficher-mot-de-passe').forEach(function (bouton) {
    bouton.addEventListener('click', function () {
        const champ = document.getElementById(this.dataset.cible);
        const icone = this.querySelector('i');

        if (champ.type === 'password') {
            champ.type = 'text';
            icone.classList.remove('bi-eye');
            icone.classList.add('bi-eye-slash');
        } else {
            champ.type = 'password';
            icone.classList.remove('bi-eye-slash');
            icone.classList.add('bi-eye');
        }
    });
});
</script>

</body>
</html>
