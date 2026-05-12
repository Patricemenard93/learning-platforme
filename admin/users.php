<?php
require_once '../config/security.php';
require_once '../config/db.php';
require_once '../config/email_service.php';

require_role('admin');

$message = '';
$erreur  = '';

// Vérifie si les nouvelles colonnes existent
$hasStatut      = (bool)$pdo->query("SHOW COLUMNS FROM users LIKE 'statut'")->fetch();
$hasProgression = (bool)$pdo->query("SHOW COLUMNS FROM inscriptions LIKE 'progression'")->fetch();
$hasModules     = (bool)$pdo->query("SHOW TABLES LIKE 'modules'")->fetch();

// ─── AJOUTER ─────────────────────────────────────────────────────────────────
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'ajouter') {
    if (!verify_csrf_or_fail($erreur)) {} else {
        $nom   = trim($_POST['nom'] ?? '');
        $email = trim($_POST['email'] ?? '');
        $pass  = $_POST['password'] ?? '';
        $role  = $_POST['role'] ?? 'user';

        if (empty($nom) || empty($email) || empty($pass)) {
            $erreur = 'Tous les champs sont obligatoires.';
        } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $erreur = 'Email invalide.';
        } else {
            $check = $pdo->prepare("SELECT id FROM users WHERE email = ?");
            $check->execute([$email]);
            if ($check->fetch()) {
                $erreur = 'Cet email est déjà utilisé.';
            } else {
                $hash = password_hash($pass, PASSWORD_DEFAULT);
                if ($hasStatut) {
                    $pdo->prepare("INSERT INTO users (nom, email, password, role, statut) VALUES (?,?,?,?,'actif')")
                        ->execute([$nom, $email, $hash, $role]);
                } else {
                    $pdo->prepare("INSERT INTO users (nom, email, password, role) VALUES (?,?,?,?)")
                        ->execute([$nom, $email, $hash, $role]);
                }
                $message = 'Utilisateur ajouté.';
                $html = build_welcome_email_html($nom);
                send_app_email($pdo, $email, 'Bienvenue sur CFTP-L2C', $html, 'admin_user_create');
            }
        }
    }
}

// ─── MODIFIER ─────────────────────────────────────────────────────────────────
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'modifier') {
    if (!verify_csrf_or_fail($erreur)) {} else {
        $id    = (int)$_POST['id'];
        $nom   = trim($_POST['nom'] ?? '');
        $email = trim($_POST['email'] ?? '');
        $role  = $_POST['role'] ?? 'user';

        if (empty($nom) || empty($email)) { $erreur = 'Nom et email obligatoires.'; }
        else {
            if (!empty($_POST['password'])) {
                $hash = password_hash($_POST['password'], PASSWORD_DEFAULT);
                $pdo->prepare("UPDATE users SET nom=?, email=?, password=?, role=? WHERE id=?")->execute([$nom, $email, $hash, $role, $id]);
            } else {
                $pdo->prepare("UPDATE users SET nom=?, email=?, role=? WHERE id=?")->execute([$nom, $email, $role, $id]);
            }
            $message = 'Utilisateur modifié.';
        }
    }
}

// ─── SUSPENDRE / ACTIVER ─────────────────────────────────────────────────────
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'toggle_statut' && $hasStatut) {
    if (!verify_csrf_or_fail($erreur)) {} else {
        $id = (int)($_POST['id'] ?? 0);
        if ($id === (int)$_SESSION['user_id']) {
            $erreur = 'Vous ne pouvez pas modifier votre propre statut.';
        } else {
            $cur = $pdo->prepare("SELECT statut, nom, email FROM users WHERE id = ?");
            $cur->execute([$id]);
            $u = $cur->fetch();
            if ($u) {
                $newStatut = ($u['statut'] === 'actif') ? 'suspendu' : 'actif';
                $pdo->prepare("UPDATE users SET statut = ? WHERE id = ?")->execute([$newStatut, $id]);
                $message = 'Compte ' . ($newStatut === 'actif' ? 'activé' : 'suspendu') . ' pour ' . htmlspecialchars($u['nom']) . '.';
            }
        }
    }
}

// ─── SUPPRIMER ────────────────────────────────────────────────────────────────
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'supprimer') {
    if (!verify_csrf_or_fail($erreur)) {} else {
        $id = (int)($_POST['id'] ?? 0);
        if ($id === (int)$_SESSION['user_id']) { $erreur = 'Impossible de supprimer votre propre compte.'; }
        else {
            $pdo->prepare("DELETE FROM users WHERE id = ?")->execute([$id]);
            $message = 'Utilisateur supprimé.';
        }
    }
}

