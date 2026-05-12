<?php
require_once 'config/security.php';
require_once 'config/db.php';
require_once 'config/email_service.php';

require_guest();

$erreur  = '';
$message = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verify_csrf_or_fail($erreur)) {
        // CSRF invalide
    } else {
        $email = trim($_POST['email'] ?? '');

        if (empty($email) || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $erreur = 'Veuillez saisir une adresse email valide.';
        } else {
            try {
                $stmt = $pdo->prepare("SELECT id, nom, email FROM users WHERE email = ? LIMIT 1");
                $stmt->execute([$email]);
                $user = $stmt->fetch();

                if ($user) {
                    // Générer un code à 6 chiffres
                    $code     = str_pad(random_int(0, 999999), 6, '0', STR_PAD_LEFT);
                    $codeHash = hash('sha256', $code);
                    $expires  = date('Y-m-d H:i:s', time() + 900); // 15 minutes
                    $ip       = $_SERVER['REMOTE_ADDR'] ?? null;
                    $ua       = substr($_SERVER['HTTP_USER_AGENT'] ?? '', 0, 255);

                    // Invalider les anciens codes
                    $pdo->prepare("UPDATE password_resets SET used_at = NOW() WHERE user_id = ? AND used_at IS NULL")
                        ->execute([$user['id']]);

                    // Insérer le nouveau code
                    $pdo->prepare("INSERT INTO password_resets (user_id, email, token_hash, expires_at, requested_ip, user_agent) VALUES (?,?,?,?,?,?)")
                        ->execute([$user['id'], $user['email'], $codeHash, $expires, $ip, $ua]);

                    // Envoyer l'email avec le code
                    $html = build_reset_email_html($user['nom'], $code);
                    send_app_email($pdo, $user['email'], 'Code de réinitialisation', $html, 'password_reset_request');
                }

                // Toujours rediriger vers la page de vérification (sécurité : ne pas révéler si l'email existe)
                header('Location: /daniel/project/verify_reset_code.php?email=' . urlencode($email));
                exit;

            } catch (Throwable $e) {
                $erreur = 'Une erreur est survenue. Veuillez réessayer.';
            }
        }
    }
}
?>
<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Mot de passe oublié — CFTP-L2C</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.0/font/bootstrap-icons.css" rel="stylesheet">
    <style>
        * { box-sizing: border-box; margin: 0; padding: 0; }
        body { font-family: 'Segoe UI', sans-serif; min-height: 100vh; background: #f0f4f8; display: flex; align-items: center; justify-content: center; padding: 24px; }
        .card-wrap { background: #fff; border-radius: 20px; box-shadow: 0 20px 60px rgba(0,0,0,0.10); padding: 48px 44px; max-width: 460px; width: 100%; }
        .icon-box { width: 64px; height: 64px; background: linear-gradient(135deg,#fef3c7,#fde68a); border-radius: 16px; display: flex; align-items: center; justify-content: center; font-size: 28px; margin: 0 auto 24px; }
        h2 { font-size: 1.7rem; font-weight: 800; color: #0f172a; text-align: center; margin-bottom: 8px; }
        .subtitle { color: #64748b; font-size: 0.9rem; text-align: center; margin-bottom: 32px; }
        label { font-size: 0.8rem; font-weight: 700; color: #475569; text-transform: uppercase; letter-spacing: 0.5px; display: block; margin-bottom: 7px; }
        .input-wrap { position: relative; margin-bottom: 20px; }
        .input-wrap input { width: 100%; padding: 13px 14px 13px 42px; border: 1.5px solid #e2e8f0; border-radius: 10px; font-size: 0.9rem; color: #0f172a; outline: none; transition: border-color .2s, box-shadow .2s; }
        .input-wrap input:focus { border-color: #3b82f6; box-shadow: 0 0 0 4px rgba(59,130,246,.12); }
        .input-icon { position: absolute; left: 14px; top: 50%; transform: translateY(-50%); color: #94a3b8; font-size: 1rem; }
        .btn-submit { width: 100%; padding: 14px; background: linear-gradient(135deg,#3b82f6,#1d4ed8); border: none; border-radius: 10px; color: #fff; font-size: 0.95rem; font-weight: 700; cursor: pointer; box-shadow: 0 6px 20px rgba(59,130,246,.35); transition: all .3s; margin-top: 4px; }
        .btn-submit:hover { transform: translateY(-2px); box-shadow: 0 10px 28px rgba(59,130,246,.45); }
        .alert-err { background: #fef2f2; border-left: 4px solid #ef4444; border-radius: 10px; padding: 12px 16px; color: #991b1b; font-size: 0.85rem; margin-bottom: 20px; display: flex; align-items: center; gap: 8px; }
        .back-link { text-align: center; margin-top: 24px; font-size: 0.85rem; color: #64748b; }
        .back-link a { color: #3b82f6; font-weight: 600; text-decoration: none; }
    </style>
</head>
<body>
<div class="card-wrap">
    <div class="icon-box">🔐</div>
    <h2>Mot de passe oublié ?</h2>
    <p class="subtitle">Entrez votre email — nous vous enverrons un code à 6 chiffres</p>

    <?php if ($erreur): ?>
    <div class="alert-err"><i class="bi bi-exclamation-circle-fill"></i><?= htmlspecialchars($erreur) ?></div>
    <?php endif; ?>

    <form method="POST">
        <?= csrf_input() ?>
        <div class="input-wrap">
            <label>Adresse email</label>
            <input type="email" name="email" placeholder="votre@email.com"
                   value="<?= htmlspecialchars($_POST['email'] ?? '') ?>" required autocomplete="email">
            <i class="bi bi-envelope input-icon"></i>
        </div>
        <button type="submit" class="btn-submit">
            <i class="bi bi-send me-2"></i>Envoyer le code
        </button>
    </form>

    <div class="back-link">
        <a href="/daniel/project/login.php"><i class="bi bi-arrow-left me-1"></i>Retour à la connexion</a>
    </div>
</div>
</body>
</html>
