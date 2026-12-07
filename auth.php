<?php
/** authentification formateur : identifiants dans .env (ADMIN_USER, ADMIN_PASSWORD_HASH généré par password_hash) */

session_start(['cookie_httponly' => true, 'cookie_samesite' => 'Lax']);

function adminCredentials(): ?array
{
    $env = @parse_ini_file(__DIR__ . '/.env', false, INI_SCANNER_RAW);
    if (empty($env['ADMIN_USER']) || empty($env['ADMIN_PASSWORD_HASH'])) {
        return null;
    }
    return [$env['ADMIN_USER'], $env['ADMIN_PASSWORD_HASH']];
}

function isAdmin(): bool
{
    return !empty($_SESSION['is_admin']);
}

function login(string $user, string $password): bool
{
    $credentials = adminCredentials();
    // les deux vérifications s'exécutent toujours, pour ne pas révéler lequel est faux
    $valid = $credentials !== null
        & hash_equals($credentials[0] ?? '', $user)
        & password_verify($password, $credentials[1] ?? '');
    if (!$valid) {
        sleep(1);
        return false;
    }
    session_regenerate_id(true);
    $_SESSION['is_admin'] = true;
    return true;
}

function logout(): void
{
    $_SESSION = [];
    session_regenerate_id(true);
}
