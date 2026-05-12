# .claude/ — Documentation des Agents IA

Ce dossier centralise la configuration, les prompts et les workflows pour les agents Claude
integres dans la plateforme **CFTP-L2C**.

---

## Structure

```
.claude/
├── config.json               # Configuration globale (placeholders uniquement)
├── readme.md                 # Ce fichier
│
├── prompts/
│   ├── system.md             # Prompt systeme principal de l'agent
│   ├── developer.md          # Prompt pour l'assistance au developpement
│   └── review.md             # Prompt pour la review de code automatisee
│
├── workflows/
│   ├── backup.yml            # Sauvegarde quotidienne BDD + uploads
│   ├── notifications.json    # Orchestration des notifications
│   └── deploy.yml            # Pipeline de deploiement production
│
└── security/
    ├── guidelines.md         # Guide complet de securite
    └── checklist.md          # Checklist pre-deploiement
```

---

## Demarrage rapide

### 1. Configurer les variables d'environnement

Copier le fichier d'exemple et renseigner vos valeurs :

```bash
cp .env.example .env
```

Variables minimales requises :
```env
APP_ENV=production
APP_BASE_URL=https://votre-domaine.com/project

DB_HOST=localhost
DB_USER=votre_user
DB_PASSWORD=votre_mot_de_passe
DB_NAME=votre_base

MAIL_HOST=smtp.example.com
MAIL_PORT=587
MAIL_USERNAME=no-reply@votre-domaine.com
MAIL_PASSWORD=votre_password_smtp
MAIL_FROM_ADDRESS=no-reply@votre-domaine.com

BACKUP_PATH=/var/backups/cftp-l2c
UPLOADS_PATH=/var/www/project/uploads
LOG_PATH=/var/log/cftp-l2c
LOG_LEVEL=warning
ADMIN_EMAIL=admin@votre-domaine.com
```

### 2. Utiliser l'agent Claude via l'API

```php
<?php
// Exemple d'integration Claude API dans le projet
$config = json_decode(file_get_contents(__DIR__ . '/.claude/config.json'), true);
$prompt = file_get_contents(__DIR__ . '/.claude/prompts/system.md');

$client = new AnthropicClient(getenv('CLAUDE_API_KEY'));
$response = $client->messages()->create([
    'model'      => $config['claude']['model'],
    'max_tokens' => $config['claude']['max_tokens'],
    'system'     => $prompt,
    'messages'   => [['role' => 'user', 'content' => $userMessage]],
]);
```

---

## Orchestration des agents

### Agent principal (system.md)
Gere les interactions quotidiennes avec les apprenants et administrateurs.
- Route les demandes vers le bon contexte (apprenant / admin / developpeur)
- Applique les regles de securite et de confidentialite
- Repond en francais par defaut

### Agent developpeur (developer.md)
Active lors des sessions de developpement ou de debug.
- Connait les conventions du projet (requetes preparees, CSRF, etc.)
- Propose des correctifs avec explications
- Signale automatiquement les failles potentielles

### Agent review (review.md)
Declenche sur chaque commit ou pull request.
- Analyse le code selon la grille de securite du projet
- Genere un rapport structure avec score et priorites
- Bloque le deploy si score < 5/10

---

## Gestion des workflows

### Lancer une sauvegarde manuelle
```bash
php -r "
  require_once 'config/db.php';
  // Executer la logique de backup.yml
  echo 'Sauvegarde lancee...';
"
# Ou via cron (configure automatiquement a 02h00)
```

### Activer les notifications
Les notifications sont gerees par `config/email_service.php`.
Le fichier `workflows/notifications.json` decrit les evenements et templates associes.

Pour ajouter un nouveau type de notification :
1. Ajouter un bloc dans la section `triggers` de `notifications.json`
2. Creer le template HTML correspondant dans `templates/email/`
3. Appeler le service depuis le code PHP : `send_notification('evenement', $data)`

### Deployer en production
```bash
# Verifier d'abord la checklist
cat .claude/security/checklist.md

# Puis declencher le workflow
# (selon votre CI/CD : GitHub Actions, GitLab CI, script manuel)
```

---

## Ajouter un nouveau workflow

1. Creer un fichier `.yml` ou `.json` dans `workflows/`
2. Respecter la structure :
   ```yaml
   name: nom-du-workflow
   description: "..."
   version: "1.0.0"
   enabled: true
   env:
     cle: "${ENV_VAR}"   # Jamais de valeur reelle ici
   steps:
     - id: etape_1
       ...
   ```
3. Documenter le workflow dans ce `readme.md`
4. Ajouter les variables necessaires dans `.env.example`

---

## Ajouter un nouveau prompt

1. Creer un fichier `.md` dans `prompts/`
2. Structurer avec :
   - **Mission** : objectif de l'agent
   - **Regles absolues** : ce qu'il ne doit jamais faire
   - **Comportement** : comment reagir selon le contexte
   - **Format** : structure des reponses attendues
3. Referencer le fichier dans `config.json` sous `agents`

---

## Securite de la configuration

| Fichier | Versionne ? | Contient des secrets ? |
|---------|-------------|------------------------|
| `.claude/config.json` | Oui | Non (placeholders `${...}`) |
| `.claude/prompts/*.md` | Oui | Non |
| `.claude/workflows/*.yml` | Oui | Non (placeholders) |
| `.claude/security/*.md` | Oui | Non |
| `config/db.php` | **Non** | Oui |
| `.env` | **Non** | Oui |

---

## Maintenance

- **Mise a jour des prompts** : modifier directement les fichiers `.md` dans `prompts/`
- **Changement de modele Claude** : mettre a jour `config.json` → `claude.model`
- **Audit de securite** : suivre `security/checklist.md` et archiver dans `security/audit_AAAA-MM-JJ.md`
- **Logs** : consulter `${LOG_PATH}/` pour les erreurs de workflows

---

*Documentation maintenue par l'equipe CFTP-L2C.*
