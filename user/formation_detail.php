<?php
require_once '../config/security.php';
require_once '../config/db.php';
require_once '../config/domaines.php';

require_role('user');

$user_id      = $_SESSION['user_id'];
$formation_id = (int)($_GET['id'] ?? 0);

// Vérifications
$hasModules  = (bool)$pdo->query("SHOW TABLES LIKE 'modules'")->fetch();
$hasProgress = (bool)$pdo->query("SHOW TABLES LIKE 'user_module_progress'")->fetch();

if ($formation_id <= 0) {
    header('Location: /daniel/project/user/mes_formations.php');
    exit;
}

// Vérifier que l'utilisateur est inscrit
$inscr = $pdo->prepare("SELECT * FROM inscriptions WHERE user_id = ? AND formation_id = ?");
$inscr->execute([$user_id, $formation_id]);
$inscription = $inscr->fetch();

if (!$inscription) {
    header('Location: /daniel/project/user/formations.php');
    exit;
}

// Récupérer la formation
$fstmt = $pdo->prepare("SELECT * FROM formations WHERE id = ?");
$fstmt->execute([$formation_id]);
$formation = $fstmt->fetch();

if (!$formation) {
    header('Location: /daniel/project/user/mes_formations.php');
    exit;
}

if (!isset($_SESSION['watched_modules'][$user_id][$formation_id])) {
    $_SESSION['watched_modules'][$user_id][$formation_id] = [];
}
$watchedModules = &$_SESSION['watched_modules'][$user_id][$formation_id];
$pageError = $_SESSION['formation_detail_error'] ?? '';
unset($_SESSION['formation_detail_error']);

function extract_yt_id_detail(string $url): string {
    preg_match('/(?:youtube\.com\/(?:watch\?v=|embed\/|shorts\/)|youtu\.be\/)([a-zA-Z0-9_-]{11})/', $url, $m);
    return $m[1] ?? '';
}

function module_has_video(array $module): bool {
    if (($module['video_type'] ?? '') === 'youtube') {
        return extract_yt_id_detail($module['video_url'] ?? '') !== '';
    }

    return ($module['video_type'] ?? '') === 'upload' && !empty($module['video_fichier']);
}

function previous_module_completed(PDO $pdo, int $userId, int $formationId, array $module): bool {
    $stmt = $pdo->prepare("
        SELECT id
        FROM modules
        WHERE formation_id = ? AND ordre < ?
        ORDER BY ordre DESC
        LIMIT 1
    ");
    $stmt->execute([$formationId, (int)($module['ordre'] ?? 0)]);
    $previousId = $stmt->fetchColumn();

    if (!$previousId) {
        return true;
    }

    $done = $pdo->prepare("
        SELECT 1
        FROM user_module_progress
        WHERE user_id = ? AND formation_id = ? AND module_id = ?
        LIMIT 1
    ");
    $done->execute([$userId, $formationId, $previousId]);

    return (bool)$done->fetchColumn();
}

// ─── ACTION AJAX : VIDEO TERMINEE ───────────────────────────────────────────
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'video_finished') {
    header('Content-Type: application/json; charset=utf-8');

    if (!verify_csrf()) {
        http_response_code(403);
        echo json_encode(['ok' => false, 'message' => 'Session expirée.']);
        exit;
    }

    $module_id = (int)($_POST['module_id'] ?? 0);
    $mcheck = $pdo->prepare("SELECT * FROM modules WHERE id = ? AND formation_id = ?");
    $mcheck->execute([$module_id, $formation_id]);
    $module = $mcheck->fetch();

    if (!$module || !module_has_video($module)) {
        http_response_code(400);
        echo json_encode(['ok' => false, 'message' => 'Module vidéo invalide.']);
        exit;
    }

    if ($hasProgress && !previous_module_completed($pdo, $user_id, $formation_id, $module)) {
        http_response_code(423);
        echo json_encode(['ok' => false, 'message' => 'Terminez d’abord le module précédent.']);
        exit;
    }

    $watchedModules[$module_id] = true;
    echo json_encode(['ok' => true, 'module_id' => $module_id]);
    exit;
}

// ─── ACTION : MARQUER MODULE COMME TERMINÉ ────────────────────────────────────
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'complete_module' && $hasProgress) {
    if (!verify_csrf_or_fail($err)) {
        $_SESSION['formation_detail_error'] = $err;
        header('Location: /daniel/project/user/formation_detail.php?id=' . $formation_id);
        exit;
    }
    $module_id = (int)($_POST['module_id'] ?? 0);
    if ($module_id > 0) {
        // Vérifier que le module appartient à cette formation
        $mcheck = $pdo->prepare("SELECT * FROM modules WHERE id = ? AND formation_id = ?");
        $mcheck->execute([$module_id, $formation_id]);
        $module = $mcheck->fetch();

        if ($module && $hasProgress && !previous_module_completed($pdo, $user_id, $formation_id, $module)) {
            $_SESSION['formation_detail_error'] = 'Terminez d’abord le module précédent avant de continuer.';
            header('Location: /daniel/project/user/formation_detail.php?id=' . $formation_id . '#module-' . $module_id);
            exit;
        }

        if ($module && module_has_video($module) && empty($watchedModules[$module_id])) {
            $_SESSION['formation_detail_error'] = 'Veuillez regarder la vidéo du module jusqu’à la fin avant de le marquer comme terminé.';
            header('Location: /daniel/project/user/formation_detail.php?id=' . $formation_id . '#module-' . $module_id);
            exit;
        }

        if ($module) {
            try {
                $pdo->prepare("INSERT IGNORE INTO user_module_progress (user_id, module_id, formation_id) VALUES (?,?,?)")
                    ->execute([$user_id, $module_id, $formation_id]);
            } catch (PDOException $e) {}

            // Recalculer progression
            $totalMods = $pdo->prepare("SELECT COUNT(*) FROM modules WHERE formation_id = ?");
            $totalMods->execute([$formation_id]);
            $total = (int)$totalMods->fetchColumn();

            $doneMods = $pdo->prepare("SELECT COUNT(*) FROM user_module_progress WHERE user_id = ? AND formation_id = ?");
            $doneMods->execute([$user_id, $formation_id]);
            $done = (int)$doneMods->fetchColumn();

            $pct = $total > 0 ? (int)round($done / $total * 100) : 0;

            // Mise à jour progression
            $colCheck = $pdo->query("SHOW COLUMNS FROM inscriptions LIKE 'progression'")->fetch();
            if ($colCheck) {
                $pdo->prepare("UPDATE inscriptions SET progression = ? WHERE user_id = ? AND formation_id = ?")
                    ->execute([$pct, $user_id, $formation_id]);
            }

            // Si tous les modules terminés → formation terminée
            if ($done >= $total && $total > 0) {
                $pdo->prepare("UPDATE inscriptions SET statut = 'termine', progression = 100 WHERE user_id = ? AND formation_id = ?")
                    ->execute([$user_id, $formation_id]);
            }
        }
    }
    header('Location: /daniel/project/user/formation_detail.php?id=' . $formation_id . '#module-' . $module_id);
    exit;
}

