<?php
require_once 'config.php';
requireAdminLogin();

// Get date range
$date_from = $_GET['date_from'] ?? date('Y-m-01'); // First day of current month
$date_to = $_GET['date_to'] ?? date('Y-m-d'); // Today

// Get analytics data
function getAnalyticsData($mysqli, $date_from, $date_to) {
    $data = [];
    
    // Daily transactions for chart
    $query = "SELECT DATE(created_at) as date, 
                     COUNT(*) as transactions,
                     SUM(bottle_count) as bottles,
                     SUM(points_earned) as points
              FROM transactions 
              WHERE DATE(created_at) BETWEEN ? AND ?
              GROUP BY DATE(created_at)
              ORDER BY date";
    $stmt = $mysqli->prepare($query);
    $stmt->bind_param('ss', $date_from, $date_to);
    $stmt->execute();
    $data['daily'] = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
    
    // Top users by bottles collected
    $query = "SELECT u.first_name, u.last_name, u.email,
                     SUM(t.bottle_count) as total_bottles,
                     SUM(t.points_earned) as total_points,
                     COUNT(t.transaction_id) as transaction_count
              FROM users u
              JOIN transactions t ON u.user_id = t.user_id
              WHERE DATE(t.created_at) BETWEEN ? AND ?
              GROUP BY u.user_id
              ORDER BY total_bottles DESC
              LIMIT 10";
    $stmt = $mysqli->prepare($query);
    $stmt->bind_param('ss', $date_from, $date_to);
    $stmt->execute();
    $data['top_users'] = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
    
    // Monthly comparison
    $query = "SELECT 
                MONTH(created_at) as month,
                YEAR(created_at) as year,
                COUNT(*) as transactions,
                SUM(bottle_count) as bottles,
                SUM(points_earned) as points
              FROM transactions 
              WHERE created_at >= DATE_SUB(CURDATE(), INTERVAL 12 MONTH)
              GROUP BY YEAR(created_at), MONTH(created_at)
              ORDER BY year, month";
    $stmt = $mysqli->prepare($query);
    $stmt->execute();
    $data['monthly'] = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
    
    // User registration trends
    $query = "SELECT 
                DATE(created_at) as date,
                COUNT(*) as new_users
              FROM users 
              WHERE DATE(created_at) BETWEEN ? AND ?
              GROUP BY DATE(created_at)
              ORDER BY date";
    $stmt = $mysqli->prepare($query);
    $stmt->bind_param('ss', $date_from, $date_to);
    $stmt->execute();
    $data['user_registrations'] = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
    
    return $data;
}

$analytics = getAnalyticsData($mysqli, $date_from, $date_to);

// Prepare chart data
$chart_labels = [];
$chart_transactions = [];
$chart_bottles = [];
$chart_points = [];

foreach ($analytics['daily'] as $day) {
    $chart_labels[] = date('M j', strtotime($day['date']));
    $chart_transactions[] = (int)$day['transactions'];
    $chart_bottles[] = (int)$day['bottles'];
    $chart_points[] = (int)$day['points'];
}

// Monthly chart data
$monthly_labels = [];
$monthly_bottles = [];
$monthly_points = [];

