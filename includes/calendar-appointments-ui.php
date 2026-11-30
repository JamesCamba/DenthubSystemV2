<?php
/**
 * Shared calendar UI for the Admin and Dentist appointment calendars.
 * Expects:
 *   $calendarRole           'admin' | 'dentist'
 *   $branches               active branches
 *   $calendarSelectedBranch selected branch id
 *   $calendarDentists       optional: active dentists (admin filter)
 *   $calendarInitialDate    YYYY-MM-DD date the calendar opens on
 *   $calendarMinDate        YYYY-MM-DD earliest navigable date
 *   $calendarMaxDate        YYYY-MM-DD latest navigable date
 *   $calendarToday          YYYY-MM-DD today in clinic timezone
 *   $calendarOpenUrl        relative URL of the role's appointment record page
 */
$calendarDentists = $calendarDentists ?? [];
?>
<div id="dhCalendar"
     data-role="<?php echo htmlspecialchars($calendarRole); ?>"
     data-initial-date="<?php echo htmlspecialchars($calendarInitialDate); ?>"
     data-min-date="<?php echo htmlspecialchars($calendarMinDate); ?>"
     data-max-date="<?php echo htmlspecialchars($calendarMaxDate); ?>"
     data-today="<?php echo htmlspecialchars($calendarToday); ?>"
     data-open-url="<?php echo htmlspecialchars($calendarOpenUrl); ?>"
     data-appointments-url="../api/get-calendar-appointments.php"
     data-availability-url="../api/get-calendar-availability.php"
     data-day-slots-url="../api/get-day-slots.php">

    <div class="dh-cal-toolbar">
        <div class="dh-cal-toolbar-fields">
            <div class="dh-cal-field">
                <label class="form-label" for="calendarBranch">Branch</label>
                <select class="form-select" id="calendarBranch">
                    <?php foreach ($branches as $b): ?>
                        <option value="<?php echo (int)$b['branch_id']; ?>" <?php echo (int)$calendarSelectedBranch === (int)$b['branch_id'] ? 'selected' : ''; ?>>
                            <?php echo htmlspecialchars($b['branch_name']); ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>

            <?php if ($calendarRole === 'admin' && count($calendarDentists)): ?>
            <div class="dh-cal-field">
                <label class="form-label" for="calendarDentist">Dentist</label>
                <select class="form-select" id="calendarDentist">
                    <option value="">All dentists</option>
                    <?php foreach ($calendarDentists as $d): ?>
                        <option value="<?php echo (int)$d['dentist_id']; ?>" data-branch="<?php echo (int)$d['branch_id']; ?>">
                            <?php echo htmlspecialchars($d['full_name']); ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>
            <?php endif; ?>

            <div class="dh-cal-field">
                <label class="form-label">View</label>
                <div class="btn-group dh-cal-viewswitch" role="group" aria-label="Calendar view">
                    <button type="button" class="btn btn-outline-secondary active" id="weekViewBtn" aria-pressed="true">
                        <i class="bi bi-calendar-week"></i> Week
                    </button>
                    <button type="button" class="btn btn-outline-secondary" id="monthViewBtn" aria-pressed="false">
                        <i class="bi bi-calendar3"></i> Month
                    </button>
                </div>
            </div>
        </div>

        <div class="dh-cal-nav">
            <button type="button" class="btn btn-outline-secondary btn-sm" id="todayBtn">Today</button>
            <div class="btn-group">
                <button type="button" class="btn btn-outline-secondary btn-sm" id="prevMonthBtn" aria-label="Previous period">
                    <i class="bi bi-chevron-left"></i>
                </button>
                <button type="button" class="btn btn-outline-secondary btn-sm" id="nextMonthBtn" aria-label="Next period">
                    <i class="bi bi-chevron-right"></i>
                </button>
            </div>
            <div id="monthLabel" class="dh-cal-range" aria-live="polite"></div>
        </div>
    </div>

    <div id="weekView">
        <div class="dh-cal-legend">
            <span class="dh-cal-status-key"><span class="dh-cal-dot dh-cal-dot--pending"></span>Pending</span>
            <span class="dh-cal-status-key"><span class="dh-cal-dot dh-cal-dot--confirmed"></span>Confirmed</span>
            <span class="dh-cal-status-key"><span class="dh-cal-dot dh-cal-dot--completed"></span>Completed</span>
            <span class="dh-cal-status-key"><span class="dh-cal-dot dh-cal-dot--cancelled"></span>Cancelled</span>
            <span class="dh-cal-status-key"><span class="dh-cal-dot dh-cal-dot--no_show"></span>No show</span>
            <span class="dh-cal-status-key"><span class="dh-cal-dot dh-cal-dot--closed"></span>Closed</span>
        </div>

        <div class="dh-cal-card">
            <div class="dh-cal-scroll" id="calendarWeekScroll">
                <div class="dh-cal-week" id="calendarWeekGrid">
                    <div class="dh-cal-loading"><span class="spinner-border spinner-border-sm me-2"></span>Loading appointments…</div>
                </div>
            </div>
        </div>
    </div>

    <div id="monthView" class="d-none">
        <div class="card mb-3">
            <div class="card-body">
                <div class="table-responsive">
                    <table class="table table-bordered mb-0 text-center align-middle" id="calendarTable">
                        <thead>
                            <tr>
                                <th>Sun</th>
                                <th>Mon</th>
                                <th>Tue</th>
                                <th>Wed</th>
                                <th>Thu</th>
                                <th>Fri</th>
                                <th>Sat</th>
                            </tr>
                        </thead>
                        <tbody id="calendarBody">
                        </tbody>
                    </table>
                </div>
                <div class="dh-cal-legend mt-3">
                    <span class="badge bg-success">&nbsp;</span> ≥10 slots
                    <span class="badge bg-warning text-dark">&nbsp;</span> 3–9 slots
                    <span class="badge bg-danger">&nbsp;</span> ≤2 slots
                    <span class="badge bg-secondary">&nbsp;</span> Blocked
                </div>
            </div>
        </div>

        <div class="card">
            <div class="card-header">
                <h5 class="mb-0"><i class="bi bi-clock me-2"></i>Day Details</h5>
            </div>
            <div class="card-body" id="dayDetails">
                <p class="text-muted mb-0">Click a date in the calendar to see <?php echo $calendarRole === 'dentist' ? 'your' : 'available'; ?> slots grouped by dentist.</p>
            </div>
        </div>
    </div>

    <div class="modal fade" id="appointmentModal" tabindex="-1" aria-labelledby="appointmentModalTitle" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered modal-lg modal-dialog-scrollable">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title" id="appointmentModalTitle">Appointment details</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body" id="appointmentModalBody"></div>
                <div class="modal-footer">
                    <a href="#" class="btn btn-primary" id="appointmentModalLink">
                        <i class="bi bi-box-arrow-up-right me-1"></i>Open full record
                    </a>
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Close</button>
                </div>
            </div>
        </div>
    </div>
</div>
