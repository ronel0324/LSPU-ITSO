<?php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}
include __DIR__ . '/../db_connect.php';

// ---- Coordinator filters ----
$role = $_SESSION['role'] ?? '';
$department_id = $_SESSION['department_id'] ?? '';
$campus_id = $_SESSION['campus_id'] ?? '';
$user_id = $_SESSION['user_id'] ?? null;

// Helper function to bind coordinator filter params (with optional prefix params)
function bindCoordFilter($stmt, $department_id, $campus_id, $user_id, $prefixParams = []) {
    $params = $prefixParams; // Start with any prefix params (like year, month)
    $types = str_repeat('i', count($prefixParams));
    
    // Add coordinator filter params
    if (!empty($department_id)) {
        $params[] = $department_id;
        $types .= 'i';
    }
    if (!empty($campus_id)) {
        $params[] = $campus_id;
        $types .= 'i';
    }
    if ($user_id && (!empty($department_id) || !empty($campus_id))) {
        $params[] = $user_id; // For OR created_by_user_id
        $types .= 'i';
    } elseif ($user_id && empty($department_id) && empty($campus_id)) {
        $params[] = $user_id; // Only created_by_user_id
        $types .= 'i';
    }
    
    if (!empty($params)) {
        $stmt->bind_param($types, ...$params);
    }
    return !empty($params);
}

// Build filter SQL for Coordinator
$hasFilter = ($role === 'Coordinator');
if ($role === 'Coordinator') {
    $dept_campus_conditions = [];
    if (!empty($department_id)) $dept_campus_conditions[] = "department_id = ?";
    if (!empty($campus_id)) $dept_campus_conditions[] = "campus_id = ?";
    
    if (!empty($dept_campus_conditions) && $user_id) {
        $filter_sql = " AND ((" . implode(" AND ", $dept_campus_conditions) . ") OR created_by_user_id = ?)";
    } elseif (!empty($dept_campus_conditions)) {
        $filter_sql = " AND (" . implode(" AND ", $dept_campus_conditions) . ")";
    } elseif ($user_id) {
        $filter_sql = " AND created_by_user_id = ?";
    } else {
        $filter_sql = "";
        $hasFilter = false;
    }
} else {
    $filter_sql = "";
    $hasFilter = false;
}

// ---- Year selector (kagaya ng dashboard_content.php) ----
$currentYear = date('Y');
$selectedYear = isset($_GET['year']) ? (int)$_GET['year'] : $currentYear;

// Fetch available years from database for dropdown
$years = [];
$yearQuery = "SELECT DISTINCT YEAR(date_submitted_to_itso) AS year 
              FROM intellectual_properties 
              WHERE date_submitted_to_itso IS NOT NULL
              AND deleted_at IS NULL
              {$filter_sql}
              ORDER BY year DESC";
$stmt = $conn->prepare($yearQuery);
if ($hasFilter) bindCoordFilter($stmt, $department_id, $campus_id, $user_id);
$stmt->execute();
$yearResult = $stmt->get_result();
while ($row = $yearResult->fetch_assoc()) {
    $years[] = $row['year'];
}
$stmt->close();

// ---- Monthly counts (gamit na ang $selectedYear) ----
$monthly_counts = array_fill(1, 12, 0);

for ($m = 1; $m <= 12; $m++) {
    $sql = "SELECT COUNT(*) AS cnt 
            FROM intellectual_properties 
            WHERE YEAR(date_submitted_to_itso) = ? 
              AND MONTH(date_submitted_to_itso) = ? 
              AND deleted_at IS NULL
              {$filter_sql}";
    $stmt = $conn->prepare($sql);
    if ($hasFilter) {
        bindCoordFilter($stmt, $department_id, $campus_id, $user_id, [$selectedYear, $m]);
    } else {
        $stmt->bind_param('ii', $selectedYear, $m);
    }
    $stmt->execute();
    $res = $stmt->get_result();
    $monthly_counts[$m] = (int)($res->fetch_assoc()['cnt'] ?? 0);
    $stmt->close();
}

// ---- Status counts ----
$status_counts = [
    'Pending' => 0,
    'Ongoing' => 0,
    'Completed' => 0,
    'For Revision' => 0,
    'Total' => 0
];

$sql = "SELECT status, COUNT(*) AS cnt 
        FROM intellectual_properties 
        WHERE deleted_at IS NULL
        {$filter_sql} 
        GROUP BY status";
