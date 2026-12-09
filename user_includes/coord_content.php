<?php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

include 'db_connect.php';

// -----------------------
// SOFT DELETE LOGIC (Must be at the very top before any output)
// -----------------------
if (isset($_GET['action']) && $_GET['action'] == 'do_delete' && isset($_GET['id'])) {
    $del_id = (int)$_GET['id'];
    $del_stmt = $conn->prepare("UPDATE intellectual_properties SET deleted_at = NOW() WHERE ip_id = ?");
    if ($del_stmt) {
        $del_stmt->bind_param("i", $del_id);
        $del_stmt->execute();
        $del_stmt->close();
    }
    // Clean redirect - no output before this
    if (ob_get_level()) ob_clean(); // Clear any buffered output
    header("Location: index.php?page=coord_content");
    exit();
}

// Now safe to start output buffering for the rest of the page
ob_start();

// Naka-hide na ang output nito gamit ang ob_start para hindi makapag-sput ng <br />
if (rand(1, 100) === 1) {
    ob_start(); 
    include 'auto_delete_trash.php'; 
    ob_end_clean(); 
}

// -----------------------
// Regular page: load intellectual properties with optional filters
// -----------------------
 $role = $_SESSION['role'] ?? '';
 $department_id = $_SESSION['department_id'] ?? '';
 $campus_id = $_SESSION['campus_id'] ?? '';
 $user_id = $_SESSION['user_id'] ?? null;

 $conditions = [];
 $params = [];
 $types = "";

// Apply filters if coordinator
if ($role === 'Coordinator') {
    $dept_campus_filters = [];
    
    if (!empty($department_id)) {
        $dept_campus_filters[] = "ip.department_id = ?";
        $types .= "i";
        $params[] = $department_id;
    }
    if (!empty($campus_id)) {
        $dept_campus_filters[] = "ip.campus_id = ?";
        $types .= "i";
        $params[] = $campus_id;
    }
    
    // Show applications matching scope OR created by this user (for NULL campus/dept routing)
    if (!empty($dept_campus_filters) && $user_id) {
        $conditions[] = "((" . implode(" AND ", $dept_campus_filters) . ") OR ip.created_by_user_id = ?)";
        $params[] = $user_id;
        $types .= "i";
    } elseif (!empty($dept_campus_filters)) {
        $conditions[] = "(" . implode(" AND ", $dept_campus_filters) . ")";
    } elseif ($user_id) {
        $conditions[] = "ip.created_by_user_id = ?";
        $params[] = $user_id;
        $types .= "i";
    }
}

// I-filter na agad yung mga naka-delete para hindi na sila lumabas sa listahan
 $conditions[] = "ip.deleted_at IS NULL";

 $where = "WHERE " . implode(" AND ", $conditions);

// Optional status filter
 $status_filter = $_GET['status'] ?? '';

if (!empty($status_filter)) {
    if ($status_filter === 'For Revision') {
        $where .= " AND ip.status = 'For Revision'";
    } else {
        $where .= " AND ip.status = ?";
        $params[] = $status_filter;
        $types .= "s";
    }
}

// -----------------------
// PAGINATION SETTINGS
// -----------------------
$per_page = 10; // ilang applications per page
$page_num = isset($_GET['p']) ? max(1, (int)$_GET['p']) : 1;
$offset = ($page_num - 1) * $per_page;

// Count total rows muna (para malaman ilang pages kailangan)
$count_query = "
SELECT COUNT(*) as total
FROM intellectual_properties ip
LEFT JOIN campuses c ON ip.campus_id = c.campus_id
LEFT JOIN departments d ON ip.department_id = d.department_id
$where
";
$count_stmt = $conn->prepare($count_query);
if ($params) $count_stmt->bind_param($types, ...$params);
$count_stmt->execute();
$total_rows = $count_stmt->get_result()->fetch_assoc()['total'];
$total_pages = max(1, (int)ceil($total_rows / $per_page));
$count_stmt->close();

// I-clamp yung page_num kung sobrang laki (edge case)
if ($page_num > $total_pages) $page_num = $total_pages;
$offset = ($page_num - 1) * $per_page;

// -----------------------
// MAIN QUERY (with LIMIT/OFFSET na)
// -----------------------
$query = "
SELECT ip.*, c.campus_name, d.department_name, ip.chairperson_highlights
FROM intellectual_properties ip
LEFT JOIN campuses c ON ip.campus_id = c.campus_id
LEFT JOIN departments d ON ip.department_id = d.department_id
 $where
ORDER BY ip.created_at DESC, ip.ip_id DESC
LIMIT ? OFFSET ?
";

$stmt = $conn->prepare($query);
$limit_types = $types . "ii";
$limit_params = array_merge($params, [$per_page, $offset]);
$stmt->bind_param($limit_types, ...$limit_params);
$stmt->execute();
$result = $stmt->get_result();

 $campus_name_display = "N/A";
 $department_display = "N/A";

if ($role === 'Coordinator') {
    // Kunin yung campus/department base sa account ng coordinator (session), hindi sa unang row ng results
    if (!empty($campus_id)) {
        $cname_stmt = $conn->prepare("SELECT campus_name FROM campuses WHERE campus_id = ?");
        $cname_stmt->bind_param("i", $campus_id);
        $cname_stmt->execute();
        $cname_row = $cname_stmt->get_result()->fetch_assoc();
        $campus_name_display = $cname_row['campus_name'] ?? "N/A";
        $cname_stmt->close();
    }
    if (!empty($department_id)) {
        $dname_stmt = $conn->prepare("SELECT department_name FROM departments WHERE department_id = ?");
        $dname_stmt->bind_param("i", $department_id);
        $dname_stmt->execute();
        $dname_row = $dname_stmt->get_result()->fetch_assoc();
        $department_display = $dname_row['department_name'] ?? "N/A";
        $dname_stmt->close();
    }
} elseif ($result->num_rows > 0) {
    // Fallback para sa ibang roles (hal. Admin) — base pa rin sa unang row ng results
    $first_row = $result->fetch_assoc();
    $campus_name_display = $first_row['campus_name'] ?? "N/A";
    $department_display = $first_row['department_name'] ?? "N/A";
    $result->data_seek(0);
}

