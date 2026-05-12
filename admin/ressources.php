<?php
require_once '../config/security.php';
require_once '../config/db.php';

require_role('admin');

$message = '';
$erreur  = '';

function extract_yt_id(string $url): string {
    preg_match('/(?:youtube\.com\/(?:watch\?v=|embed\/|shorts\/)|youtu\.be\/)([a-zA-Z0-9_-]{11})/', $url, $m);
    return $m[1] ?? '';
}

function ensure_resource_video_columns(PDO $pdo): bool {
    try {
        $videoUrlExists = $pdo->query("SHOW COLUMNS FROM ressources LIKE 'video_url'")->fetch();
        if (!$videoUrlExists) {
            $pdo->exec("ALTER TABLE ressources ADD COLUMN video_url VARCHAR(500) DEFAULT NULL AFTER type");
        }

        $videoTypeExists = $pdo->query("SHOW COLUMNS FROM ressources LIKE 'video_type'")->fetch();
        if (!$videoTypeExists) {
            $pdo->exec("ALTER TABLE ressources ADD COLUMN video_type ENUM('youtube','upload') DEFAULT NULL AFTER video_url");
        }

        return (bool)$pdo->query("SHOW COLUMNS FROM ressources LIKE 'video_url'")->fetch()
            && (bool)$pdo->query("SHOW COLUMNS FROM ressources LIKE 'video_type'")->fetch();
    } catch (PDOException $e) {
        return false;
    }
}

$hasVideoColumns = ensure_resource_video_columns($pdo);

