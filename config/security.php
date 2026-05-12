<?php
/**
 * CFTP-L2C — Sécurité centralisée
 * ─────────────────────────────────────────────────────────────────────────────
 * • Gestion des sessions sécurisées (httponly, samesite, secure)
 * • Tokens CSRF
 * • En-têtes de sécurité HTTP
 * • Rate-limiting login (anti brute-force)
 * • Contrôle des rôles
 * ─────────────────────────────────────────────────────────────────────────────
 */

// ── CONFIGURATION SESSION SÉCURISÉE ──────────────────────────────────────────
$isHttps = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
        || (($_SERVER['SERVER_PORT'] ?? 80) == 443);

ini_set('session.use_strict_mode',       '1');
ini_set('session.use_only_cookies',       '1');
ini_set('session.cookie_httponly',        '1');
ini_set('session.cookie_samesite',       'Strict');
ini_set('session.cookie_secure',          $isHttps ? '1' : '0');
ini_set('session.gc_maxlifetime',        '7200');  // 2h
ini_set('session.sid_length',            '48');
ini_set('session.sid_bits_per_character','6');

session_name('CFTP_SESSID');
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

// Régénérer l'ID de session après connexion (défense contre la fixation)
if (!isset($_SESSION['_initiated'])) {
    session_regenerate_id(true);
    $_SESSION['_initiated'] = true;
}

// ── EN-TÊTES DE SÉCURITÉ HTTP ─────────────────────────────────────────────────
// Appelé automatiquement — ne pas le rappeler manuellement sauf besoin spécifique.
function send_security_headers(): void {
    if (headers_sent()) return;

    // Empêche l'inférence du type MIME
    header('X-Content-Type-Options: nosniff');

    // Empêche l'intégration dans un <iframe> étranger
    header('X-Frame-Options: SAMEORIGIN');

    // Protection XSS basique (navigateurs anciens)
    header('X-XSS-Protection: 1; mode=block');

    // Referrer limité lors du changement d'origine
    header('Referrer-Policy: strict-origin-when-cross-origin');

    // Désactive les APIs matérielles non utilisées
    header('Permissions-Policy: camera=(), microphone=(), geolocation=(), payment=()');

    // HSTS : force HTTPS pour 1 an (activer une fois le certificat SSL stable)
    // header('Strict-Transport-Security: max-age=31536000; includeSubDomains; preload');

    // ⚠️  CSP DÉSACTIVÉ — le serveur Hostinger envoie déjà son propre header CSP.
    // Combiner deux CSP bloque les scripts inline et casse Bootstrap + playVideo.
    // À réactiver uniquement après audit complet des headers serveur.
    // header("Content-Security-Policy: ...");

    // Supprime les en-têtes révélant la technologie serveur
    header_remove('X-Powered-By');
    header_remove('Server');
}

// Appel automatique à chaque chargement de page
send_security_headers();

// ── CSRF ──────────────────────────────────────────────────────────────────────
function csrf_token(): string {
    if (empty($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf_token'];
}

function csrf_input(): string {
    return '<input type="hidden" name="csrf_token" value="' . htmlspecialchars(csrf_token()) . '">';
}

function verify_csrf(): bool {
    $token = $_POST['csrf_token'] ?? '';
    if (!$token) return false;
    return isset($_SESSION['csrf_token']) && hash_equals($_SESSION['csrf_token'], $token);
}

function verify_csrf_or_fail(?string &$error = null): bool {
    if (!verify_csrf()) {
        $error = 'Session expirée, veuillez réessayer.';
        return false;
    }
    return true;
}

// ── RATE-LIMITING LOGIN (anti brute-force) ───────────────────────────────────
// 5 tentatives max par tranche de 15 minutes, par adresse email.
define('LOGIN_MAX_ATTEMPTS', 5);
define('LOGIN_WINDOW_SEC',   15 * 60); // 15 minutes

function check_login_rate_limit(string $email): bool {
    $key = 'rl_' . hash('sha256', strtolower(trim($email)));

    if (!isset($_SESSION[$key])) {
        $_SESSION[$key] = ['n' => 0, 't' => time()];
    }

    $d = &$_SESSION[$key];

    // Réinitialise la fenêtre si elle a expiré
    if (time() - $d['t'] > LOGIN_WINDOW_SEC) {
        $d = ['n' => 0, 't' => time()];
    }

    if ($d['n'] >= LOGIN_MAX_ATTEMPTS) {
        return false; // bloqué
    }

    $d['n']++;
    return true;
}

function reset_login_rate_limit(string $email): void {
    $key = 'rl_' . hash('sha256', strtolower(trim($email)));
    unset($_SESSION[$key]);
}

function login_rate_limit_remaining(string $email): int {
    $key = 'rl_' . hash('sha256', strtolower(trim($email)));
    if (!isset($_SESSION[$key])) return LOGIN_WINDOW_SEC;
    $d = $_SESSION[$key];
    if (time() - $d['t'] > LOGIN_WINDOW_SEC) return 0;
    return LOGIN_WINDOW_SEC - (time() - $d['t']);
}

// ── FLASH MESSAGES ────────────────────────────────────────────────────────────
function flash_set(string $key, string $msg): void {
    $_SESSION['flash'][$key] = $msg;
}

function flash_get(string $key): ?string {
    $msg = $_SESSION['flash'][$key] ?? null;
    unset($_SESSION['flash'][$key]);
    return $msg;
}

// ── CONTRÔLE DES RÔLES ───────────────────────────────────────────────────────
function require_role(string $role): void {
    if (!isset($_SESSION['user_id']) || ($_SESSION['role'] ?? '') !== $role) {
        header('Location: /daniel/project/login.php');
        exit;
    }
    // Vérifie que la session n'a pas été détournée (IP + User-Agent)
    $fingerprint = hash('sha256', ($_SERVER['HTTP_USER_AGENT'] ?? '') . ($_SERVER['HTTP_ACCEPT_LANGUAGE'] ?? ''));
    if (isset($_SESSION['_fp']) && $_SESSION['_fp'] !== $fingerprint) {
        // Empreinte différente → session compromise → déconnexion
        session_destroy();
        header('Location: /daniel/project/login.php?err=session');
        exit;
    }
    $_SESSION['_fp'] = $fingerprint;
}

function require_guest(): void {
    if (isset($_SESSION['user_id'])) {
        $url = ($_SESSION['role'] === 'admin')
            ? '/daniel/project/admin/dashboard.php'
            : '/daniel/project/user/dashboard.php';
        header('Location: ' . $url);
        exit;
    }
}

// ── HELPERS ───────────────────────────────────────────────────────────────────
function app_base_url(): string {
    $scheme = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http';
    $host   = $_SERVER['HTTP_HOST'] ?? 'cftpl2clab.com';
    return $scheme . '://' . $host . '/daniel/project';
}

/**
 * Nettoie une chaîne pour un affichage sécurisé (protection XSS).
 */
function e(string $str): string {
    return htmlspecialchars($str, ENT_QUOTES | ENT_HTML5, 'UTF-8');
}

/**
 * Valide et nettoie un entier venant de l'utilisateur.
 */
function clean_int(mixed $v, int $default = 0): int {
    $n = filter_var($v, FILTER_VALIDATE_INT);
    return $n === false ? $default : (int)$n;
}