ob_end_flush(); 

function jsAttr($value) {
    return htmlspecialchars(json_encode((string)($value ?? '')), ENT_QUOTES, 'UTF-8');
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<title>Coordinator Dashboard</title>
<link rel="icon" type="image/png" href="ITSO.png">
<link rel="stylesheet" href="assets/css/coord_content.css?v=<?= filemtime('assets/css/coord_content.css') ?>">
<link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600&display=swap" rel="stylesheet">
<script src="assets/libs/chart.js/chart.umd.min.js"></script>
</head>

<body>

<div style="display: flex; align-items: center; justify-content: flex-end; margin-bottom: 5px; position: relative;">
    <!-- Filter Icon -->
    <svg xmlns="http://www.w3.org/2000/svg" width="22" height="22" fill="currentColor"
      class="bi bi-funnel" viewBox="0 0 16 16" id="filterIcon" data-tour="ip-filter"
      style="position: absolute; top: 60px; right: 40px; color: #28453D; cursor: pointer; z-index: 999;">
      <path d="M1.5 1.5A.5.5 0 0 1 2 1h12a.5.5 0 0 1 .5.5v2a.5.5 
      0 0 1-.128.334L10 8.692V13.5a.5.5 0 0 1-.342.474l-3 
      1A.5.5 0 0 1 6 14.5V8.692L1.628 
      3.834A.5.5 0 0 1 1.5 3.5zm1 
      .5v1.308l4.372 4.858A.5.5 0 0 
      1 7 8.5v5.306l2-.666V8.5a.5.5 
      0 0 1 .128-.334L13.5 
      3.308V2z"/>
    </svg>

    <!-- Filter List -->
    <div id="filterMenu" style="
      display: none;
      position: absolute;
      top: 55px;
      right: 35px;
      background: #fff;
      border: 1px solid #ccc;
      border-radius: 8px;
      box-shadow: 0 4px 10px rgba(0,0,0,0.1);
      z-index: 1000;
      width: 160px;
    ">
      <div class='filter-option' data-value="">All</div>
      <div class='filter-option' data-value="For Revision">For Revision</div>
      <div class='filter-option' data-value="Pending">Pending</div>
      <div class='filter-option' data-value="Ongoing">Ongoing</div>
      <div class='filter-option' data-value="Completed">Completed</div>
    </div>
</div>

<div class="search-bell">
<input type="text" id="searchInput" data-tour="ip-search" placeholder="Search applications...">
<!-- Notification Bell -->
<i class="fas fa-bell" id="notifBell" data-tour="ip-bell" style="font-size: 26px; cursor: pointer; color:#28453D; margin-left: 50px;"></i>
<span id="notifCount" class="notif-count">0</span>

<div id="notifDropdown" class="notif-dropdown">
    <h4>Notifications</h4>
    <div id="notifList">
        <div class="notif-empty">Loading...</div>
</div>
</div>
</div>


<div class="table-container" data-tour="ip-table" style="position: relative;">
  <h2>All Intellectual Properties (LSPU - <?php echo htmlspecialchars($campus_name_display); ?> | <?php echo htmlspecialchars($department_display); ?>)</h2>
  <div style="max-height: 74vh; overflow-y: auto;">
  <table>
    <thead>
      <tr>
        <th>Title</th>
        <th>Authors</th>
        <th>Applicant</th>
        <th>Classification</th>
        <th>Status</th>
        <th>Date Submitted to ITSO</th>
        <th>Date Submitted to IPOPHIL</th>
        <th>Expiration Date</th>
        <th>Remarks</th>
        <th></th>
      </tr>
    </thead>
    <tbody>
      <?php while ($row = $result->fetch_assoc()): ?>
      <?php
        $status_class = '';
        switch (strtolower($row['status'])) {
          case 'completed': $status_class = 'status-completed'; break;
          case 'pending': $status_class = 'status-pending'; break;
          case 'ongoing': $status_class = 'status-ongoing'; break;
          case 'for revision': $status_class = 'status-revision'; break;
        }
      ?>
      <tr data-ipid="<?= $row['ip_id']; ?>">
        <td>
          <div style="font-weight: 600; color: #28453D;"><?= htmlspecialchars($row['title']); ?></div>
          <div style="font-size: 12px; color: #6b7280; margin-top: 3px;">
            <span style="cursor: pointer; color: #0bb5b5c3; font-weight: 500;" onclick="copyTrackingId(this, '<?= htmlspecialchars($row['tracking_id']); ?>')">
              <i class="fas fa-copy" style="font-size: 13px; vertical-align: middle;"></i>
              <span><?= htmlspecialchars($row['tracking_id']); ?></span>
            </span>
          </div>
        </td>
        <td><?= htmlspecialchars($row['authors']); ?></td>
        <td><?= htmlspecialchars($row['applicant_name']); ?></td>
        <td><?= htmlspecialchars($row['classification']); ?></td>
        <td><span class="status-badge <?= $status_class; ?>"><?= htmlspecialchars($row["status"]); ?></span></td>
        <td><?= !empty($row['date_submitted_to_itso']) ? date('F d, Y', strtotime($row['date_submitted_to_itso'])) : 'No Date'; ?></td>
        <td><?= !empty($row['date_submitted_to_ipophil']) && $row['date_submitted_to_ipophil'] !== "0000-00-00" ? date('F d, Y', strtotime($row['date_submitted_to_ipophil'])) : 'N/A'; ?></td>
        <td>
          <?php
            if (!empty($row['expiration_date']) && $row['expiration_date'] !== '0000-00-00') {
              $exp_date = strtotime($row['expiration_date']);
              $today = time();
              $diff_days = ($exp_date - $today) / (60*60*24);
              $color_class = ($diff_days < 0) ? 'expired' : (($diff_days <= 180) ? 'expiring-soon' : (($diff_days <= 365) ? 'expiring-year' : ''));
              echo "<span class='$color_class'>" . date('F d, Y', $exp_date) . "</span>";
            } else {
              echo 'N/A';
            }
          ?>
        </td>
        <td>
          <?php if (!empty($row['remarks']) && trim($row['remarks']) !== ''): ?>
            <i class="fas fa-exclamation-triangle" style="font-size: 14px; color: #eab308; vertical-align: middle; margin-right: 5px;"></i>
            <?= htmlspecialchars($row['remarks']); ?>
          <?php else: ?>
            <span style="color: #9ca3af; font-style: italic;">No remarks</span>
          <?php endif; ?>
        </td>
        <td>
        <button onclick="openUpdateModal(
          <?= (int)$row['ip_id']; ?>,
          <?= jsAttr($row['classification']); ?>,
          <?= jsAttr($row['endorsement_letter']); ?>,
          <?= jsAttr($row['application_form']); ?>,
          <?= jsAttr($row['application_fee']); ?>,
          <?= jsAttr($row['issued_certificate']); ?>,
          <?= jsAttr($row['project_file']); ?>,
          <?= jsAttr($row['title']); ?>,
          <?= jsAttr($row['authors']); ?>,
          <?= jsAttr($row['abstract']); ?>,
          <?= jsAttr($row['email']); ?>,
          <?= jsAttr($row['applicant_name']); ?>,
          <?= (int)($row['campus_id'] ?? 0); ?>,
          <?= (int)($row['department_id'] ?? 0); ?>,
          <?= jsAttr($row['date_submitted_to_itso']); ?>,
          <?= jsAttr($row['date_submitted_to_ipophil']); ?>,
          <?= (int)($row['submitted'] ?? 0); ?>
        )" class="update-badge"><i class="fas fa-edit"></i></button>

