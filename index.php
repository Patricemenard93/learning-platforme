<?php
require_once 'config/security.php';
require_once 'config/db.php';
require_once 'config/domaines.php';

$isLoggedIn = isset($_SESSION['user_id']);
$dashboardUrl = '/daniel/project/login.php';
$catalogueUrl = '/daniel/project/register.php';
if ($isLoggedIn) {
    $isAdmin = (($_SESSION['role'] ?? '') === 'admin');
    $dashboardUrl = $isAdmin ? '/daniel/project/admin/dashboard.php' : '/daniel/project/user/dashboard.php';
    $catalogueUrl = $isAdmin ? '/daniel/project/admin/formations.php' : '/daniel/project/user/formations.php';
}

// Quelques stats réelles depuis la BDD
$nb_formations = $pdo->query("SELECT COUNT(*) FROM formations")->fetchColumn();
$nb_apprenants = $pdo->query("SELECT COUNT(*) FROM users WHERE role = 'user'")->fetchColumn();
$nb_inscrits   = $pdo->query("SELECT COUNT(*) FROM inscriptions")->fetchColumn();

$hasExtraFields = false;
try {
    $checkCat = $pdo->query("SHOW COLUMNS FROM formations LIKE 'categorie'");
    $hasExtraFields = (bool)$checkCat->fetch();
} catch (Throwable $e) {
    $hasExtraFields = false;
}

