<?php
require_once 'config/security.php';
require_once 'config/db.php';

require_guest();

$erreur = '';
$email  = trim($_GET['email'] ?? $_POST['email'] ?? '');

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verify_csrf_or_fail($erreur)) {
        // CSRF invalide
    } else {
        $code  = trim(implode('', $_POST['digit'] ?? []));
        $email = trim($_POST['email'] ?? '');

        if (strlen($code) !== 6 || !ctype_digit($code)) {
            $erreur = 'Veuillez entrer un code valide à 6 chiffres.';
        } elseif (empty($email)) {
            $erreur = 'Email manquant. Recommencez la procédure.';
        } else {
            try {
                $codeHash = hash('sha256', $code);
                $stmt = $pdo->prepare("
                    SELECT pr.id, pr.user_id, u.nom
                    FROM password_resets pr
                    JOIN users u ON u.id = pr.user_id
                    WHERE pr.email = ?
                      AND pr.token_hash = ?
                      AND pr.used_at IS NULL
                      AND pr.expires_at >= NOW()
                    ORDER BY pr.id DESC
                    LIMIT 1
                ");
                $stmt->execute([$email, $codeHash]);
                $row = $stmt->fetch();

                if (!$row) {
                    $erreur = 'Code incorrect ou expiré. Vérifiez votre email ou refaites une demande.';
                } else {
                    // Code valide — stocker en session pour reset_password
                    $_SESSION['reset_verified_user_id'] = $row['user_id'];
                    $_SESSION['reset_verified_email']   = $email;
                    $_SESSION['reset_verified_row_id']  = $row['id'];
                    header('Location: /daniel/project/reset_password.php');
                    exit;
                }
            } catch (Throwable $e) {
                $erreur = 'Une erreur est survenue. Veuillez réessayer.';
            }
        }
    }
}
?>
<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Vérification du code — CFTP-L2C</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.0/font/bootstrap-icons.css" rel="stylesheet">
    <style>
        * { box-sizing: border-box; margin: 0; padding: 0; }
        body { font-family: 'Segoe UI', sans-serif; min-height: 100vh; background: #f0f4f8; display: flex; align-items: center; justify-content: center; padding: 24px; }
        .card-wrap { background: #fff; border-radius: 20px; box-shadow: 0 20px 60px rgba(0,0,0,0.10); padding: 48px 44px; max-width: 480px; width: 100%; }
        .icon-box { width: 64px; height: 64px; background: linear-gradient(135deg,#dbeafe,#bfdbfe); border-radius: 16px; display: flex; align-items: center; justify-content: center; font-size: 28px; margin: 0 auto 24px; }
        h2 { font-size: 1.7rem; font-weight: 800; color: #0f172a; text-align: center; margin-bottom: 8px; }
        .subtitle { color: #64748b; font-size: 0.9rem; text-align: center; margin-bottom: 8px; }
        .email-badge { background: #eff6ff; color: #1d4ed8; font-size: 0.82rem; font-weight: 600; padding: 4px 12px; border-radius: 20px; display: inline-block; margin-bottom: 32px; }
        /* OTP inputs */
        .otp-wrap { display: flex; justify-content: center; gap: 10px; margin-bottom: 28px; }
        .otp-wrap input {
            width: 52px; height: 64px;
            border: 2px solid #e2e8f0;
            border-radius: 12px;
            font-size: 28px; font-weight: 900; font-family: monospace;
            text-align: center; color: #0f172a;
            outline: none;
            transition: border-color .2s, box-shadow .2s;
        }
        .otp-wrap input:focus { border-color: #3b82f6; box-shadow: 0 0 0 4px rgba(59,130,246,.15); }
        .otp-wrap input.filled { background: #eff6ff; border-color: #3b82f6; }
        .otp-sep { width: 16px; height: 2px; background: #cbd5e1; align-self: center; flex-shrink: 0; border-radius: 2px; }
        .btn-verify { width: 100%; padding: 14px; background: linear-gradient(135deg,#3b82f6,#1d4ed8); border: none; border-radius: 10px; color: #fff; font-size: 0.95rem; font-weight: 700; cursor: pointer; box-shadow: 0 6px 20px rgba(59,130,246,.35); transition: all .3s; }
        .btn-verify:hover { transform: translateY(-2px); }
        .btn-verify:disabled { opacity: .5; cursor: not-allowed; transform: none; }
        .alert-err { background: #fef2f2; border-left: 4px solid #ef4444; border-radius: 10px; padding: 12px 16px; color: #991b1b; font-size: 0.85rem; margin-bottom: 20px; display: flex; align-items: center; gap: 8px; }
        .timer { text-align: center; font-size: 0.85rem; color: #64748b; margin-bottom: 20px; }
        .timer span { color: #f59e0b; font-weight: 700; }
        .links { display: flex; justify-content: space-between; margin-top: 24px; font-size: 0.82rem; }
        .links a { color: #3b82f6; font-weight: 600; text-decoration: none; }
    </style>
</head>
<body>
<div class="card-wrap">
    <div class="icon-box">🔢</div>
    <h2>Entrez votre code</h2>
    <p class="subtitle">Un code à 6 chiffres a été envoyé à</p>
    <div style="text-align:center;margin-bottom:32px;">
        <span class="email-badge"><?= htmlspecialchars($email ?: 'votre email') ?></span>
    </div>

    <?php if ($erreur): ?>
    <div class="alert-err"><i class="bi bi-exclamation-circle-fill"></i><?= htmlspecialchars($erreur) ?></div>
    <?php endif; ?>

    <form method="POST" id="codeForm">
        <?= csrf_input() ?>
        <input type="hidden" name="email" value="<?= htmlspecialchars($email) ?>">

        <div class="otp-wrap">
            <input type="text" name="digit[]" maxlength="1" inputmode="numeric" pattern="[0-9]" class="otp-input" autocomplete="off">
            <input type="text" name="digit[]" maxlength="1" inputmode="numeric" pattern="[0-9]" class="otp-input" autocomplete="off">
            <input type="text" name="digit[]" maxlength="1" inputmode="numeric" pattern="[0-9]" class="otp-input" autocomplete="off">
            <div class="otp-sep"></div>
            <input type="text" name="digit[]" maxlength="1" inputmode="numeric" pattern="[0-9]" class="otp-input" autocomplete="off">
            <input type="text" name="digit[]" maxlength="1" inputmode="numeric" pattern="[0-9]" class="otp-input" autocomplete="off">
            <input type="text" name="digit[]" maxlength="1" inputmode="numeric" pattern="[0-9]" class="otp-input" autocomplete="off">
        </div>

        <div class="timer">Code valide pendant <span id="countdown">15:00</span></div>

        <button type="submit" class="btn-verify" id="submitBtn" disabled>
            <i class="bi bi-shield-check me-2"></i>Vérifier le code
        </button>
    </form>

    <div class="links">
        <a href="/daniel/project/forgot_password.php"><i class="bi bi-arrow-clockwise me-1"></i>Nouveau code</a>
        <a href="/daniel/project/login.php"><i class="bi bi-arrow-left me-1"></i>Retour connexion</a>
    </div>
</div>

<script>
// OTP auto-focus
const inputs = document.querySelectorAll('.otp-input');
const btn    = document.getElementById('submitBtn');

inputs.forEach((inp, i) => {
    inp.addEventListener('input', e => {
        inp.value = inp.value.replace(/[^0-9]/g, '').slice(-1);
        inp.classList.toggle('filled', inp.value !== '');
        if (inp.value && i < inputs.length - 1) inputs[i + 1].focus();
        checkComplete();
    });
    inp.addEventListener('keydown', e => {
        if (e.key === 'Backspace' && !inp.value && i > 0) inputs[i - 1].focus();
    });
    inp.addEventListener('paste', e => {
        e.preventDefault();
        const text = (e.clipboardData || window.clipboardData).getData('text').replace(/\D/g,'').slice(0,6);
        [...text].forEach((c, j) => { if (inputs[j]) { inputs[j].value = c; inputs[j].classList.add('filled'); } });
        if (inputs[text.length - 1]) inputs[Math.min(text.length, 5)].focus();
        checkComplete();
    });
});

function checkComplete() {
    const done = [...inputs].every(i => i.value !== '');
    btn.disabled = !done;
}

// Countdown 15 min
let secs = 900;
const el = document.getElementById('countdown');
const t  = setInterval(() => {
    secs--;
    if (secs <= 0) { clearInterval(t); el.textContent = 'Expiré'; el.style.color = '#ef4444'; btn.disabled = true; return; }
    const m = String(Math.floor(secs / 60)).padStart(2,'0');
    const s = String(secs % 60).padStart(2,'0');
    el.textContent = m + ':' + s;
    if (secs <= 60) el.style.color = '#ef4444';
}, 1000);
</script>
</body>
</html>