<button onclick="openViewModal(
  <?= jsAttr($row['tracking_id']); ?>,
  <?= jsAttr($row['title']); ?>,
  <?= jsAttr($row['authors']); ?>,
  <?= jsAttr($row['applicant_name']); ?>,
  <?= jsAttr($row['classification']); ?>,
  <?= jsAttr($row['status']); ?>,
  <?= jsAttr($row['campus_name']); ?>,
  <?= jsAttr($row['remarks']); ?>,
  <?= jsAttr($row['endorsement_letter']); ?>,
  <?= jsAttr($row['application_form']); ?>,
  <?= jsAttr($row['application_fee']); ?>,
  <?= jsAttr($row['issued_certificate']); ?>,
  <?= jsAttr($row['project_file']); ?>,
  <?= jsAttr($row['highlighted_pdf'] ?? ''); ?>
)" class="view-badge"><i class="fas fa-eye"></i></button>

<?php if (!empty($row['chairperson_highlights'])): ?>
<button onclick="window.location.href='coord_view_highlights.php?ip_id=<?= $row['ip_id']; ?>'" class="highlights-badge" title="View Revision Notes" style="background: #fbbf24; color: #0c0c0c; border: none; padding: 4px 6px; border-radius: 6px; cursor: pointer; margin-left: 5px;">
  <i class="fas fa-highlighter" style="font-size: 12px;"></i>
</button>
<?php endif; ?>

<button onclick="moveToTrash(<?= (int)$row['ip_id']; ?>, <?= jsAttr($row['title']); ?>)" class="delete-badge" title="Move to Trash" style="background: #e29494; color: #0c0c0c; border: none; padding: 4px 6px; border-radius: 6px; cursor: pointer; margin-left: 5px;">
  <i class="fas fa-trash" style="font-size: 12px;"></i>
</button>
        </td>
      </tr>
      <?php endwhile; ?>
    </tbody>
  </table>
  </div>
</div>
  <!-- Pagination Controls -->
  <div class="pagination-container" data-tour="ip-pagination" style="display:flex; justify-content:center; align-items:center; gap:6px; margin-top:20px; flex-wrap:wrap;">
    <?php
      $query_params = $_GET;

      function buildPageUrl($p, $query_params) {
          $query_params['p'] = $p;
          return 'index.php?page=coord_content&' . http_build_query($query_params);
      }
    ?>

    <?php if ($page_num > 1): ?>
      <a href="<?= buildPageUrl($page_num - 1, $query_params) ?>" class="page-btn">‹ Prev</a>
    <?php endif; ?>

    <?php
      $range = 2; // ilang page numbers ang lalabas sa magkabilang side
      $start = max(1, $page_num - $range);
      $end = min($total_pages, $page_num + $range);

      if ($start > 1) {
          echo '<a href="' . buildPageUrl(1, $query_params) . '" class="page-btn">1</a>';
          if ($start > 2) echo '<span class="page-dots">...</span>';
      }

      for ($i = $start; $i <= $end; $i++):
        $active = ($i == $page_num) ? 'active' : '';
    ?>
      <a href="<?= buildPageUrl($i, $query_params) ?>" class="page-btn <?= $active ?>"><?= $i ?></a>
    <?php endfor; ?>

    <?php
      if ($end < $total_pages) {
          if ($end < $total_pages - 1) echo '<span class="page-dots">...</span>';
          echo '<a href="' . buildPageUrl($total_pages, $query_params) . '" class="page-btn">' . $total_pages . '</a>';
      }
    ?>

    <?php if ($page_num < $total_pages): ?>
      <a href="<?= buildPageUrl($page_num + 1, $query_params) ?>" class="page-btn">Next ›</a>
    <?php endif; ?>

    <span style="margin-left:15px; font-size:13px; color:#6b7280;">
      Page <?= $page_num ?> of <?= $total_pages ?> (<?= $total_rows ?> total applications)
    </span>
  </div>