$stmt = $conn->prepare($sql);
if ($hasFilter) bindCoordFilter($stmt, $department_id, $campus_id, $user_id);
$stmt->execute();
$res = $stmt->get_result();
while ($r = $res->fetch_assoc()) {
    $status = $r['status'];
    $cnt = (int)$r['cnt'];
    if (isset($status_counts[$status])) {
        $status_counts[$status] = $cnt;
    }
}

$stmt->close();

// Total IPs
$sql = "SELECT COUNT(*) AS cnt FROM intellectual_properties WHERE deleted_at IS NULL {$filter_sql}";
$stmt = $conn->prepare($sql);
if ($hasFilter) bindCoordFilter($stmt, $department_id, $campus_id, $user_id);
$stmt->execute();
$res = $stmt->get_result();
$status_counts['Total'] = (int)($res->fetch_assoc()['cnt'] ?? 0);
$stmt->close();

// ---- Approval Rate ----
$approval_rate = 0;

if ($status_counts['Total'] > 0) {
    $approval_rate = round(($status_counts['Completed'] / $status_counts['Total']) * 100);
}

// ---- User count (only same dept & campus) ----
// NOTE: Users table doesn't have created_by_user_id, so we use old filter logic
$user_filter_sql = "";
if ($role === 'Coordinator' && !empty($department_id) && !empty($campus_id)) {
    $user_filter_sql = " AND department_id = ? AND campus_id = ?";
}

$sql = "SELECT COUNT(*) AS cnt 
        FROM users 
        WHERE status = 'approved' {$user_filter_sql}";
$stmt = $conn->prepare($sql);
if (!empty($user_filter_sql)) {
    $stmt->bind_param('ii', $department_id, $campus_id);
}
$stmt->execute();
$res = $stmt->get_result();
$user_count = (int)($res->fetch_assoc()['cnt'] ?? 0);
$stmt->close();


// ---- Fetch "For Revision" applications list (walang LIMIT; pagination na sa browser) ----
$for_revision_list = [];
$sql_revision_list = "SELECT tracking_id, title, status, remarks, date_submitted_to_itso
                      FROM intellectual_properties 
                      WHERE status = 'For Revision' AND deleted_at IS NULL {$filter_sql}
                      ORDER BY date_submitted_to_itso DESC";
$stmt = $conn->prepare($sql_revision_list);
if ($hasFilter) bindCoordFilter($stmt, $department_id, $campus_id, $user_id);
$stmt->execute();
$res = $stmt->get_result();
while ($r = $res->fetch_assoc()) {
    $for_revision_list[] = $r;
}
$stmt->close();

$for_revision_js = array_map(fn($r) => [
    'tracking_id' => $r['tracking_id'],
    'title'       => $r['title'],
    'date'        => date("M d, Y", strtotime($r['date_submitted_to_itso'])),
], $for_revision_list);

// ---- Recent notifications ----
$recent_notifications = [];
$notif_filter_sql = "";
if (!empty($department_id)) {
    $notif_filter_sql = " AND department_id = ?";
}

$sql = "SELECT id, title, message, created_at 
        FROM notifications 
        WHERE 1=1 {$notif_filter_sql}
        ORDER BY created_at DESC 
        LIMIT 3";
$stmt = $conn->prepare($sql);
if (!empty($department_id)) {
    $stmt->bind_param('i', $department_id);
}
$stmt->execute();
$res = $stmt->get_result();
while ($r = $res->fetch_assoc()) $recent_notifications[] = $r;
$stmt->close();

// ---- Recent IP submissions ----
$recent_ips = [];
$sql = "SELECT ip_id, tracking_id, title, applicant_name, date_submitted_to_itso, status, updated_at
        FROM intellectual_properties 
        WHERE deleted_at IS NULL {$filter_sql} 
        ORDER BY updated_at DESC 
        LIMIT 5";
$stmt = $conn->prepare($sql);
if ($hasFilter) bindCoordFilter($stmt, $department_id, $campus_id, $user_id);
$stmt->execute();
$res = $stmt->get_result();
while ($r = $res->fetch_assoc()) $recent_ips[] = $r;
$stmt->close();

