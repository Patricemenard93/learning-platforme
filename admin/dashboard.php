<?php
require_once '../config/security.php';
require_once '../config/db.php';
require_once '../config/domaines.php';

require_role('admin');
$welcomeBanner = flash_get('welcome_banner');
$subtitleText = $welcomeBanner ?: 'Vue d\'ensemble de la plateforme';

// Statistiques globales
$total_users      = $pdo->query("SELECT COUNT(*) FROM users WHERE role = 'user'")->fetchColumn();
$total_formations = $pdo->query("SELECT COUNT(*) FROM formations")->fetchColumn();
$total_inscrits   = $pdo->query("SELECT COUNT(*) FROM inscriptions")->fetchColumn();
$total_termines   = $pdo->query("SELECT COUNT(*) FROM inscriptions WHERE statut = 'termine'")->fetchColumn();

// Derniers inscrits 
$derniers = $pdo->query("
    SELECT u.nom, u.email, i.date, f.titre
    FROM inscriptions i
    JOIN users u ON u.id = i.user_id
    JOIN formations f ON f.id = i.formation_id
    ORDER BY i.date DESC
    LIMIT 5
")->fetchAll();

// Données pour le graphique 
$stats_mois = $pdo->query("
    SELECT DATE_FORMAT(date, '%b %Y') as mois, COUNT(*) as total
    FROM inscriptions
    WHERE date >= DATE_SUB(CURDATE(), INTERVAL 6 MONTH)
    GROUP BY DATE_FORMAT(date, '%Y-%m'), DATE_FORMAT(date, '%b %Y')
    ORDER BY DATE_FORMAT(date, '%Y-%m') ASC
")->fetchAll();

$labels_mois = array_column($stats_mois, 'mois');
$data_mois   = array_column($stats_mois, 'total');

// Données pour le graphique 
$stats_formations = $pdo->query("
    SELECT f.titre, COUNT(i.id) as total
    FROM formations f
    LEFT JOIN inscriptions i ON i.formation_id = f.id
    GROUP BY f.id, f.titre
    ORDER BY total DESC
    LIMIT 5
")->fetchAll();

$labels_form = array_column($stats_formations, 'titre');
$data_form   = array_column($stats_formations, 'total');

// Données pour le 3e graphique
$stats_statuts = $pdo->query("
    SELECT f.titre,
        SUM(CASE WHEN i.statut = 'en_cours' THEN 1 ELSE 0 END) as en_cours,
        SUM(CASE WHEN i.statut = 'termine' THEN 1 ELSE 0 END) as termines
    FROM formations f
    JOIN inscriptions i ON i.formation_id = f.id
    GROUP BY f.id, f.titre
    ORDER BY (SUM(CASE WHEN i.statut = 'en_cours' THEN 1 ELSE 0 END) + SUM(CASE WHEN i.statut = 'termine' THEN 1 ELSE 0 END)) DESC
    LIMIT 6
")->fetchAll();

$labels_statuts  = array_column($stats_statuts, 'titre');
$data_en_cours   = array_column($stats_statuts, 'en_cours');
$data_termines_f = array_column($stats_statuts, 'termines');

$domainesMeta = domaines_meta($pdo);
$domainesPopular = [];
if (has_column($pdo, 'formations', 'categorie')) {
    $domainesPopular = $pdo->query("
        SELECT f.categorie, COUNT(i.id) AS total
        FROM formations f
        LEFT JOIN inscriptions i ON i.formation_id = f.id
        WHERE f.categorie IS NOT NULL AND f.categorie <> ''
        GROUP BY f.categorie
        ORDER BY total DESC, f.categorie ASC
        LIMIT 6
    ")->fetchAll();
}
$labels_domaines_pop = array_column($domainesPopular, 'categorie');
$data_domaines_pop = array_map('intval', array_column($domainesPopular, 'total'));
if (empty($data_domaines_pop) && !empty($labels_domaines_pop)) {
    $data_domaines_pop = array_fill(0, count($labels_domaines_pop), 0);
}
$data_domaines_pop_cumul = [];
$running = 0;
foreach ($data_domaines_pop as $v) {
    $running += (int)$v;
    $data_domaines_pop_cumul[] = $running;
}
?>
<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Dashboard — Admin CFTP-L2C</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.0/font/bootstrap-icons.css" rel="stylesheet">
    <link href="/daniel/project/assets/css/style.css" rel="stylesheet">
    <style>
    </style>
</head>
<body>

<?php include '../admin/sidebar.php'; ?>

<div class="main-content">
    <div class="topbar">
        <div class="d-flex align-items-center gap-3">
            <button class="sidebar-toggle" onclick="toggleSidebar()">
                <i class="bi bi-list"></i>
            </button>
            <h6 class="mb-0">Tableau de bord</h6>
        </div>
        <span class="text-muted" style="font-size:0.82rem;">
            <i class="bi bi-calendar3 me-1"></i><?= date('d/m/Y') ?>
        </span>
    </div>

    <div class="page-body">
        <div class="page-title">Bonjour, <?= htmlspecialchars($_SESSION['nom']) ?> 👋</div>
        <div class="page-subtitle"><?= htmlspecialchars($subtitleText) ?></div>

        <!-- Cartes statistiques -->
        <div class="row g-3 mb-4">
            <div class="col-sm-6 col-xl-3">
                <div class="stat-card">
                    <div class="stat-icon blue"><i class="bi bi-people"></i></div>
                    <div>
                        <div class="stat-value"><?= $total_users ?></div>
                        <div class="stat-label">Apprenants</div>
                    </div>
                </div>
            </div>
            <div class="col-sm-6 col-xl-3">
                <div class="stat-card">
                    <div class="stat-icon green"><i class="bi bi-journal-bookmark"></i></div>
                    <div>
                        <div class="stat-value"><?= $total_formations ?></div>
                        <div class="stat-label">Formations</div>
                    </div>
                </div>
            </div>
            <div class="col-sm-6 col-xl-3">
                <div class="stat-card">
                    <div class="stat-icon orange"><i class="bi bi-clipboard-check"></i></div>
                    <div>
                        <div class="stat-value"><?= $total_inscrits ?></div>
                        <div class="stat-label">Inscriptions</div>
                    </div>
                </div>
            </div>
            <div class="col-sm-6 col-xl-3">
                <div class="stat-card">
                    <div class="stat-icon purple"><i class="bi bi-patch-check"></i></div>
                    <div>
                        <div class="stat-value"><?= $total_termines ?></div>
                        <div class="stat-label">Terminées</div>
                    </div>
                </div>
            </div>
        </div>

        <!-- Graphiques -->
        <div class="row g-3 mb-3">
            <!-- Chart 1 : Area line — évolution inscriptions -->
            <div class="col-lg-7">
                <div class="card h-100">
                    <div class="card-header d-flex align-items-center justify-content-between">
                        <div>
                            <span style="font-weight:600;color:#1a2332;">
                                <i class="bi bi-graph-up-arrow me-2 text-primary"></i>Évolution des inscriptions
                            </span>
                            <div style="font-size:0.75rem;color:#95a5a6;margin-top:2px;">6 derniers mois</div>
                        </div>
                        <span class="badge-status badge-user"><?= array_sum($data_mois ?: [0]) ?> total</span>
                    </div>
                    <div class="card-body">
                        <div style="position:relative;height:280px;">
                            <canvas id="chartInscriptions"></canvas>
                        </div>
                    </div>
                </div>
            </div>
            <!-- Chart 2 : Doughnut — formations populaires -->
            <div class="col-lg-5">
                <div class="card h-100">
                    <div class="card-header">
                        <span style="font-weight:600;color:#1a2332;">
                            <i class="bi bi-pie-chart me-2 text-primary"></i>Formations populaires
                        </span>
                        <div style="font-size:0.75rem;color:#95a5a6;margin-top:2px;">Par nombre d'inscrits</div>
                    </div>
                    <div class="card-body">
                        <div style="position:relative;height:280px;">
                            <canvas id="chartFormations"></canvas>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <!-- Chart 3 : Stacked bar — statuts par formation -->
        <?php if (!empty($labels_statuts)): ?>
        <div class="row g-3 mb-3">
            <div class="col-12">
                <div class="card">
                    <div class="card-header d-flex align-items-center justify-content-between">
                        <div>
                            <span style="font-weight:600;color:#1a2332;">
                                <i class="bi bi-bar-chart-steps me-2 text-primary"></i>Avancement par formation
                            </span>
                            <div style="font-size:0.75rem;color:#95a5a6;margin-top:2px;">En cours vs Terminées</div>
                        </div>
                        <div class="d-flex gap-3" style="font-size:0.78rem;">
                            <span><span style="display:inline-block;width:10px;height:10px;border-radius:2px;background:#e67e22;margin-right:5px;"></span>En cours</span>
                            <span><span style="display:inline-block;width:10px;height:10px;border-radius:2px;background:#27ae60;margin-right:5px;"></span>Terminées</span>
                        </div>
                    </div>
                    <div class="card-body">
                        <div style="position:relative;height:220px;">
                            <canvas id="chartStatuts"></canvas>
                        </div>
                    </div>
                </div>
            </div>
        </div>
        <?php endif; ?>

        <!-- Dernières inscriptions -->
        <?php if (!empty($domainesPopular)): ?>
        <div class="card mb-3">
            <div class="card-header d-flex align-items-center justify-content-between">
                <span><i class="bi bi-bar-chart-line me-2 text-primary"></i>Domaines populaires</span>
                <a href="/daniel/project/admin/formations.php" class="btn btn-sm btn-outline-primary">Gérer</a>
            </div>
            <div class="card-body">
                <div style="position:relative;height:280px;">
                    <canvas id="chartDomainesPopularAdmin"></canvas>
                </div>
            </div>
        </div>
        <?php endif; ?>

        <!-- Dernières inscriptions -->
        <div class="card">
            <div class="card-header d-flex align-items-center justify-content-between">
                <span><i class="bi bi-clock-history me-2 text-primary"></i>Dernières inscriptions</span>
                <a href="/daniel/project/admin/inscriptions.php" class="btn btn-sm btn-outline-primary">Voir tout</a>
            </div>
            <div class="card-body p-0">
                <div class="table-responsive">
                    <table class="table table-hover mb-0">
                        <thead>
                            <tr>
                                <th>Apprenant</th>
                                <th>Formation</th>
                                <th>Date</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if (empty($derniers)): ?>
                            <tr>
                                <td colspan="3" class="text-center text-muted py-4">Aucune inscription pour le moment</td>
                            </tr>
                            <?php else: ?>
                            <?php foreach ($derniers as $d): ?>
                            <tr>
                                <td>
                                    <div class="d-flex align-items-center gap-2">
                                        <div class="user-avatar" style="width:30px;height:30px;font-size:0.75rem;">
                                            <?= strtoupper(substr($d['nom'], 0, 1)) ?>
                                        </div>
                                        <div>
                                            <div style="font-weight:500;"><?= htmlspecialchars($d['nom']) ?></div>
                                            <div style="font-size:0.78rem;color:#7f8c8d;"><?= htmlspecialchars($d['email']) ?></div>
                                        </div>
                                    </div>
                                </td>
                                <td><?= htmlspecialchars($d['titre']) ?></td>
                                <td><?= date('d/m/Y', strtotime($d['date'])) ?></td>
                            </tr>
                            <?php endforeach; ?>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </div>
</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
<script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.0/dist/chart.umd.min.js"></script>
<script>
Chart.defaults.font.family = "'Segoe UI', Tahoma, Geneva, Verdana, sans-serif";

// ===== CHART 1 : Area Line — Évolution des inscriptions =====
const ctx1 = document.getElementById('chartInscriptions').getContext('2d');

const gradientBlue = ctx1.createLinearGradient(0, 0, 0, 280);
gradientBlue.addColorStop(0, 'rgba(78, 154, 241, 0.30)');
gradientBlue.addColorStop(0.6, 'rgba(78, 154, 241, 0.08)');
gradientBlue.addColorStop(1, 'rgba(78, 154, 241, 0)');

new Chart(ctx1, {
    type: 'line',
    data: {
        labels: <?= json_encode($labels_mois ?: ['Jan', 'Fév', 'Mar', 'Avr', 'Mai', 'Jun']) ?>,
        datasets: [{
            label: 'Inscriptions',
            data: <?= json_encode($data_mois ?: [0, 0, 0, 0, 0, 0]) ?>,
            borderColor: '#4e9af1',
            borderWidth: 3,
            backgroundColor: gradientBlue,
            fill: true,
            tension: 0.4,
            pointBackgroundColor: '#ffffff',
            pointBorderColor: '#4e9af1',
            pointBorderWidth: 2.5,
            pointRadius: 5,
            pointHoverRadius: 8,
            pointHoverBackgroundColor: '#4e9af1',
            pointHoverBorderColor: '#ffffff',
            pointHoverBorderWidth: 2.5
        }]
    },
    options: {
        responsive: true,
        maintainAspectRatio: false,
        interaction: { intersect: false, mode: 'index' },
        plugins: {
            legend: { display: false },
            tooltip: {
                backgroundColor: '#1a2332',
                titleColor: 'rgba(255,255,255,0.6)',
                bodyColor: '#ffffff',
                padding: { top: 10, bottom: 10, left: 14, right: 14 },
                cornerRadius: 10,
                titleFont: { size: 11 },
                bodyFont: { size: 13, weight: 'bold' },
                callbacks: {
                    label: (ctx) => `  ${ctx.parsed.y} inscription(s)`
                }
            }
        },
        scales: {
            y: {
                beginAtZero: true,
                ticks: {
                    stepSize: 1,
                    color: '#b0bec5',
                    font: { size: 11 },
                    padding: 8
                },
                grid: { color: '#f0f4f8', drawBorder: false },
                border: { display: false }
            },
            x: {
                ticks: { color: '#b0bec5', font: { size: 11 }, padding: 6 },
                grid: { display: false },
                border: { display: false }
            }
        },
        animation: { duration: 900, easing: 'easeInOutQuart' }
    }
});

// ===== CHART 2 : Doughnut avec texte centre — Formations populaires =====
const totalInscriptions = <?= array_sum($data_form ?: [0]) ?>;

const centerTextPlugin = {
    id: 'centerText',
    afterDraw(chart) {
        if (chart.canvas.id !== 'chartFormations') return;
        const { ctx, chartArea } = chart;
        const cx = chartArea.left + chartArea.width / 2;
        const cy = chartArea.top + chartArea.height / 2;
        ctx.save();
        ctx.textAlign = 'center';
        ctx.textBaseline = 'middle';
        ctx.font = 'bold 26px Segoe UI';
        ctx.fillStyle = '#1a2332';
        ctx.fillText(totalInscriptions, cx, cy - 9);
        ctx.font = '11px Segoe UI';
        ctx.fillStyle = '#95a5a6';
        ctx.letterSpacing = '0.5px';
        ctx.fillText('inscriptions', cx, cy + 13);
        ctx.restore();
    }
};

const ctx2 = document.getElementById('chartFormations').getContext('2d');
new Chart(ctx2, {
    type: 'doughnut',
    plugins: [centerTextPlugin],
    data: {
        labels: <?= json_encode($labels_form ?: ['Aucune donnée']) ?>,
        datasets: [{
            data: <?= json_encode($data_form ?: [1]) ?>,
            backgroundColor: ['#4e9af1', '#27ae60', '#e67e22', '#8e44ad', '#e74c3c'],
            borderWidth: 3,
            borderColor: '#ffffff',
            hoverOffset: 10,
            hoverBorderWidth: 0
        }]
    },
    options: {
        responsive: true,
        maintainAspectRatio: false,
        cutout: '68%',
        plugins: {
            legend: {
                position: 'bottom',
                labels: {
                    font: { size: 11 },
                    padding: 14,
                    usePointStyle: true,
                    pointStyle: 'circle',
                    color: '#4a5568'
                }
            },
            tooltip: {
                backgroundColor: '#1a2332',
                titleColor: 'rgba(255,255,255,0.6)',
                bodyColor: '#ffffff',
                padding: { top: 10, bottom: 10, left: 14, right: 14 },
                cornerRadius: 10,
                callbacks: {
                    label: (ctx) => {
                        const total = ctx.dataset.data.reduce((a, b) => a + b, 0);
                        const pct = total > 0 ? Math.round(ctx.parsed / total * 100) : 0;
                        return `  ${ctx.parsed} inscrit(s) · ${pct}%`;
                    }
                }
            }
        },
        animation: { animateRotate: true, duration: 900, easing: 'easeInOutQuart' }
    }
});

// ===== CHART 3 : Stacked Horizontal Bar — Avancement par formation =====
<?php if (!empty($labels_statuts)): ?>
const ctx3 = document.getElementById('chartStatuts').getContext('2d');
new Chart(ctx3, {
    type: 'bar',
    data: {
        labels: <?= json_encode(array_map(fn($t) => strlen($t) > 30 ? substr($t, 0, 28).'…' : $t, $labels_statuts)) ?>,
        datasets: [
            {
                label: 'En cours',
                data: <?= json_encode($data_en_cours) ?>,
                backgroundColor: 'rgba(230, 126, 34, 0.85)',
                borderRadius: { topLeft: 4, bottomLeft: 4 },
                borderSkipped: false,
            },
            {
                label: 'Terminées',
                data: <?= json_encode($data_termines_f) ?>,
                backgroundColor: 'rgba(39, 174, 96, 0.85)',
                borderRadius: { topRight: 4, bottomRight: 4 },
                borderSkipped: false,
            }
        ]
    },
    options: {
        indexAxis: 'y',
        responsive: true,
        maintainAspectRatio: false,
        interaction: { intersect: false, mode: 'index' },
        plugins: {
            legend: { display: false },
            tooltip: {
                backgroundColor: '#1a2332',
                titleColor: 'rgba(255,255,255,0.6)',
                bodyColor: '#ffffff',
                padding: { top: 10, bottom: 10, left: 14, right: 14 },
                cornerRadius: 10
            }
        },
        scales: {
            x: {
                stacked: true,
                ticks: { stepSize: 1, color: '#b0bec5', font: { size: 11 } },
                grid: { color: '#f0f4f8', drawBorder: false },
                border: { display: false }
            },
            y: {
                stacked: true,
                ticks: { color: '#4a5568', font: { size: 11 }, padding: 8 },
                grid: { display: false },
                border: { display: false }
            }
        },
        animation: { duration: 900, easing: 'easeInOutQuart' }
    }
});
<?php endif; ?>

function toggleSidebar() {
    document.getElementById('sidebar').classList.toggle('show');
}

<?php if (!empty($labels_domaines_pop)): ?>
const ctxDomainsAdmin = document.getElementById('chartDomainesPopularAdmin').getContext('2d');
new Chart(ctxDomainsAdmin, {
    type: 'bar',
    data: {
        labels: <?= json_encode($labels_domaines_pop) ?>,
        datasets: [
            {
                type: 'bar',
                label: 'Inscriptions par domaine',
                data: <?= json_encode($data_domaines_pop) ?>,
                yAxisID: 'y',
                backgroundColor: 'rgba(56, 130, 246, 0.88)',
                borderRadius: 8,
                maxBarThickness: 42
            },
            {
                type: 'line',
                label: 'Cumul inscriptions',
                data: <?= json_encode($data_domaines_pop_cumul) ?>,
                yAxisID: 'y1',
                borderColor: 'rgba(249, 115, 22, 0.95)',
                backgroundColor: 'rgba(249, 115, 22, 0.12)',
                borderWidth: 3,
                pointRadius: 4,
                pointHoverRadius: 6,
                pointBackgroundColor: '#fff',
                pointBorderColor: 'rgba(249, 115, 22, 0.95)',
                pointBorderWidth: 2,
                tension: 0.32,
                fill: false
            }
        ]
    },
    options: {
        responsive: true,
        maintainAspectRatio: false,
        interaction: { mode: 'index', intersect: false },
        plugins: {
            legend: {
                position: 'bottom',
                labels: { boxWidth: 18, usePointStyle: true, pointStyle: 'line' }
            },
            tooltip: {
                callbacks: {
                    label: (ctx) => ` ${ctx.dataset.label}: ${ctx.parsed.y} inscription(s)`
                }
            }
        },
        scales: {
            x: {
                ticks: { color: '#475569', maxRotation: 0, minRotation: 0 },
                grid: { display: false },
                border: { display: false }
            },
            y: {
                beginAtZero: true,
                position: 'left',
                ticks: { color: '#64748b' },
                grid: { color: '#edf2f7' },
                border: { display: false }
            },
            y1: {
                beginAtZero: true,
                position: 'right',
                ticks: { color: '#f97316' },
                grid: { drawOnChartArea: false },
                border: { display: false }
            }
        }
    }
});
<?php endif; ?>
</script>
</body>
</html>
