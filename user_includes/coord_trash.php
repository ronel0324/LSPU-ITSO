<?php
// Scope filter para sa Coordinator: dept+campus match O ikaw ang gumawa
if (!function_exists('coordScope')) {
    function coordScope(string $role, $department_id, $campus_id, $user_id): array {
        if ($role !== 'Coordinator') return ['', '', []];

        $parts = [];
        $types = '';
        $params = [];

        if (!empty($department_id)) {
            $parts[] = "ip.department_id = ?";
            $types .= 'i';
            $params[] = (int)$department_id;
        }
        if (!empty($campus_id)) {
            $parts[] = "ip.campus_id = ?";
            $types .= 'i';
            $params[] = (int)$campus_id;
        }

        $sql = "ip.created_by_user_id = ?";
        if ($parts) {
            $sql = "((" . implode(' AND ', $parts) . ") OR ip.created_by_user_id = ?)";
        }
        $types .= 'i';
        $params[] = (int)$user_id;

        return [$sql, $types, $params];
    }
}

// Direct PHP Actions para walang JSON Error
if (isset($_GET['action']) && isset($_GET['ids'])) {
    if (session_status() === PHP_SESSION_NONE) {
        session_start();
    }
    include 'db_connect.php'; // Same folder sila
    include 'functions.php';  // ⬅ IDAGDAG ITO — same folder din
    require_once 'purge_helper.php'; // ⬅ IDAGDAG ITO — same folder din
    
    $role = $_SESSION['role'] ?? '';
    if (!in_array($role, ['Coordinator', 'Admin'])) {
        header("Location: index.php");
        exit();
    }

    $user_id       = $_SESSION['user_id'] ?? 0;
    $department_id = $_SESSION['department_id'] ?? '';
    $campus_id     = $_SESSION['campus_id'] ?? '';

    $requested = array_values(array_unique(array_filter(array_map('intval', explode(',', $_GET['ids'])))));
    if (!$requested) {
        header("Location: index.php?page=coord_trash");
        exit();
    }

    // Kunin lang ang mga nasa trash AT nasa scope ng user
    [$scopeSql, $scopeTypes, $scopeParams] = coordScope($role, $department_id, $campus_id, $user_id);

    $ph    = implode(',', array_fill(0, count($requested), '?'));
    $types = str_repeat('i', count($requested));
    $sql   = "SELECT ip.ip_id, ip.tracking_id, ip.title
              FROM intellectual_properties ip
              WHERE ip.ip_id IN ($ph) AND ip.deleted_at IS NOT NULL";
    if ($scopeSql) {
        $sql   .= " AND $scopeSql";
        $types .= $scopeTypes;
    }

    $labelStmt = $conn->prepare($sql);
    $labelStmt->bind_param($types, ...array_merge($requested, $scopeParams));
    $labelStmt->execute();
    $labelResult = $labelStmt->get_result();

    $safe_ids = [];
    $affectedLabels = [];
    while ($row = $labelResult->fetch_assoc()) {
        $safe_ids[] = (int)$row['ip_id'];
        $affectedLabels[] = ($row['tracking_id'] ?: 'N/A') . ' - ' . $row['title'];
    }
    $labelStmt->close();

    if (!$safe_ids) {
        header("Location: index.php?page=coord_trash");
        exit();
    }

    $placeholders = implode(',', array_fill(0, count($safe_ids), '?'));
    $types        = str_repeat('i', count($safe_ids));
    $count = count($affectedLabels);
    if ($count <= 3) {
        // Kaunti lang: buo ang detalye
        $detailsText = implode(' | ', $affectedLabels);
    } else {
        // Marami: ipakita ang unang 3 at bilang ng iba
        $detailsText = implode(' | ', array_slice($affectedLabels, 0, 3)) . " ... (+" . ($count - 3) . " more, $count total)";
    }

    // Panghuling proteksyon sa limit ng column
    if (mb_strlen($detailsText) > 240) {
        $detailsText = mb_substr($detailsText, 0, 220) . "... ($count total)";
    }

    if ($_GET['action'] == 'restore') {
        $stmt = $conn->prepare("UPDATE intellectual_properties SET deleted_at = NULL WHERE ip_id IN ($placeholders)");
        $stmt->bind_param($types, ...$safe_ids);
        $stmt->execute();
        $stmt->close();

        logAccess($conn, 'coord_trash', 'restore_application', $detailsText);   // ⬅ IDAGDAG ITO

    } elseif ($_GET['action'] == 'permanent_delete') {
        // Delete files from uploads folder (kasama ang highlighted_pdf)
        $stmt = $conn->prepare("SELECT endorsement_letter, application_form, application_fee, issued_certificate, project_file, highlighted_pdf FROM intellectual_properties WHERE ip_id IN ($placeholders)");
        $stmt->bind_param($types, ...$safe_ids);
        $stmt->execute();
        $res = $stmt->get_result();

        while ($file = $res->fetch_assoc()) {
            deleteIpFiles($file, 'uploads/');
        }
        $stmt->close();

        // Delete from DB
        $stmt = $conn->prepare("DELETE FROM intellectual_properties WHERE ip_id IN ($placeholders)");
        $stmt->bind_param($types, ...$safe_ids);
        $stmt->execute();
        $stmt->close();

        logAccess($conn, 'coord_trash', 'permanent_delete', $detailsText);   // ⬅ IDAGDAG ITO
    }
    
    $conn->close();
    header("Location: index.php?page=coord_trash");
    exit();
}

