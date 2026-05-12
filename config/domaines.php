<?php
// Fonctions liées aux domaines et à la gestion des images uploadées

// Extensions d'images autorisées sur le site
$extensions_ok = ['jpg', 'jpeg', 'png', 'webp', 'avif', 'gif', 'svg'];

function image_allowed_extensions() {
    return ['jpg', 'jpeg', 'png', 'webp', 'avif', 'gif', 'svg'];
}

// Vérifie que le MIME de l'image correspond bien à l'extension
function image_upload_mime_allowed($mime, $ext) {
    $map = [
        'jpg'  => ['image/jpeg'],
        'jpeg' => ['image/jpeg'],
        'png'  => ['image/png'],
        'webp' => ['image/webp'],
        'avif' => ['image/avif'],
        'gif'  => ['image/gif'],
        'svg'  => ['image/svg+xml', 'text/plain'],
    ];
    return isset($map[$ext]) && in_array($mime, $map[$ext]);
}

// Enregistre une image uploadée dans le dossier uploads/
function save_uploaded_image($file, $folderName, &$error) {
    // Pas de fichier envoyé
    if (empty($file['name']) || ($file['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) {
        return null;
    }

    if (($file['error'] ?? UPLOAD_ERR_OK) !== UPLOAD_ERR_OK) {
        $error = "Erreur lors du téléversement de l'image.";
        return null;
    }

    // Max 5 Mo
    if ($file['size'] > 5 * 1024 * 1024) {
        $error = 'Image trop volumineuse (max 5MB).';
        return null;
    }

    $ext = strtolower(pathinfo($file['name'], PATHINFO_EXTENSION));
    if (!in_array($ext, image_allowed_extensions())) {
        $error = 'Format non supporté. Utilisez jpg, jpeg, png, webp, avif, gif ou svg.';
        return null;
    }

    $mime = mime_content_type($file['tmp_name']) ?: '';
    if (!image_upload_mime_allowed($mime, $ext)) {
        $error = 'Type de fichier invalide.';
        return null;
    }

    $dossier = __DIR__ . '/../uploads/' . $folderName;
    if (!is_dir($dossier)) {
        mkdir($dossier, 0755, true);
    }

    // Nom unique pour éviter les doublons
    $nomFichier = $folderName . '-' . date('YmdHis') . '-' . bin2hex(random_bytes(6)) . '.' . $ext;
    $destination = $dossier . '/' . $nomFichier;

    if (!move_uploaded_file($file['tmp_name'], $destination)) {
        $error = "Impossible d'enregistrer l'image.";
        return null;
    }

    return '/daniel/project/uploads/' . $folderName . '/' . $nomFichier;
}

// Vérifie si une table existe dans la base de données
function has_table(PDO $pdo, $table) {
    $stmt = $pdo->prepare("SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ?");
    $stmt->execute([$table]);
    return (int)$stmt->fetchColumn() > 0;
}

// Vérifie si une colonne existe dans une table
function has_column(PDO $pdo, $table, $column) {
    $stmt = $pdo->prepare("SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? AND COLUMN_NAME = ?");
    $stmt->execute([$table, $column]);
    return (int)$stmt->fetchColumn() > 0;
}

// Récupère les infos des domaines depuis la base (image, description)
function domaines_meta(PDO $pdo) {
    if (!has_table($pdo, 'domaines')) {
        return [];
    }

    $rows = $pdo->query("SELECT nom, description, image_path FROM domaines ORDER BY nom ASC")->fetchAll();
    $meta = [];
    foreach ($rows as $r) {
        $meta[$r['nom']] = [
            'description' => $r['description'] ?? '',
            'image_path'  => $r['image_path'] ?? '',
        ];
    }
    return $meta;
}

// Transforme un nom de domaine en slug URL (ex: "Développement Web" → "developpement-web")
function domain_slug($name) {
    $name = trim(mb_strtolower($name, 'UTF-8'));
    $name = str_replace(
        ['à','â','ä','á','ã','å','ç','é','è','ê','ë','í','ì','î','ï','ñ','ó','ò','ô','ö','õ','ú','ù','û','ü','ý','ÿ','œ','æ'],
        ['a','a','a','a','a','a','c','e','e','e','e','i','i','i','i','n','o','o','o','o','o','u','u','u','u','y','y','oe','ae'],
        $name
    );
    $name = preg_replace('/[^a-z0-9]+/', '-', $name);
    return trim($name, '-');
}

// Vérifie qu'un chemin d'image existe bien sur le serveur
function domain_image_exists_from_url($url) {
    if (!$url) return false;
    if (str_starts_with($url, '/daniel/project/')) {
        $path = __DIR__ . '/../' . ltrim(substr($url, strlen('/daniel/project/')), '/');
        return is_file($path);
    }
    return false;
}

// Cherche une image de domaine dans assets/images/domaines/ par son slug
function find_domain_image_by_slug($slug) {
    $dir = __DIR__ . '/../assets/images/domaines/';
    foreach (image_allowed_extensions() as $ext) {
        $fichier = $dir . $slug . '.' . $ext;
        if (is_file($fichier)) {
            return '/daniel/project/assets/images/domaines/' . $slug . '.' . $ext;
        }
    }
    return null;
}

// Retourne l'URL de l'image d'un domaine (depuis la BDD, puis depuis le dossier, sinon image par défaut)
function resolve_domain_image_url($domain, $meta) {
    $fromDb = trim((string)($meta[$domain]['image_path'] ?? ''));
    if ($fromDb && domain_image_exists_from_url($fromDb)) {
        return $fromDb;
    }

    $fromSlug = find_domain_image_by_slug(domain_slug($domain));
    if ($fromSlug) {
        return $fromSlug;
    }

    $fallback = find_domain_image_by_slug('default');
    return $fallback ?: '/daniel/project/assets/images/domaines/default.svg';
}
