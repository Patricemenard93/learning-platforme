# Checklist de Securite — CFTP-L2C

Utiliser cette liste avant chaque deploiement, mise a jour majeure, ou audit interne.

---

## PHASE 1 — Code source

| # | Verification | Statut |
|---|--------------|--------|
| 1 | Aucun credential hardcode dans le code (grep `password`, `secret`, `api_key`) | [ ] |
| 2 | Toutes les requetes SQL utilisent PDO prepare | [ ] |
| 3 | Tous les formulaires POST ont un token CSRF | [ ] |
| 4 | Tous les inputs sont valides et sanitises | [ ] |
| 5 | `password_hash()` bcrypt utilise (pas MD5/SHA1) | [ ] |
| 6 | `session_regenerate_id(true)` apres login | [ ] |
| 7 | Verification du role avant chaque action sensible | [ ] |
| 8 | Pas de `eval()`, `exec()`, `system()` non securises | [ ] |
| 9 | Uploads : MIME verifie + nom randomise + extension whitelist | [ ] |
| 10 | Pas de `var_dump` / `print_r` en production | [ ] |

---

## PHASE 2 — Configuration serveur

| # | Verification | Statut |
|---|--------------|--------|
| 11 | `display_errors = Off` en production | [ ] |
| 12 | `log_errors = On` avec chemin de log defini | [ ] |
| 13 | PHP a jour (version >= 8.1) | [ ] |
| 14 | MySQL a jour (version >= 5.7 ou MariaDB >= 10.5) | [ ] |
| 15 | HTTPS force (redirection HTTP → HTTPS) | [ ] |
| 16 | Certificat SSL valide et non expire | [ ] |
| 17 | `.htaccess` : execution PHP desactivee dans `uploads/` | [ ] |
| 18 | Permissions : fichiers 644, repertoires 755 | [ ] |
| 19 | `config/db.php` hors depot Git | [ ] |
| 20 | `.env` hors depot Git | [ ] |

---

## PHASE 3 — En-tetes HTTP

Verifier via [securityheaders.com](https://securityheaders.com) ou `curl -I https://votresite.com` :

| # | En-tete | Statut |
|---|---------|--------|
| 21 | `X-Frame-Options: DENY` | [ ] |
| 22 | `X-Content-Type-Options: nosniff` | [ ] |
| 23 | `Content-Security-Policy` definie | [ ] |
| 24 | `Referrer-Policy: strict-origin-when-cross-origin` | [ ] |
| 25 | `Strict-Transport-Security` (HTTPS uniquement) | [ ] |

---

## PHASE 4 — Authentification et acces

| # | Verification | Statut |
|---|--------------|--------|
| 26 | Rate-limiting login actif (max 5 tentatives / 15 min) | [ ] |
| 27 | Compte admin par defaut desactive ou mot de passe change | [ ] |
| 28 | Reinitialisation password : expiration code < 15 min | [ ] |
| 29 | Deconnexion : session detruite cote serveur | [ ] |
| 30 | URL admin inaccessible sans session admin valide | [ ] |

---

## PHASE 5 — Sauvegardes et monitoring

| # | Verification | Statut |
|---|--------------|--------|
| 31 | Sauvegarde automatique configuree (`workflows/backup.yml`) | [ ] |
| 32 | Sauvegarde testee et restaurable | [ ] |
| 33 | Logs d'erreur accessibles et surveilles | [ ] |
| 34 | Alerte e-mail en cas d'erreur critique | [ ] |
| 35 | Plan de reprise apres incident documente | [ ] |

---

## Commandes de verification rapide

```bash
# Chercher des mots de passe hardcodes
grep -r --include="*.php" -i "password\s*=\s*['\"][^$]" .

# Chercher des requetes SQL non preparees
grep -r --include="*.php" -n 'query\s*(\s*".*\$' .

# Verifier les permissions
find . -name "*.php" ! -perm 644 -type f

# Verifier que db.php n'est pas versionne
git ls-files config/db.php && echo "DANGER: db.php est versionne!" || echo "OK"
```

---

## Responsable securite

| Champ | Valeur |
|-------|--------|
| Derniere audit | ____________ |
| Prochain audit | ____________ |
| Responsable | ____________ |
| Rapport complet | `security/audit_AAAA-MM-JJ.md` |