// ─── ACTION : MARQUER MODULE INCOMPLET (reset) ────────────────────────────────
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'uncomplete_module' && $hasProgress) {
    if (!verify_csrf_or_fail($err)) {
        $_SESSION['formation_detail_error'] = $err;
        header('Location: /daniel/project/user/formation_detail.php?id=' . $formation_id);
        exit;
    }
    $module_id = (int)($_POST['module_id'] ?? 0);
    if ($module_id > 0) {
        unset($watchedModules[$module_id]);
        $pdo->prepare("DELETE FROM user_module_progress WHERE user_id = ? AND module_id = ?")
            ->execute([$user_id, $module_id]);

        // Recalculer
        $totalMods = $pdo->prepare("SELECT COUNT(*) FROM modules WHERE formation_id = ?");
        $totalMods->execute([$formation_id]);
        $total = (int)$totalMods->fetchColumn();

        $doneMods = $pdo->prepare("SELECT COUNT(*) FROM user_module_progress WHERE user_id = ? AND formation_id = ?");
        $doneMods->execute([$user_id, $formation_id]);
        $done = (int)$doneMods->fetchColumn();

        $pct = $total > 0 ? (int)round($done / $total * 100) : 0;
        $colCheck = $pdo->query("SHOW COLUMNS FROM inscriptions LIKE 'progression'")->fetch();
        if ($colCheck) {
            $pdo->prepare("UPDATE inscriptions SET progression = ?, statut = 'en_cours' WHERE user_id = ? AND formation_id = ?")
                ->execute([$pct, $user_id, $formation_id]);
        } else {
            $pdo->prepare("UPDATE inscriptions SET statut = 'en_cours' WHERE user_id = ? AND formation_id = ?")
                ->execute([$user_id, $formation_id]);
        }
    }
    header('Location: /daniel/project/user/formation_detail.php?id=' . $formation_id . '#module-' . $module_id);
    exit;
}

// ─── MODULES ──────────────────────────────────────────────────────────────────
$modules = [];
$completedModules = [];

if ($hasModules) {
    $mstmt = $pdo->prepare("SELECT * FROM modules WHERE formation_id = ? ORDER BY ordre ASC");
    $mstmt->execute([$formation_id]);
    $modules = $mstmt->fetchAll();
}

if ($hasProgress && !empty($modules)) {
    $cpstmt = $pdo->prepare("SELECT module_id FROM user_module_progress WHERE user_id = ? AND formation_id = ?");
    $cpstmt->execute([$user_id, $formation_id]);
    $completedModules = array_column($cpstmt->fetchAll(), 'module_id');
}

$totalModules = count($modules);
$doneModules  = count($completedModules);
$progressPct  = $totalModules > 0 ? round($doneModules / $totalModules * 100) : 0;

$domainesMeta = domaines_meta($pdo);

