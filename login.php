<?php
require_once 'config/security.php';
require_once 'config/db.php';

require_guest();

$erreur = '';
$success = flash_get('auth_success');
$siteLogo = '/daniel/project/uploads/logo/Logo-L2Cs-autres-q0b375dd1csv1nwrlinbg73anylxsjdokb89hchglc.png';

if ($_SERVER['REQUEST_METHOD'] == 'POST') {
    if (!verify_csrf_or_fail($erreur)) {
        // Erreur CSRF deja renseignee
    } else {
    $email    = trim($_POST['email'] ?? '');
    $password = $_POST['password'] ?? '';

    if (empty($email) || empty($password)) {
        $erreur = 'Veuillez remplir tous les champs.';
    } else {
        $stmt = $pdo->prepare("SELECT * FROM users WHERE email = ?");
        $stmt->execute([$email]);
        $user = $stmt->fetch();

        if ($user && password_verify($password, $user['password'])) {
            // Vérification compte suspendu
            $hasStatut = $pdo->query("SHOW COLUMNS FROM users LIKE 'statut'")->fetch();
            if ($hasStatut && isset($user['statut']) && $user['statut'] === 'suspendu') {
                $erreur = 'Votre compte a été suspendu. Contactez l\'administrateur : admin@cftpl2clab.com';
            } else {
                session_regenerate_id(true);
                $_SESSION['user_id'] = $user['id'];
                $_SESSION['nom']     = $user['nom'];
                $_SESSION['role']    = $user['role'];

                if ($user['role'] == 'admin') {
                    flash_set('welcome_banner', 'Connexion réussie. Bienvenue dans votre espace administrateur.');
                    header('Location: /daniel/project/admin/dashboard.php');
                } else {
                    flash_set('welcome_banner', 'Connexion réussie. Bienvenue dans votre espace apprenant.');
                    header('Location: /daniel/project/user/dashboard.php');
                }
                exit;
            }
        } else {
            $erreur = 'Email ou mot de passe incorrect.';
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
    <title>Connexion — CFTP-L2C</title>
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

        /* PANNEAU GAUCHE */
        .left-panel {
            width: 55%;
            background: linear-gradient(135deg, #0f1c2e 0%, #1a2d47 40%, #1e3a5f 70%, #243447 100%);
            position: relative;
            display: flex;
            flex-direction: column;
            justify-content: center;
            align-items: center;
            padding: 60px;
            overflow: hidden;
        }

        /* Cercles décoratifs animés */
        .circle {
            position: absolute;
            border-radius: 50%;
            background: rgba(78, 154, 241, 0.07);
            animation: floatCircle 8s ease-in-out infinite;
        }
        .circle-1 { width: 500px; height: 500px; top: -150px; left: -150px; animation-delay: 0s; }
        .circle-2 { width: 350px; height: 350px; bottom: -80px; right: -80px; animation-delay: 2s; background: rgba(78, 154, 241, 0.05); }
        .circle-3 { width: 200px; height: 200px; top: 40%; left: 60%; animation-delay: 4s; background: rgba(39, 174, 96, 0.06); }
        .circle-4 { width: 120px; height: 120px; top: 20%; left: 20%; animation-delay: 1s; background: rgba(142, 68, 173, 0.08); }

        @keyframes floatCircle {
            0%, 100% { transform: translateY(0) scale(1); }
            50%       { transform: translateY(-20px) scale(1.04); }
        }

        /* Grille de points en fond */
        .dot-grid {
            position: absolute;
            inset: 0;
            background-image: radial-gradient(rgba(78, 154, 241, 0.15) 1px, transparent 1px);
            background-size: 32px 32px;
            opacity: 0.5;
        }

        /* Contenu gauche */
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
            color: #ffffff;
            font-size: 2.6rem;
            font-weight: 800;
            letter-spacing: -0.5px;
            margin-bottom: 14px;
            line-height: 1.15;
        }

        .left-content h1 span {
            color: #4e9af1;
        }

        .left-content p {
            color: rgba(255,255,255,0.55);
            font-size: 1rem;
            line-height: 1.7;
            max-width: 360px;
            margin: 0 auto 40px;
        }

        /* Badges features */
        .features {
            display: flex;
            flex-direction: column;
            gap: 14px;
            text-align: left;
        }

        .feature-item {
            display: flex;
            align-items: center;
            gap: 14px;
            animation: fadeInLeft 0.8s ease both;
        }
        .feature-item:nth-child(1) { animation-delay: 0.1s; }
        .feature-item:nth-child(2) { animation-delay: 0.2s; }
        .feature-item:nth-child(3) { animation-delay: 0.3s; }

        .feature-icon {
            width: 40px;
            height: 40px;
            border-radius: 10px;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 1.1rem;
            flex-shrink: 0;
        }
        .fi-blue   { background: rgba(78, 154, 241, 0.18); color: #4e9af1; }
        .fi-green  { background: rgba(39, 174, 96, 0.18);  color: #27ae60; }
        .fi-purple { background: rgba(142, 68, 173, 0.18); color: #9b59b6; }

        .feature-text {
            color: rgba(255,255,255,0.75);
            font-size: 0.88rem;
            font-weight: 500;
        }

        /* Stats bar */
        .stats-bar {
            display: flex;
            gap: 30px;
            margin-top: 50px;
            padding-top: 30px;
            border-top: 1px solid rgba(255,255,255,0.08);
            width: 100%;
            justify-content: center;
        }

        .stat-item { text-align: center; }
        .stat-item strong { display: block; font-size: 1.6rem; color: #fff; font-weight: 800; }
        .stat-item span { font-size: 0.75rem; color: rgba(255,255,255,0.45); text-transform: uppercase; letter-spacing: 0.5px; }

        /* PANNEAU DROIT */
        .right-panel {
            width: 45%;
            background: #f8fafc;
            display: flex;
            align-items: center;
            justify-content: center;
            padding: 50px 60px;
            position: relative;
        }

        .form-box {
            width: 100%;
            max-width: 400px;
            animation: fadeInRight 0.8s ease both;
        }

        @keyframes fadeInRight {
            from { opacity: 0; transform: translateX(30px); }
            to   { opacity: 1; transform: translateX(0); }
        }

        .form-header {
            margin-bottom: 36px;
        }

        .form-header h2 {
            font-size: 1.75rem;
            font-weight: 800;
            color: #1a2332;
            margin-bottom: 6px;
        }

        .form-header p {
            color: #7f8c8d;
            font-size: 0.88rem;
        }

        /* Input custom */
        .input-wrap {
            position: relative;
            margin-bottom: 20px;
        }

        .input-wrap label {
            display: block;
            font-size: 0.82rem;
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
            font-size: 0.9rem;
            color: #1a2332;
            background: #fff;
            outline: none;
            transition: border-color 0.2s, box-shadow 0.2s;
        }

        .input-wrap input:focus {
            border-color: #4e9af1;
            box-shadow: 0 0 0 4px rgba(78, 154, 241, 0.12);
        }

        .input-wrap input:focus + .input-icon,
        .input-wrap input:focus ~ .input-icon {
            color: #4e9af1;
        }

        /* Toggle password */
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

        /* Bouton connexion */
        .btn-login {
            width: 100%;
            padding: 14px;
            background: linear-gradient(135deg, #4e9af1, #2471d9);
            border: none;
            border-radius: 10px;
            color: #fff;
            font-size: 0.95rem;
            font-weight: 600;
            cursor: pointer;
            transition: all 0.3s;
            box-shadow: 0 6px 20px rgba(78, 154, 241, 0.35);
            display: flex;
            align-items: center;
            justify-content: center;
            gap: 8px;
            margin-top: 8px;
        }

        .btn-login:hover {
            transform: translateY(-2px);
            box-shadow: 0 10px 28px rgba(78, 154, 241, 0.45);
        }

        .btn-login:active {
            transform: translateY(0);
        }

        /* Alerte */
        .alert-custom {
            background: #fdecea;
            border-left: 4px solid #e74c3c;
            border-radius: 10px;
            padding: 12px 16px;
            color: #c0392b;
            font-size: 0.85rem;
            display: flex;
            align-items: center;
            gap: 10px;
            margin-bottom: 20px;
            animation: shakeX 0.4s ease;
        }
        .alert-custom.info {
            background: #e8f1fd;
            border-left-color: #2471d9;
            color: #1b4f8a;
            animation: none;
        }
        .alert-custom.success {
            background: #e8f8f2;
            border-left-color: #27ae60;
            color: #1d7a4a;
            animation: none;
        }

        @keyframes shakeX {
            0%, 100% { transform: translateX(0); }
            20%       { transform: translateX(-6px); }
            40%       { transform: translateX(6px); }
            60%       { transform: translateX(-4px); }
            80%       { transform: translateX(4px); }
        }

        .register-link {
            text-align: center;
            margin-top: 28px;
            font-size: 0.85rem;
            color: #7f8c8d;
        }

        .register-link a {
            color: #4e9af1;
            font-weight: 600;
            text-decoration: none;
        }

        .register-link a:hover { text-decoration: underline; }

        /* Séparateur */
        .divider {
            display: flex;
            align-items: center;
            gap: 12px;
            margin: 24px 0;
            color: #b0bec5;
            font-size: 0.78rem;
        }
        .divider::before, .divider::after {
            content: '';
            flex: 1;
            height: 1px;
            background: #e2e8f0;
        }

        /* Responsive */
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
    <div class="circle circle-4"></div>

    <div class="left-content">
        <div class="brand-logo">
            <img src="<?= htmlspecialchars($siteLogo) ?>" alt="Logo CFTP-L2C">
        </div>

        <h1><span>CFTP</span>-L2C</h1>
        <p>La plateforme e-learning du centre de formation. Apprenez, progressez, réussissez.</p>

        <div class="features">
            <div class="feature-item">
                <div class="feature-icon fi-blue">
                    <i class="bi bi-journal-bookmark-fill"></i>
                </div>
                <div class="feature-text">Accédez à toutes vos formations en un seul endroit</div>
            </div>
            <div class="feature-item">
                <div class="feature-icon fi-green">
                    <i class="bi bi-graph-up-arrow"></i>
                </div>
                <div class="feature-text">Suivez votre progression avec des tableaux de bord</div>
            </div>
            <div class="feature-item">
                <div class="feature-icon fi-purple">
                    <i class="bi bi-folder2-open"></i>
                </div>
                <div class="feature-text">Téléchargez vos ressources : PDF, vidéos, documents</div>
            </div>
        </div>

        <div class="stats-bar">
            <div class="stat-item">
                <strong>+50</strong>
                <span>Formations</span>
            </div>
            <div class="stat-item">
                <strong>+200</strong>
                <span>Apprenants</span>
            </div>
            <div class="stat-item">
                <strong>98%</strong>
                <span>Satisfaction</span>
            </div>
        </div>
    </div>
</div>

<!-- Panneau droit -->
<div class="right-panel">
    <div class="form-box">
        <div class="form-header">
            <h2>Bon retour 👋</h2>
            <p>Connectez-vous à votre espace personnel</p>
        </div>

        <?php if ($erreur): ?>
        <div class="alert-custom">
            <i class="bi bi-exclamation-circle-fill"></i>
            <?= htmlspecialchars($erreur) ?>
        </div>
        <?php endif; ?>
        <?php if ($success): ?>
        <div class="alert-custom success">
            <i class="bi bi-check-circle-fill"></i>
            <?= htmlspecialchars($success) ?>
        </div>
        <?php endif; ?>

        <form method="POST" novalidate>
            <?= csrf_input() ?>
            <div class="input-wrap">
                <label>Adresse email</label>
                <input type="email" name="email"
                       placeholder="votre@email.com"
                       value="<?= htmlspecialchars($_POST['email'] ?? '') ?>"
                       required autocomplete="email">
                <i class="bi bi-envelope input-icon"></i>
            </div>

            <div class="input-wrap">
                <label>Mot de passe</label>
                <input type="password" name="password" id="passwordInput"
                       placeholder="••••••••"
                       required autocomplete="current-password">
                <i class="bi bi-lock input-icon"></i>
                <i class="bi bi-eye toggle-pass" id="togglePass" onclick="togglePassword()"></i>
            </div>

            <button type="submit" class="btn-login">
                <i class="bi bi-box-arrow-in-right"></i>
                Se connecter
            </button>
        </form>

        <div class="text-end mt-2" style="font-size:0.82rem;">
            <a href="/daniel/project/forgot_password.php" style="color:#4e9af1;text-decoration:none;font-weight:600;">
                Mot de passe oublie ?
            </a>
        </div>

        <div class="divider">ou</div>

        <div class="register-link">
            Pas encore de compte ?
            <a href="/daniel/project/register.php">Créer un compte</a>
        </div>
    </div>
</div>

<script>
function togglePassword() {
    const input = document.getElementById('passwordInput');
    const icon  = document.getElementById('togglePass');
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
