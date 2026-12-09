<?php

if (session_status() == PHP_SESSION_NONE) session_start();
include 'db_connect.php';

if (!isset($_SESSION['username']) || 
   ($_SESSION['role'] != "Chairperson" && $_SESSION['role'] != "Director")) {
    header("Location: login.php");
    exit();
}

$currentRole = $_SESSION['role'];

$groupedData = [];

// Get filters
$campusFilter = isset($_GET['campus']) ? $conn->real_escape_string($_GET['campus']) : null;
$departmentFilter = isset($_GET['department_id']) ? $conn->real_escape_string($_GET['department_id']) : null;
$startDate = isset($_GET['start_date']) && !empty($_GET['start_date']) ? $conn->real_escape_string($_GET['start_date']) : null;
$endDate = isset($_GET['end_date']) && !empty($_GET['end_date']) ? $conn->real_escape_string($_GET['end_date']) : null;
$classificationFilter = isset($_GET['classification']) && $_GET['classification'] !== '' ? $conn->real_escape_string($_GET['classification']) : null;

// "Unassigned" filter — Director role lang makakagamit nito
$isUnassignedFilter = ($campusFilter === 'unassigned');
if ($isUnassignedFilter && $currentRole !== 'Director') {
    // Chairperson hindi pwede gamitin ito kahit i-type sa URL — i-block
    $campusFilter = null;
    $isUnassignedFilter = false;
}

// ---- SECURITY CHECK: Chairperson lang pwedeng tumingin ng sariling campus ----
$currentCampusId = $_SESSION['campus_id'] ?? null;
if ($currentRole === 'Chairperson') {
    if (empty($currentCampusId)) {
        // Walang naka-assign na campus — walang campus na pwedeng ipakita
        $campusFilter = null;
    } elseif ($campusFilter !== (string)$currentCampusId) {
        // I-force palaging sariling campus, kahit ano pa ang nasa URL
        $campusFilter = (string)$currentCampusId;
    }
}

// Only proceed when campus is selected (or unassigned filter is active)
if ($campusFilter) {
    $whereClauses = [];

    $whereClauses[] = "ip.tracking_id IS NOT NULL AND ip.tracking_id != ''";
    // Huwag isama yung mga naka-Trash Bin na (soft-deleted) records sa report
    $whereClauses[] = "ip.deleted_at IS NULL";

    if ($isUnassignedFilter) {
        $whereClauses[] = "ip.campus_id IS NULL";
    } else {
        $whereClauses[] = "ip.campus_id = '$campusFilter'"; // campus mandatory
    }

    if (!empty($departmentFilter)) {
        if ($departmentFilter === 'unassigned') {
            $whereClauses[] = "ip.department_id IS NULL";
        } else {
            $whereClauses[] = "ip.department_id = '$departmentFilter'";
        }
    }
    if ($startDate) {
        $whereClauses[] = "DATE(ip.date_submitted_to_itso) >= '$startDate'";
    }
    if ($endDate) {
        $whereClauses[] = "DATE(ip.date_submitted_to_itso) <= '$endDate'";
    }
    if ($classificationFilter) {
        $whereClauses[] = "ip.classification = '$classificationFilter'";
    }


    $whereSql = implode(" AND ", $whereClauses);
    $sql = "
        SELECT ip.*, d.department_name
        FROM intellectual_properties ip
        LEFT JOIN departments d ON ip.department_id = d.department_id
        WHERE $whereSql
        ORDER BY ip.classification, ip.date_submitted_to_itso DESC
    ";

    $result = $conn->query($sql);

    // Group by classification
    while ($row = $result->fetch_assoc()) {
        $class = $row['classification'];
        $groupedData[$class][] = $row;
    }
}

// Export URL generator
$exportGraphUrl = 'export_report_graph.php';
$exportTableUrl = 'export_report.php';
$queryParams = [];
if ($campusFilter) $queryParams['campus'] = $campusFilter;
if ($departmentFilter) $queryParams['department_id'] = $departmentFilter;
if ($startDate) $queryParams['start_date'] = $startDate;
if ($endDate) $queryParams['end_date'] = $endDate;
if ($classificationFilter) $queryParams['classification'] = $classificationFilter;

