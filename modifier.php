
<?php

require_once "../includes/auth.php";
exigerRole("administrateur");

require_once "../config/database.php";

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

/*
|--------------------------------------------------------------------------
| Fonctions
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
    header("Location: ../admin/paiements.php?message=Paiement introuvable&type=danger");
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
| Listes autorisées
|--------------------------------------------------------------------------
*/
$moisListe = [
    "Octobre", "Novembre", "Decembre",
    "Janvier", "Fevrier", "Mars",
    "Avril", "Mai", "Juin"
];

$modesPaiement = [
    "Especes",
    "Orange Money",
    "Moov Money",
    "Virement",
    "Cheque"
];

$erreurs = [];

/*
|--------------------------------------------------------------------------
| Récupérer le paiement
|--------------------------------------------------------------------------
*/
$stmt = $pdo->prepare("
    SELECT
        p.*,
        e.matricule,
        e.nom AS eleve_nom,
        e.prenom AS eleve_prenom,
        e.statut AS eleve_statut,
        c.nom AS classe,
        c.frais_scolarite
    FROM paiements p
    INNER JOIN eleves e ON p.eleve_id = e.id
    LEFT JOIN classes c ON e.classe_id = c.id
    WHERE p.id = ?
    LIMIT 1
");

$stmt->execute([$paiement_id]);
$paiement = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$paiement) {
    header("Location: ../admin/paiements.php?message=Paiement introuvable&type=danger");
    exit;
}

/*
|--------------------------------------------------------------------------
| Année scolaire du paiement
|--------------------------------------------------------------------------
*/
$annee_scolaire_id = (int)($paiement["annee_scolaire_id"] ?? 0);

if ($annee_scolaire_id <= 0) {
    die("L'année scolaire associée à ce paiement est introuvable.");
}

/*
|--------------------------------------------------------------------------
| Variables du formulaire
|--------------------------------------------------------------------------
*/
$eleve_id = (string)$paiement["eleve_id"];
$mois = $paiement["mois"];
$montant = (string)$paiement["montant"];
$mode_paiement = $paiement["mode_paiement"];
$date_paiement = $paiement["date_paiement"];
$reference_paiement = $paiement["reference_paiement"] ?? "";
$observation = $paiement["observation"] ?? "";

$fraisScolarite = (float)($paiement["frais_scolarite"] ?? 0);
$cumulAutresVersements = 0;
$resteDisponible = 0;