$formations_apercu = $pdo->query("SELECT titre, description, duree FROM formations ORDER BY created_at DESC LIMIT 3")->fetchAll();
$domaines_all = [];
$domain_showcase = [];
if ($hasExtraFields) {
    $domaines_all = $pdo->query("SELECT DISTINCT categorie FROM formations WHERE categorie IS NOT NULL AND categorie <> '' ORDER BY categorie")->fetchAll(PDO::FETCH_COLUMN);
    $domain_showcase = $pdo->query("
        SELECT categorie, COUNT(*) AS total
        FROM formations
        WHERE categorie IS NOT NULL AND categorie <> ''
        GROUP BY categorie
        ORDER BY total DESC, categorie ASC
        LIMIT 6
    ")->fetchAll();
}
$nb_domaines = count($domaines_all);

$domainesMeta = domaines_meta($pdo);
$siteLogo = '/daniel/project/uploads/logo/Logo-L2Cs-autres-q0b375dd1csv1nwrlinbg73anylxsjdokb89hchglc.png';
?>
<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>CFTP-L2C — Plateforme e-learning professionnelle</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.0/font/bootstrap-icons.css" rel="stylesheet">
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700;800;900&display=swap" rel="stylesheet">
    <style>
        :root {
            --dark:    #0b1623;
            --dark-2:  #111f30;
            --dark-3:  #162133;
            --blue:    #4e9af1;
            --blue-2:  #2471d9;
            --blue-3:  #1a56b0;
            --light:   #f4f7fb;
            --light-2: #e8eef7;
            --text:    #1a2332;
            --muted:   #6b7a8d;
            --white:   #ffffff;
        }

        * { margin: 0; padding: 0; box-sizing: border-box; }

        html { scroll-behavior: smooth; }

        body {
            font-family: 'Inter', sans-serif;
            color: var(--text);
            overflow-x: hidden;
        }

        /* NAVBAR */
        .navbar {
            position: fixed;
            top: 0; left: 0; right: 0;
            z-index: 1000;
            padding: 14px 0;
            transition: all 0.4s ease;
            background: transparent;
        }

        .navbar.scrolled {
            background: rgba(8, 18, 32, 0.88);
            backdrop-filter: blur(18px);
            -webkit-backdrop-filter: blur(20px);
            padding: 10px 0;
            box-shadow: 0 8px 30px rgba(0,0,0,0.28);
            border-bottom: 1px solid rgba(255,255,255,0.08);
        }

        .navbar-brand {
            display: inline-flex;
            align-items: center;
            gap: 14px;
            font-size: 1.95rem;
            font-weight: 800;
            color: #fff !important;
            letter-spacing: -0.6px;
        }

        .navbar-logo {
            width: 64px;
            height: 64px;
            object-fit: contain;
            border-radius: 14px;
            background: #ffffff;
            padding: 8px;
            box-shadow: 0 10px 30px rgba(0,0,0,0.28);
        }

        .navbar-brand span { color: var(--blue); }

        .nav-links {
            display: flex;
            align-items: center;
            gap: 12px;
            list-style: none;
            margin: 0;
            padding: 8px 14px;
            border-radius: 14px;
            border: 1px solid rgba(255,255,255,0.08);
            background: rgba(255,255,255,0.03);
            backdrop-filter: blur(8px);
        }

        .nav-links a {
            color: rgba(255,255,255,0.8);
            text-decoration: none;
            font-size: 0.84rem;
            font-weight: 600;
            transition: all 0.2s ease;
            letter-spacing: 0.2px;
            padding: 10px 14px;
            border-radius: 9px;
            position: relative;
        }
        .nav-links a:hover {
            color: #fff;
            background: rgba(255,255,255,0.1);
        }
        .nav-links a::after {
            content: '';
            position: absolute;
            left: 12px;
            right: 12px;
            bottom: 5px;
            height: 2px;
            border-radius: 999px;
            background: linear-gradient(90deg, #6eaef8, #3f8ff2);
            transform: scaleX(0);
            transform-origin: left;
            transition: transform .2s ease;
            opacity: .95;
        }
        .nav-links a:hover::after {
            transform: scaleX(1);
        }

        .nav-cta {
            display: flex;
            align-items: center;
            gap: 12px;
            margin-left: 28px;
        }

        .btn-nav-outline {
            padding: 10px 16px;
            border: 1.5px solid rgba(255,255,255,0.3);
            border-radius: 11px;
            color: #fff;
            text-decoration: none;
            font-size: 0.82rem;
            font-weight: 600;
            transition: all 0.2s;
            letter-spacing: 0.2px;
        }

        .btn-nav-outline:hover {
            border-color: rgba(255,255,255,0.7);
            background: rgba(255,255,255,0.08);
            color: #fff;
        }

        .btn-nav-primary {
            padding: 10px 18px;
            background: var(--blue);
            border: none;
            border-radius: 11px;
            color: #fff;
            text-decoration: none;
            font-size: 0.82rem;
            font-weight: 700;
            transition: all 0.25s;
            box-shadow: 0 4px 15px rgba(78,154,241,0.4);
        }

        .btn-nav-primary:hover {
            background: var(--blue-2);
            transform: translateY(-1px);
            box-shadow: 0 6px 20px rgba(78,154,241,0.5);
            color: #fff;
        }
        .btn-nav-soft {
            padding: 10px 14px;
            border-radius: 11px;
            border: 1px solid rgba(255,255,255,0.25);
            color: rgba(255,255,255,0.9);
            text-decoration: none;
            font-size: 0.82rem;
            font-weight: 600;
            transition: all .2s ease;
            background: rgba(255,255,255,0.06);
        }
        .btn-nav-soft:hover {
            color: #fff;
            border-color: rgba(255,255,255,0.45);
            background: rgba(255,255,255,0.12);
        }

        /* Burger mobile */
        .burger {
            display: none;
            background: none;
            border: none;
            color: #fff;
            font-size: 1.5rem;
            cursor: pointer;
        }

        /* HERO */
        .hero {
            position: relative;
            min-height: 100vh;
            display: flex;
            align-items: center;
            overflow: hidden;
            background: var(--dark);
        }

        /* Vidéo de fond */
        .hero-video {
            position: absolute;
            inset: 0;
            width: 100%;
            height: 100%;
            object-fit: cover;
            opacity: 0.32;
            z-index: 1;
        }

        /* Fallback animé si pas de vidéo */
        .hero-bg-anim {
            position: absolute;
            inset: 0;
            background: linear-gradient(135deg, #0b1623 0%, #111f30 40%, #162133 70%, #0b1623 100%);
            background-size: 400% 400%;
            animation: gradientShift 12s ease infinite;
            z-index: 0;
        }

        @keyframes gradientShift {
            0%   { background-position: 0% 50%; }
            50%  { background-position: 100% 50%; }
            100% { background-position: 0% 50%; }
        }

        /* Grille de points */
        .hero-dots {
            position: absolute;
            inset: 0;
            background-image: radial-gradient(rgba(78,154,241,0.18) 1px, transparent 1px);
            background-size: 40px 40px;
            z-index: 2;
        }

        /* Blob lumineux */
        .hero-glow {
            position: absolute;
            width: 700px;
            height: 700px;
            background: radial-gradient(circle, rgba(78,154,241,0.12) 0%, transparent 70%);
            top: 50%;
            left: 50%;
            transform: translate(-50%, -50%);
            z-index: 2;
            animation: pulsGlow 5s ease-in-out infinite;
        }

        @keyframes pulsGlow {
            0%, 100% { transform: translate(-50%,-50%) scale(1); opacity: 0.7; }
            50%       { transform: translate(-50%,-50%) scale(1.15); opacity: 1; }
        }

        /* Overlay dégradé bas */
        .hero-overlay {
            position: absolute;
            bottom: 0; left: 0; right: 0;
            height: 220px;
            background: linear-gradient(to top, var(--dark), transparent);
            z-index: 3;
        }

        .hero-content {
            position: relative;
            z-index: 4;
            padding-top: 80px;
        }

        .hero-badge {
            display: inline-flex;
            align-items: center;
            gap: 8px;
            padding: 7px 16px;
            border-radius: 999px;
            border: 1px solid rgba(78,154,241,0.35);
            background: rgba(78,154,241,0.1);
            color: var(--blue);
            font-size: 0.8rem;
            font-weight: 600;
            letter-spacing: 0.5px;
            margin-bottom: 26px;
            animation: fadeDown 0.8s ease both;
        }

        .hero h1 {
            font-size: clamp(2.4rem, 5vw, 4rem);
            font-weight: 900;
            color: #fff;
            line-height: 1.1;
            margin-bottom: 22px;
            letter-spacing: -1px;
            animation: fadeDown 0.8s ease 0.1s both;
        }

        .hero h1 .highlight {
            background: linear-gradient(90deg, var(--blue), #74b9ff);
            -webkit-background-clip: text;
            -webkit-text-fill-color: transparent;
            background-clip: text;
        }

        .hero p {
            font-size: 1.05rem;
            color: rgba(255,255,255,0.6);
            max-width: 560px;
            line-height: 1.75;
            margin-bottom: 36px;
            animation: fadeDown 0.8s ease 0.2s both;
        }

        .hero-cta {
            display: flex;
            gap: 14px;
            flex-wrap: wrap;
            animation: fadeDown 0.8s ease 0.3s both;
        }

        .btn-hero-primary {
            display: inline-flex;
            align-items: center;
            gap: 8px;
            padding: 14px 30px;
            background: linear-gradient(135deg, var(--blue), var(--blue-2));
            border: none;
            border-radius: 10px;
            color: #fff;
            font-size: 0.95rem;
            font-weight: 700;
            text-decoration: none;
            transition: all 0.3s;
            box-shadow: 0 8px 25px rgba(78,154,241,0.45);
            letter-spacing: 0.2px;
        }

        .btn-hero-primary:hover {
            transform: translateY(-3px);
            box-shadow: 0 14px 35px rgba(78,154,241,0.55);
            color: #fff;
        }

        .btn-hero-outline {
            display: inline-flex;
            align-items: center;
            gap: 8px;
            padding: 14px 30px;
            border: 1.5px solid rgba(255,255,255,0.25);
            border-radius: 10px;
            color: rgba(255,255,255,0.85);
            font-size: 0.95rem;
            font-weight: 600;
            text-decoration: none;
            transition: all 0.3s;
            backdrop-filter: blur(6px);
        }

        .btn-hero-outline:hover {
            border-color: rgba(255,255,255,0.6);
            background: rgba(255,255,255,0.08);
            color: #fff;
            transform: translateY(-2px);
        }

        /* Stats hero */
        .hero-stats {
            display: flex;
            gap: 40px;
            margin-top: 56px;
            padding-top: 40px;
            border-top: 1px solid rgba(255,255,255,0.08);
            animation: fadeDown 0.8s ease 0.4s both;
        }

        .hero-stat strong {
            display: block;
            font-size: 2rem;
            font-weight: 800;
            color: #fff;
            line-height: 1;
            margin-bottom: 4px;
        }

        .hero-stat strong span { color: var(--blue); }

        .hero-stat small {
            font-size: 0.78rem;
            color: rgba(255,255,255,0.45);
            text-transform: uppercase;
            letter-spacing: 0.8px;
        }

        /* Hero image droite */
        .hero-visual {
            position: relative;
            z-index: 3;
            animation: fadeLeft 0.9s ease 0.2s both;
        }

        .hero-card-float {
            background: rgba(255,255,255,0.06);
            border: 1px solid rgba(255,255,255,0.1);
            border-radius: 16px;
            backdrop-filter: blur(20px);
            padding: 24px;
        }

        .progress-bar-custom {
            height: 6px;
            border-radius: 999px;
            background: rgba(255,255,255,0.1);
            overflow: hidden;
            margin: 8px 0;
        }

        .progress-fill {
            height: 100%;
            border-radius: 999px;
            background: linear-gradient(90deg, var(--blue), #74b9ff);
            animation: growBar 2s ease 1s both;
        }

        @keyframes growBar {
            from { width: 0; }
        }

        .scroll-indicator {
            position: absolute;
            bottom: 35px;
            left: 50%;
            transform: translateX(-50%);
            z-index: 5;
            display: flex;
            flex-direction: column;
            align-items: center;
            gap: 6px;
            color: rgba(255,255,255,0.4);
            font-size: 0.72rem;
            letter-spacing: 1px;
            text-transform: uppercase;
            animation: bounce 2s ease infinite;
        }

        @keyframes bounce {
            0%, 100% { transform: translateX(-50%) translateY(0); }
            50%       { transform: translateX(-50%) translateY(-8px); }
        }

        /* ANIMATIONS COMMUNES */
        @keyframes fadeDown {
            from { opacity: 0; transform: translateY(-20px); }
            to   { opacity: 1; transform: translateY(0); }
        }

        @keyframes fadeLeft {
            from { opacity: 0; transform: translateX(30px); }
            to   { opacity: 1; transform: translateX(0); }
        }

        @keyframes fadeUp {
            from { opacity: 0; transform: translateY(30px); }
            to   { opacity: 1; transform: translateY(0); }
        }

        .reveal {
            opacity: 0;
            transform: translateY(30px);
            transition: opacity 0.7s ease, transform 0.7s ease;
        }

        .reveal.visible {
            opacity: 1;
            transform: translateY(0);
        }

        .reveal-delay-1 { transition-delay: 0.1s; }
        .reveal-delay-2 { transition-delay: 0.2s; }
        .reveal-delay-3 { transition-delay: 0.3s; }

        /* SECTION FEATURES */
        .section-features {
            background: var(--light);
            padding: 100px 0;
        }

        .section-label {
            display: inline-block;
            font-size: 0.75rem;
            font-weight: 700;
            color: var(--blue-2);
            text-transform: uppercase;
            letter-spacing: 2px;
            margin-bottom: 12px;
        }

        .section-title {
            font-size: clamp(1.8rem, 3vw, 2.5rem);
            font-weight: 800;
            color: var(--text);
            letter-spacing: -0.5px;
            line-height: 1.2;
            margin-bottom: 14px;
        }

        .section-sub {
            font-size: 1rem;
            color: var(--muted);
            max-width: 520px;
            line-height: 1.7;
        }

        .feature-card {
            background: #fff;
            border: 1px solid #e4eaf3;
            border-radius: 18px;
            padding: 34px 30px;
            height: 100%;
            transition: all 0.35s ease;
            position: relative;
            overflow: hidden;
        }

        .feature-card::before {
            content: '';
            position: absolute;
            top: 0; left: 0; right: 0;
            height: 3px;
            background: linear-gradient(90deg, var(--blue), var(--blue-2));
            transform: scaleX(0);
            transform-origin: left;
            transition: transform 0.35s ease;
        }

        .feature-card:hover {
            transform: translateY(-6px);
            box-shadow: 0 20px 50px rgba(36,113,217,0.12);
            border-color: transparent;
        }

        .feature-card:hover::before { transform: scaleX(1); }

        .feature-icon-box {
            width: 56px;
            height: 56px;
            border-radius: 14px;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 1.4rem;
            margin-bottom: 20px;
        }

        .fi-blue   { background: #e8f1fd; color: var(--blue-2); }
        .fi-green  { background: #e7f8f0; color: #16a34a; }
        .fi-purple { background: #f3eeff; color: #7c3aed; }
        .fi-orange { background: #fff4e8; color: #d97706; }

        .feature-card h5 {
            font-size: 1.05rem;
            font-weight: 700;
            color: var(--text);
            margin-bottom: 10px;
        }

        .feature-card p {
            font-size: 0.875rem;
            color: var(--muted);
            line-height: 1.65;
            margin: 0;
        }

        /* HOW IT WORKS */
        .section-how {
            background: var(--dark);
            padding: 100px 0;
            position: relative;
            overflow: hidden;
        }

        .section-how::before {
            content: '';
            position: absolute;
            inset: 0;
            background-image: radial-gradient(rgba(78,154,241,0.07) 1px, transparent 1px);
            background-size: 36px 36px;
        }

        .section-how .section-title,
        .section-how .section-label { color: #fff; }

        .section-how .section-sub { color: rgba(255,255,255,0.5); }

        .step-line {
            display: flex;
            flex-direction: column;
            gap: 0;
        }

        .step-item {
            display: flex;
            align-items: flex-start;
            gap: 24px;
            padding: 30px 0;
            border-bottom: 1px solid rgba(255,255,255,0.06);
        }

        .step-item:last-child { border-bottom: none; }

        .step-number {
            width: 52px;
            height: 52px;
            border-radius: 14px;
            background: rgba(78,154,241,0.12);
            border: 1px solid rgba(78,154,241,0.25);
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 1.1rem;
            font-weight: 800;
            color: var(--blue);
            flex-shrink: 0;
        }

        .step-item h5 {
            font-size: 1rem;
            font-weight: 700;
            color: #fff;
            margin-bottom: 6px;
        }

        .step-item p {
            font-size: 0.85rem;
            color: rgba(255,255,255,0.5);
            line-height: 1.6;
            margin: 0;
        }

        /* Dashboard preview */
        .dashboard-preview {
            background: rgba(255,255,255,0.04);
            border: 1px solid rgba(255,255,255,0.1);
            border-radius: 20px;
            overflow: hidden;
        }

        .preview-bar {
            background: rgba(255,255,255,0.06);
            padding: 12px 18px;
            display: flex;
            align-items: center;
            gap: 8px;
            border-bottom: 1px solid rgba(255,255,255,0.06);
        }

        .dot-red   { width: 10px; height: 10px; border-radius: 50%; background: #ff5f57; }
        .dot-yellow{ width: 10px; height: 10px; border-radius: 50%; background: #feca2f; }
        .dot-green { width: 10px; height: 10px; border-radius: 50%; background: #29c940; }

        .preview-body { padding: 24px; }

        .mini-stat {
            background: rgba(255,255,255,0.06);
            border-radius: 10px;
            padding: 14px;
            text-align: center;
            border: 1px solid rgba(255,255,255,0.07);
        }

        .mini-stat strong { display: block; font-size: 1.4rem; font-weight: 800; color: #fff; }
        .mini-stat small { font-size: 0.72rem; color: rgba(255,255,255,0.4); }

        .mini-chart-bar {
            height: 90px;
            background: rgba(255,255,255,0.04);
            border-radius: 10px;
            display: flex;
            align-items: flex-end;
            gap: 8px;
            padding: 14px;
            border: 1px solid rgba(255,255,255,0.07);
        }

        .bar {
            flex: 1;
            border-radius: 4px 4px 0 0;
            background: linear-gradient(to top, var(--blue-2), var(--blue));
            opacity: 0.8;
            animation: growUp 1.2s ease both;
        }

        @keyframes growUp {
            from { height: 0; }
        }

        /* FORMATIONS APERÇU */
        .section-formations {
            background: var(--light);
            padding: 100px 0;
        }
        /* CARROUSEL DOMAINES */
        .domain-card {
            border-radius: 20px;
            overflow: hidden;
            position: relative;
            aspect-ratio: 4 / 3;
            display: block;
            text-decoration: none;
            box-shadow: 0 14px 42px rgba(10, 30, 60, 0.18);
            border: 1px solid rgba(78,154,241,0.1);
            transition: transform 0.35s ease, box-shadow 0.35s ease;
        }
        .domain-card:hover {
            transform: translateY(-7px) scale(1.02);
            box-shadow: 0 28px 64px rgba(10, 30, 60, 0.28);
        }
        .domain-card img {
            width: 100%;
            height: 100%;
            object-fit: cover;
            display: block;
            transition: transform 0.6s ease;
        }
        .domain-card:hover img {
            transform: scale(1.09);
        }
        .domain-card-overlay {
            position: absolute;
            inset: 0;
            background: linear-gradient(0deg, rgba(5,15,38,0.95) 0%, rgba(5,15,38,0.15) 60%, transparent 100%);
            display: flex;
            flex-direction: column;
            justify-content: flex-end;
            padding: 22px;
            transition: background 0.35s ease;
        }
        .domain-card:hover .domain-card-overlay {
            background: linear-gradient(0deg, rgba(5,15,38,0.98) 0%, rgba(5,15,38,0.35) 60%, rgba(5,15,38,0.08) 100%);
        }
        .domain-card-overlay h6 {
            margin: 0 0 8px;
            font-size: 1.08rem;
            font-weight: 700;
            color: #fff;
            letter-spacing: 0.2px;
            text-shadow: 0 2px 10px rgba(0,0,0,0.5);
        }
        .domain-card-overlay .badge-count {
            display: inline-flex;
            align-items: center;
            gap: 6px;
            font-size: 0.75rem;
            font-weight: 600;
            background: rgba(78,154,241,0.22);
            color: #9cc8ff;
            border: 1px solid rgba(78,154,241,0.4);
            border-radius: 999px;
            padding: 4px 13px;
            width: fit-content;
            backdrop-filter: blur(10px);
            -webkit-backdrop-filter: blur(10px);
        }
        /* Flèches carrousel premium */
        .carousel-domain .carousel-control-prev,
        .carousel-domain .carousel-control-next {
            width: 46px;
            height: 46px;
            background: #fff;
            border-radius: 50%;
            top: 50%;
            transform: translateY(-50%);
            opacity: 1;
            box-shadow: 0 6px 22px rgba(0,0,0,0.15);
            transition: all 0.25s ease;
            border: 1.5px solid rgba(78,154,241,0.18);
        }
        .carousel-domain .carousel-control-prev { left: -23px; }
        .carousel-domain .carousel-control-next { right: -23px; }
        .carousel-domain .carousel-control-prev:hover,
        .carousel-domain .carousel-control-next:hover {
            background: var(--blue);
            box-shadow: 0 12px 32px rgba(78,154,241,0.4);
            transform: translateY(-50%) scale(1.1);
            border-color: transparent;
        }
        .carousel-domain .carousel-control-prev-icon,
        .carousel-domain .carousel-control-next-icon {
            filter: brightness(0);
            width: 15px;
            height: 15px;
            transition: filter 0.25s;
        }
        .carousel-domain .carousel-control-prev:hover .carousel-control-prev-icon,
        .carousel-domain .carousel-control-next:hover .carousel-control-next-icon {
            filter: brightness(0) invert(1);
        }
        /* Indicateurs carrousel */
        .carousel-domain .carousel-indicators {
            bottom: -46px;
            margin: 0;
            gap: 6px;
        }
        .carousel-domain .carousel-indicators [data-bs-target] {
            width: 8px;
            height: 8px;
            border-radius: 50%;
            background: #c0cfe0;
            border: none;
            opacity: 1;
            transition: all 0.3s ease;
            margin: 0;
        }
        .carousel-domain .carousel-indicators [data-bs-target].active {
            background: var(--blue);
            width: 26px;
            border-radius: 999px;
        }

        .badge-status {
            display: inline-block;
            padding: 4px 10px;
            border-radius: 999px;
            font-size: 0.72rem;
            font-weight: 700;
            letter-spacing: 0.2px;
        }
        .badge-user  { background: #e8f1fd; color: var(--blue-2); }
        .badge-admin { background: #f2ecfd; color: #7d3c98; }

        .formation-card {
            background: #fff;
            border: 1px solid #e4eaf3;
            border-radius: 18px;
            padding: 28px;
            height: 100%;
            transition: all 0.3s ease;
        }

        .formation-card:hover {
            transform: translateY(-4px);
            box-shadow: 0 16px 40px rgba(36,113,217,0.10);
        }

        .formation-tag {
            display: inline-block;
            padding: 4px 12px;
            border-radius: 999px;
            background: #e8f1fd;
            color: var(--blue-2);
            font-size: 0.73rem;
            font-weight: 700;
            letter-spacing: 0.3px;
            margin-bottom: 16px;
        }

        .formation-card h5 {
            font-size: 0.98rem;
            font-weight: 700;
            color: var(--text);
            margin-bottom: 10px;
            line-height: 1.4;
        }

        .formation-card p {
            font-size: 0.82rem;
            color: var(--muted);
            line-height: 1.6;
            margin-bottom: 18px;
        }

        .formation-footer {
            display: flex;
            align-items: center;
            justify-content: space-between;
        }

        .formation-meta {
            font-size: 0.78rem;
            color: var(--muted);
            display: flex;
            align-items: center;
            gap: 5px;
        }

        /* SECTION STATS */
        .section-stats {
            background: linear-gradient(135deg, var(--blue-3) 0%, var(--blue-2) 50%, var(--blue) 100%);
            padding: 80px 0;
        }

        .stat-counter strong {
            display: block;
            font-size: 3rem;
            font-weight: 900;
            color: #fff;
            line-height: 1;
            margin-bottom: 6px;
        }

        .stat-counter span {
            font-size: 0.8rem;
            color: rgba(255,255,255,0.65);
            text-transform: uppercase;
            letter-spacing: 1px;
        }

        .stat-divider {
            width: 1px;
            height: 60px;
            background: rgba(255,255,255,0.2);
        }

        /* TESTIMONIALS */
        .section-testimonials {
            background: #fff;
            padding: 100px 0;
        }

        .testimonial-card {
            background: var(--light);
            border: 1px solid #e4eaf3;
            border-radius: 18px;
            padding: 32px 28px;
            height: 100%;
            position: relative;
            transition: all 0.3s ease;
        }

        .testimonial-card:hover {
            transform: translateY(-4px);
            box-shadow: 0 16px 40px rgba(36,113,217,0.09);
        }

        .quote-icon {
            font-size: 2.5rem;
            color: var(--blue);
            opacity: 0.18;
            position: absolute;
            top: 20px;
            right: 24px;
            line-height: 1;
        }

        .stars {
            color: #f59e0b;
            font-size: 0.85rem;
            letter-spacing: 2px;
            margin-bottom: 14px;
        }

        .testimonial-card p {
            font-size: 0.9rem;
            color: var(--muted);
            line-height: 1.7;
            margin-bottom: 22px;
            font-style: italic;
        }

        .testimonial-author {
            display: flex;
            align-items: center;
            gap: 12px;
        }

        .author-avatar {
            width: 44px;
            height: 44px;
            border-radius: 50%;
            display: flex;
            align-items: center;
            justify-content: center;
            font-weight: 800;
            font-size: 0.9rem;
            color: #fff;
            flex-shrink: 0;
        }

        .author-name {
            font-weight: 700;
            font-size: 0.88rem;
            color: var(--text);
        }

        .author-role {
            font-size: 0.75rem;
            color: var(--muted);
        }

        /* CTA SECTION */
        .section-cta {
            background: var(--dark-2);
            padding: 100px 0;
            position: relative;
            overflow: hidden;
        }

        .section-cta::before {
            content: '';
            position: absolute;
            width: 600px;
            height: 600px;
            border-radius: 50%;
            background: radial-gradient(circle, rgba(78,154,241,0.1), transparent 70%);
            top: 50%;
            left: 50%;
            transform: translate(-50%, -50%);
        }

        .section-cta h2 {
            font-size: clamp(1.8rem, 3vw, 2.8rem);
            font-weight: 900;
            color: #fff;
            letter-spacing: -0.5px;
            line-height: 1.2;
            margin-bottom: 16px;
        }

        .section-cta p {
            font-size: 1rem;
            color: rgba(255,255,255,0.55);
            margin-bottom: 36px;
        }

        /* FOOTER */
        footer {
            background: var(--dark);
            padding: 46px 0 0;
            position: relative;
        }

        footer::before {
            content: '';
            position: absolute;
            top: 0; left: 0; right: 0;
            height: 1px;
            background: linear-gradient(90deg, transparent, rgba(78,154,241,0.4), transparent);
        }

        .footer-brand {
            display: inline-flex;
            align-items: center;
            gap: 12px;
            font-size: 1.3rem;
            font-weight: 800;
            color: #fff;
            letter-spacing: -0.3px;
            margin-bottom: 12px;
        }

        .footer-brand-logo {
            width: 48px;
            height: 48px;
            object-fit: contain;
            border-radius: 10px;
            background: #ffffff;
            padding: 6px;
            box-shadow: 0 8px 24px rgba(0,0,0,0.2);
        }

        .footer-brand span { color: var(--blue); }

        .footer-desc {
            font-size: 0.85rem;
            color: rgba(255,255,255,0.4);
            line-height: 1.7;
            max-width: 270px;
            margin-bottom: 24px;
        }

        .footer-social {
            display: flex;
            gap: 10px;
        }

        .social-btn {
            width: 38px;
            height: 38px;
            border-radius: 10px;
            border: 1px solid rgba(255,255,255,0.1);
            display: flex;
            align-items: center;
            justify-content: center;
            color: #fff;
            font-size: 0.9rem;
            text-decoration: none;
            transition: transform 0.2s ease, box-shadow 0.2s ease, filter 0.2s ease;
        }

        .social-btn:hover {
            transform: translateY(-2px);
            filter: brightness(1.05);
            box-shadow: 0 8px 20px rgba(0,0,0,0.25);
            color: #fff;
        }

        .social-fb { background: #1877f2; border-color: #1877f2; }
        .social-x { background: #000000; border-color: #000000; }
        .social-in { background: #0a66c2; border-color: #0a66c2; }
        .social-wa { background: #25d366; border-color: #25d366; }
        .social-tt {
            background: linear-gradient(135deg, #111 0%, #000 40%, #25f4ee 40%, #25f4ee 58%, #fe2c55 58%, #fe2c55 75%, #111 75%);
            border-color: #111;
        }

        .footer-title {
            font-size: 0.8rem;
            font-weight: 700;
            color: #fff;
            text-transform: uppercase;
            letter-spacing: 1.5px;
            margin-bottom: 20px;
        }

        .footer-links {
            list-style: none;
            display: flex;
            flex-direction: column;
            gap: 10px;
        }

        .footer-links a {
            font-size: 0.855rem;
            color: rgba(255,255,255,0.45);
            text-decoration: none;
            transition: color 0.2s;
        }

        .footer-links a:hover { color: rgba(255,255,255,0.85); }

        .footer-contact-item {
            display: flex;
            align-items: center;
            gap: 10px;
            font-size: 0.855rem;
            color: rgba(255,255,255,0.45);
            margin-bottom: 12px;
        }

        .footer-contact-item i {
            width: 32px;
            height: 32px;
            border-radius: 8px;
            background: rgba(78,154,241,0.1);
            color: var(--blue);
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 0.85rem;
            flex-shrink: 0;
        }

        .footer-bottom {
            margin-top: 26px;
            border-top: 1px solid rgba(255,255,255,0.06);
            padding: 16px 0;
            display: flex;
            align-items: center;
            justify-content: space-between;
            flex-wrap: wrap;
            gap: 12px;
        }

        .footer-bottom span {
            font-size: 0.82rem;
            color: rgba(255,255,255,0.3);
        }

        .footer-bottom .tech-badge {
            display: flex;
            gap: 8px;
        }

        .tech-tag {
            padding: 3px 10px;
            border-radius: 6px;
            border: 1px solid rgba(255,255,255,0.1);
            font-size: 0.72rem;
            color: rgba(255,255,255,0.35);
        }

        /* RESPONSIVE */
        @media (max-width: 992px) {
            .navbar .container { position: relative; }
            .nav-links, .nav-cta { display: none; }
            .navbar-brand {
                font-size: 1.6rem;
                gap: 10px;
            }
            .navbar-logo {
                width: 48px;
                height: 48px;
                border-radius: 12px;
                padding: 6px;
            }
            .nav-links.open {
                display: flex;
                position: absolute;
                top: 62px;
                left: 12px;
                right: 12px;
                flex-direction: column;
                align-items: stretch;
                padding: 10px;
                gap: 6px;
                background: rgba(11,22,35,0.98);
                border: 1px solid rgba(255,255,255,0.12);
                border-radius: 14px;
                z-index: 1002;
                max-height: 55vh;
                overflow-y: auto;
            }
            .nav-cta.open {
                display: flex;
                position: absolute;
                top: 338px;
                left: 12px;
                right: 12px;
                padding: 10px;
                background: rgba(11,22,35,0.98);
                border: 1px solid rgba(255,255,255,0.12);
                border-radius: 14px;
                z-index: 1001;
                flex-direction: column;
            }
            .nav-links a::after { display: none; }
            .burger { display: block; }
            .hero-visual { display: none; }
            .stat-divider { display: none; }
        }

        @media (max-width: 576px) {
            .navbar {
                padding: 8px 0;
            }
            .navbar-brand {
                font-size: 1.1rem;
                gap: 8px;
            }
            .navbar-logo {
                width: 38px;
                height: 38px;
                padding: 4px;
                border-radius: 10px;
            }
            .hero {
                min-height: auto;
            }
            .hero-content {
                padding-top: 110px;
                padding-bottom: 42px;
            }
            .hero h1 { font-size: 2rem; }
            .hero-stats { flex-wrap: wrap; gap: 24px; }
            .scroll-indicator { display: none; }

            .section-features,
            .section-how,
            .section-formations,
            .section-testimonials,
            .section-cta {
                padding: 70px 0;
            }

            .carousel-domain .carousel-item .row > div:nth-child(n+2) {
                display: none;
            }

            .carousel-domain .carousel-control-prev,
            .carousel-domain .carousel-control-next {
                width: 40px;
                height: 40px;
                top: 46%;
            }
            .carousel-domain .carousel-control-prev { left: 8px; }
            .carousel-domain .carousel-control-next { right: 8px; }
        }
    </style>
</head>
<body>

<!-- = NAVBAR === -->
<nav class="navbar" id="mainNav">
    <div class="container d-flex align-items-center justify-content-between">
        <a href="/daniel/project/index.php" class="navbar-brand">
            <img src="<?= htmlspecialchars($siteLogo) ?>" alt="Logo CFTP-L2C" class="navbar-logo">
            <span>CFTP</span>-L2C
        </a>

        <ul class="nav-links" id="navLinks">
            <li><a href="#features">Fonctionnalités</a></li>
            <li><a href="#how">Parcours</a></li>
            <li><a href="/daniel/project/formations.php">Catalogue</a></li>
            <li><a href="#testimonials">Témoignages</a></li>
        </ul>

        <div class="nav-cta" id="navCta">
            <?php if ($isLoggedIn): ?>
                <a href="/daniel/project/formations.php" class="btn-nav-soft">Nos domaines</a>
                <a href="<?= $dashboardUrl ?>" class="btn-nav-primary">Mon dashboard</a>
            <?php else: ?>
                <a href="/daniel/project/login.php" class="btn-nav-outline">Connexion</a>
                <a href="/daniel/project/register.php" class="btn-nav-primary">Commencer</a>
            <?php endif; ?>
        </div>

        <button class="burger" onclick="toggleMenu()" id="burgerBtn">
            <i class="bi bi-list" id="burgerIcon"></i>
        </button>
    </div>
</nav>


<!-- HERO -->
<section class="hero" id="home">
    <div class="hero-bg-anim"></div>
    
    <video id="heroVideo" class="hero-video" autoplay muted playsinline preload="auto">
        <source src="/daniel/project/assets/videos/hero.mp4" type="video/mp4">
    </video>

    <div class="hero-dots"></div>
    <div class="hero-glow"></div>
    <div class="hero-overlay"></div>

    <div class="container hero-content">
        <div class="row align-items-center">
            <div class="col-lg-7">
                <div class="hero-badge">
                    <i class="bi bi-mortarboard-fill"></i>
                    Plateforme e-learning professionnelle
                </div>

                <h1>
                    Apprenez, Progressez,<br>
                    <span class="highlight">Réussissez</span> ensemble
                </h1>

                <p>
                    CFTP-L2C centralise vos formations, ressources et suivi de progression
                    dans une interface claire et moderne. Inscrivez-vous et accédez à tout
                    votre espace de formation en un clic.
                </p>

                <div class="hero-cta">
                    <?php if ($isLoggedIn): ?>
                        <a href="<?= $dashboardUrl ?>" class="btn-hero-primary">
                            <i class="bi bi-speedometer2"></i>
                            Aller au dashboard
                        </a>
                        <a href="/daniel/project/formations.php" class="btn-hero-outline">
                            <i class="bi bi-grid-3x3-gap"></i>
                            Explorer les domaines
                        </a>
                    <?php else: ?>
                        <a href="/daniel/project/register.php" class="btn-hero-primary">
                            <i class="bi bi-rocket-takeoff-fill"></i>
                            Commencer gratuitement
                        </a>
                        <a href="/daniel/project/login.php" class="btn-hero-outline">
                            <i class="bi bi-box-arrow-in-right"></i>
                            Se connecter
                        </a>
                    <?php endif; ?>
                </div>

                <div class="hero-stats">
                    <div class="hero-stat">
                        <strong><span class="count" data-target="<?= $nb_formations ?>">0</span>+</strong>
                        <small>Formations</small>
                    </div>
                    <div class="hero-stat">
                        <strong><span class="count" data-target="<?= $nb_apprenants ?>">0</span>+</strong>
                        <small>Apprenants</small>
                    </div>
                    <div class="hero-stat">
                        <strong><span class="count" data-target="<?= $nb_inscrits ?>">0</span>+</strong>
                        <small>Inscriptions</small>
                    </div>
                    <div class="hero-stat">
                        <strong>98<span style="font-size:1.5rem;">%</span></strong>
                        <small>Satisfaction</small>
                    </div>
                </div>
            </div>

            <!-- Mini dashboard flottant -->
            <div class="col-lg-5 d-none d-lg-block hero-visual">
                <div class="hero-card-float">
                    <div class="d-flex align-items-center justify-content-between mb-4">
                        <div>
                            <div style="font-size:0.72rem;color:rgba(255,255,255,0.4);text-transform:uppercase;letter-spacing:1px;">Tableau de bord</div>
                            <div style="font-weight:700;color:#fff;font-size:1rem;margin-top:2px;">Espace Apprenant</div>
                        </div>
                        <div style="width:36px;height:36px;border-radius:10px;background:rgba(78,154,241,0.2);display:flex;align-items:center;justify-content:center;color:var(--blue);">
                            <i class="bi bi-person"></i>
                        </div>
                    </div>

                    <div class="row g-2 mb-3">
                        <div class="col-4">
                            <div class="mini-stat">
                                <strong><?= $nb_formations ?></strong>
                                <small>Formations</small>
                            </div>
                        </div>
                        <div class="col-4">
                            <div class="mini-stat">
                                <strong><?= $nb_apprenants ?></strong>
                                <small>Apprenants</small>
                            </div>
                        </div>
                        <div class="col-4">
                            <div class="mini-stat">
                                <strong>98%</strong>
                                <small>Satisfaits</small>
                            </div>
                        </div>
                    </div>

                    <div style="font-size:0.75rem;color:rgba(255,255,255,0.4);margin-bottom:8px;">Progression mensuelle</div>
                    <div class="mini-chart-bar">
                        <div class="bar" style="height:40%;animation-delay:0.1s;"></div>
                        <div class="bar" style="height:60%;animation-delay:0.2s;"></div>
                        <div class="bar" style="height:45%;animation-delay:0.3s;"></div>
                        <div class="bar" style="height:75%;animation-delay:0.4s;"></div>
                        <div class="bar" style="height:55%;animation-delay:0.5s;"></div>
                        <div class="bar" style="height:85%;animation-delay:0.6s;"></div>
                        <div class="bar" style="height:70%;animation-delay:0.7s;"></div>
                    </div>

                    <div style="margin-top:16px;">
                        <div style="font-size:0.75rem;color:rgba(255,255,255,0.4);margin-bottom:6px;">Formation en cours</div>
                        <div style="font-size:0.85rem;color:#fff;font-weight:500;margin-bottom:8px;">Développement Web PHP</div>
                        <div class="progress-bar-custom">
                            <div class="progress-fill" style="width:68%;"></div>
                        </div>
                        <div style="font-size:0.72rem;color:rgba(255,255,255,0.4);text-align:right;">68% complété</div>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <div class="scroll-indicator">
        <span>Découvrir</span>
        <i class="bi bi-chevron-down"></i>
    </div>
</section>


<!-- FEATURES -->
<section class="section-features" id="features">
    <div class="container">
        <div class="row align-items-center mb-5">
            <div class="col-lg-6 reveal">
                <span class="section-label">Fonctionnalités</span>
                <h2 class="section-title">Tout ce dont vous avez besoin<br>pour apprendre efficacement</h2>
            </div>
            <div class="col-lg-6 reveal reveal-delay-1">
                <p class="section-sub">
                    Une plateforme complète pensée pour les apprenants et les administrateurs.
                    Gérez, suivez, et progressez — tout en un seul endroit.
                </p>
            </div>
        </div>

        <div class="row g-4">
            <div class="col-md-6 col-lg-3 reveal">
                <div class="feature-card">
                    <div class="feature-icon-box fi-blue">
                        <i class="bi bi-graph-up-arrow"></i>
                    </div>
                    <h5>Suivi de progression</h5>
                    <p>Tableaux de bord interactifs avec graphiques Chart.js pour visualiser vos avancées en temps réel.</p>
                </div>
            </div>
            <div class="col-md-6 col-lg-3 reveal reveal-delay-1">
                <div class="feature-card">
                    <div class="feature-icon-box fi-green">
                        <i class="bi bi-journal-bookmark-fill"></i>
                    </div>
                    <h5>Catalogue de formations</h5>
                    <p>Recherche et filtres avancés pour trouver rapidement la formation adaptée à vos objectifs.</p>
                </div>
            </div>
            <div class="col-md-6 col-lg-3 reveal reveal-delay-2">
                <div class="feature-card">
                    <div class="feature-icon-box fi-purple">
                        <i class="bi bi-folder2-open"></i>
                    </div>
                    <h5>Ressources pédagogiques</h5>
                    <p>Accédez et téléchargez vos supports de cours : PDF, vidéos et documents en toute simplicité.</p>
                </div>
            </div>
            <div class="col-md-6 col-lg-3 reveal reveal-delay-3">
                <div class="feature-card">
                    <div class="feature-icon-box fi-orange">
                        <i class="bi bi-bell-fill"></i>
                    </div>
                    <h5>Notifications</h5>
                    <p>Recevez en temps réel les messages et annonces importantes de votre administration.</p>
                </div>
            </div>
        </div>
    </div>
</section>


<!-- HOW IT WORKS -->
<section class="section-how" id="how">
    <div class="container">
        <div class="row align-items-center g-5">
            <div class="col-lg-5 reveal">
                <span class="section-label" style="color:var(--blue);">En 3 étapes simples</span>
                <h2 class="section-title">Comment ça marche ?</h2>
                <p class="section-sub mb-0">
                    Démarrez votre parcours de formation en quelques minutes seulement.
                </p>

                <div class="step-line mt-4">
                    <div class="step-item">
                        <div class="step-number">01</div>
                        <div>
                            <h5>Créez votre compte</h5>
                            <p>Inscrivez-vous gratuitement avec votre email et commencez immédiatement.</p>
                        </div>
                    </div>
                    <div class="step-item">
                        <div class="step-number">02</div>
                        <div>
                            <h5>Choisissez une formation</h5>
                            <p>Parcourez le catalogue, filtrez par durée ou titre, et inscrivez-vous en un clic.</p>
                        </div>
                    </div>
                    <div class="step-item">
                        <div class="step-number">03</div>
                        <div>
                            <h5>Apprenez et progressez</h5>
                            <p>Accédez aux ressources, suivez votre progression sur le tableau de bord.</p>
                        </div>
                    </div>
                </div>
            </div>

            <div class="col-lg-7 reveal reveal-delay-1">
                <div class="dashboard-preview">
                    <div class="preview-bar">
                        <div class="dot-red"></div>
                        <div class="dot-yellow"></div>
                        <div class="dot-green"></div>
                        <span style="font-size:0.72rem;color:rgba(255,255,255,0.3);margin-left:10px;">dashboard.php — CFTP-L2C</span>
                    </div>
                    <div class="preview-body">
                        <div class="row g-2 mb-3">
                            <div class="col-3"><div class="mini-stat"><strong><?= $nb_formations ?></strong><small>Formations</small></div></div>
                            <div class="col-3"><div class="mini-stat"><strong><?= $nb_apprenants ?></strong><small>Apprenants</small></div></div>
                            <div class="col-3"><div class="mini-stat"><strong><?= $nb_inscrits ?></strong><small>Inscrits</small></div></div>
                            <div class="col-3"><div class="mini-stat"><strong>98%</strong><small>Satisfaits</small></div></div>
                        </div>
                        <div style="font-size:0.72rem;color:rgba(255,255,255,0.35);margin-bottom:8px;">Inscriptions par mois</div>
                        <div class="mini-chart-bar" style="height:110px;">
                            <div class="bar" style="height:35%;animation-delay:0.0s;"></div>
                            <div class="bar" style="height:55%;animation-delay:0.1s;"></div>
                            <div class="bar" style="height:42%;animation-delay:0.2s;"></div>
                            <div class="bar" style="height:70%;animation-delay:0.3s;"></div>
                            <div class="bar" style="height:60%;animation-delay:0.4s;"></div>
                            <div class="bar" style="height:88%;animation-delay:0.5s;"></div>
                        </div>
                        <div class="row g-2 mt-2">
                            <?php foreach ($formations_apercu as $idx => $f): ?>
                            <div class="col-12">
                                <div style="background:rgba(255,255,255,0.04);border-radius:8px;padding:10px 14px;display:flex;align-items:center;justify-content:space-between;border:1px solid rgba(255,255,255,0.06);">
                                    <span style="font-size:0.78rem;color:rgba(255,255,255,0.7);font-weight:500;"><?= htmlspecialchars($f['titre']) ?></span>
                                    <span style="font-size:0.68rem;background:rgba(78,154,241,0.15);color:var(--blue);padding:2px 8px;border-radius:999px;"><?= $f['duree'] ?>h</span>
                                </div>
                            </div>
                            <?php endforeach; ?>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>
</section>


<!-- FORMATIONS APERÇU -->
<section class="section-formations" id="formations">
    <div class="container">
        <div class="row align-items-center g-4">
            <div class="col-lg-7 reveal">
                <span class="section-label">Nos domaines</span>
                <h2 class="section-title mb-3">Découvrez nos formations par domaine</h2>
                <p class="section-sub mb-4">
                    Nous avons préparé une page dédiée, plus claire et plus élégante, pour explorer
                    tous les domaines, filtrer les formations et trouver rapidement ce qui vous correspond.
                </p>
                <div class="d-flex gap-3 flex-wrap">
                    <a href="/daniel/project/formations.php" class="btn-hero-primary">
                        <i class="bi bi-grid-3x3-gap-fill"></i>
                        Voir tous les domaines
                    </a>
                    <?php if (!$isLoggedIn): ?>
                    <a href="/daniel/project/register.php" class="btn-hero-outline" style="border-color:#dbe5f1;color:#23344a;">
                        <i class="bi bi-person-plus-fill"></i>
                        Créer un compte
                    </a>
                    <?php endif; ?>
                </div>
            </div>
            <div class="col-lg-5 reveal reveal-delay-1">
                <div class="formation-card" style="background:linear-gradient(145deg,#0f1f33,#172b45);border:none;color:#fff;">
                    <div class="formation-tag" style="background:rgba(78,154,241,0.22);color:#9cc8ff;">Vue d'ensemble</div>
                    <h5 style="color:#fff;"><?= $nb_formations ?> formations disponibles</h5>
                    <p style="color:rgba(255,255,255,0.72);">
                        <?= $nb_domaines > 0 ? $nb_domaines : 1 ?> domaine(s) organisé(s), avec des filtres intelligents
                        par domaine, niveau et durée.
                    </p>
                    <?php if (!empty($domaines_all)): ?>
                    <div class="d-flex flex-wrap gap-2 mt-2">
                        <?php foreach (array_slice($domaines_all, 0, 5) as $d): ?>
                        <span class="badge-status" style="background:rgba(255,255,255,0.12);color:#d9e7ff;"><?= htmlspecialchars($d) ?></span>
                        <?php endforeach; ?>
                    </div>
                    <?php endif; ?>
                </div>
            </div>
        </div>
        <?php if (!empty($domain_showcase)): ?>
        <?php $carousel_chunks = array_chunk($domain_showcase, 3); ?>
        <div class="position-relative mt-5" style="padding: 0 12px 60px;">
            <div id="domainesCarousel"
                 class="carousel slide carousel-domain">

                <!-- Slides -->
                <div class="carousel-inner">
                    <?php foreach ($carousel_chunks as $ci => $chunk): ?>
                    <div class="carousel-item <?= $ci === 0 ? 'active' : '' ?>">
                        <div class="row g-3">
                            <?php foreach ($chunk as $row):
                                $cat = $row['categorie'];
                                $img = resolve_domain_image_url($cat, $domainesMeta);
                            ?>
                            <div class="col-12 col-sm-6 col-lg-4">
                                <a href="/daniel/project/formations.php?domaine=<?= urlencode($cat) ?>" class="domain-card">
                                    <img src="<?= htmlspecialchars($img) ?>" alt="<?= htmlspecialchars($cat) ?>" loading="lazy">
                                    <div class="domain-card-overlay">
                                        <h6><?= htmlspecialchars($cat) ?></h6>
                                        <span class="badge-count">
                                            <i class="bi bi-collection-fill"></i>
                                            <?= (int)$row['total'] ?> formation(s)
                                        </span>
                                    </div>
                                </a>
                            </div>
                            <?php endforeach; ?>
                        </div>
                    </div>
                    <?php endforeach; ?>
                </div>

                <!-- Flèche gauche -->
                <button class="carousel-control-prev" type="button"
                        data-bs-target="#domainesCarousel" data-bs-slide="prev">
                    <span class="carousel-control-prev-icon" aria-hidden="true"></span>
                    <span class="visually-hidden">Précédent</span>
                </button>

                <!-- Flèche droite -->
                <button class="carousel-control-next" type="button"
                        data-bs-target="#domainesCarousel" data-bs-slide="next">
                    <span class="carousel-control-next-icon" aria-hidden="true"></span>
                    <span class="visually-hidden">Suivant</span>
                </button>

                <!-- Indicateurs -->
                <div class="carousel-indicators">
                    <?php foreach ($carousel_chunks as $ci => $chunk): ?>
                    <button type="button"
                            data-bs-target="#domainesCarousel"
                            data-bs-slide-to="<?= $ci ?>"
                            <?= $ci === 0 ? 'class="active" aria-current="true"' : '' ?>
                            aria-label="Slide <?= $ci + 1 ?>"></button>
                    <?php endforeach; ?>
                </div>
            </div>
        </div>
        <?php endif; ?>
    </div>
</section>


<!-- STATS -->
<section class="section-stats">
    <div class="container">
        <div class="d-flex align-items-center justify-content-center flex-wrap gap-5">
            <div class="stat-counter text-center reveal">
                <strong><?= $nb_formations ?>+</strong>
                <span>Formations disponibles</span>
            </div>
            <div class="stat-divider"></div>
            <div class="stat-counter text-center reveal reveal-delay-1">
                <strong><?= $nb_apprenants ?>+</strong>
                <span>Apprenants inscrits</span>
            </div>
            <div class="stat-divider"></div>
            <div class="stat-counter text-center reveal reveal-delay-2">
                <strong><?= $nb_inscrits ?>+</strong>
                <span>Inscriptions actives</span>
            </div>
            <div class="stat-divider"></div>
            <div class="stat-counter text-center reveal reveal-delay-3">
                <strong>98%</strong>
                <span>Taux de satisfaction</span>
            </div>
        </div>
    </div>
</section>


<!-- LES AVIS -->
<section class="section-testimonials" id="testimonials">
    <div class="container">
        <div class="text-center mb-5 reveal">
            <span class="section-label">Témoignages</span>
            <h2 class="section-title">Ce que disent nos apprenants</h2>
            <p class="section-sub mx-auto">
                Des milliers d'apprenants font confiance à CFTP-L2C pour développer leurs compétences.
            </p>
        </div>

        <div class="row g-4">
            <div class="col-md-4 reveal">
                <div class="testimonial-card">
                    <div class="quote-icon">"</div>
                    <div class="stars">★★★★★</div>
                    <p>"La plateforme est vraiment intuitive. J'ai pu m'inscrire à 3 formations et suivre ma progression facilement. Le tableau de bord est très bien fait."</p>
                    <div class="testimonial-author">
                        <div class="author-avatar" style="background:linear-gradient(135deg,#4e9af1,#2471d9);">KD</div>
                        <div>
                            <div class="author-name">Koffi Dossou</div>
                            <div class="author-role">Apprenant en développement web</div>
                        </div>
                    </div>
                </div>
            </div>
            <div class="col-md-4 reveal reveal-delay-1">
                <div class="testimonial-card">
                    <div class="quote-icon">"</div>
                    <div class="stars">★★★★★</div>
                    <p>"J'apprécie beaucoup la possibilité de télécharger les ressources directement. Les cours sont bien organisés et les notifications admin sont très utiles."</p>
                    <div class="testimonial-author">
                        <div class="author-avatar" style="background:linear-gradient(135deg,#27ae60,#1e8449);">AM</div>
                        <div>
                            <div class="author-name">Aminata Maïga</div>
                            <div class="author-role">Apprenante en design</div>
                        </div>
                    </div>
                </div>
            </div>
            <div class="col-md-4 reveal reveal-delay-2">
                <div class="testimonial-card">
                    <div class="quote-icon">"</div>
                    <div class="stars">★★★★☆</div>
                    <p>"Une interface propre et moderne. La recherche et les filtres de formations sont très pratiques. Je retrouve facilement ce que je cherche."</p>
                    <div class="testimonial-author">
                        <div class="author-avatar" style="background:linear-gradient(135deg,#7c3aed,#5b21b6);">YS</div>
                        <div>
                            <div class="author-name">Yves Sègla</div>
                            <div class="author-role">Apprenant en marketing</div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>
</section>


<!-- CTA -->
<section class="section-cta">
    <div class="container text-center" style="position:relative;z-index:2;">
        <div class="reveal">
            <span class="section-label" style="color:var(--blue);">Rejoignez-nous</span>
            <h2>Prêt à commencer<br>votre formation ?</h2>
            <p>Créez votre compte gratuitement et accédez à toutes les formations dès aujourd'hui.</p>
            <div class="d-flex gap-3 justify-content-center flex-wrap">
                <?php if ($isLoggedIn): ?>
                    <a href="<?= $dashboardUrl ?>" class="btn-hero-primary">
                        <i class="bi bi-speedometer2"></i>
                        Ouvrir mon dashboard
                    </a>
                <?php else: ?>
                    <a href="/daniel/project/register.php" class="btn-hero-primary">
                        <i class="bi bi-person-plus-fill"></i>
                        Créer mon compte
                    </a>
                    <a href="/daniel/project/login.php" class="btn-hero-outline">
                        <i class="bi bi-box-arrow-in-right"></i>
                        Se connecter
                    </a>
                <?php endif; ?>
            </div>
        </div>
    </div>
</section>


<!-- FOOTER -->
<footer>
    <div class="container">
        <div class="row g-4">
            <!-- Colonne Brand -->
            <div class="col-lg-4">
                <div class="footer-brand">
                    <img src="<?= htmlspecialchars($siteLogo) ?>" alt="Logo CFTP-L2C" class="footer-brand-logo">
                    <span>CFTP</span>-L2C
                </div>
                <p class="footer-desc">
                    Plateforme e-learning professionnelle, simple et efficace.
                </p>
                <div class="footer-social">
                    <a href="#" class="social-btn social-fb" aria-label="Facebook"><i class="bi bi-facebook"></i></a>
                    <a href="#" class="social-btn social-x" aria-label="X"><i class="bi bi-twitter-x"></i></a>
                    <a href="#" class="social-btn social-in" aria-label="LinkedIn"><i class="bi bi-linkedin"></i></a>
                    <a href="https://wa.me/+2290167960108" class="social-btn social-wa" aria-label="WhatsApp"><i class="bi bi-whatsapp"></i></a>
                    <a href="#" class="social-btn social-tt" aria-label="TikTok"><i class="bi bi-tiktok"></i></a>
                </div>
            </div>

            <!-- Liens plateforme -->
            <div class="col-sm-4 col-lg-2">
                <div class="footer-title">Plateforme</div>
                <ul class="footer-links">
                    <li><a href="#features">Fonctionnalités</a></li>
                    <li><a href="/daniel/project/formations.php">Formations</a></li>
                    <li><a href="/daniel/project/register.php">S'inscrire</a></li>
                    <li><a href="/daniel/project/login.php">Connexion</a></li>
                </ul>
            </div>

            <!-- Contact -->
            <div class="col-sm-8 col-lg-6">
                <div class="footer-title">Contact</div>
                <div class="footer-contact-item">
                    <i class="bi bi-envelope-fill"></i>
                    <span>contact@cftp-l2c.com</span>
                </div>
                <div class="footer-contact-item">
                    <i class="bi bi-telephone-fill"></i>
                    <span>+229 0167960108</span>
                </div>
                <div class="footer-contact-item">
                    <i class="bi bi-geo-alt-fill"></i>
                    <span>CFTP-L2C, Bénin — Kindonou, premier immeuble après la pharmacie Kindonou</span>
                </div>
                <div class="footer-contact-item">
                    <i class="bi bi-clock-fill"></i>
                    <span>Heure d'ouverture : Lun – Ven, 08h00 – 17h00</span>
                </div>
            </div>
        </div>

        <div class="footer-bottom">
            <span>© <?= date('Y') ?> CFTP-L2C — Tous droits réservés</span>
            <div class="tech-badge">
                <span class="tech-tag">PHP 8</span>
                <span class="tech-tag">MySQL</span>
                <span class="tech-tag">Bootstrap 5</span>
                <span class="tech-tag">Chart.js</span>
            </div>
        </div>
    </div>
</footer>


<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
<script>
// Carrousel domaines : autoplay continu en boucle
document.addEventListener('DOMContentLoaded', function () {
    const carouselEl = document.getElementById('domainesCarousel');
    if (carouselEl) {
        const carousel = new bootstrap.Carousel(carouselEl, {
            interval : 1700,
            ride     : true,
            wrap     : true,
            pause    : false
        });
        carousel.cycle();

        carouselEl.addEventListener('slid.bs.carousel', function () {
            carousel.cycle();
        });
    }
});

// Navbar scroll
const nav = document.getElementById('mainNav');
window.addEventListener('scroll', () => {
    nav.classList.toggle('scrolled', window.scrollY > 40);
});

// Burger menu
function toggleMenu() {
    const links = document.getElementById('navLinks');
    const cta   = document.getElementById('navCta');
    const icon  = document.getElementById('burgerIcon');
    const open  = links.classList.toggle('open');
    cta.classList.toggle('open', open);
    icon.className = open ? 'bi bi-x-lg' : 'bi bi-list';
}

window.addEventListener('resize', () => {
    if (window.innerWidth > 992) {
        const links = document.getElementById('navLinks');
        const cta   = document.getElementById('navCta');
        const icon  = document.getElementById('burgerIcon');
        links.classList.remove('open');
        cta.classList.remove('open');
        icon.className = 'bi bi-list';
    }
});

document.querySelectorAll('#navLinks a, #navCta a').forEach((a) => {
    a.addEventListener('click', () => {
        if (window.innerWidth <= 992) {
            const links = document.getElementById('navLinks');
            const cta   = document.getElementById('navCta');
            const icon  = document.getElementById('burgerIcon');
            links.classList.remove('open');
            cta.classList.remove('open');
            icon.className = 'bi bi-list';
        }
    });
});

// Scroll reveal
const revealEls = document.querySelectorAll('.reveal');
const observer  = new IntersectionObserver((entries) => {
    entries.forEach(e => {
        if (e.isIntersecting) {
            e.target.classList.add('visible');
            observer.unobserve(e.target);
        }
    });
}, { threshold: 0.12 });

revealEls.forEach(el => observer.observe(el));

// Counter animation
const counters = document.querySelectorAll('.count');
const counterObserver = new IntersectionObserver((entries) => {
    entries.forEach(entry => {
        if (!entry.isIntersecting) return;
        const el     = entry.target;
        const target = parseInt(el.dataset.target) || 0;
        const dur    = 1600;
        const step   = Math.max(1, Math.floor(target / (dur / 16)));
        let current  = 0;

        const timer = setInterval(() => {
            current = Math.min(current + step, target);
            el.textContent = current;
            if (current >= target) clearInterval(timer);
        }, 16);

        counterObserver.unobserve(el);
    });
}, { threshold: 0.5 });

counters.forEach(c => counterObserver.observe(c));

// Hero video playlist
const heroVideo = document.getElementById('heroVideo');
if (heroVideo) {
    const playlist = [
        { src: '/daniel/project/assets/videos/hero.mp4', rate: 1.0 },
        { src: '/daniel/project/assets/videos/formation.mp4', rate: 1.25 }
    ];
    let currentIndex = 0;

    function playVideo(index) {
        currentIndex = index % playlist.length;
        heroVideo.src = playlist[currentIndex].src;
        heroVideo.playbackRate = playlist[currentIndex].rate;
        heroVideo.load();
        heroVideo.play().catch(() => {});
    }

    heroVideo.addEventListener('ended', () => {
        playVideo((currentIndex + 1) % playlist.length);
    });

    heroVideo.addEventListener('loadedmetadata', () => {
        heroVideo.playbackRate = playlist[currentIndex].rate;
    });

    playVideo(0);
}
</script>
</body>
</html>
