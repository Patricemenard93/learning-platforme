<?php

require_once __DIR__ . '/../vendor/phpmailer/PHPMailer.php';
require_once __DIR__ . '/../vendor/phpmailer/SMTP.php';
require_once __DIR__ . '/../vendor/phpmailer/Exception.php';

use PHPMailer\PHPMailer\PHPMailer;
use PHPMailer\PHPMailer\Exception;

// ═══════════════════════════════════════════════════════════════
//  ENVOI PRINCIPAL
// ═══════════════════════════════════════════════════════════════

function send_app_email(PDO $pdo, string $to, string $subject, string $htmlBody, ?string $context = null): bool
{
    $cfg = require __DIR__ . '/email.php';
    if (!($cfg['enabled'] ?? false)) return false;

    $mail = new PHPMailer(true);
    try {
        $mail->isSMTP();
        $mail->Host       = $cfg['smtp_host'];
        $mail->SMTPAuth   = true;
        $mail->Username   = $cfg['smtp_user'];
        $mail->Password   = $cfg['smtp_pass'];
        $mail->SMTPSecure = $cfg['smtp_secure'];
        $mail->Port       = $cfg['smtp_port'];
        $mail->CharSet    = 'UTF-8';
        $mail->setFrom($cfg['from_email'], $cfg['from_name']);
        $mail->addAddress($to);
        $mail->addReplyTo($cfg['from_email'], $cfg['from_name']);
        $mail->isHTML(true);
        $mail->Subject = ($cfg['subject_prefix'] ?? '') . $subject;
        $mail->Body    = $htmlBody;
        $mail->AltBody = strip_tags($htmlBody);
        $mail->send();

        if ($pdo) {
            $pdo->prepare("INSERT INTO email_notifications (recipient,subject,body,status,context) VALUES(?,?,?,'sent',?)")
                ->execute([$to, $subject, $htmlBody, $context]);
        }
        return true;

    } catch (Exception $e) {
        if ($pdo) {
            $pdo->prepare("INSERT INTO email_notifications (recipient,subject,body,status,error_message,context) VALUES(?,?,?,'failed',?,?)")
                ->execute([$to, $subject, $htmlBody, $mail->ErrorInfo, $context]);
        }
        return false;
    }
}

// ═══════════════════════════════════════════════════════════════
//  BASE TEMPLATE PREMIUM
// ═══════════════════════════════════════════════════════════════

function _email_wrap(string $title, string $body): string {
    $year = date('Y');
    return <<<HTML
<!DOCTYPE html>
<html lang="fr">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width,initial-scale=1">
<title>{$title}</title>
</head>
<body style="margin:0;padding:0;background-color:#eef2f7;font-family:'Segoe UI',Arial,sans-serif;">
<table width="100%" cellpadding="0" cellspacing="0" style="background:#eef2f7;padding:48px 0;">
  <tr><td align="center">
    <table width="600" cellpadding="0" cellspacing="0" style="max-width:600px;width:100%;">

      <!-- HEADER PREMIUM -->
      <tr>
        <td style="background:linear-gradient(145deg,#0b1629 0%,#132240 50%,#0f2a4a 100%);border-radius:20px 20px 0 0;padding:40px 48px 36px;text-align:center;">
          <div style="display:inline-block;background:#ffffff;border-radius:16px;padding:10px 22px;margin-bottom:20px;box-shadow:0 8px 30px rgba(0,0,0,0.25);">
            <span style="font-size:20px;font-weight:900;letter-spacing:-0.5px;color:#0f2a4a;">
              <span style="color:#3b82f6;">CFTP</span>-L2C
            </span>
          </div>
          <div style="width:48px;height:2px;background:linear-gradient(90deg,#3b82f6,#60a5fa);margin:0 auto;border-radius:2px;"></div>
          <p style="margin:14px 0 0;font-size:11px;color:rgba(255,255,255,0.35);letter-spacing:2px;text-transform:uppercase;">Centre de Formation Professionnel</p>
        </td>
      </tr>

      <!-- BODY -->
      <tr>
        <td style="background:#ffffff;padding:44px 48px 36px;border-left:1px solid #dde4ed;border-right:1px solid #dde4ed;">
          {$body}
        </td>
      </tr>

      <!-- FOOTER -->
      <tr>
        <td style="background:#f8fafc;border:1px solid #dde4ed;border-top:2px solid #e2e8f0;border-radius:0 0 20px 20px;padding:28px 48px;text-align:center;">
          <p style="margin:0 0 6px;font-size:12px;color:#94a3b8;">Cet email a été envoyé automatiquement — merci de ne pas y répondre.</p>
          <p style="margin:0;font-size:11px;color:#cbd5e1;">&copy; {$year} CFTP-L2C &nbsp;·&nbsp; Tous droits réservés</p>
        </td>
      </tr>

    </table>
  </td></tr>
</table>
</body>
</html>
HTML;
}

