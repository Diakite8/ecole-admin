
<?php

/**
 * =========================================================
 * IDENTITE DE L'ETABLISSEMENT
 * Projet : Gestion des paiements scolaires
 * Etablissement : NOOR SALAM
 * =========================================================
 */

// Valeurs par défaut
$ecole = [
    'nom_ecole' => 'NOOR SALAM',
    'slogan' => 'Application de gestion scolaire et financière',
    'adresse' => '',
    'telephone' => '',
    'email' => '',
    'logo' => ''
];

// Vérifier que la connexion PDO existe
if (isset($pdo)) {

    try {

        $requete = $pdo->query("
            SELECT
                nom_ecole,
                slogan,
                adresse,
                telephone,
                email,
                logo
            FROM parametres_ecole
            LIMIT 1
        ");

        $parametres = $requete->fetch(PDO::FETCH_ASSOC);

        if ($parametres) {

            foreach ($ecole as $cle => $valeur) {

                if (
                    isset($parametres[$cle]) &&
                    trim((string)$parametres[$cle]) !== ''
                ) {
                    $ecole[$cle] = $parametres[$cle];
                }
            }
        }

    } catch (PDOException $e) {

        // En cas d'erreur, conserver les valeurs par défaut.
    }
}

// Variables communes utilisables dans les trois pages
$ecoleNom = $ecole['nom_ecole'];
$ecoleSlogan = $ecole['slogan'];
$ecoleAdresse = $ecole['adresse'];
$ecoleTelephone = $ecole['telephone'];
$ecoleEmail = $ecole['email'];


// Vérification du logo
$ecoleLogo = '';
$ecoleLogoUrl = '';

if (!empty($ecole['logo'])) {

    $fichierLogo = basename($ecole['logo']);

    $cheminLogo = dirname(__DIR__)
        . '/uploads/ecole/'
        . $fichierLogo;

    if (is_file($cheminLogo)) {

        $ecoleLogo = $cheminLogo;

        $ecoleLogoUrl = '../uploads/ecole/'
            . rawurlencode($fichierLogo);
    }
}

