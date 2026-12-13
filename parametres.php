
<?php
require_once "../includes/auth.php";
exigerUnDesRoles(["administrateur"]);
require_once "../config/database.php";

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

/* Protection CSRF */
if (empty($_SESSION["csrf_parametres"])) {
    $_SESSION["csrf_parametres"] = bin2hex(random_bytes(32));
}

function h($valeur): string
{
    return htmlspecialchars((string)$valeur, ENT_QUOTES, "UTF-8");
}

/* Création automatique de la table */
$pdo->exec("
    CREATE TABLE IF NOT EXISTS parametres_ecole (
        id INT AUTO_INCREMENT PRIMARY KEY,
        nom_ecole VARCHAR(150) NOT NULL,
        slogan VARCHAR(255) DEFAULT NULL,
        adresse TEXT DEFAULT NULL,
        telephone VARCHAR(30) DEFAULT NULL,
        email VARCHAR(150) DEFAULT NULL,
        logo VARCHAR(255) DEFAULT NULL,
        date_modification TIMESTAMP DEFAULT CURRENT_TIMESTAMP
            ON UPDATE CURRENT_TIMESTAMP
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
");

/* Création des paramètres initiaux */
$nombre = (int)$pdo->query(
    "SELECT COUNT(*) FROM parametres_ecole"
)->fetchColumn();

if ($nombre === 0) {
    $stmt = $pdo->prepare("
        INSERT INTO parametres_ecole
        (nom_ecole, slogan, adresse, telephone, email)
        VALUES (?, ?, ?, ?, ?)
    ");

    $stmt->execute([
        "NOOR SALAM",
        "Application de gestion scolaire et financière",
        "",
        "",
        ""
    ]);
}

$message = "";
$typeMessage = "success";

/* Enregistrement */
if ($_SERVER["REQUEST_METHOD"] === "POST") {
    try {
        $token = $_POST["csrf_token"] ?? "";

        if (!hash_equals($_SESSION["csrf_parametres"], $token)) {
            throw new Exception("Votre session a expiré. Actualisez la page.");
        }

        $nom = trim($_POST["nom_ecole"] ?? "");
        $slogan = trim($_POST["slogan"] ?? "");
        $adresse = trim($_POST["adresse"] ?? "");
        $telephone = trim($_POST["telephone"] ?? "");
        $email = trim($_POST["email"] ?? "");

        if ($nom === "") {
            throw new Exception("Le nom de l'établissement est obligatoire.");
        }

        if ($email !== "" && !filter_var($email, FILTER_VALIDATE_EMAIL)) {
            throw new Exception("L'adresse e-mail est invalide.");
        }

        $stmt = $pdo->query("
            SELECT id, logo
            FROM parametres_ecole
            ORDER BY id ASC
            LIMIT 1
        ");

        $parametres = $stmt->fetch(PDO::FETCH_ASSOC);

        if (!$parametres) {
            throw new Exception("Impossible de récupérer les paramètres.");
        }

        $logo = $parametres["logo"];

        /* Gestion du logo */
        if (
            isset($_FILES["logo"]) &&
            $_FILES["logo"]["error"] !== UPLOAD_ERR_NO_FILE
        ) {
            if ($_FILES["logo"]["error"] !== UPLOAD_ERR_OK) {
                throw new Exception("Erreur lors de l'envoi du logo.");
            }

            if ($_FILES["logo"]["size"] > 2 * 1024 * 1024) {
                throw new Exception("Le logo ne doit pas dépasser 2 Mo.");
            }

            $finfo = new finfo(FILEINFO_MIME_TYPE);
            $mime = $finfo->file($_FILES["logo"]["tmp_name"]);

            $extensions = [
                "image/jpeg" => "jpg",
                "image/png" => "png",
                "image/webp" => "webp"
            ];

            if (!isset($extensions[$mime])) {
                throw new Exception(
                    "Format refusé. Utilisez JPG, PNG ou WEBP."
                );
            }

            $dossier = "../uploads/ecole/";

            if (!is_dir($dossier)) {
                if (!mkdir($dossier, 0755, true)) {
                    throw new Exception(
                        "Impossible de créer le dossier du logo."
                    );
                }
            }

            $nouveauNom = "logo_ecole_" . bin2hex(random_bytes(8))
                . "." . $extensions[$mime];

            if (!move_uploaded_file(
                $_FILES["logo"]["tmp_name"],
                $dossier . $nouveauNom
            )) {
                throw new Exception("Impossible d'enregistrer le logo.");
            }

            /* Suppression de l'ancien logo */
            if (!empty($logo)) {
                $ancienFichier = $dossier . basename($logo);

                if (is_file($ancienFichier)) {
                    unlink($ancienFichier);
                }
            }

            $logo = $nouveauNom;
        }

        $stmt = $pdo->prepare("
            UPDATE parametres_ecole
            SET nom_ecole = ?,
                slogan = ?,
                adresse = ?,
                telephone = ?,
                email = ?,
                logo = ?
            WHERE id = ?
        ");

        $stmt->execute([
            $nom,
            $slogan,
            $adresse,
            $telephone,
            $email,
            $logo,
            $parametres["id"]
        ]);

        $message = "Les informations de NOOR SALAM ont été enregistrées.";
        $typeMessage = "success";

    } catch (Throwable $e) {
        error_log("Erreur paramètres école : " . $e->getMessage());
        $message = $e->getMessage();
        $typeMessage = "danger";
    }
}

/* Récupération des paramètres */
$stmt = $pdo->query("
    SELECT *
    FROM parametres_ecole
    ORDER BY id ASC
    LIMIT 1
");

$ecole = $stmt->fetch(PDO::FETCH_ASSOC);

$logoUrl = !empty($ecole["logo"])
    ? "../uploads/ecole/" . rawurlencode(basename($ecole["logo"]))
    : null;
?>

<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <title>Paramètres - NOOR SALAM</title>

    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css"
          rel="stylesheet">

    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.css"
          rel="stylesheet">

    <style>
        body {
            background: #f4f6f9;
            font-family: Arial, sans-serif;
        }

        .navbar {
            background: #123b2a;
        }

        .navbar-brand {
            font-weight: bold;
            color: white;
        }

        .page-container {
            max-width: 1100px;
            margin: 35px auto;
        }

        .main-card {
            border: none;
            border-radius: 15px;
            box-shadow: 0 4px 20px rgba(0,0,0,.06);
        }

        .section-title {
            color: #123b2a;
            font-weight: bold;
        }

        .form-control {
            padding: 11px;
            border-radius: 8px;
        }

        .btn-save {
            background: #123b2a;
            color: white;
            padding: 12px 25px;
            border-radius: 8px;
        }

        .btn-save:hover {
            background: #19583d;
            color: white;
        }

        .logo-preview {
            width: 140px;
            height: 140px;
            object-fit: contain;
            border: 1px solid #ddd;
            border-radius: 12px;
            padding: 10px;
            background: white;
        }

        .school-name {
            color: #123b2a;
            font-weight: 800;
            letter-spacing: 1px;
        }
    </style>
</head>

<body>

<nav class="navbar navbar-expand-lg navbar-dark">
    <div class="container-fluid px-4">
        <a class="navbar-brand" href="dashboard.php">
            <i class="bi bi-mortarboard-fill"></i>
            NOOR SALAM
        </a>

        <div class="d-flex gap-2">
            <a href="dashboard.php" class="btn btn-outline-light btn-sm">
                <i class="bi bi-speedometer2"></i> Tableau de bord
            </a>

            <a href="../auth/logout.php" class="btn btn-danger btn-sm">
                <i class="bi bi-box-arrow-right"></i> Déconnexion
            </a>
        </div>
    </div>
</nav>

<div class="container page-container">

    <div class="mb-4">
        <h3 class="fw-bold">
            <i class="bi bi-gear-fill"></i>
            Paramètres de l'établissement
        </h3>

        <p class="text-muted">
            Gérez les informations officielles de votre établissement scolaire.
        </p>
    </div>

    <?php if ($message !== ""): ?>
        <div class="alert alert-<?= h($typeMessage) ?> alert-dismissible fade show">
            <?= h($message) ?>
            <button type="button" class="btn-close"
                    data-bs-dismiss="alert"></button>
        </div>
    <?php endif; ?>

    <div class="card main-card">
        <div class="card-body p-4 p-md-5">

            <div class="text-center mb-4">
                <?php if ($logoUrl): ?>
                    <img src="<?= h($logoUrl) ?>"
                         alt="Logo de NOOR SALAM"
                         class="logo-preview mb-3">
                <?php else: ?>
                    <div class="mb-3">
                        <i class="bi bi-mortarboard-fill"
                           style="font-size:75px;color:#123b2a;"></i>
                    </div>
                <?php endif; ?>

                <h3 class="school-name">
                    <?= h($ecole["nom_ecole"]) ?>
                </h3>

                <p class="text-muted">
                    <?= h($ecole["slogan"]) ?>
                </p>
            </div>

            <hr>

            <form method="POST" enctype="multipart/form-data">

                <input type="hidden" name="csrf_token"
                       value="<?= h($_SESSION["csrf_parametres"]) ?>">

                <h5 class="section-title mb-3">
                    <i class="bi bi-building"></i>
                    Informations générales
                </h5>

                <div class="row g-3">

                    <div class="col-md-6">
                        <label class="form-label fw-semibold">
                            Nom de l'établissement *
                        </label>

                        <input type="text"
                               name="nom_ecole"
                               class="form-control"
                               value="<?= h($ecole["nom_ecole"]) ?>"
                               maxlength="150"
                               required>
                    </div>

                    <div class="col-md-6">
                        <label class="form-label fw-semibold">
                            Slogan
                        </label>

                        <input type="text"
                               name="slogan"
                               class="form-control"
                               value="<?= h($ecole["slogan"]) ?>"
                               maxlength="255">
                    </div>

                    <div class="col-12">
                        <label class="form-label fw-semibold">
                            Adresse de l'établissement
                        </label>

                        <textarea name="adresse"
                                  class="form-control"
                                  rows="3"><?= h($ecole["adresse"]) ?></textarea>
                    </div>

                    <div class="col-md-6">
                        <label class="form-label fw-semibold">
                            Téléphone
                        </label>

                        <input type="text"
                               name="telephone"
                               class="form-control"
                               value="<?= h($ecole["telephone"]) ?>"
                               maxlength="30"
                               placeholder="Ex : 70 00 00 00">
                    </div>

                    <div class="col-md-6">
                        <label class="form-label fw-semibold">
                            Adresse e-mail
                        </label>

                        <input type="email"
                               name="email"
                               class="form-control"
                               value="<?= h($ecole["email"]) ?>"
                               maxlength="150"
                               placeholder="Ex : contact@noorsalam.com">
                    </div>

                </div>

                <hr class="my-4">

                <h5 class="section-title mb-3">
                    <i class="bi bi-image"></i>
                    Logo de l'établissement
                </h5>

                <div class="mb-3">
                    <label class="form-label fw-semibold">
                        Sélectionner le logo
                    </label>

                    <input type="file"
                           name="logo"
                           class="form-control"
                           accept=".jpg,.jpeg,.png,.webp">

                    <small class="text-muted">
                        Formats autorisés : JPG, PNG et WEBP.
                        Taille maximale : 2 Mo.
                    </small>
                </div>

                <div class="d-flex justify-content-end gap-2 mt-4">
                    <a href="dashboard.php"
                       class="btn btn-secondary">
                        <i class="bi bi-arrow-left"></i>
                        Retour
                    </a>

                    <button type="submit" class="btn btn-save">
                        <i class="bi bi-check-circle-fill"></i>
                        Enregistrer les paramètres
                    </button>
                </div>

            </form>
        </div>
    </div>

    <p class="text-center text-muted mt-4">
        © <?= date("Y") ?> NOOR SALAM - Gestion scolaire
    </p>

</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>

</body>
</html>
