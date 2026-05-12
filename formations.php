<?php
require_once 'config/security.php';
require_once 'config/db.php';
require_once 'config/domaines.php';

$isLoggedIn = isset($_SESSION['user_id']);
$isAdmin    = $isLoggedIn && (($_SESSION['role'] ?? '') === 'admin');
$dashboardUrl  = $isAdmin ? '/daniel/project/admin/dashboard.php' : '/daniel/project/user/dashboard.php';
$catalogueUrl  = $isAdmin ? '/daniel/project/admin/formations.php' : '/daniel/project/user/formations.php';

$hasExtraFields = (bool)$pdo->query("SHOW COLUMNS FROM formations LIKE 'categorie'")->fetch();

$q      = trim($_GET['q']      ?? '');
$domaine = trim($_GET['domaine'] ?? '');
$niveau = trim($_GET['niveau']  ?? '');
$duree  = (int)($_GET['duree']  ?? 0);

$where = []; $params = [];
if ($q !== '') {
    if ($hasExtraFields) {
        $where[] = "(f.titre LIKE ? OR f.description LIKE ? OR f.categorie LIKE ?)";
        $params  = array_merge($params, ["%$q%","%$q%","%$q%"]);
    } else {
        $where[] = "(f.titre LIKE ? OR f.description LIKE ?)";
        $params  = array_merge($params, ["%$q%","%$q%"]);
    }
}
if ($hasExtraFields && $domaine !== '') { $where[] = 'f.categorie = ?'; $params[] = $domaine; }
if ($hasExtraFields && $niveau  !== '') { $where[] = 'f.niveau = ?';    $params[] = $niveau; }
if ($duree > 0)                          { $where[] = 'f.duree <= ?';    $params[] = $duree; }

$sql = 'SELECT f.* FROM formations f' . (!empty($where) ? ' WHERE '.implode(' AND ',$where) : '');
$sql .= ' ORDER BY ' . ($hasExtraFields ? 'f.categorie, f.titre' : 'f.created_at DESC');
$stmt = $pdo->prepare($sql); $stmt->execute($params);
$formations = $stmt->fetchAll();

$domaines = $hasExtraFields
    ? $pdo->query("SELECT DISTINCT categorie FROM formations WHERE categorie IS NOT NULL AND categorie <> '' ORDER BY categorie")->fetchAll(PDO::FETCH_COLUMN)
    : [];
$niveaux = ['Débutant', 'Intermédiaire', 'Avancé'];

$grouped = [];
foreach ($formations as $f) {
    $k = $hasExtraFields ? ($f['categorie'] ?: 'Autres domaines') : 'Formations';
    $grouped[$k][] = $f;
}

$domainesMeta = domaines_meta($pdo);