?>
<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="csrf-token" content="<?= htmlspecialchars(csrf_token(), ENT_QUOTES, 'UTF-8') ?>">
    <meta name="video-finish-url" content="/daniel/project/user/formation_detail.php?id=<?= $formation_id ?>">
    <title><?= htmlspecialchars($formation['titre']) ?> — CFTP-L2C</title>
    <link rel="icon" type="image/png" href="/daniel/project/uploads/logo/Logo-L2Cs-autres-q0b375dd1csv1nwrlinbg73anylxsjdokb89hchglc.png">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.0/font/bootstrap-icons.css" rel="stylesheet">
    <link href="/daniel/project/assets/css/style.css" rel="stylesheet">
    <script defer src="/daniel/project/assets/js/module-video-player.js?v=2026041806"></script>
    <style>
        :root {
            --brand: #2471d9;
            --brand2: #4e9af1;
            --success: #27ae60;
            --gold: #f39c12;
        }

        /* ── HERO ── */
        .formation-hero {
            background: linear-gradient(135deg, #0f1c2e 0%, #1a2d47 55%, #1e3a5f 100%);
            padding: 36px 0 48px;
            position: relative;
            overflow: hidden;
        }
        .formation-hero::before {
            content: '';
            position: absolute;
            inset: 0;
            background: radial-gradient(600px at 80% 50%, rgba(36,113,217,.25), transparent 70%);
        }
        .formation-hero .breadcrumb-item a { color: rgba(255,255,255,.7); text-decoration: none; }
        .formation-hero .breadcrumb-item.active { color: rgba(255,255,255,.5); }
        .formation-hero .breadcrumb-divider { color: rgba(255,255,255,.4); }
        .formation-title {
            color: #fff;
            font-size: clamp(1.4rem, 3vw, 2rem);
            font-weight: 800;
            margin: 12px 0 6px;
        }
        .formation-cat {
            display: inline-flex; align-items: center; gap: 6px;
            background: rgba(255,255,255,.12); border: 1px solid rgba(255,255,255,.2);
            border-radius: 999px; padding: 5px 14px; color: rgba(255,255,255,.9);
            font-size: .82rem; font-weight: 600;
        }

        /* ── PROGRESS BAR ── */
        .progress-section {
            background: #fff;
            border-radius: 20px;
            padding: 24px 28px;
            box-shadow: 0 8px 30px rgba(26,58,96,.1);
            border: 1px solid #dce8f8;
            margin-top: -24px;
            position: relative;
            z-index: 5;
        }
        .progress-label {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 10px;
        }
        .progress-label .title { font-weight: 700; color: #1a2d47; font-size: .95rem; }
        .progress-label .pct {
            font-size: 1.4rem;
            font-weight: 800;
            background: linear-gradient(135deg, var(--brand), var(--brand2));
            -webkit-background-clip: text;
            -webkit-text-fill-color: transparent;
        }
        .big-progress {
            height: 14px;
            border-radius: 999px;
            background: #e8f1ff;
            overflow: hidden;
            position: relative;
        }
        .big-progress-fill {
            height: 100%;
            border-radius: 999px;
            background: linear-gradient(90deg, var(--brand), var(--brand2), #7ec8fb);
            background-size: 200% 100%;
            animation: shimmerBar 2.5s linear infinite;
            transition: width .8s cubic-bezier(.4,0,.2,1);
            min-width: 4px;
        }
        .big-progress-fill.complete {
            background: linear-gradient(90deg, var(--success), #2ecc71);
        }
        @keyframes shimmerBar {
            0%   { background-position: 0% 50%; }
            100% { background-position: 200% 50%; }
        }
        .progress-stats {
            display: flex;
            gap: 20px;
            margin-top: 12px;
            flex-wrap: wrap;
        }
        .ps-item {
            display: flex;
            align-items: center;
            gap: 6px;
            font-size: .82rem;
            color: #6b7c93;
        }
        .ps-item .num { font-weight: 700; color: #1a2d47; }
        .ps-item .dot {
            width: 10px; height: 10px; border-radius: 50%; flex-shrink: 0;
        }

        /* ── MODULE CARDS ── */
        .module-card {
            background: #fff;
            border: 1.5px solid #dce8f8;
            border-radius: 16px;
            overflow: hidden;
            transition: box-shadow .2s, border-color .2s, transform .2s;
            position: relative;
        }
        .module-card:hover {
            box-shadow: 0 12px 32px rgba(36,113,217,.12);
            border-color: #b8d5fb;
        }
        .module-card.completed {
            border-color: #a8d5b5;
            background: linear-gradient(135deg, #f0fff4, #fff);
        }
        .module-card.locked {
            opacity: .7;
            border-color: #e2e8f0;
        }
        .module-header {
            padding: 18px 20px 14px;
            display: flex;
            align-items: flex-start;
            gap: 14px;
        }
        .module-num {
            width: 38px; height: 38px; border-radius: 50%; flex-shrink: 0;
            display: flex; align-items: center; justify-content: center;
            font-weight: 800; font-size: .9rem;
        }
        .num-active   { background: linear-gradient(135deg, var(--brand), var(--brand2)); color: #fff; }
        .num-done     { background: linear-gradient(135deg, var(--success), #2ecc71); color: #fff; }
        .num-locked   { background: #e8ecf0; color: #9aaab8; }
        .module-title { font-weight: 700; color: #1a2d47; font-size: 1rem; margin-bottom: 4px; }
        .module-desc  { color: #6b7c93; font-size: .85rem; line-height: 1.5; }
        .module-meta  {
            display: flex; gap: 10px; flex-wrap: wrap;
            padding: 0 20px 14px;
        }
        .meta-chip {
            display: inline-flex; align-items: center; gap: 5px;
            background: #f0f5ff; color: #2471d9;
            border: 1px solid #d4e4ff; border-radius: 999px;
            padding: 4px 10px; font-size: .75rem; font-weight: 600;
        }
        .meta-chip.done { background: #e8f8f2; color: var(--success); border-color: #c3e6cb; }

        /* ── VIDEO THUMBNAIL ── */
        .video-section { padding: 0 20px 16px; }
        .video-cover {
            position: relative;
            border-radius: 12px;
            overflow: hidden;
            background: #0f1c2e;
            cursor: pointer;
            height: 180px;
            width: 100%;
            border: 0;
            padding: 0;
            display: flex;
            align-items: center;
            justify-content: center;
            color: inherit;
            text-decoration: none;
            font: inherit;
            appearance: none;
        }
        .video-cover:focus-visible {
            outline: 3px solid rgba(36,113,217,.35);
            outline-offset: 3px;
        }
        .video-cover img { width: 100%; height: 100%; object-fit: cover; opacity: .85; }
        .video-cover video { width: 100%; height: 100%; object-fit: cover; opacity: .85; }
        .video-cover:disabled {
            cursor: not-allowed;
        }
        .video-cover:disabled img,
        .video-cover:disabled video {
            opacity: .45;
            filter: grayscale(.25);
        }
        .video-cover-lock {
            position: absolute;
            inset: 0;
            display: flex;
            align-items: center;
            justify-content: center;
            color: #fff;
            background: rgba(15,28,46,.45);
            font-size: .85rem;
            font-weight: 700;
            gap: 7px;
        }
        .video-play-btn {
            position: absolute;
            width: 60px; height: 60px;
            background: rgba(255,255,255,.92);
            border-radius: 50%;
            display: flex; align-items: center; justify-content: center;
            font-size: 1.5rem;
            color: var(--brand);
            box-shadow: 0 8px 24px rgba(0,0,0,.25);
            transition: transform .2s, box-shadow .2s;
        }
        .video-cover:hover .video-play-btn {
            transform: scale(1.1);
            box-shadow: 0 12px 32px rgba(0,0,0,.35);
        }
        .video-cover .no-video-msg {
            color: rgba(255,255,255,.4);
            font-size: .85rem;
            text-align: center;
        }
        .resource-video-thumb {
            width: 116px;
            height: 72px;
            border: 0;
            border-radius: 8px;
            overflow: hidden;
            background: #0f1c2e;
            position: relative;
            flex-shrink: 0;
            padding: 0;
            cursor: pointer;
        }
        .resource-video-thumb img,
        .resource-video-thumb video {
            width: 100%;
            height: 100%;
            object-fit: cover;
            display: block;
            opacity: .86;
        }
        .resource-video-thumb .play-overlay {
            position: absolute;
            inset: 0;
            display: flex;
            align-items: center;
            justify-content: center;
            color: #fff;
            font-size: 1.55rem;
            background: rgba(0,0,0,.24);
        }

        /* ── MODULE ACTIONS ── */
        .module-actions {
            padding: 14px 20px 18px;
            border-top: 1px solid #f0f5ff;
            background: #fafcff;
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 10px;
        }
        .btn-complete {
            background: linear-gradient(135deg, var(--brand), var(--brand2));
            color: #fff;
            border: none;
            border-radius: 10px;
            padding: 10px 20px;
            font-weight: 700;
            font-size: .85rem;
            cursor: pointer;
            display: flex;
            align-items: center;
            gap: 7px;
            transition: transform .2s, box-shadow .2s;
            box-shadow: 0 4px 14px rgba(36,113,217,.3);
        }
        .btn-complete:hover {
            transform: translateY(-1px);
            box-shadow: 0 8px 20px rgba(36,113,217,.4);
        }
        .btn-complete:disabled,
        .btn-complete[disabled]:hover {
            cursor: not-allowed;
            opacity: .55;
            transform: none;
            box-shadow: none;
            background: #9aaab8;
        }
        .watch-hint.ready {
            color: #16a34a !important;
            font-weight: 700;
        }
        .btn-done-badge {
            display: flex;
            align-items: center;
            gap: 7px;
            color: var(--success);
            font-weight: 700;
            font-size: .85rem;
        }
        .btn-undo {
            background: transparent;
            border: 1px solid #e2e8f0;
            color: #9aaab8;
            border-radius: 8px;
            padding: 7px 14px;
            font-size: .78rem;
            cursor: pointer;
            transition: all .2s;
        }
        .btn-undo:hover { border-color: #e53935; color: #e53935; }

        /* ── COMPLETION BANNER ── */
        .completion-banner {
            background: linear-gradient(135deg, #0a3d1f, #1a5c34);
            border-radius: 16px;
            padding: 28px 32px;
            color: #fff;
            text-align: center;
            margin-bottom: 24px;
            position: relative;
            overflow: hidden;
        }
        .completion-banner::before {
            content: '';
            position: absolute;
            inset: 0;
            background: radial-gradient(500px at 50% 0%, rgba(39,174,96,.35), transparent 70%);
        }
        .trophy-icon { font-size: 3rem; margin-bottom: 12px; animation: bounceIn .6s ease both; }
        @keyframes bounceIn {
            0% { transform: scale(0); opacity: 0; }
            60% { transform: scale(1.2); opacity: 1; }
            100% { transform: scale(1); }
        }
        .completion-banner h3 { font-weight: 800; font-size: 1.5rem; margin-bottom: 6px; position: relative; }
        .completion-banner p  { opacity: .85; font-size: .95rem; position: relative; }

        /* ── VIDEO PLAYER MODAL ── */
        #videoPlayerContainer { aspect-ratio: 16/9; }

        @media (max-width: 767px) {
            .formation-hero { padding: 24px 0 36px; }
            .progress-section { padding: 18px 16px; }
            .module-header { gap: 10px; }
            .video-cover { height: 140px; }
        }
    </style>
</head>
<body>
<?php include '../user/sidebar.php'; ?>

<div class="main-content">
    <div class="topbar">
        <div class="d-flex align-items-center gap-3">
            <button class="sidebar-toggle" onclick="toggleSidebar()"><i class="bi bi-list"></i></button>
            <h6 class="mb-0" style="max-width:300px;overflow:hidden;text-overflow:ellipsis;white-space:nowrap;">
                <?= htmlspecialchars($formation['titre']) ?>
            </h6>
        </div>
        <a href="/daniel/project/user/mes_formations.php" class="btn btn-sm btn-outline-secondary">
            <i class="bi bi-arrow-left me-1"></i>Mes formations
        </a>
    </div>

    <!-- Hero -->
    <div class="formation-hero">
        <div class="container-fluid px-4">
            <nav aria-label="breadcrumb" style="--bs-breadcrumb-divider:'/';">
                <ol class="breadcrumb" style="font-size:.82rem;">
                    <li class="breadcrumb-item"><a href="/daniel/project/user/mes_formations.php">Mes formations</a></li>
                    <li class="breadcrumb-item active"><?= htmlspecialchars($formation['titre']) ?></li>
                </ol>
            </nav>
            <div class="d-flex align-items-start justify-content-between flex-wrap gap-3">
                <div>
                    <?php if (!empty($formation['categorie'])): ?>
                    <span class="formation-cat">
                        <i class="bi bi-grid-3x3-gap-fill"></i><?= htmlspecialchars($formation['categorie']) ?>
                    </span>
                    <?php endif; ?>
                    <h1 class="formation-title"><?= htmlspecialchars($formation['titre']) ?></h1>
                    <?php if ($inscription['statut'] === 'termine'): ?>
                        <span style="background:rgba(39,174,96,.25);border:1px solid rgba(39,174,96,.5);color:#7fffb3;border-radius:999px;padding:5px 14px;font-size:.8rem;font-weight:700;">
                            <i class="bi bi-patch-check-fill me-1"></i>Formation terminée
                        </span>
                    <?php else: ?>
                        <span style="background:rgba(255,255,255,.1);border:1px solid rgba(255,255,255,.2);color:rgba(255,255,255,.85);border-radius:999px;padding:5px 14px;font-size:.8rem;font-weight:700;">
                            <i class="bi bi-play-circle me-1"></i>En cours
                        </span>
                    <?php endif; ?>
                </div>
                <div style="color:rgba(255,255,255,.7);font-size:.85rem;text-align:right;">
                    <i class="bi bi-clock me-1"></i><?= $formation['duree'] ?>h de formation<br>
                    <i class="bi bi-collection-play me-1 mt-1"></i><?= $totalModules ?> module<?= $totalModules > 1 ? 's' : '' ?>
                </div>
            </div>
        </div>
    </div>

    <div class="page-body pt-0">
        <div class="container-fluid px-4">

            <!-- ── BARRE DE PROGRESSION ── -->
            <div class="progress-section mb-4">
                <div class="progress-label">
                    <span class="title"><i class="bi bi-bar-chart-steps me-2" style="color:var(--brand);"></i>Votre progression</span>
                    <span class="pct"><?= $progressPct ?>%</span>
                </div>
                <div class="big-progress">
                    <div class="big-progress-fill <?= $progressPct >= 100 ? 'complete' : '' ?>" id="mainProgressFill"
                         style="width:<?= $progressPct ?>%;"></div>
                </div>
                <div class="progress-stats">
                    <div class="ps-item">
                        <div class="dot" style="background:var(--success);"></div>
                        <span class="num"><?= $doneModules ?></span> module<?= $doneModules > 1 ? 's' : '' ?> complété<?= $doneModules > 1 ? 's' : '' ?>
                    </div>
                    <div class="ps-item">
                        <div class="dot" style="background:#dce8f8;"></div>
                        <span class="num"><?= $totalModules - $doneModules ?></span> restant<?= ($totalModules - $doneModules) > 1 ? 's' : '' ?>
                    </div>
                    <div class="ps-item">
                        <div class="dot" style="background:#fde68a;"></div>
                        <span class="num"><?= $totalModules ?></span> total
                    </div>
                    <?php
                    $totalMinutes = array_sum(array_column($modules, 'duree_minutes'));
                    $doneMinutes  = 0;
                    foreach ($modules as $m) {
                        if (in_array($m['id'], $completedModules)) $doneMinutes += $m['duree_minutes'];
                    }
                    $hDone = floor($doneMinutes / 60);
                    $mDone = $doneMinutes % 60;
                    ?>
                    <div class="ps-item">
                        <i class="bi bi-clock" style="color:var(--brand);"></i>
                        <span class="num"><?= $hDone > 0 ? $hDone . 'h' . ($mDone > 0 ? $mDone : '') : $mDone . ' min' ?></span>
                        / <?= round($totalMinutes / 60, 1) ?>h visionnées
                    </div>
                </div>
            </div>

            <?php if ($pageError): ?>
            <div class="alert alert-warning" style="border-radius:10px;">
                <i class="bi bi-exclamation-triangle me-2"></i><?= htmlspecialchars($pageError) ?>
            </div>
            <?php endif; ?>

            <!-- ── BANNIÈRE COMPLÉTION ── -->
            <?php if ($inscription['statut'] === 'termine'): ?>
            <div class="completion-banner">
                <div class="trophy-icon">🏆</div>
                <h3>Félicitations, vous avez terminé cette formation !</h3>
                <p>Vous avez complété les <?= $totalModules ?> modules de <strong><?= htmlspecialchars($formation['titre']) ?></strong>.<br>
                   Continuez sur cette lancée et explorez de nouvelles formations !</p>
                <a href="/daniel/project/user/formations.php" class="btn btn-light btn-sm mt-3 px-4" style="font-weight:700;border-radius:10px;">
                    <i class="bi bi-compass me-1"></i>Explorer d'autres formations
                </a>
            </div>
            <?php endif; ?>

            <!-- ── LISTE DES MODULES ── -->
            <?php if (empty($modules)): ?>
            <div class="text-center py-5">
                <i class="bi bi-collection" style="font-size:2.5rem;color:#ccc;display:block;margin-bottom:12px;"></i>
                <p class="text-muted">Aucun module disponible pour le moment.</p>
            </div>
            <?php else: ?>
            <div class="row g-3">
                <?php foreach ($modules as $i => $mod):
                    $isDone   = in_array($mod['id'], $completedModules);
                    $previousDone = $i === 0 || in_array($modules[$i - 1]['id'], $completedModules);
                    $isActive = !$isDone && $previousDone;
                    $ytId     = ($mod['video_type'] === 'youtube') ? extract_yt_id_detail($mod['video_url'] ?? '') : '';
                    $ytThumb  = $ytId ? "https://i.ytimg.com/vi/{$ytId}/mqdefault.jpg" : '';
                    $fallbackThumb = !empty($formation['image_path'])
                        ? $formation['image_path']
                        : resolve_domain_image_url($formation['categorie'] ?? 'Formations', $domainesMeta);
                    $hasVideo = ($mod['video_type'] === 'youtube' && $ytId) || ($mod['video_type'] === 'upload' && $mod['video_fichier']);
                    $canWatchVideo = $hasVideo && ($isDone || $isActive);
                    $isWatched = $isDone || !$hasVideo || !empty($watchedModules[$mod['id']]);
                ?>
                <div class="col-lg-6" id="module-<?= $mod['id'] ?>">
                    <div class="module-card <?= $isDone ? 'completed' : ($isActive ? '' : 'locked') ?>">

                        <div class="module-header">
                            <div class="module-num <?= $isDone ? 'num-done' : ($isActive ? 'num-active' : 'num-locked') ?>">
                                <?php if ($isDone): ?>
                                    <i class="bi bi-check-lg"></i>
                                <?php else: ?>
                                    <?= str_pad($mod['ordre'], 2, '0', STR_PAD_LEFT) ?>
                                <?php endif; ?>
                            </div>
                            <div class="flex-grow-1">
                                <div class="module-title"><?= htmlspecialchars($mod['titre']) ?></div>
                                <?php if ($mod['description']): ?>
                                <div class="module-desc"><?= htmlspecialchars($mod['description']) ?></div>
                                <?php endif; ?>
                            </div>
                        </div>

                        <div class="module-meta">
                            <span class="meta-chip <?= $isDone ? 'done' : '' ?>">
                                <i class="bi bi-clock"></i><?= $mod['duree_minutes'] < 60 ? $mod['duree_minutes'] . ' min' : round($mod['duree_minutes'] / 60, 1) . 'h' ?>
                            </span>
                            <?php if ($hasVideo): ?>
                            <span class="meta-chip <?= $isDone ? 'done' : '' ?>">
                                <?php if ($mod['video_type'] === 'youtube'): ?>
                                    <i class="bi bi-youtube text-danger"></i>Vidéo YouTube
                                <?php else: ?>
                                    <i class="bi bi-camera-video"></i>Vidéo
                                <?php endif; ?>
                            </span>
                            <?php endif; ?>
                            <?php if ($isDone): ?>
                            <span class="meta-chip done"><i class="bi bi-patch-check-fill"></i>Complété</span>
                            <?php endif; ?>
                        </div>

                        <!-- VIDEO -->
                        <?php if ($hasVideo): ?>
                        <div class="video-section">
                            <?php if ($mod['video_type'] === 'youtube' && $ytId): ?>
                            <button type="button"
                                    class="video-cover <?= $canWatchVideo ? 'js-open-video' : '' ?>"
                                    data-video-type="youtube"
                                    data-video-id="<?= htmlspecialchars($ytId, ENT_QUOTES, 'UTF-8') ?>"
                                    data-module-id="<?= $mod['id'] ?>"
                                    aria-label="Lire la vidéo du module <?= htmlspecialchars($mod['titre'], ENT_QUOTES, 'UTF-8') ?>"
                                    <?= $canWatchVideo ? '' : 'disabled' ?>>
                                <img src="<?= htmlspecialchars($ytThumb, ENT_QUOTES, 'UTF-8') ?>"
                                     alt="Couverture de la vidéo"
                                     loading="lazy"
                                     onerror="this.onerror=null;this.src='<?= htmlspecialchars($fallbackThumb, ENT_QUOTES, 'UTF-8') ?>';">
                                <?php if ($canWatchVideo): ?>
                                    <span class="video-play-btn"><i class="bi bi-play-fill"></i></span>
                                <?php else: ?>
                                    <span class="video-cover-lock"><i class="bi bi-lock"></i>Module verrouillé</span>
                                <?php endif; ?>
                            </button>
                            <?php elseif ($mod['video_type'] === 'upload' && $mod['video_fichier']): ?>
                            <button type="button"
                                    class="video-cover <?= $canWatchVideo ? 'js-open-video' : '' ?>"
                                    data-video-type="upload"
                                    data-video-file="<?= htmlspecialchars($mod['video_fichier'], ENT_QUOTES, 'UTF-8') ?>"
                                    data-module-id="<?= $mod['id'] ?>"
                                    aria-label="Lire la vidéo du module <?= htmlspecialchars($mod['titre'], ENT_QUOTES, 'UTF-8') ?>"
                                    <?= $canWatchVideo ? '' : 'disabled' ?>>
                                <video src="/daniel/project/uploads/<?= htmlspecialchars($mod['video_fichier']) ?>"
                                       muted preload="metadata" style="pointer-events:none;"></video>
                                <?php if ($canWatchVideo): ?>
                                    <span class="video-play-btn"><i class="bi bi-play-fill"></i></span>
                                <?php else: ?>
                                    <span class="video-cover-lock"><i class="bi bi-lock"></i>Module verrouillé</span>
                                <?php endif; ?>
                            </button>
                            <?php endif; ?>
                        </div>
                        <?php endif; ?>

                        <div class="module-actions">
                            <?php if ($isDone): ?>
                                <div class="btn-done-badge">
                                    <i class="bi bi-patch-check-fill" style="font-size:1.2rem;"></i>
                                    Module terminé
                                </div>
                                <form method="POST" class="d-inline">
                                    <?= csrf_input() ?>
                                    <input type="hidden" name="action" value="uncomplete_module">
                                    <input type="hidden" name="module_id" value="<?= $mod['id'] ?>">
                                    <button type="submit" class="btn-undo" title="Marquer comme non terminé">
                                        <i class="bi bi-arrow-counterclockwise me-1"></i>Réinitialiser
                                    </button>
                                </form>
                            <?php elseif ($isActive): ?>
                                <small class="text-muted watch-hint <?= $isWatched ? 'ready' : '' ?>" data-watch-hint="<?= $mod['id'] ?>">
                                    <i class="bi <?= $isWatched ? 'bi-check-circle-fill' : 'bi-info-circle' ?> me-1"></i>
                                    <?php if ($hasVideo): ?>
                                        <?= $isWatched ? 'Vidéo terminée, vous pouvez valider le module' : 'Regardez la vidéo jusqu’à la fin pour débloquer la validation' ?>
                                    <?php else: ?>
                                        Lisez le contenu puis marquez comme terminé
                                    <?php endif; ?>
                                </small>
                                <form method="POST" class="d-inline">
                                    <?= csrf_input() ?>
                                    <input type="hidden" name="action" value="complete_module">
                                    <input type="hidden" name="module_id" value="<?= $mod['id'] ?>">
                                    <button type="submit" class="btn-complete" data-complete-module-id="<?= $mod['id'] ?>" <?= $isWatched ? '' : 'disabled' ?>>
                                        <i class="bi bi-check-circle-fill"></i><?= $isWatched ? 'Marquer terminé' : 'Vidéo non terminée' ?>
                                    </button>
                                </form>
                            <?php else: ?>
                                <small style="color:#9aaab8;"><i class="bi bi-lock me-1"></i>Terminez le module précédent pour débloquer</small>
                            <?php endif; ?>
                        </div>
                    </div>
                </div>
                <?php endforeach; ?>
            </div>
            <?php endif; ?>

            <!-- Ressources supplémentaires -->
            <?php
            $hasResourceVideoUrl = (bool)$pdo->query("SHOW COLUMNS FROM ressources LIKE 'video_url'")->fetch();
            $ressourceSql = $hasResourceVideoUrl
                ? "SELECT * FROM ressources WHERE formation_id = ? AND (fichier != '' OR (video_url IS NOT NULL AND video_url != '')) ORDER BY id"
                : "SELECT * FROM ressources WHERE formation_id = ? AND fichier != '' ORDER BY id";
            $ressources = $pdo->prepare($ressourceSql);
            $ressources->execute([$formation_id]);
            $ressources = $ressources->fetchAll();
            ?>
            <?php if (!empty($ressources)): ?>
            <div class="card mt-4">
                <div class="card-header"><i class="bi bi-folder2-open me-2 text-primary"></i>Ressources de la formation</div>
                <div class="card-body">
                    <?php foreach ($ressources as $r): ?>
                    <?php
                        $resourceFile = $r['fichier'] ?? '';
                        $resourceType = $r['type'] ?? 'other';
                        $resourceExt = strtolower(pathinfo($resourceFile, PATHINFO_EXTENSION));
                        $resourceVideoType = $hasResourceVideoUrl ? ($r['video_type'] ?? '') : '';
                        $resourceYtId = ($resourceVideoType === 'youtube') ? extract_yt_id_detail($r['video_url'] ?? '') : '';
                        $resourceIsUploadVideo = !$resourceYtId && ($resourceVideoType === 'upload' || $resourceType === 'video' || in_array($resourceExt, ['mp4','webm','ogg','mov','avi']));
                        $resourceFileExists = $resourceFile !== '' && is_file(__DIR__ . '/../uploads/' . $resourceFile);
                        $resourceUploadUrl = $resourceFile !== '' ? '/daniel/project/uploads/' . rawurlencode($resourceFile) : '';
                        $resourceIconType = $resourceYtId || $resourceIsUploadVideo ? 'video' : ($resourceType === 'pdf' ? 'pdf' : 'other');
                        if ($resourceFile === '' && !$resourceYtId) continue;
                    ?>
                    <div class="resource-item">
                        <?php if ($resourceYtId): ?>
                            <button type="button"
                                    class="resource-video-thumb"
                                    onclick="return openVideo('youtube', <?= json_encode($resourceYtId) ?>, '', '')"
                                    aria-label="Visionner <?= htmlspecialchars($r['nom'], ENT_QUOTES, 'UTF-8') ?>">
                                <img src="https://i.ytimg.com/vi/<?= htmlspecialchars($resourceYtId, ENT_QUOTES, 'UTF-8') ?>/mqdefault.jpg"
                                     alt="Couverture vidéo" loading="lazy">
                                <span class="play-overlay"><i class="bi bi-play-circle-fill"></i></span>
                            </button>
                        <?php elseif ($resourceIsUploadVideo && $resourceFileExists): ?>
                            <button type="button"
                                    class="resource-video-thumb"
                                    onclick="return openVideo('upload', '', <?= json_encode($resourceFile) ?>, '')"
                                    aria-label="Visionner <?= htmlspecialchars($r['nom'], ENT_QUOTES, 'UTF-8') ?>">
                                <video src="<?= htmlspecialchars($resourceUploadUrl, ENT_QUOTES, 'UTF-8') ?>" muted preload="metadata"></video>
                                <span class="play-overlay"><i class="bi bi-play-circle-fill"></i></span>
                            </button>
                        <?php else: ?>
                            <div class="resource-icon <?= htmlspecialchars($resourceIconType, ENT_QUOTES, 'UTF-8') ?>">
                                <?php if ($resourceIsUploadVideo): ?>
                                    <i class="bi bi-camera-video"></i>
                                <?php elseif ($resourceType === 'pdf'): ?>
                                    <i class="bi bi-file-earmark-pdf"></i>
                                <?php else: ?>
                                    <i class="bi bi-file-earmark"></i>
                                <?php endif; ?>
                            </div>
                        <?php endif; ?>
                        <div class="flex-grow-1">
                            <div style="font-weight:500;"><?= htmlspecialchars($r['nom']) ?></div>
                            <?php if ($resourceYtId): ?>
                                <small class="text-muted"><i class="bi bi-youtube text-danger me-1"></i>Vidéo YouTube</small>
                            <?php elseif ($resourceIsUploadVideo): ?>
                                <small class="text-muted"><i class="bi bi-camera-video me-1"></i>Vidéo</small>
                            <?php else: ?>
                                <small class="text-muted"><?= strtoupper(htmlspecialchars($resourceType)) ?></small>
                            <?php endif; ?>
                        </div>
                        <?php if ($resourceYtId): ?>
                        <button type="button"
                                class="btn btn-sm btn-outline-danger"
                                onclick="return openVideo('youtube', <?= json_encode($resourceYtId) ?>, '', '')">
                            <i class="bi bi-play-fill me-1"></i>Visionner
                        </button>
                        <?php elseif ($resourceIsUploadVideo && $resourceFileExists): ?>
                        <button type="button"
                                class="btn btn-sm btn-outline-primary"
                                onclick="return openVideo('upload', '', <?= json_encode($resourceFile) ?>, '')">
                            <i class="bi bi-play-fill me-1"></i>Visionner
                        </button>
                        <?php elseif ($resourceFileExists): ?>
                        <a href="<?= htmlspecialchars($resourceUploadUrl, ENT_QUOTES, 'UTF-8') ?>" target="_blank" class="btn btn-sm btn-outline-primary">
                            <i class="bi bi-eye me-1"></i>Ouvrir
                        </a>
                        <?php else: ?>
                        <span class="badge text-bg-secondary">Fichier indisponible</span>
                        <?php endif; ?>
                    </div>
                    <?php endforeach; ?>
                </div>
            </div>
            <?php endif; ?>

        </div>
    </div>
</div>

<!-- ═══ VIDEO PLAYER MODAL ═══ -->
<div class="modal fade" id="videoModal" tabindex="-1">
    <div class="modal-dialog modal-xl modal-dialog-centered">
        <div class="modal-content bg-black border-0" style="border-radius:16px;">
            <div class="modal-header border-0 pb-1">
                <span class="text-white fw-bold fs-6" id="videoModalTitle"><i class="bi bi-play-circle me-2"></i>Lecture</span>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" id="videoModalClose"></button>
            </div>
            <div class="modal-body p-0" id="videoPlayerContainer"></div>
        </div>
    </div>
</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>
