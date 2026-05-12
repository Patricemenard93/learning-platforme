<?php
require_once '../config/security.php';
require_once '../config/db.php';
require_once '../config/email_service.php';

require_role('admin');

$message = '';
$erreur  = '';

// Ajout d'une notification
if ($_SERVER['REQUEST_METHOD'] == 'POST' && !isset($_POST['action'])) {
    if (!verify_csrf_or_fail($erreur)) {
        // Erreur CSRF
    } else {
    $msg = trim($_POST['message'] ?? '');
    $sendEmail = isset($_POST['send_email']) ? 1 : 0;
    if (empty($msg)) {
        $erreur = 'Le message est obligatoire.';
    } else {
        $stmt = $pdo->prepare("INSERT INTO notifications (message) VALUES (?)");
        $stmt->execute([$msg]);

        if ($sendEmail) {
            $users = $pdo->query("SELECT nom, email FROM users WHERE role = 'user'")->fetchAll();
            $sentCount = 0;
            $failedCount = 0;

            foreach ($users as $u) {
                $safeNom = htmlspecialchars($u['nom'], ENT_QUOTES, 'UTF-8');
                $safeMsg = nl2br(htmlspecialchars($msg, ENT_QUOTES, 'UTF-8'));
                $html = "
                    <div style='font-family:Arial,sans-serif;font-size:14px;color:#1f2937;line-height:1.6;'>
                        <p>Bonjour {$safeNom},</p>
                        <p>Vous avez recu une nouvelle notification de la plateforme :</p>
                        <p style='padding:10px;background:#f5f7fb;border-left:4px solid #2471d9;'>{$safeMsg}</p>
                    </div>
                ";

                $ok = send_app_email($pdo, $u['email'], 'Nouvelle notification', $html, 'admin_notification');
                if ($ok) {
                    $sentCount++;
                } else {
                    $failedCount++;
                }
            }

            $message = "Notification enregistree. Emails envoyes: {$sentCount}, echecs: {$failedCount}.";
        } else {
            $message = 'Notification envoyee sur la plateforme (sans email).';
        }
    }
    }
}

// Suppression
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'supprimer') {
    if (!verify_csrf_or_fail($erreur)) {
        // Erreur CSRF
    } else {
    $id = (int)($_POST['id'] ?? 0);
    $pdo->prepare("DELETE FROM notifications WHERE id = ?")->execute([$id]);
    $message = 'Notification supprimée.';
    }
}

// Liste des notifications
$notifications = $pdo->query("SELECT * FROM notifications ORDER BY date DESC")->fetchAll();
?>
<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Notifications — Admin CFTP-L2C</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.0/font/bootstrap-icons.css" rel="stylesheet">
    <link href="/daniel/project/assets/css/style.css" rel="stylesheet">
</head>
<body>

<?php include '../admin/sidebar.php'; ?>

<div class="main-content">
    <div class="topbar">
        <div class="d-flex align-items-center gap-3">
            <button class="sidebar-toggle" onclick="toggleSidebar()"><i class="bi bi-list"></i></button>
            <h6 class="mb-0">Notifications globales</h6>
        </div>
    </div>

    <div class="page-body">

        <?php if ($message): ?>
            <div class="alert alert-success"><i class="bi bi-check-circle me-2"></i><?= htmlspecialchars($message) ?></div>
        <?php endif; ?>
        <?php if ($erreur): ?>
            <div class="alert alert-danger"><i class="bi bi-exclamation-circle me-2"></i><?= htmlspecialchars($erreur) ?></div>
        <?php endif; ?>

        <div class="row g-3">
            <!-- Formulaire d'envoi -->
            <div class="col-lg-4">
                <div class="card">
                    <div class="card-header">
                        <i class="bi bi-send me-2 text-primary"></i>Envoyer un message
                    </div>
                    <div class="card-body">
                        <p class="text-muted" style="font-size:0.83rem;">
                            Ce message sera visible par tous les apprenants connectés.
                        </p>
                        <form method="POST">
                            <?= csrf_input() ?>
                            <div class="mb-3">
                                <label class="form-label">Message</label>
                                <textarea name="message" class="form-control" rows="5"
                                          placeholder="Saisissez votre message ici..." required></textarea>
                            </div>
                            <div class="form-check mb-3">
                                <input class="form-check-input" type="checkbox" name="send_email" id="send_email" checked>
                                <label class="form-check-label" for="send_email">
                                    Envoyer aussi par email a tous les apprenants
                                </label>
                            </div>
                            <button type="submit" class="btn btn-primary w-100">
                                <i class="bi bi-send me-1"></i> Envoyer
                            </button>
                        </form>
                    </div>
                </div>
            </div>

            <!-- Liste des notifications -->
            <div class="col-lg-8">
                <div class="card">
                    <div class="card-header">
                        <i class="bi bi-bell me-2 text-primary"></i>Historique (<?= count($notifications) ?>)
                    </div>
                    <div class="card-body">
                        <?php if (empty($notifications)): ?>
                            <p class="text-muted text-center py-3">Aucune notification pour le moment.</p>
                        <?php else: ?>
                        <?php foreach ($notifications as $n): ?>
                            <div class="notification-item">
                                <div class="notif-icon">
                                    <i class="bi bi-megaphone"></i>
                                </div>
                                <div class="flex-grow-1">
                                    <p class="mb-1" style="font-size:0.88rem;"><?= htmlspecialchars($n['message']) ?></p>
                                    <small class="text-muted">
                                        <i class="bi bi-clock me-1"></i>
                                        <?= date('d/m/Y à H:i', strtotime($n['date'])) ?>
                                    </small>
                                </div>
                                <div>
                                    <form method="POST" class="d-inline" onsubmit="return confirm('Supprimer cette notification ?')">
                                        <?= csrf_input() ?>
                                        <input type="hidden" name="action" value="supprimer">
                                        <input type="hidden" name="id" value="<?= $n['id'] ?>">
                                        <button type="submit" class="btn btn-sm btn-outline-danger">
                                            <i class="bi bi-trash"></i>
                                        </button>
                                    </form>
                                </div>
                            </div>
                        <?php endforeach; ?>
                        <?php endif; ?>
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
