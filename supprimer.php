
<?php

require_once "../includes/auth.php";
require_once "../config/database.php";

exigerRole("administrateur");

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

/*
|--------------------------------------------------------------------------
| Fonction de sécurisation
|--------------------------------------------------------------------------
*/
function h($valeur)
{
    return htmlspecialchars((string)$valeur, ENT_QUOTES, "UTF-8");
}

/*
|--------------------------------------------------------------------------
| Vérification de l'identifiant
|--------------------------------------------------------------------------
*/
$paiement_id = filter_input(INPUT_GET, "id", FILTER_VALIDATE_INT);

if (!$paiement_id || $paiement_id <= 0) {
    header("Location: ../admin/paiements.php?erreur=paiement_introuvable");
    exit;
}

/*
|--------------------------------------------------------------------------
| Protection CSRF
|--------------------------------------------------------------------------
*/
if (empty($_SESSION["csrf_token"])) {
    $_SESSION["csrf_token"] = bin2hex(random_bytes(32));
}

/*
|--------------------------------------------------------------------------
| Récupération du paiement
|--------------------------------------------------------------------------
*/
$sql = "
    SELECT
        p.id,
        p.numero_recu,
        p.mois,
        p.montant,
        p.mode_paiement,
        p.date_paiement,
        p.reference_paiement,
        p.annee_scolaire_id,

        e.id AS eleve_id,
        e.matricule,
        e.nom,
        e.prenom,

        c.nom AS classe

    FROM paiements p

    INNER JOIN eleves e
        ON p.eleve_id = e.id

    LEFT JOIN classes c
        ON e.classe_id = c.id

    WHERE p.id = ?

    LIMIT 1
";

$stmt = $pdo->prepare($sql);
$stmt->execute([$paiement_id]);

$paiement = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$paiement) {
    header("Location: ../admin/paiements.php?erreur=paiement_introuvable");
    exit;
}

/*
|--------------------------------------------------------------------------
| Suppression du versement
|--------------------------------------------------------------------------
*/
if ($_SERVER["REQUEST_METHOD"] === "POST") {

    /*
    | Vérification du jeton CSRF
    */
    if (
        !isset($_POST["csrf_token"]) ||
        !hash_equals($_SESSION["csrf_token"], $_POST["csrf_token"])
    ) {
        header("Location: ../admin/paiements.php?erreur=session_invalide");
        exit;
    }

    if (
        !isset($_POST["confirmer_suppression"]) ||
        $_POST["confirmer_suppression"] !== "1"
    ) {
        header("Location: ../admin/paiements.php");
        exit;
    }

    try {

        $pdo->beginTransaction();

        /*
        | Vérifier que le paiement existe toujours.
        | Le verrou évite une modification concurrente.
        */
        $stmtVerification = $pdo->prepare("
            SELECT id, eleve_id
            FROM paiements
            WHERE id = ?
            FOR UPDATE
        ");

        $stmtVerification->execute([$paiement_id]);

        $paiementActuel = $stmtVerification->fetch(PDO::FETCH_ASSOC);

        if (!$paiementActuel) {
            throw new Exception("Ce paiement a déjà été supprimé ou n'existe plus.");
        }

        /*
        | Supprimer uniquement le versement sélectionné.
        */
        $stmtDelete = $pdo->prepare("
            DELETE FROM paiements
            WHERE id = ?
            LIMIT 1
        ");

        $stmtDelete->execute([$paiement_id]);

        if ($stmtDelete->rowCount() !== 1) {
            throw new Exception("La suppression du paiement a échoué.");
        }

        $pdo->commit();

        /*
        | Retour à la liste.
        */
        header("Location: ../admin/paiements.php?supprime=1");
        exit;

    } catch (Exception $e) {

        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }

        header("Location: ../admin/paiements.php?erreur=suppression");
        exit;

    } catch (PDOException $e) {

        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }

        header("Location: ../admin/paiements.php?erreur=suppression");
        exit;
    }
}

?>

<!DOCTYPE html>
<html lang="fr">

<head>

    <meta charset="UTF-8">

    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>Supprimer le paiement</title>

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
            background: #f4f6f9;
            min-height: 100vh;
        }

        .navbar-brand {
            font-weight: 700;
        }

        .confirmation-container {
            max-width: 750px;
            margin: 60px auto;
        }

        .confirmation-card {
            border: none;
            border-radius: 18px;
            box-shadow: 0 8px 30px rgba(0, 0, 0, 0.08);
            overflow: hidden;
        }

        .confirmation-header {
            padding: 30px;
            text-align: center;
            background: #dc3545;
            color: white;
        }

        .confirmation-header i {
            font-size: 55px;
            margin-bottom: 15px;
        }

        .confirmation-header h3 {
            margin: 0;
            font-weight: 700;
        }

        .confirmation-body {
            padding: 30px;
        }

        .info-box {
            background: #f8f9fa;
            border-radius: 12px;
            padding: 20px;
            margin: 20px 0;
        }

        .info-label {
            color: #6c757d;
            font-size: 13px;
            text-transform: uppercase;
            margin-bottom: 3px;
        }

        .info-value {
            font-weight: 600;
            font-size: 16px;
        }

        .warning-box {
            background: #fff3cd;
            border: 1px solid #ffecb5;
            color: #664d03;
            border-radius: 10px;
            padding: 15px;
        }

        .btn-action {
            min-width: 180px;
        }

    </style>

