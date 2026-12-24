<?php
declare(strict_types=1);

require_once __DIR__ . '/config/db.php';
requireAuth();

$saleId = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT);

if (!$saleId || $saleId <= 0) {
    setFlash('error', 'Invalid invoice ID requested.');
    header('Location: dashboard.php');
    exit;
}

$saleStmt = $pdo->prepare("
    SELECT id, invoice_no, customer_name, customer_phone, subtotal, discount, grand_total, sale_date
    FROM sales
    WHERE id = :id
    LIMIT 1
");
$saleStmt->execute([':id' => $saleId]);
$sale = $saleStmt->fetch();

if (!$sale) {
    setFlash('error', 'Invoice not found.');
    header('Location: dashboard.php');
    exit;
}

$itemsStmt = $pdo->prepare("
    SELECT
        si.quantity,
        si.unit_price,
        si.total_price,
        m.name AS medicine_name,
        m.generic_name,
        m.batch_no
    FROM sale_items si
    INNER JOIN medicines m ON m.id = si.medicine_id
    WHERE si.sale_id = :sale_id
    ORDER BY si.id ASC
");
$itemsStmt->execute([':sale_id' => $saleId]);
$items = $itemsStmt->fetchAll();

$justCreated = isset($_GET['created']) && $_GET['created'] === '1';
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Invoice <?= e($sale['invoice_no']) ?> — <?= e(PHARMACY_NAME) ?></title>
    <link rel="stylesheet" href="assets/css/style.css">
</head>
<body>
<div class="app-layout">
    <?php require __DIR__ . '/includes/sidebar.php'; ?>

    <div class="main-content">
        <header class="topbar no-print">
            <div class="topbar-left">
                <button type="button" class="mobile-menu-btn" onclick="toggleMobileSidebar()" aria-label="Toggle navigation">
                    <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                        <line x1="3" y1="6" x2="21" y2="6"/><line x1="3" y1="12" x2="21" y2="12"/><line x1="3" y1="18" x2="21" y2="18"/>
                    </svg>
                </button>
                <div>
                    <h1 class="page-title">Customer Invoice</h1>
                    <p class="page-subtitle">Receipt #<?= e($sale['invoice_no']) ?></p>
                </div>
            </div>
            <div class="topbar-actions">
                <a href="dashboard.php" class="btn btn-outline">Dashboard</a>
                <a href="pos.php" class="btn btn-accent">+ New Sale</a>
                <button type="button" class="btn btn-primary" onclick="window.print()">
                    <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                        <polyline points="6 9 6 2 18 2 18 9"/><path d="M6 18H4a2 2 0 0 1-2-2v-5a2 2 0 0 1 2-2h16a2 2 0 0 1 2 2v5a2 2 0 0 1-2 2h-2"/><rect x="6" y="14" width="12" height="8"/>
                    </svg>
                    Print Invoice
                </button>
            </div>
        </header>

        <main class="content-body">
            <?php if ($justCreated): ?>
                <div class="alert alert-success no-print" style="max-width:780px; margin:0 auto 1.25rem;">
                    Sale completed and inventory stock deducted automatically. Ready to print receipt.
                </div>
            <?php endif; ?>

            <article class="invoice-wrapper">
                <div class="invoice-header">
                    <div class="invoice-brand">
                        <h2><?= e(PHARMACY_NAME) ?></h2>
                        <p><?= e(PHARMACY_ADDRESS) ?></p>
                        <p>Tel: <?= e(PHARMACY_PHONE) ?></p>
                    </div>
                    <div class="invoice-meta">
                        <span class="invoice-tag">Sales Receipt</span>
                        <p><strong>Invoice No:</strong> <?= e($sale['invoice_no']) ?></p>
                        <p><strong>Date:</strong> <?= e(date('M d, Y h:i A', strtotime($sale['sale_date']))) ?></p>
                    </div>
                </div>

                <div class="invoice-customer">
                    <div>
                        <span class="text-muted">Billed To:</span><br>
                        <strong><?= e($sale['customer_name']) ?></strong>
                    </div>
                    <div>
                        <span class="text-muted">Phone:</span><br>
                        <strong><?= e($sale['customer_phone'] ?: 'N/A') ?></strong>
                    </div>
                    <div>
                        <span class="text-muted">Cashier:</span><br>
                        <strong><?= e($_SESSION['admin_username']) ?></strong>
                    </div>
                </div>

                <div class="table-responsive">
                    <table class="table">
                        <thead>
                            <tr>
                                <th style="width:45px;">#</th>
                                <th>Medicine Description</th>
                                <th>Batch</th>
                                <th class="text-center">Qty</th>
                                <th class="text-right">Unit Price</th>
                                <th class="text-right">Total</th>
                            </tr>
                        </thead>
                        <tbody>
                        <?php foreach ($items as $idx => $item): ?>
                            <tr>
                                <td><?= e($idx + 1) ?></td>
                                <td>
                                    <strong><?= e($item['medicine_name']) ?></strong><br>
                                    <small class="text-muted"><?= e($item['generic_name']) ?></small>
                                </td>
                                <td><?= e($item['batch_no']) ?></td>
                                <td class="text-center"><?= e((int)$item['quantity']) ?></td>
                                <td class="text-right"><?= e(formatMoney($item['unit_price'])) ?></td>
                                <td class="text-right"><strong><?= e(formatMoney($item['total_price'])) ?></strong></td>
                            </tr>
                        <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>

                <div class="invoice-totals">
                    <div class="summary-row">
                        <span>Subtotal</span>
                        <span><?= e(formatMoney($sale['subtotal'])) ?></span>
                    </div>
                    <div class="summary-row">
                        <span>Discount</span>
                        <span>- <?= e(formatMoney($sale['discount'])) ?></span>
                    </div>
                    <div class="summary-row grand-total">
                        <span>Grand Total</span>
                        <span><?= e(formatMoney($sale['grand_total'])) ?></span>
                    </div>
                </div>

                <div class="invoice-footer">
                    <p>Thank you for choosing <strong><?= e(PHARMACY_NAME) ?></strong>. Wishing you good health!</p>
                    <p style="margin-top:0.25rem;">Please check medicines and expiry dates before leaving the counter.</p>
                </div>
            </article>
        </main>
    </div>
</div>
</body>
</html>