</div>

<!-- Update Modal (same design as edit_applications.php) -->
<div id="updateModalOverlay" class="edit-modal-overlay">
  <div class="edit-modal-box">
    <div class="edit-modal-header">
      <h3><i class="fas fa-edit"></i> Update Application</h3>
      <span class="edit-modal-close" onclick="closeModal()">&times;</span>
    </div>

    <form id="updateForm" action="process_update.php" method="POST" enctype="multipart/form-data">
      <input type="hidden" name="ip_id" id="ip_id">

      <div class="edit-form-group">
        <label>Title *</label>
        <input type="text" name="title" id="edit_title" required>
      </div>

      <div class="edit-form-group">
        <label>Abstract <span style="font-weight:400; color:#9ca3af;">(Required if there is no PDF Project File)</span></label>
        <textarea name="abstract" id="edit_abstract" rows="4"></textarea>
      </div>

      <div class="edit-form-group">
        <label>Authors *</label>
        <div id="edit-authors-list" class="authors-container"></div>
        <button type="button" id="edit-add-author-btn" class="author-btn add">
          <i class="fas fa-plus"></i> Add Author
        </button>
      </div>

      <div class="edit-form-group">
        <label>Author Email</label>
        <input type="email" name="email" id="edit_email">
      </div>

      <div class="edit-form-group">
        <label>Classification *</label>
        <select name="classification" id="edit_classification" required>
          <option value="">--Select--</option>
          <option value="Copyright">Copyright</option>
          <option value="Patent">Patent</option>
          <option value="Trademark">Trademark</option>
          <option value="Utility Model">Utility Model</option>
          <option value="Industrial Design">Industrial Design</option>
        </select>
      </div>

      <div class="edit-form-group">
        <label>Applicant Name *</label>
        <input type="text" name="applicant_name" id="edit_applicant_name" required>
      </div>

      <div class="edit-form-group">
        <label>Campus</label>
        <select name="campus_id" id="edit_campus_id">
          <option value="">--Select Campus--</option>
          <?php
          $campusQuery2 = $conn->query("SELECT campus_id, campus_name FROM campuses");
          while ($campus2 = $campusQuery2->fetch_assoc()):
          ?>
            <option value="<?= $campus2['campus_id']; ?>"><?= htmlspecialchars($campus2['campus_name']); ?></option>
          <?php endwhile; ?>
        </select>
      </div>

      <div class="edit-form-group">
        <label>Department</label>
        <select name="department_id" id="edit_department_id">
          <option value="">--Select Department--</option>
        </select>
      </div>

      <div class="edit-form-group">
        <label>Date Submitted to ITSO</label>
        <input type="date" name="date_submitted_to_itso" id="edit_date_submitted_to_itso">
      </div>

      <div class="edit-form-group">
        <label>Date Submitted to IPOPHIL</label>
        <input type="date" name="date_submitted_to_ipophil" id="edit_date_submitted_to_ipophil">
      </div>

      <div class="edit-form-group">
        <label style="display: flex; align-items: center; gap: 8px; cursor: pointer;">
          <input type="checkbox" name="submitted_to_ipophil" id="edit_submitted" value="1" style="width:auto;">
          Submitted to IPOPHIL
        </label>
      </div>

      <div style="margin-top: 24px; padding-top: 20px; border-top: 2px solid #e5e7eb;">
        <h4 style="font-size: 15px; font-weight: 700; color: #374151; margin-bottom: 12px;">
          <i class="fas fa-file-upload"></i> Upload Files
        </h4>
        <p style="font-size: 12px; color: #6b7280; margin-bottom: 16px;">
          <i class="fas fa-info-circle"></i> Upload new files to replace existing ones (optional)
        </p>

        <div class="edit-form-group">
          <label>Application Form <i style="font-size: 11px; color: #9ca3af;">(PDF only)</i></label>
          <input type="file" name="application_form" accept=".pdf">
          <small id="appform_name" style="color: #6b7280; font-size: 12px; margin-top: 4px; display: block;"></small>
        </div>

        <div class="edit-form-group">
          <label>Project File <i style="font-size: 11px; color: #9ca3af;">(PDF only)</i></label>
          <input type="file" name="project_file" accept=".pdf,.zip">
          <small id="project_name" style="color: #6b7280; font-size: 12px; margin-top: 4px; display: block;"></small>
        </div>

        <div class="edit-form-group">
          <label>Endorsement Letter <i style="font-size: 11px; color: #9ca3af;">(PDF only)</i></label>
          <input type="file" name="endorsement_letter" accept=".pdf">
          <small id="endorsement_name" style="color: #6b7280; font-size: 12px; margin-top: 4px; display: block;"></small>
        </div>

        <div class="edit-form-group">
          <label>Application Fee <i style="font-size: 11px; color: #9ca3af;">(Receipt from IPOPHIL)</i></label>
          <input type="file" name="application_fee">
          <small id="appfee_name" style="color: #6b7280; font-size: 12px; margin-top: 4px; display: block;"></small>
        </div>

        <div class="edit-form-group">
          <label>Issued Certificate <i style="font-size: 11px; color: #9ca3af;">(Certificate from IPOPHIL, if already issued)</i></label>
          <input type="file" name="issued_certificate">
          <small id="issuedcert_name" style="color: #6b7280; font-size: 12px; margin-top: 4px; display: block;"></small>
        </div>
      </div>

      <div class="edit-modal-buttons">
        <button type="button" class="edit-modal-btn cancel" onclick="closeModal()">Cancel</button>
        <button type="submit" class="edit-modal-btn save">
          <i class="fas fa-save"></i> Update Files
        </button>
      </div>
    </form>
  </div>
</div>

