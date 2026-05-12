<?php
require_once '../config/security.php';
require_once '../config/db.php';
require_once '../config/domaines.php';

require_role('user');

$user_id = $_SESSION['user_id'];
$welcomeBanner = flash_get('welcome_banner');
$subtitleText = $welcomeBanner ?: 'Bienvenue sur votre espace de formation';

// Statistiques de l'apprenant
$nb_inscrits = $pdo->prepare("SELECT COUNT(*) FROM inscriptions WHERE user_id = ?");
$nb_inscrits->execute([$user_id]);
$nb_inscrits = $nb_inscrits->fetchColumn();

$nb_termines = $pdo->prepare("SELECT COUNT(*) FROM inscriptions WHERE user_id = ? AND statut = 'termine'");
$nb_termines->execute([$user_id]);
$nb_termines = $nb_termines->fetchColumn();

$nb_en_cours = $nb_inscrits - $nb_termines;
$taux_completion = $nb_inscrits > 0 ? (int) round(($nb_termines / $nb_inscrits) * 100) : 0;

// Formations recent en cours 
$stmt = $pdo->prepare("
    SELECT f.titre, i.date, i.statut
    FROM inscriptions i
    JOIN formations f ON f.id = i.formation_id
    WHERE i.user_id = ?
    ORDER BY i.date DESC
    LIMIT 5
");
$stmt->execute([$user_id]);
$mes_formations = $stmt->fetchAll();

// Formations pour le graphique progression par formation
$stmt = $pdo->prepare("
    SELECT f.titre, i.statut
    FROM inscriptions i
    JOIN formations f ON f.id = i.formation_id
    WHERE i.user_id = ?
    ORDER BY i.date DESC
");
$stmt->execute([$user_id]);
$formations_chart = $stmt->fetchAll();

$progress_rows  = [];
$palette = ['blue', 'green', 'yellow', 'red'];
$i = 0;
foreach ($formations_chart as $fc) {
    $isDone = $fc['statut'] === 'termine';
    $progress = $isDone ? 100 : 50;
    $color = $isDone ? 'green' : $palette[$i % count($palette)];
    $i++;
    $progress_rows[] = [
        'titre' => $fc['titre'],
        'progress' => $progress,
        'done' => $isDone,
        'color' => $color,
    ];
}

// Notifications
$notifications = $pdo->query("SELECT * FROM notifications ORDER BY date DESC LIMIT 3")->fetchAll();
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
    <title>Tableau de bord — CFTP-L2C</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.0/font/bootstrap-icons.css" rel="stylesheet">
    <link href="/daniel/project/assets/css/style.css" rel="stylesheet">
    <style>
        .topbar {
            background: rgba(255,255,255,0.95);
            backdrop-filter: blur(8px);
        }
        .topbar-actions {
            display: flex;
            align-items: center;
            gap: 10px;
        }
        .topbar-btn {
            border: 1px solid #d8e6fb;
            color: #2a4f83;
            background: #f5f9ff;
            border-radius: 10px;
            padding: 6px 12px;
            font-size: 0.8rem;
            font-weight: 600;
            text-decoration: none;
            transition: .2s ease;
        }
        .topbar-btn:hover {
            color: #1f3e67;
            background: #eaf3ff;
        }
        .page-subtitle {
            margin-bottom: 20px;
        }
        .insight-banner {
            background: linear-gradient(135deg, #154278, #2260a3);
            border-radius: 14px;
            border: 1px solid rgba(255,255,255,0.08);
            padding: 16px 18px;
            color: #fff;
            margin-bottom: 18px;
            box-shadow: 0 12px 26px rgba(18,59,104,0.2);
        }
        .insight-banner p {
            margin: 0;
            font-size: 0.87rem;
            color: rgba(255,255,255,0.86);
        }
        .insight-banner strong {
            color: #fff;
        }            to { opacity: 1; transform: translateY(0); }
        }
        .stat-card {
            border-radius: 14px;
            border-color: #e2ebf8;
            box-shadow: 0 6px 18px rgba(26,64,116,.08);
        }
        .stat-label { letter-spacing: .6px; }
        .card {
            border-radius: 14px;
            border-color: #e3ecf7;
            box-shadow: 0 8px 24px rgba(31,71,126,.08);
        }
        .card-header {
            border-bottom-color: #e9f0fb;
        }
        .progress-item {
            border-radius: 14px;
            border: 1px solid #dbe7f8;
            background: #f8fbff;
            padding: 14px;
        }
        .progress-track {
            height: 12px;
            border-radius: 999px;
            background: #e5edf8;
        }
        .progress-fill {
            border-radius: 999px;
        }
        .progress-fill.color-blue { background: linear-gradient(90deg, #4a90e2, #2b74d8); }
        .progress-fill.color-green { background: linear-gradient(90deg, #39b46b, #219c5b); }
        .progress-fill.color-yellow { background: linear-gradient(90deg, #f3c23c, #e8a91b); }
        .progress-fill.color-red { background: linear-gradient(90deg, #ef5a5a, #db3d3d); }
        .domain-mini-card {
            border: 1px solid #dce8f7;
            border-radius: 12px;
            overflow: hidden;
            position: relative;
            min-height: 122px;
            display: block;
            text-decoration: none;
        }
        .domain-mini-card img {
            position: absolute;
            inset: 0;
            width: 100%;
            height: 100%;
            object-fit: cover;
        }
        .domain-mini-overlay {
            position: absolute;
            inset: 0;
            background: linear-gradient(120deg, rgba(12,31,54,.82), rgba(21,59,101,.4));
            color: #fff;
            padding: 10px 12px;
            display: flex;
            flex-direction: column;
            justify-content: space-between;
        }
        .domain-mini-overlay strong { font-size: .88rem; }
        .domain-mini-overlay span { font-size: .73rem; opacity: .9; }
        @media (max-width: 768px) {
            .topbar-actions .topbar-btn:last-child { display: none; }
        }
    </style>
</head>
<body>

<?php include '../user/sidebar.php'; ?>

<div class="main-content">
    <div class="topbar">
        <div class="d-flex align-items-center gap-3">
            <button class="sidebar-toggle" onclick="toggleSidebar()"><i class="bi bi-list"></i></button>
            <h6 class="mb-0">Tableau de bord</h6>
        </div>
        <div class="topbar-actions">
            <a href="/daniel/project/index.php" class="topbar-btn"><i class="bi bi-house-door me-1"></i>Accueil</a>
            <a href="/daniel/project/formations.php" class="topbar-btn"><i class="bi bi-grid-3x3-gap me-1"></i>Domaines</a>
            <?php if (!empty($notifications)): ?>
            <a href="#notifications" class="position-relative text-decoration-none">
                <i class="bi bi-bell" style="font-size:1.2rem;color:#4e9af1;"></i>
                <span class="position-absolute top-0 start-100 translate-middle badge rounded-pill bg-danger" style="font-size:0.6rem;">
                    <?= count($notifications) ?>
                </span>
            </a>
            <?php endif; ?>
        </div>
    </div>

    <div class="page-body">
        <div class="page-title">Bonjour, <?= htmlspecialchars($_SESSION['nom']) ?> 👋</div>
        <div class="page-subtitle"><?= htmlspecialchars($subtitleText) ?></div>
        <div class="insight-banner">
            <p><strong>Progression globale:</strong> vous avez terminé <strong><?= $taux_completion ?>%</strong> de vos formations actuelles. Continuez, vous êtes sur la bonne voie.</p>
        </div>

        <!-- Statistiques -->
        <div class="row g-3 mb-4">
            <div class="col-sm-6 col-xl-3">
                <div class="stat-card">
                    <div class="stat-icon blue"><i class="bi bi-journal-bookmark"></i></div>
                    <div>
                        <div class="stat-value"><?= $nb_inscrits ?></div>
                        <div class="stat-label">Formations inscrites</div>
                    </div>
                </div>
            </div>
            <div class="col-sm-6 col-xl-3">
                <div class="stat-card">
                    <div class="stat-icon orange"><i class="bi bi-play-circle"></i></div>
                    <div>
                        <div class="stat-value"><?= $nb_en_cours ?></div>
                        <div class="stat-label">En cours</div>
                    </div>
                </div>
            </div>
            <div class="col-sm-6 col-xl-3">
                <div class="stat-card">
                    <div class="stat-icon green"><i class="bi bi-patch-check"></i></div>
                    <div>
                        <div class="stat-value"><?= $nb_termines ?></div>
                        <div class="stat-label">Terminées</div>
                    </div>
                </div>
            </div>
            <div class="col-sm-6 col-xl-3">
                <div class="stat-card">
                    <div class="stat-icon purple"><i class="bi bi-graph-up-arrow"></i></div>
                    <div>
                        <div class="stat-value"><?= $taux_completion ?>%</div>
                        <div class="stat-label">Taux de completion</div>
                    </div>
                </div>
            </div>
        </div>

        <?php if (!empty($domainesPopular)): ?>
        <div class="card mb-3">
            <div class="card-header d-flex align-items-center justify-content-between">
                <span><i class="bi bi-bar-chart-line me-2 text-primary"></i>Domaines populaires</span>
                <a href="/daniel/project/formations.php" class="btn btn-sm btn-outline-primary">Explorer</a>
            </div>
            <div class="card-body">
                <div style="position:relative;height:280px;">
                    <canvas id="chartDomainesPopularUser"></canvas>
                </div>
            </div>
        </div>
        <?php endif; ?>

        <div class="row g-3">
            <!-- Chart 1 : progression globale -->
            <div class="col-lg-5">
                <div class="card h-100">
                    <div class="card-header">
                        <span style="font-weight:600;color:#1a2332;">
                            <i class="bi bi-pie-chart me-2 text-primary"></i>Ma progression globale
                        </span>
                        <div style="font-size:0.75rem;color:#95a5a6;margin-top:2px;">Toutes formations confondues</div>
                    </div>
                    <div class="card-body d-flex align-items-center justify-content-center">
                        <div style="position:relative;height:250px;width:100%;">
                            <canvas id="chartProgression"></canvas>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Chart 2 : Barres horizontales progression par formation -->
            <div class="col-lg-7">
                <div class="card h-100">
                    <div class="card-header">
                        <span style="font-weight:600;color:#1a2332;">
                            <i class="bi bi-activity me-2 text-primary"></i>Progression par formation
                        </span>
                        <div style="font-size:0.75rem;color:#95a5a6;margin-top:2px;">
                            Vue claire par formation + graphique de synthèse
                        </div>
                    </div>
                    <div class="card-body">
                        <?php if (empty($chart_titres)): ?>
                            <div class="text-center py-4 text-muted">
                                <i class="bi bi-journal-x" style="font-size:2rem;color:#ddd;display:block;margin-bottom:8px;"></i>
                                Inscrivez-vous à des formations pour voir votre progression.
                            </div>
                        <?php else: ?>
                        <div class="progress-list mb-3">
                            <?php foreach ($progress_rows as $pr): ?>
                            <div class="progress-item">
                                <div class="progress-top">
                                    <div class="progress-title"><?= htmlspecialchars($pr['titre']) ?></div>
                                    <div class="progress-pct"><?= $pr['progress'] ?>%</div>
                                </div>
                                <div class="progress-track">
                                    <div class="progress-fill color-<?= htmlspecialchars($pr['color']) ?>" style="--p: <?= (int)$pr['progress'] ?>%"></div>
                                </div>
                            </div>
                            <?php endforeach; ?>
                        </div>
                        <?php endif; ?>
                    </div>
                </div>
            </div>

            <!-- Mes dernières formations -->
            <div class="col-lg-6">
                <div class="card h-100">
                    <div class="card-header d-flex align-items-center justify-content-between">
                        <span><i class="bi bi-clock-history me-2 text-primary"></i>Mes formations récentes</span>
                        <a href="/daniel/project/user/mes_formations.php" class="btn btn-sm btn-outline-primary">Voir tout</a>
                    </div>
                    <div class="card-body">
                        <?php if (empty($mes_formations)): ?>
                            <div class="text-center py-3">
                                <i class="bi bi-journal-x" style="font-size:2rem;color:#ddd;"></i>
                                <p class="text-muted mt-2">Vous n'êtes inscrit à aucune formation.</p>
                                <a href="/daniel/project/user/formations.php" class="btn btn-primary btn-sm">
                                    Voir le catalogue
                                </a>
                            </div>
                        <?php else: ?>
                        <?php foreach ($mes_formations as $f): ?>
                        <div class="d-flex align-items-center justify-content-between py-2 border-bottom">
                            <div>
                                <div style="font-weight:500;font-size:0.88rem;"><?= htmlspecialchars($f['titre']) ?></div>
                                <small class="text-muted">Inscrit le <?= date('d/m/Y', strtotime($f['date'])) ?></small>
                            </div>
                            <span class="badge-status <?= $f['statut'] == 'termine' ? 'badge-termine' : 'badge-cours' ?>">
                                <?= $f['statut'] == 'termine' ? 'Terminé' : 'En cours' ?>
                            </span>
                        </div>
                        <?php endforeach; ?>
                        <?php endif; ?>
                    </div>
                </div>
            </div>
        </div>

        <!-- Notifications admin — visibles directement sur le dashboard -->
        <?php if (!empty($notifications)): ?>
        <div class="card mt-3" id="notifications">
            <div class="card-header">
                <i class="bi bi-megaphone me-2 text-primary"></i>Notifications
            </div>
            <div class="card-body">
                <?php foreach ($notifications as $n): ?>
                <div class="notification-item">
                    <div class="notif-icon"><i class="bi bi-megaphone"></i></div>
                    <div>
                        <p class="mb-1" style="font-size:0.88rem;"><?= htmlspecialchars($n['message']) ?></p>
                        <small class="text-muted">
                            <i class="bi bi-clock me-1"></i><?= date('d/m/Y à H:i', strtotime($n['date'])) ?>
                        </small>
                    </div>
                </div>
                <?php endforeach; ?>
            </div>
        </div>
        <?php endif; ?>

    </div>
</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
<script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.0/dist/chart.umd.min.js"></script>
<script>
Chart.defaults.font.family = "'Segoe UI', Tahoma, Geneva, Verdana, sans-serif";
Chart.defaults.color = '#64748b';

// ===== CHART 1 : Doughnut avec texte centre — Progression globale =====
const nbTermines  = <?= (int)$nb_termines ?>;
const nbEnCours   = <?= (int)$nb_en_cours ?>;
const nbInscrits  = <?= (int)$nb_inscrits ?>;
const pctGlobal   = nbInscrits > 0 ? Math.round(nbTermines / nbInscrits * 100) : 0;

const progressPlugin = {
    id: 'progressCenter',
    afterDraw(chart) {
        if (chart.canvas.id !== 'chartProgression') return;
        const { ctx, chartArea } = chart;
        const cx = chartArea.left + chartArea.width / 2;
        const cy = chartArea.top + chartArea.height / 2;
        ctx.save();
        ctx.textAlign = 'center';
        ctx.textBaseline = 'middle';
        ctx.font = '700 34px Segoe UI';
        ctx.fillStyle = '#1a2332';
        ctx.fillText(pctGlobal + '%', cx, cy - 10);
        ctx.font = '600 11px Segoe UI';
        ctx.fillStyle = '#95a5a6';
        ctx.fillText('complété', cx, cy + 14);
        ctx.restore();
    }
};

const ctx1 = document.getElementById('chartProgression').getContext('2d');
new Chart(ctx1, {
    type: 'doughnut',
    plugins: [progressPlugin],
    data: {
        labels: ['Terminées', 'En cours', 'Non commencées'],
        datasets: [{
            data: [
                nbTermines,
                nbEnCours,
                Math.max(0, nbInscrits === 0 ? 1 : 0)
            ],
            backgroundColor: [
                'rgba(39, 174, 96, 0.9)',
                'rgba(78, 154, 241, 0.9)',
                '#ecf0f1'
            ],
            borderWidth: 4,
            borderColor: '#ffffff',
            hoverOffset: 12,
            hoverBorderWidth: 0,
            spacing: 2
        }]
    },
    options: {
        responsive: true,
        maintainAspectRatio: false,
        cutout: '75%',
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
                    label: (ctx) => `  ${ctx.parsed} formation(s)`
                }
            }
        },
        animation: { animateRotate: true, duration: 1200, easing: 'easeInOutCubic' }
    }
});

<?php if (!empty($labels_domaines_pop)): ?>
const ctxDomainsUser = document.getElementById('chartDomainesPopularUser').getContext('2d');
new Chart(ctxDomainsUser, {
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

function toggleSidebar() {
    document.getElementById('sidebar').classList.toggle('show');
}
</script>
</body>
</html>
