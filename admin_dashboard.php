<?php
session_start();

include 'db_connect.php';

$allowed_roles = ['Chairperson','Director'];
include 'includes/auth.php';
include 'functions.php';


header("Cache-Control: no-store, no-cache, must-revalidate, max-age=0");
header("Pragma: no-cache");
header("Expires: 0");


if (!isset($_SESSION['username']) || !in_array($_SESSION['role'], ['Chairperson', 'Director'])) {
    echo "<script>
        alert('Unauthorized access!');
        window.location.href = 'login.php';
    </script>";
    exit();
}

// --- Page filters ---
$page = isset($_GET['page']) ? $_GET['page'] : 'dashboard_content';
$search = isset($_GET['search']) ? $_GET['search'] : '';
$statusFilter = isset($_GET['status']) ? $_GET['status'] : '';

logAccess($conn, $page);

// --- Authors ---
$authors = [];
$result_authors = $conn->query("SELECT authors FROM intellectual_properties");
if ($result_authors && $result_authors->num_rows > 0) {
    while ($r = $result_authors->fetch_assoc()) {
        $authors[] = $r['authors'];
    }
}

// --- Generate file view/download links ---
function generateFileLink($filename) {
    if ($filename && file_exists("uploads/" . $filename)) {
        $filePath = "uploads/" . rawurlencode($filename);
        return "
            <a href='$filePath' target='_blank' title='View File' style='color: #000000ff; text-decoration: none; transition: transform 0.2s;'>
                <i class='fas fa-eye' style='font-size: 25px;'></i>
            </a>
            <a href='$filePath' download title='Download File' style='color: #000000ff; text-decoration: none; transition: transform 0.2s; margin-left:8px;'>
                <i class='fas fa-download' style='font-size: 25px;'></i>
            </a>
        ";
    } else {
        return "<span style='color: gray;'>No file</span>";
    }
}

// --- Main query ---
$sql = "SELECT ip.*, c.campus_name, d.department_name 
        FROM intellectual_properties ip
        LEFT JOIN campuses c ON ip.campus_id = c.campus_id
        LEFT JOIN departments d ON ip.department_id = d.department_id";

if (!empty($statusFilter)) {
    $safeStatus = $conn->real_escape_string($statusFilter);
    $sql .= " WHERE ip.status = '$safeStatus'";
}
$result = $conn->query($sql);

// --- Campus scoping para sa notifications (Chairperson lang, Director makikita lahat) ---
$currentCampusId = $_SESSION['campus_id'] ?? null;
$notifCampusFilterSql = "";
if ($_SESSION['role'] === 'Chairperson' && !empty($currentCampusId)) {
    $notifCampusFilterSql = " AND campus_id = " . (int)$currentCampusId;
}