// ─── AJOUTER ─────────────────────────────────────────────────────────────────
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'ajouter') {
    if (!verify_csrf_or_fail($erreur)) {} else {
        $formation_id  = (int)($_POST['formation_id'] ?? 0);
        $nom           = trim($_POST['nom'] ?? '');
        $ressource_src = $_POST['ressource_source'] ?? 'file'; // file | youtube

        if (empty($nom) || $formation_id <= 0) {
            $erreur = 'Le nom et la formation sont obligatoires.';
        } elseif ($ressource_src === 'youtube') {
            $yt_url = trim($_POST['youtube_url'] ?? '');
            if (!$hasVideoColumns) { $erreur = 'La table ressources doit être mise à jour avant d’ajouter une vidéo YouTube.'; }
            elseif (!$yt_url) { $erreur = 'Veuillez entrer une URL YouTube.'; }
            elseif (!extract_yt_id($yt_url)) { $erreur = 'URL YouTube invalide.'; }
            else {
                $pdo->prepare("INSERT INTO ressources (formation_id, nom, fichier, type, video_url, video_type) VALUES (?,?,?,?,?,?)")
                    ->execute([$formation_id, $nom, '', 'video_youtube', $yt_url, 'youtube']);
                $message = 'Vidéo YouTube ajoutée.';
            }
        } else {
            if (empty($_FILES['fichier']['name'])) {
                $erreur = 'Veuillez sélectionner un fichier.';
            } else {
                $fichier = $_FILES['fichier'];
                if (($fichier['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
                    $erreur = 'Upload invalide. Vérifiez la taille du fichier.';
                } else {
                    $extension    = strtolower(pathinfo($fichier['name'], PATHINFO_EXTENSION));
                    $extensions_ok = ['pdf','mp4','webm','ogg','mov','avi','png','jpg','jpeg','docx'];
                    $mimeMap = [
                        'pdf'  => ['application/pdf'],
                        'mp4'  => ['video/mp4'],
                        'webm' => ['video/webm'],
                        'ogg'  => ['video/ogg','application/ogg'],
                        'mov'  => ['video/quicktime'],
                        'avi'  => ['video/x-msvideo','video/avi'],
                        'png'  => ['image/png'],
                        'jpg'  => ['image/jpeg'],
                        'jpeg' => ['image/jpeg'],
                        'docx' => ['application/vnd.openxmlformats-officedocument.wordprocessingml.document'],
                    ];

                    if (!in_array($extension, $extensions_ok)) {
                        $erreur = 'Type de fichier non autorisé.';
                    } elseif ($fichier['size'] > 500 * 1024 * 1024) {
                        $erreur = 'Fichier trop volumineux (max 500 Mo).';
                    } elseif (!is_uploaded_file($fichier['tmp_name'])) {
                        $erreur = 'Upload invalide.';
                    } else {
                        $finfo = new finfo(FILEINFO_MIME_TYPE);
                        $mime  = $finfo->file($fichier['tmp_name']) ?: '';
                        if (!isset($mimeMap[$extension]) || !in_array($mime, $mimeMap[$extension])) {
                            $erreur = 'Le contenu du fichier ne correspond pas au type autorisé.';
                        } else {
                            $nom_fichier = uniqid() . '_' . preg_replace('/[^a-zA-Z0-9._-]/', '_', $fichier['name']);
                            if (move_uploaded_file($fichier['tmp_name'], '../uploads/' . $nom_fichier)) {
                                $type = in_array($extension, ['mp4','webm','ogg','mov','avi']) ? 'video' : ($extension === 'pdf' ? 'pdf' : 'other');
                                $vtype = in_array($extension, ['mp4','webm','ogg','mov','avi']) ? 'upload' : null;
                                if ($hasVideoColumns) {
                                    $pdo->prepare("INSERT INTO ressources (formation_id, nom, fichier, type, video_type) VALUES (?,?,?,?,?)")
                                        ->execute([$formation_id, $nom, $nom_fichier, $type, $vtype]);
                                } else {
                                    $pdo->prepare("INSERT INTO ressources (formation_id, nom, fichier, type) VALUES (?,?,?,?)")
                                        ->execute([$formation_id, $nom, $nom_fichier, $type]);
                                }
                                $message = 'Ressource ajoutée avec succès.';
                            } else {
                                $erreur = 'Erreur lors de l\'upload.';
                            }
                        }
                    }
                }
            }
        }
    }
}

// ─── MODIFIER ────────────────────────────────────────────────────────────────
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'modifier') {
    if (!verify_csrf_or_fail($erreur)) {} else {
        $id           = (int)($_POST['id'] ?? 0);
        $formation_id = (int)($_POST['formation_id'] ?? 0);
        $nom          = trim($_POST['nom'] ?? '');

        if ($id <= 0 || $formation_id <= 0 || $nom === '') {
            $erreur = 'Informations invalides.';
        } else {
            $current = $pdo->prepare("SELECT * FROM ressources WHERE id = ?");
            $current->execute([$id]);
            $row = $current->fetch();
            if (!$row) { $erreur = 'Ressource introuvable.'; }
            else {
                $fichierFinal = $row['fichier'];
                $typeFinal    = $row['type'];
                $vtypeFinal   = $row['video_type'] ?? null;
                $vurlFinal    = $row['video_url'] ?? null;

                $newFile = $_FILES['fichier'] ?? null;
                if ($newFile && !empty($newFile['name']) && $newFile['error'] === UPLOAD_ERR_OK) {
                    $ext = strtolower(pathinfo($newFile['name'], PATHINFO_EXTENSION));
                    $extensions_ok = ['pdf','mp4','webm','ogg','mov','avi','png','jpg','jpeg','docx'];
                    if (!in_array($ext, $extensions_ok)) {
                        $erreur = 'Type non autorisé.';
                    } elseif ($newFile['size'] > 500*1024*1024) {
                        $erreur = 'Fichier trop volumineux.';
                    } else {
                        $nomFichier = uniqid() . '_' . preg_replace('/[^a-zA-Z0-9._-]/', '_', $newFile['name']);
                        if (move_uploaded_file($newFile['tmp_name'], '../uploads/' . $nomFichier)) {
                            if ($row['fichier'] && is_file('../uploads/' . $row['fichier'])) @unlink('../uploads/' . $row['fichier']);
                            $fichierFinal = $nomFichier;
                            $typeFinal    = in_array($ext, ['mp4','webm','ogg','mov','avi']) ? 'video' : ($ext==='pdf' ? 'pdf' : 'other');
                            $vtypeFinal   = in_array($ext, ['mp4','webm','ogg','mov','avi']) ? 'upload' : null;
                            $vurlFinal    = null;
                        } else { $erreur = 'Erreur upload.'; }
                    }
                }
                if ($erreur === '') {
                    if ($hasVideoColumns) {
                        $pdo->prepare("UPDATE ressources SET formation_id=?, nom=?, fichier=?, type=?, video_type=?, video_url=? WHERE id=?")
                            ->execute([$formation_id, $nom, $fichierFinal, $typeFinal, $vtypeFinal, $vurlFinal, $id]);
                    } else {
                        $pdo->prepare("UPDATE ressources SET formation_id=?, nom=?, fichier=?, type=? WHERE id=?")
                            ->execute([$formation_id, $nom, $fichierFinal, $typeFinal, $id]);
                    }
                    $message = 'Ressource modifiée.';
                }
            }
        }
    }
}

// ─── SUPPRIMER ────────────────────────────────────────────────────────────────
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'supprimer') {
    if (!verify_csrf_or_fail($erreur)) {} else {
        $id = (int)($_POST['id'] ?? 0);
        $res = $pdo->prepare("SELECT fichier FROM ressources WHERE id = ?");
        $res->execute([$id]);
        $r = $res->fetch();
        if ($r) {
            if ($r['fichier'] && is_file('../uploads/' . $r['fichier'])) @unlink('../uploads/' . $r['fichier']);
            $pdo->prepare("DELETE FROM ressources WHERE id = ?")->execute([$id]);
            $message = 'Ressource supprimée.';
        }
    }
}