// ─── DONNÉES ──────────────────────────────────────────────────────────────────
$recherche = trim($_GET['recherche'] ?? '');
$filtre_statut = trim($_GET['statut'] ?? '');
$view_user = (int)($_GET['view'] ?? 0);

// Vue progression utilisateur
$viewUserData = null;
$viewFormations = [];
if ($view_user > 0) {
    $stmt = $pdo->prepare("SELECT * FROM users WHERE id = ?");
    $stmt->execute([$view_user]);
    $viewUserData = $stmt->fetch();

    if ($viewUserData && $hasModules) {
        $sql = "SELECT f.id, f.titre, f.categorie, i.statut as ins_statut, i.date as ins_date,
                       COUNT(m.id) as total_modules,
                       SUM(CASE WHEN ump.module_id IS NOT NULL THEN 1 ELSE 0 END) as done_modules
                FROM inscriptions i
                JOIN formations f ON f.id = i.formation_id
                LEFT JOIN modules m ON m.formation_id = f.id
                LEFT JOIN user_module_progress ump ON ump.module_id = m.id AND ump.user_id = i.user_id
                WHERE i.user_id = ?
                GROUP BY f.id, i.id
                ORDER BY i.date DESC";
        $stmt = $pdo->prepare($sql);
        $stmt->execute([$view_user]);
        $viewFormations = $stmt->fetchAll();
    }
}

$where = [];
$params = [];

if ($recherche) {
    $where[] = "(nom LIKE ? OR email LIKE ?)";
    $params[] = "%$recherche%";
    $params[] = "%$recherche%";
}
if ($filtre_statut && $hasStatut) {
    $where[] = "statut = ?";
    $params[] = $filtre_statut;
}

$sql = "SELECT u.*" . ($hasStatut ? "" : ", 'actif' as statut") . "
        FROM users u"
       . (!empty($where) ? " WHERE " . implode(" AND ", $where) : "")
       . " ORDER BY u.created_at DESC";
$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$users = $stmt->fetchAll();