</head>

<body>

<nav class="navbar navbar-dark bg-dark shadow-sm">

    <div class="container-fluid">

        <a class="navbar-brand" href="../admin/dashboard.php">
            <i class="bi bi-mortarboard-fill"></i>
            Gestion Paiement École
        </a>

        <a
            href="../admin/paiements.php"
            class="btn btn-outline-light"
        >
            <i class="bi bi-arrow-left"></i>
            Retour aux paiements
        </a>

    </div>

</nav>

<div class="container">

    <div class="confirmation-container">

        <div class="card confirmation-card">

            <div class="confirmation-header">

                <i class="bi bi-exclamation-triangle-fill"></i>

                <h3>Confirmer la suppression</h3>

                <p class="mb-0 mt-2">
                    Cette opération est irréversible.
                </p>

            </div>

            <div class="confirmation-body">

                <p class="text-center">
                    Vous êtes sur le point de supprimer définitivement
                    ce versement.
                </p>

                <div class="info-box">

                    <div class="row g-4">

                        <div class="col-md-6">

                            <div class="info-label">Numéro du reçu</div>

                            <div class="info-value">
                                <?= h($paiement["numero_recu"]) ?>
                            </div>

                        </div>

                        <div class="col-md-6">

                            <div class="info-label">Élève</div>

                            <div class="info-value">
                                <?= h($paiement["prenom"] . " " . $paiement["nom"]) ?>
                            </div>

                        </div>

                        <div class="col-md-6">

                            <div class="info-label">Matricule</div>

                            <div class="info-value">
                                <?= h($paiement["matricule"]) ?>
                            </div>

                        </div>

                        <div class="col-md-6">

                            <div class="info-label">Classe</div>

                            <div class="info-value">
                                <?= h($paiement["classe"] ?? "Classe inconnue") ?>
                            </div>

                        </div>

                        <div class="col-md-6">

                            <div class="info-label">Mois payé</div>

                            <div class="info-value">
                                <?= h($paiement["mois"]) ?>
                            </div>

                        </div>

                        <div class="col-md-6">

                            <div class="info-label">Montant</div>

                            <div class="info-value text-danger">
                                <?= number_format((float)$paiement["montant"], 0, ",", " ") ?>
                                FCFA
                            </div>

                        </div>

                        <div class="col-md-6">

                            <div class="info-label">Mode de paiement</div>

                            <div class="info-value">
                                <?= h($paiement["mode_paiement"]) ?>
                            </div>

                        </div>

                        <div class="col-md-6">

                            <div class="info-label">Date de paiement</div>

                            <div class="info-value">
                                <?= date("d/m/Y", strtotime($paiement["date_paiement"])) ?>
                            </div>

                        </div>

                    </div>

                </div>

                <div class="warning-box mb-4">

                    <i class="bi bi-info-circle-fill"></i>

                    <strong>Attention :</strong>

                    seul ce versement sera supprimé.
                    Les autres versements de cet élève, y compris
                    ceux du même mois, seront conservés.

                    Le cumul payé et le reste à payer seront recalculés
                    automatiquement à partir des paiements encore présents
                    dans la base de données.

                </div>

                <form method="POST" id="formSuppression">

                    <input
                        type="hidden"
                        name="csrf_token"
                        value="<?= h($_SESSION["csrf_token"]) ?>"
                    >

                    <input
                        type="hidden"
                        name="confirmer_suppression"
                        value="1"
                    >

                    <div class="d-flex justify-content-center gap-3 flex-wrap">

                        <a
                            href="../admin/paiements.php"
                            class="btn btn-secondary btn-lg btn-action"
                        >
                            <i class="bi bi-x-circle"></i>
                            Annuler
                        </a>

                        <button
                            type="submit"
                            class="btn btn-danger btn-lg btn-action"
                            id="btnSupprimer"
                        >
                            <i class="bi bi-trash3"></i>
                            Supprimer définitivement
                        </button>

                    </div>

                </form>

            </div>

        </div>

    </div>

</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>

<script>

document.getElementById("formSuppression").addEventListener("submit", function(event) {

    const confirmation = confirm(
        "Êtes-vous vraiment sûr de vouloir supprimer ce versement ?\n\nCette action est irréversible."
    );

    if (!confirmation) {
        event.preventDefault();
        return;
    }

    const bouton = document.getElementById("btnSupprimer");

    bouton.disabled = true;

    bouton.innerHTML = `
        <span class="spinner-border spinner-border-sm me-2"></span>
        Suppression...
    `;

});

</script>

</body>
</html>
