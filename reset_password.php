<?php
require_once 'config/security.php';
require_once 'config/db.php';
require_once 'config/email_service.php';

require_guest();

$erreur = '';
$message = '';

// Vérification via session (après validation du code 6 chiffres)
$resetRow = null;
$email    = '';

if (!empty($_SESSION['reset_verified_user_id']) && !empty($_SESSION['reset_verified_email'])) {
    $email = $_SESSION['reset_verified_email'];
    try {
        $stmt = $pdo->prepare("SELECT pr.*, u.nom FROM password_resets pr JOIN users u ON u.id = pr.user_id WHERE pr.id = ? AND pr.used_at IS NULL AND pr.expires_at >= NOW() LIMIT 1");
        $stmt->execute([$_SESSION['reset_verified_row_id']]);
        $resetRow = $stmt->fetch() ?: null;
    } catch (Throwable $e) {
        $resetRow = null;
    }
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verify_csrf_or_fail($erreur)) {
        $password = '';
        $confirm = '';
    } else {
        $password = $_POST['password'] ?? '';
        $confirm = $_POST['confirm'] ?? '';

        if (!$resetRow) {
            $erreur = 'Lien invalide ou expire. Veuillez refaire une demande.';
        } elseif (strlen($password) < 6) {
            $erreur = 'Le mot de passe doit contenir au moins 6 caracteres.';
        } elseif ($password !== $confirm) {
            $erreur = 'Les mots de passe ne correspondent pas.';
        } else {
            $hash = password_hash($password, PASSWORD_DEFAULT);

            $pdo->beginTransaction();
            try {
                $pdo->prepare("UPDATE users SET password = ? WHERE id = ?")->execute([$hash, $resetRow['user_id']]);
                $pdo->prepare("UPDATE password_resets SET used_at = NOW() WHERE id = ?")->execute([$resetRow['id']]);
                $pdo->prepare("UPDATE password_resets SET used_at = NOW() WHERE user_id = ? AND used_at IS NULL")->execute([$resetRow['user_id']]);
                $pdo->commit();
            } catch (Throwable $e) {
                $pdo->rollBack();
                $erreur = 'Une erreur est survenue. Veuillez reessayer.';
            }

            if (!$erreur) {
                // Vider la session de reset
                unset($_SESSION['reset_verified_user_id'], $_SESSION['reset_verified_email'], $_SESSION['reset_verified_row_id']);
                $html = build_password_changed_email_html($resetRow['nom']);
                send_app_email($pdo, $email, 'Mot de passe modifié', $html, 'password_reset_success');
                $message = 'Votre mot de passe a été réinitialisé. Vous pouvez maintenant vous connecter.';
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
    <title>Reinitialiser mon mot de passe — CFTP-L2C</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.0/font/bootstrap-icons.css" rel="stylesheet">
</head>
<body class="bg-light">
<div class="container py-5" style="max-width: 520px;">
    <div class="card shadow-sm border-0 rounded-4">
        <div class="card-body p-4 p-md-5">
            <h4 class="fw-bold mb-2">Reinitialisation</h4>
            <p class="text-muted mb-4">Choisissez un nouveau mot de passe securise.</p>

            <?php if ($message): ?>
                <div class="alert alert-success"><?= htmlspecialchars($message) ?></div>
                <a href="/daniel/project/login.php" class="btn btn-primary w-100">Aller a la connexion</a>
            <?php else: ?>

                <?php if ($erreur): ?>
                    <div class="alert alert-danger"><?= htmlspecialchars($erreur) ?></div>
                <?php endif; ?>

                <?php if (!$resetRow): ?>
                    <div class="alert alert-warning">Lien invalide ou expire. Veuillez demander un nouveau lien.</div>
                    <a href="/daniel/project/forgot_password.php" class="btn btn-outline-primary w-100">Demander un nouveau lien</a>
                <?php else: ?>
                    <form method="POST">
                        <?= csrf_input() ?>
                        <input type="hidden" name="email" value="<?= htmlspecialchars($email) ?>">
                        <input type="hidden" name="token" value="<?= htmlspecialchars($token) ?>">

                        <div class="mb-3">
                            <label class="form-label">Nouveau mot de passe</label>
                            <input type="password" name="password" class="form-control" minlength="6" required>
                        </div>
                        <div class="mb-4">
                            <label class="form-label">Confirmer le mot de passe</label>
                            <input type="password" name="confirm" class="form-control" minlength="6" required>
                        </div>
                        <button type="submit" class="btn btn-primary w-100">
                            <i class="bi bi-shield-check me-1"></i> Mettre a jour
                        </button>
                    </form>
                <?php endif; ?>
            <?php endif; ?>

            <div class="text-center mt-4">
                <a href="/daniel/project/login.php" class="text-decoration-none">Retour a la connexion</a>
            </div>
        </div>
    </div>
</div>
</body>
</html>
