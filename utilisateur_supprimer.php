
<?php
require_once "../includes/auth.php";
require_once "../config/database.php";

exigerRole("administrateur");

// Vérifier l'identifiant
$id = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT);

if (!$id || $id <= 0) {
    header("Location: utilisateurs.php?error=" . urlencode("Identifiant invalide."));
    exit;
}

// Empêcher la suppression du compte administrateur principal
if ($id === 1) {
    header("Location: utilisateurs.php?error=" .
        urlencode("Le compte administrateur principal ne peut pas être supprimé."));
    exit;
}

// Empêcher la suppression du compte connecté
if ($id === (int)$_SESSION['utilisateur_id']) {
    header("Location: utilisateurs.php?error=" .
        urlencode("Vous ne pouvez pas supprimer votre propre compte."));
    exit;
}

// Vérifier que l'utilisateur existe
$stmt = $pdo->prepare(
    "SELECT id, nom, prenom, email
     FROM utilisateurs
     WHERE id = ?"
);

$stmt->execute([$id]);
$utilisateur = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$utilisateur) {
    header("Location: utilisateurs.php?error=" .
        urlencode("Utilisateur introuvable."));
    exit;
}

// Suppression après confirmation
if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    try {

        $suppression = $pdo->prepare(
            "DELETE FROM utilisateurs WHERE id = ?"
        );

        $suppression->execute([$id]);

        if ($suppression->rowCount() > 0) {
            header("Location: utilisateurs.php?success=" .
                urlencode("Le compte utilisateur a été supprimé."));
            exit;
        }

        header("Location: utilisateurs.php?error=" .
            urlencode("Aucun compte n'a été supprimé."));
        exit;

    } catch (PDOException $e) {

        header("Location: utilisateurs.php?error=" .
            urlencode("Impossible de supprimer ce compte. Il peut être associé à des opérations enregistrées."));
        exit;
    }
}
?>

<!DOCTYPE html>
<html lang="fr">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">

    <title>Supprimer un utilisateur</title>

    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css"
          rel="stylesheet">

    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.css"
          rel="stylesheet">
</head>

<body class="bg-light">

<div class="container py-5">

    <div class="row justify-content-center">

        <div class="col-lg-7">

            <div class="card border-0 shadow-sm">

                <div class="card-header bg-danger text-white py-3">
                    <h4 class="mb-0">
                        <i class="bi bi-trash-fill"></i>
                        Supprimer un utilisateur
                    </h4>
                </div>

                <div class="card-body p-4">

                    <div class="alert alert-warning">
                        <i class="bi bi-exclamation-triangle-fill"></i>
                        <strong>Attention !</strong>
                        Cette opération est définitive.
                    </div>

                    <p>Voulez-vous vraiment supprimer le compte suivant ?</p>

                    <div class="border rounded p-3 mb-4 bg-light">

                        <p class="mb-2">
                            <strong>Nom :</strong>
                            <?= htmlspecialchars($utilisateur['nom'] . ' ' . $utilisateur['prenom'], ENT_QUOTES, 'UTF-8') ?>
                        </p>

                        <p class="mb-0">
                            <strong>Email :</strong>
                            <?= htmlspecialchars($utilisateur['email'], ENT_QUOTES, 'UTF-8') ?>
                        </p>

                    </div>

                    <form method="POST">

                        <div class="d-flex justify-content-end gap-2">

                            <a href="utilisateurs.php"
                               class="btn btn-outline-secondary">
                                Annuler
                            </a>

                            <button type="submit" class="btn btn-danger">
                                <i class="bi bi-trash"></i>
                                Confirmer la suppression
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
