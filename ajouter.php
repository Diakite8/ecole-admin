
<?php
session_start();

require_once "../includes/auth.php";
require_once "../config/database.php";

/* =========================================================
   1. VERIFICATION DE L'AUTHENTIFICATION ET DES ROLES
========================================================= */

if (empty($_SESSION["utilisateur_id"])) {
    header("Location: ../auth/login.php");
    exit;
}

$rolesAutorises = ["administrateur", "comptable"];

if (
    !isset($_SESSION["role"]) ||
    !in_array($_SESSION["role"], $rolesAutorises, true)
) {
    http_response_code(403);
    exit("Accès refusé.");
}

/* =========================================================
   2. INITIALISATION
========================================================= */

$erreurs = [];

$eleve_id = $_GET["eleve_id"] ?? "";
$mois = "";
$montant = "";
$mode_paiement = "Especes";
$date_paiement = date("Y-m-d");
$reference_paiement = "";
$observation = "";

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

/* =========================================================
   3. FONCTIONS
========================================================= */

function h($valeur)
{
    return htmlspecialchars((string)$valeur, ENT_QUOTES, "UTF-8");
}

function formaterMontant($montant)
{
    return number_format((float)$montant, 0, ",", " ") . " FCFA";
}

/*
 * Le jeton CSRF est conservé dans la session.
 */
if (empty($_SESSION["csrf_paiement"])) {
    $_SESSION["csrf_paiement"] = bin2hex(random_bytes(32));
}

$csrfToken = $_SESSION["csrf_paiement"];

/* =========================================================
   4. ANNEE SCOLAIRE ACTIVE
========================================================= */

