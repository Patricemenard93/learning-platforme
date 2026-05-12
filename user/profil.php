<?php
require_once '../config/security.php';
require_once '../config/db.php';
require_once '../config/email_service.php';

require_role('user');

$user_id = $_SESSION['user_id'];
$message = '';
$erreur  = '';

// Charger les infos actuelles
$stmt = $pdo->prepare("SELECT * FROM users WHERE id = ?");
$stmt->execute([$user_id]);
$user = $stmt->fetch();

// Mise à jour du profil
if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['action'])) {
    if (!verify_csrf_or_fail($erreur)) {
        // Erreur CSRF
    } else {

    if ($_POST['action'] == 'profil') {
        $nom   = trim($_POST['nom'] ?? '');
        $email = trim($_POST['email'] ?? '');

        if (empty($nom) || empty($email)) {
            $erreur = 'Nom et email sont obligatoires.';
        } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $erreur = 'Adresse email invalide.';
        } else {
            // Vérifier que l'email n'est pas déjà pris
            $check = $pdo->prepare("SELECT id FROM users WHERE email = ? AND id != ?");
            $check->execute([$email, $user_id]);
            if ($check->fetch()) {
                $erreur = 'Cet email est déjà utilisé par un autre compte.';
            } else {
                $stmt = $pdo->prepare("UPDATE users SET nom=?, email=? WHERE id=?");
                $stmt->execute([$nom, $email, $user_id]);
                $_SESSION['nom'] = $nom;
                $user['nom']     = $nom;
                $user['email']   = $email;
                $message = 'Profil mis à jour avec succès.';
            }
        }
    }

    if ($_POST['action'] == 'password') {
        $ancien    = $_POST['ancien'] ?? '';
        $nouveau   = $_POST['nouveau'] ?? '';
        $confirmer = $_POST['confirmer'] ?? '';

        if (empty($ancien) || empty($nouveau)) {
            $erreur = 'Tous les champs sont obligatoires.';
        } elseif (!password_verify($ancien, $user['password'])) {
            $erreur = 'L\'ancien mot de passe est incorrect.';
        } elseif (strlen($nouveau) < 6) {
            $erreur = 'Le nouveau mot de passe doit contenir au moins 6 caractères.';
        } elseif ($nouveau !== $confirmer) {
            $erreur = 'Les nouveaux mots de passe ne correspondent pas.';
        } else {
            $hash = password_hash($nouveau, PASSWORD_DEFAULT);
            $pdo->prepare("UPDATE users SET password = ? WHERE id = ?")->execute([$hash, $user_id]);
            $message = 'Mot de passe modifié avec succès.';
            $html = build_password_changed_email_html($user['nom']);
            send_app_email($pdo, $user['email'], 'Mot de passe modifie', $html, 'profile_password_change');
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
    <title>Mon profil — CFTP-L2C</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.0/font/bootstrap-icons.css" rel="stylesheet">
    <link href="/daniel/project/assets/css/style.css" rel="stylesheet">
</head>
<body>

<?php include '../user/sidebar.php'; ?>

<div class="main-content">
    <div class="topbar">
        <div class="d-flex align-items-center gap-3">
            <button class="sidebar-toggle" onclick="toggleSidebar()"><i class="bi bi-list"></i></button>
            <h6 class="mb-0">Mon profil</h6>
        </div>
    </div>

    <div class="page-body">

        <?php if ($message): ?>
            <div class="alert alert-success"><i class="bi bi-check-circle me-2"></i><?= htmlspecialchars($message) ?></div>
        <?php endif; ?>
        <?php if ($erreur): ?>
            <div class="alert alert-danger"><i class="bi bi-exclamation-circle me-2"></i><?= htmlspecialchars($erreur) ?></div>
        <?php endif; ?>

        <!-- En-tête profil -->
        <div class="card mb-4">
            <div class="card-body d-flex align-items-center gap-4 py-4">
                <div class="user-avatar" style="width:70px;height:70px;font-size:1.8rem;border-radius:16px;">
                    <?= strtoupper(substr($user['nom'], 0, 1)) ?>
                </div>
                <div>
                    <h5 class="mb-1 fw-bold"><?= htmlspecialchars($user['nom']) ?></h5>
                    <p class="mb-1 text-muted"><?= htmlspecialchars($user['email']) ?></p>
                    <span class="badge-status badge-user">Apprenant</span>
                </div>
            </div>
        </div>

        <div class="row g-3">
            <!-- Modifier le profil -->
            <div class="col-lg-6">
                <div class="card">
                    <div class="card-header">
                        <i class="bi bi-person-gear me-2 text-primary"></i>Informations personnelles
                    </div>
                    <div class="card-body">
                        <form method="POST">
                            <?= csrf_input() ?>
                            <input type="hidden" name="action" value="profil">
                            <div class="mb-3">
                                <label class="form-label">Nom complet</label>
                                <input type="text" name="nom" class="form-control"
                                       value="<?= htmlspecialchars($user['nom']) ?>" required>
                            </div>
                            <div class="mb-4">
                                <label class="form-label">Adresse email</label>
                                <input type="email" name="email" class="form-control"
                                       value="<?= htmlspecialchars($user['email']) ?>" required>
                            </div>
                            <button type="submit" class="btn btn-primary">
                                <i class="bi bi-save me-1"></i> Enregistrer
                            </button>
                        </form>
                    </div>
                </div>
            </div>

            <!-- Changer mot de passe -->
            <div class="col-lg-6">
                <div class="card">
                    <div class="card-header">
                        <i class="bi bi-shield-lock me-2 text-primary"></i>Changer le mot de passe
                    </div>
                    <div class="card-body">
                        <form method="POST">
                            <?= csrf_input() ?>
                            <input type="hidden" name="action" value="password">
                            <div class="mb-3">
                                <label class="form-label">Mot de passe actuel</label>
                                <input type="password" name="ancien" class="form-control" required>
                            </div>
                            <div class="mb-3">
                                <label class="form-label">Nouveau mot de passe</label>
                                <input type="password" name="nouveau" class="form-control"
                                       placeholder="Minimum 6 caractères" required>
                            </div>
                            <div class="mb-4">
                                <label class="form-label">Confirmer le nouveau mot de passe</label>
                                <input type="password" name="confirmer" class="form-control" required>
                            </div>
                            <button type="submit" class="btn btn-outline-primary">
                                <i class="bi bi-lock me-1"></i> Modifier le mot de passe
                            </button>
                        </form>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
<script>
function toggleSidebar() {
    document.getElementById('sidebar').classList.toggle('show');
}
</script>
</body>
</html>
