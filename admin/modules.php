<?php
require_once '../config/security.php';
require_once '../config/db.php';

require_role('admin');

$message = '';
$erreur  = '';

// ─── Helper : extrait l'ID YouTube ───────────────────────────────────────────
function extract_youtube_id(string $url): string {
    preg_match('/(?:youtube\.com\/(?:watch\?v=|embed\/|shorts\/)|youtu\.be\/)([a-zA-Z0-9_-]{11})/', $url, $m);
    return $m[1] ?? '';
}

// ─── AJOUTER MODULE ───────────────────────────────────────────────────────────
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'ajouter') {
    if (!verify_csrf_or_fail($erreur)) {} else {
        $formation_id   = (int)($_POST['formation_id'] ?? 0);
        $titre          = trim($_POST['titre'] ?? '');
        $description    = trim($_POST['description'] ?? '');
        $ordre          = max(1, (int)($_POST['ordre'] ?? 1));
        $duree_minutes  = max(1, (int)($_POST['duree_minutes'] ?? 30));
        $video_source   = $_POST['video_source'] ?? 'none'; // none | youtube | upload

        if ($formation_id <= 0 || $titre === '') {
            $erreur = 'La formation et le titre sont obligatoires.';
        } else {
            $video_type   = null;
            $video_url    = null;
            $video_fichier = null;

            if ($video_source === 'youtube') {
                $yt = trim($_POST['video_url'] ?? '');
                if ($yt === '') { $erreur = 'Veuillez entrer une URL YouTube.'; }
                else { $video_type = 'youtube'; $video_url = $yt; }
            } elseif ($video_source === 'upload') {
                if (!empty($_FILES['video_fichier']['name'])) {
                    $file = $_FILES['video_fichier'];
                    if ($file['error'] !== UPLOAD_ERR_OK) {
                        $erreur = 'Erreur upload (code ' . $file['error'] . ').';
                    } elseif ($file['size'] > 500 * 1024 * 1024) {
                        $erreur = 'Vidéo trop volumineuse (max 500 Mo).';
                    } else {
                        $ext = strtolower(pathinfo($file['name'], PATHINFO_EXTENSION));
                        $allowed = ['mp4','webm','ogg','mov','avi'];
                        if (!in_array($ext, $allowed)) {
                            $erreur = 'Format vidéo non supporté (mp4, webm, ogg, mov, avi).';
                        } else {
                            $nomFichier = 'vid_' . uniqid() . '.' . $ext;
                            $dest = '../uploads/' . $nomFichier;
                            if (!move_uploaded_file($file['tmp_name'], $dest)) {
                                $erreur = 'Erreur lors de la sauvegarde de la vidéo.';
                            } else {
                                $video_type    = 'upload';
                                $video_fichier = $nomFichier;
                            }
                        }
                    }
                }
            }

            if ($erreur === '') {
                $pdo->prepare("INSERT INTO modules (formation_id, titre, description, ordre, duree_minutes, video_type, video_url, video_fichier)
                               VALUES (?,?,?,?,?,?,?,?)")
                    ->execute([$formation_id, $titre, $description, $ordre, $duree_minutes, $video_type, $video_url, $video_fichier]);
                $message = 'Module ajouté avec succès.';
            }
        }
    }
}

// ─── MODIFIER MODULE ──────────────────────────────────────────────────────────
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'modifier') {
    if (!verify_csrf_or_fail($erreur)) {} else {
        $id            = (int)($_POST['id'] ?? 0);
        $formation_id  = (int)($_POST['formation_id'] ?? 0);
        $titre         = trim($_POST['titre'] ?? '');
        $description   = trim($_POST['description'] ?? '');
        $ordre         = max(1, (int)($_POST['ordre'] ?? 1));
        $duree_minutes = max(1, (int)($_POST['duree_minutes'] ?? 30));
        $video_source  = $_POST['video_source'] ?? 'none';

        if ($id <= 0 || $formation_id <= 0 || $titre === '') {
            $erreur = 'Informations invalides.';
        } else {
            $current = $pdo->prepare("SELECT * FROM modules WHERE id = ?");
            $current->execute([$id]);
            $mod = $current->fetch();

            if (!$mod) { $erreur = 'Module introuvable.'; }
            else {
                $video_type    = $mod['video_type'];
                $video_url     = $mod['video_url'];
                $video_fichier = $mod['video_fichier'];

                if ($video_source === 'none') {
                    // Supprimer la vidéo existante
                    if ($mod['video_fichier'] && is_file('../uploads/' . $mod['video_fichier'])) {
                        @unlink('../uploads/' . $mod['video_fichier']);
                    }
                    $video_type = $video_url = $video_fichier = null;
                } elseif ($video_source === 'youtube') {
                    $yt = trim($_POST['video_url'] ?? '');
                    if ($yt === '') { $erreur = 'URL YouTube requise.'; }
                    else {
                        if ($mod['video_fichier'] && is_file('../uploads/' . $mod['video_fichier'])) {
                            @unlink('../uploads/' . $mod['video_fichier']);
                        }
                        $video_type = 'youtube'; $video_url = $yt; $video_fichier = null;
                    }
                } elseif ($video_source === 'upload') {
                    if (!empty($_FILES['video_fichier']['name'])) {
                        $file = $_FILES['video_fichier'];
                        if ($file['error'] !== UPLOAD_ERR_OK) {
                            $erreur = 'Erreur upload.';
                        } elseif ($file['size'] > 500 * 1024 * 1024) {
                            $erreur = 'Vidéo trop volumineuse (max 500 Mo).';
                        } else {
                            $ext = strtolower(pathinfo($file['name'], PATHINFO_EXTENSION));
                            if (!in_array($ext, ['mp4','webm','ogg','mov','avi'])) {
                                $erreur = 'Format non supporté.';
                            } else {
                                $nomFichier = 'vid_' . uniqid() . '.' . $ext;
                                if (move_uploaded_file($file['tmp_name'], '../uploads/' . $nomFichier)) {
                                    if ($mod['video_fichier'] && is_file('../uploads/' . $mod['video_fichier'])) {
                                        @unlink('../uploads/' . $mod['video_fichier']);
                                    }
                                    $video_type = 'upload'; $video_fichier = $nomFichier; $video_url = null;
                                } else { $erreur = 'Erreur sauvegarde.'; }
                            }
                        }
                    }
                    // sinon on garde la vidéo actuelle
                }

                if ($erreur === '') {
                    $pdo->prepare("UPDATE modules SET formation_id=?, titre=?, description=?, ordre=?, duree_minutes=?, video_type=?, video_url=?, video_fichier=? WHERE id=?")
                        ->execute([$formation_id, $titre, $description, $ordre, $duree_minutes, $video_type, $video_url, $video_fichier, $id]);
                    $message = 'Module modifié avec succès.';
                }
            }
        }
    }
}