if (!empty($queryParams)) {
    $exportGraphUrl .= '?' . http_build_query($queryParams);
    $exportTableUrl .= '?' . http_build_query($queryParams);
}

// Totoong "walang application" lang kapag may napiling campus AT department
// (kumpleto na yung filter combination), pero walang laman ang $groupedData.
// Hindi ito dapat sumabog sa unang load bago pa man pumili ng campus/department.
$showNoResultsAlert = ($campusFilter && $departmentFilter && empty($groupedData));

// Ito naman ang gagamitin para sa Generate buttons — totoo lang ito kapag may
// napiling campus AT may aktwal na resulta ang query (department filter man o
// wala). Kapag campus lang ang meron pero walang match, hindi na dapat
// buksan yung export links (blangkong PDF/alert doon sa loob) — sa halip,
// mag-a-alert agad dito sa reports.php mismo kapag pinindot ang button.
$hasResults = ($campusFilter && !empty($groupedData));

?>

<style>
/* --- Styling --- */
.reports-wrapper { background: #fff; padding: 20px; border-radius: 12px; box-shadow: 0 2px 8px rgba(0,0,0,0.1); margin: 10px; }
.reports-wrapper h2 { margin-bottom: 15px; font-size: 26px; font-weight: bold; color: #333; }
.campus-btn { background-color: #ffffffc6; color: #000; border: 2px solid #0000009e; padding: 10px 18px; margin: 5px; border-radius: 6px; text-decoration: none; display: inline-block; font-size: 15px; transition: 0.3s; }
.campus-btn:hover, .campus-btn.active { background-color: #16a34ab5; }
.campus-btn.unassigned-btn { border-color: #b45309; background-color: #fff7ed; }
.campus-btn.unassigned-btn:hover, .campus-btn.unassigned-btn.active { background-color: #f59e0bb5; }
.export-btn { background-color: #007bffc6; color: white; padding: 6px 12px; font-size: 14px; margin: 10px 0; text-decoration: none; border-radius: 6px; display: inline-block; transition: 0.3s; }
.export-btn:hover { background-color: #16a34ab5; }
.filterpos { margin: 15px 0; text-align: left; }
.filterpos select { padding: 8px 12px; border-radius: 6px; border: 1px solid #ccc; font-size: 15px; }
.campus-select-wrap select#campus_select { min-width: 260px; font-weight: 600; }
.campus-select-wrap select#campus_select option[value="unassigned"] { color: #b45309; }
.ip-table { width: 100%; border-collapse: collapse; margin: 20px 0; border-radius: 8px; overflow: hidden; }
.ip-table th { background: #1e3a2e; color: white; padding: 12px; text-align: left; }
.ip-table td { padding: 10px; border-bottom: 1px solid #ddd; }
.ip-table tr:nth-child(even) { background: #f9f9f9; }
.status-completed { background-color: #28a745; color: white; padding: 4px 8px; border-radius: 6px; font-size: 13px; }
.status-pending { background-color: #dc3545; color: white; padding: 4px 8px; border-radius: 6px; font-size: 13px; }
.status-ongoing { background-color: #ffc107; color: black; padding: 4px 8px; border-radius: 6px; font-size: 13px; }

/* --- Date Range Picker Widget --- */
.date-range-widget { position: relative; display: inline-block; font-family: sans-serif; }
.date-range-btn { background:#fff; border:1px solid #d1d5db; border-radius:8px; padding:8px 14px; font-size:14px; color:#1f2937; cursor:pointer; display:flex; align-items:center; gap:10px; min-width:220px; justify-content:space-between; }
.date-range-btn:hover { border-color:#3b82f6; }
.date-range-panel { display:none; position:absolute; top:calc(100% + 6px); right:0; background:#fff; border:1px solid #e5e7eb; border-radius:10px; box-shadow:0 8px 24px rgba(0,0,0,0.15); z-index:2000; overflow:hidden; }
.date-range-panel.open { display:flex; }
.date-range-calendars { display:flex; padding:14px; gap:14px; }
.cal-col { width:220px; }
.cal-header { display:flex; justify-content:space-between; align-items:center; margin-bottom:8px; font-weight:600; font-size:13px; }
.cal-header button { background:none; border:none; cursor:pointer; font-size:16px; color:#374151; padding:2px 6px; }
.cal-year-select, .cal-month-select { font-size:12px; border:1px solid #d1d5db; border-radius:4px; padding:2px 4px; font-weight:600; color:#374151; cursor:pointer; }
.cal-header { gap:6px; }
.cal-grid { display:grid; grid-template-columns:repeat(7,1fr); gap:2px; font-size:12px; text-align:center; }
.cal-day-name { color:#9ca3af; font-weight:600; padding:4px 0; }
.cal-day { padding:6px 0; border-radius:6px; }
.cal-day.selected { background:#2563eb; color:#fff; font-weight:600; }
.cal-day.in-range { background:#dbeafe; }
.date-range-presets { border-left:1px solid #e5e7eb; padding:14px; display:flex; flex-direction:column; width:150px; }
.preset-item { padding:8px 10px; font-size:13px; border-radius:6px; cursor:pointer; color:#374151; }
.preset-item:hover { background:#f3f4f6; }
.preset-item.active { background:#2563eb; color:#fff; }
.apply-btn { width:100%; background:#2563eb; color:#fff; border:none; padding:8px; border-radius:6px; cursor:pointer; font-size:13px; margin-bottom:6px; }
.apply-btn:hover { background:#1d4ed8; }
.cancel-btn-dr { width:100%; background:#f3f4f6; color:#374151; border:none; padding:8px; border-radius:6px; cursor:pointer; font-size:13px; }
.cancel-btn-dr:hover { background:#e5e7eb; }
.clear-btn-dr { width:100%; background:#fff; color:#dc2626; border:1px solid #fecaca; padding:8px; border-radius:6px; cursor:pointer; font-size:13px; margin-top:6px; }
.clear-btn-dr:hover { background:#fef2f2; }
</style>

<?php if ($showNoResultsAlert): ?>
<script>
    alert('No applications found for your selected filters.');
</script>
<?php endif; ?>

<div class="reports-wrapper">
    <h2>Intellectual Properties Report</h2>

    <!-- Export buttons -->
     <div data-tour="rep-export">
    <?php if ($hasResults): ?>
        <a href="<?= $exportGraphUrl ?>" class="export-btn" target="_blank">Generate Graph Only (PDF)</a>
        <a href="<?= $exportTableUrl ?>" class="export-btn" target="_blank">Generate Graph/Table (PDF)</a>
    <?php elseif ($campusFilter): ?>
        <!-- May campus na, pero walang aktwal na match sa filter — huwag nang
             buksan yung export files, mag-alert na lang agad dito. -->
        <a href="javascript:void(0)" class="export-btn" onclick="alert('No applications found for your selected filters.'); return false;">Generate Graph Only (PDF)</a>
        <a href="javascript:void(0)" class="export-btn" onclick="alert('No applications found for your selected filters.'); return false;">Generate Graph/Table (PDF)</a>
    <?php else: ?>
        <button class="export-btn" disabled title="Please select a Campus">Generate Graph Only (PDF)</button>
        <button class="export-btn" disabled title="Please select a Campus">Generate Graph/Table (PDF)</button>
    <?php endif; ?>

    <!-- Campus Filter Dropdown -->
    <div class="filterpos campus-select-wrap" data-tour="rep-campus">
        <form method="GET">
            <input type="hidden" name="page" value="reports">
            <?php if ($startDate): ?><input type="hidden" name="start_date" value="<?= htmlspecialchars($startDate) ?>"><?php endif; ?>
            <?php if ($endDate): ?><input type="hidden" name="end_date" value="<?= htmlspecialchars($endDate) ?>"><?php endif; ?>

            <label for="campus_select"><b>Campus:</b></label>
            <select name="campus" id="campus_select" onchange="this.form.submit()">
                <option value="">-- Select Campus --</option>
                <?php
                if ($currentRole === 'Director') {
                    // Director makikita lahat ng campus
                    $campusResult = $conn->query("SELECT * FROM campuses ORDER BY campus_name ASC");
                } else {
                    // Chairperson — sariling campus lang
                    $campusStmt = $conn->prepare("SELECT * FROM campuses WHERE campus_id = ?");
                    $campusStmt->bind_param("i", $currentCampusId);
                    $campusStmt->execute();
                    $campusResult = $campusStmt->get_result();
                }

                while ($campus = $campusResult->fetch_assoc()):
                    $selected = ($campusFilter == $campus['campus_id']) ? 'selected' : '';
                ?>
                    <option value="<?= $campus['campus_id'] ?>" <?= $selected ?>>
                        <?= htmlspecialchars($campus['campus_name']) ?>
                    </option>
                <?php endwhile; ?>

                <?php if ($currentRole === 'Director'): ?>
                    <option value="unassigned" <?= $isUnassignedFilter ? 'selected' : '' ?>>
                        ⚠ Unassigned (No Campus)
                    </option>
                <?php endif; ?>
            </select>
        </form>
    </div>

    <!-- Department Filter -->
    <?php if ($campusFilter): ?>
    <div class="filterpos" data-tour="rep-department">
        <form method="GET">
            <input type="hidden" name="page" value="reports">
            <input type="hidden" name="campus" value="<?= htmlspecialchars($campusFilter) ?>">
            <?php if ($startDate): ?><input type="hidden" name="start_date" value="<?= htmlspecialchars($startDate) ?>"><?php endif; ?>
            <?php if ($endDate): ?><input type="hidden" name="end_date" value="<?= htmlspecialchars($endDate) ?>"><?php endif; ?>
            <label for="department_id"><b>Department:</b></label>
            <select name="department_id" id="department_id" onchange="this.form.submit()">
                <option value="">-- All Departments --</option>
                <?php
                if (!$isUnassignedFilter):
                    $dept_result = $conn->query("
                        SELECT DISTINCT d.department_id, d.department_name
                        FROM departments d
                        INNER JOIN intellectual_properties ip ON ip.department_id = d.department_id
                        WHERE ip.campus_id = '$campusFilter'
                          AND ip.deleted_at IS NULL
                        ORDER BY d.department_name ASC
                    ");
                    while ($row = $dept_result->fetch_assoc()) {
                        $selected = ($departmentFilter === $row['department_id']) ? 'selected' : '';
                        echo "<option value='{$row['department_id']}' $selected>" . htmlspecialchars($row['department_name']) . "</option>";
                    }
                else:
                    // Sa "Unassigned" campus view, ipakita rin option na "Unassigned" department
                    $selected = ($departmentFilter === 'unassigned') ? 'selected' : '';
                    echo "<option value='unassigned' $selected>Unassigned (No Department)</option>";
                endif;
                ?>
            </select>
        </form>
    </div>

    <!-- Classification Filter (page-level lang — hindi kasama sa PDF export/print) -->
    <div class="filterpos" data-tour="rep-classification">
        <form method="GET">
            <input type="hidden" name="page" value="reports">
            <input type="hidden" name="campus" value="<?= htmlspecialchars($campusFilter) ?>">
            <?php if ($departmentFilter): ?><input type="hidden" name="department_id" value="<?= htmlspecialchars($departmentFilter) ?>"><?php endif; ?>
            <?php if ($startDate): ?><input type="hidden" name="start_date" value="<?= htmlspecialchars($startDate) ?>"><?php endif; ?>
            <?php if ($endDate): ?><input type="hidden" name="end_date" value="<?= htmlspecialchars($endDate) ?>"><?php endif; ?>
            <label for="classification"><b>Classification:</b></label>
            <select name="classification" id="classification" onchange="this.form.submit()">
                <option value="">-- All Classifications --</option>
                <?php
                $classResult = $conn->query("
                    SELECT DISTINCT classification FROM intellectual_properties
                    WHERE classification IS NOT NULL AND classification != ''
                      AND deleted_at IS NULL
                    ORDER BY classification ASC
                ");
                while ($row = $classResult->fetch_assoc()) {
                    $selected = ($classificationFilter === $row['classification']) ? 'selected' : '';
                    echo "<option value='" . htmlspecialchars($row['classification']) . "' $selected>" . htmlspecialchars($row['classification']) . "</option>";
                }
                ?>
            </select>
        </form>
    </div>
    <?php endif; ?>

    
    <!-- Reports Table -->
        <?php if ($campusFilter): ?>
    <!-- Date Range Picker Widget (upper right, above table) -->
    <div style="display:flex; justify-content:flex-end; margin:15px 0 10px 0;">
        <div class="date-range-widget" id="dateRangeWidget" data-tour="rep-daterange">
            <button type="button" class="date-range-btn" id="dateRangeBtn" onclick="toggleDateRangePanel()">
                <span id="dateRangeLabel">Select date range</span>
                <span>☰</span>
            </button>
            <div class="date-range-panel" id="dateRangePanel">
                <div class="date-range-calendars">
                    <div class="cal-col">
                        <div class="cal-header">
                            <select id="calMonthLeft" onchange="monthChange('left', this.value)" class="cal-month-select"></select>
                            <select id="calYearLeft" onchange="yearChange('left', this.value)" class="cal-year-select"></select>
                        </div>
                        <div class="cal-grid" id="calGridLeft"></div>
                    </div>
                    <div class="cal-col">
                        <div class="cal-header">
                            <select id="calMonthRight" onchange="monthChange('right', this.value)" class="cal-month-select"></select>
                            <select id="calYearRight" onchange="yearChange('right', this.value)" class="cal-year-select"></select>
                        </div>
                        <div class="cal-grid" id="calGridRight"></div>
                    </div>
                </div>
                <div class="date-range-presets">
                    <div class="preset-item" onclick="selectPreset('custom')">Custom</div>
                    <div class="preset-item" onclick="selectPreset('yesterday')">Yesterday</div>
                    <div class="preset-item" onclick="selectPreset('last7')">Last 7 days</div>
                    <div class="preset-item" onclick="selectPreset('last14')">Last 14 days</div>
                    <div class="preset-item" onclick="selectPreset('last28')">Last 28 days</div>
                    <div class="preset-item" onclick="selectPreset('last30')">Last 30 days</div>
                    <div style="margin-top:auto; padding-top:10px;">
                        <button type="button" class="apply-btn" onclick="applyDateRange()">Apply</button>
                        <button type="button" class="cancel-btn-dr" onclick="toggleDateRangePanel()">Cancel</button>
                        <button type="button" class="clear-btn-dr" onclick="clearDateRange()">Clear</button>
                    </div>
                </div>
            </div>
            <form method="GET" id="dateRangeForm" style="display:none;">
                <input type="hidden" name="page" value="reports">
                <input type="hidden" name="campus" value="<?= htmlspecialchars($campusFilter) ?>">
                <?php if ($departmentFilter): ?><input type="hidden" name="department_id" value="<?= htmlspecialchars($departmentFilter) ?>"><?php endif; ?>
                <?php if ($classificationFilter): ?><input type="hidden" name="classification" value="<?= htmlspecialchars($classificationFilter) ?>"><?php endif; ?>
                <input type="hidden" name="start_date" id="startDateInput" value="<?= htmlspecialchars($startDate ?? '') ?>">
                <input type="hidden" name="end_date" id="endDateInput" value="<?= htmlspecialchars($endDate ?? '') ?>">
            </form>
        </div>
    </div>
    </div>

    <script>
    (function(){
        var phpStart = <?= json_encode($startDate) ?>;
        var phpEnd = <?= json_encode($endDate) ?>;

        var selStart = phpStart ? parseISO(phpStart) : null;
        var selEnd = phpEnd ? parseISO(phpEnd) : null;
        var activePreset = null;

        var viewDate = selStart ? new Date(selStart) : new Date();
        var leftYear = viewDate.getFullYear();
        var leftMonth = viewDate.getMonth();

        var rightYear, rightMonth;
        if (selEnd) {
            rightYear = selEnd.getFullYear();
            rightMonth = selEnd.getMonth();
        } else {
            rightYear = leftYear;
            rightMonth = leftMonth + 1;
            if (rightMonth > 11) { rightMonth = 0; rightYear++; }
        }

        function parseISO(s) {
            var parts = s.split('-');
            return new Date(parseInt(parts[0]), parseInt(parts[1])-1, parseInt(parts[2]));
        }
        function formatISO(d) {
            var m = (d.getMonth()+1).toString().padStart(2,'0');
            var day = d.getDate().toString().padStart(2,'0');
            return d.getFullYear() + '-' + m + '-' + day;
        }
        function formatDisplay(d) {
            var months = ["Jan","Feb","Mar","Apr","May","Jun","Jul","Aug","Sep","Oct","Nov","Dec"];
            return d.getDate() + ' ' + months[d.getMonth()] + ' ' + d.getFullYear();
        }
        function sameDay(a,b) {
            return a && b && a.getFullYear()===b.getFullYear() && a.getMonth()===b.getMonth() && a.getDate()===b.getDate();
        }

        window.toggleDateRangePanel = function() {
            document.getElementById('dateRangePanel').classList.toggle('open');
        };

        document.addEventListener('click', function(e) {
            var widget = document.getElementById('dateRangeWidget');
            if (widget && !widget.contains(e.target)) {
                document.getElementById('dateRangePanel').classList.remove('open');
            }
        });

        window.monthChange = function(side, newMonth) {
            newMonth = parseInt(newMonth);
            if (side === 'left') {
                leftMonth = newMonth;
                selStart = new Date(leftYear, leftMonth, 1);
            } else {
                rightMonth = newMonth;
                selEnd = new Date(rightYear, rightMonth + 1, 0); // huling araw ng buwan
            }
            activePreset = 'custom';
            renderCalendars();
        };

        var monthNames = ["January","February","March","April","May","June","July","August","September","October","November","December"];

        function buildMonthGrid(year, month) {
            var dayNames = ["Su","Mo","Tu","We","Th","Fr","Sa"];
            var firstDay = new Date(year, month, 1);
            var startOffset = firstDay.getDay();
            var daysInMonth = new Date(year, month+1, 0).getDate();
            var html = '';
            dayNames.forEach(function(dn){ html += '<div class="cal-day-name">'+dn+'</div>'; });
            for (var i=0;i<startOffset;i++) html += '<div></div>';
            for (var d=1; d<=daysInMonth; d++) {
                var cellDate = new Date(year, month, d);
                var cls = 'cal-day';
                if (selStart && sameDay(cellDate, selStart)) cls += ' selected';
                if (selEnd && sameDay(cellDate, selEnd)) cls += ' selected';
                if (selStart && selEnd && cellDate > selStart && cellDate < selEnd) cls += ' in-range';
                html += '<div class="'+cls+'" onclick="dayClick('+year+','+month+','+d+')">'+d+'</div>';
            }
            return html;
        }

        function buildYearOptions(selectedYear) {
            var currentYear = new Date().getFullYear();
            var html = '';
            for (var y = currentYear + 5; y >= 2015; y--) {
                html += '<option value="'+y+'"'+(y===selectedYear ? ' selected' : '')+'>'+y+'</option>';
            }
            return html;
        }

        window.yearChange = function(side, newYear) {
            newYear = parseInt(newYear);
            if (side === 'left') {
                leftYear = newYear;
                selStart = new Date(leftYear, leftMonth, 1);
            } else {
                rightYear = newYear;
                selEnd = new Date(rightYear, rightMonth + 1, 0); // huling araw ng buwan
            }
            activePreset = 'custom';
            renderCalendars();
        };

        function buildMonthOptions(selectedMonth) {
            var html = '';
            for (var m = 0; m < 12; m++) {
                html += '<option value="'+m+'"'+(m===selectedMonth ? ' selected' : '')+'>'+monthNames[m]+'</option>';
            }
            return html;
        }

        function renderCalendars() {
            document.getElementById('calMonthLeft').innerHTML = buildMonthOptions(leftMonth);
            document.getElementById('calYearLeft').innerHTML = buildYearOptions(leftYear);
            document.getElementById('calGridLeft').innerHTML = buildMonthGrid(leftYear, leftMonth);

            document.getElementById('calMonthRight').innerHTML = buildMonthOptions(rightMonth);
            document.getElementById('calYearRight').innerHTML = buildYearOptions(rightYear);
            document.getElementById('calGridRight').innerHTML = buildMonthGrid(rightYear, rightMonth);

            var label = document.getElementById('dateRangeLabel');
            if (selStart && selEnd) {
                label.textContent = formatDisplay(selStart) + ' - ' + formatDisplay(selEnd);
            } else if (selStart) {
                label.textContent = formatDisplay(selStart) + ' - ...';
            } else {
                label.textContent = 'Select date range';
            }
        }

        window.dayClick = function(year, month, day) {
            var clicked = new Date(year, month, day);
            activePreset = 'custom';
            if (!selStart || (selStart && selEnd)) {
                selStart = clicked;
                selEnd = null;
            } else if (clicked < selStart) {
                selEnd = selStart;
                selStart = clicked;
            } else {
                selEnd = clicked;
            }
            renderCalendars();
        };

        window.selectPreset = function(name) {
            var today = new Date();
            today.setHours(0,0,0,0);
            activePreset = name;
            if (name === 'yesterday') {
                var y = new Date(today);
                y.setDate(y.getDate()-1);
                selStart = y; selEnd = y;
            } else if (name === 'last7') {
                selEnd = today;
                var s = new Date(today); s.setDate(s.getDate()-6);
                selStart = s;
            } else if (name === 'last14') {
                selEnd = today;
                var s2 = new Date(today); s2.setDate(s2.getDate()-13);
                selStart = s2;
            } else if (name === 'last28') {
                selEnd = today;
                var s3 = new Date(today); s3.setDate(s3.getDate()-27);
                selStart = s3;
            } else if (name === 'last30') {
                selEnd = today;
                var s4 = new Date(today); s4.setDate(s4.getDate()-29);
                selStart = s4;
            }
            if (name !== 'custom') {
                leftYear = selStart ? selStart.getFullYear() : today.getFullYear();
                leftMonth = selStart ? selStart.getMonth() : today.getMonth();
                rightYear = selEnd ? selEnd.getFullYear() : leftYear;
                rightMonth = selEnd ? selEnd.getMonth() : leftMonth;
                renderCalendars();
                applyDateRange();
            } else {
                renderCalendars();
            }
        };

        window.applyDateRange = function() {
            document.getElementById('startDateInput').value = selStart ? formatISO(selStart) : '';
            document.getElementById('endDateInput').value = selEnd ? formatISO(selEnd) : '';
            document.getElementById('dateRangeForm').submit();
        };

        window.clearDateRange = function() {
    selStart = null;
    selEnd = null;
    activePreset = null;
    document.getElementById('startDateInput').value = '';
    document.getElementById('endDateInput').value = '';
    document.getElementById('dateRangeForm').submit();
};

        renderCalendars();
    })();
    </script>
    <?php endif; ?>

    <!-- Reports Table -->
    <?php if (!empty($groupedData)): ?>
        <div data-tour="rep-results">
        <?php foreach ($groupedData as $class => $records): ?>
            <h4><?= htmlspecialchars($class) ?></h4>
            <table class="ip-table">
                <thead>
                    <tr>
                        <th>Tracking ID</th>
                        <th>Title</th>
                        <th>Type</th>
                        <th>Department</th>
                        <th>Authors</th>
                        <th>Status</th>
                        <th>Filing Date</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($records as $row): ?>
                        <tr>
                            <td><?= htmlspecialchars($row['tracking_id'] ?? '') ?></td>
                            <td><?= htmlspecialchars($row['title']) ?></td>
                            <td><?= htmlspecialchars($row['classification']) ?></td>
                            <td><?= htmlspecialchars($row['department_name'] ?? 'N/A') ?></td>
                            <td><?= htmlspecialchars($row['authors'] ?? '') ?></td>
                            <td>
                                <?php
                                    $status = $row['status'];
                                    $classStatus = $status == 'Completed' ? 'status-completed' :
                                                   ($status == 'Pending' ? 'status-pending' : 'status-ongoing');
                                    echo "<span class='$classStatus'>" . htmlspecialchars($status) . "</span>";
                                ?>
                            </td>
                            <td>
                            <?php
                                $filingDate = $row['date_submitted_to_itso'] ?? null;
                                if (!empty($filingDate) && $filingDate !== '0000-00-00') {
                                    echo date("F j, Y", strtotime($filingDate));
                                } else {
                                    echo 'N/A';
                                }
                            ?>
                            </td>
                    </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        <?php endforeach; ?>
        </div>
    <?php else: ?>
        <p style="margin-top:15px; color:#666;">
            <?php if (!$campusFilter): ?>
                Please select a campus to view reports.
            <?php elseif (!$departmentFilter): ?>
                Showing all departments under the selected campus.
            <?php else: ?>
                No reports found for your selection.
            <?php endif; ?>
        </p>
    <?php endif; ?>

</div>