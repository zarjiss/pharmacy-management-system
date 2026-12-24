<?php
declare(strict_types=1);

require_once __DIR__ . '/config/db.php';
requireAuth();

$today = date('Y-m-d');
$errorMessage = '';

// Process Sale Submission inside a strict MySQL Transaction
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verifyCsrf($_POST['csrf_token'] ?? null)) {
        $errorMessage = 'Invalid security token. Please refresh and try again.';
    } else {
        $customerName  = trim((string)($_POST['customer_name'] ?? ''));
        $customerPhone = trim((string)($_POST['customer_phone'] ?? ''));
        $discountInput = round((float)($_POST['discount'] ?? 0), 2);
        $rawCart       = (string)($_POST['cart_json'] ?? '[]');
        $decodedCart   = json_decode($rawCart, true);

        if ($customerName === '') {
            $customerName = 'Walk-in Customer';
        }
        if ($customerPhone === '') {
            $customerPhone = null;
        }

        if (!is_array($decodedCart) || count($decodedCart) === 0) {
            $errorMessage = 'Your billing cart is empty. Please add at least one medicine.';
        } elseif ($discountInput < 0) {
            $errorMessage = 'Discount cannot be negative.';
        } else {
            $requestedQty = [];
            foreach ($decodedCart as $entry) {
                $medId = (int)($entry['id'] ?? 0);
                $qty   = (int)($entry['qty'] ?? 0);
                if ($medId <= 0 || $qty <= 0) {
                    $errorMessage = 'Invalid medicine or quantity in cart.';
                    break;
                }
                $requestedQty[$medId] = ($requestedQty[$medId] ?? 0) + $qty;
            }

            if ($errorMessage === '') {
                try {
                    $pdo->beginTransaction();

                    $lockStmt = $pdo->prepare("
                        SELECT id, name, batch_no, expiry_date, sell_price, quantity
                        FROM medicines
                        WHERE id = :id
                        FOR UPDATE
                    ");

                    $verifiedItems = [];
                    $subtotal = 0.00;

                    foreach ($requestedQty as $medId => $qty) {
                        $lockStmt->execute([':id' => $medId]);
                        $med = $lockStmt->fetch();

                        if (!$med) {
                            throw new RuntimeException("Medicine ID #{$medId} was not found.");
                        }
                        if ($med['expiry_date'] < $today) {
                            throw new RuntimeException("Cannot sell '{$med['name']}' (Batch {$med['batch_no']}) because it is expired.");
                        }
                        if ((int)$med['quantity'] < $qty) {
                            throw new RuntimeException(
                                "Insufficient stock for '{$med['name']}'. Requested: {$qty}, Available: {$med['quantity']}."
                            );
                        }

                        $unitPrice = round((float)$med['sell_price'], 2);
                        $lineTotal = round($unitPrice * $qty, 2);
                        $subtotal  = round($subtotal + $lineTotal, 2);

                        $verifiedItems[] = [
                            'medicine_id' => (int)$med['id'],
                            'quantity'    => $qty,
                            'unit_price'  => $unitPrice,
                            'total_price' => $lineTotal,
                        ];
                    }

                    if ($discountInput > $subtotal) {
                        throw new RuntimeException('Discount cannot exceed the subtotal amount.');
                    }

                    $grandTotal = round($subtotal - $discountInput, 2);
                    $invoiceNo  = 'INV-' . date('Ymd') . '-' . strtoupper(substr(bin2hex(random_bytes(3)), 0, 6));

                    // 1. Insert Sale Header
                    $saleStmt = $pdo->prepare("
                        INSERT INTO sales (invoice_no, customer_name, customer_phone, subtotal, discount, grand_total, sale_date)
                        VALUES (:invoice_no, :customer_name, :customer_phone, :subtotal, :discount, :grand_total, NOW())
                    ");
                    $saleStmt->execute([
                        ':invoice_no'     => $invoiceNo,
                        ':customer_name'  => $customerName,
                        ':customer_phone' => $customerPhone,
                        ':subtotal'       => $subtotal,
                        ':discount'       => $discountInput,
                        ':grand_total'    => $grandTotal,
                    ]);
                    $saleId = (int)$pdo->lastInsertId();

                    // 2. Insert Sale Items & Deduct Inventory Stock
                    $itemStmt = $pdo->prepare("
                        INSERT INTO sale_items (sale_id, medicine_id, quantity, unit_price, total_price)
                        VALUES (:sale_id, :medicine_id, :quantity, :unit_price, :total_price)
                    ");
                    $deductStmt = $pdo->prepare("
                        UPDATE medicines
                        SET quantity = quantity - :sold_qty
                        WHERE id = :id AND quantity >= :min_qty
                    ");

                    foreach ($verifiedItems as $line) {
                        $itemStmt->execute([
                            ':sale_id'     => $saleId,
                            ':medicine_id' => $line['medicine_id'],
                            ':quantity'    => $line['quantity'],
                            ':unit_price'  => $line['unit_price'],
                            ':total_price' => $line['total_price'],
                        ]);

                        $deductStmt->execute([
                            ':sold_qty' => $line['quantity'],
                            ':id'       => $line['medicine_id'],
                            ':min_qty'  => $line['quantity'],
                        ]);

                        if ($deductStmt->rowCount() !== 1) {
                            throw new RuntimeException('Stock deduction conflict detected. Transaction rolled back.');
                        }
                    }

                    $pdo->commit();

                    header("Location: invoice.php?id={$saleId}&created=1");
                    exit;
                } catch (Throwable $e) {
                    if ($pdo->inTransaction()) {
                        $pdo->rollBack();
                    }
                    $errorMessage = $e instanceof RuntimeException
                        ? $e->getMessage()
                        : 'Failed to process sale. The transaction was rolled back safely.';
                }
            }
        }
    }
}

// Fetch medicines catalog for interactive POS selector (including shelf location)
$medicines = $pdo->query("
    SELECT id, name, generic_name, category, batch_no, location, expiry_date, sell_price, quantity
    FROM medicines
    ORDER BY name ASC, expiry_date ASC
")->fetchAll();
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Point of Sale — <?= e(PHARMACY_NAME) ?></title>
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
                    <h1 class="page-title">Point of Sale (POS)</h1>
                    <p class="page-subtitle">Fast billing with live stock validation, shelf location &amp; automatic deduction</p>
                </div>
            </div>
            <div class="topbar-actions">
                <a href="medicines.php" class="btn btn-outline">Inventory</a>
            </div>
        </header>

        <main class="content-body">
            <?php if ($errorMessage !== ''): ?>
                <div class="alert alert-error" role="alert"><?= e($errorMessage) ?></div>
            <?php endif; ?>

            <div class="pos-grid">
                <!-- Left Column: Interactive Medicine Selector -->
                <section class="card">
                    <div class="card-header">
                        <h2 class="card-title">Select Medicines</h2>
                        <span class="badge badge-info"><?= count($medicines) ?> catalog items</span>
                    </div>
                    <div class="card-body">
                        <div class="form-group" style="margin-bottom:0.9rem;">
                            <input
                                type="text"
                                id="posSearch"
                                class="form-control"
                                placeholder="Search medicine by name, generic, batch, or location..."
                                autocomplete="off"
                                autofocus
                            >
                        </div>

                        <div class="medicine-picker-list" id="medicinePicker">
                            <?php if (empty($medicines)): ?>
                                <div class="empty-state">No medicines available. Add stock in Inventory first.</div>
                            <?php else: ?>
                                <?php foreach ($medicines as $med):
                                    $isExpired   = $med['expiry_date'] < $today;
                                    $outOfStock  = (int)$med['quantity'] <= 0;
                                    $disabled    = $isExpired || $outOfStock;
                                    $medLocation = trim((string)($med['location'] ?? ''));

                                    $searchKey = strtolower(
                                        $med['name'] . ' ' .
                                        $med['generic_name'] . ' ' .
                                        $med['batch_no'] . ' ' .
                                        $med['category'] . ' ' .
                                        $medLocation
                                    );

                                    $itemPayload = htmlspecialchars(json_encode([
                                        'id'       => (int)$med['id'],
                                        'name'     => $med['name'],
                                        'batch'    => $med['batch_no'],
                                        'location' => $medLocation,
                                        'price'    => (float)$med['sell_price'],
                                        'stock'    => (int)$med['quantity'],
                                    ], JSON_HEX_APOS | JSON_HEX_QUOT), ENT_QUOTES, 'UTF-8');
                                ?>
                                <div class="picker-item <?= $disabled ? 'disabled' : '' ?>" data-search="<?= e($searchKey) ?>">
                                    <div class="picker-info">
                                        <div class="picker-title-row">
                                            <strong><?= e($med['name']) ?></strong>
                                            <?php if ($medLocation !== ''): ?>
                                                <span class="picker-loc-inline">Location (<?= e($medLocation) ?>)</span>
                                            <?php endif; ?>
                                        </div>
                                        <small>
                                            <?= e($med['generic_name']) ?> &bull; Batch: <?= e($med['batch_no']) ?> &bull;
                                            Exp: <?= e(date('M Y', strtotime($med['expiry_date']))) ?>
                                        </small>
                                    </div>
                                    <div class="picker-meta">
                                        <div>
                                            <div class="picker-price"><?= e(formatMoney($med['sell_price'])) ?></div>
                                            <?php if ($isExpired): ?>
                                                <span class="badge badge-danger">Expired</span>
                                            <?php elseif ($outOfStock): ?>
                                                <span class="badge badge-danger">Out of Stock</span>
                                            <?php elseif ((int)$med['quantity'] < 10): ?>
                                                <span class="badge badge-warning">Stock: <?= e((int)$med['quantity']) ?></span>
                                            <?php else: ?>
                                                <span class="badge badge-ok">Stock: <?= e((int)$med['quantity']) ?></span>
                                            <?php endif; ?>
                                        </div>
                                        <button
                                            type="button"
                                            class="btn btn-sm btn-primary"
                                            <?= $disabled ? 'disabled style="opacity:0.45; cursor:not-allowed;"' : '' ?>
                                            onclick='addToCart(<?= $itemPayload ?>)'
                                        >
                                            + Add
                                        </button>
                                    </div>
                                </div>
                                <?php endforeach; ?>
                            <?php endif; ?>
                        </div>
                    </div>
                </section>

                <!-- Right Column: Dynamic Billing Cart & Checkout -->
                <section class="card">
                    <div class="card-header">
                        <h2 class="card-title">Current Bill / Cart</h2>
                        <button type="button" class="btn btn-sm btn-outline" id="clearCartBtn">Clear Cart</button>
                    </div>
                    <div class="card-body">
                        <form method="POST" action="pos.php" id="posForm">
                            <input type="hidden" name="csrf_token" value="<?= e(csrfToken()) ?>">
                            <input type="hidden" name="cart_json" id="cartJsonInput" value="[]">

                            <div class="form-grid" style="margin-bottom:1rem;">
                                <div class="form-group">
                                    <label for="customer_name">Customer Name</label>
                                    <input
                                        type="text"
                                        id="customer_name"
                                        name="customer_name"
                                        class="form-control"
                                        placeholder="Walk-in Customer"
                                        value="<?= e($_POST['customer_name'] ?? '') ?>"
                                    >
                                </div>
                                <div class="form-group">
                                    <label for="customer_phone">Customer Phone (Optional)</label>
                                    <input
                                        type="text"
                                        id="customer_phone"
                                        name="customer_phone"
                                        class="form-control"
                                        placeholder="e.g. 017XXXXXXXX"
                                        value="<?= e($_POST['customer_phone'] ?? '') ?>"
                                    >
                                </div>
                            </div>

                            <div class="table-responsive" style="border:1px solid var(--border); border-radius:var(--radius-sm);">
                                <table class="table">
                                    <thead>
                                        <tr>
                                            <th>Medicine</th>
                                            <th class="text-right">Price</th>
                                            <th class="text-center">Qty</th>
                                            <th class="text-right">Total</th>
                                            <th class="text-center"></th>
                                        </tr>
                                    </thead>
                                    <tbody id="cartBody">
                                        <tr>
                                            <td colspan="5" class="empty-state">Cart is empty. Click "+ Add" on a medicine to start billing.</td>
                                        </tr>
                                    </tbody>
                                </table>
                            </div>

                            <div id="cartAlert" class="alert alert-warning" style="display:none; margin-top:0.85rem; margin-bottom:0;"></div>

                            <div class="summary-box">
                                <div class="summary-row">
                                    <span>Subtotal</span>
                                    <strong id="subtotalDisplay"><?= e(CURRENCY_SYMBOL) ?>0.00</strong>
                                </div>
                                <div class="summary-row">
                                    <label for="discountInput" style="font-weight:500;">Discount (<?= e(CURRENCY_SYMBOL) ?>)</label>
                                    <input
                                        type="number"
                                        id="discountInput"
                                        name="discount"
                                        class="form-control"
                                        style="width:130px; text-align:right; padding:0.4rem 0.6rem;"
                                        min="0"
                                        step="0.01"
                                        value="0.00"
                                    >
                                </div>
                                <div class="summary-row grand-total">
                                    <span>Grand Total</span>
                                    <span id="grandTotalDisplay"><?= e(CURRENCY_SYMBOL) ?>0.00</span>
                                </div>
                            </div>

                            <button type="submit" class="btn btn-primary" id="completeSaleBtn" style="width:100%; margin-top:1rem; padding:0.8rem; font-size:0.98rem;">
                                Complete Sale &amp; Print Invoice
                            </button>
                        </form>
                    </div>
                </section>
            </div>
        </main>
    </div>
</div>

<script>
(function () {
    const CURRENCY = <?= json_encode(CURRENCY_SYMBOL) ?>;
    const cart = new Map();

    const posSearch       = document.getElementById('posSearch');
    const pickerItems     = Array.from(document.querySelectorAll('.picker-item'));
    const cartBody        = document.getElementById('cartBody');
    const cartAlert       = document.getElementById('cartAlert');
    const subtotalDisplay = document.getElementById('subtotalDisplay');
    const discountInput   = document.getElementById('discountInput');
    const grandTotalDisp  = document.getElementById('grandTotalDisplay');
    const cartJsonInput   = document.getElementById('cartJsonInput');
    const posForm         = document.getElementById('posForm');
    const clearCartBtn    = document.getElementById('clearCartBtn');

    function showNotice(msg) {
        cartAlert.textContent = msg;
        cartAlert.style.display = 'flex';
        clearTimeout(showNotice._timer);
        showNotice._timer = setTimeout(function () {
            cartAlert.style.display = 'none';
        }, 3500);
    }

    function escapeHtml(str) {
        const div = document.createElement('div');
        div.textContent = str;
        return div.innerHTML;
    }

    function money(val) {
        return CURRENCY + Number(val).toFixed(2);
    }

    function recalculateTotals() {
        let subtotal = 0;
        cart.forEach(function (item) {
            subtotal += item.price * item.qty;
        });

        let discount = parseFloat(discountInput.value);
        if (isNaN(discount) || discount < 0) discount = 0;
        if (discount > subtotal) {
            discount = subtotal;
            discountInput.value = discount.toFixed(2);
            showNotice('Discount was capped at the subtotal amount.');
        }

        const grandTotal = Math.max(0, subtotal - discount);
        subtotalDisplay.textContent = money(subtotal);
        grandTotalDisp.textContent  = money(grandTotal);
    }

    function renderCart() {
        if (cart.size === 0) {
            cartBody.innerHTML = '<tr><td colspan="5" class="empty-state">Cart is empty. Click "+ Add" on a medicine to start billing.</td></tr>';
            recalculateTotals();
            return;
        }

        let html = '';
        cart.forEach(function (item) {
            const lineTotal = item.price * item.qty;
            const locText = item.location ? ' &bull; Loc: ' + escapeHtml(item.location) : '';
            html += `
                <tr>
                    <td>
                        <strong>${escapeHtml(item.name)}</strong><br>
                        <small class="text-muted">Batch: ${escapeHtml(item.batch)}${locText} &bull; Max: ${item.stock}</small>
                    </td>
                    <td class="text-right">${money(item.price)}</td>
                    <td class="text-center">
                        <input
                            type="number"
                            class="qty-input"
                            min="1"
                            max="${item.stock}"
                            value="${item.qty}"
                            onchange="updateCartQty(${item.id}, this.value)"
                        >
                    </td>
                    <td class="text-right"><strong>${money(lineTotal)}</strong></td>
                    <td class="text-center">
                        <button type="button" class="btn btn-sm btn-danger" onclick="removeFromCart(${item.id})" title="Remove">&times;</button>
                    </td>
                </tr>
            `;
        });

        cartBody.innerHTML = html;
        recalculateTotals();
    }

    window.addToCart = function (med) {
        const existing = cart.get(med.id);
        if (existing) {
            if (existing.qty >= existing.stock) {
                showNotice('Maximum available stock (' + existing.stock + ') reached for ' + existing.name + '.');
                return;
            }
            existing.qty += 1;
        } else {
            if (med.stock <= 0) {
                showNotice(med.name + ' is out of stock.');
                return;
            }
            cart.set(med.id, {
                id: med.id,
                name: med.name,
                batch: med.batch,
                location: med.location || '',
                price: Number(med.price),
                stock: Number(med.stock),
                qty: 1
            });
        }
        renderCart();
    };

    window.updateCartQty = function (id, rawVal) {
        const item = cart.get(id);
        if (!item) return;

        let qty = parseInt(rawVal, 10);
        if (isNaN(qty) || qty < 1) {
            qty = 1;
        } else if (qty > item.stock) {
            qty = item.stock;
            showNotice('Only ' + item.stock + ' units available for ' + item.name + '.');
        }
        item.qty = qty;
        renderCart();
    };

    window.removeFromCart = function (id) {
        cart.delete(id);
        renderCart();
    };

    clearCartBtn.addEventListener('click', function () {
        cart.clear();
        discountInput.value = '0.00';
        renderCart();
    });

    discountInput.addEventListener('input', recalculateTotals);

    posSearch.addEventListener('input', function () {
        const q = posSearch.value.trim().toLowerCase();
        pickerItems.forEach(function (el) {
            const hay = el.getAttribute('data-search') || '';
            el.style.display = (q === '' || hay.includes(q)) ? 'flex' : 'none';
        });
    });

    posForm.addEventListener('submit', function (e) {
        if (cart.size === 0) {
            e.preventDefault();
            showNotice('Please add at least one medicine before completing the sale.');
            return;
        }

        const payload = [];
        cart.forEach(function (item) {
            payload.push({ id: item.id, qty: item.qty });
        });
        cartJsonInput.value = JSON.stringify(payload);
    });
})();
</script>
</body>
</html>
