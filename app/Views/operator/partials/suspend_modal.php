<?php
/**
 * Shared Suspend Reason pop-up modal for Owners, Drivers, and Vehicles management pages.
 *
 * @var string $csrfToken
 * @var callable $e
 */
$e = $e ?? static fn($v): string => htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8');
$csrfToken = $csrfToken ?? '';
?>
<!-- Pop-up Modal: Suspend Reason (Remark) -->
<div class="modal-backdrop" id="suspendModal" role="dialog" aria-modal="true" aria-labelledby="suspendModalTitle" hidden>
    <div class="modal modal-md">
        <header class="modal-head">
            <div>
                <h2 id="suspendModalTitle">Suspend Record</h2>
                <p id="suspendModalSub">Provide a reason for suspending this record. It will be saved as a remark.</p>
            </div>
            <button type="button" class="modal-close" data-close-modal aria-label="Close popup">&times;</button>
        </header>

        <form id="suspendReasonForm" method="post" action="">
            <input type="hidden" name="_token" value="<?= $e($csrfToken) ?>">
            <input type="hidden" name="record_id" id="suspendRecordId" value="">
            <input type="hidden" name="vehicle_id" id="suspendVehicleId" value="">
            <input type="hidden" name="return_to" id="suspendReturnTo" value="">
            <input type="hidden" name="target_suspended" value="1">

            <div class="modal-body">
                <section class="form-card">
                    <label class="field">
                        <span class="lbl">Suspension Reason / Remark <span class="req">*</span></span>
                        <textarea name="remark" id="suspendRemarkInput" rows="4" maxlength="500"
                                  placeholder="Enter the reason for suspension (e.g. Expired documents, disciplinary action, pending inspection)..."
                                  required></textarea>
                    </label>
                </section>
            </div>

            <footer class="modal-foot">
                <button type="button" class="btn-line pill" data-close-modal>Cancel</button>
                <button type="submit" class="btn-primary push" style="background:#b42318;box-shadow:0 4px 12px rgba(180,35,24,0.22)">Confirm Suspension</button>
            </footer>
        </form>
    </div>
</div>