<!-- View Modal -->
<div id="viewModal" class="modal">
  <div class="modal-content modern-modal">
    <div class="modal-header">
      <h2>View Application</h2>
      <button class="close-btn" onclick="closeViewModal()"><i class="fas fa-times"></i></button>
    </div>
    <div class="modal-body">
      <div class="view-grid">
        <div class="view-item"><label>Tracking ID</label><p id="view_tracking_id"></p></div>
        <div class="view-item"><label>Title</label><p id="view_title"></p></div>
        <div class="view-item"><label>Authors</label><p id="view_authors"></p></div>
        <div class="view-item"><label>Applicant</label><p id="view_applicant"></p></div>
        <div class="view-item"><label>Classification</label><p id="view_classification"></p></div>
        <div class="view-item"><label>Status</label><p id="view_status"></p></div>
        <div class="view-item"><label>Campus</label><p id="view_campus"></p></div>
        <div class="view-item full-width"><label>Remarks</label><p id="view_remarks"></p></div>
        <hr style="grid-column: span 2; border: 1px solid rgba(255,255,255,0.2); margin: 15px 0;">
        <div class="view-item full-width"><label>Project File</label><p id="view_projectfile"></p></div>
        <div class="view-item full-width"><label>Endorsement Letter</label><p id="view_endorsement"></p></div>
        <div class="view-item full-width"><label>Application Form</label><p id="view_appform"></p></div>
        <div class="view-item full-width"><label>Application Fee</label><p id="view_appfee"></p></div>
        <div class="view-item full-width"><label>Issued Certificate</label><p id="view_issuedcert"></p></div>
      </div>
    </div>
    <div class="modal-footer">
      <button type="button" class="cancel-btn" onclick="closeViewModal()">Close</button>
    </div>
  </div>
</div>

<!-- Floating Chat Button -->
<div id="chatWidget">
    <div id="chatToggle">💬</div>
    <div id="chatBox">
        <div id="chatHeader">
            <span>ITSO Tracker</span>
            <span id="closeChat" style="cursor:pointer;">&times;</span>
        </div>
        <div id="chatMessages"></div>
        <div id="chatFAQButtons" style="margin:10px 0;">
    <button onclick="sendFAQ('how_to_register')">How to Register</button>
    <button onclick="sendFAQ('track_status')">Track My IP Status</button>
</div>

        <div id="chatInputContainer">
            <input type="text" id="chatInput" placeholder="Enter Tracking ID here...">
            <button id="sendChat"><i class="fas fa-paper-plane"></i></button>
        </div>
    </div>
</div>

<!-- Custom Delete Confirmation Modal -->
<div id="deleteModal" class="modal" style="background: rgba(0,0,0,0.6); z-index: 9999;">
  <div class="modal-content" style="max-width: 420px; background: #fff; border-radius: 12px; padding: 30px; text-align: center; border-top: 5px solid #ef4444;">
    
    <!-- Red Warning Icon -->
    <div style="width: 60px; height: 60px; background: #fee2e2; border-radius: 50%; display: flex; align-items: center; justify-content: center; margin: 0 auto 20px;">
      <i class="fas fa-trash" style="font-size: 30px; color: #dc2626;"></i>
    </div>

    <h3 style="margin: 0 0 10px; color: #1f2937; font-family: 'Inter', sans-serif;">Move to Trash?</h3>
    
    <p style="color: #6b7280; font-size: 14px; margin-bottom: 5px; line-height: 1.5;">
      You are about to delete:
    </p>
    
    <!-- Application Title Container -->
    <p id="deleteAppName" style="color: #28453D; font-weight: 600; font-size: 15px; margin-bottom: 15px; background: #f3f4f6; padding: 10px; border-radius: 6px; word-break: break-word;">
      "Application Title Here"
    </p>

    <p style="color: #9ca3af; font-size: 12px; margin-bottom: 25px;">
      <i class="fas fa-clock" style="vertical-align: middle;"></i>
      It will be permanently deleted after 30 days.
    </p>

    <div style="display: flex; gap: 10px;">
      <button onclick="closeDeleteModal()" style="flex: 1; padding: 12px 10px; background: #f3f4f6; color: #374151; border: none; border-radius: 8px; cursor: pointer; font-weight: 600; font-size: 14px; transition: background 0.2s;">
        Cancel
      </button>
      <button id="confirmDeleteBtn" style="flex: 1; padding: 12px 10px; background: #dc2626; color: #fff; border: none; border-radius: 8px; cursor: pointer; font-weight: 600; font-size: 14px; transition: background 0.2s;">
        Delete
      </button>
    </div>

  </div>
</div>

<!-- Update Loading Overlay -->
<div id="updateLoadingOverlay" style="
  display:none;
  position: fixed;
  inset: 0;
  z-index: 10000;
  background: rgba(255,255,255,0.92);
  flex-direction: column;
  align-items: center;
  justify-content: center;
">
  <svg style="animation: spin 1s linear infinite; height: 56px; width: 56px; color: #28453D;" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24">
    <circle style="opacity:0.25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle>
    <path style="opacity:0.75" fill="currentColor" d="M4 12a8 8 0 018-8v8z"></path>
  </svg>
  <p style="font-size: 17px; font-weight: 600; color: #28453D; margin-top: 16px;">Updating Application...</p>
  <p style="font-size: 13px; color: #6b7280; margin-top: 4px;">Re-analyzing your document.<br>Please wait and do not close this page.</p>
</div>
<style>
@keyframes spin { from { transform: rotate(0deg); } to { transform: rotate(360deg); } }
</style>

</body>

<script>
// ------------ Utility helpers & modal functions ------------
let currentProjectFileGlobal = '';

