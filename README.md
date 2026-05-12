# CFTP-L2C — Plateforme e-learning

Plateforme de formation en ligne professionnelle permettant la gestion complète de formations, modules vidéo, ressources pédagogiques et apprenants.

---

## Fonctionnalites

### Espace apprenant
- Inscription et connexion securisees
- Catalogue de formations par domaine/categorie
- Inscription aux formations
- Lecteur video integre (modules)
- Telechargement de ressources pedagogiques
- Tableau de bord personnel
- Profil utilisateur modifiable
- Reinitialisation de mot de passe par e-mail

### Espace administrateur
- Gestion des formations (CRUD)
- Gestion des modules video par formation
- Gestion des apprenants et des roles
- Gestion des inscriptions
- Gestion des ressources (fichiers)
- Systeme de notifications
- Tableau de bord avec statistiques (nb formations, apprenants, inscriptions)

---

## Stack technique

| Couche | Technologie |
|--------|-------------|
| Backend | PHP 8+ (sans framework) |
| Base de donnees | MySQL 5.7+ via PDO |
| Frontend | Bootstrap 5.3, Bootstrap Icons, Google Fonts |
| Serveur | Apache (MAMP / XAMPP / Linux) |
| Mails | PHPMailer |

---

## Structure du projet

```
project/
├── config/
│   ├── db.example.php      # Template de connexion BDD (a copier en db.php)
│   ├── security.php        # Sessions, CSRF, rate-limiting, roles
│   ├── email_service.php   # Service d'envoi d'e-mails (PHPMailer)
│   └── domaines.php        # Metadonnees des domaines de formation
├── admin/                  # Interface administrateur
├── user/                   # Interface apprenant
├── assets/                 # CSS, JS, images
├── index.php               # Page d'accueil publique
├── login.php               # Connexion
├── register.php            # Inscription
├── forgot_password.php     # Demande de reinitialisation
├── verify_reset_code.php   # Verification du code
├── reset_password.php      # Nouveau mot de passe
├── formations.php          # Catalogue public
└── .htaccess               # Configuration Apache
```

---

## Installation locale

### Prerequis
- MAMP, XAMPP ou tout serveur Apache + PHP 8+ + MySQL
- PHP extensions : `pdo_mysql`, `mbstring`, `fileinfo`

### Etapes

1. **Cloner le depot**
   ```bash
   git clone https://github.com/Patricemenard93/learning-platforme.git
   cd learning-platforme
   ```

2. **Configurer la base de donnees**
   ```bash
   cp config/db.example.php config/db.php
   ```
   Editer `config/db.php` avec vos credentials MySQL.

3. **Importer le schema SQL**
   Importer le fichier SQL fourni dans phpMyAdmin ou via CLI :
   ```bash
   mysql -u root -p nom_de_votre_base < schema.sql
   ```

4. **Configurer Apache**
   Pointer le virtual host vers le dossier du projet.
   S'assurer que `mod_rewrite` est active.

5. **Ouvrir dans le navigateur**
   ```
   http://localhost/daniel/project/
   ```

---

## Variables de configuration

Copier `config/db.example.php` en `config/db.php` et renseigner :

```php
define('DB_HOST', 'localhost');
define('DB_USER', 'votre_utilisateur');
define('DB_PASS', 'votre_mot_de_passe');
define('DB_NAME', 'nom_de_votre_base');
```

---

## Securite

- Mots de passe hasches avec `password_hash()` (bcrypt)
- Protection CSRF sur tous les formulaires POST
- Rate-limiting anti brute-force sur le login
- Sessions securisees (`httponly`, `samesite=Strict`)
- En-tetes HTTP de securite (`X-Frame-Options`, `X-Content-Type-Options`, etc.)
- Requetes SQL preparees (PDO) — aucune interpolation directe

---

## Roles utilisateurs

| Role | Acces |
|------|-------|
| `user` | Espace apprenant (`/user/`) |
| `admin` | Interface administration (`/admin/`) |

---

## Licence

Projet educatif — tous droits reserves.
