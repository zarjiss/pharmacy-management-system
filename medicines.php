<?php
declare(strict_types=1);

require_once __DIR__ . '/config/db.php';
requireAuth();

// Handle POST Actions: add, restock, edit, delete
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verifyCsrf($_POST['csrf_token'] ?? null)) {
        setFlash('error', 'Invalid security token. Please try again.');
        header('Location: medicines.php');
        exit;
    }

    $action = (string)($_POST['action'] ?? '');

    try {
        if ($action === 'add') {
            $name        = trim((string)($_POST['name'] ?? ''));
            $genericName = trim((string)($_POST['generic_name'] ?? ''));
            $category    = trim((string)($_POST['category'] ?? ''));
            $batchNo     = trim((string)($_POST['batch_no'] ?? ''));
            $location    = trim((string)($_POST['location'] ?? ''));
            $expiryDate  = trim((string)($_POST['expiry_date'] ?? ''));
            $buyPrice    = (float)($_POST['buy_price'] ?? 0);
            $sellPrice   = (float)($_POST['sell_price'] ?? 0);
            $quantity    = (int)($_POST['quantity'] ?? 0);

            if ($name === '' || $genericName === '' || $category === '' || $batchNo === '' || $expiryDate === '') {
                setFlash('error', 'Please fill in all required medicine fields.');
            } elseif ($buyPrice < 0 || $sellPrice <= 0 || $quantity < 0) {
                setFlash('error', 'Prices must be valid positive values and quantity cannot be negative.');
            } else {
                $stmt = $pdo->prepare("
                    INSERT INTO medicines (name, generic_name, category, batch_no, location, expiry_date, buy_price, sell_price, quantity)
                    VALUES (:name, :generic_name, :category, :batch_no, :location, :expiry_date, :buy_price, :sell_price, :quantity)
                ");
                $stmt->execute([
                    ':name'         => $name,
                    ':generic_name' => $genericName,
                    ':category'     => $category,
                    ':batch_no'     => $batchNo,
                    ':location'     => $location,
                    ':expiry_date'  => $expiryDate,
                    ':buy_price'    => $buyPrice,
                    ':sell_price'   => $sellPrice,
                    ':quantity'     => $quantity,
                ]);
                setFlash('success', "Medicine '{$name}' (Batch {$batchNo}) added to inventory.");
            }
        } elseif ($action === 'restock') {
            $id        = (int)($_POST['id'] ?? 0);
            $addedQty  = (int)($_POST['added_quantity'] ?? 0);
            $newExpiry = trim((string)($_POST['expiry_date'] ?? ''));

            if ($id <= 0 || $addedQty <= 0) {
                setFlash('error', 'Please enter a valid restock quantity greater than 0.');
            } else {
                if ($newExpiry !== '') {
                    $stmt = $pdo->prepare("
                        UPDATE medicines
                        SET quantity = quantity + :added_qty, expiry_date = :expiry_date
                        WHERE id = :id
                    ");
                    $stmt->execute([
                        ':added_qty'   => $addedQty,
                        ':expiry_date' => $newExpiry,
                        ':id'          => $id,
                    ]);
                } else {
                    $stmt = $pdo->prepare("
                        UPDATE medicines
                        SET quantity = quantity + :added_qty
                        WHERE id = :id
                    ");
                    $stmt->execute([
                        ':added_qty' => $addedQty,
                        ':id'        => $id,
                    ]);
                }
                setFlash('success', "Stock successfully increased by +{$addedQty} units.");
            }
        } elseif ($action === 'edit') {
            $id          = (int)($_POST['id'] ?? 0);
            $name        = trim((string)($_POST['name'] ?? ''));
            $genericName = trim((string)($_POST['generic_name'] ?? ''));
            $category    = trim((string)($_POST['category'] ?? ''));
            $batchNo     = trim((string)($_POST['batch_no'] ?? ''));
            $location    = trim((string)($_POST['location'] ?? ''));
            $expiryDate  = trim((string)($_POST['expiry_date'] ?? ''));
            $buyPrice    = (float)($_POST['buy_price'] ?? 0);
            $sellPrice   = (float)($_POST['sell_price'] ?? 0);
            $quantity    = (int)($_POST['quantity'] ?? 0);

            if ($id <= 0 || $name === '' || $genericName === '' || $category === '' || $batchNo === '' || $expiryDate === '') {
                setFlash('error', 'All required fields must be filled to update medicine details.');
            } elseif ($buyPrice < 0 || $sellPrice <= 0 || $quantity < 0) {
                setFlash('error', 'Prices must be positive and stock quantity cannot be negative.');
            } else {
                $stmt = $pdo->prepare("
                    UPDATE medicines
                    SET name = :name,
                        generic_name = :generic_name,
                        category = :category,
                        batch_no = :batch_no,
                        location = :location,
                        expiry_date = :expiry_date,
                        buy_price = :buy_price,
                        sell_price = :sell_price,
                        quantity = :quantity
                    WHERE id = :id
                ");
                $stmt->execute([
                    ':name'         => $name,
                    ':generic_name' => $genericName,
                    ':category'     => $category,
                    ':batch_no'     => $batchNo,
                    ':location'     => $location,
                    ':expiry_date'  => $expiryDate,
                    ':buy_price'    => $buyPrice,
                    ':sell_price'   => $sellPrice,
                    ':quantity'     => $quantity,
                    ':id'           => $id,
                ]);
                setFlash('success', "Medicine '{$name}' updated successfully.");
            }
        } elseif ($action === 'delete') {
            $id = (int)($_POST['id'] ?? 0);
            if ($id > 0) {
                $stmt = $pdo->prepare('DELETE FROM medicines WHERE id = :id');
                $stmt->execute([':id' => $id]);
                setFlash('success', 'Medicine entry deleted from inventory.');
            }
        }
    } catch (PDOException $e) {
        if ($e->getCode() === '23000') {
            if ($action === 'delete') {
                setFlash('error', 'Cannot delete this medicine because it is referenced in past sales invoices. Set its quantity to 0 instead.');
            } else {
                setFlash('error', 'A medicine with the same name and batch number already exists.');
            }
        } else {
            error_log('Medicines action error: ' . $e->getMessage());
            setFlash('error', 'An unexpected database error occurred.');
        }
    }

    header('Location: medicines.php');
    exit;
}

// Fetch all medicines for display & client-side instant search
$medicines = $pdo->query("
    SELECT id, name, generic_name, category, batch_no, location, expiry_date, buy_price, sell_price, quantity, updated_at
    FROM medicines
    ORDER BY name ASC, expiry_date ASC
")->fetchAll();

$today      = date('Y-m-d');
$nearExpiry = date('Y-m-d', strtotime('+30 days'));
$flash      = getFlash();
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Medicines Inventory — <?= e(PHARMACY_NAME) ?></title>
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
                    <h1 class="page-title">Medicines Inventory</h1>
                    <p class="page-subtitle">Add, restock, edit prices, assign rack locations, and monitor expiry &amp; low stock</p>
                </div>
            </div>
            <div class="topbar-actions">
                <button type="button" class="btn btn-primary" onclick="openModal('addModal')">+ Add New Medicine</button>
            </div>
        </header>

        <main class="content-body">
            <?php if ($flash): ?>
                <div class="alert alert-<?= e($flash['type']) ?>"><?= e($flash['message']) ?></div>
            <?php endif; ?>

            <div class="card">
                <div class="card-header">
                    <div class="search-box">
                        <input
                            type="text"
                            id="liveSearch"
                            class="form-control"
                            placeholder="Search by medicine name, generic, category, batch no, or location..."
                            autocomplete="off"
                        >
                    </div>
                    <div style="display:flex; gap:0.5rem; align-items:center; flex-wrap:wrap;">
                        <select id="statusFilter" class="form-select" style="width:auto; min-width:170px;">
                            <option value="all">All Medicines (<?= count($medicines) ?>)</option>
                            <option value="low">Low Stock (&lt; 10)</option>
                            <option value="expired">Expired Only</option>
                            <option value="near">Near Expiry (30 Days)</option>
                            <option value="ok">Healthy Stock</option>
                        </select>
                        <span id="visibleCount" class="badge badge-info"><?= count($medicines) ?> shown</span>
                    </div>
                </div>

                <div class="table-responsive">
                    <table class="table" id="medicinesTable">
                        <thead>
                            <tr>
                                <th>Medicine / Generic</th>
                                <th>Category</th>
                                <th>Batch No</th>
                                <th>Expiry Date</th>
                                <th class="text-right">Buy Price</th>
                                <th class="text-right">Sell Price</th>
                                <th class="text-center">Stock</th>
                                <th class="text-center">Status</th>
                                <th class="text-center">Location</th>
                                <th class="text-center">Actions</th>
                            </tr>
                        </thead>
                        <tbody>
                        <?php if (empty($medicines)): ?>
                            <tr>
                                <td colspan="10" class="empty-state">No medicines in inventory yet. Click "+ Add New Medicine" to begin.</td>
                            </tr>
                        <?php else: ?>
                            <?php foreach ($medicines as $med):
                                $isExpired    = $med['expiry_date'] < $today;
                                $isNearExpiry = !$isExpired && $med['expiry_date'] <= $nearExpiry;
                                $isLowStock   = (int)$med['quantity'] < 10;
                                $medLocation  = trim((string)($med['location'] ?? ''));

                                $rowClass = '';
                                if ($isExpired || $isLowStock) {
                                    $rowClass = 'row-danger';
                                } elseif ($isNearExpiry) {
                                    $rowClass = 'row-warning';
                                }

                                $searchIndex = strtolower(
                                    $med['name'] . ' ' .
                                    $med['generic_name'] . ' ' .
                                    $med['category'] . ' ' .
                                    $med['batch_no'] . ' ' .
                                    $medLocation
                                );

                                $medJson = htmlspecialchars(json_encode([
                                    'id'           => (int)$med['id'],
                                    'name'         => $med['name'],
                                    'generic_name' => $med['generic_name'],
                                    'category'     => $med['category'],
                                    'batch_no'     => $med['batch_no'],
                                    'location'     => $medLocation,
                                    'expiry_date'  => $med['expiry_date'],
                                    'buy_price'    => (float)$med['buy_price'],
                                    'sell_price'   => (float)$med['sell_price'],
                                    'quantity'     => (int)$med['quantity'],
                                ], JSON_HEX_APOS | JSON_HEX_QUOT), ENT_QUOTES, 'UTF-8');
                            ?>
                            <tr
                                class="medicine-row <?= $rowClass ?>"
                                data-search="<?= e($searchIndex) ?>"
                                data-low="<?= $isLowStock ? '1' : '0' ?>"
                                data-expired="<?= $isExpired ? '1' : '0' ?>"
                                data-near="<?= $isNearExpiry ? '1' : '0' ?>"
                            >
                                <td>
                                    <strong><?= e($med['name']) ?></strong><br>
                                    <small class="text-muted"><?= e($med['generic_name']) ?></small>
                                </td>
                                <td><?= e($med['category']) ?></td>
                                <td><code><?= e($med['batch_no']) ?></code></td>
                                <td>
                                    <span class="<?= $isExpired ? 'text-danger' : ($isNearExpiry ? 'text-warning' : '') ?>">
                                        <?= e(date('M d, Y', strtotime($med['expiry_date']))) ?>
                                    </span>
                                </td>
                                <td class="text-right"><?= e(formatMoney($med['buy_price'])) ?></td>
                                <td class="text-right"><strong><?= e(formatMoney($med['sell_price'])) ?></strong></td>
                                <td class="text-center">
                                    <strong class="<?= $isLowStock ? 'text-danger' : '' ?>">
                                        <?= e((int)$med['quantity']) ?>
                                    </strong>
                                </td>
                                <td class="text-center">
                                    <div class="status-stack">
                                        <?php if ($isExpired): ?>
                                            <span class="badge badge-danger">Expired</span>
                                        <?php endif; ?>
                                        <?php if ($isNearExpiry): ?>
                                            <span class="badge badge-warning">Near Expiry</span>
                                        <?php endif; ?>
                                        <?php if ($isLowStock): ?>
                                            <span class="badge badge-danger">Low Stock</span>
                                        <?php endif; ?>
                                        <?php if (!$isExpired && !$isNearExpiry && !$isLowStock): ?>
                                            <span class="badge badge-ok">In Stock</span>
                                        <?php endif; ?>
                                    </div>
                                </td>
                                <td class="text-center">
                                    <?php if ($medLocation !== ''): ?>
                                        <span class="badge-location"><?= e($medLocation) ?></span>
                                    <?php else: ?>
                                        <span class="text-muted">&mdash;</span>
                                    <?php endif; ?>
                                </td>
                                <td class="text-center">
                                    <div class="action-group" style="justify-content:center;">
                                        <button type="button" class="btn btn-sm btn-success" onclick='openRestockModal(<?= $medJson ?>)'>
                                            + Stock
                                        </button>
                                        <button type="button" class="btn btn-sm btn-outline" onclick='openEditModal(<?= $medJson ?>)'>
                                            Edit
                                        </button>
                                        <form method="POST" action="medicines.php" style="display:inline;" onsubmit="return confirm('Delete <?= e(addslashes($med['name'])) ?>? This cannot be undone.');">
                                            <input type="hidden" name="csrf_token" value="<?= e(csrfToken()) ?>">
                                            <input type="hidden" name="action" value="delete">
                                            <input type="hidden" name="id" value="<?= e((int)$med['id']) ?>">
                                            <button type="submit" class="btn btn-sm btn-danger">Delete</button>
                                        </form>
                                    </div>
                                </td>
                            </tr>
                            <?php endforeach; ?>
                        <?php endif; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        </main>
    </div>
</div>

<!-- Add Medicine Modal -->
<div class="modal-backdrop" id="addModal" role="dialog" aria-modal="true" aria-labelledby="addModalTitle">
    <div class="modal">
        <div class="modal-header">
            <h3 id="addModalTitle">Add New Medicine</h3>
            <button type="button" class="modal-close" onclick="closeModal('addModal')">&times;</button>
        </div>
        <form method="POST" action="medicines.php">
            <input type="hidden" name="csrf_token" value="<?= e(csrfToken()) ?>">
            <input type="hidden" name="action" value="add">
            <div class="modal-body">
                <div class="form-grid">
                    <div class="form-group">
                        <label for="add_name">Medicine Name *</label>
                        <input type="text" id="add_name" name="name" class="form-control" placeholder="e.g. Napa Extend 665mg" required>
                    </div>
                    <div class="form-group">
                        <label for="add_generic">Generic Name *</label>
                        <input type="text" id="add_generic" name="generic_name" class="form-control" placeholder="e.g. Paracetamol" required>
                    </div>
                    <div class="form-group">
                        <label for="add_category">Category *</label>
                        <input type="text" id="add_category" name="category" class="form-control" placeholder="e.g. Analgesic" required>
                    </div>
                    <div class="form-group">
                        <label for="add_batch">Batch Number *</label>
                        <input type="text" id="add_batch" name="batch_no" class="form-control" placeholder="e.g. NP-2026-44" required>
                    </div>
                    <div class="form-group">
                        <label for="add_location">Shelf / Rack Location</label>
                        <input type="text" id="add_location" name="location" class="form-control" placeholder="e.g. R1, C1">
                    </div>
                    <div class="form-group">
                        <label for="add_expiry">Expiry Date *</label>
                        <input type="date" id="add_expiry" name="expiry_date" class="form-control" required>
                    </div>
                    <div class="form-group">
                        <label for="add_qty">Initial Stock Quantity *</label>
                        <input type="number" id="add_qty" name="quantity" class="form-control" min="0" value="0" required>
                    </div>
                    <div class="form-group">
                        <label for="add_buy">Buy Price (<?= e(CURRENCY_SYMBOL) ?>) *</label>
                        <input type="number" id="add_buy" name="buy_price" class="form-control" min="0" step="0.01" required>
                    </div>
                    <div class="form-group">
                        <label for="add_sell">Sell Price (<?= e(CURRENCY_SYMBOL) ?>) *</label>
                        <input type="number" id="add_sell" name="sell_price" class="form-control" min="0.01" step="0.01" required>
                    </div>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-outline" onclick="closeModal('addModal')">Cancel</button>
                <button type="submit" class="btn btn-primary">Save Medicine</button>
            </div>
        </form>
    </div>
</div>

<!-- Restock Modal -->
<div class="modal-backdrop" id="restockModal" role="dialog" aria-modal="true" aria-labelledby="restockModalTitle">
    <div class="modal" style="max-width:440px;">
        <div class="modal-header">
            <h3 id="restockModalTitle">Restock Medicine</h3>
            <button type="button" class="modal-close" onclick="closeModal('restockModal')">&times;</button>
        </div>
        <form method="POST" action="medicines.php">
            <input type="hidden" name="csrf_token" value="<?= e(csrfToken()) ?>">
            <input type="hidden" name="action" value="restock">
            <input type="hidden" name="id" id="restock_id">
            <div class="modal-body">
                <p style="margin-bottom:0.9rem; font-size:0.9rem;">
                    Adding stock to <strong id="restock_med_name"></strong><br>
                    <span class="text-muted">Current Stock: <strong id="restock_current_qty">0</strong> units</span>
                </p>
                <div class="form-group" style="margin-bottom:0.9rem;">
                    <label for="restock_added_qty">Quantity to Add (+)</label>
                    <input type="number" id="restock_added_qty" name="added_quantity" class="form-control" min="1" placeholder="Enter newly arrived units" required>
                </div>
                <div class="form-group">
                    <label for="restock_expiry">Update Expiry Date (optional)</label>
                    <input type="date" id="restock_expiry" name="expiry_date" class="form-control">
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-outline" onclick="closeModal('restockModal')">Cancel</button>
                <button type="submit" class="btn btn-success">Add Stock</button>
            </div>
        </form>
    </div>
</div>

<!-- Edit Medicine Modal -->
<div class="modal-backdrop" id="editModal" role="dialog" aria-modal="true" aria-labelledby="editModalTitle">
    <div class="modal">
        <div class="modal-header">
            <h3 id="editModalTitle">Edit Medicine Details</h3>
            <button type="button" class="modal-close" onclick="closeModal('editModal')">&times;</button>
        </div>
        <form method="POST" action="medicines.php">
            <input type="hidden" name="csrf_token" value="<?= e(csrfToken()) ?>">
            <input type="hidden" name="action" value="edit">
            <input type="hidden" name="id" id="edit_id">
            <div class="modal-body">
                <div class="form-grid">
                    <div class="form-group">
                        <label for="edit_name">Medicine Name *</label>
                        <input type="text" id="edit_name" name="name" class="form-control" required>
                    </div>
                    <div class="form-group">
                        <label for="edit_generic">Generic Name *</label>
                        <input type="text" id="edit_generic" name="generic_name" class="form-control" required>
                    </div>
                    <div class="form-group">
                        <label for="edit_category">Category *</label>
                        <input type="text" id="edit_category" name="category" class="form-control" required>
                    </div>
                    <div class="form-group">
                        <label for="edit_batch">Batch Number *</label>
                        <input type="text" id="edit_batch" name="batch_no" class="form-control" required>
                    </div>
                    <div class="form-group">
                        <label for="edit_location">Shelf / Rack Location</label>
                        <input type="text" id="edit_location" name="location" class="form-control" placeholder="e.g. R1, C1">
                    </div>
                    <div class="form-group">
                        <label for="edit_expiry">Expiry Date *</label>
                        <input type="date" id="edit_expiry" name="expiry_date" class="form-control" required>
                    </div>
                    <div class="form-group">
                        <label for="edit_qty">Stock Quantity *</label>
                        <input type="number" id="edit_qty" name="quantity" class="form-control" min="0" required>
                    </div>
                    <div class="form-group">
                        <label for="edit_buy">Buy Price (<?= e(CURRENCY_SYMBOL) ?>) *</label>
                        <input type="number" id="edit_buy" name="buy_price" class="form-control" min="0" step="0.01" required>
                    </div>
                    <div class="form-group">
                        <label for="edit_sell">Sell Price (<?= e(CURRENCY_SYMBOL) ?>) *</label>
                        <input type="number" id="edit_sell" name="sell_price" class="form-control" min="0.01" step="0.01" required>
                    </div>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-outline" onclick="closeModal('editModal')">Cancel</button>
                <button type="submit" class="btn btn-primary">Update Medicine</button>
            </div>
        </form>
    </div>
</div>

<script>
(function () {
    window.openModal = function (id) {
        const el = document.getElementById(id);
        if (el) el.classList.add('open');
    };

    window.closeModal = function (id) {
        const el = document.getElementById(id);
        if (el) el.classList.remove('open');
    };

    window.openRestockModal = function (med) {
        document.getElementById('restock_id').value = med.id;
        document.getElementById('restock_med_name').textContent = med.name + ' (' + med.batch_no + ')';
        document.getElementById('restock_current_qty').textContent = med.quantity;
        document.getElementById('restock_added_qty').value = '';
        document.getElementById('restock_expiry').value = med.expiry_date;
        openModal('restockModal');
        document.getElementById('restock_added_qty').focus();
    };

    window.openEditModal = function (med) {
        document.getElementById('edit_id').value = med.id;
        document.getElementById('edit_name').value = med.name;
        document.getElementById('edit_generic').value = med.generic_name;
        document.getElementById('edit_category').value = med.category;
        document.getElementById('edit_batch').value = med.batch_no;
        document.getElementById('edit_location').value = med.location || '';
        document.getElementById('edit_expiry').value = med.expiry_date;
        document.getElementById('edit_buy').value = med.buy_price.toFixed(2);
        document.getElementById('edit_sell').value = med.sell_price.toFixed(2);
        document.getElementById('edit_qty').value = med.quantity;
        openModal('editModal');
    };

    document.querySelectorAll('.modal-backdrop').forEach(function (backdrop) {
        backdrop.addEventListener('click', function (e) {
            if (e.target === backdrop) backdrop.classList.remove('open');
        });
    });

    document.addEventListener('keydown', function (e) {
        if (e.key === 'Escape') {
            document.querySelectorAll('.modal-backdrop.open').forEach(function (m) {
                m.classList.remove('open');
            });
        }
    });

    const searchInput  = document.getElementById('liveSearch');
    const statusFilter = document.getElementById('statusFilter');
    const visibleBadge = document.getElementById('visibleCount');
    const rows         = Array.from(document.querySelectorAll('.medicine-row'));

    function filterTable() {
        const query  = searchInput.value.trim().toLowerCase();
        const status = statusFilter.value;
        let visible  = 0;

        rows.forEach(function (row) {
            const haystack  = row.getAttribute('data-search') || '';
            const isLow     = row.getAttribute('data-low') === '1';
            const isExpired = row.getAttribute('data-expired') === '1';
            const isNear    = row.getAttribute('data-near') === '1';

            const matchesText = query === '' || haystack.includes(query);
            let matchesStatus = true;

            if (status === 'low') matchesStatus = isLow;
            else if (status === 'expired') matchesStatus = isExpired;
            else if (status === 'near') matchesStatus = isNear;
            else if (status === 'ok') matchesStatus = !isLow && !isExpired && !isNear;

            if (matchesText && matchesStatus) {
                row.style.display = '';
                visible++;
            } else {
                row.style.display = 'none';
            }
        });

        visibleBadge.textContent = visible + ' shown';
    }

    searchInput.addEventListener('input', filterTable);
    statusFilter.addEventListener('change', filterTable);
})();
</script>
</body>
</html>