function openUpdateModal(ip_id, classification, endorsement, appform, appfee, issuedcert, projectfile,
                          title, authors, abstract, email, applicant_name, campus_id, department_id,
                          date_itso, date_ipophil, submitted) {

  currentProjectFileGlobal = projectfile || '';
  document.getElementById('ip_id').value = ip_id;
  document.getElementById('edit_classification').value = classification || '';
  document.getElementById('edit_title').value = title || '';
  document.getElementById('edit_abstract').value = abstract || '';
  document.getElementById('edit_email').value = email || '';
  document.getElementById('edit_applicant_name').value = applicant_name || '';
  document.getElementById('edit_campus_id').value = campus_id || '';
  document.getElementById('edit_submitted').checked = (submitted == 1);

  document.getElementById('edit_date_submitted_to_itso').value =
    (date_itso && date_itso !== '0000-00-00') ? date_itso : '';
  document.getElementById('edit_date_submitted_to_ipophil').value =
    (date_ipophil && date_ipophil !== '0000-00-00') ? date_ipophil : '';

  // Authors
  const authorsList = document.getElementById('edit-authors-list');
  authorsList.innerHTML = '';
  const authorNames = (authors || '').split(',').map(a => a.trim()).filter(a => a.length > 0);
  if (authorNames.length === 0) authorNames.push('');

  authorNames.forEach((name) => {
    renderAuthorRow(name);
  });

  // File labels
  document.getElementById('endorsement_name').innerHTML = endorsement && endorsement !== '0' && endorsement !== 'X' ? "<i class='fas fa-file'></i> Current: <b>" + endorsement + "</b>" : "Current: No file uploaded";
  document.getElementById('appform_name').innerHTML = appform && appform !== '0' && appform !== 'X' ? "<i class='fas fa-file'></i> Current: <b>" + appform + "</b>" : "Current: No file uploaded";
  document.getElementById('appfee_name').innerHTML = appfee && appfee !== '0' && appfee !== 'X' ? "<i class='fas fa-file'></i> Current: <b>" + appfee + "</b>" : "Current: No file uploaded";
  document.getElementById('issuedcert_name').innerHTML = issuedcert && issuedcert !== '0' && issuedcert !== 'X' ? "<i class='fas fa-file'></i> Current: <b>" + issuedcert + "</b>" : "Current: No file uploaded";
  document.getElementById('project_name').innerHTML = projectfile && projectfile !== '0' && projectfile !== 'X' ? "<i class='fas fa-file'></i> Current: <b>" + projectfile + "</b>" : "Current: No file uploaded";

  loadDepartmentsForUpdate(department_id);

  document.getElementById('updateModalOverlay').classList.add('show');
}

function renderAuthorRow(name) {
  const authorsList = document.getElementById('edit-authors-list');
  const row = document.createElement('div');
  row.className = 'author-row';
  row.innerHTML = `
    <input type="text" name="authors[]" value="${(name || '').replace(/"/g, '&quot;')}" placeholder="Author name" required>
    <button type="button" class="author-btn remove"><i class="fas fa-minus"></i></button>
  `;
  authorsList.appendChild(row);
  row.querySelector('.author-btn.remove').addEventListener('click', () => {
    if (authorsList.children.length > 1) row.remove();
  });
}

document.getElementById('edit-add-author-btn').addEventListener('click', () => {
  renderAuthorRow('');
});

function closeModal() {
  document.getElementById('updateModalOverlay').classList.remove('show');
}

function loadDepartmentsForUpdate(selectedDeptId = null) {
  const campusId = document.getElementById('edit_campus_id').value;
  const deptSelect = document.getElementById('edit_department_id');

  if (!campusId) {
    deptSelect.innerHTML = '<option value="">--Select Department--</option>';
    return;
  }

  deptSelect.innerHTML = '<option value="">Loading...</option>';

  fetch(`fetch_departments.php?campus_id=${campusId}`)
    .then(res => res.json())
    .then(data => {
      deptSelect.innerHTML = '<option value="">--Select Department--</option>';
      data.forEach(dept => {
        const option = document.createElement('option');
        option.value = dept.department_id;
        option.textContent = dept.department_name;
        if (selectedDeptId && dept.department_id == selectedDeptId) {
          option.selected = true;
        }
        deptSelect.appendChild(option);
      });
    })
    .catch(err => {
      console.error('Error loading departments:', err);
      deptSelect.innerHTML = '<option value="">--Select Department--</option>';
    });
}

document.getElementById('edit_campus_id').addEventListener('change', function() {
  loadDepartmentsForUpdate();
});

function openViewModal(tracking_id, title, authors, applicant, classification, status, campus, remarks, endorsement, appform, appfee, issuedcert, projectfile, highlightedpdf) {
  document.getElementById('view_tracking_id').textContent = tracking_id || '';
  document.getElementById('view_title').textContent = title || '';
  document.getElementById('view_authors').textContent = authors || '';
  document.getElementById('view_applicant').textContent = applicant || '';
  document.getElementById('view_classification').textContent = classification || '';
  document.getElementById('view_status').textContent = status || '';
  document.getElementById('view_campus').textContent = campus || '';
  document.getElementById('view_remarks').textContent = remarks || '';

  document.getElementById('view_endorsement').innerHTML = getFileLink(endorsement);
  document.getElementById('view_appform').innerHTML = getFileLink(appform);
  document.getElementById('view_appfee').innerHTML = getFileLink(appfee);
  document.getElementById('view_issuedcert').innerHTML = getFileLink(issuedcert);
  document.getElementById('view_projectfile').innerHTML = getFileLink(projectfile, highlightedpdf);

  const viewModal = document.getElementById('viewModal');
  if (viewModal) viewModal.style.display = 'flex';
}

function closeViewModal() {
  const viewModal = document.getElementById('viewModal');
  if (viewModal) viewModal.style.display = 'none';
}

