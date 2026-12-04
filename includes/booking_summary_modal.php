<style>
.booking-summary-row { cursor: pointer; }
.booking-summary-row:focus-visible { outline: 2px solid #0d6efd; outline-offset: -2px; }
</style>

<?php foreach ($myBookings as $booking): ?>
    <?php
        $bookingId = (int)$booking['booking_id'];
        $addonTotal = 0.0;
        foreach ($booking['addons'] as $addon) {
            $addonTotal += (float)$addon['AO_subtotal'];
        }
        $passengerFareSubtotal = 0.0;
        foreach ($booking['passengers'] as $passenger) {
            $passengerFareSubtotal += (float)$passenger['p_fare'];
        }
        $operationalTopUp = max(0, (float)$booking['b_booking_total'] - $passengerFareSubtotal);
    ?>
    <template id="booking-summary-<?= $bookingId ?>">
        <div class="row g-3 mb-3">
            <div class="col-sm-6"><strong>Trip date:</strong> <?= htmlspecialchars(date('d M Y', strtotime($booking['b_date']))) ?></div>
            <div class="col-sm-6"><strong>Passengers:</strong> <?= (int)$booking['b_passengercount'] ?></div>
            <div class="col-sm-6"><strong>Admin approval:</strong> <?= htmlspecialchars($booking['b_admin_approval'] ?? 'Pending') ?></div>
            <div class="col-sm-6"><strong>Trip status:</strong> <?= htmlspecialchars($booking['b_status'] ?? 'Pending') ?></div>
        </div>

        <?php if (($booking['b_admin_approval'] ?? '') === 'Rejected' && !empty($booking['b_rejection_reason'])): ?>
            <div class="alert alert-danger"><strong>Rejection reason:</strong><br><?= nl2br(htmlspecialchars($booking['b_rejection_reason'])) ?></div>
        <?php endif; ?>

        <h6 class="fw-bold mt-4">Passenger fares</h6>
        <div class="table-responsive">
            <table class="table table-sm">
                <thead><tr><th>Passenger</th><th>Nationality</th><th>Age / fare type</th><th class="text-end">Fare</th></tr></thead>
                <tbody>
                    <?php if (empty($booking['passengers'])): ?>
                        <tr><td colspan="4" class="text-muted">Passenger details are unavailable.</td></tr>
                    <?php else: ?>
                        <?php foreach ($booking['passengers'] as $passenger): ?>
                            <tr>
                                <td><?= htmlspecialchars($passenger['p_fullname']) ?></td>
                                <td><?= htmlspecialchars($passenger['p_nationality']) ?></td>
                                <td>
                                    <?= $passenger['p_age'] !== null ? (int)$passenger['p_age'] . ' years' : 'Age unavailable' ?>
                                    / <?= htmlspecialchars($passenger['p_category'] ?? 'Adult') ?>
                                </td>
                                <td class="text-end">RM <?= number_format((float)$passenger['p_fare'], 2) ?></td>
                            </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>
                <tfoot>
                    <tr><th colspan="3" class="text-end">Passenger fare subtotal</th><th class="text-end">RM <?= number_format($passengerFareSubtotal, 2) ?></th></tr>
                    <?php if ($operationalTopUp > 0): ?>
                        <tr><th colspan="3" class="text-end">Minimum operating top-up</th><th class="text-end">RM <?= number_format($operationalTopUp, 2) ?></th></tr>
                    <?php endif; ?>
                </tfoot>
            </table>
        </div>

        <h6 class="fw-bold mt-4">Activity add-ons</h6>
        <div class="table-responsive">
            <table class="table table-sm">
                <thead><tr><th>Activity</th><th>Quantity</th><th class="text-end">Unit price</th><th class="text-end">Subtotal</th></tr></thead>
                <tbody>
                    <?php if (empty($booking['addons'])): ?>
                        <tr><td colspan="4" class="text-muted">No activity add-ons selected.</td></tr>
                    <?php else: ?>
                        <?php foreach ($booking['addons'] as $addon): ?>
                            <?php
                                $quantity = (int)$addon['AO_quantityBooked'];
                                $unitPrice = $quantity > 0
                                    ? (float)$addon['AO_subtotal'] / $quantity
                                    : (float)$addon['A_price'];
                            ?>
                            <tr>
                                <td><?= htmlspecialchars($addon['A_name']) ?></td>
                                <td><?= $quantity ?></td>
                                <td class="text-end">RM <?= number_format($unitPrice, 2) ?></td>
                                <td class="text-end">RM <?= number_format((float)$addon['AO_subtotal'], 2) ?></td>
                            </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </tbody>
                <tfoot>
                    <tr><th colspan="3" class="text-end">Activity subtotal</th><th class="text-end">RM <?= number_format($addonTotal, 2) ?></th></tr>
                    <tr><th colspan="3" class="text-end">Total booking amount due</th><th class="text-end">RM <?= number_format((float)$booking['b_totaloutstandingbalance'], 2) ?></th></tr>
                </tfoot>
            </table>
        </div>
    </template>
<?php endforeach; ?>

<div class="modal fade" id="bookingSummaryModal" tabindex="-1" aria-labelledby="bookingSummaryModalTitle" aria-hidden="true">
    <div class="modal-dialog modal-lg modal-dialog-scrollable">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title fw-bold" id="bookingSummaryModalTitle">Booking Summary</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body" id="bookingSummaryModalBody"></div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Close</button>
            </div>
        </div>
    </div>
</div>

<script>
document.querySelectorAll('.booking-summary-row').forEach(function (row) {
    function showSummary() {
        const template = document.getElementById(row.dataset.summaryTemplate);
        if (!template) return;

        const bookingNumber = row.querySelector('td').textContent.trim();
        document.getElementById('bookingSummaryModalTitle').textContent = 'Booking Summary ' + bookingNumber;
        document.getElementById('bookingSummaryModalBody').replaceChildren(template.content.cloneNode(true));
        bootstrap.Modal.getOrCreateInstance(document.getElementById('bookingSummaryModal')).show();
    }

    row.addEventListener('click', function (event) {
        if (event.target.closest('a, button, input, select, textarea, form, label')) return;
        showSummary();
    });

    row.addEventListener('keydown', function (event) {
        if (event.key === 'Enter' || event.key === ' ') {
            event.preventDefault();
            showSummary();
        }
    });
});
</script>