// ─── SUPPRIMER MODULE ─────────────────────────────────────────────────────────
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'supprimer') {
    if (!verify_csrf_or_fail($erreur)) {} else {
        $id = (int)($_POST['id'] ?? 0);
        $mod = $pdo->prepare("SELECT video_fichier FROM modules WHERE id = ?");
        $mod->execute([$id]);
        $m = $mod->fetch();
        if ($m) {
            if ($m['video_fichier'] && is_file('../uploads/' . $m['video_fichier'])) {
                @unlink('../uploads/' . $m['video_fichier']);
            }
            $pdo->prepare("DELETE FROM modules WHERE id = ?")->execute([$id]);
            $message = 'Module supprimé.';
        }
    }
}

// ─── DONNÉES ──────────────────────────────────────────────────────────────────
$filter_formation = (int)($_GET['formation_id'] ?? 0);

$sql = "SELECT m.*, f.titre as formation_titre
        FROM modules m
        JOIN formations f ON f.id = m.formation_id";
if ($filter_formation > 0) {
    $sql .= " WHERE m.formation_id = " . $filter_formation;
}
$sql .= " ORDER BY f.titre, m.ordre";

$modules = $pdo->query($sql)->fetchAll();
$formations = $pdo->query("SELECT id, titre FROM formations ORDER BY titre")->fetchAll();
?>
<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Modules — Admin CFTP-L2C</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.0/font/bootstrap-icons.css" rel="stylesheet">
    <link href="/daniel/project/assets/css/style.css" rel="stylesheet">
    <style>
        .video-thumb {
            width: 100px; height: 60px; border-radius: 8px; overflow: hidden;
            background: #1a2d47; display: flex; align-items: center; justify-content: center;
            cursor: pointer; position: relative; flex-shrink: 0;
        }
        .video-thumb img { width: 100%; height: 100%; object-fit: cover; }
        .video-thumb .play-btn {
            position: absolute; width: 28px; height: 28px; background: rgba(255,255,255,.9);
            border-radius: 50%; display: flex; align-items: center; justify-content: center;
            color: #1a2d47; font-size: .85rem;
        }
        .video-thumb .no-video {
            color: rgba(255,255,255,.4); font-size: .75rem; text-align: center; padding: 4px;
        }
        .module-row:hover { background: #f8fbff; }
        .source-tabs .nav-link { font-size: .85rem; padding: 7px 14px; }
        .order-badge {
            display: inline-flex; align-items: center; justify-content: center;
            width: 28px; height: 28px; border-radius: 50%; background: #e8f1ff;
            color: #2471d9; font-weight: 700; font-size: .85rem; flex-shrink: 0;
        }
    </style>
</head>
<body>
<?php include '../admin/sidebar.php'; ?>

<div class="main-content">
    <div class="topbar">
        <div class="d-flex align-items-center gap-3">
            <button class="sidebar-toggle" onclick="toggleSidebar()"><i class="bi bi-list"></i></button>
            <h6 class="mb-0">Gestion des modules</h6>
        </div>
        <button class="btn btn-primary btn-sm" data-bs-toggle="modal" data-bs-target="#modalAjouter">
            <i class="bi bi-plus-circle me-1"></i> Ajouter un module
        </button>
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

        <!-- Filtre par formation -->
        <div class="card mb-4">
            <div class="card-body py-3">
                <form method="GET" class="d-flex align-items-center gap-3 flex-wrap">
                    <label class="form-label mb-0 fw-semibold"><i class="bi bi-funnel me-1 text-primary"></i>Filtrer :</label>
                    <select name="formation_id" class="form-select" style="max-width:320px;" onchange="this.form.submit()">
                        <option value="0">Toutes les formations</option>
                        <?php foreach ($formations as $f): ?>
                        <option value="<?= $f['id'] ?>" <?= $filter_formation == $f['id'] ? 'selected' : '' ?>>
                            <?= htmlspecialchars($f['titre']) ?>
                        </option>
                        <?php endforeach; ?>
                    </select>
                    <?php if ($filter_formation): ?>
                        <a href="/daniel/project/admin/modules.php" class="btn btn-sm btn-outline-secondary"><i class="bi bi-x"></i> Tout voir</a>
                    <?php endif; ?>
                </form>
            </div>
        </div>

        <div class="card">
            <div class="card-header">
                <i class="bi bi-collection-play me-2 text-primary"></i>
                Modules (<?= count($modules) ?>)
            </div>
            <div class="card-body p-0">
                <div class="table-responsive">
                    <table class="table table-hover mb-0">
                        <thead>
                            <tr>
                                <th style="width:40px;">#</th>
                                <th>Module</th>
                                <th>Formation</th>
                                <th>Durée</th>
                                <th>Vidéo</th>
                                <th>Actions</th>
                            </tr>
                        </thead>
                        <tbody>
                        <?php if (empty($modules)): ?>
                            <tr><td colspan="6" class="text-center text-muted py-5">
                                <i class="bi bi-collection" style="font-size:2rem;opacity:.3;display:block;margin-bottom:8px;"></i>
                                Aucun module. Créez-en un !
                            </td></tr>
                        <?php else: ?>
                        <?php foreach ($modules as $mod): ?>
                            <?php
                                $ytId = ($mod['video_type'] === 'youtube') ? extract_youtube_id($mod['video_url'] ?? '') : '';
                                $thumb = $ytId ? "https://img.youtube.com/vi/{$ytId}/mqdefault.jpg" : '';
                            ?>
                            <tr class="module-row">
                                <td><span class="order-badge"><?= $mod['ordre'] ?></span></td>
                                <td>
                                    <div style="font-weight:600;color:#1a2d47;"><?= htmlspecialchars($mod['titre']) ?></div>
                                    <?php if ($mod['description']): ?>
                                    <small class="text-muted" style="display:-webkit-box;-webkit-line-clamp:1;-webkit-box-orient:vertical;overflow:hidden;">
                                        <?= htmlspecialchars($mod['description']) ?>
                                    </small>
                                    <?php endif; ?>
                                </td>
                                <td><span class="badge bg-light text-dark border"><?= htmlspecialchars($mod['formation_titre']) ?></span></td>
                                <td><i class="bi bi-clock text-muted me-1"></i><?= $mod['duree_minutes'] ?> min</td>
                                <td>
                                    <?php if ($mod['video_type'] === 'youtube' && $ytId): ?>
                                        <div class="video-thumb" onclick="previewVideo('youtube','<?= $ytId ?>','')">
                                            <img src="<?= $thumb ?>" alt="thumb">
                                            <div class="play-btn"><i class="bi bi-play-fill"></i></div>
                                        </div>
                                    <?php elseif ($mod['video_type'] === 'upload' && $mod['video_fichier']): ?>
                                        <div class="video-thumb" onclick="previewVideo('upload','','<?= htmlspecialchars($mod['video_fichier']) ?>')">
                                            <video src="/daniel/project/uploads/<?= htmlspecialchars($mod['video_fichier']) ?>" style="width:100%;height:100%;object-fit:cover;" muted></video>
                                            <div class="play-btn"><i class="bi bi-play-fill"></i></div>
                                        </div>
                                    <?php else: ?>
                                        <div class="video-thumb">
                                            <div class="no-video"><i class="bi bi-camera-video-off" style="font-size:1.2rem;display:block;"></i>Aucune</div>
                                        </div>
                                    <?php endif; ?>
                                </td>
                                <td>
                                    <button class="btn btn-sm btn-outline-primary me-1"
                                            onclick='fillEdit(<?= json_encode($mod) ?>)'>
                                        <i class="bi bi-pencil"></i>
                                    </button>
                                    <form method="POST" class="d-inline" onsubmit="return confirm('Supprimer ce module ?')">
                                        <?= csrf_input() ?>
                                        <input type="hidden" name="action" value="supprimer">
                                        <input type="hidden" name="id" value="<?= $mod['id'] ?>">
                                        <button type="submit" class="btn btn-sm btn-outline-danger"><i class="bi bi-trash"></i></button>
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

<!-- ═══ MODAL AJOUTER ═══ -->
<div class="modal fade" id="modalAjouter" tabindex="-1">
    <div class="modal-dialog modal-lg">
        <div class="modal-content" style="border-radius:14px;">
            <div class="modal-header border-0 pb-0">
                <h5 class="modal-title fw-bold"><i class="bi bi-plus-circle me-2 text-primary"></i>Ajouter un module</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <form method="POST" enctype="multipart/form-data">
                <?= csrf_input() ?>
                <input type="hidden" name="action" value="ajouter">
                <div class="modal-body">
                    <div class="row g-3">
                        <div class="col-md-6">
                            <label class="form-label fw-semibold">Formation <span class="text-danger">*</span></label>
                            <select name="formation_id" class="form-select" required>
                                <option value="">-- Sélectionner --</option>
                                <?php foreach ($formations as $f): ?>
                                <option value="<?= $f['id'] ?>"><?= htmlspecialchars($f['titre']) ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="col-md-3">
                            <label class="form-label fw-semibold">Ordre</label>
                            <input type="number" name="ordre" class="form-control" value="1" min="1" max="99">
                        </div>
                        <div class="col-md-3">
                            <label class="form-label fw-semibold">Durée (min)</label>
                            <input type="number" name="duree_minutes" class="form-control" value="30" min="1">
                        </div>
                        <div class="col-12">
                            <label class="form-label fw-semibold">Titre du module <span class="text-danger">*</span></label>
                            <input type="text" name="titre" class="form-control" placeholder="Ex: Introduction au HTML" required>
                        </div>
                        <div class="col-12">
                            <label class="form-label fw-semibold">Description</label>
                            <textarea name="description" class="form-control" rows="3" placeholder="Objectifs pédagogiques du module..."></textarea>
                        </div>
                        <div class="col-12">
                            <label class="form-label fw-semibold">Vidéo du module</label>
                            <?php echo buildVideoSourceTabs('add'); ?>
                        </div>
                    </div>
                </div>
                <div class="modal-footer border-0 pt-0">
                    <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Annuler</button>
                    <button type="submit" class="btn btn-primary px-4"><i class="bi bi-check2 me-1"></i>Créer le module</button>
                </div>
            </form>
        </div>
    </div>
</div>

<!-- ═══ MODAL MODIFIER ═══ -->
<div class="modal fade" id="modalModifier" tabindex="-1">
    <div class="modal-dialog modal-lg">
        <div class="modal-content" style="border-radius:14px;">
            <div class="modal-header border-0 pb-0">
                <h5 class="modal-title fw-bold"><i class="bi bi-pencil me-2 text-warning"></i>Modifier le module</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <form method="POST" enctype="multipart/form-data">
                <?= csrf_input() ?>
                <input type="hidden" name="action" value="modifier">
                <input type="hidden" name="id" id="edit_id">
                <div class="modal-body">
                    <div class="row g-3">
                        <div class="col-md-6">
                            <label class="form-label fw-semibold">Formation <span class="text-danger">*</span></label>
                            <select name="formation_id" id="edit_formation_id" class="form-select" required>
                                <?php foreach ($formations as $f): ?>
                                <option value="<?= $f['id'] ?>"><?= htmlspecialchars($f['titre']) ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="col-md-3">
                            <label class="form-label fw-semibold">Ordre</label>
                            <input type="number" name="ordre" id="edit_ordre" class="form-control" min="1" max="99">
                        </div>
                        <div class="col-md-3">
                            <label class="form-label fw-semibold">Durée (min)</label>
                            <input type="number" name="duree_minutes" id="edit_duree" class="form-control" min="1">
                        </div>
                        <div class="col-12">
                            <label class="form-label fw-semibold">Titre du module <span class="text-danger">*</span></label>
                            <input type="text" name="titre" id="edit_titre" class="form-control" required>
                        </div>
                        <div class="col-12">
                            <label class="form-label fw-semibold">Description</label>
                            <textarea name="description" id="edit_description" class="form-control" rows="3"></textarea>
                        </div>
                        <div class="col-12">
                            <label class="form-label fw-semibold">Vidéo du module</label>
                            <?php echo buildVideoSourceTabs('edit'); ?>
                        </div>
                    </div>
                </div>
                <div class="modal-footer border-0 pt-0">
                    <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Annuler</button>
                    <button type="submit" class="btn btn-warning px-4"><i class="bi bi-check2 me-1"></i>Enregistrer</button>
                </div>
            </form>
        </div>
    </div>
</div>

<!-- ═══ MODAL VIDEO PREVIEW ═══ -->
<div class="modal fade" id="modalPreview" tabindex="-1">
    <div class="modal-dialog modal-xl modal-dialog-centered">
        <div class="modal-content bg-black border-0" style="border-radius:14px;">
            <div class="modal-header border-0">
                <span class="text-white fw-bold"><i class="bi bi-play-circle me-2"></i>Aperçu vidéo</span>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" onclick="stopPreview()"></button>
            </div>
            <div class="modal-body p-0" id="previewContainer" style="aspect-ratio:16/9;"></div>
        </div>
    </div>
</div>

<?php
function buildVideoSourceTabs(string $prefix): string {
    $isEdit = $prefix === 'edit';
    return '
    <ul class="nav nav-pills source-tabs mb-3" id="'.$prefix.'_tabs">
        <li class="nav-item">
            <a class="nav-link active" data-bs-toggle="pill" href="#'.$prefix.'_none" onclick="setVideoSource(\''.$prefix.'\',\'none\')">
                <i class="bi bi-slash-circle me-1"></i>Aucune
            </a>
        </li>
        <li class="nav-item">
            <a class="nav-link" data-bs-toggle="pill" href="#'.$prefix.'_yt" onclick="setVideoSource(\''.$prefix.'\',\'youtube\')">
                <i class="bi bi-youtube me-1 text-danger"></i>YouTube
            </a>
        </li>
        <li class="nav-item">
            <a class="nav-link" data-bs-toggle="pill" href="#'.$prefix.'_up" onclick="setVideoSource(\''.$prefix.'\',\'upload\')">
                <i class="bi bi-upload me-1"></i>Upload
            </a>
        </li>
    </ul>
    <input type="hidden" name="video_source" id="'.$prefix.'_video_source" value="none">
    <div class="tab-content">
        <div class="tab-pane fade show active" id="'.$prefix.'_none">
            <p class="text-muted small mb-0"><i class="bi bi-info-circle me-1"></i>Aucune vidéo ne sera attachée à ce module.</p>
        </div>
        <div class="tab-pane fade" id="'.$prefix.'_yt">
            <label class="form-label">Lien YouTube</label>
            <input type="url" name="video_url" id="'.$prefix.'_video_url" class="form-control"
                   placeholder="https://www.youtube.com/watch?v=...">
            <div class="mt-2" id="'.$prefix.'_yt_preview" style="display:none;">
                <img id="'.$prefix.'_yt_thumb" src="" alt="Aperçu" style="height:80px;border-radius:8px;">
            </div>
        </div>
        <div class="tab-pane fade" id="'.$prefix.'_up">
            <label class="form-label">Fichier vidéo <small class="text-muted">(mp4, webm, ogg — max 500 Mo)</small></label>
            <input type="file" name="video_fichier" class="form-control" accept=".mp4,.webm,.ogg,.mov,.avi">
            '.($isEdit ? '<small class="text-muted">Laissez vide pour conserver la vidéo actuelle.</small>' : '').'
        </div>
    </div>';
}
?>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
<script>
function toggleSidebar() { document.getElementById('sidebar').classList.toggle('show'); }

function setVideoSource(prefix, source) {
    document.getElementById(prefix + '_video_source').value = source;
}

// Aperçu YouTube en temps réel
['add','edit'].forEach(function(p) {
    var inp = document.getElementById(p + '_video_url');
    if (!inp) return;
    inp.addEventListener('input', function() {
        var match = this.value.match(/(?:youtube\.com\/(?:watch\?v=|embed\/|shorts\/)|youtu\.be\/)([a-zA-Z0-9_-]{11})/);
        var prev = document.getElementById(p + '_yt_preview');
        var thumb = document.getElementById(p + '_yt_thumb');
        if (match && thumb) {
            thumb.src = 'https://img.youtube.com/vi/' + match[1] + '/mqdefault.jpg';
            prev.style.display = '';
        } else if (prev) {
            prev.style.display = 'none';
        }
    });
});

function fillEdit(mod) {
    document.getElementById('edit_id').value = mod.id;
    document.getElementById('edit_formation_id').value = mod.formation_id;
    document.getElementById('edit_ordre').value = mod.ordre;
    document.getElementById('edit_duree').value = mod.duree_minutes;
    document.getElementById('edit_titre').value = mod.titre;
    document.getElementById('edit_description').value = mod.description || '';

    // Reset tabs
    var vt = mod.video_type || 'none';
    document.getElementById('edit_video_source').value = vt;

    var tabMap = {none: '#edit_none', youtube: '#edit_yt', upload: '#edit_up'};
    document.querySelectorAll('#edit_tabs .nav-link').forEach(function(l) { l.classList.remove('active'); });
    var tab = document.querySelector('#edit_tabs [href="' + (tabMap[vt] || tabMap.none) + '"]');
    if (tab) tab.classList.add('active');
    document.querySelectorAll('#edit_none, #edit_yt, #edit_up').forEach(function(p) { p.classList.remove('show','active'); });
    var pane = document.querySelector(tabMap[vt] || tabMap.none);
    if (pane) pane.classList.add('show','active');

    if (vt === 'youtube' && mod.video_url) {
        var u = document.getElementById('edit_video_url');
        if (u) u.value = mod.video_url;
        var m = mod.video_url.match(/(?:youtube\.com\/(?:watch\?v=|embed\/)|youtu\.be\/)([a-zA-Z0-9_-]{11})/);
        if (m) {
            var prev = document.getElementById('edit_yt_preview');
            var thumb = document.getElementById('edit_yt_thumb');
            if (thumb) thumb.src = 'https://img.youtube.com/vi/' + m[1] + '/mqdefault.jpg';
            if (prev) prev.style.display = '';
        }
    }

    new bootstrap.Modal(document.getElementById('modalModifier')).show();
}

function previewVideo(type, ytId, fichier) {
    var c = document.getElementById('previewContainer');
    c.innerHTML = '';
    if (type === 'youtube') {
        c.innerHTML = '<iframe src="https://www.youtube.com/embed/' + ytId + '?autoplay=1&rel=0" width="100%" height="100%" style="border:0;" allowfullscreen allow="autoplay"></iframe>';
    } else {
        c.innerHTML = '<video src="/daniel/project/uploads/' + fichier + '" controls autoplay style="width:100%;height:100%;background:#000;"></video>';
    }
    new bootstrap.Modal(document.getElementById('modalPreview')).show();
}

function stopPreview() {
    document.getElementById('previewContainer').innerHTML = '';
}
document.getElementById('modalPreview').addEventListener('hidden.bs.modal', stopPreview);
</script>
</body>
</html>