// -----------------------
// Display Trash Module
// -----------------------
include 'db_connect.php';

 $role = $_SESSION['role'] ?? '';
 $department_id = $_SESSION['department_id'] ?? '';
 $campus_id = $_SESSION['campus_id'] ?? '';

if (!in_array($role, ['Coordinator', 'Admin'])) {
    header("Location: index.php");
    exit();
}

require_once 'purge_helper.php';
purgeExpiredTrash($conn);

$user_id = $_SESSION['user_id'] ?? 0;

$conditions = ["ip.deleted_at IS NOT NULL"];
$params = [];
$types = "";

[$scopeSql, $scopeTypes, $scopeParams] = coordScope($role, $department_id, $campus_id, $user_id);
if ($scopeSql) {
    $conditions[] = $scopeSql;
    $types .= $scopeTypes;
    $params = array_merge($params, $scopeParams);
}

$where = "WHERE " . implode(" AND ", $conditions);

 $query = "
SELECT ip.*, c.campus_name, d.department_name, 
       DATEDIFF(DATE_ADD(ip.deleted_at, INTERVAL 30 DAY), CURDATE()) AS days_left
FROM intellectual_properties ip
LEFT JOIN campuses c ON ip.campus_id = c.campus_id
LEFT JOIN departments d ON ip.department_id = d.department_id
 $where
ORDER BY ip.deleted_at DESC
";

 $stmt = $conn->prepare($query);
if ($params) $stmt->bind_param($types, ...$params);
 $stmt->execute();
 $result = $stmt->get_result();
?>