// ---- Combine into unified activity feed ----
$activities = [];
foreach ($recent_notifications as $n) {
    $activities[] = [
        'type' => 'notification',
        'title' => $n['title'],
        'message' => $n['message'],
        'date' => $n['created_at']
    ];
}
foreach ($recent_ips as $ip) {
    $activities[] = [
        'type' => 'ip_submission',
        'title' => $ip['title'],
        'message' => $ip['applicant_name'] . ' — ' . $ip['status'],
        'date' => $ip['updated_at'] ?? $ip['date_submitted_to_itso'] ?? date('Y-m-d H:i:s')
    ];
}
usort($activities, fn($a, $b) => strtotime($b['date']) - strtotime($a['date']));
$activities = array_slice($activities, 0, 5);


$campus_name_display = "N/A";

if (!empty($campus_id)) {
    $stmt = $conn->prepare("SELECT campus_name FROM campuses WHERE campus_id = ?");
    $stmt->bind_param('i', $campus_id);
    $stmt->execute();
    $res = $stmt->get_result();
    if ($row = $res->fetch_assoc()) {
        $campus_name_display = $row['campus_name'];
    }
    $stmt->close();
}
$department_fullnames = [
    'CCS' => 'College of Computer Studies',
    'CTE' => 'College of Teacher Education',
    'CFND' => 'College of Food Nutrition and Dietetics',
    'CIT' => 'College of Industrial Technology',
    'CA' => 'College of Agriculture',
    'CAS' => 'College of Arts and Sciences',
    'CBAA' => 'College of Business Administration and Accountancy',
    'CE' => 'College of Engineering',
    'CCJE' => 'College of Criminal Justice Education',
    'CF' => 'College of Forestry',
    'CHMT' => 'College of Hospitality Management and Tourism',
    'CNAH' => 'College of Nursing and Allied Health'
];
$department_display = $department_fullnames[$department_id] ?? $department_id;

// After your monthly counts loop
$months_labels = [];
$month_values = [];

for ($m = 1; $m <= 12; $m++) {
    $months_labels[] = date('M', mktime(0, 0, 0, $m, 1));
    $month_values[] = $monthly_counts[$m];
}

// ---- Completed This Month ----
$sql = "SELECT COUNT(*) AS cnt 
        FROM intellectual_properties 
        WHERE status = 'Completed'
          AND YEAR(date_submitted_to_itso) = YEAR(CURDATE())
          AND MONTH(date_submitted_to_itso) = MONTH(CURDATE())
          AND deleted_at IS NULL
          {$filter_sql}";
$stmt = $conn->prepare($sql);
if ($hasFilter) {
    bindCoordFilter($stmt, $department_id, $campus_id, $user_id);
}
$stmt->execute();
$res = $stmt->get_result();
$status_counts['CompletedThisMonth'] = (int)($res->fetch_assoc()['cnt'] ?? 0);
$stmt->close();

$cssPath = __DIR__ . '/assets/css/coord_content.css';
$cssVer  = is_file($cssPath) ? filemtime($cssPath) : 1;
?>

<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="utf-8">
<title>Coordinator Dashboard</title>
<link rel="stylesheet" href="assets/css/coord_content.css?v=<?= $cssVer ?>">
<link rel="icon" type="image/png" href="ITSO.png">
<script src="assets/libs/chart.js/chart.umd.min.js"></script>

</head>
<body>


<!-- TOP ROW -->
<div class="stats-row" data-tour="dash-stats">
  <div class="stat-card pending">
    <div class="stat-title">Pending Review <i class="fas fa-exclamation-circle"></i></div>
    <div class="stat-value" id="pendingIPs"><?= (int)($status_counts['Pending'] ?? 0) ?></div>
    <div class="stat-subtext">Awaiting action</div>
  </div>

  <div class="stat-card ongoing">
    <div class="stat-title">Ongoing <i class="fas fa-sync"></i></div>
    <div class="stat-value" id="ongoingIPs"><?= (int)($status_counts['Ongoing'] ?? 0) ?></div>
    <div class="stat-subtext">Under review</div>
  </div>

  <div class="stat-card completed">
    <div class="stat-title">Completed <i class="fas fa-check-circle"></i></div>
    <div class="stat-value" id="completedIPs"><?= (int)($status_counts['Completed'] ?? 0) ?></div>
    <div class="stat-subtext">+<?= (int)($status_counts['CompletedThisMonth'] ?? 0) ?> this month</div>
  </div>

  <div class="stat-card user">
    <div class="stat-title">Approval Rate <i class="fas fa-chart-bar"></i></div>
    <div class="stat-value"><?= $approval_rate ?>%</div>
    <div class="stat-subtext">Department Performance</div>
  </div>
