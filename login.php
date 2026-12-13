<?php

session_start();

require_once "../config/database.php";

$message = "";

if ($_SERVER["REQUEST_METHOD"] === "POST") {

    $email = trim($_POST["email"] ?? "");
    $mot_de_passe = $_POST["mot_de_passe"] ?? "";

    if (empty($email) || empty($mot_de_passe)) {

        $message = "Veuillez remplir tous les champs.";

    } else {

        // Rechercher l'utilisateur par son email
        $sql = "SELECT * FROM utilisateurs
                WHERE email = :email
                LIMIT 1";

        $stmt = $pdo->prepare($sql);

        $stmt->execute([
            "email" => $email
        ]);

        $utilisateur = $stmt->fetch(PDO::FETCH_ASSOC);

        if (
            $utilisateur &&
            password_verify(
                $mot_de_passe,
                $utilisateur["mot_de_passe"]
            )
        ) {

            // Vérifier si le compte est actif
            if ($utilisateur["statut"] !== "actif") {

                $message = "Votre compte est désactivé. Veuillez contacter l'administrateur.";

            } else {

                // Régénérer l'identifiant de session
                session_regenerate_id(true);

                // Enregistrer les informations de l'utilisateur
                $_SESSION["utilisateur_id"] = $utilisateur["id"];
                $_SESSION["nom"] = $utilisateur["nom"];
                $_SESSION["prenom"] = $utilisateur["prenom"];
                $_SESSION["email"] = $utilisateur["email"];
                $_SESSION["role"] = $utilisateur["role"];

                // Redirection vers le tableau de bord
                header("Location: ../admin/dashboard.php");
                exit;
            }

        } else {

            $message = "Email ou mot de passe incorrect.";
        }
    }
}


?>

<!DOCTYPE html>

<html lang="fr">

<head>

    <meta charset="UTF-8">

    <meta name="viewport"
          content="width=device-width, initial-scale=1">

    <title>Connexion - Gestion Scolaire</title>

    <!-- Bootstrap 5 -->
    <link
        href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css"
        rel="stylesheet"
    >

    <!-- Notre CSS -->
    <link
        rel="stylesheet"
        href="../assets/css/style.css"
    >

</head>

<body class="bg-light">

<div class="container-fluid min-vh-100">

    <div class="row min-vh-100">

        <!-- Partie gauche -->

        <div class="col-lg-7 d-none d-lg-flex
                    bg-primary text-white
                    align-items-center
                    justify-content-center">

            <div class="text-center px-5">

                <h1 class="display-4 fw-bold">
                    Gestion Scolaire
                </h1>

                <p class="lead mt-3">
                    Application de gestion des paiements
                    des élèves.
                </p>

                <p class="mt-4">
                    Gérez facilement les élèves,
                    les paiements, les dépenses
                    et les rapports financiers.
                </p>

            </div>

        </div>


        <!-- Partie droite -->

        <div class="col-lg-5 d-flex
                    align-items-center
                    justify-content-center">

            <div class="card shadow-lg border-0"
                 style="width: 100%; max-width: 450px;">

                <div class="card-body p-4 p-md-5">

                    <div class="text-center mb-4">

                        <h2 class="fw-bold">
                            Connexion
                        </h2>

                        <p class="text-muted">
                            Connectez-vous à votre espace
                        </p>

                    </div>


                    <?php if (!empty($message)): ?>

                        <div
                            class="alert alert-danger
                                   alert-dismissible fade show"
                            role="alert"
                        >

                            <?= htmlspecialchars($message) ?>

                            <button
                                type="button"
                                class="btn-close"
                                data-bs-dismiss="alert"
                            ></button>

                        </div>

                    <?php endif; ?>


                    <form method="POST">

                        <!-- Email -->

                        <div class="mb-3">

                            <label
                                for="email"
                                class="form-label fw-semibold"
                            >
                                Adresse email
                            </label>

                            <input
                                type="email"
                                class="form-control form-control-lg"
                                id="email"
                                name="email"
                                placeholder="admin@ecole.com"
                                required
                            >

                        </div>


                        <!-- Mot de passe -->

                        <div class="mb-4">

                            <label
                                for="mot_de_passe"
                                class="form-label fw-semibold"
                            >
                                Mot de passe
                            </label>

                            <input
                                type="password"
                                class="form-control form-control-lg"
                                id="mot_de_passe"
                                name="mot_de_passe"
                                placeholder="Votre mot de passe"
                                required
                            >

                        </div>


                        <!-- Bouton -->

                        <button
                            type="submit"
                            class="btn btn-primary
                                   btn-lg w-100"
                        >

                            Se connecter

                        </button>

                    </form>


                    <div class="text-center mt-4">

                        <small class="text-muted">

                            © <?= date("Y") ?>
                            Gestion Scolaire

                        </small>

                    </div>

                </div>

            </div>

        </div>

    </div>

</div>


<!-- Bootstrap JavaScript -->

<script
    src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js">
</script>

</body>

</html>

