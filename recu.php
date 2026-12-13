
<?php

require_once "../includes/auth.php";
exigerRole("administrateur");

require_once "../config/database.php";

/*
|--------------------------------------------------------------------------
| Variables
|--------------------------------------------------------------------------
*/
$erreurs = [];

$eleve_id = "";
$mois = "";
$montant = "";
$mode_paiement = "Especes";
$date_paiement = date("Y-m-d");
$reference_paiement = "";
$observation = "";

/*
|--------------------------------------------------------------------------
| Liste des mois
|--------------------------------------------------------------------------
*/
$moisListe = [
    "Octobre",
    "Novembre",
    "Decembre",
    "Janvier",
    "Fevrier",
    "Mars",
    "Avril",
    "Mai",
    "Juin"
];

/*
|--------------------------------------------------------------------------
| Modes de paiement
|--------------------------------------------------------------------------
*/
$modesPaiement = [
    "Especes",
    "Orange Money",
    "Moov Money",
    "Virement",
    "Cheque"
];

/*
|--------------------------------------------------------------------------
| Récupération des élèves
|--------------------------------------------------------------------------
*/
$stmtEleves = $pdo->query("
    SELECT
        e.id,
        e.matricule,
        e.nom,
        e.prenom,
        c.nom AS classe,
        c.frais_scolarite
    FROM eleves e
    INNER JOIN classes c
        ON e.classe_id = c.id
    WHERE e.statut = 'actif'
    ORDER BY e.nom ASC, e.prenom ASC
");

$eleves = $stmtEleves->fetchAll();

/*
|--------------------------------------------------------------------------
| Enregistrement du paiement
|--------------------------------------------------------------------------
*/
if ($_SERVER["REQUEST_METHOD"] === "POST") {

    $eleve_id = $_POST["eleve_id"] ?? "";
    $mois = $_POST["mois"] ?? "";
    $montant = trim($_POST["montant"] ?? "");
    $mode_paiement = $_POST["mode_paiement"] ?? "Especes";
    $date_paiement = $_POST["date_paiement"] ?? date("Y-m-d");
    $reference_paiement = trim($_POST["reference_paiement"] ?? "");
    $observation = trim($_POST["observation"] ?? "");

    /*
    |--------------------------------------------------------------------------
    | Validation élève
    |--------------------------------------------------------------------------
    */
    if ($eleve_id === "" || !is_numeric($eleve_id)) {

        $erreurs[] = "Veuillez sélectionner un élève.";

    } else {

        $stmtEleve = $pdo->prepare("
            SELECT id
            FROM eleves
            WHERE id = ?
            AND statut = 'actif'
        ");

        $stmtEleve->execute([(int)$eleve_id]);

        if (!$stmtEleve->fetch()) {
            $erreurs[] = "L'élève sélectionné est invalide ou inactif.";
        }
    }

    /*
    |--------------------------------------------------------------------------
    | Validation mois
    |--------------------------------------------------------------------------
    */
    if (!in_array($mois, $moisListe, true)) {

        $erreurs[] = "Veuillez sélectionner un mois valide.";
    }

    /*
    |--------------------------------------------------------------------------
    | Validation montant
    |--------------------------------------------------------------------------
    */
    if ($montant === "") {

        $erreurs[] = "Veuillez saisir le montant du paiement.";

    } elseif (!is_numeric($montant)) {

        $erreurs[] = "Le montant doit être un nombre.";

    } elseif ((float)$montant <= 0) {

        $erreurs[] = "Le montant doit être supérieur à 0.";
    }

    /*
    |--------------------------------------------------------------------------
    | Validation mode paiement
    |--------------------------------------------------------------------------
    */
    if (!in_array($mode_paiement, $modesPaiement, true)) {

        $erreurs[] = "Le mode de paiement sélectionné est invalide.";
    }

    /*
    |--------------------------------------------------------------------------
    | Validation date
    |--------------------------------------------------------------------------
    */
    if ($date_paiement === "") {

        $erreurs[] = "Veuillez sélectionner la date du paiement.";

    } else {

        $dateObjet = DateTime::createFromFormat("Y-m-d", $date_paiement);

        if (!$dateObjet || $dateObjet->format("Y-m-d") !== $date_paiement) {

            $erreurs[] = "La date du paiement est invalide.";
        }
    }

    /*
    |--------------------------------------------------------------------------
    | Plusieurs versements autorisés
    |--------------------------------------------------------------------------
    | On ne bloque plus un paiement parce qu'un versement existe déjà
    | pour le même élève et le même mois.
    */

    /*
    |--------------------------------------------------------------------------
    | Enregistrement
    |--------------------------------------------------------------------------
    */
    if (empty($erreurs)) {

        try {

            $pdo->beginTransaction();

            /*
            |--------------------------------------------------------------------------
            | Vérifier le cumul et le reste à payer
            |--------------------------------------------------------------------------
            | Hypothèse de cette version : classes.frais_scolarite contient
            | les frais annuels, répartis sur 9 mois.
            | Si cette colonne contient déjà les frais mensuels, remplacer
            | "$fraisMensuels = $fraisAnnuels / 9;" par "$fraisMensuels = $fraisAnnuels;".
            */

            $stmtFrais = $pdo->prepare("
                SELECT c.frais_scolarite
                FROM eleves e
                INNER JOIN classes c ON c.id = e.classe_id
                WHERE e.id = ?
                LIMIT 1
                FOR UPDATE
            ");
            $stmtFrais->execute([(int)$eleve_id]);
            $fraisAnnuels = $stmtFrais->fetchColumn();

            if ($fraisAnnuels === false) {
                throw new RuntimeException("Impossible de retrouver les frais de scolarité de cet élève.");
            }

            $fraisMensuels = (float)$fraisAnnuels / 9;

            $stmtCumul = $pdo->prepare("
                SELECT COALESCE(SUM(montant), 0)
                FROM paiements
                WHERE eleve_id = ?
                  AND mois = ?
            ");
            $stmtCumul->execute([(int)$eleve_id, $mois]);
            $cumulAvant = (float)$stmtCumul->fetchColumn();

            $resteAvant = max(0, $fraisMensuels - $cumulAvant);

            if ((float)$montant > $resteAvant) {
                throw new RuntimeException(
                    "Le montant dépasse le reste à payer pour " . $mois .
                    ". Cumul déjà payé : " .
                    number_format($cumulAvant, 0, ',', ' ') .
                    " FCFA. Reste à payer : " .
                    number_format($resteAvant, 0, ',', ' ') . " FCFA."
                );
            }

            /*
            |--------------------------------------------------------------------------
            | Génération du numéro de reçu
            |--------------------------------------------------------------------------
            |
            | Exemple :
            | REC-2026-0001
            |
            */
            $annee = date("Y");

            $stmtDernierRecu = $pdo->prepare("
                SELECT numero_recu
                FROM paiements
                WHERE numero_recu LIKE ?
                ORDER BY id DESC
                LIMIT 1
            ");

            $stmtDernierRecu->execute([
                "REC-" . $annee . "-%"
            ]);

            $dernierRecu = $stmtDernierRecu->fetchColumn();

            if ($dernierRecu) {

                $parties = explode("-", $dernierRecu);

                $dernierNumero = isset($parties[2])
                    ? (int)$parties[2]
                    : 0;

                $nouveauNumero = $dernierNumero + 1;

            } else {

                $nouveauNumero = 1;
            }

            $numero_recu =
                "REC-"
                . $annee
                . "-"
                . str_pad(
                    $nouveauNumero,
                    4,
                    "0",
                    STR_PAD_LEFT
                );

            /*
            |--------------------------------------------------------------------------
            | Insertion
            |--------------------------------------------------------------------------
            */
            $stmt = $pdo->prepare("
                INSERT INTO paiements (
                    numero_recu,
                    eleve_id,
                    mois,
                    montant,
                    mode_paiement,
                    date_paiement,
                    reference_paiement,
                    observation,
                    utilisateur_id
                )
                VALUES (
                    :numero_recu,
                    :eleve_id,
                    :mois,
                    :montant,
                    :mode_paiement,
                    :date_paiement,
                    :reference_paiement,
                    :observation,
                    :utilisateur_id
                )
            ");

            $stmt->execute([

                ":numero_recu" => $numero_recu,

                ":eleve_id" => (int)$eleve_id,

                ":mois" => $mois,

                ":montant" => (float)$montant,

                ":mode_paiement" => $mode_paiement,

                ":date_paiement" => $date_paiement,

                ":reference_paiement" =>
                    $reference_paiement !== ""
                        ? $reference_paiement
                        : null,

                ":observation" =>
                    $observation !== ""
                        ? $observation
                        : null,

                ":utilisateur_id" =>
                    (int)$_SESSION["utilisateur_id"]
            ]);

            $paiement_id = $pdo->lastInsertId();

            $pdo->commit();

            /*
            |--------------------------------------------------------------------------
            | Redirection vers le reçu
            |--------------------------------------------------------------------------
            */
            header(
                "Location: recu.php?id="
                . $paiement_id
                . "&nouveau=1"
            );

            exit;

        } catch (Throwable $e) {

            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }

            if ($e instanceof RuntimeException) {
                $erreurs[] = $e->getMessage();
            } else {
                $erreurs[] =
                    "Une erreur est survenue lors de l'enregistrement du paiement.";
            }

            /*
            | Pour le développement uniquement, décommenter temporairement :
            | $erreurs[] = $e->getMessage();
            */
        }
    }
}

/*
|--------------------------------------------------------------------------
| Résumé du mois sélectionné
|--------------------------------------------------------------------------
| Affiche le cumul et le reste lorsque l'élève et le mois sont sélectionnés.
| Les frais annuels sont supposés répartis sur 9 mois.
*/
$resumePaiement = null;

if ($eleve_id !== "" && is_numeric($eleve_id) && in_array($mois, $moisListe, true)) {
    try {
        $stmtResume = $pdo->prepare("
            SELECT
                c.frais_scolarite,
                COALESCE(SUM(p.montant), 0) AS cumul_paye
            FROM eleves e
            INNER JOIN classes c ON c.id = e.classe_id
            LEFT JOIN paiements p
                ON p.eleve_id = e.id
                AND p.mois = :mois
            WHERE e.id = :eleve_id
            GROUP BY e.id, c.frais_scolarite
        ");
        $stmtResume->execute([
            ":mois" => $mois,
            ":eleve_id" => (int)$eleve_id
        ]);
        $resume = $stmtResume->fetch();

        if ($resume) {
            $fraisMensuelsResume = (float)$resume["frais_scolarite"] / 9;
            $cumulResume = (float)$resume["cumul_paye"];
            $resumePaiement = [
                "frais" => $fraisMensuelsResume,
                "cumul" => $cumulResume,
                "reste" => max(0, $fraisMensuelsResume - $cumulResume)
            ];
        }
    } catch (PDOException $e) {
        // Le formulaire reste utilisable même si le résumé ne peut pas être calculé.
    }
}

?>

<!DOCTYPE html>
<html lang="fr">

<head>

    <meta charset="UTF-8">

    <meta
        name="viewport"
        content="width=device-width, initial-scale=1.0"
    >

    <title>Ajouter un paiement - Gestion Scolaire</title>

    <!-- Bootstrap 5 -->
    <link
        href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css"
        rel="stylesheet"
    >

    <!-- Bootstrap Icons -->
    <link
        rel="stylesheet"
        href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css"
    >

    <!-- CSS personnalisé -->
    <link
        rel="stylesheet"
        href="../assets/css/style.css"
    >

</head>

<body class="bg-light">


<!-- =========================================================
     NAVBAR
========================================================= -->

<nav class="navbar navbar-expand-lg navbar-dark bg-primary shadow-sm">

    <div class="container-fluid">

        <a
            class="navbar-brand fw-bold"
            href="../admin/dashboard.php"
        >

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


        <div
            class="collapse navbar-collapse"
            id="navbarPrincipal"
        >

            <ul class="navbar-nav me-auto mb-2 mb-lg-0">

                <li class="nav-item">

                    <a
                        class="nav-link"
                        href="../admin/dashboard.php"
                    >

                        <i class="bi bi-speedometer2"></i>

                        Tableau de bord

                    </a>

                </li>


                <li class="nav-item">

                    <a
                        class="nav-link"
                        href="../admin/eleves.php"
                    >

                        <i class="bi bi-people"></i>

                        Élèves

                    </a>

                </li>


                <li class="nav-item">

                    <a
                        class="nav-link"
                        href="../admin/classes.php"
                    >

                        <i class="bi bi-mortarboard"></i>

                        Classes

                    </a>

                </li>


                <li class="nav-item">

                    <a
                        class="nav-link active"
                        href="../admin/paiements.php"
                    >

                        <i class="bi bi-cash-stack"></i>

                        Paiements

                    </a>

                </li>

            </ul>


            <!-- Utilisateur -->

            <div class="dropdown">

                <button
                    class="btn btn-light dropdown-toggle"
                    type="button"
                    data-bs-toggle="dropdown"
                >

                    <i class="bi bi-person-circle"></i>

                    <?= htmlspecialchars(
                        $_SESSION["prenom"]
                        . " "
                        . $_SESSION["nom"]
                    ) ?>

                </button>


                <ul class="dropdown-menu dropdown-menu-end">

                    <li>

                        <a
                            class="dropdown-item"
                            href="../admin/modifier_mot_de_passe.php"
                        >

                            <i class="bi bi-key"></i>

                            Modifier mon mot de passe

                        </a>

                    </li>


                    <li>

                        <hr class="dropdown-divider">

                    </li>


                    <li>

                        <a
                            class="dropdown-item text-danger"
                            href="../auth/logout.php"
                        >

                            <i class="bi bi-box-arrow-right"></i>

                            Déconnexion

                        </a>

                    </li>

                </ul>

            </div>

        </div>

    </div>

</nav>


<!-- =========================================================
     CONTENU
========================================================= -->

<div class="container py-4">


    <!-- En-tête -->

    <div class="d-flex flex-column flex-md-row justify-content-between align-items-md-center mb-4">

        <div>

            <h1 class="h3 fw-bold mb-1">

                <i class="bi bi-cash-stack text-primary"></i>

                Nouveau paiement

            </h1>

            <p class="text-muted mb-0">

                Enregistrer un paiement de scolarité.

            </p>

        </div>


        <div class="mt-3 mt-md-0">

            <a
                href="../admin/paiements.php"
                class="btn btn-outline-secondary"
            >

                <i class="bi bi-arrow-left"></i>

                Retour aux paiements

            </a>

        </div>

    </div>


    <!-- =====================================================
         ERREURS
    ====================================================== -->

    <?php if (!empty($erreurs)): ?>

        <div
            class="alert alert-danger shadow-sm"
            role="alert"
        >

            <div class="fw-bold mb-2">

                <i class="bi bi-exclamation-triangle"></i>

                Impossible d'enregistrer le paiement

            </div>


            <ul class="mb-0">

                <?php foreach ($erreurs as $erreur): ?>

                    <li>
                        <?= htmlspecialchars($erreur) ?>
                    </li>

                <?php endforeach; ?>

            </ul>

        </div>

    <?php endif; ?>

    <?php if ($resumePaiement !== null): ?>
        <div class="alert alert-info shadow-sm">
            <h5 class="alert-heading">
                <i class="bi bi-calculator"></i>
                Situation du mois de <?= htmlspecialchars($mois) ?>
            </h5>
            <div class="row g-3">
                <div class="col-md-4">
                    <strong>Frais mensuels :</strong><br>
                    <?= number_format($resumePaiement["frais"], 0, ",", " ") ?> FCFA
                </div>
                <div class="col-md-4">
                    <strong>Cumul déjà payé :</strong><br>
                    <?= number_format($resumePaiement["cumul"], 0, ",", " ") ?> FCFA
                </div>
                <div class="col-md-4">
                    <strong>Reste à payer :</strong><br>
                    <?= number_format($resumePaiement["reste"], 0, ",", " ") ?> FCFA
                </div>
            </div>
            <hr>
            <small>
                Calcul effectué en supposant que les frais de la classe sont annuels
                et répartis sur 9 mois.
            </small>
        </div>
    <?php endif; ?>


    <!-- =====================================================
         FORMULAIRE
    ====================================================== -->

    <div class="card border-0 shadow-sm">

        <div class="card-header bg-white py-3">

            <h5 class="mb-0 fw-bold">

                <i class="bi bi-receipt text-primary"></i>

                Informations du paiement

            </h5>

        </div>


        <div class="card-body p-4">

            <form
                method="POST"
                action=""
                id="formPaiement"
            >

                <div class="row g-4">


                    <!-- =================================================
                         ÉLÈVE
                    ================================================== -->

                    <div class="col-12">

                        <label
                            for="eleve_id"
                            class="form-label fw-semibold"
                        >

                            <i class="bi bi-person"></i>

                            Élève
                            <span class="text-danger">*</span>

                        </label>


                        <select
                            name="eleve_id"
                            id="eleve_id"
                            class="form-select form-select-lg"
                            required
                        >

                            <option value="">

                                -- Sélectionner un élève --

                            </option>


                            <?php foreach ($eleves as $eleve): ?>

                                <option
                                    value="<?= $eleve["id"] ?>"
                                    data-frais="<?= $eleve["frais_scolarite"] ?>"
                                    <?= (string)$eleve_id === (string)$eleve["id"] ? "selected" : "" ?>
                                >

                                    <?= htmlspecialchars(
                                        $eleve["prenom"]
                                        . " "
                                        . $eleve["nom"]
                                    ) ?>

                                    —
                                    <?= htmlspecialchars($eleve["matricule"]) ?>

                                    —
                                    <?= htmlspecialchars($eleve["classe"]) ?>

                                </option>

                            <?php endforeach; ?>

                        </select>


                        <div class="form-text">

                            Sélectionnez l'élève concerné par le paiement.

                        </div>

                    </div>


                    <!-- =================================================
                         INFORMATIONS PRINCIPALES
                    ================================================== -->

                    <div class="col-md-4">

                        <label
                            for="mois"
                            class="form-label fw-semibold"
                        >

                            <i class="bi bi-calendar-month"></i>

                            Mois payé
                            <span class="text-danger">*</span>

                        </label>


                        <select
                            name="mois"
                            id="mois"
                            class="form-select"
                            required
                        >

                            <option value="">

                                -- Sélectionner --

                            </option>


                            <?php foreach ($moisListe as $m): ?>

                                <option
                                    value="<?= htmlspecialchars($m) ?>"
                                    <?= $mois === $m ? "selected" : "" ?>
                                >

                                    <?= htmlspecialchars($m) ?>

                                </option>

                            <?php endforeach; ?>

                        </select>

                    </div>


                    <!-- Montant -->

                    <div class="col-md-4">

                        <label
                            for="montant"
                            class="form-label fw-semibold"
                        >

                            <i class="bi bi-currency-exchange"></i>

                            Montant
                            <span class="text-danger">*</span>

                        </label>


                        <div class="input-group">

                            <input
                                type="number"
                                name="montant"
                                id="montant"
                                class="form-control"
                                min="1"
                                step="1"
                                placeholder="Ex : 25000"
                                value="<?= htmlspecialchars($montant) ?>"
                                required
                            >

                            <span class="input-group-text">
                                FCFA
                            </span>

                        </div>

                    </div>


                    <!-- Date -->

                    <div class="col-md-4">

                        <label
                            for="date_paiement"
                            class="form-label fw-semibold"
                        >

                            <i class="bi bi-calendar-event"></i>

                            Date du paiement
                            <span class="text-danger">*</span>

                        </label>


                        <input
                            type="date"
                            name="date_paiement"
                            id="date_paiement"
                            class="form-control"
                            value="<?= htmlspecialchars($date_paiement) ?>"
                            required
                        >

                    </div>


                    <!-- =================================================
                         MODE DE PAIEMENT
                    ================================================== -->

                    <div class="col-md-6">

                        <label
                            for="mode_paiement"
                            class="form-label fw-semibold"
                        >

                            <i class="bi bi-wallet2"></i>

                            Mode de paiement
                            <span class="text-danger">*</span>

                        </label>


                        <select
                            name="mode_paiement"
                            id="mode_paiement"
                            class="form-select"
                            required
                        >

                            <?php foreach ($modesPaiement as $mode): ?>

                                <option
                                    value="<?= htmlspecialchars($mode) ?>"
                                    <?= $mode_paiement === $mode ? "selected" : "" ?>
                                >

                                    <?= htmlspecialchars($mode) ?>

                                </option>

                            <?php endforeach; ?>

                        </select>

                    </div>


                    <!-- Référence -->

                    <div class="col-md-6">

                        <label
                            for="reference_paiement"
                            class="form-label fw-semibold"
                        >

                            <i class="bi bi-hash"></i>

                            Référence du paiement

                            <span class="text-muted fw-normal">
                                (facultatif)
                            </span>

                        </label>


                        <input
                            type="text"
                            name="reference_paiement"
                            id="reference_paiement"
                            class="form-control"
                            maxlength="100"
                            placeholder="Ex : OM-123456789"
                            value="<?= htmlspecialchars($reference_paiement) ?>"
                        >

                        <div class="form-text">

                            Utile pour Orange Money, Moov Money,
                            virement ou chèque.

                        </div>

                    </div>


                    <!-- =================================================
                         OBSERVATION
                    ================================================== -->

                    <div class="col-12">

                        <label
                            for="observation"
                            class="form-label fw-semibold"
                        >

                            <i class="bi bi-chat-left-text"></i>

                            Observation

                            <span class="text-muted fw-normal">
                                (facultatif)
                            </span>

                        </label>


                        <textarea
                            name="observation"
                            id="observation"
                            class="form-control"
                            rows="4"
                            maxlength="1000"
                            placeholder="Ajouter une observation concernant ce paiement..."
                        ><?= htmlspecialchars($observation) ?></textarea>

                    </div>


                    <!-- =================================================
                         INFORMATION REÇU
                    ================================================== -->

                    <div class="col-12">

                        <div class="alert alert-info mb-0">

                            <div class="d-flex">

                                <i class="bi bi-info-circle fs-4 me-3"></i>

                                <div>

                                    <strong>
                                        Numéro de reçu automatique
                                    </strong>

                                    <p class="mb-0 mt-1">

                                        Le système générera automatiquement
                                        le numéro du reçu après l'enregistrement,
                                        par exemple :

                                        <strong>REC-2026-0001</strong>

                                    </p>

                                </div>

                            </div>

                        </div>

                    </div>


                    <!-- =================================================
                         BOUTONS
                    ================================================== -->

                    <div class="col-12">

                        <hr class="my-2">

                        <div class="d-flex justify-content-end gap-2">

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
                                id="btnEnregistrer"
                            >

                                <i class="bi bi-check-circle"></i>

                                Enregistrer le paiement

                            </button>

                        </div>

                    </div>

                </div>

            </form>

        </div>

    </div>

</div>


<!-- =========================================================
     JAVASCRIPT
========================================================= -->

<script
    src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"
></script>


<script>

document.addEventListener("DOMContentLoaded", function () {

    const form = document.getElementById("formPaiement");

    const bouton = document.getElementById("btnEnregistrer");

    const selectEleve = document.getElementById("eleve_id");

    const montant = document.getElementById("montant");


    /*
    |--------------------------------------------------------------------------
    | Afficher les frais de scolarité dans le placeholder
    |--------------------------------------------------------------------------
    */

    selectEleve.addEventListener("change", function () {

        const option =
            this.options[this.selectedIndex];

        const frais =
            option.getAttribute("data-frais");

        if (frais && !montant.value) {

            montant.placeholder =
                "Frais : "
                + Number(frais).toLocaleString("fr-FR")
                + " FCFA";

        } else {

            montant.placeholder =
                "Ex : 25000";
        }

    });


    /*
    |--------------------------------------------------------------------------
    | Empêcher le double clic
    |--------------------------------------------------------------------------
    */

    form.addEventListener("submit", function () {

        if (form.checkValidity()) {

            bouton.disabled = true;

            bouton.innerHTML = `
                <span
                    class="spinner-border spinner-border-sm me-2"
                    role="status"
                ></span>

                Enregistrement...
            `;
        }

    });

});

</script>

</body>

</html>

