<?php
require_once '../config/security.php';
require_once '../config/db.php';
require_once '../config/domaines.php';

require_role('admin');

$message = '';
$erreur  = '';

function formations_has_extra_fields(PDO $pdo): bool
{
    static $has = null;
    if ($has !== null) {
        return $has;
    }
    $q = $pdo->query("SHOW COLUMNS FROM formations LIKE 'categorie'");
    $has = (bool)$q->fetch();
    return $has;
}

$hasExtraFields = formations_has_extra_fields($pdo);
$hasDomainesTable = has_table($pdo, 'domaines');
$hasImageField = has_column($pdo, 'formations', 'image_path');
$domainesMeta = $hasDomainesTable ? domaines_meta($pdo) : [];
$domaines = !empty($domainesMeta) ? array_keys($domainesMeta) : [
    'Développement Web',
    'Data & IA',
    'Cybersécurité',
    'Cloud & DevOps',
    'Base de données',
    'Design & Création',
    'Management',
    'Réseaux',
    'Bureautique',
    'BTP & Technique',
    'Entrepreneuriat'
];
$niveaux = ['Débutant', 'Intermédiaire', 'Avancé'];

if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'ajouter_domaine') {
    if (!verify_csrf_or_fail($erreur)) {
        // Erreur CSRF
    } elseif (!$hasDomainesTable) {
        $erreur = 'La table domaines est absente. Exécutez le script SQL de mise à jour.';
    } else {
        $nom = trim($_POST['nom_domaine'] ?? '');
        $description = trim($_POST['description_domaine'] ?? '');
        if ($nom === '') {
            $erreur = 'Le nom du domaine est obligatoire.';
        } else {
            $imgPath = save_uploaded_image($_FILES['image_domaine'] ?? [], 'domaines', $erreur);
            if ($erreur === '') {
                $stmt = $pdo->prepare("
                    INSERT INTO domaines (nom, description, image_path)
                    VALUES (?, ?, ?)
                    ON DUPLICATE KEY UPDATE
                        description = VALUES(description),
                        image_path = IF(VALUES(image_path) IS NULL OR VALUES(image_path) = '', image_path, VALUES(image_path))
                ");
                $stmt->execute([$nom, $description, $imgPath]);
                $message = 'Domaine enregistré/mis à jour avec succès.';
                $domainesMeta = domaines_meta($pdo);
                $domaines = array_keys($domainesMeta);
            }
        }
    }
}

// Ajout
if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['action']) && $_POST['action'] == 'ajouter') {
    if (!verify_csrf_or_fail($erreur)) {
        // Erreur CSRF
    } else {
    $titre       = trim($_POST['titre'] ?? '');
    $description = trim($_POST['description'] ?? '');
    $duree       = (int)($_POST['duree'] ?? 0);
    $categorie   = trim($_POST['categorie'] ?? 'Informatique');
    $niveau      = trim($_POST['niveau'] ?? 'Débutant');
    $imagePath   = null;

    if (empty($titre) || $duree <= 0) {
        $erreur = 'Le titre et la durée sont obligatoires.';
    } else {
        if ($hasImageField) {
            $imagePath = save_uploaded_image($_FILES['image_formation'] ?? [], 'formations', $erreur);
        }
        if ($erreur !== '') {
            // erreur upload
        } elseif ($hasDomainesTable && $categorie !== '') {
            $checkDom = $pdo->prepare("SELECT id FROM domaines WHERE nom = ?");
            $checkDom->execute([$categorie]);
            if (!$checkDom->fetch()) {
                $insDom = $pdo->prepare("INSERT INTO domaines (nom, description) VALUES (?, ?)");
                $insDom->execute([$categorie, '']);
                $domainesMeta = domaines_meta($pdo);
                $domaines = array_keys($domainesMeta);
            }
        }
        if ($erreur === '') {
        if ($hasExtraFields) {
            if ($hasImageField) {
                $stmt = $pdo->prepare("INSERT INTO formations (categorie, titre, description, duree, niveau, image_path) VALUES (?, ?, ?, ?, ?, ?)");
                $stmt->execute([$categorie, $titre, $description, $duree, $niveau, $imagePath]);
            } else {
                $stmt = $pdo->prepare("INSERT INTO formations (categorie, titre, description, duree, niveau) VALUES (?, ?, ?, ?, ?)");
                $stmt->execute([$categorie, $titre, $description, $duree, $niveau]);
            }
        } else {
            $stmt = $pdo->prepare("INSERT INTO formations (titre, description, duree) VALUES (?, ?, ?)");
            $stmt->execute([$titre, $description, $duree]);
        }
        $message = 'Formation ajoutée avec succès.';
        }
    }
    }
}

