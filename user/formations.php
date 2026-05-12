<?php
require_once '../config/security.php';
require_once '../config/db.php';
require_once '../config/domaines.php';

require_role('user');

$user_id = $_SESSION['user_id'];
$message = flash_get('formation_success') ?? '';
$erreur  = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'inscrire') {
    if (!verify_csrf_or_fail($erreur)) {
        // Erreur CSRF
    } else {
        $formation_id = (int)($_POST['formation_id'] ?? 0);
        $check = $pdo->prepare("SELECT id FROM inscriptions WHERE user_id = ? AND formation_id = ?");
        $check->execute([$user_id, $formation_id]);

        if ($check->fetch()) {
            $erreur = 'Vous êtes déjà inscrit à cette formation.';
        } else {
            $stmt = $pdo->prepare("INSERT INTO inscriptions (user_id, formation_id, date) VALUES (?, ?, CURDATE())");
            $stmt->execute([$user_id, $formation_id]);
            flash_set('formation_success', 'Inscription validée. Félicitations et bonne formation.');
            header('Location: /daniel/project/user/formations.php');
            exit;
        }
    }
}

$recherche = trim($_GET['recherche'] ?? '');
$duree_max = (int)($_GET['duree'] ?? 0);
$domaine = trim($_GET['domaine'] ?? '');
$niveau = trim($_GET['niveau'] ?? '');
$domaines = [];
$niveaux = ['Débutant', 'Intermédiaire', 'Avancé'];
$hasExtraFields = false;

try {
    $q = $pdo->query("SHOW COLUMNS FROM formations LIKE 'categorie'");
    $hasExtraFields = (bool)$q->fetch();
    if ($hasExtraFields) {
        $domaines = $pdo->query("SELECT DISTINCT categorie FROM formations WHERE categorie IS NOT NULL AND categorie <> '' ORDER BY categorie")->fetchAll(PDO::FETCH_COLUMN);
    }
} catch (Throwable $e) {
    $hasExtraFields = false;
}

$where = [];
$params = [];

if ($recherche) {
    if ($hasExtraFields) {
        $where[] = "(f.titre LIKE ? OR f.description LIKE ? OR f.categorie LIKE ?)";
        $params[] = "%$recherche%";
        $params[] = "%$recherche%";
        $params[] = "%$recherche%";
    } else {
        $where[] = "f.titre LIKE ?";
        $params[] = "%$recherche%";
    }
}
if ($duree_max > 0) {
    $where[] = "f.duree <= ?";
    $params[] = $duree_max;
}
if ($hasExtraFields && $domaine !== '') {
    $where[] = "f.categorie = ?";
    $params[] = $domaine;
}
if ($hasExtraFields && $niveau !== '') {
    $where[] = "f.niveau = ?";
    $params[] = $niveau;
}

$sql = "
    SELECT f.*,
        (SELECT COUNT(*) FROM inscriptions WHERE formation_id = f.id AND user_id = ?) as est_inscrit
    FROM formations f
";
$params_final = array_merge([$user_id], $params);

if (!empty($where)) {
    $sql .= " WHERE " . implode(" AND ", $where);
}
$sql .= " ORDER BY f.created_at DESC";

$stmt = $pdo->prepare($sql);
$stmt->execute($params_final);
$formations = $stmt->fetchAll();

