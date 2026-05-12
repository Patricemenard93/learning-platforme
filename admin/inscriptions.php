<?php
require_once '../config/security.php';
require_once '../config/db.php';

require_role('admin');

$message = '';
$erreur = '';

// Suppression
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'supprimer') {
    if (!verify_csrf_or_fail($erreur)) {
        // Erreur CSRF
    } else {
    $id = (int)($_POST['id'] ?? 0);
    $pdo->prepare("DELETE FROM inscriptions WHERE id = ?")->execute([$id]);
    $message = 'Inscription supprimée.';
    }
}

// Changer statut
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'toggle_statut') {
    if (!verify_csrf_or_fail($erreur)) {
        // Erreur CSRF
    } else {
    $id = (int)($_POST['id'] ?? 0);
    $stmt = $pdo->prepare("SELECT statut FROM inscriptions WHERE id = ?");
    $stmt->execute([$id]);
    $insc = $stmt->fetch();
    if ($insc) {
        $nouveau = $insc['statut'] == 'en_cours' ? 'termine' : 'en_cours';
        $pdo->prepare("UPDATE inscriptions SET statut = ? WHERE id = ?")->execute([$nouveau, $id]);
        $message = 'Statut mis à jour.';
    }
    }
}

// Filtre par formation
$formation_id = (int)($_GET['formation_id'] ?? 0);

if ($formation_id > 0) {
    $stmt = $pdo->prepare("
        SELECT i.*, u.nom as user_nom, u.email, f.titre as formation_titre
        FROM inscriptions i
        JOIN users u ON u.id = i.user_id
        JOIN formations f ON f.id = i.formation_id
        WHERE i.formation_id = ?
        ORDER BY i.date DESC
    ");
    $stmt->execute([$formation_id]);
} else {
    $stmt = $pdo->query("
        SELECT i.*, u.nom as user_nom, u.email, f.titre as formation_titre
        FROM inscriptions i
        JOIN users u ON u.id = i.user_id
        JOIN formations f ON f.id = i.formation_id
        ORDER BY i.date DESC
    ");
}
$inscriptions = $stmt->fetchAll();

// Liste formations pour le filtre
$formations = $pdo->query("SELECT id, titre FROM formations ORDER BY titre")->fetchAll();

// Trouver le titre de la formation filtrée
$titre_filtre = '';
if ($formation_id > 0) {
    foreach ($formations as $f) {
        if ($f['id'] == $formation_id) {
            $titre_filtre = $f['titre'];
            break;
        }
    }
}
?>
<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Inscriptions — Admin CFTP-L2C</title>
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
            <h6 class="mb-0">Gestion des inscriptions</h6>
        </div>
    </div>

    <div class="page-body">

        <?php if ($message): ?>
            <div class="alert alert-success"><i class="bi bi-check-circle me-2"></i><?= htmlspecialchars($message) ?></div>
        <?php endif; ?>
        <?php if ($erreur): ?>
            <div class="alert alert-danger"><i class="bi bi-exclamation-circle me-2"></i><?= htmlspecialchars($erreur) ?></div>
        <?php endif; ?>

        <div class="card">
            <div class="card-header d-flex align-items-center justify-content-between flex-wrap gap-2">
                <span>
                    <i class="bi bi-clipboard-check me-2 text-primary"></i>
                    Inscriptions
                    <?php if ($titre_filtre): ?>
                        — <small class="text-muted"><?= htmlspecialchars($titre_filtre) ?></small>
                    <?php endif; ?>
                    (<?= count($inscriptions) ?>)
                </span>

                <!-- Filtre par formation -->
                <form method="GET" class="d-flex gap-2 align-items-center">
                    <select name="formation_id" class="form-select form-select-sm" style="width:220px;"
                            onchange="this.form.submit()">
                        <option value="0">Toutes les formations</option>
                        <?php foreach ($formations as $f): ?>
                        <option value="<?= $f['id'] ?>" <?= $formation_id == $f['id'] ? 'selected' : '' ?>>
                            <?= htmlspecialchars($f['titre']) ?>
                        </option>
                        <?php endforeach; ?>
                    </select>
                    <?php if ($formation_id): ?>
                        <a href="/daniel/project/admin/inscriptions.php" class="btn btn-sm btn-outline-secondary">
                            <i class="bi bi-x"></i>
                        </a>
                    <?php endif; ?>
                </form>
            </div>
            <div class="card-body p-0">
                <div class="table-responsive">
                    <table class="table table-hover mb-0">
                        <thead>
                            <tr>
                                <th>#</th>
                                <th>Apprenant</th>
                                <th>Formation</th>
                                <th>Date</th>
                                <th>Statut</th>
                                <th>Actions</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if (empty($inscriptions)): ?>
                            <tr><td colspan="6" class="text-center text-muted py-4">Aucune inscription trouvée</td></tr>
                            <?php else: ?>
                            <?php foreach ($inscriptions as $i): ?>
                            <tr>
                                <td class="text-muted"><?= $i['id'] ?></td>
                                <td>
                                    <div style="font-weight:500;"><?= htmlspecialchars($i['user_nom']) ?></div>
                                    <div style="font-size:0.78rem;color:#7f8c8d;"><?= htmlspecialchars($i['email']) ?></div>
                                </td>
                                <td><?= htmlspecialchars($i['formation_titre']) ?></td>
                                <td><?= date('d/m/Y', strtotime($i['date'])) ?></td>
                                <td>
                                    <span class="badge-status <?= $i['statut'] == 'termine' ? 'badge-termine' : 'badge-cours' ?>">
                                        <?= $i['statut'] == 'termine' ? 'Terminé' : 'En cours' ?>
                                    </span>
                                </td>
                                <td>
                                    <form method="POST" class="d-inline">
                                        <?= csrf_input() ?>
                                        <input type="hidden" name="action" value="toggle_statut">
                                        <input type="hidden" name="id" value="<?= $i['id'] ?>">
                                        <button type="submit" class="btn btn-sm btn-outline-primary me-1" title="Changer le statut">
                                            <i class="bi bi-arrow-repeat"></i>
                                        </button>
                                    </form>
                                    <form method="POST" class="d-inline" onsubmit="return confirm('Supprimer cette inscription ?')">
                                        <?= csrf_input() ?>
                                        <input type="hidden" name="action" value="supprimer">
                                        <input type="hidden" name="id" value="<?= $i['id'] ?>">
                                        <button type="submit" class="btn btn-sm btn-outline-danger">
                                            <i class="bi bi-trash"></i>
                                        </button>
                                    </form>
                                </td>
                            </tr>
                            <?php endforeach; ?>
                            <?php endif; ?>
                        </tbody>
                    </table>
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