foreach ($analytics['monthly'] as $month) {
    $monthly_labels[] = date('M Y', mktime(0, 0, 0, $month['month'], 1, $month['year']));
    $monthly_bottles[] = (int)$month['bottles'];
    $monthly_points[] = (int)$month['points'];
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Reports & Analytics - MaBote.ph Admin</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css" rel="stylesheet">
    <script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.0/dist/chart.min.js"></script>
    <style>
        body {
            background-color: #f8f9fa;
        }
        .sidebar {
            background: linear-gradient(135deg, #2c3e50 0%, #34495e 100%);
            min-height: 100vh;
            position: fixed;
            top: 0;
            left: 0;
            width: 250px;
            z-index: 1000;
        }
        .sidebar .nav-link {
            color: #ecf0f1;
            padding: 12px 20px;
            border-radius: 8px;
            margin: 5px 15px;
            transition: all 0.3s;
        }
        .sidebar .nav-link:hover, .sidebar .nav-link.active {
            background-color: #3498db;
            color: white;
            transform: translateX(5px);
        }
        .main-content {
            margin-left: 250px;
            padding: 20px;
        }
        .card {
            border: none;
            border-radius: 15px;
            box-shadow: 0 5px 15px rgba(0,0,0,0.08);
        }
        .chart-container {
            position: relative;
            height: 400px;
        }
        .stat-card {
            background: white;
            border-radius: 15px;
            padding: 20px;
            box-shadow: 0 5px 15px rgba(0,0,0,0.08);
            border-left: 5px solid;
        }
        .stat-card.primary { border-left-color: #3498db; }
        .stat-card.success { border-left-color: #2ecc71; }
        .stat-card.warning { border-left-color: #f39c12; }
        .stat-card.info { border-left-color: #17a2b8; }
        .table th {
            border: none;
            background-color: #f8f9fa;
            font-weight: 600;
        }
    </style>
</head>
<body>
    <!-- Sidebar -->
    <div class="sidebar">
        <div class="p-4">
            <h4 class="text-white">
                <i class="fas fa-recycle"></i> MaBote.ph
            </h4>
            <small class="text-light">Admin Panel</small>
        </div>
        
        <nav class="nav flex-column">
            <a class="nav-link" href="dashboard.php">
                <i class="fas fa-tachometer-alt"></i> Dashboard
            </a>
            <a class="nav-link" href="users.php">
                <i class="fas fa-users"></i> Users
            </a>
            <a class="nav-link" href="machines.php">
                <i class="fas fa-cogs"></i> Machines
            </a>
            <a class="nav-link" href="transactions.php">
                <i class="fas fa-exchange-alt"></i> Transactions
            </a>
            <a class="nav-link active" href="reports.php">
                <i class="fas fa-chart-bar"></i> Reports
            </a>
            <a class="nav-link" href="notifications.php">
                <i class="fas fa-bell"></i> Notifications
            </a>
            <a class="nav-link" href="settings.php">
                <i class="fas fa-cog"></i> Settings
            </a>
            <a class="nav-link" href="?logout=1">
                <i class="fas fa-sign-out-alt"></i> Logout
            </a>
        </nav>
    </div>

    <!-- Main Content -->
    <div class="main-content">
        <div class="d-flex justify-content-between align-items-center mb-4">
            <h2><i class="fas fa-chart-bar"></i> Reports & Analytics</h2>
            <div class="text-muted">
                <i class="fas fa-calendar"></i> <?php echo date('M j, Y', strtotime($date_from)); ?> - <?php echo date('M j, Y', strtotime($date_to)); ?>
            </div>
        </div>

        <!-- Date Range Filter -->
        <div class="card mb-4">
            <div class="card-body">
                <form method="GET" class="row g-3">
                    <div class="col-md-4">
                        <label class="form-label">From Date</label>
                        <input type="date" class="form-control" name="date_from" value="<?php echo $date_from; ?>">
                    </div>
                    <div class="col-md-4">
                        <label class="form-label">To Date</label>
                        <input type="date" class="form-control" name="date_to" value="<?php echo $date_to; ?>">
                    </div>
                    <div class="col-md-4">
                        <label class="form-label">&nbsp;</label>
                        <button type="submit" class="btn btn-primary w-100">
                            <i class="fas fa-filter"></i> Update Report
                        </button>
                    </div>
                </form>
            </div>
        </div>

        <!-- Summary Statistics -->
        <div class="row mb-4">
            <?php
            $total_transactions = array_sum($chart_transactions);
            $total_bottles = array_sum($chart_bottles);
            $total_points = array_sum($chart_points);
            $avg_bottles = $total_transactions > 0 ? round($total_bottles / $total_transactions, 1) : 0;
            ?>
            <div class="col-md-3">
                <div class="stat-card primary">
                    <div class="d-flex justify-content-between align-items-center">
                        <div>
                            <div class="h4 text-primary"><?php echo number_format($total_transactions); ?></div>
                            <div class="text-muted">Total Transactions</div>
                        </div>
                        <i class="fas fa-exchange-alt fa-2x text-primary"></i>
                    </div>
                </div>
            </div>
            <div class="col-md-3">
                <div class="stat-card success">
                    <div class="d-flex justify-content-between align-items-center">
                        <div>
                            <div class="h4 text-success"><?php echo number_format($total_bottles); ?></div>
                            <div class="text-muted">Bottles Collected</div>
                        </div>
                        <i class="fas fa-recycle fa-2x text-success"></i>
                    </div>
                </div>
            </div>
            <div class="col-md-3">
                <div class="stat-card warning">
                    <div class="d-flex justify-content-between align-items-center">
                        <div>
                            <div class="h4 text-warning"><?php echo number_format($total_points); ?></div>
                            <div class="text-muted">Points Distributed</div>
                        </div>
                        <i class="fas fa-coins fa-2x text-warning"></i>
                    </div>
                </div>
            </div>
            <div class="col-md-3">
                <div class="stat-card info">
                    <div class="d-flex justify-content-between align-items-center">
                        <div>
                            <div class="h4 text-info"><?php echo $avg_bottles; ?></div>
                            <div class="text-muted">Avg Bottles/Transaction</div>
                        </div>
                        <i class="fas fa-chart-line fa-2x text-info"></i>
                    </div>
                </div>
            </div>
        </div>

        <!-- Charts Row -->
        <div class="row mb-4">
            <div class="col-md-8">
                <div class="card">
                    <div class="card-body">
                        <h5><i class="fas fa-chart-line"></i> Daily Activity</h5>
                        <div class="chart-container">
                            <canvas id="dailyChart"></canvas>
                        </div>
                    </div>
                </div>
            </div>
            <div class="col-md-4">
                <div class="card">
                    <div class="card-body">
                        <h5><i class="fas fa-chart-pie"></i> Monthly Comparison</h5>
                        <div class="chart-container">
                            <canvas id="monthlyChart"></canvas>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <!-- Top Users -->
        <div class="row">
            <div class="col-md-12">
                <div class="card">
                    <div class="card-body">
                        <h5><i class="fas fa-trophy"></i> Top Users by Bottles Collected</h5>
                        <div class="table-responsive">
                            <table class="table table-hover">
                                <thead>
                                    <tr>
                                        <th>Rank</th>
                                        <th>User</th>
                                        <th>Bottles</th>
                                        <th>Points</th>
                                        <th>Transactions</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php foreach ($analytics['top_users'] as $index => $user): ?>
                                    <tr>
                                        <td>
                                            <?php if ($index < 3): ?>
                                                <span class="badge bg-warning"><?php echo $index + 1; ?></span>
                                            <?php else: ?>
                                                <span class="badge bg-secondary"><?php echo $index + 1; ?></span>
                                            <?php endif; ?>
                                        </td>
                                        <td>
                                            <strong><?php echo htmlspecialchars($user['first_name'] . ' ' . $user['last_name']); ?></strong>
                                            <br>
                                            <small class="text-muted"><?php echo htmlspecialchars($user['email']); ?></small>
                                        </td>
                                        <td>
                                            <span class="badge bg-primary"><?php echo number_format($user['total_bottles']); ?></span>
                                        </td>
                                        <td>
                                            <span class="badge bg-success"><?php echo number_format($user['total_points']); ?></span>
                                        </td>
                                        <td><?php echo $user['transaction_count']; ?></td>
                                    </tr>
                                    <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
    <script>
        // Daily Activity Chart
        const dailyCtx = document.getElementById('dailyChart').getContext('2d');
        new Chart(dailyCtx, {
            type: 'line',
            data: {
                labels: <?php echo json_encode($chart_labels); ?>,
                datasets: [{
                    label: 'Transactions',
                    data: <?php echo json_encode($chart_transactions); ?>,
                    borderColor: '#3498db',
                    backgroundColor: 'rgba(52, 152, 219, 0.1)',
                    tension: 0.4,
                    yAxisID: 'y'
                }, {
                    label: 'Bottles Collected',
                    data: <?php echo json_encode($chart_bottles); ?>,
                    borderColor: '#2ecc71',
                    backgroundColor: 'rgba(46, 204, 113, 0.1)',
                    tension: 0.4,
                    yAxisID: 'y1'
                }]
            },
            options: {
                responsive: true,
                maintainAspectRatio: false,
                plugins: {
                    legend: {
                        position: 'top',
                    }
                },
                scales: {
                    y: {
                        type: 'linear',
                        display: true,
                        position: 'left',
                    },
                    y1: {
                        type: 'linear',
                        display: true,
                        position: 'right',
                        grid: {
                            drawOnChartArea: false,
                        },
                    }
                }
            }
        });

        // Monthly Comparison Chart
        const monthlyCtx = document.getElementById('monthlyChart').getContext('2d');
        new Chart(monthlyCtx, {
            type: 'bar',
            data: {
                labels: <?php echo json_encode($monthly_labels); ?>,
                datasets: [{
                    label: 'Bottles',
                    data: <?php echo json_encode($monthly_bottles); ?>,
                    backgroundColor: 'rgba(46, 204, 113, 0.8)',
                    borderColor: '#2ecc71',
                    borderWidth: 1
                }]
            },
            options: {
                responsive: true,
                maintainAspectRatio: false,
                plugins: {
                    legend: {
                        display: false
                    }
                },
                scales: {
                    y: {
                        beginAtZero: true
                    }
                }
            }
        });
    </script>
</body>
</html>

<?php
// Handle logout
if (isset($_GET['logout'])) {
    adminLogout();
}
?>







