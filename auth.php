
<?php

// Démarrer la session si elle n'est pas déjà démarrée
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

/**
 * Vérifier si l'utilisateur est connecté
 */
function estConnecte()
{
    return isset($_SESSION['utilisateur_id']);
}

/**
 * Exiger une connexion
 */
function exigerConnexion()
{
    if (!estConnecte()) {
        header("Location: ../auth/login.php");
        exit;
    }
}

/**
 * Vérifier si l'utilisateur possède un rôle précis
 */
function exigerRole($role)
{
    exigerConnexion();

    if (
        !isset($_SESSION['role']) ||
        $_SESSION['role'] !== $role
    ) {
        http_response_code(403);

        echo "<h1>Accès refusé</h1>";
        echo "<p>Vous n'avez pas l'autorisation d'accéder à cette page.</p>";

        exit;
    }
}

/**
 * Autoriser plusieurs rôles
 */
function exigerUnDesRoles($rolesAutorises)
{
    exigerConnexion();

    if (
        !isset($_SESSION['role']) ||
        !in_array($_SESSION['role'], $rolesAutorises, true)
    ) {
        http_response_code(403);

        echo "<h1>Accès refusé</h1>";
        echo "<p>Vous n'avez pas l'autorisation d'accéder à cette page.</p>";

        exit;
    }
}

/**
 * Vérifier le rôle de l'utilisateur connecté
 */
function estAdministrateur()
{
    return estConnecte()
        && isset($_SESSION['role'])
        && $_SESSION['role'] === 'administrateur';
}

function estComptable()
{
    return estConnecte()
        && isset($_SESSION['role'])
        && $_SESSION['role'] === 'comptable';
}

function estSecretaire()
{
    return estConnecte()
        && isset($_SESSION['role'])
        && $_SESSION['role'] === 'secretaire';
}