// ═══════════════════════════════════════════════════════════════
//  EMAIL 1 — BIENVENUE (après inscription)
// ═══════════════════════════════════════════════════════════════

function build_welcome_email_html(string $nom): string
{
    $nom = htmlspecialchars($nom);
    $body = <<<HTML
      <!-- Icône + Titre -->
      <div style="text-align:center;margin-bottom:32px;">
        <div style="display:inline-flex;align-items:center;justify-content:center;width:72px;height:72px;background:linear-gradient(135deg,#dbeafe,#bfdbfe);border-radius:20px;font-size:32px;margin-bottom:20px;">🎉</div>
        <h1 style="margin:0 0 8px;font-size:28px;font-weight:800;color:#0f172a;">Bienvenue, {$nom} !</h1>
        <p style="margin:0;font-size:15px;color:#64748b;">Votre compte CFTP-L2C est maintenant actif</p>
      </div>

      <!-- Message principal -->
      <p style="margin:0 0 28px;font-size:15px;color:#334155;line-height:1.8;">
        Félicitations ! Vous faites désormais partie de la communauté <strong>CFTP-L2C</strong>.
        Vous pouvez dès maintenant accéder à toutes nos formations et développer vos compétences professionnelles.
      </p>

      <!-- Cards fonctionnalités -->
      <table width="100%" cellpadding="0" cellspacing="0" style="margin-bottom:36px;">
        <tr>
          <td style="padding:4px;">
            <table width="100%" cellpadding="0" cellspacing="0" style="background:#f8fafc;border:1px solid #e2e8f0;border-radius:14px;">
              <tr>
                <td style="padding:20px 24px;border-bottom:1px solid #e2e8f0;">
                  <span style="font-size:20px;">📚</span>
                  <strong style="display:block;font-size:14px;color:#1e293b;margin-top:6px;">Formations illimitées</strong>
                  <span style="font-size:13px;color:#64748b;">Accédez à +50 formations dans tous les domaines</span>
                </td>
              </tr>
              <tr>
                <td style="padding:20px 24px;border-bottom:1px solid #e2e8f0;">
                  <span style="font-size:20px;">📊</span>
                  <strong style="display:block;font-size:14px;color:#1e293b;margin-top:6px;">Suivi de progression</strong>
                  <span style="font-size:13px;color:#64748b;">Tableau de bord personnalisé pour suivre votre avancement</span>
                </td>
              </tr>
              <tr>
                <td style="padding:20px 24px;">
                  <span style="font-size:20px;">📄</span>
                  <strong style="display:block;font-size:14px;color:#1e293b;margin-top:6px;">Ressources pédagogiques</strong>
                  <span style="font-size:13px;color:#64748b;">Téléchargez vos cours, PDF et documents de travail</span>
                </td>
              </tr>
            </table>
          </td>
        </tr>
      </table>

      <!-- Bouton CTA -->
      <table width="100%" cellpadding="0" cellspacing="0" style="margin-bottom:24px;">
        <tr>
          <td align="center">
            <a href="https://cftpl2clab.com/daniel/project/login.php"
               style="display:inline-block;background:linear-gradient(135deg,#3b82f6,#1d4ed8);color:#ffffff;text-decoration:none;font-size:15px;font-weight:700;padding:16px 48px;border-radius:12px;box-shadow:0 8px 24px rgba(59,130,246,0.4);letter-spacing:0.3px;">
              Accéder à ma plateforme &nbsp;→
            </a>
          </td>
        </tr>
      </table>

      <p style="margin:0;font-size:13px;color:#94a3b8;text-align:center;">
        Si vous n'avez pas créé ce compte, vous pouvez ignorer cet email.
      </p>
HTML;

    return _email_wrap('Bienvenue sur CFTP-L2C', $body);
}

