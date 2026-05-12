<?php
require_once __DIR__ . '/../config/security.php';
// Récupère la page courante pour marquer le lien actif
$page_actuelle = basename($_SERVER['PHP_SELF'], '.php');
?>
<div class="sidebar" id="sidebar">
    <div class="sidebar-brand">
        <a href="/daniel/project/index.php" class="sidebar-brand-link">
            <h5><span>CFTP</span>-L2C</h5>
            <small style="color:rgba(255,255,255,0.35);font-size:0.72rem;">Espace Administration</small>
        </a>
    </div>

    <nav class="sidebar-nav">
        <div class="nav-section">Principal</div>
        <a href="/daniel/project/admin/dashboard.php" class="nav-link <?= $page_actuelle == 'dashboard' ? 'active' : '' ?>">
            <i class="bi bi-speedometer2"></i> Tableau de bord
        </a>

        <div class="nav-section">Gestion</div>
        <a href="/daniel/project/admin/users.php" class="nav-link <?= $page_actuelle == 'users' ? 'active' : '' ?>">
            <i class="bi bi-people"></i> Utilisateurs
        </a>
        <a href="/daniel/project/admin/formations.php" class="nav-link <?= $page_actuelle == 'formations' ? 'active' : '' ?>">
            <i class="bi bi-journal-bookmark"></i> Formations
        </a>
        <a href="/daniel/project/admin/modules.php" class="nav-link <?= $page_actuelle == 'modules' ? 'active' : '' ?>">
            <i class="bi bi-collection-play"></i> Modules & Vidéos
        </a>
        <a href="/daniel/project/admin/ressources.php" class="nav-link <?= $page_actuelle == 'ressources' ? 'active' : '' ?>">
            <i class="bi bi-folder2-open"></i> Ressources
        </a>
        <a href="/daniel/project/admin/inscriptions.php" class="nav-link <?= $page_actuelle == 'inscriptions' ? 'active' : '' ?>">
            <i class="bi bi-clipboard-check"></i> Inscriptions
        </a>

        <div class="nav-section">Autres</div>
        <a href="/daniel/project/admin/notifications.php" class="nav-link <?= $page_actuelle == 'notifications' ? 'active' : '' ?>">
            <i class="bi bi-bell"></i> Notifications
        </a>
    </nav>

    <div class="sidebar-footer">
        <div class="user-info">
            <div class="user-avatar"><?= strtoupper(substr($_SESSION['nom'], 0, 1)) ?></div>
            <div>
                <div class="user-name"><?= htmlspecialchars($_SESSION['nom']) ?></div>
                <div class="user-role">Administrateur</div>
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
