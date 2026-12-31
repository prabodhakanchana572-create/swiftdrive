<?php
/**
 * SwiftDrive Rentals - Staff Customer Inquiries Panel
 * Include inside dashboards/staff.php so staff can view & mark inquiries read.
 */

require_once __DIR__ . '/inquiry_helper.php';

$staff_inquiries = swiftdrive_fetch_inquiries(12);
$staff_new_inquiries = swiftdrive_count_new_inquiries();
$staff_csrf = function_exists('csrf_token') ? csrf_token() : ($_SESSION['csrf_token'] ?? '');
?>
<section class="card border-0 shadow-sm rounded-4 p-4 bg-white mb-4" id="customer-inquiries">
    <div class="d-flex justify-content-between align-items-center mb-3">
        <div>
            <h4 class="fw-bold mb-0" style="color: #0f3b57;">Customer Inquiries</h4>
            <div class="small text-muted">Submitted via Contact page — synced with Admin Control Panel</div>
        </div>
        <span class="badge bg-primary-subtle text-primary border px-3 py-2 rounded-pill">
            <?= (int)$staff_new_inquiries ?> New
        </span>
    </div>

    <?php if (empty($staff_inquiries)): ?>
        <p class="text-muted small mb-0">No inquiries found.</p>
    <?php else: ?>
        <div class="list-group list-group-flush">
            <?php foreach ($staff_inquiries as $inq): ?>
                <?php $is_new = (($inq['status'] ?? 'new') === 'new' || ($inq['status'] ?? '') === ''); ?>
                <div class="list-group-item px-0 py-3">
                    <div class="d-flex flex-column flex-md-row justify-content-between align-items-md-start gap-2">
                        <div>
                            <div class="fw-bold text-dark"><?= htmlspecialchars((string)($inq['subject'] ?? 'General Inquiry')) ?></div>
                            <div class="small text-muted">
                                <?= htmlspecialchars((string)($inq['full_name'] ?? 'Customer')) ?>
                                &bull; <?= htmlspecialchars((string)($inq['email'] ?? '')) ?>
                                <?php if (!empty($inq['phone'])): ?>
                                    &bull; <?= htmlspecialchars((string)$inq['phone']) ?>
                                <?php endif; ?>
                            </div>
                            <p class="small mb-0 mt-1"><?= htmlspecialchars((string)($inq['message'] ?? '')) ?></p>
                        </div>
                        <div class="text-md-end flex-shrink-0">
                            <span class="badge <?= $is_new ? 'bg-primary' : 'bg-secondary' ?> text-uppercase mb-1">
                                <?= htmlspecialchars($is_new ? 'new' : (string)$inq['status']) ?>
                            </span>
                            <?php if ($is_new): ?>
                                <form method="POST" action="staff.php" class="mt-1">
                                    <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($staff_csrf) ?>">
                                    <input type="hidden" name="action" value="mark_inquiry_read">
                                    <input type="hidden" name="inquiry_id" value="<?= (int)$inq['id'] ?>">
                                    <button type="submit" class="btn btn-sm btn-outline-secondary rounded-pill px-3">Mark Read</button>
                                </form>
                            <?php endif; ?>
                        </div>
                    </div>
                </div>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>
</section>