// Stats globales
$totalFormations = $pdo->query("SELECT COUNT(*) FROM formations")->fetchColumn();
$totalDomaines   = $hasExtraFields ? $pdo->query("SELECT COUNT(DISTINCT categorie) FROM formations WHERE categorie != ''")->fetchColumn() : 1;
$totalInscrits   = $pdo->query("SELECT COUNT(DISTINCT user_id) FROM inscriptions")->fetchColumn();
?>
<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Catalogue des formations — CFTP-L2C</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.0/font/bootstrap-icons.css" rel="stylesheet">
    <style>
        :root {
            --brand: #2471d9;
            --brand2: #4e9af1;
            --dark: #0f1c2e;
            --ink: #1a2d47;
            --muted: #5e7189;
            --bg: #eef3fb;
            --card-border: #dce8f8;
        }

        * { box-sizing: border-box; }
        body {
            font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif;
            background: var(--bg);
            color: var(--ink);
            margin: 0;
        }

        /* ═══ NAVBAR ═══ */
        .top-nav {
            position: sticky; top: 0; z-index: 100;
            background: rgba(15,28,46,.95);
            backdrop-filter: blur(12px);
            border-bottom: 1px solid rgba(255,255,255,.08);
            padding: 0 32px;
            height: 64px;
            display: flex; align-items: center; justify-content: space-between;
        }
        .nav-brand { color: #fff; text-decoration: none; font-weight: 800; font-size: 1.3rem; }
        .nav-brand span { color: var(--brand2); }
        .nav-actions { display: flex; gap: 10px; align-items: center; }

        /* ═══ HERO ═══ */
        .hero {
            background:
                radial-gradient(900px 400px at 10% 20%, rgba(36,113,217,.3), transparent 60%),
                radial-gradient(700px 350px at 90% 80%, rgba(78,154,241,.2), transparent 65%),
                linear-gradient(150deg, #0a1525 0%, #132240 40%, #1a3560 70%, #1e4a78 100%);
            padding: 80px 0 110px;
            position: relative;
            overflow: hidden;
        }
        .hero::after {
            content: ''; position: absolute; inset: auto 0 0;
            height: 100px;
            background: linear-gradient(to bottom, transparent, var(--bg));
        }
        /* Animated dots background */
        .hero-dots {
            position: absolute; inset: 0;
            background-image: radial-gradient(rgba(78,154,241,.18) 1px, transparent 1px);
            background-size: 36px 36px;
            opacity: .5;
        }
        /* Floating shapes */
        .hero-shape {
            position: absolute; border-radius: 50%;
            opacity: .06; animation: floatShape 10s ease-in-out infinite;
        }
        .shape-1 { width:500px; height:500px; background:#4e9af1; top:-100px; right:-100px; animation-delay:0s; }
        .shape-2 { width:300px; height:300px; background:#fff; bottom:-60px; left:-60px; animation-delay:3s; }
        .shape-3 { width:200px; height:200px; background:#7ec8fb; top:40%; left:25%; animation-delay:6s; }
        @keyframes floatShape {
            0%,100% { transform:scale(1) translateY(0); }
            50%      { transform:scale(1.08) translateY(-20px); }
        }

        .hero-content { position:relative; z-index:2; }
        .hero-eyebrow {
            display: inline-flex; align-items: center; gap: 8px;
            background: rgba(255,255,255,.1); border: 1px solid rgba(255,255,255,.18);
            border-radius: 999px; padding: 7px 16px;
            color: rgba(255,255,255,.9); font-size: .8rem; font-weight: 700;
            letter-spacing: .3px; margin-bottom: 22px;
        }
        .hero-eyebrow .dot { width:7px; height:7px; border-radius:50%; background:#4e9af1; animation:pulse 1.5s ease-in-out infinite; }
        @keyframes pulse {
            0%,100% { opacity:1; transform:scale(1); }
            50%      { opacity:.5; transform:scale(1.4); }
        }
        .hero-title {
            font-size: clamp(2.1rem, 4.5vw, 3.6rem);
            font-weight: 900;
            line-height: 1.06;
            color: #fff;
            margin-bottom: 18px;
            letter-spacing: -.5px;
        }
        .hero-title .accent { color: var(--brand2); }
        .hero-sub {
            color: rgba(255,255,255,.75);
            font-size: 1.1rem;
            max-width: 660px;
            line-height: 1.65;
            margin-bottom: 36px;
        }
        .hero-stats {
            display: flex; gap: 36px; flex-wrap: wrap; margin-top: 8px;
        }
        .hero-stat strong {
            display: block; font-size: 2rem; font-weight: 900;
            color: #fff; line-height: 1;
        }
        .hero-stat span { color: rgba(255,255,255,.55); font-size: .78rem; text-transform: uppercase; letter-spacing: .5px; margin-top: 3px; display: block; }

        /* ═══ SEARCH BAR ═══ */
        .search-card {
            margin-top: -40px; position: relative; z-index: 10;
            background: rgba(255,255,255,.97);
            border-radius: 22px;
            box-shadow: 0 20px 60px rgba(15,28,46,.18);
            border: 1px solid #d8e8f7;
            padding: 28px 32px;
        }
        .search-card .form-control,
        .search-card .form-select {
            border-radius: 12px; border: 1.5px solid #d8e8f7;
            min-height: 48px; font-size: .92rem;
            background: #f8fbff;
        }
        .search-card .form-control:focus,
        .search-card .form-select:focus {
            border-color: var(--brand); box-shadow: 0 0 0 4px rgba(36,113,217,.1);
        }
        .search-card .form-label { font-weight: 700; color: #304861; margin-bottom: 7px; font-size: .82rem; text-transform: uppercase; letter-spacing: .4px; }
        .btn-search {
            background: linear-gradient(135deg, var(--brand), var(--brand2));
            border: none; border-radius: 12px; color: #fff;
            height: 48px; min-width: 52px;
            box-shadow: 0 4px 14px rgba(36,113,217,.35);
            transition: transform .2s, box-shadow .2s;
        }
        .btn-search:hover { transform: translateY(-1px); box-shadow: 0 8px 20px rgba(36,113,217,.4); }

        /* ═══ SECTION HEADER ═══ */
        .section-header {
            display: flex; align-items: center; justify-content: space-between;
            padding: 32px 0 0;
        }
        .section-title {
            font-weight: 700; color: #304861; font-size: .88rem;
            text-transform: uppercase; letter-spacing: .6px;
        }

        /* ═══ DOMAIN HEADER ═══ */
        .domain-block { margin-top: 36px; }
        .domain-head {
            display: flex; align-items: center; justify-content: space-between;
            margin-bottom: 18px; flex-wrap: wrap; gap: 10px;
        }
        .domain-head h3 {
            font-size: clamp(1.5rem, 3vw, 2.1rem);
            font-weight: 900; color: var(--ink);
            margin: 0; letter-spacing: -.3px;
        }
        .domain-count {
            background: linear-gradient(135deg, #e6f0ff, #f0f7ff);
            color: var(--brand); border: 1px solid #cfdeff;
            border-radius: 999px; padding: 7px 16px;
            font-size: .78rem; font-weight: 800;
        }

        /* ═══ DOMAIN BANNER ═══ */
        .domain-banner {
            border-radius: 18px;
            background: linear-gradient(140deg, #0f1c2e, #1a3560);
            border: 1px solid #1e3d6b;
            padding: 20px;
            display: flex; align-items: center; gap: 18px;
            margin-bottom: 20px;
            box-shadow: 0 8px 24px rgba(10,25,50,.15);
            overflow: hidden; position: relative;
        }
        .domain-banner::before {
            content: '';
            position: absolute; inset: 0;
            background: radial-gradient(400px at 80% 50%, rgba(36,113,217,.18), transparent 65%);
        }
        .domain-banner img {
            width: 100px; height: 100px; border-radius: 12px; object-fit: cover;
            border: 2px solid rgba(255,255,255,.15); flex-shrink: 0; position: relative;
        }
        .domain-banner-text { position: relative; }
        .domain-banner-text h6 { color: #fff; font-weight: 800; font-size: 1.15rem; margin: 0 0 6px; }
        .domain-banner-text p  { color: rgba(255,255,255,.7); font-size: .85rem; margin: 0; max-width: 580px; line-height: 1.5; }
        @media (max-width:575px) {
            .domain-banner { flex-wrap: wrap; }
            .domain-banner img { width: 70px; height: 70px; }
        }

        /* ═══ FORMATION CARDS ═══ */
        .f-card {
            background: #fff;
            border: 1.5px solid var(--card-border);
            border-radius: 18px;
            overflow: hidden;
            height: 100%;
            transition: transform .22s, box-shadow .22s, border-color .22s;
            display: flex; flex-direction: column;
        }
        .f-card:hover {
            transform: translateY(-5px);
            box-shadow: 0 20px 44px rgba(26,58,96,.14);
            border-color: #b8d5fb;
        }
        .f-card-img {
            height: 140px; overflow: hidden; position: relative;
            background: linear-gradient(135deg, #1a2d47, #243447);
        }
        .f-card-img img { width:100%; height:100%; object-fit:cover; transition:transform .3s; }
        .f-card:hover .f-card-img img { transform:scale(1.06); }
        .f-card-img .level-badge {
            position: absolute; bottom: 10px; left: 10px;
            background: rgba(0,0,0,.6); backdrop-filter: blur(6px);
            color: #fff; border-radius: 999px; padding: 4px 10px;
            font-size: .68rem; font-weight: 700; letter-spacing: .3px;
        }
        .f-card-body { padding: 16px 18px; flex: 1; display: flex; flex-direction: column; }
        .f-card-duration {
            display: inline-flex; align-items: center; gap: 5px;
            background: linear-gradient(90deg,#e7f0ff,#f2f7ff);
            color: var(--brand); border: 1px solid #d4e4ff;
            border-radius: 999px; padding: 4px 12px;
            font-size: .72rem; font-weight: 800; margin-bottom: 10px;
        }
        .f-card-title {
            font-weight: 800; color: var(--ink); font-size: .95rem;
            margin-bottom: 8px; line-height: 1.3;
            display: -webkit-box; -webkit-line-clamp: 2; -webkit-box-orient: vertical; overflow: hidden;
        }
        .f-card-desc {
            color: var(--muted); font-size: .83rem; line-height: 1.5;
            flex: 1; margin-bottom: 12px;
            display: -webkit-box; -webkit-line-clamp: 3; -webkit-box-orient: vertical; overflow: hidden;
        }
        .f-card-footer {
            display: flex; align-items: center; justify-content: space-between;
            border-top: 1px dashed #dde8f8; padding-top: 12px; gap: 8px;
        }
        .f-card-cat { font-size: .72rem; color: #7b9fc4; font-weight: 600; }
        .cta-btn {
            display: inline-flex; align-items: center; gap: 5px;
            background: linear-gradient(135deg, var(--brand), var(--brand2));
            color: #fff; border: none; border-radius: 10px;
            padding: 8px 16px; font-size: .78rem; font-weight: 700;
            text-decoration: none; cursor: pointer;
            transition: transform .2s, box-shadow .2s;
            box-shadow: 0 3px 10px rgba(36,113,217,.3);
        }
        .cta-btn:hover { transform: translateY(-1px); box-shadow: 0 6px 18px rgba(36,113,217,.4); color: #fff; }
        .cta-btn.outline {
            background: transparent; border: 1.5px solid var(--brand);
            color: var(--brand); box-shadow: none;
        }
        .cta-btn.outline:hover { background: var(--brand); color: #fff; }

        /* ═══ FOOTER MINI ═══ */
        .page-footer {
            text-align: center; padding: 48px 20px 36px;
            color: #9aaab8; font-size: .82rem;
            border-top: 1px solid #dde8f8; margin-top: 48px;
        }

        /* ═══ SEARCH TAGS ═══ */
        .active-filters {
            display: flex; gap: 8px; flex-wrap: wrap; margin-top: 12px;
        }
        .filter-tag {
            display: inline-flex; align-items: center; gap: 5px;
            background: #e7f0ff; color: var(--brand);
            border: 1px solid #cfdeff; border-radius: 999px;
            padding: 4px 12px; font-size: .75rem; font-weight: 600;
        }
        .filter-tag a { color: inherit; text-decoration: none; margin-left: 3px; }

        /* ═══ EMPTY STATE ═══ */
        .empty-state {
            text-align: center; padding: 80px 20px;
        }
        .empty-state i { font-size: 3rem; color: #c0d0e8; display: block; margin-bottom: 16px; }

        @media (max-width:767px) {
            .hero { padding:60px 0 90px; }
            .search-card { padding:20px 16px; margin-top:-30px; }
            .top-nav { padding:0 16px; }
        }
    </style>
</head>
<body>

<!-- ═══ NAVBAR ═══ -->
<nav class="top-nav">
    <a href="/daniel/project/index.php" class="nav-brand"><span>CFTP</span>-L2C</a>
    <div class="nav-actions">
        <?php if ($isLoggedIn): ?>
            <a href="<?= $dashboardUrl ?>" class="btn btn-sm" style="background:rgba(255,255,255,.12);border:1px solid rgba(255,255,255,.2);color:#fff;border-radius:10px;font-weight:600;padding:8px 18px;">
                <i class="bi bi-speedometer2 me-1"></i>Dashboard
            </a>
        <?php else: ?>
            <a href="/daniel/project/login.php" class="btn btn-sm" style="background:transparent;border:1px solid rgba(255,255,255,.25);color:rgba(255,255,255,.85);border-radius:10px;font-weight:600;padding:8px 18px;">
                Connexion
            </a>
            <a href="/daniel/project/register.php" class="cta-btn">
                <i class="bi bi-person-plus-fill"></i>S'inscrire
            </a>
        <?php endif; ?>
    </div>
</nav>

<!-- ═══ HERO ═══ -->
<section class="hero">
    <div class="hero-dots"></div>
    <div class="hero-shape shape-1"></div>
    <div class="hero-shape shape-2"></div>
    <div class="hero-shape shape-3"></div>

    <div class="container hero-content">
        <div class="hero-eyebrow">
            <div class="dot"></div>
            <i class="bi bi-grid-3x3-gap-fill"></i>
            Catalogue officiel CFTP-L2C
        </div>
        <h1 class="hero-title">
            Développez vos compétences,<br>
            <span class="accent">transformez votre carrière.</span>
        </h1>
        <p class="hero-sub">
            Explorez nos formations certifiantes, filtrez par domaine ou niveau,
            et commencez votre progression dès aujourd'hui — à votre rythme.
        </p>
        <div class="hero-stats">
            <div class="hero-stat">
                <strong><?= $totalFormations ?>+</strong>
                <span>Formations</span>
            </div>
            <div class="hero-stat">
                <strong><?= $totalDomaines ?></strong>
                <span>Domaines</span>
            </div>
            <div class="hero-stat">
                <strong><?= $totalInscrits ?>+</strong>
                <span>Apprenants</span>
            </div>
            <div class="hero-stat">
                <strong>100%</strong>
                <span>En ligne</span>
            </div>
        </div>
    </div>
</section>

<!-- ═══ SEARCH BAR ═══ -->
<div class="container" style="position:relative;z-index:10;">
    <div class="search-card">
        <form method="GET" class="row g-3 align-items-end">
            <div class="col-lg-<?= $hasExtraFields ? '4' : '9' ?>">
                <label class="form-label"><i class="bi bi-search me-1" style="color:var(--brand);"></i>Recherche</label>
                <input type="text" name="q" class="form-control" placeholder="Titre, description, domaine..."
                       value="<?= htmlspecialchars($q) ?>">
            </div>
            <?php if ($hasExtraFields): ?>
            <div class="col-lg-3">
                <label class="form-label"><i class="bi bi-grid me-1" style="color:var(--brand);"></i>Domaine</label>
                <select name="domaine" class="form-select">
                    <option value="">Tous les domaines</option>
                    <?php foreach ($domaines as $d): ?>
                    <option value="<?= htmlspecialchars($d) ?>" <?= $domaine===$d?'selected':'' ?>><?= htmlspecialchars($d) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="col-lg-2">
                <label class="form-label"><i class="bi bi-signal me-1" style="color:var(--brand);"></i>Niveau</label>
                <select name="niveau" class="form-select">
                    <option value="">Tous niveaux</option>
                    <?php foreach ($niveaux as $n): ?>
                    <option value="<?= $n ?>" <?= $niveau===$n?'selected':'' ?>><?= $n ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <?php endif; ?>
            <div class="col-lg-<?= $hasExtraFields ? '2' : '2' ?>">
                <label class="form-label"><i class="bi bi-clock me-1" style="color:var(--brand);"></i>Durée max</label>
                <select name="duree" class="form-select">
                    <option value="0">Toutes durées</option>
                    <option value="15" <?= $duree===15?'selected':'' ?>>≤ 15h</option>
                    <option value="25" <?= $duree===25?'selected':'' ?>>≤ 25h</option>
                    <option value="40" <?= $duree===40?'selected':'' ?>>≤ 40h</option>
                    <option value="60" <?= $duree===60?'selected':'' ?>>≤ 60h</option>
                </select>
            </div>
            <div class="col-lg-1 d-flex gap-2">
                <button type="submit" class="btn-search w-100"><i class="bi bi-search"></i></button>
                <?php if ($q || $domaine || $niveau || $duree): ?>
                <a href="/daniel/project/formations.php" class="btn btn-outline-secondary" style="height:48px;width:48px;padding:0;display:flex;align-items:center;justify-content:center;border-radius:12px;">
                    <i class="bi bi-x-lg"></i>
                </a>
                <?php endif; ?>
            </div>
        </form>

        <!-- Active filters display -->
        <?php if ($q || $domaine || $niveau || $duree): ?>
        <div class="active-filters">
            <span style="font-size:.75rem;color:#9aaab8;font-weight:600;align-self:center;">Filtres actifs :</span>
            <?php if ($q): ?><span class="filter-tag"><i class="bi bi-search"></i><?= htmlspecialchars($q) ?></span><?php endif; ?>
            <?php if ($domaine): ?><span class="filter-tag"><i class="bi bi-grid"></i><?= htmlspecialchars($domaine) ?></span><?php endif; ?>
            <?php if ($niveau): ?><span class="filter-tag"><i class="bi bi-signal"></i><?= htmlspecialchars($niveau) ?></span><?php endif; ?>
            <?php if ($duree): ?><span class="filter-tag"><i class="bi bi-clock"></i>≤ <?= $duree ?>h</span><?php endif; ?>
        </div>
        <?php endif; ?>
    </div>
</div>

<!-- ═══ CATALOGUE ═══ -->
<div class="container py-3 pb-5">
    <div class="section-header">
        <span class="section-title">
            <i class="bi bi-collection me-2" style="color:var(--brand);"></i>
            Catalogue organisé par domaine
        </span>
        <a href="/daniel/project/index.php" class="cta-btn outline" style="font-size:.78rem;padding:8px 16px;">
            <i class="bi bi-house"></i>Accueil
        </a>
    </div>

    <?php if (empty($formations)): ?>
    <div class="empty-state">
        <i class="bi bi-search"></i>
        <p style="color:var(--muted);font-size:1rem;">Aucune formation trouvée pour cette recherche.</p>
        <a href="/daniel/project/formations.php" class="cta-btn">
            <i class="bi bi-arrow-clockwise"></i>Réinitialiser
        </a>
    </div>
    <?php else: ?>

    <?php foreach ($grouped as $domain => $items):
        $domainImage  = resolve_domain_image_url($domain, $domainesMeta);
        $domainDesc   = $domainesMeta[$domain]['description'] ?? 'Explorez ce domaine et trouvez la formation adaptée à votre objectif.';
    ?>
    <div class="domain-block">
        <div class="domain-head">
            <h3><?= htmlspecialchars($domain) ?></h3>
            <span class="domain-count"><i class="bi bi-collection me-1"></i><?= count($items) ?> formation<?= count($items) > 1 ? 's' : '' ?></span>
        </div>
        <div class="domain-banner">
            <img src="<?= htmlspecialchars($domainImage) ?>" alt="<?= htmlspecialchars($domain) ?>">
            <div class="domain-banner-text">
                <h6><?= htmlspecialchars($domain) ?></h6>
                <p><?= htmlspecialchars($domainDesc) ?></p>
            </div>
        </div>
        <div class="row g-3">
            <?php foreach ($items as $f):
                $fImg = !empty($f['image_path']) ? $f['image_path'] : resolve_domain_image_url($domain, $domainesMeta);
            ?>
            <div class="col-sm-6 col-lg-4 col-xl-3">
                <div class="f-card">
                    <div class="f-card-img">
                        <img src="<?= htmlspecialchars($fImg) ?>" alt="<?= htmlspecialchars($f['titre']) ?>"
                             onerror="this.style.display='none';">
                        <?php if (!empty($f['niveau'])): ?>
                        <div class="level-badge"><?= htmlspecialchars($f['niveau']) ?></div>
                        <?php endif; ?>
                    </div>
                    <div class="f-card-body">
                        <div class="f-card-duration"><i class="bi bi-clock-fill"></i><?= (int)$f['duree'] ?>h</div>
                        <div class="f-card-title"><?= htmlspecialchars($f['titre']) ?></div>
                        <div class="f-card-desc"><?= htmlspecialchars($f['description'] ?? '') ?></div>
                        <div class="f-card-footer">
                            <span class="f-card-cat"><i class="bi bi-grid me-1"></i><?= htmlspecialchars($domain) ?></span>
                            <?php if ($isLoggedIn): ?>
                                <a class="cta-btn" href="<?= $catalogueUrl ?>">
                                    S'inscrire <i class="bi bi-arrow-right"></i>
                                </a>
                            <?php else: ?>
                                <a class="cta-btn" href="/daniel/project/register.php">
                                    Commencer <i class="bi bi-arrow-right"></i>
                                </a>
                            <?php endif; ?>
                        </div>
                    </div>
                </div>
            </div>
            <?php endforeach; ?>
        </div>
    </div>
    <?php endforeach; ?>
    <?php endif; ?>
</div>

<!-- ═══ FOOTER ═══ -->
<footer class="page-footer">
    <p>© <?= date('Y') ?> <strong style="color:var(--ink);">CFTP-L2C</strong> — Tous droits réservés &nbsp;·&nbsp;
       <a href="/daniel/project/formations.php" style="color:var(--brand);text-decoration:none;">Catalogue</a> &nbsp;·&nbsp;
       <a href="/daniel/project/login.php" style="color:var(--brand);text-decoration:none;">Connexion</a>
    </p>
</footer>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>
