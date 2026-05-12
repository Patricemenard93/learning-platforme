<?php
require_once 'config/security.php';
require_once 'config/db.php';
require_once 'config/email_service.php';

require_guest();

$erreur = '';
$siteLogo = '/daniel/project/uploads/logo/Logo-L2Cs-autres-q0b375dd1csv1nwrlinbg73anylxsjdokb89hchglc.png';

if ($_SERVER['REQUEST_METHOD'] == 'POST') {
    if (!verify_csrf_or_fail($erreur)) {
        // Erreur CSRF deja renseignee
    } else {
    $nom      = trim($_POST['nom'] ?? '');
    $email    = trim($_POST['email'] ?? '');
    $password = $_POST['password'] ?? '';
    $confirm  = $_POST['confirm'] ?? '';

    if (empty($nom) || empty($email) || empty($password)) {
        $erreur = 'Tous les champs sont obligatoires.';
    } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $erreur = 'Adresse email invalide.';
    } elseif (strlen($password) < 6) {
        $erreur = 'Le mot de passe doit contenir au moins 6 caractères.';
    } elseif ($password !== $confirm) {
        $erreur = 'Les mots de passe ne correspondent pas.';
    } else {
        $stmt = $pdo->prepare("SELECT id FROM users WHERE email = ?");
        $stmt->execute([$email]);
        if ($stmt->fetch()) {
            $erreur = 'Cet email est déjà utilisé.';
        } else {
            $hash = password_hash($password, PASSWORD_DEFAULT);
            $stmt = $pdo->prepare("INSERT INTO users (nom, email, password, role) VALUES (?, ?, ?, 'user')");
            $stmt->execute([$nom, $email, $hash]);
            $html = build_welcome_email_html($nom);
            send_app_email($pdo, $email, 'Bienvenue sur CFTP-L2C', $html, 'register');
            flash_set('auth_success', 'Inscription réussie. Connectez-vous pour accéder à votre espace.');
            header('Location: /daniel/project/login.php');
            exit;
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
    <title>Inscription — CFTP-L2C</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.0/font/bootstrap-icons.css" rel="stylesheet">
    <style>
        * { box-sizing: border-box; margin: 0; padding: 0; }

        body {
            font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif;
            min-height: 100vh;
            display: flex;
            overflow: hidden;
        }

        .left-panel {
            width: 45%;
            background: linear-gradient(135deg, #0f1c2e 0%, #1a2d47 40%, #1e3a5f 70%, #243447 100%);
            position: relative;
            display: flex;
            flex-direction: column;
            justify-content: center;
            align-items: center;
            padding: 60px;
            overflow: hidden;
        }

        .circle {
            position: absolute;
            border-radius: 50%;
            background: rgba(78, 154, 241, 0.07);
            animation: floatCircle 8s ease-in-out infinite;
        }
        .circle-1 { width: 500px; height: 500px; top: -150px; left: -150px; animation-delay: 0s; }
        .circle-2 { width: 300px; height: 300px; bottom: -80px; right: -80px; animation-delay: 2s; background: rgba(78,154,241,0.05); }
        .circle-3 { width: 150px; height: 150px; top: 55%; left: 65%; animation-delay: 3s; background: rgba(39,174,96,0.06); }

        @keyframes floatCircle {
            0%, 100% { transform: translateY(0) scale(1); }
            50%       { transform: translateY(-20px) scale(1.04); }
        }

        .dot-grid {
            position: absolute;
            inset: 0;
            background-image: radial-gradient(rgba(78, 154, 241, 0.15) 1px, transparent 1px);
            background-size: 32px 32px;
            opacity: 0.5;
        }

        .left-content {
            position: relative;
            z-index: 2;
            text-align: center;
            animation: fadeInLeft 0.8s ease both;
        }

        @keyframes fadeInLeft {
            from { opacity: 0; transform: translateX(-30px); }
            to   { opacity: 1; transform: translateX(0); }
        }

        .brand-logo {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            width: 120px;
            height: 120px;
            border-radius: 26px;
            background: #ffffff;
            box-shadow: 0 18px 50px rgba(0, 0, 0, 0.28);
            margin-bottom: 30px;
            padding: 12px;
        }

        .brand-logo img {
            width: 100%;
            height: 100%;
            object-fit: contain;
            display: block;
        }

        .left-content h1 {
            color: #fff;
            font-size: 2.2rem;
            font-weight: 800;
            margin-bottom: 14px;
            line-height: 1.2;
        }
        .left-content h1 span { color: #4e9af1; }

        .left-content p {
            color: rgba(255,255,255,0.5);
            font-size: 0.95rem;
            line-height: 1.7;
            max-width: 320px;
            margin: 0 auto 40px;
        }

        .step-list {
            display: flex;
            flex-direction: column;
            gap: 16px;
            text-align: left;
        }

        .step-item {
            display: flex;
            align-items: center;
            gap: 14px;
            animation: fadeInLeft 0.8s ease both;
        }
        .step-item:nth-child(1) { animation-delay: 0.1s; }
        .step-item:nth-child(2) { animation-delay: 0.2s; }
        .step-item:nth-child(3) { animation-delay: 0.3s; }

        .step-num {
            width: 36px; height: 36px;
            border-radius: 50%;
            background: rgba(78,154,241,0.18);
            color: #4e9af1;
            display: flex; align-items: center; justify-content: center;
            font-weight: 700;
            font-size: 0.9rem;
            flex-shrink: 0;
        }

        .step-text {
            color: rgba(255,255,255,0.7);
            font-size: 0.87rem;
        }

        /* Panneau droit */
        .right-panel {
            width: 55%;
            background: #f8fafc;
            display: flex;
            align-items: center;
            justify-content: center;
            padding: 50px 60px;
        }

        .form-box {
            width: 100%;
            max-width: 440px;
            animation: fadeInRight 0.8s ease both;
        }

        @keyframes fadeInRight {
            from { opacity: 0; transform: translateX(30px); }
            to   { opacity: 1; transform: translateX(0); }
        }

        .form-header { margin-bottom: 32px; }
        .form-header h2 { font-size: 1.65rem; font-weight: 800; color: #1a2332; margin-bottom: 6px; }
        .form-header p  { color: #7f8c8d; font-size: 0.87rem; }

        .input-wrap { position: relative; margin-bottom: 18px; }

        .input-wrap label {
            display: block;
            font-size: 0.8rem;
            font-weight: 600;
            color: #4a5568;
            margin-bottom: 7px;
            text-transform: uppercase;
            letter-spacing: 0.5px;
        }

        .input-wrap .input-icon {
            position: absolute;
            left: 14px;
            bottom: 13px;
            color: #b0bec5;
            font-size: 1rem;
            transition: color 0.2s;
        }

        .input-wrap input {
            width: 100%;
            padding: 13px 14px 13px 42px;
            border: 1.5px solid #e2e8f0;
            border-radius: 10px;
            font-size: 0.88rem;
            color: #1a2332;
            background: #fff;
            outline: none;
            transition: border-color 0.2s, box-shadow 0.2s;
        }

        .input-wrap input:focus {
            border-color: #4e9af1;
            box-shadow: 0 0 0 4px rgba(78, 154, 241, 0.12);
        }

        .toggle-pass {
            position: absolute;
            right: 14px;
            bottom: 13px;
            color: #b0bec5;
            cursor: pointer;
            font-size: 1rem;
            transition: color 0.2s;
        }
        .toggle-pass:hover { color: #4e9af1; }

        .btn-register {
            width: 100%;
            padding: 14px;
            background: linear-gradient(135deg, #27ae60, #1e8449);
            border: none;
            border-radius: 10px;
            color: #fff;
            font-size: 0.95rem;
            font-weight: 600;
            cursor: pointer;
            transition: all 0.3s;
            box-shadow: 0 6px 20px rgba(39, 174, 96, 0.35);
            display: flex;
            align-items: center;
            justify-content: center;
            gap: 8px;
            margin-top: 6px;
        }

        .btn-register:hover {
            transform: translateY(-2px);
            box-shadow: 0 10px 28px rgba(39, 174, 96, 0.45);
        }

        .alert-err {
            background: #fdecea;
            border-left: 4px solid #e74c3c;
            border-radius: 10px;
            padding: 12px 16px;
            color: #c0392b;
            font-size: 0.84rem;
            display: flex;
            align-items: center;
            gap: 10px;
            margin-bottom: 20px;
            animation: shakeX 0.4s ease;
        }

        .alert-ok {
            background: #e8f8f2;
            border-left: 4px solid #27ae60;
            border-radius: 10px;
            padding: 16px;
            color: #1a7a4a;
            font-size: 0.88rem;
            margin-bottom: 20px;
        }

        @keyframes shakeX {
            0%, 100% { transform: translateX(0); }
            20%       { transform: translateX(-6px); }
            40%       { transform: translateX(6px); }
            60%       { transform: translateX(-4px); }
            80%       { transform: translateX(4px); }
        }

        .divider {
            display: flex;
            align-items: center;
            gap: 12px;
            margin: 22px 0;
            color: #b0bec5;
            font-size: 0.78rem;
        }
        .divider::before, .divider::after {
            content: '';
            flex: 1;
            height: 1px;
            background: #e2e8f0;
        }

        .login-link {
            text-align: center;
            font-size: 0.85rem;
            color: #7f8c8d;
        }
        .login-link a {
            color: #4e9af1;
            font-weight: 600;
            text-decoration: none;
        }
        .login-link a:hover { text-decoration: underline; }

        @media (max-width: 900px) {
            .left-panel { display: none; }
            .right-panel { width: 100%; padding: 40px 24px; }
        }
    </style>
</head>
<body>

<!-- Panneau gauche -->
<div class="left-panel">
    <div class="dot-grid"></div>
    <div class="circle circle-1"></div>
    <div class="circle circle-2"></div>
    <div class="circle circle-3"></div>

    <div class="left-content">
        <div class="brand-logo">
            <img src="<?= htmlspecialchars($siteLogo) ?>" alt="Logo CFTP-L2C">
        </div>

        <h1>Rejoignez <span>CFTP-L2C</span></h1>
        <p>Créez votre compte en quelques secondes et accédez à toutes nos formations.</p>

        <div class="step-list">
            <div class="step-item">
                <div class="step-num">1</div>
                <div class="step-text">Remplissez le formulaire d'inscription</div>
            </div>
            <div class="step-item">
                <div class="step-num">2</div>
                <div class="step-text">Connectez-vous avec votre compte</div>
            </div>
            <div class="step-item">
                <div class="step-num">3</div>
                <div class="step-text">Inscrivez-vous aux formations et apprenez</div>
            </div>
        </div>
    </div>
</div>

<!-- Panneau droit -->
<div class="right-panel">
    <div class="form-box">
        <div class="form-header">
            <h2>Créer un compte</h2>
            <p>Remplissez les informations ci-dessous pour vous inscrire</p>
        </div>

        <?php if ($erreur): ?>
        <div class="alert-err">
            <i class="bi bi-exclamation-circle-fill"></i>
            <?= htmlspecialchars($erreur) ?>
        </div>
        <?php endif; ?>

        <form method="POST" novalidate>
            <?= csrf_input() ?>
            <div class="input-wrap">
                <label>Nom complet</label>
                <input type="text" name="nom"
                       placeholder="Prénom et Nom"
                       value="<?= htmlspecialchars($_POST['nom'] ?? '') ?>" required>
                <i class="bi bi-person input-icon"></i>
            </div>

            <div class="input-wrap">
                <label>Adresse email</label>
                <input type="email" name="email"
                       placeholder="votre@email.com"
                       value="<?= htmlspecialchars($_POST['email'] ?? '') ?>" required>
                <i class="bi bi-envelope input-icon"></i>
            </div>

            <div class="input-wrap">
                <label>Mot de passe</label>
                <input type="password" name="password" id="pass1"
                       placeholder="Minimum 6 caractères" required>
                <i class="bi bi-lock input-icon"></i>
                <i class="bi bi-eye toggle-pass" onclick="togglePass('pass1', this)"></i>
            </div>

            <div class="input-wrap">
                <label>Confirmer le mot de passe</label>
                <input type="password" name="confirm" id="pass2"
                       placeholder="Répétez le mot de passe" required>
                <i class="bi bi-lock input-icon"></i>
                <i class="bi bi-eye toggle-pass" onclick="togglePass('pass2', this)"></i>
            </div>

            <button type="submit" class="btn-register">
                <i class="bi bi-person-check-fill"></i>
                Créer mon compte
            </button>
        </form>

        <div class="divider">ou</div>

        <div class="login-link">
            Déjà un compte ?
            <a href="/daniel/project/login.php">Se connecter</a>
        </div>
    </div>
</div>

<script>
function togglePass(id, icon) {
    const input = document.getElementById(id);
    if (input.type === 'password') {
        input.type = 'text';
        icon.classList.replace('bi-eye', 'bi-eye-slash');
    } else {
        input.type = 'password';
        icon.classList.replace('bi-eye-slash', 'bi-eye');
    }
}
</script>
</body>
</html>