// ═══════════════════════════════════════════════════════════════
//  EMAIL 2 — CODE DE RÉINITIALISATION (6 chiffres)
// ═══════════════════════════════════════════════════════════════

function build_reset_email_html(string $nom, string $code): string
{
    $nom    = htmlspecialchars($nom);
    $digits = str_split($code);
    $codeHtml = '';
    foreach ($digits as $i => $d) {
        $margin = ($i === 2) ? 'margin-right:12px;' : '';
        $codeHtml .= "<td style='padding:0 4px;{$margin}'>"
                   . "<div style='width:52px;height:64px;background:#f1f5f9;border:2px solid #cbd5e1;border-radius:12px;display:inline-flex;align-items:center;justify-content:center;font-size:32px;font-weight:900;color:#0f172a;font-family:monospace;text-align:center;line-height:64px;'>{$d}</div>"
                   . "</td>";
    }

    $body = <<<HTML
      <!-- Icône + Titre -->
      <div style="text-align:center;margin-bottom:32px;">
        <div style="display:inline-flex;align-items:center;justify-content:center;width:72px;height:72px;background:linear-gradient(135deg,#fef3c7,#fde68a);border-radius:20px;font-size:32px;margin-bottom:20px;">🔐</div>
        <h1 style="margin:0 0 8px;font-size:28px;font-weight:800;color:#0f172a;">Réinitialisation du mot de passe</h1>
        <p style="margin:0;font-size:15px;color:#64748b;">Bonjour {$nom}, voici votre code de vérification</p>
      </div>

      <!-- Alerte expiration -->
      <table width="100%" cellpadding="0" cellspacing="0" style="margin-bottom:28px;">
        <tr>
          <td style="background:#fffbeb;border:1px solid #fde68a;border-left:4px solid #f59e0b;border-radius:0 10px 10px 0;padding:14px 18px;">
            <span style="font-size:13px;color:#92400e;">⏱️ <strong>Ce code expire dans 15 minutes.</strong> Ne le partagez avec personne.</span>
          </td>
        </tr>
      </table>

      <!-- Code OTP affiché -->
      <table width="100%" cellpadding="0" cellspacing="0" style="margin-bottom:32px;">
        <tr>
          <td align="center">
            <p style="margin:0 0 16px;font-size:13px;font-weight:600;color:#64748b;text-transform:uppercase;letter-spacing:1px;">Votre code de vérification</p>
            <table cellpadding="0" cellspacing="0">
              <tr>{$codeHtml}</tr>
            </table>
          </td>
        </tr>
      </table>

      <!-- Instructions -->
      <table width="100%" cellpadding="0" cellspacing="0" style="background:#f8fafc;border:1px solid #e2e8f0;border-radius:14px;margin-bottom:32px;">
        <tr>
          <td style="padding:20px 24px;">
            <p style="margin:0 0 12px;font-size:13px;font-weight:700;color:#475569;text-transform:uppercase;letter-spacing:0.5px;">Comment procéder</p>
            <table width="100%" cellpadding="0" cellspacing="0">
              <tr><td style="padding:6px 0;font-size:14px;color:#334155;">① Retournez sur la page de réinitialisation</td></tr>
              <tr><td style="padding:6px 0;font-size:14px;color:#334155;">② Saisissez le code à 6 chiffres ci-dessus</td></tr>
              <tr><td style="padding:6px 0;font-size:14px;color:#334155;">③ Choisissez votre nouveau mot de passe</td></tr>
            </table>
          </td>
        </tr>
      </table>

      <!-- Bouton CTA -->
      <table width="100%" cellpadding="0" cellspacing="0" style="margin-bottom:24px;">
        <tr>
          <td align="center">
            <a href="https://cftpl2clab.com/daniel/project/verify_reset_code.php"
               style="display:inline-block;background:linear-gradient(135deg,#3b82f6,#1d4ed8);color:#ffffff;text-decoration:none;font-size:15px;font-weight:700;padding:16px 48px;border-radius:12px;box-shadow:0 8px 24px rgba(59,130,246,0.4);">
              Entrer mon code &nbsp;→
            </a>
          </td>
        </tr>
      </table>

      <!-- Alerte sécurité -->
      <table width="100%" cellpadding="0" cellspacing="0">
        <tr>
          <td style="background:#fef2f2;border:1px solid #fecaca;border-left:4px solid #ef4444;border-radius:0 10px 10px 0;padding:14px 18px;">
            <span style="font-size:13px;color:#991b1b;">🔒 Vous n'êtes pas à l'origine de cette demande ? <strong>Ignorez cet email</strong> — votre compte reste protégé.</span>
          </td>
        </tr>
      </table>
HTML;

    return _email_wrap('Code de réinitialisation — CFTP-L2C', $body);
}

