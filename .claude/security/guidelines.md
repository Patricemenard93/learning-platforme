# Guide de Securite — CFTP-L2C

## 1. Gestion des secrets et credentials

### Regle fondamentale
> Aucun secret ne doit jamais apparaitre dans le code source ou dans Git.

### Architecture recommandee
```
.env                  ← Variables d'environnement (NON versionne)
.env.example          ← Template sans valeurs reelles (versionne)
config/db.php         ← Lit depuis les constantes PHP ou variables d'env (NON versionne)
.claude/config.json   ← Placeholders uniquement : "${VAR_NAME}" (versionne)
```

### Variables a ne JAMAIS committer
- Mots de passe base de donnees
- Cles API (Stripe, SendGrid, AWS, etc.)
- Tokens d'acces ou secrets OAuth
- Cles de chiffrement / SALT
- Credentials SMTP

### Configuration de .gitignore (deja presente)
```gitignore
config/db.php
.env
.env.local
.env.production
*.key
*.pem
```

---

## 2. Authentification et sessions

### Sessions
```php
// Toujours utiliser ces parametres (config/security.php)
ini_set('session.use_strict_mode',  '1');
ini_set('session.cookie_httponly',  '1');
ini_set('session.cookie_samesite', 'Strict');
session_name('CFTP_SESSID');

// Regenerer l'ID apres connexion reussie
session_regenerate_id(true);
```

### Mots de passe
```php
// Creation
$hash = password_hash($password, PASSWORD_BCRYPT, ['cost' => 12]);

// Verification (timing-safe automatique)
if (!password_verify($input, $stored_hash)) {
    // Echec login
}

// Ne JAMAIS utiliser : MD5, SHA1, SHA256 seuls, crypt()
```

### Protection brute-force
- Max 5 tentatives par tranche de 15 minutes (gere dans `config/security.php`)
- Blocage par IP + nom d'utilisateur
- Delai progressif apres chaque echec

---

## 3. Protection CSRF

### Generer un token
```php
// Dans le formulaire HTML
<input type="hidden" name="csrf_token" value="<?= csrf_token() ?>">
```

### Verifier en reception
```php
// Au debut du handler POST
if (!csrf_verify($_POST['csrf_token'])) {
    http_response_code(403);
    exit('Token CSRF invalide.');
}
```

### Regles
- Tous les formulaires POST **doivent** inclure un token CSRF
- Les tokens expirent apres 1h
- Un token ne peut etre utilise qu'une seule fois (one-time use recommande)

---

## 4. Requetes SQL (prevention injection)

### Toujours : PDO + requetes preparees
```php
// CORRECT
$stmt = $pdo->prepare("SELECT * FROM users WHERE email = ? AND role = ?");
$stmt->execute([$email, $role]);

// INTERDIT — Injection SQL possible
$pdo->query("SELECT * FROM users WHERE email = '$email'");
```

### Construction dynamique (ORDER BY, etc.)
```php
// Whitelist explicite pour les valeurs dynamiques
$allowed_cols = ['titre', 'created_at', 'duree'];
$col = in_array($_GET['sort'], $allowed_cols, true) ? $_GET['sort'] : 'created_at';
$stmt = $pdo->prepare("SELECT * FROM formations ORDER BY {$col} DESC");
```

---

## 5. Uploads de fichiers

### Checklist obligatoire
```php
// 1. Verifier la taille
if ($_FILES['file']['size'] > 50 * 1024 * 1024) { /* trop grand */ }

// 2. Verifier le MIME type reel (pas l'extension)
$finfo = new finfo(FILEINFO_MIME_TYPE);
$mime  = $finfo->file($_FILES['file']['tmp_name']);
$allowed = ['image/jpeg', 'image/png', 'application/pdf'];
if (!in_array($mime, $allowed, true)) { /* refuse */ }

// 3. Generer un nom aleatoire (jamais le nom original)
$ext      = pathinfo($_FILES['file']['name'], PATHINFO_EXTENSION);
$filename = bin2hex(random_bytes(16)) . '.' . strtolower($ext);

// 4. Sauvegarder hors de la racine web si possible
$dest = '/var/uploads/' . $filename;

// 5. Ne jamais executer le fichier uploade
```

### Dossier uploads
- Ajouter un `.htaccess` dans `uploads/` interdisant l'execution PHP :
```apache
php_flag engine off
AddType text/plain .php .php3 .phtml
```

---

## 6. En-tetes HTTP de securite

Configures dans `config/security.php` :

```
Content-Security-Policy: default-src 'self'; script-src 'self' cdn.jsdelivr.net fonts.googleapis.com
X-Frame-Options: DENY
X-Content-Type-Options: nosniff
Referrer-Policy: strict-origin-when-cross-origin
Permissions-Policy: camera=(), microphone=(), geolocation=()
Strict-Transport-Security: max-age=31536000; includeSubDomains (HTTPS uniquement)
```

---

## 7. Logging et monitoring

### Ce qu'il faut logger
- Connexions reussies et echouees (avec IP)
- Changements de mot de passe
- Actions admin destructives (suppression, modification en masse)
- Erreurs 500 et exceptions non gerees
- Tentatives de CSRF invalides

### Ce qu'il ne faut JAMAIS logger
- Mots de passe (meme hasches)
- Tokens complets
- Donnees bancaires
- Donnees personnelles non necessaires (RGPD)

### Format de log recommande
```
[2025-05-12 14:32:01] [INFO] [IP:192.168.1.1] User #42 connected successfully
[2025-05-12 14:33:15] [WARNING] [IP:192.168.1.99] Failed login attempt for email: u***@example.com (attempt 3/5)
[2025-05-12 14:35:00] [ERROR] PDOException in formations.php:87 — ...
```

---

## 8. Checklist de securite avant mise en production

- [ ] `config/db.php` absent du depot Git
- [ ] `uploads/.htaccess` en place (execution PHP desactivee)
- [ ] Mode debug PHP desactive (`display_errors = Off`)
- [ ] HTTPS force sur toute la plateforme
- [ ] Sauvegarde automatique configuree et testee
- [ ] Versions PHP et MySQL a jour
- [ ] Permissions fichiers : 644 (fichiers), 755 (repertoires), 775 (uploads)
- [ ] Rapport d'erreurs PHP vers fichier, pas vers navigateur
- [ ] Tokens CSRF sur tous les formulaires POST verifies
- [ ] Rate-limiting login actif et teste