function getFileLink(filename, highlightedFilename = null) {
  // If highlighted PDF exists, use that instead
  const displayFile = (highlightedFilename && highlightedFilename !== 'X' && highlightedFilename !== '0') 
    ? highlightedFilename 
    : filename;
  
  const isHighlighted = (displayFile === highlightedFilename);
  
  if (displayFile && displayFile !== 'X' && displayFile !== '0') {
    const icon = isHighlighted ? '<i class="fas fa-highlighter" style="color:#ffc107;"></i>' : '<i class="fas fa-file-pdf"></i>';
    const label = isHighlighted ? ' (with highlights)' : '';
    return `<a href="uploads/${displayFile}" target="_blank" style="color:#000;text-decoration:underline;">${icon} ${displayFile}${label}</a>`;
  } else {
    return `<span style='color:#ccc;'>No file uploaded</span>`;
  }
}

// copy tracking id
function copyTrackingId(element, trackingId) {
  if (!navigator.clipboard) return;
  navigator.clipboard.writeText(trackingId).then(() => {
    let copiedText = document.createElement('span');
    copiedText.textContent = " Copied!";
    copiedText.style.color = "#16a34a";
    copiedText.style.fontSize = "12px";
    copiedText.style.marginLeft = "5px";
    copiedText.style.fontWeight = "500";
    element.parentNode.appendChild(copiedText);
    setTimeout(() => copiedText.remove(), 1500);
  }).catch(()=>{ /* ignore */ });
}

// Safe attach: only if searchInput exists
const searchInput = document.getElementById("searchInput");
if (searchInput) {
  searchInput.addEventListener("keyup", function() {
    let filter = this.value.toLowerCase();
    let rows = document.querySelectorAll("table tbody tr");
    rows.forEach(row => {
      let text = row.textContent.toLowerCase();
      row.style.display = text.includes(filter) ? "" : "none";
    });
  });
}

// Form submit file size guard
const updateForm = document.getElementById("updateForm");
if (updateForm) {
  updateForm.addEventListener("submit", function (e) {

    // --- Validation: Abstract required kapag walang Project File ---
    const abstractVal = document.getElementById('edit_abstract').value.trim();
    const newProjectFileInput = this.querySelector('input[name="project_file"]');
    const hasNewProjectFile = newProjectFileInput && newProjectFileInput.files.length > 0;
    const hasExistingProjectFile = currentProjectFileGlobal
      && currentProjectFileGlobal !== '0'
      && currentProjectFileGlobal !== 'X';

    if (!hasNewProjectFile && !hasExistingProjectFile && abstractVal === '') {
      alert('Abstract is required without a PDF Project File. Please provide an abstract or upload the file.');
      e.preventDefault();
      return;
    }

    const maxSize = 100 * 1024 * 1024;
    let totalSize = 0;
    const fileInputs = this.querySelectorAll('input[type="file"]');
    fileInputs.forEach(input => {
      if (input.files.length > 0) totalSize += input.files[0].size;
    });
    if (totalSize > maxSize) {
      alert("Total file size exceeds 100MB. Please upload smaller files.");
      e.preventDefault();
      return;
    }

    const submitBtn = this.querySelector('.edit-modal-btn.save');
    if (submitBtn) {
      submitBtn.disabled = true;
      submitBtn.textContent = 'Updating...';
      submitBtn.style.opacity = '0.6';
      submitBtn.style.cursor = 'not-allowed';
    }

    const overlay = document.getElementById('updateLoadingOverlay');
    if (overlay) overlay.style.display = 'flex';
  });
}

// Chatbot UI
const chatToggle = document.getElementById('chatToggle');
const chatBox = document.getElementById('chatBox');
const closeChat = document.getElementById('closeChat');
const chatMessages = document.getElementById('chatMessages');
const chatInput = document.getElementById('chatInput');
const sendChat = document.getElementById('sendChat');

chatToggle.addEventListener('click', () => chatBox.style.display = 'flex');
closeChat.addEventListener('click', () => chatBox.style.display = 'none');

function addBubble(message, type) {
    if(type === 'system') {
        const typingBubble = document.createElement('div');
        typingBubble.className = 'bubble systemBubble typing';
        const avatar = document.createElement('img');
        avatar.src = 'assets/ITSO.png';
        avatar.alt = 'bot';
        const dots = document.createElement('div');
        dots.className = 'typing-dots';
        dots.innerHTML = '<div class="typing-dot"></div><div class="typing-dot"></div><div class="typing-dot"></div>';
        typingBubble.appendChild(avatar);
        typingBubble.appendChild(dots);
        chatMessages.appendChild(typingBubble);
        chatMessages.scrollTop = chatMessages.scrollHeight;
        setTimeout(() => {
            typingBubble.remove();
            const bubbleContainer = document.createElement('div');
            bubbleContainer.className = 'bubble systemBubble';
            const text = document.createElement('div');
            text.innerText = message;
            text.style.padding = '8px 12px';
            text.style.borderRadius = '15px';
            text.style.maxWidth = '70%';
            text.style.wordWrap = 'break-word';
            text.style.backgroundColor = '#d4edda';
            text.style.color = '#155724';
            bubbleContainer.appendChild(avatar);
            bubbleContainer.appendChild(text);
            chatMessages.appendChild(bubbleContainer);
            chatMessages.scrollTop = chatMessages.scrollHeight;
        }, 1000);
    } else {
        const bubbleContainer = document.createElement('div');
        bubbleContainer.className = 'bubble userBubble';
        const avatar = document.createElement('img');
        avatar.src = 'assets/imgs/user.png';
        avatar.alt = 'user';
        const text = document.createElement('div');
        text.innerText = message;
        text.style.padding = '8px 12px';
        text.style.borderRadius = '15px';
        text.style.maxWidth = '70%';
        text.style.wordWrap = 'break-word';
        text.style.backgroundColor = '#d1e7ff';
        text.style.color = '#000';
        bubbleContainer.appendChild(text);
        bubbleContainer.appendChild(avatar);
        chatMessages.appendChild(bubbleContainer);
        chatMessages.scrollTop = chatMessages.scrollHeight;
    }
}