$ressources = $pdo->query("
    SELECT r.*, f.titre as formation_titre
    FROM ressources r
    JOIN formations f ON f.id = r.formation_id
    ORDER BY r.id DESC
")->fetchAll();

$formations = $pdo->query("SELECT id, titre FROM formations ORDER BY titre")->fetchAll();
?>
<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Ressources — Admin CFTP-L2C</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.0/font/bootstrap-icons.css" rel="stylesheet">
    <link href="/daniel/project/assets/css/style.css" rel="stylesheet">
    <style>
        .res-thumb {
            width:72px; height:48px; border-radius:8px; overflow:hidden;
            background:#1a2d47; display:flex; align-items:center; justify-content:center;
            flex-shrink:0; cursor:pointer; position:relative;
        }
        .res-thumb img { width:100%; height:100%; object-fit:cover; }
        .res-thumb video { width:100%; height:100%; object-fit:cover; }
        .res-thumb .play-overlay {
            position:absolute; inset:0; display:flex; align-items:center; justify-content:center;
            background:rgba(0,0,0,.35);
        }
        .res-thumb .play-overlay i { color:#fff; font-size:1.1rem; }
        .type-icon { width:40px; height:40px; border-radius:10px; display:flex; align-items:center; justify-content:center; flex-shrink:0; font-size:1.1rem; }
        .type-pdf   { background:#fdecea; color:#e53935; }
        .type-video { background:#e3f2fd; color:#1565c0; }
        .type-yt    { background:#ffebee; color:#d32f2f; }
        .type-other { background:#f3e5f5; color:#7b1fa2; }
    </style>
</head>
<body>
<?php include '../admin/sidebar.php'; ?>

<div class="main-content">
    <div class="topbar">
        <div class="d-flex align-items-center gap-3">
            <button class="sidebar-toggle" onclick="toggleSidebar()"><i class="bi bi-list"></i></button>
            <h6 class="mb-0">Ressources pédagogiques</h6>
        </div>
        <button class="btn btn-primary btn-sm" data-bs-toggle="modal" data-bs-target="#modalAjouter">
            <i class="bi bi-plus-circle me-1"></i> Ajouter une ressource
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

        <div class="card">
            <div class="card-header">
                <i class="bi bi-folder2-open me-2 text-primary"></i>Ressources (<?= count($ressources) ?>)
            </div>
            <div class="card-body p-0">
                <div class="table-responsive">
                    <table class="table table-hover mb-0">
                        <thead>
                            <tr>
                                <th>Ressource</th>
                                <th>Formation</th>
                                <th>Type</th>
                                <th>Aperçu</th>
                                <th>Actions</th>
                            </tr>
                        </thead>
                        <tbody>
                        <?php if (empty($ressources)): ?>
                            <tr><td colspan="5" class="text-center text-muted py-5">Aucune ressource</td></tr>
                        <?php else: ?>
                        <?php foreach ($ressources as $r):
                            $isYt   = ($hasVideoColumns && ($r['video_type'] ?? '') === 'youtube');
                            $isVid  = in_array($r['type'], ['video','video_youtube']) || (!$isYt && in_array(strtolower(pathinfo($r['fichier'] ?? '', PATHINFO_EXTENSION)), ['mp4','webm','ogg','mov','avi']));
                            $ytId   = $isYt ? extract_yt_id($r['video_url'] ?? '') : '';
                            $ytThumb = $ytId ? "https://img.youtube.com/vi/{$ytId}/mqdefault.jpg" : '';
                        ?>
                        <tr>
                            <td>
                                <div class="d-flex align-items-center gap-3">
                                    <?php if ($isYt && $ytThumb): ?>
                                        <div class="res-thumb" onclick="openVideo('youtube','<?= $ytId ?>','')">
                                            <img src="<?= $ytThumb ?>" alt="">
                                            <div class="play-overlay"><i class="bi bi-play-circle-fill"></i></div>
                                        </div>
                                    <?php elseif (!$isYt && $isVid && $r['fichier']): ?>
                                        <div class="res-thumb" onclick="openVideo('upload','','<?= htmlspecialchars($r['fichier']) ?>')">
                                            <video src="/daniel/project/uploads/<?= htmlspecialchars($r['fichier']) ?>" muted preload="metadata"></video>
                                            <div class="play-overlay"><i class="bi bi-play-circle-fill"></i></div>
                                        </div>
                                    <?php else: ?>
                                        <div class="type-icon <?= $r['type'] === 'pdf' ? 'type-pdf' : 'type-other' ?>">
                                            <?= $r['type'] === 'pdf' ? '<i class="bi bi-file-earmark-pdf"></i>' : '<i class="bi bi-file-earmark"></i>' ?>
                                        </div>
                                    <?php endif; ?>
                                    <div>
                                        <div style="font-weight:600;"><?= htmlspecialchars($r['nom']) ?></div>
                                        <?php if ($isYt): ?>
                                            <small class="text-muted" style="font-size:.75rem;"><?= htmlspecialchars(substr($r['video_url'] ?? '', 0, 50)) ?>...</small>
                                        <?php elseif ($r['fichier']): ?>
                                            <small class="text-muted" style="font-size:.75rem;"><?= htmlspecialchars($r['fichier']) ?></small>
                                        <?php endif; ?>
                                    </div>
                                </div>
                            </td>
                            <td><?= htmlspecialchars($r['formation_titre']) ?></td>
                            <td>
                                <?php if ($isYt): ?>
                                    <span class="badge" style="background:#ffebee;color:#d32f2f;border:1px solid #ffcdd2;"><i class="bi bi-youtube me-1"></i>YouTube</span>
                                <?php elseif ($r['type'] === 'pdf'): ?>
                                    <span class="badge" style="background:#fdecea;color:#c62828;border:1px solid #ef9a9a;">PDF</span>
                                <?php elseif ($isVid): ?>
                                    <span class="badge" style="background:#e3f2fd;color:#1565c0;border:1px solid #90caf9;"><i class="bi bi-camera-video me-1"></i>Vidéo</span>
                                <?php else: ?>
                                    <span class="badge" style="background:#f3e5f5;color:#7b1fa2;border:1px solid #ce93d8;">Fichier</span>
                                <?php endif; ?>
                            </td>
                            <td>
                                <?php if ($isYt && $ytId): ?>
                                    <a href="#" onclick="openVideo('youtube','<?= $ytId ?>','');return false;" class="btn btn-sm btn-outline-danger">
                                        <i class="bi bi-play-fill me-1"></i>Visionner
                                    </a>
                                <?php elseif (!$isYt && $r['fichier'] && is_file('../uploads/' . $r['fichier'])): ?>
                                    <?php if ($isVid): ?>
                                        <a href="#" onclick="openVideo('upload','','<?= htmlspecialchars($r['fichier']) ?>');return false;" class="btn btn-sm btn-outline-primary">
                                            <i class="bi bi-play-fill me-1"></i>Visionner
                                        </a>
                                    <?php else: ?>
                                        <a href="/daniel/project/uploads/<?= htmlspecialchars($r['fichier']) ?>" target="_blank" class="btn btn-sm btn-outline-primary">
                                            <i class="bi bi-eye me-1"></i>Ouvrir
                                        </a>
                                    <?php endif; ?>
                                <?php else: ?>
                                    <span class="badge bg-secondary">—</span>
                                <?php endif; ?>
                            </td>
                            <td>
                                <button class="btn btn-sm btn-outline-warning me-1"
                                        onclick="fillEdit(<?= (int)$r['id'] ?>, <?= (int)$r['formation_id'] ?>, '<?= addslashes(htmlspecialchars($r['nom'])) ?>')">
                                    <i class="bi bi-pencil"></i>
                                </button>
                                <form method="POST" class="d-inline" onsubmit="return confirm('Supprimer cette ressource ?')">
                                    <?= csrf_input() ?>
                                    <input type="hidden" name="action" value="supprimer">
                                    <input type="hidden" name="id" value="<?= $r['id'] ?>">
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
                <h5 class="modal-title fw-bold"><i class="bi bi-plus-circle me-2 text-primary"></i>Ajouter une ressource</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <form method="POST" enctype="multipart/form-data">
                <?= csrf_input() ?>
                <input type="hidden" name="action" value="ajouter">
                <div class="modal-body">
                    <div class="row g-3">
                        <div class="col-md-8">
                            <label class="form-label fw-semibold">Nom de la ressource <span class="text-danger">*</span></label>
                            <input type="text" name="nom" class="form-control" placeholder="Ex: Cours PHP — Module 1" required>
                        </div>
                        <div class="col-md-4">
                            <label class="form-label fw-semibold">Formation <span class="text-danger">*</span></label>
                            <select name="formation_id" class="form-select" required>
                                <option value="">-- Choisir --</option>
                                <?php foreach ($formations as $f): ?>
                                <option value="<?= $f['id'] ?>"><?= htmlspecialchars($f['titre']) ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="col-12">
                            <label class="form-label fw-semibold mb-2">Source</label>
                            <ul class="nav nav-pills mb-3">
                                <li class="nav-item">
                                    <a class="nav-link active" data-bs-toggle="pill" href="#add_file_pane" onclick="document.querySelector('[name=ressource_source]').value='file'">
                                        <i class="bi bi-upload me-1"></i>Fichier
                                    </a>
                                </li>
                                <li class="nav-item">
                                    <a class="nav-link" data-bs-toggle="pill" href="#add_yt_pane" onclick="document.querySelector('[name=ressource_source]').value='youtube'">
                                        <i class="bi bi-youtube me-1 text-danger"></i>Vidéo YouTube
                                    </a>
                                </li>
                            </ul>
                            <input type="hidden" name="ressource_source" value="file">
                            <div class="tab-content">
                                <div class="tab-pane fade show active" id="add_file_pane">
                                    <input type="file" name="fichier" class="form-control"
                                           accept=".pdf,.mp4,.webm,.ogg,.mov,.avi,.png,.jpg,.jpeg,.docx">
                                    <small class="text-muted">PDF, vidéo (mp4/webm/ogg), image, docx — max 500 Mo</small>
                                </div>
                                <div class="tab-pane fade" id="add_yt_pane">
                                    <input type="url" name="youtube_url" class="form-control" placeholder="https://www.youtube.com/watch?v=...">
                                    <div class="mt-2" id="add_yt_prev" style="display:none;">
                                        <img id="add_yt_thumb" src="" style="height:80px;border-radius:8px;" alt="Aperçu">
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
                <div class="modal-footer border-0 pt-0">
                    <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Annuler</button>
                    <button type="submit" class="btn btn-primary"><i class="bi bi-check2 me-1"></i>Ajouter</button>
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
                <h5 class="modal-title fw-bold">Modifier la ressource</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <form method="POST" enctype="multipart/form-data">
                <?= csrf_input() ?>
                <input type="hidden" name="action" value="modifier">
                <input type="hidden" name="id" id="edit_id">
                <div class="modal-body">
                    <div class="mb-3">
                        <label class="form-label">Nom</label>
                        <input type="text" name="nom" id="edit_nom" class="form-control" required>
                    </div>
                    <div class="mb-3">
                        <label class="form-label">Formation</label>
                        <select name="formation_id" id="edit_fid" class="form-select" required>
                            <?php foreach ($formations as $f): ?>
                            <option value="<?= $f['id'] ?>"><?= htmlspecialchars($f['titre']) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="mb-3">
                        <label class="form-label">Nouveau fichier <small class="text-muted">(laisser vide pour conserver)</small></label>
                        <input type="file" name="fichier" class="form-control"
                               accept=".pdf,.mp4,.webm,.ogg,.mov,.avi,.png,.jpg,.jpeg,.docx">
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

<!-- ═══ MODAL VIDÉO ═══ -->
<div class="modal fade" id="modalVideo" tabindex="-1">
    <div class="modal-dialog modal-xl modal-dialog-centered">
        <div class="modal-content bg-black border-0" style="border-radius:14px;">
            <div class="modal-header border-0">
                <span class="text-white fw-bold"><i class="bi bi-play-circle me-2"></i>Lecteur vidéo</span>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" onclick="stopVideo()"></button>
            </div>
            <div class="modal-body p-0" id="videoContainer" style="aspect-ratio:16/9;"></div>
        </div>
    </div>
</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
<script>
function toggleSidebar() { document.getElementById('sidebar').classList.toggle('show'); }

// Aperçu YouTube add
var ytInp = document.querySelector('#add_yt_pane input[type=url]');
if (ytInp) {
    ytInp.addEventListener('input', function() {
        var m = this.value.match(/(?:youtube\.com\/(?:watch\?v=|embed\/|shorts\/)|youtu\.be\/)([a-zA-Z0-9_-]{11})/);
        var prev = document.getElementById('add_yt_prev');
        var thumb = document.getElementById('add_yt_thumb');
        if (m && thumb) { thumb.src = 'https://img.youtube.com/vi/' + m[1] + '/mqdefault.jpg'; prev.style.display = ''; }
        else if (prev) prev.style.display = 'none';
    });
}

function fillEdit(id, fid, nom) {
    document.getElementById('edit_id').value = id;
    document.getElementById('edit_fid').value = fid;
    document.getElementById('edit_nom').value = nom;
    new bootstrap.Modal(document.getElementById('modalModifier')).show();
}

function openVideo(type, ytId, fichier) {
    var c = document.getElementById('videoContainer');
    if (type === 'youtube') {
        c.innerHTML = '<iframe src="https://www.youtube.com/embed/' + ytId + '?autoplay=1&rel=0" width="100%" height="100%" style="border:0;" allowfullscreen allow="autoplay"></iframe>';
    } else {
        c.innerHTML = '<video src="/daniel/project/uploads/' + fichier + '" controls autoplay style="width:100%;height:100%;background:#000;"></video>';
    }
    new bootstrap.Modal(document.getElementById('modalVideo')).show();
}
function stopVideo() { document.getElementById('videoContainer').innerHTML = ''; }
document.getElementById('modalVideo').addEventListener('hidden.bs.modal', stopVideo);
</script>
</body>
</html>
