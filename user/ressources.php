<?php
require_once '../config/security.php';
require_once '../config/db.php';

require_role('user');

$user_id     = $_SESSION['user_id'];
$formation_id = (int)($_GET['formation_id'] ?? 0);

function extract_resource_yt_id(string $url): string {
    preg_match('/(?:youtube\.com\/(?:watch\?v=|embed\/|shorts\/)|youtu\.be\/)([a-zA-Z0-9_-]{11})/', $url, $m);
    return $m[1] ?? '';
}

function upload_resource_url(string $file): string {
    return '/daniel/project/uploads/' . rawurlencode($file);
}

function resource_module_order_from_name(string $name): int {
    preg_match('/\bmodule\s*0*([0-9]+)/iu', $name, $m);
    return isset($m[1]) ? (int)$m[1] : 0;
}

$hasVideoColumns = false;
try {
    $hasVideoColumns = (bool)$pdo->query("SHOW COLUMNS FROM ressources LIKE 'video_url'")->fetch();
} catch (PDOException $e) {
    $hasVideoColumns = false;
}

// Formations auxquelles l'utilisateur est inscrit
$mes_formations = $pdo->prepare("
    SELECT f.id, f.titre
    FROM inscriptions i
    JOIN formations f ON f.id = i.formation_id
    WHERE i.user_id = ?
    ORDER BY f.titre
");
$mes_formations->execute([$user_id]);
$mes_formations = $mes_formations->fetchAll();

// Ressources de la formation sélectionnée (ou toutes)
$resourceFormationIds = [];
if ($formation_id > 0) {
    $check = $pdo->prepare("SELECT id FROM inscriptions WHERE user_id = ? AND formation_id = ?");
    $check->execute([$user_id, $formation_id]);

    if ($check->fetch()) {
        $resourceFormationIds = [$formation_id];
        $stmt = $pdo->prepare("
            SELECT r.*, f.titre as formation_titre
            FROM ressources r
            JOIN formations f ON f.id = r.formation_id
            WHERE r.formation_id = ?
            ORDER BY r.id ASC
        ");
        $stmt->execute([$formation_id]);
    } else {
        $formation_id = 0;
        $resourceFormationIds = [];
        $stmt = $pdo->prepare("SELECT r.*, f.titre as formation_titre FROM ressources r JOIN formations f ON f.id = r.formation_id WHERE 1=0");
        $stmt->execute([]);
    }
} else {
    $resourceFormationIds = array_map('intval', array_column($mes_formations, 'id'));
    // Toutes les ressources des formations où l'utilisateur est inscrit
    $stmt = $pdo->prepare("
        SELECT r.*, f.titre as formation_titre
        FROM ressources r
        JOIN formations f ON f.id = r.formation_id
        WHERE f.id IN (
            SELECT formation_id FROM inscriptions WHERE user_id = ?
        )
        ORDER BY f.titre, r.id
    ");
    $stmt->execute([$user_id]);
}
$ressources = $stmt->fetchAll();

try {
    $hasModules = (bool)$pdo->query("SHOW TABLES LIKE 'modules'")->fetch();
    $hasProgress = (bool)$pdo->query("SHOW TABLES LIKE 'user_module_progress'")->fetch();
} catch (PDOException $e) {
    $hasModules = false;
    $hasProgress = false;
}

if ($hasModules && !empty($resourceFormationIds)) {
    $placeholders = implode(',', array_fill(0, count($resourceFormationIds), '?'));
    $existingVideoKeys = [];

    foreach ($ressources as $resource) {
        $resourceVideoType = $resource['video_type'] ?? '';
        if ($resourceVideoType === 'youtube') {
            $resourceYtId = extract_resource_yt_id($resource['video_url'] ?? '');
            if ($resourceYtId !== '') {
                $existingVideoKeys[(int)$resource['formation_id'] . '|youtube|' . $resourceYtId] = true;
            }
        } elseif (!empty($resource['fichier'])) {
            $ext = strtolower(pathinfo($resource['fichier'], PATHINFO_EXTENSION));
            if ($resourceVideoType === 'upload' || ($resource['type'] ?? '') === 'video' || in_array($ext, ['mp4','webm','ogg','mov','avi'])) {
                $existingVideoKeys[(int)$resource['formation_id'] . '|upload|' . $resource['fichier']] = true;
            }
        }
    }

    $allModulesStmt = $pdo->prepare("
        SELECT id, formation_id, ordre
        FROM modules
        WHERE formation_id IN ($placeholders)
        ORDER BY formation_id, ordre, id
    ");
    $allModulesStmt->execute($resourceFormationIds);
    $allModules = $allModulesStmt->fetchAll();

    $previousModuleById = [];
    $lastModuleByFormation = [];
    foreach ($allModules as $moduleRow) {
        $fid = (int)$moduleRow['formation_id'];
        $mid = (int)$moduleRow['id'];
        $previousModuleById[$mid] = $lastModuleByFormation[$fid] ?? 0;
        $lastModuleByFormation[$fid] = $mid;
    }

    $completedModules = [];
    if ($hasProgress) {
        $progressStmt = $pdo->prepare("
            SELECT module_id
            FROM user_module_progress
            WHERE user_id = ? AND formation_id IN ($placeholders)
        ");
        $progressStmt->execute(array_merge([$user_id], $resourceFormationIds));
        foreach ($progressStmt->fetchAll() as $progressRow) {
            $completedModules[(int)$progressRow['module_id']] = true;
        }
    }

    $moduleVideosStmt = $pdo->prepare("
        SELECT
            m.id AS module_id,
            m.formation_id,
            m.titre AS module_titre,
            m.ordre,
            m.video_type,
            m.video_url,
            m.video_fichier,
            f.titre AS formation_titre
        FROM modules m
        JOIN formations f ON f.id = m.formation_id
        WHERE m.formation_id IN ($placeholders)
          AND (
              (m.video_type = 'youtube' AND m.video_url IS NOT NULL AND m.video_url != '')
              OR
              (m.video_type = 'upload' AND m.video_fichier IS NOT NULL AND m.video_fichier != '')
          )
        ORDER BY f.titre, m.ordre, m.id
    ");
    $moduleVideosStmt->execute($resourceFormationIds);

    foreach ($moduleVideosStmt->fetchAll() as $videoModule) {
        $moduleId = (int)$videoModule['module_id'];
        $moduleVideoType = $videoModule['video_type'] ?? '';
        $moduleFile = $moduleVideoType === 'upload' ? ($videoModule['video_fichier'] ?? '') : '';
        $moduleYtId = $moduleVideoType === 'youtube' ? extract_resource_yt_id($videoModule['video_url'] ?? '') : '';

        if ($moduleVideoType === 'youtube') {
            if ($moduleYtId === '') continue;
            $videoKey = (int)$videoModule['formation_id'] . '|youtube|' . $moduleYtId;
        } else {
            if ($moduleFile === '') continue;
            $videoKey = (int)$videoModule['formation_id'] . '|upload|' . $moduleFile;
        }

        $previousModuleId = $previousModuleById[$moduleId] ?? 0;
        $isCompleted = !empty($completedModules[$moduleId]);
        $isUnlocked = !$hasProgress || $isCompleted || $previousModuleId === 0 || !empty($completedModules[$previousModuleId]);

        $resourceName = 'Module ' . str_pad((string)$videoModule['ordre'], 2, '0', STR_PAD_LEFT) . ' - ' . $videoModule['module_titre'];
        $moduleResource = [
            'id' => 'module-' . $moduleId,
            'formation_id' => (int)$videoModule['formation_id'],
            'nom' => $resourceName,
            'fichier' => $moduleFile,
            'type' => $moduleVideoType === 'youtube' ? 'video_youtube' : 'video',
            'video_url' => $videoModule['video_url'] ?? '',
            'video_type' => $moduleVideoType,
            'formation_titre' => $videoModule['formation_titre'],
            'source' => 'module',
            'module_id' => $moduleId,
            'module_locked' => !$isUnlocked,
            'module_completed' => $isCompleted,
        ];

        $matchedResourceIndex = null;
        foreach ($ressources as $resourceIndex => $existingResource) {
            if ((int)($existingResource['formation_id'] ?? 0) !== (int)$videoModule['formation_id']) {
                continue;
            }

            $existingType = strtolower((string)($existingResource['type'] ?? ''));
            if (!in_array($existingType, ['video_youtube', 'youtube', 'video'], true)) {
                continue;
            }

            $sameName = trim((string)($existingResource['nom'] ?? '')) === $resourceName;
            $sameOrder = resource_module_order_from_name((string)($existingResource['nom'] ?? '')) === (int)$videoModule['ordre'];

            if ($sameName || $sameOrder) {
                $matchedResourceIndex = $resourceIndex;
                break;
            }
        }

        if ($matchedResourceIndex !== null) {
            $ressources[$matchedResourceIndex] = array_merge($ressources[$matchedResourceIndex], $moduleResource);
            $existingVideoKeys[$videoKey] = true;
            continue;
        }

        if (isset($existingVideoKeys[$videoKey])) {
            continue;
        }

        $ressources[] = $moduleResource;
        $existingVideoKeys[$videoKey] = true;
    }
}
?>
<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Ressources — CFTP-L2C</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.0/font/bootstrap-icons.css" rel="stylesheet">
    <link href="/daniel/project/assets/css/style.css" rel="stylesheet">
    <style>
        .resource-thumb {
            width: 96px;
            height: 60px;
            border: 0;
            border-radius: 8px;
            overflow: hidden;
            background: #0f1f33;
            display: flex;
            align-items: center;
            justify-content: center;
            flex-shrink: 0;
            position: relative;
            padding: 0;
            cursor: pointer;
        }
        .resource-thumb img,
        .resource-thumb video {
            width: 100%;
            height: 100%;
            object-fit: cover;
            display: block;
        }
        .resource-thumb::after {
            content: "";
            position: absolute;
            inset: 0;
            background: rgba(0, 0, 0, .22);
        }
        .resource-thumb .play-overlay {
            position: absolute;
            inset: 0;
            z-index: 1;
            display: flex;
            align-items: center;
            justify-content: center;
            color: #fff;
            font-size: 1.65rem;
        }
        .resource-thumb.is-locked {
            cursor: not-allowed;
            opacity: .58;
        }
        .resource-actions {
            display: flex;
            gap: 8px;
            flex-wrap: wrap;
            justify-content: flex-end;
        }
        @media (max-width: 575px) {
            .resource-item {
                align-items: flex-start;
                flex-wrap: wrap;
            }
            .resource-actions {
                width: 100%;
                justify-content: flex-start;
                margin-left: 110px;
            }
        }
    </style>
</head>
<body>

<?php include '../user/sidebar.php'; ?>

<div class="main-content">
    <div class="topbar">
        <div class="d-flex align-items-center gap-3">
            <button class="sidebar-toggle" onclick="toggleSidebar()"><i class="bi bi-list"></i></button>
            <h6 class="mb-0">Mes ressources</h6>
        </div>
    </div>

    <div class="page-body">

        <!-- Filtre par formation -->
        <div class="card mb-4">
            <div class="card-body py-3">
                <form method="GET" class="d-flex align-items-center gap-3 flex-wrap">
                    <label class="form-label mb-0 fw-semibold">Filtrer par formation :</label>
                    <select name="formation_id" class="form-select" style="max-width:300px;"
                            onchange="this.form.submit()">
                        <option value="0">Toutes mes formations</option>
                        <?php foreach ($mes_formations as $f): ?>
                        <option value="<?= $f['id'] ?>" <?= $formation_id == $f['id'] ? 'selected' : '' ?>>
                            <?= htmlspecialchars($f['titre']) ?>
                        </option>
                        <?php endforeach; ?>
                    </select>
                </form>
            </div>
        </div>

        <?php if (empty($mes_formations)): ?>
            <div class="alert alert-info">
                <i class="bi bi-info-circle me-2"></i>
                Vous n'êtes inscrit à aucune formation. <a href="/daniel/project/user/formations.php">Parcourir le catalogue</a>.
            </div>
        <?php elseif (empty($ressources)): ?>
            <div class="text-center py-5">
                <i class="bi bi-folder2" style="font-size:2.5rem;color:#ddd;"></i>
                <p class="text-muted mt-2">Aucune ressource disponible pour le moment.</p>
            </div>
        <?php else: ?>

        <?php
        // Grouper les ressources par formation
        $grouped = [];
        foreach ($ressources as $r) {
            $grouped[$r['formation_titre']][] = $r;
        }
        ?>

        <?php foreach ($grouped as $titre_formation => $items): ?>
        <div class="card mb-3">
            <div class="card-header">
                <i class="bi bi-journal-bookmark me-2 text-primary"></i>
                <?= htmlspecialchars($titre_formation) ?>
            </div>
            <div class="card-body">
                <?php foreach ($items as $r): ?>
                <?php
                    $file = $r['fichier'] ?? '';
                    $type = strtolower((string)($r['type'] ?? 'other'));
                    $ext = strtolower(pathinfo($file, PATHINFO_EXTENSION));
                    $videoType = strtolower((string)($r['video_type'] ?? ''));
                    $declaredYoutube = in_array($type, ['video_youtube', 'youtube'], true);
                    $declaredVideo = $declaredYoutube || in_array($type, ['video', 'video_upload'], true);
                    $videoUrl = (string)($r['video_url'] ?? '');
                    if ($videoUrl === '' && $declaredYoutube && $file !== '') {
                        $videoUrl = $file;
                    }
                    $ytId = ($videoType === 'youtube' || $declaredYoutube) ? extract_resource_yt_id($videoUrl) : '';
                    $isUploadVideo = !$ytId && ($videoType === 'upload' || $declaredVideo || in_array($ext, ['mp4','webm','ogg','mov','avi']));
                    $isVideo = (bool)$ytId || $isUploadVideo;
                    $fileExists = $file !== '' && is_file(__DIR__ . '/../uploads/' . $file);
                    $uploadUrl = $file !== '' ? upload_resource_url($file) : '';
                    $iconType = $ytId || $isUploadVideo ? 'video' : ($type === 'pdf' ? 'pdf' : 'other');
                    $isModuleVideo = ($r['source'] ?? '') === 'module';
                    $isLockedModuleVideo = $isModuleVideo && !empty($r['module_locked']);
                    $isCompletedModuleVideo = $isModuleVideo && !empty($r['module_completed']);
                ?>
                <div class="resource-item">
                    <?php if ($ytId): ?>
                        <button type="button"
                                class="resource-thumb <?= $isLockedModuleVideo ? 'is-locked' : '' ?>"
                                <?= $isLockedModuleVideo ? 'disabled' : 'onclick="return openResourceVideo(\'youtube\', ' . htmlspecialchars(json_encode($ytId), ENT_QUOTES, 'UTF-8') . ', \'\')"' ?>
                                aria-label="<?= $isLockedModuleVideo ? 'Vidéo verrouillée' : 'Visionner ' . htmlspecialchars($r['nom'], ENT_QUOTES, 'UTF-8') ?>">
                            <img src="https://i.ytimg.com/vi/<?= htmlspecialchars($ytId, ENT_QUOTES, 'UTF-8') ?>/mqdefault.jpg"
                                 alt="Couverture vidéo" loading="lazy">
                            <span class="play-overlay">
                                <i class="bi <?= $isLockedModuleVideo ? 'bi-lock-fill' : 'bi-play-circle-fill' ?>"></i>
                            </span>
                        </button>
                    <?php elseif ($isUploadVideo && $fileExists): ?>
                        <button type="button"
                                class="resource-thumb <?= $isLockedModuleVideo ? 'is-locked' : '' ?>"
                                <?= $isLockedModuleVideo ? 'disabled' : 'onclick="return openResourceVideo(\'upload\', \'\', ' . htmlspecialchars(json_encode($file), ENT_QUOTES, 'UTF-8') . ')"' ?>
                                aria-label="<?= $isLockedModuleVideo ? 'Vidéo verrouillée' : 'Visionner ' . htmlspecialchars($r['nom'], ENT_QUOTES, 'UTF-8') ?>">
                            <video src="<?= htmlspecialchars($uploadUrl, ENT_QUOTES, 'UTF-8') ?>" muted preload="metadata"></video>
                            <span class="play-overlay">
                                <i class="bi <?= $isLockedModuleVideo ? 'bi-lock-fill' : 'bi-play-circle-fill' ?>"></i>
                            </span>
                        </button>
                    <?php else: ?>
                        <div class="resource-icon <?= htmlspecialchars($iconType, ENT_QUOTES, 'UTF-8') ?>">
                            <?php if ($type === 'pdf'): ?>
                                <i class="bi bi-file-earmark-pdf"></i>
                            <?php elseif ($isVideo): ?>
                                <i class="bi bi-camera-video"></i>
                            <?php else: ?>
                                <i class="bi bi-file-earmark"></i>
                            <?php endif; ?>
                        </div>
                    <?php endif; ?>
                    <div class="flex-grow-1">
                        <div style="font-weight:500;font-size:0.9rem;"><?= htmlspecialchars($r['nom']) ?></div>
                        <?php if ($ytId): ?>
                            <small class="text-muted"><i class="bi bi-youtube text-danger me-1"></i>Vidéo YouTube</small>
                        <?php elseif ($isUploadVideo): ?>
                            <small class="text-muted"><i class="bi bi-camera-video me-1"></i>Vidéo</small>
                        <?php else: ?>
                            <small class="text-muted"><?= strtoupper(htmlspecialchars($type)) ?></small>
                        <?php endif; ?>
                        <?php if ($isModuleVideo): ?>
                            <span class="badge <?= $isCompletedModuleVideo ? 'text-bg-success' : 'text-bg-light' ?> ms-1">
                                <?= $isCompletedModuleVideo ? 'Module terminé' : 'Vidéo du module' ?>
                            </span>
                        <?php endif; ?>
                    </div>
                    <div class="resource-actions">
                        <?php if ($isLockedModuleVideo): ?>
                            <span class="badge text-bg-secondary">
                                <i class="bi bi-lock me-1"></i>Terminez le module précédent
                            </span>
                        <?php elseif ($ytId): ?>
                            <button type="button" class="btn btn-sm btn-outline-danger"
                                    onclick="return openResourceVideo('youtube', <?= json_encode($ytId) ?>, '')">
                                <i class="bi bi-play-fill me-1"></i>Visionner
                            </button>
                        <?php elseif ($isUploadVideo && $fileExists): ?>
                            <button type="button" class="btn btn-sm btn-outline-primary"
                                    onclick="return openResourceVideo('upload', '', <?= json_encode($file) ?>)">
                                <i class="bi bi-play-fill me-1"></i>Visionner
                            </button>
                            <?php if (!$isModuleVideo): ?>
                            <a href="<?= htmlspecialchars($uploadUrl, ENT_QUOTES, 'UTF-8') ?>" download class="btn btn-sm btn-primary">
                                <i class="bi bi-download me-1"></i>Télécharger
                            </a>
                            <?php endif; ?>
                        <?php elseif ($fileExists): ?>
                            <a href="<?= htmlspecialchars($uploadUrl, ENT_QUOTES, 'UTF-8') ?>"
                               target="_blank"
                               class="btn btn-sm btn-outline-primary">
                                <i class="bi bi-eye me-1"></i>Ouvrir
                            </a>
                            <a href="<?= htmlspecialchars($uploadUrl, ENT_QUOTES, 'UTF-8') ?>"
                               download
                               class="btn btn-sm btn-primary">
                                <i class="bi bi-download me-1"></i>Télécharger
                            </a>
                        <?php else: ?>
                            <span class="badge text-bg-secondary">Fichier indisponible</span>
                        <?php endif; ?>
                    </div>
                </div>
                <?php endforeach; ?>
            </div>
        </div>
        <?php endforeach; ?>

        <?php endif; ?>
    </div>
</div>

<div class="modal fade" id="resourceVideoModal" tabindex="-1">
    <div class="modal-dialog modal-xl modal-dialog-centered">
        <div class="modal-content bg-black border-0" style="border-radius:14px;">
            <div class="modal-header border-0">
                <span class="text-white fw-bold"><i class="bi bi-play-circle me-2"></i>Lecture</span>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Fermer"></button>
            </div>
            <div class="modal-body p-0" id="resourceVideoContainer" style="aspect-ratio:16/9;"></div>
        </div>
    </div>
</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
<script>
function toggleSidebar() {
    document.getElementById('sidebar').classList.toggle('show');
}

function encodeUploadPath(file) {
    return String(file || '')
        .split('/')
        .filter(Boolean)
        .map(encodeURIComponent)
        .join('/');
}

function openResourceVideo(type, ytId, fichier) {
    var container = document.getElementById('resourceVideoContainer');
    var modal = document.getElementById('resourceVideoModal');
    if (!container || !modal) return false;

    container.innerHTML = '';
    if (type === 'youtube') {
        if (!/^[a-zA-Z0-9_-]{11}$/.test(ytId || '')) return false;
        container.innerHTML = '<iframe src="https://www.youtube.com/embed/' + encodeURIComponent(ytId) + '?autoplay=1&rel=0&modestbranding=1&playsinline=1" width="100%" height="100%" style="border:0;" allow="autoplay; fullscreen; encrypted-media; picture-in-picture" allowfullscreen></iframe>';
    } else if (type === 'upload') {
        var filePath = encodeUploadPath(fichier);
        if (!filePath) return false;
        container.innerHTML = '<video src="/daniel/project/uploads/' + filePath + '" controls autoplay style="width:100%;height:100%;background:#000;display:block;"></video>';
    } else {
        return false;
    }

    bootstrap.Modal.getOrCreateInstance(modal).show();
    return false;
}

function stopResourceVideo() {
    var container = document.getElementById('resourceVideoContainer');
    if (container) container.innerHTML = '';
}

var resourceVideoModal = document.getElementById('resourceVideoModal');
if (resourceVideoModal) {
    resourceVideoModal.addEventListener('hidden.bs.modal', stopResourceVideo);
}
</script>
</body>
</html>
