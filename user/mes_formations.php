<?php
require_once '../config/security.php';
require_once '../config/db.php';
require_once '../config/domaines.php';

require_role('user');

$user_id     = $_SESSION['user_id'];
$domainesMeta = domaines_meta($pdo);

$hasModules  = (bool)$pdo->query("SHOW TABLES LIKE 'modules'")->fetch();
$hasProgress = (bool)$pdo->query("SHOW TABLES LIKE 'user_module_progress'")->fetch();

// ─── Formations en cours ──────────────────────────────────────────────────────
$stmt = $pdo->prepare("
    SELECT f.*, i.id as inscription_id, i.date, i.statut
    FROM inscriptions i
    JOIN formations f ON f.id = i.formation_id
    WHERE i.user_id = ? AND i.statut = 'en_cours'
    ORDER BY i.date DESC
");
$stmt->execute([$user_id]);
$en_cours = $stmt->fetchAll();

// ─── Formations terminées ─────────────────────────────────────────────────────
$stmt = $pdo->prepare("
    SELECT f.*, i.id as inscription_id, i.date, i.statut
    FROM inscriptions i
    JOIN formations f ON f.id = i.formation_id
    WHERE i.user_id = ? AND i.statut = 'termine'
    ORDER BY i.date DESC
");
$stmt->execute([$user_id]);
$terminees = $stmt->fetchAll();

// ─── Helper progression ───────────────────────────────────────────────────────
function get_progress(PDO $pdo, int $user_id, int $formation_id, bool $hasModules, bool $hasProgress): array {
    if (!$hasModules || !$hasProgress) return ['pct' => 0, 'done' => 0, 'total' => 0];
    $tot = (int)$pdo->prepare("SELECT COUNT(*) FROM modules WHERE formation_id = ?")
                ->execute([$formation_id]) ? $pdo->prepare("SELECT COUNT(*) FROM modules WHERE formation_id = ?")->execute([$formation_id]) : 0;
    $stmt = $pdo->prepare("SELECT COUNT(*) FROM modules WHERE formation_id = ?");
    $stmt->execute([$formation_id]);
    $total = (int)$stmt->fetchColumn();
    $stmt2 = $pdo->prepare("SELECT COUNT(*) FROM user_module_progress WHERE user_id = ? AND formation_id = ?");
    $stmt2->execute([$user_id, $formation_id]);
    $done = (int)$stmt2->fetchColumn();
    $pct  = $total > 0 ? round($done / $total * 100) : 0;
    return ['pct' => $pct, 'done' => $done, 'total' => $total];
}
?>
<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Mes formations — CFTP-L2C</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.0/font/bootstrap-icons.css" rel="stylesheet">
    <link href="/daniel/project/assets/css/style.css" rel="stylesheet">
    <style>
        :root { --brand:#2471d9; --brand2:#4e9af1; --success:#27ae60; }

        .fcard {
            background: #fff;
            border: 1.5px solid #dce8f8;
            border-radius: 18px;
            overflow: hidden;
            transition: transform .22s, box-shadow .22s, border-color .22s;
            height: 100%;
        }
        .fcard:hover {
            transform: translateY(-4px);
            box-shadow: 0 18px 40px rgba(26,58,96,.14);
            border-color: #b8d5fb;
        }
        .fcard.done { border-color: #a8d5b5; }
        .fcard-img { position: relative; height: 150px; overflow: hidden; background: #1a2d47; }
        .fcard-img img { width: 100%; height: 100%; object-fit: cover; transition: transform .3s; }
        .fcard:hover .fcard-img img { transform: scale(1.04); }
        .fcard-img .status-badge {
            position: absolute; top: 10px; right: 10px;
            border-radius: 999px; padding: 4px 12px; font-size: .72rem; font-weight: 700;
        }
        .badge-en-cours { background: rgba(243,156,18,.9); color: #fff; }
        .badge-done     { background: rgba(39,174,96,.9);  color: #fff; }

        .fcard-body { padding: 16px 18px; }
        .fcard-title { font-weight: 700; color: #1a2d47; font-size: .95rem; margin-bottom: 6px;
                       display: -webkit-box; -webkit-line-clamp: 2; -webkit-box-orient: vertical; overflow: hidden; }
        .fcard-desc  { color: #6b7c93; font-size: .82rem; line-height: 1.45;
                       display: -webkit-box; -webkit-line-clamp: 2; -webkit-box-orient: vertical; overflow: hidden;
                       margin-bottom: 10px; }

        /* ── PROGRESS BAR ── */
        .prog-wrap { margin-bottom: 12px; }
        .prog-header { display: flex; justify-content: space-between; align-items: center; margin-bottom: 5px; }
        .prog-label  { font-size: .75rem; color: #6b7c93; font-weight: 600; }
        .prog-pct    { font-size: .82rem; font-weight: 800; color: var(--brand); }
        .prog-bar    { height: 8px; border-radius: 999px; background: #e8f1ff; overflow: hidden; }
        .prog-fill   { height: 100%; border-radius: 999px;
                       background: linear-gradient(90deg, var(--brand), var(--brand2));
                       transition: width .8s cubic-bezier(.4,0,.2,1); }
        .prog-fill.done { background: linear-gradient(90deg, var(--success), #2ecc71); }

        /* ── MODULE COUNT ── */
        .mod-count { display: flex; align-items: center; gap: 5px; font-size: .75rem; color: #6b7c93; margin-bottom: 10px; }
        .mod-count .mod-dot {
            width: 8px; height: 8px; border-radius: 50%;
            background: var(--success); flex-shrink: 0;
        }
        .mod-count .mod-dot.empty { background: #dce8f8; }

        /* ── ACTIONS ── */
        .fcard-action { padding: 0 18px 16px; }
        .btn-start {
            width: 100%; padding: 10px;
            background: linear-gradient(135deg, var(--brand), var(--brand2));
            border: none; border-radius: 10px; color: #fff;
            font-weight: 700; font-size: .85rem;
            display: flex; align-items: center; justify-content: center; gap: 7px;
            cursor: pointer; transition: transform .2s, box-shadow .2s;
            box-shadow: 0 4px 14px rgba(36,113,217,.25); text-decoration: none;
        }
        .btn-start:hover { transform: translateY(-1px); box-shadow: 0 8px 20px rgba(36,113,217,.35); color: #fff; }
        .btn-review {
            width: 100%; padding: 10px;
            background: transparent; border: 2px solid var(--success);
            border-radius: 10px; color: var(--success);
            font-weight: 700; font-size: .85rem;
            display: flex; align-items: center; justify-content: center; gap: 7px;
            cursor: pointer; transition: all .2s; text-decoration: none;
        }
        .btn-review:hover { background: var(--success); color: #fff; }

        /* ── TABS ── */
        .custom-tabs { border: none; gap: 4px; margin-bottom: 24px; }
        .custom-tabs .nav-link {
            border: 1.5px solid #dce8f8; border-radius: 12px !important;
            color: #6b7c93; font-weight: 600; padding: 10px 20px;
            transition: all .2s; background: #fff;
        }
        .custom-tabs .nav-link.active {
            background: linear-gradient(135deg, var(--brand), var(--brand2));
            border-color: transparent; color: #fff;
            box-shadow: 0 4px 14px rgba(36,113,217,.3);
        }
        .custom-tabs .nav-link:hover:not(.active) {
            border-color: var(--brand); color: var(--brand);
        }

        /* ── SUMMARY CARDS ── */
        .summary-cards { display: flex; gap: 12px; flex-wrap: wrap; margin-bottom: 20px; }
        .sc {
            flex: 1; min-width: 130px;
            background: #fff; border: 1px solid #dce8f8;
            border-radius: 14px; padding: 16px 20px; text-align: center;
        }
        .sc .big-num { font-size: 1.8rem; font-weight: 800; }
        .sc .sc-lbl { font-size: .72rem; color: #6b7c93; text-transform: uppercase; letter-spacing: .5px; }

        .empty-state {
            text-align: center; padding: 60px 20px;
        }
        .empty-state i { font-size: 3rem; color: #dce8f8; display: block; margin-bottom: 14px; }
        .empty-state p { color: #9aaab8; margin-bottom: 16px; }
    </style>
</head>
<body>
<?php include '../user/sidebar.php'; ?>

<div class="main-content">
    <div class="topbar">
        <div class="d-flex align-items-center gap-3">
            <button class="sidebar-toggle" onclick="toggleSidebar()"><i class="bi bi-list"></i></button>
            <h6 class="mb-0">Mes formations</h6>
        </div>
        <a href="/daniel/project/user/formations.php" class="btn btn-sm btn-outline-primary">
            <i class="bi bi-compass me-1"></i>Explorer le catalogue
        </a>
    </div>

    <div class="page-body">

        <!-- Summary -->
        <?php
        $totalEnCours  = count($en_cours);
        $totalTerminees = count($terminees);
        $totalAll = $totalEnCours + $totalTerminees;

        $globalDone = 0; $globalTotal = 0;
        foreach (array_merge($en_cours, $terminees) as $f) {
            $p = get_progress($pdo, $user_id, $f['id'], $hasModules, $hasProgress);
            $globalDone  += $p['done'];
            $globalTotal += $p['total'];
        }
        $globalPct = $globalTotal > 0 ? round($globalDone / $globalTotal * 100) : 0;
        ?>
        <div class="summary-cards">
            <div class="sc">
                <div class="big-num" style="color:var(--brand);"><?= $totalAll ?></div>
                <div class="sc-lbl"><i class="bi bi-journal-bookmark me-1"></i>Formation<?= $totalAll > 1 ? 's' : '' ?></div>
            </div>
            <div class="sc">
                <div class="big-num" style="color:#f39c12;"><?= $totalEnCours ?></div>
                <div class="sc-lbl"><i class="bi bi-play-circle me-1"></i>En cours</div>
            </div>
            <div class="sc">
                <div class="big-num" style="color:var(--success);"><?= $totalTerminees ?></div>
                <div class="sc-lbl"><i class="bi bi-patch-check me-1"></i>Terminées</div>
            </div>
            <div class="sc">
                <div class="big-num" style="color:#7b1fa2;"><?= $globalPct ?>%</div>
                <div class="sc-lbl"><i class="bi bi-bar-chart-steps me-1"></i>Progression</div>
            </div>
        </div>

        <!-- Tabs -->
        <ul class="nav custom-tabs">
            <li class="nav-item">
                <a class="nav-link active" id="tab-cours" data-bs-toggle="tab" href="#en-cours">
                    <i class="bi bi-play-circle me-1"></i>En cours
                    <span class="badge rounded-pill ms-1" style="background:rgba(255,255,255,.3);"><?= $totalEnCours ?></span>
                </a>
            </li>
            <li class="nav-item">
                <a class="nav-link" id="tab-terminees" data-bs-toggle="tab" href="#terminees">
                    <i class="bi bi-patch-check me-1"></i>Terminées
                    <span class="badge rounded-pill ms-1" style="background:rgba(255,255,255,.3);"><?= $totalTerminees ?></span>
                </a>
            </li>
        </ul>

        <div class="tab-content">

            <!-- ─── EN COURS ─── -->
            <div class="tab-pane fade show active" id="en-cours">
                <?php if (empty($en_cours)): ?>
                <div class="empty-state">
                    <i class="bi bi-journal-x"></i>
                    <p>Aucune formation en cours.</p>
                    <a href="/daniel/project/user/formations.php" class="btn btn-primary btn-sm px-4">
                        <i class="bi bi-compass me-1"></i>Parcourir le catalogue
                    </a>
                </div>
                <?php else: ?>
                <div class="row g-3">
                    <?php foreach ($en_cours as $f):
                        $prog = get_progress($pdo, $user_id, $f['id'], $hasModules, $hasProgress);
                        $img = !empty($f['image_path']) ? $f['image_path']
                             : resolve_domain_image_url($f['categorie'] ?? '', $domainesMeta);
                    ?>
                    <div class="col-md-6 col-xl-4">
                        <div class="fcard">
                            <div class="fcard-img">
                                <img src="<?= htmlspecialchars($img) ?>" alt="<?= htmlspecialchars($f['titre']) ?>">
                                <span class="status-badge badge-en-cours">
                                    <i class="bi bi-play-circle me-1"></i>En cours
                                </span>
                            </div>
                            <div class="fcard-body">
                                <div class="fcard-title"><?= htmlspecialchars($f['titre']) ?></div>
                                <?php if ($f['description']): ?>
                                <div class="fcard-desc"><?= htmlspecialchars($f['description']) ?></div>
                                <?php endif; ?>

                                <!-- Progress bar -->
                                <div class="prog-wrap">
                                    <div class="prog-header">
                                        <span class="prog-label">
                                            <i class="bi bi-bar-chart-steps me-1"></i>Progression
                                        </span>
                                        <span class="prog-pct"><?= $prog['pct'] ?>%</span>
                                    </div>
                                    <div class="prog-bar">
                                        <div class="prog-fill" data-pct="<?= $prog['pct'] ?>" style="width:0%;"></div>
                                    </div>
                                </div>

                                <?php if ($prog['total'] > 0): ?>
                                <div class="mod-count">
                                    <?php for ($d = 0; $d < $prog['total']; $d++): ?>
                                    <div class="mod-dot <?= $d < $prog['done'] ? '' : 'empty' ?>"></div>
                                    <?php endfor; ?>
                                    <span><?= $prog['done'] ?>/<?= $prog['total'] ?> modules</span>
                                </div>
                                <?php endif; ?>

                                <div class="d-flex align-items-center gap-2 text-muted" style="font-size:.75rem;">
                                    <i class="bi bi-clock"></i><?= $f['duree'] ?>h
                                    <?php if (!empty($f['niveau'])): ?>
                                    <span>·</span>
                                    <i class="bi bi-signal"></i><?= htmlspecialchars($f['niveau']) ?>
                                    <?php endif; ?>
                                    <span>·</span>
                                    <i class="bi bi-calendar3"></i><?= date('d/m/Y', strtotime($f['date'])) ?>
                                </div>
                            </div>
                            <div class="fcard-action">
                                <a href="/daniel/project/user/formation_detail.php?id=<?= $f['id'] ?>" class="btn-start">
                                    <i class="bi bi-play-circle-fill"></i>
                                    <?= $prog['done'] > 0 ? 'Continuer' : 'Commencer' ?>
                                </a>
                            </div>
                        </div>
                    </div>
                    <?php endforeach; ?>
                </div>
                <?php endif; ?>
            </div>

            <!-- ─── TERMINÉES ─── -->
            <div class="tab-pane fade" id="terminees">
                <?php if (empty($terminees)): ?>
                <div class="empty-state">
                    <i class="bi bi-trophy"></i>
                    <p>Vous n'avez pas encore terminé de formation.</p>
                    <a href="/daniel/project/user/formations.php" class="btn btn-primary btn-sm px-4">
                        <i class="bi bi-compass me-1"></i>Découvrir des formations
                    </a>
                </div>
                <?php else: ?>
                <div class="row g-3">
                    <?php foreach ($terminees as $f):
                        $prog = get_progress($pdo, $user_id, $f['id'], $hasModules, $hasProgress);
                        $img = !empty($f['image_path']) ? $f['image_path']
                             : resolve_domain_image_url($f['categorie'] ?? '', $domainesMeta);
                    ?>
                    <div class="col-md-6 col-xl-4">
                        <div class="fcard done">
                            <div class="fcard-img">
                                <img src="<?= htmlspecialchars($img) ?>" alt="<?= htmlspecialchars($f['titre']) ?>">
                                <span class="status-badge badge-done">
                                    <i class="bi bi-patch-check-fill me-1"></i>Terminée
                                </span>
                            </div>
                            <div class="fcard-body">
                                <div class="fcard-title"><?= htmlspecialchars($f['titre']) ?></div>
                                <?php if ($f['description']): ?>
                                <div class="fcard-desc"><?= htmlspecialchars($f['description']) ?></div>
                                <?php endif; ?>

                                <div class="prog-wrap">
                                    <div class="prog-header">
                                        <span class="prog-label"><i class="bi bi-bar-chart-steps me-1"></i>Progression</span>
                                        <span class="prog-pct" style="color:var(--success);">100%</span>
                                    </div>
                                    <div class="prog-bar">
                                        <div class="prog-fill done" data-pct="100" style="width:0%;"></div>
                                    </div>
                                </div>

                                <?php if ($prog['total'] > 0): ?>
                                <div class="mod-count">
                                    <?php for ($d = 0; $d < $prog['total']; $d++): ?>
                                    <div class="mod-dot"></div>
                                    <?php endfor; ?>
                                    <span><?= $prog['total'] ?>/<?= $prog['total'] ?> modules complétés</span>
                                </div>
                                <?php endif; ?>

                                <div class="d-flex align-items-center gap-2 text-muted" style="font-size:.75rem;">
                                    <i class="bi bi-clock"></i><?= $f['duree'] ?>h
                                    <?php if (!empty($f['niveau'])): ?>
                                    <span>·</span>
                                    <i class="bi bi-signal"></i><?= htmlspecialchars($f['niveau']) ?>
                                    <?php endif; ?>
                                    <span>·</span>
                                    <i class="bi bi-calendar-check"></i><?= date('d/m/Y', strtotime($f['date'])) ?>
                                </div>
                            </div>
                            <div class="fcard-action">
                                <a href="/daniel/project/user/formation_detail.php?id=<?= $f['id'] ?>" class="btn-review">
                                    <i class="bi bi-arrow-clockwise"></i>Revoir la formation
                                </a>
                            </div>
                        </div>
                    </div>
                    <?php endforeach; ?>
                </div>
                <?php endif; ?>
            </div>
        </div>
    </div>
</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
<script>
function toggleSidebar() { document.getElementById('sidebar').classList.toggle('show'); }

// Animate progress bars on load
window.addEventListener('load', function() {
    setTimeout(function() {
        document.querySelectorAll('.prog-fill').forEach(function(el) {
            el.style.width = el.getAttribute('data-pct') + '%';
        });
    }, 150);
});
</script>
</body>
</html>
