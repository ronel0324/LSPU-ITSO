<?php
session_start();
ob_start(); // Start output buffering to prevent header errors

include 'start_ml.php'; // Start ML API if not running
include 'db_connect.php';
include 'functions.php';

$allowed_roles = ['Coordinator'];
include 'includes/auth.php';

$page = isset($_GET['page']) ? $_GET['page'] : 'coord_dashboard';

if (!isset($_SESSION['department_id'])) {
    echo "<script>
        alert('Unauthorized access!');
        window.location.href = 'login.php';
    </script>";
    exit();
}

logAccess($conn, $page);

$department_id = $_SESSION['department_id'];

// Check if user has access to this department
$sql = "SELECT ip_id FROM intellectual_properties WHERE department_id = ? LIMIT 1";
$stmt = $conn->prepare($sql);
$stmt->bind_param("s", $department_id);
$stmt->execute();
$result = $stmt->get_result();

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
    <title>Coordinator Dashboard</title>
    <link rel="stylesheet" href="assets/libs/driver/driver.css">
    <script src="assets/libs/driver/driver.js.iife.js"></script>
    <link rel="stylesheet" href="assets/css/style.css"> 
    <link rel="stylesheet" href="assets/css/coord_style.css">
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

    <script src="assets/libs/chart.js/chart.umd.min.js"></script>
    <script src="assets/js/prevent-drag-hang.js"></script>
</head>
<body>

    <div class="navigation" id="sidebar">
            <ul>
                <li class="logo">
                    <img src="assets/imgs/itsolog.png" alt="logos">
                </li>

                <li data-tour="nav-dashboard" class="<?php echo ($page == 'coord_dashboard') ? 'active' : ''; ?>">
                    <a href="index.php?page=coord_dashboard">
                        <span class="icon">
                            <i class="fas fa-home"></i>
                        </span>
                        <span class="title">Dashboard</span>
                    </a>
                </li>
                

                <li data-tour="nav-content" class="<?php echo ($page == 'coord_content') ? 'active' : ''; ?>">
                    <a href="index.php?page=coord_content">
                        <span class="icon">
                            <i class="fas fa-folder-open"></i>
                        </span>
                        <span class="title">Intellectual Properties</span>
                    </a>
                </li>

                <li data-tour="nav-create" class="<?php echo ($page == 'create_application') ? 'active' : ''; ?>">
                    <a href="index.php?page=create_application">
                        <span class="icon">
                            <i class="fas fa-edit"></i>
                        </span>
                        <span class="title">Create Application</span>
                    </a>
                </li>

                <li data-tour="nav-form" class="<?php echo ($page == 'app_form') ? 'active' : ''; ?>">
                    <a href="index.php?page=app_form">
                        <span class="icon">
                            <i class="fas fa-th"></i>
                        </span>
                        <span class="title">Application Form</span>
                    </a>
                </li>

                <li data-tour="nav-trash" class="<?php echo ($page == 'coord_trash') ? 'active' : ''; ?>">
                    <a href="index.php?page=coord_trash">
                        <span class="icon" style="color: #f7f5f2;">
                            <i class="fas fa-trash-alt"></i>
                        </span>
                        <span class="title">Trash Bin</span>
                    </a>
                </li>
            
                <li>
                    <a href="logout.php">
                        <span class="icon">
                            <i class="fas fa-sign-out-alt"></i>
                        </span>
                        <span class="title">Sign Out</span>
                    </a>
                </li>
<hr>
                <li data-tour="nav-tour">
    <a href="#" id="startTourBtn">
        <span class="icon">
            <i class="fas fa-question-circle"></i>
        </span>
        <span class="title">Take a Tour</span>
    </a>
</li>
                  </ul>
                <br>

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

    <div class="main" id="mainContent" style="flex: 1; overflow: auto; padding: 20px; margin-top: -15px;">
<div class="topbar">
    <div class="toggle" id="toggleSidebarBtn">
        <i class="fas fa-bars"></i>
    </div>
</div>
        <div id="content">
            <?php
            if ($page == "coord_dashboard") {
                include 'user_includes\coord_dashboard.php';
            } elseif ($page == "coord_content") {
                include 'user_includes\coord_content.php';
            } elseif ($page == "coord_trash") {
                include 'user_includes\coord_trash.php';
            } elseif ($page == "create_application") {
                include 'user_includes\create_application.php';
            } elseif ($page == "app_form") {
                include 'includes\app_form.html';
            } else {
                echo "<p>Page not found.</p>";
            }
            ?>
        </div>
    </div>

