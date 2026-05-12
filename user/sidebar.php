<?php
require_once __DIR__ . '/../config/security.php';
$page_actuelle = basename($_SERVER['PHP_SELF'], '.php');
?>
<div class="sidebar" id="sidebar">
    <div class="sidebar-brand">
        <a href="/daniel/project/index.php" class="sidebar-brand-link">
            <h5><span>CFTP</span>-L2C</h5>
            <small style="color:rgba(255,255,255,0.35);font-size:0.72rem;">Espace Apprenant</small>
        </a>
    </div>

    <nav class="sidebar-nav">
        <div class="nav-section">Principal</div>
        <a href="/daniel/project/user/dashboard.php" class="nav-link <?= $page_actuelle == 'dashboard' ? 'active' : '' ?>">
            <i class="bi bi-speedometer2"></i> Tableau de bord
        </a>

        <div class="nav-section">Formations</div>
        <a href="/daniel/project/user/formations.php" class="nav-link <?= $page_actuelle == 'formations' ? 'active' : '' ?>">
            <i class="bi bi-journal-bookmark"></i> Catalogue
        </a>
        <a href="/daniel/project/user/mes_formations.php" class="nav-link <?= $page_actuelle == 'mes_formations' ? 'active' : '' ?>">
            <i class="bi bi-bookmark-check"></i> Mes formations
        </a>
        <a href="/daniel/project/user/ressources.php" class="nav-link <?= $page_actuelle == 'ressources' ? 'active' : '' ?>">
            <i class="bi bi-folder2-open"></i> Mes ressources
        </a>

        <div class="nav-section">Compte</div>
        <a href="/daniel/project/user/profil.php" class="nav-link <?= $page_actuelle == 'profil' ? 'active' : '' ?>">
            <i class="bi bi-person-circle"></i> Mon profil
        </a>
        <a href="/daniel/project/user/dashboard.php#notifications" class="nav-link">
            <i class="bi bi-bell"></i> Notifications
        </a>
    </nav>

    <div class="sidebar-footer">
        <div class="user-info">
            <div class="user-avatar"><?= strtoupper(substr($_SESSION['nom'], 0, 1)) ?></div>
            <div>
                <div class="user-name"><?= htmlspecialchars($_SESSION['nom']) ?></div>
                <div class="user-role">Apprenant</div>
            </div>
        </div>
        <form method="POST" action="/daniel/project/logout.php">
            <?= csrf_input() ?>
            <button type="submit" class="btn btn-outline-light btn-sm w-100">
                <i class="bi bi-box-arrow-left me-1"></i> Déconnexion
            </button>
        </form>
    </div>
</div>