$grouped_formations = [];
if ($hasExtraFields) {
    foreach ($formations as $f) {
        $k = $f['categorie'] ?: 'Autres domaines';
        $grouped_formations[$k][] = $f;
    }
}
$domainesMeta = domaines_meta($pdo);
?>
<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Catalogue — CFTP-L2C</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.0/font/bootstrap-icons.css" rel="stylesheet">
    <link href="/daniel/project/assets/css/style.css" rel="stylesheet">
    <style>
        .enroll-success {
            border: 1px solid #bfe8d1;
            border-radius: 14px;
            background: linear-gradient(135deg, #e9fbf1, #d9f6e7);
            box-shadow: 0 10px 24px rgba(34, 163, 100, 0.18);
            padding: 14px 16px;
            margin-bottom: 16px;
            display: flex;
            align-items: center;
            gap: 12px;
            animation: popIn .45s ease;
        }
        .enroll-success .icon-wrap {
            width: 40px;
            height: 40px;
            border-radius: 50%;
            background: linear-gradient(135deg, #2db56a, #1f9b59);
            color: #fff;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            font-size: 1.1rem;
            box-shadow: 0 6px 14px rgba(39, 174, 96, .35);
        }
        .enroll-success strong { color: #155f39; font-size: .95rem; display: block; line-height: 1.2; }
        .enroll-success small { color: #2c7a53; font-size: .82rem; }
        @keyframes popIn { from { opacity: 0; transform: translateY(-12px) scale(.98); } to { opacity: 1; transform: translateY(0) scale(1); } }

        .formation-card {
            display: flex;
            flex-direction: column;
            height: 100%;
        }
        .formation-card h5 {
            min-height: 64px;
            line-height: 1.25;
        }
        .formation-card p {
            min-height: 96px;
            margin-bottom: 10px;
            overflow: hidden;
            display: -webkit-box;
            -webkit-line-clamp: 3;
            -webkit-box-orient: vertical;
        }
        .card-action {
            margin-top: auto;
            padding-top: 10px;
        }
        .btn-inscrire-pro {
            position: relative;
            overflow: hidden;
            width: 100%;
            border: 1px solid #1f63c4;
            border-radius: 10px;
            padding: 11px 14px;
            font-weight: 700;
            color: #fff;
            background: linear-gradient(180deg, #4da0ff 0%, #2375da 100%);
            box-shadow: 0 10px 22px rgba(37,114,217,.32), inset 0 1px 0 rgba(255,255,255,.24);
            transition: transform .2s ease, box-shadow .2s ease, filter .2s ease;
        }
        .btn-inscrire-pro::after {
            content: "";
            position: absolute;
            top: -120%;
            left: -45%;
            width: 30%;
            height: 340%;
            background: linear-gradient(120deg, rgba(255,255,255,0), rgba(255,255,255,.35), rgba(255,255,255,0));
            transform: rotate(18deg);
            animation: shineSweep 2.8s ease-in-out infinite;
            pointer-events: none;
        }
        .btn-inscrire-pro:hover {
            transform: translateY(-2px);
            filter: brightness(1.03);
            box-shadow: 0 14px 26px rgba(37,114,217,.38), inset 0 1px 0 rgba(255,255,255,.28);
            color: #fff;
        }
        .btn-inscrire-pro:active { transform: translateY(0); }
        @keyframes shineSweep {
            0% { left: -45%; opacity: 0; }
            18% { opacity: .9; }
            36% { left: 120%; opacity: 0; }
            100% { left: 120%; opacity: 0; }
        }
        @media (prefers-reduced-motion: reduce) {
            .btn-inscrire-pro::after { animation: none; }
        }

        .domain-grid-collapsible { overflow: hidden; max-height: 0; transition: max-height .38s ease; }
        .domain-grid-collapsible.open { max-height: 2200px; }
        .domain-toggle-btn {
            border: 1px solid #c8daf6;
            background: #eef5ff;
            color: #2d64ae;
            font-weight: 700;
            border-radius: 999px;
            padding: 6px 12px;
            font-size: .78rem;
            display: inline-flex;
            align-items: center;
            gap: 6px;
            cursor: pointer;
            transition: all .2s ease;
        }
        .domain-toggle-btn:hover { background: #dfecff; border-color: #9ec0f0; }
        .domain-toggle-btn .bi { transition: transform .2s ease; }
        .domain-toggle-btn.open .bi { transform: rotate(180deg); }

        .enroll-modal .modal-content {
            border: 0;
            border-radius: 18px;
            overflow: hidden;
            box-shadow: 0 30px 70px rgba(10, 28, 57, 0.35);
        }
        .enroll-modal .modal-header {
            border-bottom: 1px solid #eaf1fc;
            background: linear-gradient(135deg, #f6f9ff, #eef5ff);
            padding: 14px 18px;
        }
        .enroll-modal .modal-title {
            font-size: 1.02rem;
            font-weight: 800;
            color: #19365e;
            display: inline-flex;
            align-items: center;
            gap: 8px;
        }
        .enroll-modal .modal-body {
            padding: 16px 18px 14px;
            color: #26456f;
            line-height: 1.45;
        }
        .enroll-modal .formation-target {
            margin-top: 8px;
            background: #f4f8ff;
            border: 1px solid #dde9fb;
            border-radius: 10px;
            padding: 8px 10px;
            color: #17365f;
            font-weight: 700;
        }
        .btn-cancel-modern {
            border-radius: 10px;
            border: 1px solid #cad8ef;
            background: #fff;
            color: #355579;
            font-weight: 700;
        }
        .btn-confirm-modern {
            border-radius: 10px;
            border: 1px solid #1f63c4;
            background: linear-gradient(180deg, #4da0ff 0%, #2375da 100%);
            color: #fff;
            font-weight: 800;
            box-shadow: 0 10px 22px rgba(37,114,217,.28);
        }
    </style>
</head>
<body>

<?php include '../user/sidebar.php'; ?>

<div class="main-content">
    <div class="topbar">
        <div class="d-flex align-items-center gap-3">
            <button class="sidebar-toggle" onclick="toggleSidebar()"><i class="bi bi-list"></i></button>
            <h6 class="mb-0">Catalogue des formations</h6>
        </div>
    </div>

    <div class="page-body">

        <?php if ($message): ?>
            <div class="enroll-success">
                <span class="icon-wrap"><i class="bi bi-check2-circle"></i></span>
                <div>
                    <strong><?= htmlspecialchars($message) ?></strong>
                    <small>Votre accès aux ressources de cette formation est maintenant activé.</small>
                </div>
            </div>
        <?php endif; ?>

        <?php if ($erreur): ?>
            <div class="alert alert-warning"><i class="bi bi-exclamation-triangle me-2"></i><?= htmlspecialchars($erreur) ?></div>
        <?php endif; ?>

        <div class="card mb-4">
            <div class="card-body py-3">
                <form method="GET" class="row g-3 align-items-end">
                    <div class="col-md-5">
                        <label class="form-label">Recherche intelligente</label>
                        <div class="input-group">
                            <span class="input-group-text bg-light border-end-0">
                                <i class="bi bi-search text-muted"></i>
                            </span>
                            <input type="text" name="recherche" class="form-control border-start-0 ps-0" placeholder="Titre, description ou domaine..." value="<?= htmlspecialchars($recherche) ?>">
                        </div>
                    </div>
                    <div class="col-md-4">
                        <label class="form-label">Durée maximum (heures)</label>
                        <select name="duree" class="form-select">
                            <option value="0">Toutes les durées</option>
                            <option value="15" <?= $duree_max == 15 ? 'selected' : '' ?>>≤ 15h</option>
                            <option value="20" <?= $duree_max == 20 ? 'selected' : '' ?>>≤ 20h</option>
                            <option value="30" <?= $duree_max == 30 ? 'selected' : '' ?>>≤ 30h</option>
                            <option value="40" <?= $duree_max == 40 ? 'selected' : '' ?>>≤ 40h</option>
                        </select>
                    </div>
                    <?php if ($hasExtraFields): ?>
                    <div class="col-md-3">
                        <label class="form-label">Domaine</label>
                        <select name="domaine" class="form-select">
                            <option value="">Tous les domaines</option>
                            <?php foreach ($domaines as $d): ?>
                            <option value="<?= htmlspecialchars($d) ?>" <?= $domaine === $d ? 'selected' : '' ?>><?= htmlspecialchars($d) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="col-md-3">
                        <label class="form-label">Niveau</label>
                        <select name="niveau" class="form-select">
                            <option value="">Tous niveaux</option>
                            <?php foreach ($niveaux as $n): ?>
                            <option value="<?= htmlspecialchars($n) ?>" <?= $niveau === $n ? 'selected' : '' ?>><?= htmlspecialchars($n) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <?php endif; ?>
                    <div class="col-md-<?= $hasExtraFields ? '2' : '3' ?> d-flex gap-2">
                        <button type="submit" class="btn btn-primary flex-fill">Filtrer</button>
                        <a href="/daniel/project/user/formations.php" class="btn btn-outline-secondary"><i class="bi bi-x"></i></a>
                    </div>
                </form>
            </div>
        </div>

        <div class="d-flex align-items-center justify-content-between mb-3">
            <span class="text-muted" style="font-size:0.85rem;"><?= count($formations) ?> formation(s) trouvée(s)</span>
        </div>

        <?php if (empty($formations)): ?>
            <div class="text-center py-5">
                <i class="bi bi-search" style="font-size:2.5rem;color:#ddd;"></i>
                <p class="text-muted mt-2">Aucune formation ne correspond à votre recherche.</p>
            </div>
        <?php else: ?>
            <?php if ($hasExtraFields): ?>
                <?php foreach ($grouped_formations as $cat => $items): ?>
                    <div class="d-flex align-items-center justify-content-between mb-2 mt-3">
                        <h6 class="mb-0 fw-bold"><?= htmlspecialchars($cat) ?></h6>
                        <div class="d-flex align-items-center gap-2">
                            <span class="badge-status badge-user"><?= count($items) ?> formation(s)</span>
                            <?php if (count($items) > 3): ?>
                            <button type="button" class="domain-toggle-btn" data-toggle-domain="dom_<?= md5($cat) ?>" aria-expanded="false">
                                <span>Voir tout</span><i class="bi bi-chevron-down"></i>
                            </button>
                            <?php endif; ?>
                        </div>
                    </div>

                    <?php $itemsPreview = array_slice($items, 0, 3); ?>
                    <div class="row g-3 mb-3">
                        <?php foreach ($itemsPreview as $f): ?>
                        <div class="col-md-6 col-xl-4">
                            <div class="formation-card">
                                <?php $img = !empty($f['image_path']) ? $f['image_path'] : resolve_domain_image_url($f['categorie'] ?? 'Formations', $domainesMeta); ?>
                                <div class="mb-2" style="height:130px;border-radius:10px;overflow:hidden;border:1px solid #dce8f8;">
                                    <img src="<?= htmlspecialchars($img) ?>" alt="<?= htmlspecialchars($f['titre']) ?>" style="width:100%;height:100%;object-fit:cover;">
                                </div>
                                <div style="display:flex;gap:6px;flex-wrap:wrap;margin-bottom:8px;">
                                    <span class="card-badge"><?= htmlspecialchars($f['categorie']) ?></span>
                                    <?php if (!empty($f['niveau'])): ?><span class="card-badge" style="background:#f2ecfd;color:#7d3c98;"><?= htmlspecialchars($f['niveau']) ?></span><?php endif; ?>
                                </div>
                                <span class="card-badge"><?= (int)$f['duree'] ?>h de formation</span>
                                <h5><?= htmlspecialchars($f['titre']) ?></h5>
                                <p><?= htmlspecialchars($f['description']) ?></p>
                                <div class="formation-meta"><i class="bi bi-clock"></i><span><?= (int)$f['duree'] ?> heures</span></div>
                                <div class="card-action">
                                    <?php if ($f['est_inscrit']): ?>
                                        <div class="d-flex gap-2">
                                            <span class="btn btn-sm btn-success w-100" style="cursor:default;"><i class="bi bi-check-circle me-1"></i> Inscrit</span>
                                            <a href="/daniel/project/user/mes_formations.php" class="btn btn-sm btn-outline-primary">Voir</a>
                                        </div>
                                    <?php else: ?>
                                        <form method="POST" class="js-enroll-form" data-formation-title="<?= htmlspecialchars($f['titre']) ?>">
                                            <?= csrf_input() ?>
                                            <input type="hidden" name="action" value="inscrire">
                                            <input type="hidden" name="formation_id" value="<?= (int)$f['id'] ?>">
                                            <button type="submit" class="btn-inscrire-pro"><i class="bi bi-plus-circle me-1"></i> S'inscrire</button>
                                        </form>
                                    <?php endif; ?>
                                </div>
                            </div>
                        </div>
                        <?php endforeach; ?>
                    </div>

                    <?php if (count($items) > 3): ?>
                    <div class="domain-grid-collapsible mb-3" id="dom_<?= md5($cat) ?>">
                        <div class="row g-3">
                            <?php foreach (array_slice($items, 3) as $f): ?>
                            <div class="col-md-6 col-xl-4">
                                <div class="formation-card">
                                    <?php $img = !empty($f['image_path']) ? $f['image_path'] : resolve_domain_image_url($f['categorie'] ?? 'Formations', $domainesMeta); ?>
                                    <div class="mb-2" style="height:130px;border-radius:10px;overflow:hidden;border:1px solid #dce8f8;">
                                        <img src="<?= htmlspecialchars($img) ?>" alt="<?= htmlspecialchars($f['titre']) ?>" style="width:100%;height:100%;object-fit:cover;">
                                    </div>
                                    <div style="display:flex;gap:6px;flex-wrap:wrap;margin-bottom:8px;">
                                        <span class="card-badge"><?= htmlspecialchars($f['categorie']) ?></span>
                                        <?php if (!empty($f['niveau'])): ?><span class="card-badge" style="background:#f2ecfd;color:#7d3c98;"><?= htmlspecialchars($f['niveau']) ?></span><?php endif; ?>
                                    </div>
                                    <span class="card-badge"><?= (int)$f['duree'] ?>h de formation</span>
                                    <h5><?= htmlspecialchars($f['titre']) ?></h5>
                                    <p><?= htmlspecialchars($f['description']) ?></p>
                                    <div class="formation-meta"><i class="bi bi-clock"></i><span><?= (int)$f['duree'] ?> heures</span></div>
                                    <div class="card-action">
                                        <?php if ($f['est_inscrit']): ?>
                                            <div class="d-flex gap-2">
                                                <span class="btn btn-sm btn-success w-100" style="cursor:default;"><i class="bi bi-check-circle me-1"></i> Inscrit</span>
                                                <a href="/daniel/project/user/mes_formations.php" class="btn btn-sm btn-outline-primary">Voir</a>
                                            </div>
                                        <?php else: ?>
                                            <form method="POST" class="js-enroll-form" data-formation-title="<?= htmlspecialchars($f['titre']) ?>">
                                                <?= csrf_input() ?>
                                                <input type="hidden" name="action" value="inscrire">
                                                <input type="hidden" name="formation_id" value="<?= (int)$f['id'] ?>">
                                                <button type="submit" class="btn-inscrire-pro"><i class="bi bi-plus-circle me-1"></i> S'inscrire</button>
                                            </form>
                                        <?php endif; ?>
                                    </div>
                                </div>
                            </div>
                            <?php endforeach; ?>
                        </div>
                    </div>
                    <?php endif; ?>
                <?php endforeach; ?>
            <?php else: ?>
                <div class="row g-3">
                    <?php foreach ($formations as $f): ?>
                    <div class="col-md-6 col-xl-4">
                        <div class="formation-card">
                            <?php $img = !empty($f['image_path']) ? $f['image_path'] : resolve_domain_image_url($f['categorie'] ?? 'Formations', $domainesMeta); ?>
                            <div class="mb-2" style="height:130px;border-radius:10px;overflow:hidden;border:1px solid #dce8f8;">
                                <img src="<?= htmlspecialchars($img) ?>" alt="<?= htmlspecialchars($f['titre']) ?>" style="width:100%;height:100%;object-fit:cover;">
                            </div>
                            <span class="card-badge"><?= (int)$f['duree'] ?>h de formation</span>
                            <h5><?= htmlspecialchars($f['titre']) ?></h5>
                            <p><?= htmlspecialchars($f['description']) ?></p>
                            <div class="formation-meta"><i class="bi bi-clock"></i><span><?= (int)$f['duree'] ?> heures</span></div>
                            <div class="card-action">
                                <?php if ($f['est_inscrit']): ?>
                                    <div class="d-flex gap-2">
                                        <span class="btn btn-sm btn-success w-100" style="cursor:default;"><i class="bi bi-check-circle me-1"></i> Inscrit</span>
                                        <a href="/daniel/project/user/mes_formations.php" class="btn btn-sm btn-outline-primary">Voir</a>
                                    </div>
                                <?php else: ?>
                                    <form method="POST" class="js-enroll-form" data-formation-title="<?= htmlspecialchars($f['titre']) ?>">
                                        <?= csrf_input() ?>
                                        <input type="hidden" name="action" value="inscrire">
                                        <input type="hidden" name="formation_id" value="<?= (int)$f['id'] ?>">
                                        <button type="submit" class="btn-inscrire-pro"><i class="bi bi-plus-circle me-1"></i> S'inscrire</button>
                                    </form>
                                <?php endif; ?>
                            </div>
                        </div>
                    </div>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
        <?php endif; ?>
    </div>
</div>

<div class="modal fade enroll-modal" id="enrollConfirmModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title"><i class="bi bi-patch-check-fill text-primary"></i> Confirmer votre inscription</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Fermer"></button>
            </div>
            <div class="modal-body">
                Vous êtes sur le point de vous inscrire à cette formation :
                <div class="formation-target" id="modalFormationTitle">Formation</div>
                <div class="text-muted mt-2" style="font-size:.9rem;">Cette action ajoutera la formation à votre espace personnel.</div>
            </div>
            <div class="modal-footer border-0 pt-0 px-3 pb-3">
                <button type="button" class="btn btn-cancel-modern" data-bs-dismiss="modal">Annuler</button>
                <button type="button" class="btn btn-confirm-modern" id="confirmEnrollBtn">
                    <i class="bi bi-check-circle me-1"></i> Oui, s'inscrire
                </button>
            </div>
        </div>
    </div>
</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
<script>
function toggleSidebar() {
    document.getElementById('sidebar').classList.toggle('show');
}

document.querySelectorAll('[data-toggle-domain]').forEach((btn) => {
    btn.addEventListener('click', () => {
        const id = btn.getAttribute('data-toggle-domain');
        const zone = document.getElementById(id);
        if (!zone) return;
        const open = zone.classList.toggle('open');
        btn.classList.toggle('open', open);
        btn.setAttribute('aria-expanded', open ? 'true' : 'false');
        const label = btn.querySelector('span');
        if (label) label.textContent = open ? 'Réduire' : 'Voir tout';
    });
});

let pendingEnrollForm = null;
const enrollModalEl = document.getElementById('enrollConfirmModal');
const modalFormationTitle = document.getElementById('modalFormationTitle');
const confirmEnrollBtn = document.getElementById('confirmEnrollBtn');
const enrollModal = enrollModalEl ? new bootstrap.Modal(enrollModalEl) : null;

document.querySelectorAll('.js-enroll-form').forEach((form) => {
    form.addEventListener('submit', (e) => {
        e.preventDefault();
        pendingEnrollForm = form;
        const title = form.getAttribute('data-formation-title') || 'cette formation';
        if (modalFormationTitle) modalFormationTitle.textContent = title;
        if (enrollModal) enrollModal.show();
    });
});

if (confirmEnrollBtn) {
    confirmEnrollBtn.addEventListener('click', () => {
        if (pendingEnrollForm) {
            pendingEnrollForm.submit();
        }
    });
}
</script>
</body>
</html>