$stmtAnnee = $pdo->query("
    SELECT id, libelle
    FROM annees_scolaires
    WHERE statut = 'active'
    ORDER BY date_debut DESC
    LIMIT 1
");

$anneeScolaire = $stmtAnnee->fetch(PDO::FETCH_ASSOC);

if (!$anneeScolaire) {
    exit("Aucune année scolaire active. Veuillez créer ou activer une année scolaire.");
}

$annee_id = (int)$anneeScolaire["id"];
$libelleAnnee = $anneeScolaire["libelle"];

/* =========================================================
   5. RECUPERATION DES ELEVES ET DE LEURS SOLDES
========================================================= */

function recupererEleves(PDO $pdo, int $annee_id): array
{
    $sql = "
        SELECT
            e.id,
            e.matricule,
            e.nom,
            e.prenom,
            c.nom AS classe,
            c.frais_scolarite,

            COALESCE(p.total_paye, 0) AS total_paye,

            GREATEST(
                c.frais_scolarite - COALESCE(p.total_paye, 0),
                0
            ) AS reste_a_payer

        FROM eleves e

        INNER JOIN classes c
            ON c.id = e.classe_id

        LEFT JOIN (
            SELECT
                eleve_id,
                annee_scolaire_id,
                SUM(montant) AS total_paye
            FROM paiements
            WHERE annee_scolaire_id = :annee_paiement
            GROUP BY eleve_id, annee_scolaire_id
        ) p
            ON p.eleve_id = e.id
            AND p.annee_scolaire_id = c.annee_scolaire_id

        WHERE
            e.statut = 'actif'
            AND c.annee_scolaire_id = :annee_id
            AND c.frais_scolarite > 0

        ORDER BY e.nom ASC, e.prenom ASC
    ";

    $stmt = $pdo->prepare($sql);

    $stmt->execute([
        "annee_paiement" => $annee_id,
        "annee_id" => $annee_id
    ]);

    return $stmt->fetchAll(PDO::FETCH_ASSOC);
}

$eleves = recupererEleves($pdo, $annee_id);

/* =========================================================
   6. TRAITEMENT DU FORMULAIRE
========================================================= */

if ($_SERVER["REQUEST_METHOD"] === "POST") {

    $eleve_id = trim($_POST["eleve_id"] ?? "");
    $mois = trim($_POST["mois"] ?? "");
    $montant = trim($_POST["montant"] ?? "");
    $mode_paiement = trim($_POST["mode_paiement"] ?? "Especes");
    $date_paiement = trim($_POST["date_paiement"] ?? "");
    $reference_paiement = trim($_POST["reference_paiement"] ?? "");
    $observation = trim($_POST["observation"] ?? "");

    /* Vérification CSRF */

    $tokenRecu = $_POST["csrf_token"] ?? "";

    if (
        !is_string($tokenRecu) ||
        !hash_equals($csrfToken, $tokenRecu)
    ) {
        $erreurs[] = "Session de formulaire invalide. Actualisez la page et réessayez.";
    }

    /* Validation élève */

    if ($eleve_id === "" || !ctype_digit($eleve_id)) {
        $erreurs[] = "Veuillez sélectionner un élève valide.";
    }

    /* Validation mois */

    if (!in_array($mois, $moisListe, true)) {
        $erreurs[] = "Veuillez sélectionner un mois valide.";
    }

    /* Validation montant */

    $montantNumerique = str_replace(",", ".", $montant);

    if ($montant === "") {
        $erreurs[] = "Veuillez saisir le montant du versement.";
    } elseif (!is_numeric($montantNumerique)) {
        $erreurs[] = "Le montant doit être un nombre valide.";
    } elseif ((float)$montantNumerique <= 0) {
        $erreurs[] = "Le montant doit être supérieur à zéro.";
    } elseif (strlen($montantNumerique) > 12) {
        $erreurs[] = "Le montant saisi est trop élevé.";
    }

    /* Validation mode de paiement */

    if (!in_array($mode_paiement, $modesPaiement, true)) {
        $erreurs[] = "Le mode de paiement sélectionné est invalide.";
    }

    /* Validation date */

    $dateObjet = DateTime::createFromFormat("Y-m-d", $date_paiement);

    if (
        !$dateObjet ||
        $dateObjet->format("Y-m-d") !== $date_paiement
    ) {
        $erreurs[] = "La date du paiement est invalide.";
    }

    /* Validation des champs facultatifs */

    if (strlen($reference_paiement) > 100) {
        $erreurs[] = "La référence ne doit pas dépasser 100 caractères.";
    }

    if (strlen($observation) > 1000) {
        $erreurs[] = "L'observation ne doit pas dépasser 1000 caractères.";
    }

    /* =====================================================
       7. ENREGISTREMENT EN BASE DE DONNEES
    ===================================================== */

    if (empty($erreurs)) {

        try {

            $pdo->beginTransaction();

            /*
             * Verrouiller la ligne de l'élève.
             * Cela évite que deux versements simultanés
             * dépassent le solde restant du même élève.
             */

            $stmtVerrou = $pdo->prepare("
                SELECT id
                FROM eleves
                WHERE id = ?
                FOR UPDATE
            ");

            $stmtVerrou->execute([(int)$eleve_id]);

            if (!$stmtVerrou->fetchColumn()) {
                throw new RuntimeException("Élève introuvable.");
            }

            /*
             * Vérifier que l'élève appartient à une classe
             * de l'année scolaire active.
             */

            $stmtEleve = $pdo->prepare("
                SELECT
                    e.id,
                    e.statut,
                    c.frais_scolarite,
                    c.annee_scolaire_id

                FROM eleves e

                INNER JOIN classes c
                    ON c.id = e.classe_id

                WHERE
                    e.id = ?
                    AND c.annee_scolaire_id = ?
            ");

            $stmtEleve->execute([
                (int)$eleve_id,
                $annee_id
            ]);

            $eleve = $stmtEleve->fetch(PDO::FETCH_ASSOC);

            if (!$eleve || $eleve["statut"] !== "actif") {
                throw new RuntimeException(
                    "Cet élève est invalide, inactif ou n'appartient pas à l'année scolaire active."
                );
            }

            $fraisScolarite = (float)$eleve["frais_scolarite"];

            if ($fraisScolarite <= 0) {
                throw new RuntimeException(
                    "Les frais de scolarité de cet élève ne sont pas correctement définis."
                );
            }

            /*
             * Calculer tous les versements de cet élève
             * pour l'année scolaire active.
             *
             * On ne filtre PAS par mois :
             * les paiements de tous les mois sont cumulés.
             */

            $stmtTotal = $pdo->prepare("
                SELECT COALESCE(SUM(montant), 0)
                FROM paiements
                WHERE
                    eleve_id = ?
                    AND annee_scolaire_id = ?
            ");

            $stmtTotal->execute([
                (int)$eleve_id,
                $annee_id
            ]);

            $totalDejaPaye = (float)$stmtTotal->fetchColumn();

            /*
             * Calcul du reste à payer.
             */

            $resteAvantPaiement = max(
                $fraisScolarite - $totalDejaPaye,
                0
            );

            $montantFinal = round((float)$montantNumerique, 2);

            /*
             * Refuser si les frais sont déjà réglés.
             */

            if ($resteAvantPaiement <= 0) {
                throw new RuntimeException(
                    "Cet élève a déjà entièrement réglé ses frais de scolarité."
                );
            }

            /*
             * Refuser tout versement supérieur au reste.
             */

            if ($montantFinal > $resteAvantPaiement) {
                throw new RuntimeException(
                    "Versement refusé ! Le reste à payer est de "
                    . formaterMontant($resteAvantPaiement)
                    . ". Vous ne pouvez pas dépasser ce montant."
                );
            }

            /*
             * Générer un numéro de reçu.
             * La partie aléatoire évite les doublons
             * lorsque plusieurs utilisateurs enregistrent
             * des paiements simultanément.
             */

            $numero_recu =
                "REC-" .
                date("Y") .
                "-" .
                date("His") .
                "-" .
                strtoupper(bin2hex(random_bytes(3)));

            /*
             * Récupérer l'utilisateur connecté.
             */

            $utilisateur_id = (int)$_SESSION["utilisateur_id"];

            if ($utilisateur_id <= 0) {
                throw new RuntimeException(
                    "Utilisateur connecté introuvable."
                );
            }

            /*
             * Insérer le versement.
             *
             * Aucune restriction sur le couple élève/mois :
             * plusieurs versements pour le même mois sont autorisés.
             */

            $stmtInsertion = $pdo->prepare("
                INSERT INTO paiements (
                    numero_recu,
                    eleve_id,
                    annee_scolaire_id,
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
                    :annee_scolaire_id,
                    :mois,
                    :montant,
                    :mode_paiement,
                    :date_paiement,
                    :reference_paiement,
                    :observation,
                    :utilisateur_id
                )
            ");

            $stmtInsertion->execute([
                "numero_recu" => $numero_recu,
                "eleve_id" => (int)$eleve_id,
                "annee_scolaire_id" => $annee_id,
                "mois" => $mois,
                "montant" => $montantFinal,
                "mode_paiement" => $mode_paiement,
                "date_paiement" => $date_paiement,
                "reference_paiement" =>
                    $reference_paiement !== ""
                        ? $reference_paiement
                        : null,
                "observation" =>
                    $observation !== ""
                        ? $observation
                        : null,
                "utilisateur_id" => $utilisateur_id
            ]);

            $paiement_id = (int)$pdo->lastInsertId();

            $pdo->commit();

            /*
             * Redirection vers le reçu.
             */

            header(
                "Location: recu.php?id=" . $paiement_id
            );
            exit;

        } catch (Throwable $e) {

            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }

            if ($e instanceof RuntimeException) {
                $erreurs[] = $e->getMessage();
            } else {
                error_log("Erreur paiement : " . $e->getMessage());

                $erreurs[] =
                    "Une erreur technique est survenue. Vérifiez la structure de la base de données et les journaux PHP.";
            }
        }
    }
}

/* =========================================================
   8. RAFRAICHIR LES SOLDES
========================================================= */

$eleves = recupererEleves($pdo, $annee_id);

?>

<!DOCTYPE html>
<html lang="fr">

<head>

    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>Nouveau paiement - Gestion scolaire</title>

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
            background: #f5f7fb;
        }

        .navbar-brand {
            font-weight: 700;
        }

        .card {
            border: none;
            border-radius: 14px;
        }

        .form-label {
            font-weight: 600;
        }

        .resume-paiement {
            border-radius: 12px;
        }

        .resume-paiement .valeur {
            font-size: 18px;
            font-weight: 700;
        }

        .solde-important {
            color: #dc3545;
        }

        .form-control,
        .form-select {
            min-height: 44px;
        }

        textarea.form-control {
            min-height: 110px;
        }

        .btn {
            border-radius: 8px;
        }
    </style>

</head>

<body>

<!-- NAVBAR -->

<nav class="navbar navbar-expand-lg navbar-dark bg-primary shadow-sm">

    <div class="container-fluid px-4">

        <a class="navbar-brand" href="../admin/dashboard.php">
            <i class="bi bi-mortarboard-fill"></i>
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

                <?php if ($_SESSION["role"] === "administrateur"): ?>

                    <li class="nav-item">
                        <a class="nav-link" href="../admin/eleves.php">
                            <i class="bi bi-people"></i>
                            Élèves
                        </a>
                    </li>

                    <li class="nav-item">
                        <a class="nav-link" href="../admin/classes.php">
                            <i class="bi bi-building"></i>
                            Classes
                        </a>
                    </li>

                <?php endif; ?>

                <li class="nav-item">
                    <a class="nav-link active" href="../admin/paiements.php">
                        <i class="bi bi-cash-stack"></i>
                        Paiements
                    </a>
                </li>

                <li class="nav-item">
                    <a class="nav-link" href="../admin/impayes.php">
                        <i class="bi bi-exclamation-circle"></i>
                        Impayés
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

                    <?= h(
                        ($_SESSION["prenom"] ?? "") . " " .
                        ($_SESSION["nom"] ?? "")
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

                    <li><hr class="dropdown-divider"></li>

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

<!-- CONTENU -->

<div class="container py-4">

    <div class="d-flex justify-content-between align-items-center flex-wrap gap-3 mb-4">

        <div>

            <h1 class="h3 fw-bold mb-1">
                <i class="bi bi-cash-stack text-primary"></i>
                Nouveau paiement
            </h1>

            <p class="text-muted mb-2">
                Enregistrer un versement de scolarité.
            </p>

            <span class="badge bg-primary">
                Année scolaire : <?= h($libelleAnnee) ?>
            </span>

        </div>

        <a
            href="../admin/paiements.php"
            class="btn btn-outline-secondary"
        >
            <i class="bi bi-arrow-left"></i>
            Retour aux paiements
        </a>

    </div>

    <!-- ERREURS -->

    <?php if (!empty($erreurs)): ?>

        <div class="alert alert-danger shadow-sm">

            <div class="fw-bold mb-2">
                <i class="bi bi-exclamation-triangle"></i>
                Impossible d'enregistrer le paiement
            </div>

            <ul class="mb-0">

                <?php foreach ($erreurs as $erreur): ?>
                    <li><?= h($erreur) ?></li>
                <?php endforeach; ?>

            </ul>

        </div>

    <?php endif; ?>

    <!-- FORMULAIRE -->

    <div class="card shadow-sm">

        <div class="card-header bg-white py-3">

            <h5 class="mb-0 fw-bold">
                <i class="bi bi-receipt text-primary"></i>
                Informations du paiement
            </h5>

        </div>

        <div class="card-body p-4">

            <form method="POST" action="" id="formPaiement">

                <input
                    type="hidden"
                    name="csrf_token"
                    value="<?= h($csrfToken) ?>"
                >

                <div class="row g-4">

                    <!-- ELEVE -->

                    <div class="col-12">

                        <label for="eleve_id" class="form-label">
                            Élève <span class="text-danger">*</span>
                        </label>

                        <select
                            name="eleve_id"
                            id="eleve_id"
                            class="form-select"
                            required
                        >

                            <option value="">
                                -- Sélectionner un élève --
                            </option>

                            <?php foreach ($eleves as $eleve): ?>

                                <option
                                    value="<?= (int)$eleve["id"] ?>"
                                    data-frais="<?= (float)$eleve["frais_scolarite"] ?>"
                                    data-paye="<?= (float)$eleve["total_paye"] ?>"
                                    data-reste="<?= (float)$eleve["reste_a_payer"] ?>"
                                    <?= (string)$eleve_id === (string)$eleve["id"] ? "selected" : "" ?>
                                    <?= (float)$eleve["reste_a_payer"] <= 0 ? "disabled" : "" ?>
                                >

                                    <?= h($eleve["prenom"] . " " . $eleve["nom"]) ?>
                                    — <?= h($eleve["matricule"]) ?>
                                    — <?= h($eleve["classe"]) ?>
                                    — Reste : <?= formaterMontant($eleve["reste_a_payer"]) ?>

                                </option>

                            <?php endforeach; ?>

                        </select>

                        <div class="form-text">
                            Vous pouvez enregistrer plusieurs versements pour le même mois.
                        </div>

                        <!-- RESUME FINANCIER -->

                        <div
                            id="resumePaiementEleve"
                            class="alert alert-info resume-paiement mt-3 mb-0"
                        >

                            <div class="row g-3">

                                <div class="col-md-4">

                                    <div class="text-muted small">
                                        Frais de scolarité
                                    </div>

                                    <div class="valeur" id="fraisEleve">—</div>

                                </div>

                                <div class="col-md-4">

                                    <div class="text-muted small">
                                        Total déjà payé
                                    </div>

                                    <div class="valeur" id="totalPayeEleve">—</div>

                                </div>

                                <div class="col-md-4">

                                    <div class="text-muted small">
                                        Reste à payer
                                    </div>

                                    <div class="valeur solde-important" id="resteEleve">
                                        —
                                    </div>

                                </div>

                            </div>

                        </div>

                    </div>

                    <!-- MOIS -->

                    <div class="col-md-4">

                        <label for="mois" class="form-label">
                            Mois payé <span class="text-danger">*</span>
                        </label>

                        <select
                            name="mois"
                            id="mois"
                            class="form-select"
                            required
                        >

                            <option value="">-- Sélectionner --</option>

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

                    <!-- MONTANT -->

                    <div class="col-md-4">

                        <label for="montant" class="form-label">
                            Montant du versement (FCFA)
                            <span class="text-danger">*</span>
                        </label>

                        <input
                            type="number"
                            name="montant"
                            id="montant"
                            class="form-control"
                            min="1"
                            step="1"
                            placeholder="Ex : 25000"
                            value="<?= h($montant) ?>"
                            required
                        >

                        <div id="messageMontant" class="form-text">
                            Sélectionnez un élève pour connaître le montant maximum autorisé.
                        </div>

                    </div>

                    <!-- DATE -->

                    <div class="col-md-4">

                        <label for="date_paiement" class="form-label">
                            Date du paiement
                            <span class="text-danger">*</span>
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

                    <!-- MODE -->

                    <div class="col-md-6">

                        <label for="mode_paiement" class="form-label">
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
                                    value="<?= h($mode) ?>"
                                    <?= $mode_paiement === $mode ? "selected" : "" ?>
                                >
                                    <?= h($mode) ?>
                                </option>

                            <?php endforeach; ?>

                        </select>

                    </div>

                    <!-- REFERENCE -->

                    <div class="col-md-6">

                        <label for="reference_paiement" class="form-label">
                            Référence du paiement
                            <span class="text-muted fw-normal">(facultatif)</span>
                        </label>

                        <input
                            type="text"
                            name="reference_paiement"
                            id="reference_paiement"
                            class="form-control"
                            maxlength="100"
                            placeholder="Ex : OM-123456789"
                            value="<?= h($reference_paiement) ?>"
                        >

                    </div>

                    <!-- OBSERVATION -->

                    <div class="col-12">

                        <label for="observation" class="form-label">
                            Observation
                            <span class="text-muted fw-normal">(facultatif)</span>
                        </label>

                        <textarea
                            name="observation"
                            id="observation"
                            class="form-control"
                            rows="4"
                            maxlength="1000"
                            placeholder="Ajouter une observation..."
                        ><?= h($observation) ?></textarea>

                    </div>

                    <!-- INFORMATION -->

                    <div class="col-12">

                        <div class="alert alert-info mb-0">

                            <i class="bi bi-info-circle"></i>

                            <strong>Versements multiples autorisés :</strong>

                            vous pouvez enregistrer plusieurs paiements pour un même élève et un même mois.
                            Le système contrôle le reste à payer avant chaque enregistrement.

                        </div>

                    </div>

                    <!-- BOUTONS -->

                    <div class="col-12">

                        <hr>

                        <div class="d-flex justify-content-end gap-2 flex-wrap">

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

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>

<script>

document.addEventListener("DOMContentLoaded", function () {

    const form = document.getElementById("formPaiement");
    const bouton = document.getElementById("btnEnregistrer");

    const selectEleve = document.getElementById("eleve_id");
    const montant = document.getElementById("montant");

    const fraisEleve = document.getElementById("fraisEleve");
    const totalPayeEleve = document.getElementById("totalPayeEleve");
    const resteEleve = document.getElementById("resteEleve");

    const resume = document.getElementById("resumePaiementEleve");
    const messageMontant = document.getElementById("messageMontant");

    function formatMontant(nombre) {
        return Number(nombre).toLocaleString("fr-FR", {
            maximumFractionDigits: 0
        }) + " FCFA";
    }

    function afficherResumeEleve() {

        const option = selectEleve.options[selectEleve.selectedIndex];

        if (!option || !option.value) {

            fraisEleve.textContent = "—";
            totalPayeEleve.textContent = "—";
            resteEleve.textContent = "—";

            resume.className =
                "alert alert-info resume-paiement mt-3 mb-0";

            montant.removeAttribute("max");
            montant.disabled = false;
            montant.setCustomValidity("");

            messageMontant.textContent =
                "Sélectionnez un élève pour connaître le montant maximum autorisé.";

            return;
        }

        const frais = Number(option.dataset.frais || 0);
        const paye = Number(option.dataset.paye || 0);
        const reste = Math.max(Number(option.dataset.reste || 0), 0);

        fraisEleve.textContent = formatMontant(frais);
        totalPayeEleve.textContent = formatMontant(paye);
        resteEleve.textContent = formatMontant(reste);

        montant.disabled = reste <= 0;

        if (reste > 0) {

            resume.className =
                "alert alert-info resume-paiement mt-3 mb-0";

            montant.max = String(reste);

            messageMontant.textContent =
                "Montant maximum autorisé : " + formatMontant(reste);

        } else {

            resume.className =
                "alert alert-success resume-paiement mt-3 mb-0";

            resteEleve.textContent = "Déjà réglé";

            montant.value = "";
            montant.max = "0";

            messageMontant.textContent =
                "Cet élève a entièrement réglé ses frais de scolarité.";
        }

        verifierMontant();
    }

    function verifierMontant() {

        const option = selectEleve.options[selectEleve.selectedIndex];

        if (!option || !option.value) {
            montant.setCustomValidity("");
            return;
        }

        const reste = Number(option.dataset.reste || 0);
        const valeur = Number(montant.value || 0);

        if (valeur > reste) {

            montant.setCustomValidity(
                "Le montant dépasse le reste à payer."
            );

            messageMontant.textContent =
                "Versement refusé : maximum autorisé " +
                formatMontant(reste) + ".";

        } else {

            montant.setCustomValidity("");

            if (reste > 0) {
                messageMontant.textContent =
                    "Reste à payer : " + formatMontant(reste);
            }
        }
    }

    selectEleve.addEventListener("change", afficherResumeEleve);
    montant.addEventListener("input", verifierMontant);

    afficherResumeEleve();

    form.addEventListener("submit", function (event) {

        verifierMontant();

        if (!form.checkValidity()) {
            event.preventDefault();
            form.reportValidity();
            return;
        }

        bouton.disabled = true;

        bouton.innerHTML = `
            <span
                class="spinner-border spinner-border-sm me-2"
                role="status"
            ></span>
            Enregistrement...
        `;
    });

});

</script>

</body>
</html>