<script>
document.addEventListener("DOMContentLoaded", () => {
  const toggleBtn = document.querySelector(".toggle");
  const navigation = document.querySelector(".navigation");
  const mainContent = document.querySelector(".main");
  const userInfo = document.querySelector(".user-info");
  
  // Use user-specific localStorage key
  const userId = '<?php echo $_SESSION['user_id'] ?? 'guest'; ?>';
  const storageKey = 'sidebarCollapsed_' + userId;

  // Apply proper active classes if already collapsed
  if (document.documentElement.classList.contains('sidebar-collapsed')) {
    navigation.classList.add("active");
    mainContent.classList.add("active");
    userInfo.classList.add("collapsed");
  }

  if (toggleBtn) {
    toggleBtn.addEventListener("click", () => {
      navigation.classList.toggle("active");
      mainContent.classList.toggle("active");
      userInfo.classList.toggle("collapsed");
      
      // Save state to USER-SPECIFIC localStorage key
      const isCollapsed = navigation.classList.contains("active");
      localStorage.setItem(storageKey, isCollapsed);
      
      if (isCollapsed) {
        document.documentElement.classList.add('sidebar-collapsed');
      } else {
        document.documentElement.classList.remove('sidebar-collapsed');
      }
    });
  }

  /*notification bell coord_content */
  
  const notifBell = document.getElementById('notifBell');
  const notifDropdown = document.getElementById('notifDropdown');
  const notifCount = document.getElementById('notifCount');
  const notifList = document.getElementById('notifList');

  async function loadNotifications() {
    // Skip if notification elements don't exist on this page
    if (!notifCount || !notifList) {
      return;
    }
    
    try {
      const res = await fetch('user_includes/notifications.php?ajax=1');
      const data = await res.json();
      const unreadCount = data.filter(n => n.is_read === 0).length;

      if (unreadCount > 0) {
        notifCount.textContent = unreadCount;
        notifCount.style.display = 'inline';
      } else {
        notifCount.style.display = 'none';
      }

      notifList.innerHTML = data.map(n => `
        <li style="padding:6px; border-bottom:1px solid #ccc;">
          <strong>${n.title}</strong><br>
          <span style="font-size:12px;">${n.message}</span><br>
          <small>${n.time}</small>
        </li>
      `).join('');
    } catch (err) {
      console.error('Notification load failed:', err);
    }
  }

  notifBell?.addEventListener('click', async () => {
    // Skip if notification elements don't exist
    if (!notifDropdown || !notifCount || !notifList) {
      return;
    }
    
    if (!notifDropdown.classList.contains('open')) {
      try {
        const res = await fetch('user_includes/notifications.php?mark_read=1');
        const data = await res.json();
        const unreadCount = data.filter(n => n.is_read === 0).length;

        if (unreadCount > 0) {
          notifCount.textContent = unreadCount;
          notifCount.style.display = 'inline';
        } else {
          notifCount.style.display = 'none';
        }

        notifList.innerHTML = data.map(n => `
          <li style="padding:6px; border-bottom:1px solid #ccc;">
            <strong>${n.title}</strong><br>
            <span style="font-size:12px;">${n.message}</span><br>
            <small>${n.time}</small>
          </li>
        `).join('');
      } catch (err) {
        console.error('Error marking notifications as read:', err);
      }
    }
    notifDropdown.classList.toggle('open');
  });

  function updateStatuses() {
    loadNotifications();
  }

  // Only start notification polling if elements exist
  if (notifBell && notifDropdown) {
    setInterval(updateStatuses, 15000);
    loadNotifications();
  }
});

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


</script>
<!-- BAGO: idagdag mo ito pagkatapos ng </script> sa taas -->
<script src="assets/js/coord-tour.js"></script>
<script>
  document.addEventListener('DOMContentLoaded', () => {
    initCoordTour(
      '<?php echo $_SESSION['user_id'] ?? 'guest'; ?>',
      <?php echo ($page == 'coord_dashboard') ? 'true' : 'false'; ?>
    );
  });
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
<?php ob_end_flush();  ?>
