<?php
/** Add-user form. Expects $services, $branches, $embed. */
$embed = !empty($embed);
?>
<form id="addUserForm" method="POST" action="add-user.php" class="add-user-form">
    <div id="addUserFormAlert"></div>
    <div class="add-user-grid">
        <h6 class="add-user-section add-user-span">User Details</h6>

        <div>
            <label class="form-label" for="addUserUsername">Username <span class="text-danger">*</span></label>
            <input type="text" class="form-control" id="addUserUsername" name="username" required
                   value="<?php echo htmlspecialchars($_POST['username'] ?? ''); ?>">
        </div>
        <div>
            <label class="form-label" for="role">Role <span class="text-danger">*</span></label>
            <select class="form-select" name="role" id="role" required>
                <option value="admin" <?php echo (($_POST['role'] ?? 'admin') === 'admin') ? 'selected' : ''; ?>>Admin</option>
                <option value="dentist" <?php echo (($_POST['role'] ?? '') === 'dentist') ? 'selected' : ''; ?>>Dentist</option>
                <option value="receptionist" <?php echo (($_POST['role'] ?? '') === 'receptionist') ? 'selected' : ''; ?>>Receptionist</option>
            </select>
        </div>

        <div>
            <label class="form-label" for="addUserEmail">Email <span class="text-danger">*</span></label>
            <input type="email" class="form-control" id="addUserEmail" name="email" required
                   value="<?php echo htmlspecialchars($_POST['email'] ?? ''); ?>">
        </div>
        <div>
            <label class="form-label" for="addUserPhone">Phone</label>
            <input type="tel" class="form-control" id="addUserPhone" name="phone" maxlength="11" pattern="09[0-9]{9}" placeholder="09XXXXXXXXX"
                   value="<?php echo htmlspecialchars($_POST['phone'] ?? ''); ?>">
        </div>

        <div>
            <label class="form-label" for="addUserFullName">Full Name <span class="text-danger">*</span></label>
            <input type="text" class="form-control" id="addUserFullName" name="full_name" required
                   value="<?php echo htmlspecialchars($_POST['full_name'] ?? ''); ?>">
        </div>
        <div>
            <label class="form-label" for="addUserBranch">Assigned Branch <span class="text-danger">*</span></label>
            <select class="form-select" id="addUserBranch" name="branch_id">
                <?php $branches->data_seek(0); while ($branch = $branches->fetch_assoc()): ?>
                    <option value="<?php echo (int)$branch['branch_id']; ?>" <?php echo (($_POST['branch_id'] ?? '') == $branch['branch_id']) ? 'selected' : ''; ?>>
                        <?php echo htmlspecialchars($branch['branch_name']); ?>
                    </option>
                <?php endwhile; ?>
            </select>
        </div>

        <div class="add-user-span" id="dentistFields" style="display: none;">
            <h6 class="add-user-section">Dentist Information</h6>
            <div class="add-user-grid">
                <div>
                    <label class="form-label" for="addUserLicense">License Number</label>
                    <input type="text" class="form-control" id="addUserLicense" name="license_number"
                           value="<?php echo htmlspecialchars($_POST['license_number'] ?? ''); ?>">
                </div>

                <div class="add-user-span">
                    <div class="alert alert-light border mb-0 py-2">
                        <i class="bi bi-check2-circle text-success me-1"></i>
                        This dentist can perform <strong>all active clinic services</strong>; every service is linked automatically.
                        Their availability is limited to the assigned branch, and a default weekly schedule is created automatically.
                    </div>
                </div>
            </div>
        </div>

        <div class="alert alert-info add-user-span mb-0">
            <i class="bi bi-info-circle"></i> A temporary password is generated and sent to the user's email. They should change it on first login.
        </div>
    </div>

    <div class="add-user-actions">
        <?php if ($embed): ?>
            <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
        <?php else: ?>
            <a href="users.php" class="btn btn-secondary">Cancel</a>
        <?php endif; ?>
        <button type="submit" class="btn btn-primary">Create User</button>
    </div>
</form>