/*
|--------------------------------------------------------------------------
| Liste des élèves
|--------------------------------------------------------------------------
| L'élève du paiement est conservé dans la liste même s'il est inactif.
|--------------------------------------------------------------------------
*/
$stmtEleves = $pdo->prepare("
    SELECT
        e.id,
        e.matricule,
        e.nom,
        e.prenom,
        e.statut,
        c.nom AS classe,
        c.frais_scolarite
    FROM eleves e
    LEFT JOIN classes c ON e.classe_id = c.id
    WHERE e.statut = 'actif'
       OR e.id = ?
    ORDER BY e.nom ASC, e.prenom ASC
");

$stmtEleves->execute([(int)$paiement["eleve_id"]]);
$eleves = $stmtEleves->fetchAll(PDO::FETCH_ASSOC);

/*
|--------------------------------------------------------------------------
| Calcul du reste disponible à l'affichage
|--------------------------------------------------------------------------
| On exclut le versement en cours de modification.
|--------------------------------------------------------------------------
*/
$stmtCalcul = $pdo->prepare("
    SELECT COALESCE(SUM(montant), 0)
    FROM paiements
    WHERE eleve_id = ?
      AND annee_scolaire_id = ?
      AND id <> ?
");

$stmtCalcul->execute([
    (int)$eleve_id,
    $annee_scolaire_id,
    $paiement_id
]);

$cumulAutresVersements = (float)$stmtCalcul->fetchColumn();

$resteDisponible = max(
    0,
    $fraisScolarite - $cumulAutresVersements
);

/*
|--------------------------------------------------------------------------
| Traitement du formulaire
|--------------------------------------------------------------------------
*/
if ($_SERVER["REQUEST_METHOD"] === "POST") {

    $eleve_id = trim($_POST["eleve_id"] ?? "");
    $mois = trim($_POST["mois"] ?? "");
    $montant = trim($_POST["montant"] ?? "");
    $mode_paiement = trim($_POST["mode_paiement"] ?? "");
    $date_paiement = trim($_POST["date_paiement"] ?? "");
    $reference_paiement = trim($_POST["reference_paiement"] ?? "");
    $observation = trim($_POST["observation"] ?? "");

    /*
    |--------------------------------------------------------------------------
    | Vérification CSRF
    |--------------------------------------------------------------------------
    */
    if (
        !isset($_POST["csrf_token"]) ||
        !hash_equals($_SESSION["csrf_token"], $_POST["csrf_token"])
    ) {
        $erreurs[] = "Votre session a expiré. Veuillez recharger la page.";
    }

    /*
    |--------------------------------------------------------------------------
    | Validation de l'élève
    |--------------------------------------------------------------------------
    */
    if ($eleve_id === "" || !ctype_digit($eleve_id)) {
        $erreurs[] = "Veuillez sélectionner un élève.";
    } else {
        $stmtEleve = $pdo->prepare("
            SELECT id
            FROM eleves
            WHERE id = ?
            LIMIT 1
        ");
        $stmtEleve->execute([(int)$eleve_id]);

        if (!$stmtEleve->fetch()) {
            $erreurs[] = "L'élève sélectionné est invalide.";
        }
    }

    /*
    |--------------------------------------------------------------------------
    | Validation du mois
    |--------------------------------------------------------------------------
    */
    if (!in_array($mois, $moisListe, true)) {
        $erreurs[] = "Veuillez sélectionner un mois valide.";
    }

    /*
    |--------------------------------------------------------------------------
    | Validation du montant
    |--------------------------------------------------------------------------
    */
    if ($montant === "" || !is_numeric($montant)) {
        $erreurs[] = "Veuillez saisir un montant numérique valide.";
    } elseif ((float)$montant <= 0) {
        $erreurs[] = "Le montant doit être supérieur à zéro.";
    }

    /*
    |--------------------------------------------------------------------------
    | Validation du mode de paiement
    |--------------------------------------------------------------------------
    */
    if (!in_array($mode_paiement, $modesPaiement, true)) {
        $erreurs[] = "Le mode de paiement est invalide.";
    }

    /*
    |--------------------------------------------------------------------------
    | Validation de la date
    |--------------------------------------------------------------------------
    */
    if ($date_paiement === "") {
        $erreurs[] = "Veuillez sélectionner une date.";
    } else {
        $dateObjet = DateTime::createFromFormat("Y-m-d", $date_paiement);

        if (
            !$dateObjet ||
            $dateObjet->format("Y-m-d") !== $date_paiement
        ) {
            $erreurs[] = "La date du paiement est invalide.";
        }
    }

    if (mb_strlen($reference_paiement) > 100) {
        $erreurs[] = "La référence ne doit pas dépasser 100 caractères.";
    }

    if (mb_strlen($observation) > 1000) {
        $erreurs[] = "L'observation ne doit pas dépasser 1000 caractères.";
    }

    /*
    |--------------------------------------------------------------------------
    | Mise à jour sécurisée
    |--------------------------------------------------------------------------
    */
    if (empty($erreurs)) {

        try {

            $pdo->beginTransaction();

            /*
            | Verrouiller l'élève pour éviter deux modifications
            | simultanées du solde.
            */
            $stmtEleve = $pdo->prepare("
                SELECT
                    e.id,
                    c.frais_scolarite
                FROM eleves e
                INNER JOIN classes c ON e.classe_id = c.id
                WHERE e.id = ?
                FOR UPDATE
            ");

            $stmtEleve->execute([(int)$eleve_id]);
            $eleveSelectionne = $stmtEleve->fetch(PDO::FETCH_ASSOC);

            if (!$eleveSelectionne) {
                throw new Exception("La classe ou l'élève sélectionné est introuvable.");
            }

            $fraisScolarite = (float)$eleveSelectionne["frais_scolarite"];

            /*
            | Total des autres versements de cet élève
            | dans la même année scolaire.
            |
            | Le paiement modifié est exclu du calcul.
            */
            $stmtTotal = $pdo->prepare("
                SELECT COALESCE(SUM(montant), 0)
                FROM paiements
                WHERE eleve_id = ?
                  AND annee_scolaire_id = ?
                  AND id <> ?
            ");

            $stmtTotal->execute([
                (int)$eleve_id,
                $annee_scolaire_id,
                $paiement_id
            ]);

            $totalAutres = (float)$stmtTotal->fetchColumn();

            $reste = $fraisScolarite - $totalAutres;

            if ($reste < 0) {
                $reste = 0;
            }

            /*
            | Vérification du nouveau montant.
            */
            if ((float)$montant > $reste) {
                throw new Exception(
                    "Montant refusé : le reste disponible est de "
                    . number_format($reste, 0, ",", " ")
                    . " FCFA."
                );
            }

            /*
            | Mise à jour.
            | Le numéro de reçu et l'année scolaire ne changent pas.
            */
            $stmtUpdate = $pdo->prepare("
                UPDATE paiements
                SET
                    eleve_id = :eleve_id,
                    mois = :mois,
                    montant = :montant,
                    mode_paiement = :mode_paiement,
                    date_paiement = :date_paiement,
                    reference_paiement = :reference_paiement,
                    observation = :observation
                WHERE id = :id
            ");

            $stmtUpdate->execute([
                ":eleve_id" => (int)$eleve_id,
                ":mois" => $mois,
                ":montant" => (float)$montant,
                ":mode_paiement" => $mode_paiement,
                ":date_paiement" => $date_paiement,
                ":reference_paiement" => $reference_paiement !== ""
                    ? $reference_paiement
                    : null,
                ":observation" => $observation !== ""
                    ? $observation
                    : null,
                ":id" => $paiement_id
            ]);

            $pdo->commit();

            header("Location: recu.php?id=" . $paiement_id . "&modifie=1");
            exit;

        } catch (Exception $e) {

            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }

            $erreurs[] = $e->getMessage();

        } catch (PDOException $e) {

            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }

            $erreurs[] = "Erreur de base de données pendant la modification.";
        }
    }

    /*
    |--------------------------------------------------------------------------
    | Recalcul pour affichage après une erreur
    |--------------------------------------------------------------------------
    */
    $stmtClasse = $pdo->prepare("
        SELECT c.frais_scolarite
        FROM eleves e
        INNER JOIN classes c ON e.classe_id = c.id
        WHERE e.id = ?
    ");

    $stmtClasse->execute([(int)$eleve_id]);
    $fraisScolarite = (float)($stmtClasse->fetchColumn() ?: 0);

    $stmtCalcul = $pdo->prepare("
        SELECT COALESCE(SUM(montant), 0)
        FROM paiements
        WHERE eleve_id = ?
          AND annee_scolaire_id = ?
          AND id <> ?
    ");

    $stmtCalcul->execute([
        (int)$eleve_id,
        $annee_scolaire_id,
        $paiement_id
    ]);

    $cumulAutresVersements = (float)$stmtCalcul->fetchColumn();

    $resteDisponible = max(
        0,
        $fraisScolarite - $cumulAutresVersements
    );
}

?>

<!DOCTYPE html>
<html lang="fr">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>Modifier le paiement <?= h($paiement["numero_recu"]) ?></title>

    <link
        href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css"
        rel="stylesheet"
    >

    <link
        rel="stylesheet"
        href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css"
    >

    <link rel="stylesheet" href="../assets/css/style.css">
</head>

<body class="bg-light">

<nav class="navbar navbar-expand-lg navbar-dark bg-primary shadow-sm">
    <div class="container-fluid">

        <a class="navbar-brand fw-bold" href="../admin/dashboard.php">
            <i class="bi bi-building"></i>
            Gestion Scolaire
        </a>

        <button
            class="navbar-toggler"
            type="button"
            data-bs-toggle="collapse"
            data-bs-target="#navbarPrincipal"
        >
            <span class="navbar-toggler-icon"></span>
        </button>

        <div class="collapse navbar-collapse" id="navbarPrincipal">

            <ul class="navbar-nav me-auto">

                <li class="nav-item">
                    <a class="nav-link" href="../admin/dashboard.php">
                        <i class="bi bi-speedometer2"></i>
                        Tableau de bord
                    </a>
                </li>

                <li class="nav-item">
                    <a class="nav-link" href="../admin/eleves.php">
                        <i class="bi bi-people"></i>
                        Élèves
                    </a>
                </li>

                <li class="nav-item">
                    <a class="nav-link" href="../admin/classes.php">
                        <i class="bi bi-mortarboard"></i>
                        Classes
                    </a>
                </li>

                <li class="nav-item">
                    <a class="nav-link active" href="../admin/paiements.php">
                        <i class="bi bi-cash-stack"></i>
                        Paiements
                    </a>
                </li>

            </ul>

            <div class="dropdown">

                <button
                    class="btn btn-light dropdown-toggle"
                    type="button"
                    data-bs-toggle="dropdown"
                >
                    <i class="bi bi-person-circle"></i>
                    <?= h(($_SESSION["prenom"] ?? "") . " " . ($_SESSION["nom"] ?? "")) ?>
                </button>

                <ul class="dropdown-menu dropdown-menu-end">

                    <li>
                        <a class="dropdown-item" href="../admin/modifier_mot_de_passe.php">
                            <i class="bi bi-key"></i>
                            Modifier mon mot de passe
                        </a>
                    </li>

                    <li><hr class="dropdown-divider"></li>

                    <li>
                        <a class="dropdown-item text-danger" href="../auth/logout.php">
                            <i class="bi bi-box-arrow-right"></i>
                            Déconnexion
                        </a>
                    </li>

                </ul>
            </div>

        </div>
    </div>
</nav>

<div class="container py-4">

    <div class="d-flex flex-column flex-md-row justify-content-between align-items-md-center mb-4">

        <div>
            <h1 class="h3 fw-bold mb-1">
                <i class="bi bi-pencil-square text-primary"></i>
                Modifier le paiement
            </h1>

            <p class="text-muted mb-0">
                Reçu :
                <strong><?= h($paiement["numero_recu"]) ?></strong>
            </p>
        </div>

        <a href="../admin/paiements.php" class="btn btn-outline-secondary mt-3 mt-md-0">
            <i class="bi bi-arrow-left"></i>
            Retour aux paiements
        </a>

    </div>

    <?php if (!empty($erreurs)): ?>
        <div class="alert alert-danger shadow-sm">
            <strong>
                <i class="bi bi-exclamation-triangle"></i>
                Vérifiez les informations
            </strong>

            <ul class="mb-0 mt-2">
                <?php foreach ($erreurs as $erreur): ?>
                    <li><?= h($erreur) ?></li>
                <?php endforeach; ?>
            </ul>
        </div>
    <?php endif; ?>

    <div class="alert alert-info shadow-sm">
        <i class="bi bi-receipt fs-4 me-2"></i>
        <strong>Numéro de reçu :</strong>
        <?= h($paiement["numero_recu"]) ?>
        <br>
        <small>Le numéro du reçu et l'année scolaire resteront inchangés.</small>
    </div>

    <!-- Situation financière -->
    <div class="card border-0 shadow-sm mb-4">
        <div class="card-body">

            <h5 class="fw-bold mb-3">
                <i class="bi bi-calculator text-primary"></i>
                Situation financière de l'élève
            </h5>

            <div class="row g-3">

                <div class="col-md-4">
                    <div class="bg-light rounded p-3">
                        <small class="text-muted">Frais de scolarité</small>
                        <h4 class="fw-bold mb-0">
                            <?= number_format($fraisScolarite, 0, ",", " ") ?> FCFA
                        </h4>
                    </div>
                </div>

                <div class="col-md-4">
                    <div class="bg-light rounded p-3">
                        <small class="text-muted">Autres versements</small>
                        <h4 class="fw-bold text-success mb-0">
                            <?= number_format($cumulAutresVersements, 0, ",", " ") ?> FCFA
                        </h4>
                    </div>
                </div>

                <div class="col-md-4">
                    <div class="bg-light rounded p-3">
                        <small class="text-muted">Reste disponible pour ce versement</small>
                        <h4 class="fw-bold text-primary mb-0">
                            <?= number_format($resteDisponible, 0, ",", " ") ?> FCFA
                        </h4>
                    </div>
                </div>

            </div>

            <small class="text-muted d-block mt-3">
                Le calcul exclut le versement que vous êtes en train de modifier.
            </small>

        </div>
    </div>

    <div class="card border-0 shadow-sm">

        <div class="card-header bg-white py-3">
            <h5 class="mb-0 fw-bold">
                <i class="bi bi-receipt text-primary"></i>
                Informations du paiement
            </h5>
        </div>

        <div class="card-body p-4">

            <form method="POST" id="formModification">

                <input
                    type="hidden"
                    name="csrf_token"
                    value="<?= h($_SESSION["csrf_token"]) ?>"
                >

                <div class="row g-4">

                    <div class="col-12">

                        <label for="eleve_id" class="form-label fw-semibold">
                            Élève <span class="text-danger">*</span>
                        </label>

                        <select
                            name="eleve_id"
                            id="eleve_id"
                            class="form-select form-select-lg"
                            required
                        >

                            <option value="">-- Sélectionner un élève --</option>

                            <?php foreach ($eleves as $eleve): ?>

                                <option
                                    value="<?= (int)$eleve["id"] ?>"
                                    data-frais="<?= h($eleve["frais_scolarite"] ?? 0) ?>"
                                    <?= (string)$eleve_id === (string)$eleve["id"] ? "selected" : "" ?>
                                >

                                    <?= h($eleve["prenom"] . " " . $eleve["nom"]) ?>
                                    — <?= h($eleve["matricule"]) ?>
                                    — <?= h($eleve["classe"] ?? "Classe inconnue") ?>

                                    <?php if (($eleve["statut"] ?? "") !== "actif"): ?>
                                        — INACTIF
                                    <?php endif; ?>

                                </option>

                            <?php endforeach; ?>

                        </select>

                    </div>

                    <div class="col-md-4">

                        <label for="mois" class="form-label fw-semibold">
                            Mois payé <span class="text-danger">*</span>
                        </label>

                        <select name="mois" id="mois" class="form-select" required>

                            <?php foreach ($moisListe as $m): ?>
                                <option
                                    value="<?= h($m) ?>"
                                    <?= $mois === $m ? "selected" : "" ?>
                                >
                                    <?= h($m) ?>
                                </option>
                            <?php endforeach; ?>

                        </select>

                    </div>

                    <div class="col-md-4">

                        <label for="montant" class="form-label fw-semibold">
                            Montant <span class="text-danger">*</span>
                        </label>

                        <div class="input-group">
                            <input
                                type="number"
                                name="montant"
                                id="montant"
                                class="form-control"
                                min="1"
                                step="1"
                                value="<?= h($montant) ?>"
                                required
                            >
                            <span class="input-group-text">FCFA</span>
                        </div>

                        <small id="messageMontant" class="text-muted"></small>

                    </div>

                    <div class="col-md-4">

                        <label for="date_paiement" class="form-label fw-semibold">
                            Date du paiement <span class="text-danger">*</span>
                        </label>

                        <input
                            type="date"
                            name="date_paiement"
                            id="date_paiement"
                            class="form-control"
                            value="<?= h($date_paiement) ?>"
                            required
                        >

                    </div>

                    <div class="col-md-6">

                        <label for="mode_paiement" class="form-label fw-semibold">
                            Mode de paiement <span class="text-danger">*</span>
                        </label>

                        <select
                            name="mode_paiement"
                            id="mode_paiement"
                            class="form-select"
                            required
                        >

                            <?php foreach ($modesPaiement as $mode): ?>
                                <option
                                    value="<?= h($mode) ?>"
                                    <?= $mode_paiement === $mode ? "selected" : "" ?>
                                >
                                    <?= h($mode) ?>
                                </option>
                            <?php endforeach; ?>

                        </select>

                    </div>

                    <div class="col-md-6">

                        <label for="reference_paiement" class="form-label fw-semibold">
                            Référence (facultatif)
                        </label>

                        <input
                            type="text"
                            name="reference_paiement"
                            id="reference_paiement"
                            class="form-control"
                            maxlength="100"
                            value="<?= h($reference_paiement) ?>"
                            placeholder="Ex : OM-123456789"
                        >

                    </div>

                    <div class="col-12">

                        <label for="observation" class="form-label fw-semibold">
                            Observation (facultatif)
                        </label>

                        <textarea
                            name="observation"
                            id="observation"
                            class="form-control"
                            rows="4"
                            maxlength="1000"
                            placeholder="Observation concernant ce paiement..."
                        ><?= h($observation) ?></textarea>

                    </div>

                    <div class="col-12">

                        <div class="alert alert-warning mb-0">
                            <i class="bi bi-exclamation-triangle"></i>
                            <strong>Attention :</strong>
                            le montant ne peut pas dépasser le reste disponible.
                            Les autres versements du même mois restent autorisés.
                        </div>

                    </div>

                    <div class="col-12">

                        <hr>

                        <div class="d-flex flex-wrap justify-content-end gap-2">

                            <a
                                href="recu.php?id=<?= $paiement_id ?>"
                                class="btn btn-outline-success"
                            >
                                <i class="bi bi-receipt"></i>
                                Voir le reçu
                            </a>

                            <a
                                href="../admin/paiements.php"
                                class="btn btn-outline-secondary"
                            >
                                <i class="bi bi-x-circle"></i>
                                Annuler
                            </a>

                            <button
                                type="submit"
                                class="btn btn-primary px-4"
                                id="btnModifier"
                            >
                                <i class="bi bi-check-circle"></i>
                                Enregistrer les modifications
                            </button>

                        </div>

                    </div>

                </div>

            </form>

        </div>
    </div>

</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>

<script>
document.addEventListener("DOMContentLoaded", function () {

    const form = document.getElementById("formModification");
    const bouton = document.getElementById("btnModifier");
    const montant = document.getElementById("montant");
    const message = document.getElementById("messageMontant");

    const resteDisponible = <?= json_encode($resteDisponible) ?>;

    function verifierMontant() {

        const valeur = parseFloat(montant.value);

        if (!montant.value || isNaN(valeur) || valeur <= 0) {
            message.textContent = "";
            return;
        }

        if (valeur > resteDisponible) {
            message.textContent =
                "Montant trop élevé. Maximum autorisé : "
                + resteDisponible.toLocaleString("fr-FR")
                + " FCFA.";

            message.className = "text-danger";
        } else {
            message.textContent = "Montant autorisé.";
            message.className = "text-success";
        }
    }

    montant.addEventListener("input", verifierMontant);

    form.addEventListener("submit", function (event) {

        if (!form.checkValidity()) {
            return;
        }

        if (parseFloat(montant.value) > resteDisponible) {
            event.preventDefault();
            verifierMontant();
            montant.focus();
            return;
        }

        bouton.disabled = true;

        bouton.innerHTML = `
            <span class="spinner-border spinner-border-sm me-2"></span>
            Modification...
        `;

    });

    verifierMontant();

});
</script>

</body>
</html>