// ═══════════════════════════════════════════════════════════════
//  EMAIL 3 — MOT DE PASSE MODIFIÉ (confirmation)
// ═══════════════════════════════════════════════════════════════

function build_password_changed_email_html(string $nom): string
{
    $nom  = htmlspecialchars($nom);
    $date = date('d/m/Y à H:i');

    $body = <<<HTML
      <!-- Icône + Titre -->
      <div style="text-align:center;margin-bottom:32px;">
        <div style="display:inline-flex;align-items:center;justify-content:center;width:72px;height:72px;background:linear-gradient(135deg,#dcfce7,#bbf7d0);border-radius:20px;font-size:32px;margin-bottom:20px;">✅</div>
        <h1 style="margin:0 0 8px;font-size:28px;font-weight:800;color:#0f172a;">Mot de passe mis à jour</h1>
        <p style="margin:0;font-size:15px;color:#64748b;">Bonjour {$nom}, votre sécurité a été renforcée</p>
      </div>

      <!-- Confirmation -->
      <table width="100%" cellpadding="0" cellspacing="0" style="margin-bottom:28px;">
        <tr>
          <td style="background:#f0fdf4;border:1px solid #bbf7d0;border-radius:14px;padding:24px;text-align:center;">
            <div style="font-size:14px;color:#166534;font-weight:600;margin-bottom:6px;">Modification effectuée avec succès</div>
            <div style="font-size:13px;color:#16a34a;">{$date}</div>
          </td>
        </tr>
      </table>

      <p style="margin:0 0 28px;font-size:15px;color:#334155;line-height:1.8;">
        Votre mot de passe a été modifié avec succès. Vous pouvez maintenant vous connecter
        à votre espace avec vos nouvelles informations.
      </p>

      <!-- Bouton connexion -->
      <table width="100%" cellpadding="0" cellspacing="0" style="margin-bottom:28px;">
        <tr>
          <td align="center">
            <a href="https://cftpl2clab.com/daniel/project/login.php"
               style="display:inline-block;background:linear-gradient(135deg,#3b82f6,#1d4ed8);color:#ffffff;text-decoration:none;font-size:15px;font-weight:700;padding:16px 48px;border-radius:12px;box-shadow:0 8px 24px rgba(59,130,246,0.4);">
              Se connecter &nbsp;→
            </a>
          </td>
        </tr>
      </table>

      <!-- Alerte sécurité -->
      <table width="100%" cellpadding="0" cellspacing="0">
        <tr>
          <td style="background:#fef2f2;border:1px solid #fecaca;border-left:4px solid #ef4444;border-radius:0 10px 10px 0;padding:14px 18px;">
            <span style="font-size:13px;color:#991b1b;">🚨 Ce n'est <strong>pas vous</strong> ? Contactez immédiatement un administrateur :
              <a href="mailto:admin@cftpl2clab.com" style="color:#dc2626;font-weight:600;">admin@cftpl2clab.com</a>
            </span>
          </td>
        </tr>
      </table>
HTML;

    return _email_wrap('Mot de passe modifié — CFTP-L2C', $body);
}