</div>



<!-- MIDDLE + BOTTOM GRID -->
<div class="main-grid">
  <!-- Left side - FOR REVISION LIST (paginated) -->
  <div class="pie-box revision-box" data-tour="dash-revision">
    <div class="revision-list-header">
      <h3><i class="fas fa-edit"></i> FOR REVISION</h3>
      <span class="revision-count-badge"><?= count($for_revision_list) ?> Applications</span>
    </div>

    <div class="revision-list-scroll" id="revisionList"></div>
    <div class="revision-pager" id="revisionPager"></div>
  </div>

  <div class="right-section">
  <!-- Top right - line chart -->
<div class="line-box" data-tour="dash-monthly">
    <form method="GET" style="margin-bottom: 10px; text-align:center;">
        <label for="year" style="font-size:14px;"><i class="fas fa-calendar-alt"></i> Select Year:</label>
        <select name="year" id="year" onchange="this.form.submit()" 
            style="padding:4px 8px; border-radius:6px; border:1px solid #ccc;">
            <?php foreach ($years as $year): ?>
                <option value="<?php echo $year; ?>" 
                    <?php echo ($year == $selectedYear) ? 'selected' : ''; ?>>
                    <?php echo $year; ?>
                </option>
            <?php endforeach; ?>
        </select>
    </form>
    <div class="chart-wrapper">
        <canvas id="monthsChart"></canvas>
    </div>
</div>

  <div class="activity-box" data-tour="dash-activity">
  <!-- Bottom right - recent activity -->
  <div class="recent-activity" id="recentActivityContainer">
    <div class="title">RECENT ACTIVITY</div>

    <?php if (count($activities) === 0): ?>
      <div style="color:#d1d5db;font-style:italic">No recent activity</div>
    <?php else: ?>
      <?php foreach ($activities as $a): ?>
        <div class="recent-item">
          <div><?= $a['type'] === 'notification' ? '🔔' : '📄' ?> <strong><?= htmlspecialchars($a['title']); ?></strong></div>
          <div class="msg"><?= htmlspecialchars($a['message']); ?></div>
          <div class="date"><?= date("M d, Y h:i A", strtotime($a['date'])); ?></div>
        </div>
      <?php endforeach; ?>
    <?php endif; ?>
  </div>
</div>
      </div>
      </div>

<script>
const monthsLabels = <?= json_encode($months_labels) ?>;
const monthsData = <?= json_encode($month_values) ?>;

const monthsChartCanvas = document.getElementById('monthsChart');
if (monthsChartCanvas) {
  const ctx = monthsChartCanvas.getContext('2d');

  // Create gradient for area fill
  const gradient = ctx.createLinearGradient(0, 0, 0, 250);
  gradient.addColorStop(0, 'rgba(253, 186, 116, 0.35)'); 
  gradient.addColorStop(1, 'rgba(253, 186, 116, 0)');  

// Custom plugin para lumabas yung number sa taas ng bawat bar
const showValuePlugin = {
  id: 'showValue',
  afterDatasetsDraw(chart) {
    const { ctx } = chart;
    chart.data.datasets.forEach((dataset, i) => {
      const meta = chart.getDatasetMeta(i);
      meta.data.forEach((bar, index) => {
        const value = dataset.data[index];
        ctx.save();
        ctx.fillStyle = '#334155';
        ctx.font = 'bold 12px Inter, sans-serif';
        ctx.textAlign = 'center';
        ctx.fillText(value, bar.x, bar.y - 6);
        ctx.restore();
      });
    });
  }
};

new Chart(ctx, {
  type: 'bar',
  data: {
    labels: monthsLabels,
    datasets: [{
      label: 'All Intellectual Properties (<?= $selectedYear ?>)',
      data: monthsData,
      backgroundColor: 'rgba(32, 112, 75, 0.77)',
      borderColor: 'rgba(0, 0, 0, 0.9)',
      borderWidth: 1,
      borderRadius: 6
    }]
  },
  plugins: [showValuePlugin],
  options: {
    responsive: true,
    maintainAspectRatio: false,
    devicePixelRatio: window.devicePixelRatio,
    plugins: {
      legend: {
        display: true,
        position: 'top',
        labels: {
          color: '#475569',
          font: { family: 'Inter, sans-serif', size: 13, weight: '500' },
          padding: 10
        }
      },
      tooltip: {
        backgroundColor: 'rgba(255, 255, 255, 0.95)',
        titleColor: '#0f172a',
        bodyColor: '#1e293b',
        borderColor: 'rgba(0,0,0,0.08)',
        borderWidth: 1,
        displayColors: false,
        padding: 12,
        cornerRadius: 8
      }
    },
    scales: {
      x: {
        ticks: { color: '#475569', font: { family: 'Inter, sans-serif', size: 12 } },
        grid: { color: 'rgba(226, 232, 240, 0.35)', lineWidth: 0.8 }
      },
      y: {
        beginAtZero: true,
        suggestedMax: Math.max(...monthsData) + 1,
        ticks: { color: '#475569', font: { family: 'Inter, sans-serif', size: 12 }, stepSize: 1 },
        grid: { color: 'rgba(226, 232, 240, 0.35)', lineWidth: 0.8 }
      }
    },
    elements: {
      line: { borderJoinStyle: 'round' },
      point: { borderWidth: 1 }
    }
  }
});
} // End of monthsChart if block