function sendMessage() {
    const input = chatInput.value.trim();
    if(!input) { addBubble("Please enter an Tracking ID", "error"); return; }
    addBubble("You: " + input, "user");
    chatInput.value = '';
    fetch('itsobot.php?tracking_id=' + encodeURIComponent(input))
        .then(res => res.json())
        .then(data => {
            if(data.success) addBubble(data.message, "system");
            else addBubble(data.message, "error");
        })
        .catch(err => addBubble("Error: Unable to fetch data.", "error"));
}

function sendFAQ(type) {
    let message = "";
    switch(type) {
        case 'how_to_register': message = "To apply for an Intellectual Property, gather your documents: •Application-Form •Project-File •Endorsement-Letter, and submit it to Create Application."; break;
        case 'track_status': message = "To track your status, enter your Tracking ID in the chat input below and press Send."; chatBox.style.display = "flex"; chatInput.focus(); chatInput.placeholder = "Enter your IP ID here..."; chatInput.value = ""; break;
    }
    addBubble(message, "system");
}

sendChat.addEventListener('click', sendMessage);
chatInput.addEventListener('keypress', function(e) { if (e.key === 'Enter') sendMessage(); });

function showWelcome() {
    addBubble("Welcome to LSPU-ITSO. We are here to help you.", "system");
    setTimeout(() => { addBubble("Please enter your Tracking ID below to track your application:", "system"); chatInput.focus(); }, 1000);
}
chatToggle.addEventListener('click', () => { chatBox.style.display = 'flex'; showWelcome(); });

// ------------- Close modals on outside click -------------
window.addEventListener('click', function(event) {
  const updateModalOverlay = document.getElementById('updateModalOverlay');
  const viewModal = document.getElementById('viewModal');
  const deleteModal = document.getElementById('deleteModal');
  if (updateModalOverlay && event.target === updateModalOverlay) closeModal();
  if (viewModal && event.target === viewModal) closeViewModal();
  if (deleteModal && event.target === deleteModal) closeDeleteModal();
});

document.addEventListener('DOMContentLoaded', () => {
  const icon = document.getElementById('filterIcon');
  const menu = document.getElementById('filterMenu');
  const options = document.querySelectorAll('.filter-option');
  icon.addEventListener('click', (e) => { e.stopPropagation(); menu.style.display = (menu.style.display === 'block') ? 'none' : 'block'; });
  document.addEventListener('click', (e) => { if (!menu.contains(e.target) && e.target !== icon) menu.style.display = 'none'; });
  options.forEach(opt => {
    opt.addEventListener('click', () => {
      const value = opt.getAttribute('data-value');
      const url = new URL(window.location.href);
      if (value) url.searchParams.set('status', value); else url.searchParams.delete('status');
      window.location.href = url.toString();
    });
  });
  const current = new URLSearchParams(window.location.search).get('status');
  options.forEach(opt => { if (opt.getAttribute('data-value') === current) opt.classList.add('active'); });
});

function updateStatuses() {
  fetch('user_includes/fetch_status.php').then(res => res.json()).then(rows => {
    if (rows.error) return;
    rows.forEach(row => {
      const tr = document.querySelector(`tr[data-ipid='${row.ip_id}']`);
      if (tr) {
        const badge = tr.querySelector('.status-badge');
        if (badge) {
          badge.textContent = row.status;
          badge.classList.remove('status-revision','status-pending','status-ongoing','status-completed');
          switch(row.status.toLowerCase()) {
            case 'for revision': badge.classList.add('status-revision'); break;
            case 'pending': badge.classList.add('status-pending'); break;
            case 'ongoing': badge.classList.add('status-ongoing'); break;
            case 'completed': badge.classList.add('status-completed'); break;
          }
        }
        const remarksTd = tr.querySelector('td:nth-child(9)');
        if (remarksTd) {
          if (row.remarks && row.remarks.trim() !== '') {
            remarksTd.innerHTML = `<i class="fas fa-exclamation-triangle" style="font-size: 14px; color: #eab308; vertical-align: middle; margin-right: 5px;"></i>${row.remarks}`;
          } else {
            remarksTd.innerHTML = `<span style="color: #9ca3af; font-style: italic;">No remarks</span>`;
          }
        }
      }
    });
  }).catch(err => console.error('Error fetching status:', err));
}
updateStatuses();
setInterval(updateStatuses, 15000);

async function loadNotifications() {
  try {
    const res = await fetch('user_includes/notifications.php?ajax=1');
    const data = await res.json();
    const unreadCount = data.filter(n => n.is_read === 0).length;
    if (unreadCount > 0) { notifCount.textContent = unreadCount; notifCount.style.display = 'inline'; } else { notifCount.style.display = 'none'; }
    notifList.innerHTML = data.map(n => `<li style="padding:6px; border-bottom:1px solid #ccc;"><strong>${n.title}</strong><br><span style="font-size:12px;">${n.message}</span><br><small>${n.time}</small></li>`).join('');
  } catch (err) { console.error('Notification load failed:', err); }
}

// ----------- BAGONG DELETE LOGIC (Direct URL, walang JSON Error) -----------
let pendingDeleteId = null;

function moveToTrash(ipId, title) {
  pendingDeleteId = ipId;
  document.getElementById('deleteAppName').textContent = `"${title}"`;
  document.getElementById('deleteModal').style.display = 'flex';
}

function closeDeleteModal() {
  document.getElementById('deleteModal').style.display = 'none';
  pendingDeleteId = null;
}

document.getElementById('confirmDeleteBtn').addEventListener('click', function() {
  if (pendingDeleteId !== null) {
    let idToDelete = pendingDeleteId; 
    closeDeleteModal();
    // Diretsong redirect sa PHP. Walang fetch, walang JSON.
    window.location.href = 'index.php?page=coord_content&action=do_delete&id=' + idToDelete;
  }
});
</script>

</html>