// Modification
if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['action']) && $_POST['action'] == 'modifier') {
    if (!verify_csrf_or_fail($erreur)) {
        // Erreur CSRF
    } else {
    $id          = (int)$_POST['id'];
    $titre       = trim($_POST['titre'] ?? '');
    $description = trim($_POST['description'] ?? '');
    $duree       = (int)($_POST['duree'] ?? 0);
    $categorie   = trim($_POST['categorie'] ?? 'Informatique');
    $niveau      = trim($_POST['niveau'] ?? 'Débutant');
    $currentImage = trim($_POST['current_image'] ?? '');

    if (empty($titre) || $duree <= 0) {
        $erreur = 'Le titre et la durée sont obligatoires.';
    } else {
        if ($hasImageField) {
            $newImage = save_uploaded_image($_FILES['image_formation'] ?? [], 'formations', $erreur);
            $imageToKeep = $newImage ?: $currentImage;
        } else {
            $imageToKeep = null;
        }
        if ($erreur !== '') {
            // erreur upload
        } elseif ($hasDomainesTable && $categorie !== '') {
            $checkDom = $pdo->prepare("SELECT id FROM domaines WHERE nom = ?");
            $checkDom->execute([$categorie]);
            if (!$checkDom->fetch()) {
                $insDom = $pdo->prepare("INSERT INTO domaines (nom, description) VALUES (?, ?)");
                $insDom->execute([$categorie, '']);
                $domainesMeta = domaines_meta($pdo);
                $domaines = array_keys($domainesMeta);
            }
        }
        if ($erreur === '') {
        if ($hasExtraFields) {
            if ($hasImageField) {
                $stmt = $pdo->prepare("UPDATE formations SET categorie=?, titre=?, description=?, duree=?, niveau=?, image_path=? WHERE id=?");
                $stmt->execute([$categorie, $titre, $description, $duree, $niveau, $imageToKeep, $id]);
            } else {
                $stmt = $pdo->prepare("UPDATE formations SET categorie=?, titre=?, description=?, duree=?, niveau=? WHERE id=?");
                $stmt->execute([$categorie, $titre, $description, $duree, $niveau, $id]);
            }
        } else {
            $stmt = $pdo->prepare("UPDATE formations SET titre=?, description=?, duree=? WHERE id=?");
            $stmt->execute([$titre, $description, $duree, $id]);
        }
        $message = 'Formation modifiée avec succès.';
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
    $pdo->prepare("DELETE FROM formations WHERE id = ?")->execute([$id]);
    $message = 'Formation supprimée.';
    }
}

// Recherche / filtre
$recherche = trim($_GET['recherche'] ?? '');
$domaine = trim($_GET['domaine'] ?? '');
if ($recherche) {
    if ($hasExtraFields) {
        $stmt = $pdo->prepare("
            SELECT f.id, f.categorie, f.titre, f.description, f.duree, f.niveau, f.image_path, f.created_at, COUNT(i.id) as nb_inscrits
            FROM formations f
            LEFT JOIN inscriptions i ON i.formation_id = f.id
            WHERE (f.titre LIKE ? OR f.description LIKE ? OR f.categorie LIKE ?)
            " . ($domaine !== '' ? "AND f.categorie = ? " : "") . "
            GROUP BY f.id, f.categorie, f.titre, f.description, f.duree, f.niveau, f.image_path, f.created_at
            ORDER BY f.created_at DESC
        ");
        $params = ["%$recherche%", "%$recherche%", "%$recherche%"];
        if ($domaine !== '') { $params[] = $domaine; }
        $stmt->execute($params);
    } else {
        $stmt = $pdo->prepare("
            SELECT f.id, f.titre, f.description, f.duree, f.created_at, COUNT(i.id) as nb_inscrits
            FROM formations f
            LEFT JOIN inscriptions i ON i.formation_id = f.id
            WHERE f.titre LIKE ?
            GROUP BY f.id, f.titre, f.description, f.duree, f.created_at
            ORDER BY f.created_at DESC
        ");
        $stmt->execute(["%$recherche%"]);
    }
} else {
    if ($hasExtraFields) {
        if ($domaine !== '') {
            $stmt = $pdo->prepare("
                SELECT f.id, f.categorie, f.titre, f.description, f.duree, f.niveau, f.image_path, f.created_at, COUNT(i.id) as nb_inscrits
                FROM formations f
                LEFT JOIN inscriptions i ON i.formation_id = f.id
                WHERE f.categorie = ?
                GROUP BY f.id, f.categorie, f.titre, f.description, f.duree, f.niveau, f.image_path, f.created_at
                ORDER BY f.created_at DESC
            ");
            $stmt->execute([$domaine]);
        } else {
            $stmt = $pdo->query("
                SELECT f.id, f.categorie, f.titre, f.description, f.duree, f.niveau, f.image_path, f.created_at, COUNT(i.id) as nb_inscrits
                FROM formations f
                LEFT JOIN inscriptions i ON i.formation_id = f.id
                GROUP BY f.id, f.categorie, f.titre, f.description, f.duree, f.niveau, f.image_path, f.created_at
                ORDER BY f.created_at DESC
            ");
        }
    } else {
        $stmt = $pdo->query("
            SELECT f.id, f.titre, f.description, f.duree, f.created_at, COUNT(i.id) as nb_inscrits
            FROM formations f
            LEFT JOIN inscriptions i ON i.formation_id = f.id
            GROUP BY f.id, f.titre, f.description, f.duree, f.created_at
            ORDER BY f.created_at DESC
        ");
    }
}
$formations = $stmt->fetchAll();
?>
<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Formations — Admin CFTP-L2C</title>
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
            <h6 class="mb-0">Gestion des formations</h6>
        </div>
        <div class="d-flex gap-2">
            <button class="btn btn-outline-primary btn-sm" data-bs-toggle="modal" data-bs-target="#modalDomaine">
                <i class="bi bi-collection me-1"></i> Ajouter domaine
            </button>
            <button class="btn btn-primary btn-sm" data-bs-toggle="modal" data-bs-target="#modalAjouter">
                <i class="bi bi-plus-circle me-1"></i> Ajouter formation
            </button>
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
                <span><i class="bi bi-journal-bookmark me-2 text-primary"></i>Formations (<?= count($formations) ?>)</span>
                <form method="GET" class="d-flex gap-2">
                    <input type="text" name="recherche" class="form-control form-control-sm"
                           placeholder="Rechercher titre, description, domaine..."
                           value="<?= htmlspecialchars($recherche) ?>" style="width:240px;">
                    <?php if ($hasExtraFields): ?>
                    <select name="domaine" class="form-select form-select-sm" style="width:220px;">
                        <option value="">Tous les domaines</option>
                        <?php foreach ($domaines as $d): ?>
                            <option value="<?= htmlspecialchars($d) ?>" <?= $domaine === $d ? 'selected' : '' ?>><?= htmlspecialchars($d) ?></option>
                        <?php endforeach; ?>
                    </select>
                    <?php endif; ?>
                    <button class="btn btn-sm btn-outline-primary" type="submit">
                        <i class="bi bi-search"></i>
                    </button>
                    <?php if ($recherche): ?>
                        <a href="/daniel/project/admin/formations.php" class="btn btn-sm btn-outline-secondary">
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
                                <th>Titre</th>
                                <?php if ($hasExtraFields): ?><th>Domaine</th><?php endif; ?>
                                <th>Durée</th>
                                <?php if ($hasExtraFields): ?><th>Niveau</th><?php endif; ?>
                                <th>Inscrits</th>
                                <th>Créée le</th>
                                <th>Actions</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if (empty($formations)): ?>
                            <tr><td colspan="<?= $hasExtraFields ? 8 : 6 ?>" class="text-center text-muted py-4">Aucune formation trouvée</td></tr>
                            <?php else: ?>
                            <?php foreach ($formations as $f): ?>
                            <tr>
                                <?php
                                $img = !empty($f['image_path'])
                                    ? $f['image_path']
                                    : resolve_domain_image_url($f['categorie'] ?? 'Formations', $domainesMeta);
                                ?>
                                <td class="text-muted"><?= $f['id'] ?></td>
                                <td>
                                    <div class="mb-1">
                                        <img src="<?= htmlspecialchars($img) ?>" alt="<?= htmlspecialchars($f['titre']) ?>" style="width:58px;height:58px;object-fit:cover;border-radius:10px;border:1px solid #dfe8f4;">
                                    </div>
                                    <div style="font-weight:500;"><?= htmlspecialchars($f['titre']) ?></div>
                                    <div style="font-size:0.78rem;color:#7f8c8d;">
                                        <?= htmlspecialchars(substr($f['description'], 0, 60)) ?>...
                                    </div>
                                </td>
                                <?php if ($hasExtraFields): ?>
                                <td><span class="badge-status badge-user"><?= htmlspecialchars($f['categorie']) ?></span></td>
                                <?php endif; ?>
                                <td>
                                    <span class="badge-status badge-cours"><?= $f['duree'] ?>h</span>
                                </td>
                                <?php if ($hasExtraFields): ?>
                                <td><span class="badge-status badge-admin"><?= htmlspecialchars($f['niveau']) ?></span></td>
                                <?php endif; ?>
                                <td>
                                    <a href="/daniel/project/admin/inscriptions.php?formation_id=<?= $f['id'] ?>"
                                       class="badge-status badge-user text-decoration-none">
                                        <?= $f['nb_inscrits'] ?> inscrit(s)
                                    </a>
                                </td>
                                <td><?= date('d/m/Y', strtotime($f['created_at'])) ?></td>
                                <td>
                                    <button class="btn btn-sm btn-outline-primary me-1"
                                            onclick="remplirModifier(
                                                <?= $f['id'] ?>,
                                                '<?= addslashes($f['titre']) ?>',
                                                <?= $f['duree'] ?>,
                                                '<?= addslashes($f['description']) ?>',
                                                '<?= addslashes($f['categorie'] ?? 'Informatique') ?>',
                                                '<?= addslashes($f['niveau'] ?? 'Débutant') ?>',
                                                '<?= addslashes($f['image_path'] ?? '') ?>'
                                            )">
                                        <i class="bi bi-pencil"></i>
                                    </button>
                                    <form method="POST" class="d-inline" onsubmit="return confirm('Supprimer cette formation et toutes ses données ?')">
                                        <?= csrf_input() ?>
                                        <input type="hidden" name="action" value="supprimer">
                                        <input type="hidden" name="id" value="<?= $f['id'] ?>">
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

<!-- Modal Ajouter -->
<div class="modal fade" id="modalAjouter" tabindex="-1">
    <div class="modal-dialog">
        <div class="modal-content" style="border-radius:12px;">
            <div class="modal-header border-0 pb-0">
                <h5 class="modal-title fw-bold">Ajouter une formation</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <form method="POST" enctype="multipart/form-data">
                <?= csrf_input() ?>
                <input type="hidden" name="action" value="ajouter">
                <div class="modal-body">
                    <div class="mb-3">
                        <label class="form-label">Titre</label>
                        <input type="text" name="titre" class="form-control" required>
                    </div>
                    <?php if ($hasExtraFields): ?>
                    <div class="mb-3">
                        <label class="form-label">Domaine</label>
                        <select name="categorie" class="form-select" required>
                            <?php foreach ($domaines as $d): ?>
                            <option value="<?= htmlspecialchars($d) ?>"><?= htmlspecialchars($d) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <?php endif; ?>
                    <div class="mb-3">
                        <label class="form-label">Description</label>
                        <textarea name="description" class="form-control" rows="3"></textarea>
                    </div>
                    <?php if ($hasImageField): ?>
                    <div class="mb-3">
                        <label class="form-label">Image de formation</label>
                        <input type="file" name="image_formation" class="form-control" accept=".jpg,.jpeg,.png,.webp,.avif,.gif,.svg">
                        <small class="text-muted">Formats acceptés: jpg, jpeg, png, webp, avif, gif, svg (max 5MB).</small>
                    </div>
                    <?php endif; ?>
                    <div class="mb-3">
                        <label class="form-label">Durée (en heures)</label>
                        <input type="number" name="duree" class="form-control" min="1" required>
                    </div>
                    <?php if ($hasExtraFields): ?>
                    <div class="mb-3">
                        <label class="form-label">Niveau</label>
                        <select name="niveau" class="form-select">
                            <?php foreach ($niveaux as $n): ?>
                            <option value="<?= htmlspecialchars($n) ?>"><?= htmlspecialchars($n) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <?php endif; ?>
                </div>
                <div class="modal-footer border-0 pt-0">
                    <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Annuler</button>
                    <button type="submit" class="btn btn-primary">Ajouter</button>
                </div>
            </form>
        </div>
    </div>
</div>

<!-- Modal Modifier -->
<div class="modal fade" id="modalModifier" tabindex="-1">
    <div class="modal-dialog">
        <div class="modal-content" style="border-radius:12px;">
            <div class="modal-header border-0 pb-0">
                <h5 class="modal-title fw-bold">Modifier la formation</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <form method="POST" enctype="multipart/form-data">
                <?= csrf_input() ?>
                <input type="hidden" name="action" value="modifier">
                <input type="hidden" name="id" id="edit_id">
                <input type="hidden" name="current_image" id="edit_current_image">
                <div class="modal-body">
                    <div class="mb-3">
                        <label class="form-label">Titre</label>
                        <input type="text" name="titre" id="edit_titre" class="form-control" required>
                    </div>
                    <?php if ($hasExtraFields): ?>
                    <div class="mb-3">
                        <label class="form-label">Domaine</label>
                        <select name="categorie" id="edit_categorie" class="form-select" required>
                            <?php foreach ($domaines as $d): ?>
                            <option value="<?= htmlspecialchars($d) ?>"><?= htmlspecialchars($d) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <?php endif; ?>
                    <div class="mb-3">
                        <label class="form-label">Description</label>
                        <textarea name="description" id="edit_description" class="form-control" rows="3"></textarea>
                    </div>
                    <?php if ($hasImageField): ?>
                    <div class="mb-3">
                        <label class="form-label">Image de formation</label>
                        <input type="file" name="image_formation" class="form-control" accept=".jpg,.jpeg,.png,.webp,.avif,.gif,.svg">
                        <small class="text-muted">Laisser vide pour garder l'image actuelle.</small>
                    </div>
                    <?php endif; ?>
                    <div class="mb-3">
                        <label class="form-label">Durée (en heures)</label>
                        <input type="number" name="duree" id="edit_duree" class="form-control" min="1" required>
                    </div>
                    <?php if ($hasExtraFields): ?>
                    <div class="mb-3">
                        <label class="form-label">Niveau</label>
                        <select name="niveau" id="edit_niveau" class="form-select">
                            <?php foreach ($niveaux as $n): ?>
                            <option value="<?= htmlspecialchars($n) ?>"><?= htmlspecialchars($n) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <?php endif; ?>
                </div>
                <div class="modal-footer border-0 pt-0">
                    <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Annuler</button>
                    <button type="submit" class="btn btn-primary">Enregistrer</button>
                </div>
            </form>
        </div>
    </div>
</div>

<!-- Modal Ajouter Domaine -->
<div class="modal fade" id="modalDomaine" tabindex="-1">
    <div class="modal-dialog">
        <div class="modal-content" style="border-radius:12px;">
            <div class="modal-header border-0 pb-0">
                <h5 class="modal-title fw-bold">Ajouter un domaine</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <form method="POST" enctype="multipart/form-data">
                <?= csrf_input() ?>
                <input type="hidden" name="action" value="ajouter_domaine">
                <div class="modal-body">
                    <div class="mb-3">
                        <label class="form-label">Nom du domaine</label>
                        <input type="text" name="nom_domaine" class="form-control" required>
                    </div>
                    <div class="mb-3">
                        <label class="form-label">Description</label>
                        <textarea name="description_domaine" class="form-control" rows="3"></textarea>
                    </div>
                    <div class="mb-3">
                        <label class="form-label">Image du domaine</label>
                        <input type="file" name="image_domaine" class="form-control" accept=".jpg,.jpeg,.png,.webp,.avif,.gif,.svg">
                        <small class="text-muted">Formats acceptés: jpg, jpeg, png, webp, avif, gif, svg (max 5MB).</small>
                    </div>
                </div>
                <div class="modal-footer border-0 pt-0">
                    <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Annuler</button>
                    <button type="submit" class="btn btn-primary">Ajouter domaine</button>
                </div>
            </form>
        </div>
    </div>
</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
<script>
function remplirModifier(id, titre, duree, description, categorie, niveau, imagePath) {
    document.getElementById('edit_id').value          = id;
    document.getElementById('edit_titre').value       = titre;
    document.getElementById('edit_duree').value       = duree;
    document.getElementById('edit_description').value = description;
    const imgEl = document.getElementById('edit_current_image');
    if (imgEl) imgEl.value = imagePath || '';
    const catEl = document.getElementById('edit_categorie');
    const nivEl = document.getElementById('edit_niveau');
    if (catEl) catEl.value = categorie || 'Informatique';
    if (nivEl) nivEl.value = niveau || 'Débutant';
    new bootstrap.Modal(document.getElementById('modalModifier')).show();
}

function toggleSidebar() {
    document.getElementById('sidebar').classList.toggle('show');
}
</script>
</body>
</html>
