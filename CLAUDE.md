# CLAUDE.md — Guide pour Claude Code

## Présentation du projet

**CFTP-L2C** est une plateforme e-learning PHP/MySQL permettant la gestion de formations professionnelles, de modules vidéo, d'inscriptions et de ressources pédagogiques.

## Stack technique

| Couche | Technologie |
|--------|-------------|
| Backend | PHP 8+ (natif, sans framework) |
| Base de données | MySQL via PDO |
| Frontend | Bootstrap 5.3, Bootstrap Icons, Google Fonts (Inter) |
| Serveur local | MAMP (Apache) |
| URL locale | `http://localhost/daniel/project/` |

## Structure des fichiers

```
project/
├── config/
│   ├── db.php              # Connexion PDO (non versionné — voir db.example.php)
│   ├── db.example.php      # Template de connexion à copier
│   ├── security.php        # Sessions sécurisées, CSRF, rate-limiting, rôles
│   ├── email.php           # Configuration PHPMailer
│   ├── email_service.php   # Service d'envoi d'e-mails
│   └── domaines.php        # Domaines/catégories de formations
├── admin/                  # Interface administrateur
│   ├── dashboard.php
│   ├── formations.php
│   ├── modules.php
│   ├── inscriptions.php
│   ├── users.php
│   ├── ressources.php
│   ├── notifications.php
│   ├── sidebar.php
│   └── db.php              # (alias ou inclusion config)
├── user/                   # Interface apprenant
│   ├── dashboard.php
│   ├── formations.php
│   ├── mes_formations.php
│   ├── formation_detail.php
│   ├── player.js / player_js.php
│   ├── profil.php
│   ├── ressources.php
│   └── sidebar.php
├── assets/
│   ├── css/
│   ├── js/
│   ├── images/
│   └── videos/
├── uploads/                # Fichiers uploadés (non versionné)
├── vendor/                 # Dépendances Composer (non versionné)
├── index.php               # Page d'accueil publique
├── login.php               # Authentification
├── register.php            # Inscription
├── logout.php
├── forgot_password.php
├── verify_reset_code.php
├── reset_password.php
├── formations.php          # Catalogue public
└── .htaccess               # Réécriture d'URL Apache
```

## Conventions de code

- **PHP** : inclure `config/security.php` et `config/db.php` en tête de chaque page.
- **Sessions** : nom de session = `CFTP_SESSID`, durée = 2h.
- **Rôles** : `$_SESSION['role']` vaut `'admin'` ou `'user'`.
- **CSRF** : utiliser les helpers fournis dans `config/security.php` (`csrf_token()`, `csrf_verify()`).
- **Requêtes SQL** : toujours utiliser des requêtes préparées PDO, jamais d'interpolation directe.
- **Redirections admin** : `/daniel/project/admin/`
- **Redirections user** : `/daniel/project/user/`

## Sécurité — points importants

- `config/db.php` est ignoré par git (credentials).
- Les mots de passe sont hashés avec `password_hash()` / `password_verify()`.
- Rate-limiting login anti brute-force géré dans `config/security.php`.
- En-têtes HTTP de sécurité configurés dans `config/security.php`.
- Uploads : vérifier type MIME + extension avant tout traitement.

## Base de données

- Nom BDD locale : `cftplcla_daniel`
- Tables principales : `users`, `formations`, `modules`, `inscriptions`, `ressources`, `notifications`
- Encodage : `utf8mb4`

## Lancer le projet localement

1. Démarrer MAMP (Apache + MySQL).
2. Copier `config/db.example.php` → `config/db.php` et renseigner les credentials.
3. Importer le dump SQL dans phpMyAdmin.
4. Ouvrir `http://localhost/daniel/project/`

## Ce qu'il ne faut PAS faire

- Ne jamais committer `config/db.php`.
- Ne jamais committer le dossier `uploads/`.
- Ne pas utiliser `$_GET`/`$_POST` sans validation/sanitisation.
- Ne pas désactiver les vérifications CSRF pour les formulaires POST.