<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<title>Trash - Coordinator</title>
<link rel="icon" type="image/png" href="ITSO.png">
<link rel="stylesheet" href="assets/css/coord_content.css">
<style>
  .trash-wrapper h2 {
    display: flex;
    align-items: center;
    gap: 8px;
    font-size: 1.3rem;
    font-weight: 700;
    color: #1f2937;
    margin-bottom: 4px;
  }
  .trash-wrapper h2 i {
    font-size: 22px;
    color: #6b7280;
  }
  .trash-sub {
    font-size: 13px;
    color: #9ca3af;
    margin-bottom: 18px;
  }

  .trash-actions { display: flex; gap: 8px; margin-bottom: 14px; }
  .trash-btn {
    padding: 7px 14px;
    border: none;
    border-radius: 7px;
    cursor: pointer;
    font-weight: 600;
    font-size: 13px;
    display: flex;
    align-items: center;
    gap: 5px;
    transition: all 0.15s ease;
  }
  .trash-btn i { font-size: 15px; }
  .trash-btn:active { transform: scale(0.96); }

  .btn-restore { background: #e0edff; color: #1d4ed8; }
  .btn-restore:hover { background: #c7dcff; }

  .btn-permadel { background: #fde2e2; color: #b91c1c; }
  .btn-permadel:hover { background: #fbc9c9; }

  .trash-wrapper table {
    width: 100%;
    border-collapse: collapse;
    font-size: 13.5px;
    background: #fff;
    border-radius: 10px;
    overflow: hidden;
    box-shadow: 0 1px 4px rgba(0,0,0,0.06);
  }
  .trash-wrapper thead tr {
    background: #f3f4f6;
  }
  .trash-wrapper th {
    text-align: left;
    padding: 10px 12px;
    font-weight: 600;
    color: #fdfdfd;
    font-size: 12.5px;
    text-transform: uppercase;
    letter-spacing: 0.3px;
  }
  .trash-wrapper td {
    padding: 10px 12px;
    border-top: 1px solid #f1f1f1;
    color: #374151;
    vertical-align: middle;
  }
  .trash-row:hover { background: #fafafa; }

  .days-left { font-size: 12px; font-weight: 700; padding: 3px 8px; border-radius: 20px; background: #f3f4f6; color: #6b7280; }
  .days-left.warning { color: #b45309; background: #fef3c7; }
  .days-left.danger { color: #b91c1c; background: #fee2e2; }

  .trash-empty {
    text-align: center;
    padding: 60px 20px;
    color: #9ca3af;
  }
  .trash-empty i { font-size: 46px; display: block; margin-bottom: 10px; color: #d1d5db; }
  .trash-empty h3 { color: #4b5563; margin-bottom: 4px; }

  /* ===== Confirmation Modal ===== */
  .trash-modal-overlay {
    display: none;
    position: fixed;
    inset: 0;
    background: rgba(0,0,0,0.6);
    z-index: 9999;
    align-items: center;
    justify-content: center;
  }
  .trash-modal-overlay.show { display: flex; }

  .trash-modal-box {
    max-width: 420px;
    width: 90%;
    background: #fff;
    border-radius: 12px;
    padding: 30px;
    text-align: center;
    animation: trashPop 0.2s ease;
  }
  @keyframes trashPop {
    from { opacity: 0; transform: scale(0.94); }
    to   { opacity: 1; transform: scale(1); }
  }

  .trash-modal-box.type-restore { border-top: 5px solid #2563eb; }
  .trash-modal-box.type-danger  { border-top: 5px solid #ef4444; }

  .trash-modal-icon {
    width: 56px; height: 56px;
    border-radius: 50%;
    display: flex; align-items: center; justify-content: center;
    margin: 0 auto 16px;
  }
  .trash-modal-icon.type-restore { background: #dbeafe; }
  .trash-modal-icon.type-danger  { background: #fee2e2; }
  .trash-modal-icon i { font-size: 26px; }
  .trash-modal-icon.type-restore i { color: #2563eb; }
  .trash-modal-icon.type-danger i  { color: #dc2626; }

  .trash-modal-box h3 {
    margin: 0 0 8px;
    color: #1f2937;
    font-size: 17px;
    font-weight: 700;
  }
  .trash-modal-box p.desc {
    color: #6b7280;
    font-size: 13.5px;
    line-height: 1.5;
    margin-bottom: 18px;
  }
  .trash-modal-box p.desc strong { color: #374151; }
  .trash-modal-box p.note {
    color: #9ca3af;
    font-size: 11.5px;
    margin-bottom: 22px;
  }

  .trash-modal-buttons {
    display: flex;
    gap: 10px;
  }
  .trash-modal-buttons button {
    flex: 1;
    padding: 10px;
    border: none;
    border-radius: 8px;
    cursor: pointer;
    font-weight: 600;
    font-size: 13.5px;
  }
  .tm-cancel { background: #f3f4f6; color: #374151; }
  .tm-cancel:hover { background: #e5e7eb; }
  .tm-confirm.type-restore { background: #2563eb; color: #fff; }
  .tm-confirm.type-restore:hover { background: #1d4ed8; }
  .tm-confirm.type-danger { background: #dc2626; color: #fff; }
  .tm-confirm.type-danger:hover { background: #b91c1c; }
</style>
</head>
<body>

<div class="trash-wrapper">
  <h2><i class="fas fa-trash-alt"></i> Trash Bin</h2>
  <p class="trash-sub">Auto-deletes after 30 days</p>

  <?php if ($result->num_rows > 0): ?>
  <div class="trash-actions">
    <button class="trash-btn btn-restore" onclick="openTrashModal('restore')">
      <i class="fas fa-undo"></i> Restore Selected
    </button>
    <button class="trash-btn btn-permadel" onclick="openTrashModal('permanent_delete')">
      <i class="fas fa-times-circle"></i> Delete Forever
    </button>
  </div>

  <table>
    <thead>
      <tr>
        <th><input type="checkbox" id="selectAll" onchange="toggleSelectAll(this)"></th>
        <th>Title</th>
        <th>Applicant</th>
        <th>Classification</th>
        <th>Date Deleted</th>
        <th>Days Left</th>
      </tr>
    </thead>
    <tbody>
      <?php while ($row = $result->fetch_assoc()): ?>
      <tr class="trash-row" data-ipid="<?= $row['ip_id']; ?>">
        <td><input type="checkbox" class="ip-checkbox" value="<?= $row['ip_id']; ?>"></td>
        <td style="font-weight: 600;"><?= htmlspecialchars($row['title']); ?></td>
        <td><?= htmlspecialchars($row['applicant_name']); ?></td>
        <td><?= htmlspecialchars($row['classification']); ?></td>
        <td><?= date('F d, Y h:i A', strtotime($row['deleted_at'])); ?></td>
        <td>
          <?php 
            $days = (int)$row['days_left'];
            $class = ($days <= 7) ? 'danger' : (($days <= 15) ? 'warning' : '');
            echo "<span class='days-left $class'>$days days</span>";
          ?>
        </td>
      </tr>
      <?php endwhile; ?>
    </tbody>
  </table>
  <?php else: ?>
    <div class="trash-empty">
      <i class="fas fa-trash"></i>
      <h3>Trash is empty</h3>
      <p>No deleted applications found.</p>
    </div>
  <?php endif; ?>
</div>

<!-- ===== Confirmation Modal (Restore / Delete Forever) ===== -->
<div id="trashModalOverlay" class="trash-modal-overlay">
  <div id="trashModalBox" class="trash-modal-box">

    <div id="trashModalIcon" class="trash-modal-icon">
      <i id="trashModalIconEl" class="fas fa-undo"></i>
    </div>

    <h3 id="trashModalTitle">Restore Application?</h3>

    <p class="desc" id="trashModalDesc">
      You are about to restore <strong id="trashModalCount">0</strong> item(s).
    </p>

    <p class="note" id="trashModalNote">
      <i class="fas fa-info-circle" style="vertical-align:middle;"></i>
      This item will be moved back to its original list.
    </p>

    <div class="trash-modal-buttons">
      <button class="tm-cancel" onclick="closeTrashModal()">Cancel</button>
      <button id="trashModalConfirmBtn" class="tm-confirm" onclick="confirmTrashAction()">Restore</button>
    </div>

  </div>
</div>

<script>
function toggleSelectAll(source) {
  document.querySelectorAll('.ip-checkbox').forEach(cb => cb.checked = source.checked);
}

let _trashPendingAction = null;
let _trashPendingIds = [];

function openTrashModal(action) {
  const checkboxes = document.querySelectorAll('.ip-checkbox:checked');
  if (checkboxes.length === 0) {
    alert('Please select at least one application.');
    return;
  }

  _trashPendingAction = action;
  _trashPendingIds = Array.from(checkboxes).map(cb => cb.value);

  const overlay    = document.getElementById('trashModalOverlay');
  const box        = document.getElementById('trashModalBox');
  const iconWrap   = document.getElementById('trashModalIcon');
  const iconEl     = document.getElementById('trashModalIconEl');
  const title      = document.getElementById('trashModalTitle');
  const desc       = document.getElementById('trashModalDesc');
  const note       = document.getElementById('trashModalNote');
  const countEl    = document.getElementById('trashModalCount');
  const confirmBtn = document.getElementById('trashModalConfirmBtn');

  countEl.textContent = _trashPendingIds.length;

  box.classList.remove('type-restore', 'type-danger');
  iconWrap.classList.remove('type-restore', 'type-danger');
  confirmBtn.classList.remove('type-restore', 'type-danger');

  if (action === 'restore') {
    box.classList.add('type-restore');
    iconWrap.classList.add('type-restore');
    confirmBtn.classList.add('type-restore');
    iconEl.className = 'fas fa-undo';
    title.textContent = 'Restore Application?';
    desc.innerHTML = `You are about to restore <strong id="trashModalCount">${_trashPendingIds.length}</strong> item(s).`;
    note.innerHTML = '<i class="fas fa-info-circle" style="vertical-align:middle;"></i> This item will be moved back to its original list.';
    confirmBtn.textContent = 'Restore';
  } else {
    box.classList.add('type-danger');
    iconWrap.classList.add('type-danger');
    confirmBtn.classList.add('type-danger');
    iconEl.className = 'fas fa-times-circle';
    title.textContent = 'Delete Forever?';
    desc.innerHTML = `You are about to permanently delete <strong id="trashModalCount">${_trashPendingIds.length}</strong> item(s).`;
    note.innerHTML = '<i class="fas fa-exclamation-triangle" style="vertical-align:middle;"></i> This action CANNOT be undone. All files will be lost forever.';
    confirmBtn.textContent = 'Delete Forever';
  }

  overlay.classList.add('show');
}

function closeTrashModal() {
  document.getElementById('trashModalOverlay').classList.remove('show');
  _trashPendingAction = null;
  _trashPendingIds = [];
}

function confirmTrashAction() {
  if (!_trashPendingAction || _trashPendingIds.length === 0) return;
  // Direct URL redirect para walang JSON Error — same-folder path (coord file)
  window.location.href = 'index.php?page=coord_trash&action=' + _trashPendingAction + '&ids=' + _trashPendingIds.join(',');
}

// Click outside box to close
document.getElementById('trashModalOverlay').addEventListener('click', function(e) {
  if (e.target === this) closeTrashModal();
});
</script>

</body>
</html>