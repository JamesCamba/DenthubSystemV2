<?php
/**
 * Shared presentation for the staff Patients list (Admin, Receptionist, Dentist).
 * Each role builds its own scoped $rows and pagination, then reuses this markup.
 */
if (!function_exists('dhPatientsSearchForm')) {
    function dhPatientsSearchForm(string $search, string $label = 'Search patients', string $placeholder = 'Name, patient number or phone'): void
    {
        ?>
        <form class="card card-body mb-4 dh-pat-search" method="GET" action="" autocomplete="off">
            <div class="row g-2 align-items-end">
                <div class="col-12 col-md-8 dh-suggest-wrap">
                    <label class="form-label small mb-1" for="q"><?php echo htmlspecialchars($label); ?></label>
                    <input type="search" class="form-control" id="q" name="q"
                           value="<?php echo htmlspecialchars($search); ?>"
                           placeholder="<?php echo htmlspecialchars($placeholder); ?>"
                           autocomplete="off" role="combobox" aria-autocomplete="list"
                           aria-expanded="false" aria-controls="dhPatientSuggest"
                           data-suggest-url="../api/patient-suggestions.php"
                           data-view-url="view-patient.php">
                    <div class="dh-suggest-menu" id="dhPatientSuggest" role="listbox" hidden></div>
                </div>
                <div class="col-12 col-md-4 d-flex gap-2">
                    <button type="submit" class="btn btn-primary flex-grow-1">Search</button>
                    <a href="patients.php" class="btn btn-outline-secondary">Reset</a>
                </div>
            </div>
        </form>
        <?php
    }

    function dhPatientsTable(array $rows, string $footerHtml = ''): void
    {
        ?>
        <div class="card dh-pat-card">
            <?php echo $footerHtml; ?>
            <div class="card-body p-0">
                <div class="table-responsive">
                    <table class="table table-hover align-middle mb-0 dh-pat-table">
                        <thead>
                            <tr>
                                <th>Patient</th>
                                <th>Patient #</th>
                                <th>Phone</th>
                                <th>Visits</th>
                                <th>Last Visit</th>
                                <th class="text-end">Actions</th>
                            </tr>
                        </thead>
                        <tbody>
                        <?php if (!$rows): ?>
                            <tr><td colspan="6" class="text-center text-muted py-4">No patients found.</td></tr>
                        <?php endif; ?>
                        <?php foreach ($rows as $row): ?>
                            <?php $visits = (int)($row['visits'] ?? 0); ?>
                            <tr>
                                <td><?php echo htmlspecialchars($row['last_name'] . ', ' . $row['first_name']); ?></td>
                                <td><code><?php echo htmlspecialchars($row['patient_number']); ?></code></td>
                                <td><?php echo htmlspecialchars(maskPhone($row['phone'] ?? '')); ?></td>
                                <td><?php echo $visits; ?></td>
                                <td>
                                    <?php if (!empty($row['last_visit']) && $visits > 0): ?>
                                        <?php echo htmlspecialchars(formatDate($row['last_visit'])); ?>
                                    <?php else: ?>
                                        <span class="text-muted">No visits yet</span>
                                    <?php endif; ?>
                                </td>
                                <td class="text-end">
                                    <a class="btn btn-sm btn-outline-primary" href="view-patient.php?id=<?php echo (int)$row['patient_id']; ?>">
                                        <i class="bi bi-folder2-open"></i> View
                                    </a>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
        <?php
    }
}