// Stats quick
$totalUsers  = $pdo->query("SELECT COUNT(*) FROM users WHERE role='user'")->fetchColumn();
$totalAdmins = $pdo->query("SELECT COUNT(*) FROM users WHERE role='admin'")->fetchColumn();
$totalSuspended = $hasStatut ? $pdo->query("SELECT COUNT(*) FROM users WHERE statut='suspendu'")->fetchColumn() : 0;
?>
<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Utilisateurs — Admin CFTP-L2C</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.0/font/bootstrap-icons.css" rel="stylesheet">
    <link href="/daniel/project/assets/css/style.css" rel="stylesheet">
    <style>
        .stat-card { background:#fff; border-radius:14px; padding:20px 24px; border:1px solid #e8eff8; }
        .stat-card .num { font-size:2rem; font-weight:800; line-height:1; }
        .stat-card .lbl { font-size:.8rem; color:#6b7c93; margin-top:4px; text-transform:uppercase; letter-spacing:.5px; }
        .progress-bar-custom { height:10px; border-radius:999px; background:#e8f1ff; overflow:hidden; }
        .progress-fill { height:100%; border-radius:999px; background:linear-gradient(90deg,#2471d9,#4e9af1);
                         transition:width .6s ease; }
        .progress-fill.done { background:linear-gradient(90deg,#27ae60,#2ecc71); }
        .user-suspended { opacity:.65; }
        .status-actif    { background:#e8f8f2; color:#27ae60; border:1px solid #c3e6cb; }
        .status-suspendu { background:#fdecea; color:#e53935; border:1px solid #f5c6cb; }
        .formation-row { border-left:4px solid #2471d9; border-radius:0 10px 10px 0; background:#f8fbff; padding:14px 18px; margin-bottom:10px; }
        .formation-row.done { border-color:#27ae60; background:#f0fff4; }
    </style>
</head>
<body>
<?php include '../admin/sidebar.php'; ?>

<div class="main-content">
    <div class="topbar">
        <div class="d-flex align-items-center gap-3">
            <button class="sidebar-toggle" onclick="toggleSidebar()"><i class="bi bi-list"></i></button>
            <h6 class="mb-0"><?= $viewUserData ? 'Progression de ' . htmlspecialchars($viewUserData['nom']) : 'Gestion des utilisateurs' ?></h6>
        </div>
        <div class="d-flex gap-2">
            <?php if ($viewUserData): ?>
                <a href="/daniel/project/admin/users.php" class="btn btn-sm btn-outline-secondary">
                    <i class="bi bi-arrow-left me-1"></i>Retour
                </a>
            <?php else: ?>
                <button class="btn btn-primary btn-sm" data-bs-toggle="modal" data-bs-target="#modalAjouter">
                    <i class="bi bi-person-plus me-1"></i> Ajouter
                </button>
            <?php endif; ?>
        </div>
    </div>

    <div class="page-body">

        <?php if ($message): ?>
            <div class="alert alert-success alert-dismissible fade show">
                <i class="bi bi-check-circle me-2"></i><?= htmlspecialchars($message) ?>
                <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
            </div>
        <?php endif; ?>
        <?php if ($erreur): ?>
            <div class="alert alert-danger alert-dismissible fade show">
                <i class="bi bi-exclamation-circle me-2"></i><?= htmlspecialchars($erreur) ?>
                <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
            </div>
        <?php endif; ?>

        <?php if ($viewUserData): ?>
        <!-- ═══ VUE PROGRESSION UTILISATEUR ═══ -->
        <div class="row g-3 mb-4">
            <div class="col-md-3">
                <div class="stat-card">
                    <div class="d-flex align-items-center gap-3">
                        <div style="width:52px;height:52px;border-radius:50%;background:linear-gradient(135deg,#2471d9,#4e9af1);color:#fff;display:flex;align-items:center;justify-content:center;font-size:1.4rem;font-weight:800;flex-shrink:0;">
                            <?= strtoupper(substr($viewUserData['nom'], 0, 1)) ?>
                        </div>
                        <div>
                            <div class="fw-bold" style="color:#1a2d47;"><?= htmlspecialchars($viewUserData['nom']) ?></div>
                            <small class="text-muted"><?= htmlspecialchars($viewUserData['email']) ?></small>
                        </div>
                    </div>
                    <?php if ($hasStatut): ?>
                    <span class="badge mt-2 d-inline-block <?= $viewUserData['statut'] === 'actif' ? 'status-actif' : 'status-suspendu' ?>" style="border-radius:999px;padding:5px 12px;">
                        <i class="bi bi-<?= $viewUserData['statut'] === 'actif' ? 'check-circle' : 'slash-circle' ?> me-1"></i>
                        <?= ucfirst($viewUserData['statut']) ?>
                    </span>
                    <?php endif; ?>
                </div>
            </div>
            <div class="col-md-3">
                <div class="stat-card text-center">
                    <div class="num" style="color:#2471d9;"><?= count($viewFormations) ?></div>
                    <div class="lbl">Formations inscrites</div>
                </div>
            </div>
            <div class="col-md-3">
                <div class="stat-card text-center">
                    <div class="num" style="color:#27ae60;"><?= count(array_filter($viewFormations, fn($f) => $f['ins_statut'] === 'termine')) ?></div>
                    <div class="lbl">Formations terminées</div>
                </div>
            </div>
            <div class="col-md-3">
                <div class="stat-card text-center">
                    <?php
                        $totalDone = array_sum(array_column($viewFormations, 'done_modules'));
                        $totalAll  = array_sum(array_column($viewFormations, 'total_modules'));
                        $pct = $totalAll > 0 ? round($totalDone / $totalAll * 100) : 0;
                    ?>
                    <div class="num" style="color:#e67e22;"><?= $pct ?>%</div>
                    <div class="lbl">Progression globale</div>
                </div>
            </div>
        </div>

        <div class="card">
            <div class="card-header"><i class="bi bi-bar-chart-steps me-2 text-primary"></i>Détail par formation</div>
            <div class="card-body">
                <?php if (empty($viewFormations)): ?>
                    <p class="text-muted text-center py-4">Aucune inscription.</p>
                <?php else: ?>
                <?php foreach ($viewFormations as $vf):
                    $tot = max(1, (int)$vf['total_modules']);
                    $don = (int)$vf['done_modules'];
                    $p   = round($don / $tot * 100);
                    $done = $vf['ins_statut'] === 'termine';
                ?>
                <div class="formation-row <?= $done ? 'done' : '' ?>">
                    <div class="d-flex justify-content-between align-items-center mb-2">
                        <div>
                            <span class="fw-bold" style="color:#1a2d47;"><?= htmlspecialchars($vf['titre']) ?></span>
                            <?php if ($vf['categorie']): ?>
                                <span class="badge bg-light text-dark border ms-2" style="font-size:.7rem;"><?= htmlspecialchars($vf['categorie']) ?></span>
                            <?php endif; ?>
                        </div>
                        <div class="d-flex align-items-center gap-2">
                            <span style="font-size:.8rem;color:#6b7c93;"><?= $don ?>/<?= $tot ?> modules</span>
                            <?php if ($done): ?>
                                <span class="badge" style="background:#e8f8f2;color:#27ae60;border:1px solid #c3e6cb;"><i class="bi bi-patch-check me-1"></i>Terminée</span>
                            <?php else: ?>
                                <span class="badge" style="background:#fff3e0;color:#e67e22;border:1px solid #ffd59a;"><i class="bi bi-play-circle me-1"></i>En cours</span>
                            <?php endif; ?>
                        </div>
                    </div>
                    <div class="progress-bar-custom">
                        <div class="progress-fill <?= $done ? 'done' : '' ?>" style="width:<?= $p ?>%;"></div>
                    </div>
                    <div class="d-flex justify-content-between mt-1">
                        <small class="text-muted">Inscrit le <?= date('d/m/Y', strtotime($vf['ins_date'])) ?></small>
                        <small style="font-weight:700;color:<?= $done ? '#27ae60' : '#2471d9' ?>;"><?= $p ?>%</small>
                    </div>
                </div>
                <?php endforeach; ?>
                <?php endif; ?>
            </div>
        </div>

        <?php else: ?>
        <!-- ═══ LISTE UTILISATEURS ═══ -->

        <!-- Stats -->
        <div class="row g-3 mb-4">
            <div class="col-md-4">
                <div class="stat-card">
                    <div class="num" style="color:#2471d9;"><?= $totalUsers ?></div>
                    <div class="lbl"><i class="bi bi-people me-1"></i>Apprenants</div>
                </div>
            </div>
            <div class="col-md-4">
                <div class="stat-card">
                    <div class="num" style="color:#7b1fa2;"><?= $totalAdmins ?></div>
                    <div class="lbl"><i class="bi bi-shield-check me-1"></i>Administrateurs</div>
                </div>
            </div>
            <div class="col-md-4">
                <div class="stat-card">
                    <div class="num" style="color:#e53935;"><?= $totalSuspended ?></div>
                    <div class="lbl"><i class="bi bi-slash-circle me-1"></i>Suspendus</div>
                </div>
            </div>
        </div>

        <div class="card">
            <div class="card-header d-flex align-items-center justify-content-between flex-wrap gap-2">
                <span><i class="bi bi-people me-2 text-primary"></i>Utilisateurs (<?= count($users) ?>)</span>
                <form method="GET" class="d-flex gap-2 flex-wrap">
                    <input type="text" name="recherche" class="form-control form-control-sm"
                           placeholder="Nom ou email..." value="<?= htmlspecialchars($recherche) ?>" style="width:200px;">
                    <?php if ($hasStatut): ?>
                    <select name="statut" class="form-select form-select-sm" style="width:140px;">
                        <option value="">Tous les statuts</option>
                        <option value="actif" <?= $filtre_statut === 'actif' ? 'selected' : '' ?>>Actifs</option>
                        <option value="suspendu" <?= $filtre_statut === 'suspendu' ? 'selected' : '' ?>>Suspendus</option>
                    </select>
                    <?php endif; ?>
                    <button class="btn btn-sm btn-outline-primary" type="submit"><i class="bi bi-search"></i></button>
                    <?php if ($recherche || $filtre_statut): ?>
                        <a href="/daniel/project/admin/users.php" class="btn btn-sm btn-outline-secondary"><i class="bi bi-x"></i></a>
                    <?php endif; ?>
                </form>
            </div>
            <div class="card-body p-0">
                <div class="table-responsive">
                    <table class="table table-hover mb-0">
                        <thead>
                            <tr>
                                <th>#</th>
                                <th>Utilisateur</th>
                                <th>Rôle</th>
                                <th>Statut</th>
                                <th>Inscriptions</th>
                                <th>Progression</th>
                                <th>Créé le</th>
                                <th>Actions</th>
                            </tr>
                        </thead>
                        <tbody>
                        <?php if (empty($users)): ?>
                            <tr><td colspan="8" class="text-center text-muted py-5">Aucun utilisateur trouvé</td></tr>
                        <?php else: ?>
                        <?php foreach ($users as $u):
                            $suspended = ($u['statut'] ?? 'actif') === 'suspendu';
                            // Compter les inscriptions
                            $ins = $pdo->prepare("SELECT COUNT(*) FROM inscriptions WHERE user_id = ?");
                            $ins->execute([$u['id']]);
                            $insCount = $ins->fetchColumn();

                            // Progression globale
                            $progPct = 0;
                            if ($hasModules) {
                                $ps = $pdo->prepare("
                                    SELECT COUNT(m.id) as total,
                                           SUM(CASE WHEN ump.module_id IS NOT NULL THEN 1 ELSE 0 END) as done
                                    FROM inscriptions i
                                    JOIN modules m ON m.formation_id = i.formation_id
                                    LEFT JOIN user_module_progress ump ON ump.module_id = m.id AND ump.user_id = i.user_id
                                    WHERE i.user_id = ?
                                ");
                                $ps->execute([$u['id']]);
                                $ps = $ps->fetch();
                                if ($ps['total'] > 0) $progPct = round($ps['done'] / $ps['total'] * 100);
                            }
                        ?>
                        <tr class="<?= $suspended ? 'user-suspended' : '' ?>">
                            <td class="text-muted"><?= $u['id'] ?></td>
                            <td>
                                <div class="d-flex align-items-center gap-2">
                                    <div class="user-avatar" style="width:34px;height:34px;font-size:.8rem;<?= $suspended ? 'background:#ccc;' : '' ?>">
                                        <?= strtoupper(substr($u['nom'], 0, 1)) ?>
                                    </div>
                                    <div>
                                        <div style="font-weight:600;"><?= htmlspecialchars($u['nom']) ?></div>
                                        <small class="text-muted"><?= htmlspecialchars($u['email']) ?></small>
                                    </div>
                                </div>
                            </td>
                            <td>
                                <span class="badge-status <?= $u['role'] === 'admin' ? 'badge-admin' : 'badge-user' ?>">
                                    <?= $u['role'] === 'admin' ? 'Admin' : 'Apprenant' ?>
                                </span>
                            </td>
                            <td>
                                <span class="badge <?= $suspended ? 'status-suspendu' : 'status-actif' ?>" style="border-radius:999px;padding:4px 10px;font-size:.75rem;">
                                    <i class="bi bi-<?= $suspended ? 'slash-circle' : 'check-circle' ?> me-1"></i>
                                    <?= $suspended ? 'Suspendu' : 'Actif' ?>
                                </span>
                            </td>
                            <td>
                                <span style="font-weight:600;color:#2471d9;"><?= $insCount ?></span>
                                <small class="text-muted"> formation<?= $insCount > 1 ? 's' : '' ?></small>
                            </td>
                            <td style="min-width:120px;">
                                <div class="d-flex align-items-center gap-2">
                                    <div class="progress-bar-custom flex-grow-1">
                                        <div class="progress-fill" style="width:<?= $progPct ?>%;"></div>
                                    </div>
                                    <small style="font-weight:700;color:#2471d9;min-width:32px;"><?= $progPct ?>%</small>
                                </div>
                            </td>
                            <td><?= date('d/m/Y', strtotime($u['created_at'])) ?></td>
                            <td>
                                <!-- Voir progression -->
                                <a href="/daniel/project/admin/users.php?view=<?= $u['id'] ?>"
                                   class="btn btn-sm btn-outline-info me-1" title="Voir progression">
                                    <i class="bi bi-bar-chart-steps"></i>
                                </a>
                                <!-- Modifier -->
                                <button class="btn btn-sm btn-outline-primary me-1"
                                        onclick="fillEdit(<?= $u['id'] ?>,'<?= addslashes($u['nom']) ?>','<?= addslashes($u['email']) ?>','<?= $u['role'] ?>')">
                                    <i class="bi bi-pencil"></i>
                                </button>
                                <?php if ($u['id'] !== (int)$_SESSION['user_id'] && $hasStatut): ?>
                                <!-- Suspendre/Activer -->
                                <form method="POST" class="d-inline">
                                    <?= csrf_input() ?>
                                    <input type="hidden" name="action" value="toggle_statut">
                                    <input type="hidden" name="id" value="<?= $u['id'] ?>">
                                    <button type="submit" class="btn btn-sm <?= $suspended ? 'btn-outline-success' : 'btn-outline-warning' ?> me-1"
                                            title="<?= $suspended ? 'Activer' : 'Suspendre' ?>">
                                        <i class="bi bi-<?= $suspended ? 'play-circle' : 'pause-circle' ?>"></i>
                                    </button>
                                </form>
                                <?php endif; ?>
                                <?php if ($u['id'] !== (int)$_SESSION['user_id']): ?>
                                <!-- Supprimer -->
                                <form method="POST" class="d-inline" onsubmit="return confirm('Supprimer définitivement cet utilisateur ?')">
                                    <?= csrf_input() ?>
                                    <input type="hidden" name="action" value="supprimer">
                                    <input type="hidden" name="id" value="<?= $u['id'] ?>">
                                    <button type="submit" class="btn btn-sm btn-outline-danger"><i class="bi bi-trash"></i></button>
                                </form>
                                <?php endif; ?>
                            </td>
                        </tr>
                        <?php endforeach; ?>
                        <?php endif; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
        <?php endif; ?>
    </div>
</div>

<!-- ═══ MODAL AJOUTER ═══ -->
<div class="modal fade" id="modalAjouter" tabindex="-1">
    <div class="modal-dialog">
        <div class="modal-content" style="border-radius:14px;">
            <div class="modal-header border-0 pb-0">
                <h5 class="modal-title fw-bold">Ajouter un utilisateur</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <form method="POST">
                <?= csrf_input() ?>
                <input type="hidden" name="action" value="ajouter">
                <div class="modal-body">
                    <div class="mb-3"><label class="form-label">Nom complet</label><input type="text" name="nom" class="form-control" required></div>
                    <div class="mb-3"><label class="form-label">Email</label><input type="email" name="email" class="form-control" required></div>
                    <div class="mb-3"><label class="form-label">Mot de passe</label><input type="password" name="password" class="form-control" required></div>
                    <div class="mb-3">
                        <label class="form-label">Rôle</label>
                        <select name="role" class="form-select">
                            <option value="user">Apprenant</option>
                            <option value="admin">Administrateur</option>
                        </select>
                    </div>
                </div>
                <div class="modal-footer border-0 pt-0">
                    <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Annuler</button>
                    <button type="submit" class="btn btn-primary">Ajouter</button>
                </div>
            </form>
        </div>
    </div>
</div>

<!-- ═══ MODAL MODIFIER ═══ -->
<div class="modal fade" id="modalModifier" tabindex="-1">
    <div class="modal-dialog">
        <div class="modal-content" style="border-radius:14px;">
            <div class="modal-header border-0 pb-0">
                <h5 class="modal-title fw-bold">Modifier l'utilisateur</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <form method="POST">
                <?= csrf_input() ?>
                <input type="hidden" name="action" value="modifier">
                <input type="hidden" name="id" id="edit_id">
                <div class="modal-body">
                    <div class="mb-3"><label class="form-label">Nom complet</label><input type="text" name="nom" id="edit_nom" class="form-control" required></div>
                    <div class="mb-3"><label class="form-label">Email</label><input type="email" name="email" id="edit_email" class="form-control" required></div>
                    <div class="mb-3"><label class="form-label">Nouveau mot de passe <small class="text-muted">(laisser vide)</small></label><input type="password" name="password" class="form-control"></div>
                    <div class="mb-3">
                        <label class="form-label">Rôle</label>
                        <select name="role" id="edit_role" class="form-select">
                            <option value="user">Apprenant</option>
                            <option value="admin">Administrateur</option>
                        </select>
                    </div>
                </div>
                <div class="modal-footer border-0 pt-0">
                    <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Annuler</button>
                    <button type="submit" class="btn btn-primary">Enregistrer</button>
                </div>
            </form>
        </div>
    </div>
</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
<script>
function toggleSidebar() { document.getElementById('sidebar').classList.toggle('show'); }
function fillEdit(id, nom, email, role) {
    document.getElementById('edit_id').value    = id;
    document.getElementById('edit_nom').value   = nom;
    document.getElementById('edit_email').value = email;
    document.getElementById('edit_role').value  = role;
    new bootstrap.Modal(document.getElementById('modalModifier')).show();
}
</script>
</body>
</html>