// ═══════════════════════════════════════════════════════════════
//  EMAIL 4 — INSCRIPTION À UNE FORMATION
// ═══════════════════════════════════════════════════════════════

function build_inscription_email_html(string $nom, string $titreFormation, string $categorie, string $niveau): string
{
    $nom            = htmlspecialchars($nom);
    $titreFormation = htmlspecialchars($titreFormation);
    $categorie      = htmlspecialchars($categorie);
    $niveau         = htmlspecialchars($niveau);
    $date           = date('d/m/Y à H:i');

    $body = <<<HTML
      <!-- Icône + Titre -->
      <div style="text-align:center;margin-bottom:32px;">
        <div style="display:inline-flex;align-items:center;justify-content:center;width:72px;height:72px;background:linear-gradient(135deg,#ede9fe,#ddd6fe);border-radius:20px;font-size:32px;margin-bottom:20px;">🎓</div>
        <h1 style="margin:0 0 8px;font-size:28px;font-weight:800;color:#0f172a;">Inscription confirmée !</h1>
        <p style="margin:0;font-size:15px;color:#64748b;">Bonjour {$nom}, vous êtes inscrit à une nouvelle formation</p>
      </div>

      <p style="margin:0 0 24px;font-size:15px;color:#334155;line-height:1.8;">
        Votre inscription a bien été enregistrée. Retrouvez votre formation dans votre espace personnel
        et commencez à apprendre dès maintenant.
      </p>

      <!-- Détails formation -->
      <table width="100%" cellpadding="0" cellspacing="0" style="background:#f8fafc;border:1px solid #e2e8f0;border-radius:14px;margin-bottom:32px;">
        <tr>
          <td style="padding:24px 28px;">
            <p style="margin:0 0 18px;font-size:12px;font-weight:700;color:#64748b;text-transform:uppercase;letter-spacing:1px;">Détails de votre inscription</p>
            <table width="100%" cellpadding="0" cellspacing="0">
              <tr>
                <td style="padding:12px 0;border-bottom:1px solid #e2e8f0;">
                  <span style="font-size:12px;color:#94a3b8;text-transform:uppercase;letter-spacing:0.5px;">Formation</span>
                  <div style="font-size:16px;font-weight:700;color:#0f172a;margin-top:4px;">{$titreFormation}</div>
                </td>
              </tr>
              <tr>
                <td style="padding:12px 0;border-bottom:1px solid #e2e8f0;">
                  <span style="font-size:12px;color:#94a3b8;text-transform:uppercase;letter-spacing:0.5px;">Catégorie</span>
                  <div style="font-size:14px;font-weight:600;color:#334155;margin-top:4px;">{$categorie}</div>
                </td>
              </tr>
              <tr>
                <td style="padding:12px 0;border-bottom:1px solid #e2e8f0;">
                  <span style="font-size:12px;color:#94a3b8;text-transform:uppercase;letter-spacing:0.5px;">Niveau</span>
                  <div style="font-size:14px;font-weight:600;color:#334155;margin-top:4px;">{$niveau}</div>
                </td>
              </tr>
              <tr>
                <td style="padding:12px 0;">
                  <span style="font-size:12px;color:#94a3b8;text-transform:uppercase;letter-spacing:0.5px;">Date d'inscription</span>
                  <div style="font-size:14px;font-weight:600;color:#334155;margin-top:4px;">{$date}</div>
                </td>
              </tr>
            </table>
          </td>
        </tr>
      </table>

      <!-- Bouton CTA -->
      <table width="100%" cellpadding="0" cellspacing="0" style="margin-bottom:20px;">
        <tr>
          <td align="center">
            <a href="https://cftpl2clab.com/daniel/project/user/mes_formations.php"
               style="display:inline-block;background:linear-gradient(135deg,#3b82f6,#1d4ed8);color:#ffffff;text-decoration:none;font-size:15px;font-weight:700;padding:16px 48px;border-radius:12px;box-shadow:0 8px 24px rgba(59,130,246,0.4);">
              Voir mes formations &nbsp;→
            </a>
          </td>
        </tr>
      </table>
HTML;

    return _email_wrap('Inscription confirmée — ' . $titreFormation, $body);
}