// ===== FOR REVISION LIST (paginated) =====
const REVISION_PER_PAGE = 4;   // i-adjust ayon sa taas ng box
let revisionItems = <?= json_encode($for_revision_js) ?>;
let revisionPage = 1;

function escapeAttr(text) {
  return escapeHtml(String(text ?? '')).replace(/"/g, '&quot;').replace(/'/g, '&#39;');
}

function renderRevisionList() {
  const listEl  = document.getElementById('revisionList');
  const pagerEl = document.getElementById('revisionPager');
  const badge   = document.querySelector('.revision-count-badge');
  if (!listEl || !pagerEl) return;

  const total = revisionItems.length;
  const totalPages = Math.max(1, Math.ceil(total / REVISION_PER_PAGE));
  if (revisionPage > totalPages) revisionPage = totalPages;
  if (revisionPage < 1) revisionPage = 1;

  if (badge) badge.textContent = `${total} Applications`;

  if (total === 0) {
    listEl.innerHTML = `
      <div class="no-revision-vertical">
        <i class="fas fa-check-circle"></i>
        <p>No applications for revision</p>
      </div>`;
    pagerEl.innerHTML = '';
    return;
  }

  const start = (revisionPage - 1) * REVISION_PER_PAGE;
  const slice = revisionItems.slice(start, start + REVISION_PER_PAGE);

  listEl.innerHTML = slice.map(item => `
    <div class="revision-item-card">
      <div class="revision-item-title">${escapeHtml(item.title)}</div>
      <div class="revision-item-meta">
        <span class="tracking-id-inline" data-id="${escapeAttr(item.tracking_id)}"
              onclick="copyTrackingID(this.dataset.id, this)"
              style="cursor: pointer;" title="Click to copy">
          <i class="fas fa-copy"></i> ${escapeHtml(item.tracking_id)}
        </span>
        <span class="status-badge status-revision">FOR REVISION</span>
      </div>
      <div class="revision-item-date">
        <i class="fas fa-calendar"></i> ${escapeHtml(item.date)}
      </div>
    </div>
  `).join('');

  pagerEl.innerHTML = totalPages > 1 ? `
    <button onclick="changeRevisionPage(-1)" ${revisionPage === 1 ? 'disabled' : ''}>
      <i class="fas fa-chevron-left"></i>
    </button>
    <span>Page ${revisionPage} of ${totalPages}</span>
    <button onclick="changeRevisionPage(1)" ${revisionPage === totalPages ? 'disabled' : ''}>
      <i class="fas fa-chevron-right"></i>
    </button>
  ` : '';
}

function changeRevisionPage(delta) {
  revisionPage += delta;
  renderRevisionList();
}

renderRevisionList();


// ===== REALTIME DASHBOARD UPDATES =====
function updateDashboardRealtime() {
  console.log('🔄 Coordinator: Checking for updates...');
  
  // Check if there's an open modal - skip update if true
  const modals = document.querySelectorAll('.modal, .swal2-container');
  let hasOpenModal = false;
  modals.forEach(modal => {
    if (modal && (modal.style.display === 'block' || modal.classList.contains('swal2-shown'))) {
      hasOpenModal = true;
    }
  });
  
  if (hasOpenModal) {
    console.log('⏸️ Modal is open, skipping update');
    return;
  }

  fetch('user_includes/fetch_dashboard_realtime.php')
    .then(res => {
      console.log('Coordinator fetch response status:', res.status);
      if (!res.ok) {
        throw new Error('HTTP error! status: ' + res.status);
      }
      return res.json();
    })
    .then(data => {
      if (!data.success) {
        console.error('❌ Dashboard update failed:', data.error || 'Unknown error');
        return;
      }

      console.log('📦 Data received from server:', {
        timestamp: data.timestamp,
        counts: data.counts,
        for_revision_count: data.for_revision_list?.length || 0,
        recent_activity_count: data.recent_activity?.length || 0
      });

      // ----- Update Status Counts -----
      const counts = data.counts;
      const pendingEl = document.getElementById('pendingIPs');
      const ongoingEl = document.getElementById('ongoingIPs');
      const completedEl = document.getElementById('completedIPs');
      
      if (pendingEl) pendingEl.textContent = counts.Pending;
      if (ongoingEl) ongoingEl.textContent = counts.Ongoing;
      if (completedEl) completedEl.textContent = counts.Completed;

      // Update "Completed this month" subtext
      const completedSubtext = document.querySelector('.stat-card.completed .stat-subtext');
      if (completedSubtext) {
        completedSubtext.textContent = `+${counts.CompletedThisMonth} this month`;
      }

      // ----- Update FOR REVISION List -----
      revisionItems = (data.for_revision_list || []).map(i => ({
        tracking_id: i.tracking_id,
        title: i.title,
        date: i.date
      }));
      renderRevisionList();

      // ----- Update Recent Activity -----
      const activityContainer = document.getElementById('recentActivityContainer');
      if (activityContainer) {
        if (data.recent_activity.length === 0) {
          activityContainer.innerHTML = '<div style="color:#d1d5db;font-style:italic">No recent activity</div>';
        } else {
          let activityHtml = '<div class="title">RECENT ACTIVITY</div>';
          data.recent_activity.forEach(item => {
            const icon = item.type === 'notification' ? '🔔' : '📄';
            const dateFormatted = formatDate(item.date);
            
            activityHtml += `
              <div class="recent-item">
                <div>${icon} <strong>${escapeHtml(item.title)}</strong></div>
                <div class="msg">${escapeHtml(item.message)}</div>
                <div class="date">${dateFormatted}</div>
              </div>
            `;
          });
          activityContainer.innerHTML = activityHtml;
        }
      }

      console.log('✅ Dashboard updated successfully at ' + new Date().toLocaleTimeString());
      console.log('Counts:', data.counts);
    })
    .catch(err => {
      console.error('❌ Error fetching dashboard updates:', err);
    });
}

// Helper function to escape HTML
function escapeHtml(text) {
  const div = document.createElement('div');
  div.textContent = text;
  return div.innerHTML;
}

// Helper function to format date
function formatDate(dateStr) {
  if (!dateStr) return '';
  const d = new Date(dateStr);
  if (isNaN(d)) return dateStr;
  return d.toLocaleString('en-US', { 
    month: 'short', 
    day: '2-digit', 
    year: 'numeric', 
    hour: '2-digit', 
    minute: '2-digit', 
    hour12: true 
  });
}

// Start realtime updates - every 5 seconds
console.log('🔄 Coordinator Dashboard: Starting realtime updates (5 second interval)');
setInterval(updateDashboardRealtime, 5000);

// Initial update after 2 seconds
setTimeout(() => {
  console.log('🔄 Running initial dashboard update...');
  updateDashboardRealtime();
}, 2000);

// ===== COPY TRACKING ID FUNCTION =====
function copyTrackingID(trackingId, element) {
  if (navigator.clipboard && window.isSecureContext) {
    navigator.clipboard.writeText(trackingId).then(() => {
      showCopiedFeedback(element, trackingId);
    });
  } else {
    // Fallback for older browsers
    const textarea = document.createElement('textarea');
    textarea.value = trackingId;
    document.body.appendChild(textarea);
    textarea.select();
    try {
      document.execCommand('copy');
      showCopiedFeedback(element, trackingId);
    } catch (err) {
      console.error('Fallback copy failed:', err);
    }
    document.body.removeChild(textarea);
  }
}

function showCopiedFeedback(element, originalText) {
  const originalHTML = element.innerHTML;
  element.innerHTML = '<i class="fas fa-check"></i> Copied!';
  element.style.color = '#22c55e';
  setTimeout(() => {
    element.innerHTML = '<i class="fas fa-copy"></i> ' + originalText;
    element.style.color = '';
  }, 1500);
}

</script>

</body>
</html>