// --- Upcoming expirations (0–180 days) ---
$upcoming_query = $conn->query("
    SELECT tracking_id, title, authors, classification, expiration_date,
           DATEDIFF(expiration_date, CURDATE()) AS days_left
    FROM intellectual_properties
    WHERE expiration_date IS NOT NULL
      AND DATEDIFF(expiration_date, CURDATE()) BETWEEN 0 AND 180
      $notifCampusFilterSql
    ORDER BY expiration_date ASC
");
$upcoming_notifications = [];
if ($upcoming_query && $upcoming_query->num_rows > 0) {
    while ($row = $upcoming_query->fetch_assoc()) {
        $upcoming_notifications[] = $row;
    }
}

// --- Expired applications (< 0 days) ---
$expired_query = $conn->query("
    SELECT tracking_id, title, authors, classification, expiration_date,
           DATEDIFF(expiration_date, CURDATE()) AS days_left
    FROM intellectual_properties
    WHERE expiration_date IS NOT NULL
      AND DATEDIFF(expiration_date, CURDATE()) < 0
      $notifCampusFilterSql
    ORDER BY expiration_date DESC
");
$expired_notifications = [];
if ($expired_query && $expired_query->num_rows > 0) {
    while ($row = $expired_query->fetch_assoc()) {
        $expired_notifications[] = $row;
    }
}

// --- Total notifications ---
$notif_count = count($upcoming_notifications) + count($expired_notifications);

// --- Success Message ---
if (isset($_SESSION['success_message'])) {
    echo "<script>
        document.addEventListener('DOMContentLoaded', function() {
            Swal.fire({
                title: 'Success!',
                text: '" . $_SESSION['success_message'] . "',
                icon: 'success',
                confirmButtonColor: '#3085d6',
                confirmButtonText: 'OK'
            });
        });
    </script>";
    unset($_SESSION['success_message']);
}

?>

<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>Admin Dashboard</title>
  <link rel="stylesheet" href="assets/css/style.css">
  <link rel="stylesheet" href="assets/libs/driver/driver.css">
  <link rel="stylesheet" href="assets/css/tour.css">
  <link rel="stylesheet" href="assets/libs/font-awesome/all.min.css">
  <link rel="icon" type="image/png" href="assets/ITSO.png">
  
  <!-- Apply sidebar state BEFORE page renders to prevent flash -->
  <script>
    (function() {
      // Use user-specific localStorage key to prevent cross-account issues
      const userId = '<?php echo $_SESSION['user_id'] ?? 'guest'; ?>';
      const storageKey = 'sidebarCollapsed_' + userId;
      
      if (localStorage.getItem(storageKey) === 'true') {
        document.documentElement.classList.add('sidebar-collapsed');
      }
    })();
  </script>
  
  <style>
    /* Apply collapsed state immediately */
    .sidebar-collapsed .navigation {
      width: 80px;
    }
    .sidebar-collapsed .main {
      width: calc(100% - 80px);
      left: 80px;
    }
    .sidebar-collapsed .navigation ul li a .title {
      display: none;
    }
    .sidebar-collapsed .user-info span {
      display: none;
    }
    .sidebar-collapsed .navigation ul li.logo a span {
      display: none;
    }
    .sidebar-collapsed .navigation .logo img {
      max-width: 30px;
      max-height: 30px;
    }
    .sidebar-collapsed .navigation .logo a {
      display: flex;
      justify-content: center;
    }
  </style>
  
  <script src="assets/js/prevent-drag-hang.js"></script>
</head>
<body>


  <div class="navigation" id="sidebar">
    <ul>
      <li class="logo">
        <img src="assets/imgs/itsolog.png" alt="logos">
      </li>

<li data-tour="nav-dashboard" class="<?php echo ($page == 'dashboard_content') ? 'active' : ''; ?>">
  <a href="admin_dashboard.php?page=dashboard_content">
    <span class="icon"><i class="fas fa-home"></i></span>
    <span class="title">Dashboard</span>
  </a>
</li>

<?php if (in_array($_SESSION['role'], ['Chairperson', 'Director'])) : ?>
  <li data-tour="nav-review" class="<?php echo ($page == 'all_applications') ? 'active' : ''; ?>">
    <a href="admin_dashboard.php?page=all_applications">
      <span class="icon"><i class="fa-solid fa-magnifying-glass"></i></span> 
      <span class="title">Review Application</span>
    </a>
  </li>


  <li data-tour="nav-edit" class="<?php echo ($page == 'edit_applications') ? 'active' : ''; ?>">
    <a href="admin_dashboard.php?page=edit_applications">
      <span class="icon"><i class="fas fa-pencil-alt"></i></span>
      <span class="title">Edit Applications</span>
    </a>
  </li>

  <li data-tour="nav-create" class="<?php echo ($page == 'create_application') ? 'active' : ''; ?>">
    <a href="admin_dashboard.php?page=create_application">
      <span class="icon"><i class="fas fa-edit"></i></span>
      <span class="title">Create Application</span>
    </a>
  </li>

  <li data-tour="nav-form" class="<?php echo ($page == 'app_form') ? 'active' : ''; ?>">
    <a href="admin_dashboard.php?page=app_form">
      <span class="icon"><i class="fas fa-th"></i></span>
      <span class="title">Application Forms</span>
    </a>
  </li>
<?php endif; ?>

<li data-tour="nav-reports" class="<?php echo ($page == 'reports') ? 'active' : ''; ?>">
  <a href="admin_dashboard.php?page=reports">
    <span class="icon"><i class="fas fa-file-alt"></i></span>
    <span class="title">Reports</span>
  </a>
</li>

<li data-tour="nav-accounts" class="<?php echo ($page == 'acc_manager') ? 'active' : ''; ?>">
  <a href="admin_dashboard.php?page=acc_manager">
    <span class="icon"><i class="fas fa-users-cog"></i></span>
    <span class="title">Manage Accounts</span>
    <?php
      $pendingSql = "SELECT COUNT(*) AS total FROM users WHERE status = 'Pending'";
      if ($_SESSION['role'] === 'Chairperson' && !empty($currentCampusId)) {
          $pendingSql .= " AND campus_id = " . (int)$currentCampusId;
      }
      $result = $conn->query($pendingSql);
      $count = 0;
      if ($result && $row = $result->fetch_assoc()) {
          $count = $row['total'];
      }
      if ($count > 0) {
          echo "<span class='badge'>$count</span>";
      }
    ?>
  </a>
</li>

<?php if (in_array($_SESSION['role'], ['Chairperson', 'Director'])) : ?>
<li data-tour="nav-trash" class="<?php echo ($page == 'chair_trash') ? 'active' : ''; ?>">
  <a href="admin_dashboard.php?page=chair_trash">
    <span class="icon"><i class="fas fa-trash-alt"></i></span>
    <span class="title">Trash Bin</span>
  </a>
</li>
<?php endif; ?>

<li class="<?php echo ($page == 'Sign Out') ? 'active' : ''; ?>">
  <a href="logout.php">
    <span class="icon"><i class="fas fa-sign-out-alt"></i></span>
    <span class="title">Sign Out</span>
  </a>
</li>
<hr>
<li data-tour="nav-tour">
  <a href="#" id="startTourBtn">
    <span class="icon"><i class="fas fa-question-circle"></i></span>
    <span class="title">Take a Tour</span>
  </a>
</li>
</ul>
<div class="user-info">
    <i class="fas fa-user-circle"></i>
    <span>
      <?php 
        echo htmlspecialchars($_SESSION['username']); 
      ?>
      (<strong><?php echo htmlspecialchars($_SESSION['role']); ?></strong>)
    </span>
  </div>

    <div class="sidebar-footer-legal">
      <p>&copy; <?php echo date('Y'); ?> LSPU - ITSO. All rights reserved.</p>
      <p>
          <a href="#" onclick="openLegalModal('privacy-policy.php'); return false;">Privacy Policy</a> | 
          <a href="#" onclick="openLegalModal('terms-and-conditions.php'); return false;">Terms and Conditions</a> | 
          <a href="#" onclick="openLegalModal('cookie-policy.php'); return false;">Cookie Policy</a> | 
          <a href="#" onclick="openLegalModal('refund-policy.php'); return false;">Refund Policy</a>
      </p>
    </div>
</div>

  <div class="main" id="main">
        <div class="topbar">
          <div class="left-section">
      <div class="toggle" id="toggleBtn">☰</div>
      <div class="welcome-text">
      Welcome, 
      <?php echo htmlspecialchars($_SESSION['username']); ?> 
      (<?php echo htmlspecialchars($_SESSION['role']); ?>)
    </div>
    </div>
    </div>
    
    
    <div id="content">
<?php
if ($page == "dashboard_content") {
    include 'admin_includes\dashboard_content.php';
} elseif ($page == "create_application" && in_array($_SESSION['role'], ['Chairperson', 'Director'])) {
    include 'admin_includes\create_application1.php';
} elseif ($page == "all_applications" && in_array($_SESSION['role'], ['Chairperson', 'Director'])) {
    include 'admin_includes\all_applications.php';
} elseif ($page == "edit_applications" && in_array($_SESSION['role'], ['Chairperson', 'Director'])) {
    include 'admin_includes\edit_applications.php';
} elseif ($page == "app_form" && in_array($_SESSION['role'], ['Chairperson', 'Director'])) {
    include 'includes\app_form.html';
} elseif ($page == "acc_manager") {
    include 'admin_includes\manage_account.php';
} elseif ($page == "reports") {
    include 'admin_includes\reports.php';
} elseif ($page == "chair_trash" && in_array($_SESSION['role'], ['Chairperson', 'Director'])) {
    include 'admin_includes\chair_trash.php';
} else {
    echo "<p>Page not found or access denied.</p>";
}
?>
    </div>
  </div>

<script src="assets/libs/chart.js/chart.umd.min.js"></script>
<script>
  const toggle = document.getElementById("toggleBtn");
  const sidebar = document.getElementById("sidebar");
  const main = document.getElementById("main");
  const userInfo = document.querySelector(".user-info");
  
  // Use user-specific localStorage key
  const userId = '<?php echo $_SESSION['user_id'] ?? 'guest'; ?>';
  const storageKey = 'sidebarCollapsed_' + userId;

  // Apply proper active classes if already collapsed
  if (document.documentElement.classList.contains('sidebar-collapsed')) {
    sidebar.classList.add("active");
    main.classList.add("active");
    toggle.classList.add("active");
    userInfo.classList.add("collapsed");
  }

  if (toggle && sidebar && main) {
    toggle.addEventListener("click", () => {
      sidebar.classList.toggle("active");
      main.classList.toggle("active");
      toggle.classList.toggle("active");
      userInfo.classList.toggle("collapsed");
      
      // Save state to USER-SPECIFIC localStorage key
      const isCollapsed = sidebar.classList.contains("active");
      localStorage.setItem(storageKey, isCollapsed);
      
      if (isCollapsed) {
        document.documentElement.classList.add('sidebar-collapsed');
      } else {
        document.documentElement.classList.remove('sidebar-collapsed');
      }
    });
  }

  function updateBadge() {
    fetch('get_pending_count.php')
      .then(response => response.text())
      .then(count => {
        const badge = document.querySelector('.badge');
        const manageLink = document.querySelector('a[href="manage_account.php"]');
        if (count > 0) {
          if (badge) {
            badge.textContent = count;
          } else {
            const newBadge = document.createElement('span');
            newBadge.className = 'badge';
            newBadge.textContent = count;
            manageLink.appendChild(newBadge);
          }
        } else {
          if (badge) badge.remove();
        }
      });
  }

const legalTitles = {
  'privacy-policy.php': 'Privacy Policy',
  'terms-and-conditions.php': 'Terms and Conditions',
  'cookie-policy.php': 'Cookie Policy',
  'refund-policy.php': 'Refund Policy'
};

async function openLegalModal(url) {
  const modal = document.getElementById('legalModal');
  const body = document.getElementById('legalModalBody');
  const title = document.getElementById('legalModalTitle');

  title.textContent = legalTitles[url] || 'Legal';
  body.innerHTML = '<p>Loading...</p>';
  modal.style.display = 'flex';

  try {
    const res = await fetch(url);
    const html = await res.text();
    const parser = new DOMParser();
    const doc = parser.parseFromString(html, 'text/html');
    body.innerHTML = doc.body.innerHTML;
  } catch (err) {
    body.innerHTML = '<p>Failed to load content.</p>';
  }
}
function closeLegalModal() {
  document.getElementById('legalModal').style.display = 'none';
}

document.addEventListener('DOMContentLoaded', () => {
  document.getElementById('legalModal')?.addEventListener('click', (e) => {
    if (e.target.id === 'legalModal') closeLegalModal();
  });
});

  setInterval(updateBadge, 1000);
</script>

<script src="assets/libs/driver/driver.js.iife.js"></script>
<script src="assets/js/admin-tour.js?v=<?= filemtime('assets/js/admin-tour.js') ?>"></script>
<script>
  initAdminTour(
    '<?= htmlspecialchars($_SESSION['user_id'] ?? 'guest', ENT_QUOTES) ?>',
    '<?= htmlspecialchars($_SESSION['role'], ENT_QUOTES) ?>',
    <?= ($page === 'dashboard_content') ? 'true' : 'false' ?>
  );
</script>

<?php include 'includes/cookie-consent.php'; ?>

<div id="legalModal" class="legal-modal-overlay" style="display:none;">
  <div class="legal-modal-content">
    <div class="legal-modal-header">
      <h3 id="legalModalTitle">Loading…</h3>
      <button class="close-btn" onclick="closeLegalModal()">&times;</button>
    </div>
    <div id="legalModalBody"><p>Loading...</p></div>
  </div>
</div>

</body>
</html>