<?php
declare(strict_types=1);

require_once __DIR__ . '/config/db.php';
requireAuth();

$today        = date('Y-m-d');
$nearExpiry   = date('Y-m-d', strtotime('+30 days'));
$lowThreshold = 10;

// 1. Summary Card Metrics
$medStats = $pdo->query("
    SELECT
        COUNT(*) AS total_medicines,
        COALESCE(SUM(quantity), 0) AS total_stock,
        SUM(CASE WHEN quantity < 10 THEN 1 ELSE 0 END) AS low_stock_count,
        SUM(CASE WHEN expiry_date < CURDATE() THEN 1 ELSE 0 END) AS expired_count,
        SUM(CASE WHEN expiry_date >= CURDATE() AND expiry_date <= DATE_ADD(CURDATE(), INTERVAL 30 DAY) THEN 1 ELSE 0 END) AS near_expiry_count
    FROM medicines
")->fetch();

$todaySalesStmt = $pdo->prepare("
    SELECT
        COUNT(*) AS sales_count,
        COALESCE(SUM(grand_total), 0.00) AS sales_total
    FROM sales
    WHERE DATE(sale_date) = :today
");
$todaySalesStmt->execute([':today' => $today]);
$todaySales = $todaySalesStmt->fetch();

// 2. Low Stock Medicines (< 10)
$lowStockStmt = $pdo->prepare("
    SELECT id, name, generic_name, batch_no, location, quantity, sell_price
    FROM medicines
    WHERE quantity < :threshold
    ORDER BY quantity ASC, name ASC
    LIMIT 10
");
$lowStockStmt->execute([':threshold' => $lowThreshold]);
$lowStockItems = $lowStockStmt->fetchAll();

// 3. Expired & Near-Expiry Medicines (expired or within 30 days)
$expiryStmt = $pdo->prepare("
    SELECT id, name, batch_no, location, expiry_date, quantity
    FROM medicines
    WHERE expiry_date <= :near_date
    ORDER BY expiry_date ASC
    LIMIT 10
");
$expiryStmt->execute([':near_date' => $nearExpiry]);
$expiryItems = $expiryStmt->fetchAll();

// 4. Recent Sales
$recentSales = $pdo->query("
    SELECT id, invoice_no, customer_name, grand_total, sale_date
    FROM sales
    ORDER BY sale_date DESC, id DESC
    LIMIT 8
")->fetchAll();

$flash = getFlash();
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Dashboard — <?= e(PHARMACY_NAME) ?></title>
    <link rel="stylesheet" href="assets/css/style.css">
</head>
<body>
<div class="app-layout">
    <?php require __DIR__ . '/includes/sidebar.php'; ?>

    <div class="main-content">
        <header class="topbar">
            <div class="topbar-left">
                <button type="button" class="mobile-menu-btn" onclick="toggleMobileSidebar()" aria-label="Toggle navigation">
                    <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                        <line x1="3" y1="6" x2="21" y2="6"/><line x1="3" y1="12" x2="21" y2="12"/><line x1="3" y1="18" x2="21" y2="18"/>
                    </svg>
                </button>
                <div>
                    <h1 class="page-title">Pharmacy Dashboard</h1>
                    <p class="page-subtitle">Real-time overview for <?= e(date('l, F j, Y')) ?></p>
                </div>
            </div>
            <div class="topbar-actions">
                <a href="medicines.php" class="btn btn-outline">Manage Inventory</a>
                <a href="pos.php" class="btn btn-primary">+ New POS Sale</a>
            </div>
        </header>

        <main class="content-body">
            <?php if ($flash): ?>
                <div class="alert alert-<?= e($flash['type']) ?>"><?= e($flash['message']) ?></div>
            <?php endif; ?>

            <!-- Summary Metric Cards -->
            <section class="stats-grid" aria-label="Key Metrics">
                <div class="stat-card">
                    <span class="stat-label">Total Medicines</span>
                    <span class="stat-value"><?= e((int)$medStats['total_medicines']) ?></span>
                    <span class="stat-meta">Active catalog batches</span>
                </div>

                <div class="stat-card accent">
                    <span class="stat-label">Total Stock Quantity</span>
                    <span class="stat-value"><?= e(number_format((int)$medStats['total_stock'])) ?></span>
                    <span class="stat-meta">Units available in store</span>
                </div>

                <div class="stat-card success">
                    <span class="stat-label">Today's Sales</span>
                    <span class="stat-value"><?= e(formatMoney($todaySales['sales_total'])) ?></span>
                    <span class="stat-meta"><?= e((int)$todaySales['sales_count']) ?> invoice(s) issued today</span>
                </div>

                <div class="stat-card warning">
                    <span class="stat-label">Low Stock Alerts</span>
                    <span class="stat-value"><?= e((int)$medStats['low_stock_count']) ?></span>
                    <span class="stat-meta">Medicines with qty &lt; 10</span>
                </div>

                <div class="stat-card danger">
                    <span class="stat-label">Expired / Near-Expiry</span>
                    <span class="stat-value"><?= e((int)$medStats['expired_count'] + (int)$medStats['near_expiry_count']) ?></span>
                    <span class="stat-meta">
                        <?= e((int)$medStats['expired_count']) ?> expired &bull; <?= e((int)$medStats['near_expiry_count']) ?> within 30d
                    </span>
                </div>
            </section>

            <!-- Operational Alerts Grid -->
            <section class="dashboard-grid">
                <!-- Low Stock Table -->
                <div class="card">
                    <div class="card-header">
                        <h2 class="card-title">Low Stock Alerts (&lt; 10 Units)</h2>
                        <a href="medicines.php" class="btn btn-sm btn-outline">Restock &rarr;</a>
                    </div>
                    <div class="table-responsive">
                        <?php if (empty($lowStockItems)): ?>
                            <div class="empty-state">All medicines are sufficiently stocked.</div>
                        <?php else: ?>
                            <table class="table">
                                <thead>
                                    <tr>
                                        <th>Medicine</th>
                                        <th class="text-center">Location</th>
                                        <th class="text-right">Price</th>
                                        <th class="text-center">Stock</th>
                                    </tr>
                                </thead>
                                <tbody>
                                <?php foreach ($lowStockItems as $item): ?>
                                    <tr class="row-danger">
                                        <td>
                                            <strong><?= e($item['name']) ?></strong><br>
                                            <small class="text-muted"><?= e($item['generic_name']) ?> &bull; <?= e($item['batch_no']) ?></small>
                                        </td>
                                        <td class="text-center">
                                            <?php if (trim((string)$item['location']) !== ''): ?>
                                                <span class="badge-location"><?= e($item['location']) ?></span>
                                            <?php else: ?>
                                                <span class="text-muted">&mdash;</span>
                                            <?php endif; ?>
                                        </td>
                                        <td class="text-right"><?= e(formatMoney($item['sell_price'])) ?></td>
                                        <td class="text-center">
                                            <span class="badge badge-danger"><?= e((int)$item['quantity']) ?> left</span>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                                </tbody>
                            </table>
                        <?php endif; ?>
                    </div>
                </div>

                <!-- Expired & Near Expiry Table -->
                <div class="card">
                    <div class="card-header">
                        <h2 class="card-title">Expired &amp; Near-Expiry (30 Days)</h2>
                        <a href="medicines.php" class="btn btn-sm btn-outline">Inspect &rarr;</a>
                    </div>
                    <div class="table-responsive">
                        <?php if (empty($expiryItems)): ?>
                            <div class="empty-state">No expired or expiring medicines in the next 30 days.</div>
                        <?php else: ?>
                            <table class="table">
                                <thead>
                                    <tr>
                                        <th>Medicine</th>
                                        <th class="text-center">Location</th>
                                        <th>Expiry Date</th>
                                        <th class="text-center">Status</th>
                                    </tr>
                                </thead>
                                <tbody>
                                <?php foreach ($expiryItems as $item):
                                    $isExpired = $item['expiry_date'] < $today;
                                ?>
                                    <tr class="<?= $isExpired ? 'row-danger' : 'row-warning' ?>">
                                        <td>
                                            <strong><?= e($item['name']) ?></strong><br>
                                            <small class="text-muted"><?= e($item['batch_no']) ?> &bull; Qty: <?= e((int)$item['quantity']) ?></small>
                                        </td>
                                        <td class="text-center">
                                            <?php if (trim((string)$item['location']) !== ''): ?>
                                                <span class="badge-location"><?= e($item['location']) ?></span>
                                            <?php else: ?>
                                                <span class="text-muted">&mdash;</span>
                                            <?php endif; ?>
                                        </td>
                                        <td><?= e(date('M d, Y', strtotime($item['expiry_date']))) ?></td>
                                        <td class="text-center">
                                            <?php if ($isExpired): ?>
                                                <span class="badge badge-danger">Expired</span>
                                            <?php else: ?>
                                                <span class="badge badge-warning">Expiring Soon</span>
                                            <?php endif; ?>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                                </tbody>
                            </table>
                        <?php endif; ?>
                    </div>
                </div>
            </section>

            <!-- Recent Sales Invoices -->
            <section class="card">
                <div class="card-header">
                    <h2 class="card-title">Recent Sales Invoices</h2>
                    <a href="pos.php" class="btn btn-sm btn-primary">Open POS Billing</a>
                </div>
                <div class="table-responsive">
                    <?php if (empty($recentSales)): ?>
                        <div class="empty-state">No sales recorded yet. Create your first invoice from the Point of Sale page.</div>
                    <?php else: ?>
                        <table class="table">
                            <thead>
                                <tr>
                                    <th>Invoice No</th>
                                    <th>Customer</th>
                                    <th>Date &amp; Time</th>
                                    <th class="text-right">Grand Total</th>
                                    <th class="text-center">Action</th>
                                </tr>
                            </thead>
                            <tbody>
                            <?php foreach ($recentSales as $sale): ?>
                                <tr>
                                    <td><strong><?= e($sale['invoice_no']) ?></strong></td>
                                    <td><?= e($sale['customer_name']) ?></td>
                                    <td><?= e(date('M d, Y h:i A', strtotime($sale['sale_date']))) ?></td>
                                    <td class="text-right"><strong><?= e(formatMoney($sale['grand_total'])) ?></strong></td>
                                    <td class="text-center">
                                        <a href="invoice.php?id=<?= e((int)$sale['id']) ?>" class="btn btn-sm btn-outline">
                                            View / Print
                                        </a>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                            </tbody>
                        </table>
                    <?php endif; ?>
                </div>
            </section>
        </main>
    </div>
</div>
</body>
</html>
