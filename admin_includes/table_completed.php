<?php
include 'db_connect.php';

if (!function_exists('disp')) {
    function disp($val) {
        if ($val === null || $val === '' || strtolower((string)$val) === 'null') {
            return '-';
        }
        return $val;
    }
}

// Format date or show "N/A"
function formatDateOrNA($date) {
    if (empty($date) || $date === '0000-00-00' || $date === '1970-01-01') {
        return "<span style='color: gray;'>N/A</span>";
    }
    return date('M d, Y', strtotime($date));
}

// Add expiration color coding
function getExpirationClass($date) {
    if (empty($date) || $date === '0000-00-00' || $date === '1970-01-01') return 'na';
    $today = new DateTime();
    $expiration = new DateTime($date);
    $diff = $today->diff($expiration)->days;
    $isExpired = $expiration < $today;
    if ($isExpired) return 'expired';
    elseif ($diff <= 30) return 'expiring30';
    elseif ($diff <= 60) return 'expiring60';
}

function calculateExpirationDate($classification, $dateSubmitted) {
    if (empty($dateSubmitted) || $dateSubmitted === '0000-00-00') return null;

    $yearsToAdd = 0;
    $normalized = strtolower(trim($classification));
    
    switch ($normalized) {
        case 'copyright':
            $yearsToAdd = 50;
            break;
        case 'patent':
            $yearsToAdd = 20;
            break;
        case 'trademark':
            $yearsToAdd = 10;
            break;
        case 'utility model':
            $yearsToAdd = 7;
            break;
        case 'industrial design':
            $yearsToAdd = 5;
            break;
        default:
            $yearsToAdd = 0;
    }

    if ($yearsToAdd > 0) {
        return date('Y-m-d', strtotime("+$yearsToAdd years", strtotime($dateSubmitted)));
    }
    return null;
}

// -----------------------
// CAMPUS-BASED ACCESS CONTROL
// -----------------------
$currentRole = $_SESSION['role'] ?? null;
$currentCampusId = $_SESSION['campus_id'] ?? null;

// -----------------------
// PAGINATION SETTINGS
// -----------------------
$per_page = 5;
$cpage = isset($_GET['cpage']) ? max(1, (int)$_GET['cpage']) : 1;

$whereBase = "ip.status = 'Completed'";
if ($currentRole === 'Chairperson' && !empty($currentCampusId)) {
    // Show applications where:
    // 1. Application campus matches chairperson's campus, OR
    // 2. Application has no campus but submitter is from chairperson's campus
    $whereBase .= " AND (ip.campus_id = " . (int)$currentCampusId . " 
                    OR (ip.campus_id IS NULL AND submitter.campus_id = " . (int)$currentCampusId . "))";
}

$count_sql = "
  SELECT COUNT(*) as total
  FROM intellectual_properties ip
  LEFT JOIN users submitter ON ip.created_by_user_id = submitter.id
  WHERE $whereBase
";
$count_result = $conn->query($count_sql);
$total_rows = $count_result->fetch_assoc()['total'];
$total_pages = max(1, (int)ceil($total_rows / $per_page));

if ($cpage > $total_pages) $cpage = $total_pages;
$offset = ($cpage - 1) * $per_page;

$sql = "
  SELECT ip.*, c.campus_name, d.department_name
  FROM intellectual_properties ip
  LEFT JOIN campuses c ON ip.campus_id = c.campus_id
  LEFT JOIN departments d ON ip.department_id = d.department_id
  LEFT JOIN users submitter ON ip.created_by_user_id = submitter.id
  WHERE $whereBase
  LIMIT $per_page OFFSET $offset
";
$result = $conn->query($sql);

function buildCompletedPageUrl($p) {
    $params = $_GET;
    $params['page'] = 'all_applications';
    $params['cpage'] = $p;
    $params['tab'] = 'completed';
    return 'admin_dashboard.php?' . http_build_query($params);
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Completed Applications</title>

<style>
/* Table styles */
.expired { color: red; font-weight: 600; }
.expiring30 { color: #ff6600b5; font-weight: 600; }
.expiring60 { color: #acac00a8; font-weight: 600; }
.na { color: gray; font-weight: 600; }
.no-data { text-align: center; margin: 20px 0; color: #777; }

.tracking-id { cursor: pointer; color: #0077ff; transition: 0.2s; }
.tracking-id:hover { text-decoration: underline; }

/* Vertical line separator for completed table */
.table-completed .table-row-card > div:not(:last-child) {
  border-right: 1px solid #ddd;
}

.table-completed .table-header > div:not(:last-child) {
  border-right: 1px solid #ddd;
}

/* Files styling in modal */
#modal_all_files_completed p {
  display: flex;
  justify-content: space-between;
  align-items: center;
  margin: 8px 0;
  background: #f7f9fa;
  padding: 6px 10px;
  border-radius: 6px;
}

#modal_all_files_completed p strong {
  flex: 1;
}

#modal_all_files_completed a.view-btn {
  margin-left: 10px;
}

/* Modal styles */
#ipophilModal {
  display: none;
  position: fixed;
  top:0; left:0;
  width:100%; height:100%;
  background: rgba(0,0,0,0.5);
  justify-content: center;
  align-items: center;
  z-index: 9999;
  padding: 10px;
}

#ipophilModal .modal-content {
  background: #fff;
  border-radius: 10px;
  padding: 25px 30px;
  max-width: 400px;
  width: 100%;
  box-shadow: 0 5px 20px rgba(0,0,0,0.3);
  text-align: center;
  animation: fadeIn 0.3s ease;
}

#ipophilModal h3 { margin-bottom: 20px; font-size: 20px; color: #333; }
.modal-input { width:100%; padding:10px; font-size:16px; border:1px solid #ccc; border-radius:6px; margin-bottom:20px; box-sizing:border-box; }
.modal-buttons { display:flex; justify-content:flex-end; gap:10px; }
.modal-btn { padding:8px 18px; font-size:14px; border:none; border-radius:6px; cursor:pointer; transition: all 0.2s ease; }
.cancel-btn { background:#f0f0f0; color:#333; }
.cancel-btn:hover { background:#e0e0e0; }
.save-btn { background:#0077ff; color:#fff; }
.save-btn:hover { background:#005fcc; }

@keyframes fadeIn { from {opacity:0; transform:translateY(-20px);} to {opacity:1; transform:translateY(0);} }

@media (max-width: 500px) {
  #ipophilModal .modal-content { padding:20px; }
  .modal-buttons { flex-direction: column; }
  .modal-btn { width:100%; }
}
</style>
</head>
<body>

<div class="table-container table-completed">
  <div class="table-header">
    <div>Title</div>
    <div>Authors</div>
    <div>Classification</div>
    <div>Status</div>
    <div>Campus</div>
    <div>Date Filed to IPOPHL</div>
    <div>Expiration Date</div>
    <div>Action</div>
  </div>

  <div class="table-body">
    <?php
    if ($result && $result->num_rows > 0) {
        while ($row = $result->fetch_assoc()) {
            $date_ipophil = $row['date_submitted_to_ipophil'];
$expiration = $row['expiration_date'];

// If expiration is empty, calculate from classification + IPOPHIL date
if (empty($expiration) || $expiration === '0000-00-00') {
    if (!empty($date_ipophil) && $date_ipophil !== '0000-00-00') {
        $expiration = calculateExpirationDate($row['classification'], $date_ipophil);
    } else {
        $expiration = null; // still show N/A
    }
}

$class = getExpirationClass($expiration);
            $tracking = htmlspecialchars($row['tracking_id'] ?? '', ENT_QUOTES);
            $date_ipophil = $row['date_submitted_to_ipophil'];
            
            // Build files HTML for this row
            $files_html = "";
            
            if (!empty($row['endorsement_letter'])) {
                $files_html .= "<p>Endorsement Letter: <span class='file-name'>{$row['endorsement_letter']}</span> <a href='uploads/{$row['endorsement_letter']}' target='_blank' class='view-btn'>View</a></p>";
            }
            if (!empty($row['application_form'])) {
                $files_html .= "<p>Application Form: <span class='file-name'>{$row['application_form']}</span><a href='uploads/{$row['application_form']}' target='_blank' class='view-btn'>View</a></p>";
            }
            if (!empty($row['project_file'])) {
                $files_html .= "<p>Project File: <span class='file-name'>{$row['project_file']}</span> <a href='uploads/{$row['project_file']}' target='_blank' class='view-btn'>View</a></p>";
            }
            if (!empty($row['authors_file'])) {
                $files_html .= "<p>Authors File: <span class='file-name'>{$row['authors_file']}</span> <a href='uploads/{$row['authors_file']}' target='_blank' class='view-btn'>View</a></p>";
            }
            if (!empty($row['application_fee'])) {
                $files_html .= "<p>Application Fee: <span class='file-name'>{$row['application_fee']}</span> <a href='uploads/{$row['application_fee']}' target='_blank' class='view-btn'>View</a></p>";
            }
            if (!empty($row['issued_certificate'])) {
                $files_html .= "<p>Issued Certificate: <span class='file-name'>{$row['issued_certificate']}</span> <a href='uploads/{$row['issued_certificate']}' target='_blank' class='view-btn'>View</a></p>";
            }
            
            // DEBUG: Log if files_html is empty for this application
            if (empty($files_html)) {
                error_log("WARNING: No files found for ip_id={$row['ip_id']}, tracking={$row['tracking_id']}");
                error_log("  endorsement_letter: " . var_export($row['endorsement_letter'], true));
                error_log("  application_form: " . var_export($row['application_form'], true));
                error_log("  project_file: " . var_export($row['project_file'], true));
            }
            
            echo "
            <div class='table-row-card'>
                <div data-label='Title'>
                    <strong>{$row['title']}</strong><br>
                    <small class='tracking-id' onclick='copyToClipboard(\"$tracking\", this)'>
                        <i class=\"fas fa-copy\" style=\"font-size: 12px;\"></i>
                        {$row['tracking_id']}
                    </small>
                </div>
                <div data-label='Authors'>" . disp($row['authors']) . "</div>
                <div data-label='Classification'>{$row['classification']}</div>
                <div data-label='Status'>
                    <span class='status-badge status-completed'>{$row['status']}</span>
                </div>
                <div data-label='Campus'>" . disp($row['campus_name']) . "</div>
                <div data-label='Date Submitted to IPOPHIL'>" . formatDateOrNA($date_ipophil) . "</div>
                <div data-label='Expiration Date' class='{$class}'>" . formatDateOrNA($expiration) . "</div>
                <div data-label='Action'>
                  <button type='button' class='review-btn' 
                          data-id='{$row['ip_id']}'
                          data-tracking='{$row['tracking_id']}'
                          data-title='{$row['title']}'
                          data-authors='{$row['authors']}'
                          data-classification='{$row['classification']}'
                          data-campus='" . disp($row['campus_name']) . "'
                          data-department_name='".htmlspecialchars(disp($row['department_name']), ENT_QUOTES)."'
                          data-itso_date='" . (empty($row['date_submitted_to_itso']) ? 'N/A' : date('M d, Y', strtotime($row['date_submitted_to_itso']))) . "'
                          data-ipophil_date='" . (empty($date_ipophil) || $date_ipophil === '0000-00-00' || $date_ipophil === '1970-01-01' ? 'N/A' : date('M d, Y', strtotime($date_ipophil))) . "'
                          data-expiration='" . (empty($expiration) || $expiration === '0000-00-00' || $expiration === '1970-01-01' ? 'N/A' : date('M d, Y', strtotime($expiration))) . "'
                          data-abstract='".htmlspecialchars($row['abstract'] ?? '', ENT_QUOTES)."'
                          data-files='".htmlspecialchars($files_html ?? '', ENT_QUOTES)."'
                          title='View Details'>
                      <i class='fas fa-eye'></i>
                  </button>
                  <button onclick='openIPOPHILModal({$row['ip_id']}, \"{$date_ipophil}\")' 
                          title='" . (empty($date_ipophil) ? "Add Date" : "Update Date") . "' 
                          style='background:none; border:none; cursor:pointer; font-size:18px;'>
                      <i class='fas fa-edit'></i>
                  </button>
              </div>
            </div>";
        }
    } else {
        echo "<p class='no-data'>No completed applications</p>";
    }
    ?>
  </div>
</div>

  <!-- Pagination Controls -->
  <?php if ($total_pages > 1): ?>
  <div class="pagination-container" style="display:flex; justify-content:center; align-items:center; gap:6px; margin-top:20px; flex-wrap:wrap;">

    <?php if ($cpage > 1): ?>
      <a href="<?= buildCompletedPageUrl($cpage - 1) ?>" class="page-btn">‹ Prev</a>
    <?php endif; ?>

    <?php
      $range = 2;
      $start = max(1, $cpage - $range);
      $end = min($total_pages, $cpage + $range);

      if ($start > 1) {
          echo '<a href="' . buildCompletedPageUrl(1) . '" class="page-btn">1</a>';
          if ($start > 2) echo '<span class="page-dots">...</span>';
      }

      for ($i = $start; $i <= $end; $i++):
        $active = ($i == $cpage) ? 'active' : '';
    ?>
      <a href="<?= buildCompletedPageUrl($i) ?>" class="page-btn <?= $active ?>"><?= $i ?></a>
    <?php endfor; ?>

    <?php
      if ($end < $total_pages) {
          if ($end < $total_pages - 1) echo '<span class="page-dots">...</span>';
          echo '<a href="' . buildCompletedPageUrl($total_pages) . '" class="page-btn">' . $total_pages . '</a>';
      }
    ?>

    <?php if ($cpage < $total_pages): ?>
      <a href="<?= buildCompletedPageUrl($cpage + 1) ?>" class="page-btn">Next ›</a>
    <?php endif; ?>

    <span style="margin-left:15px; font-size:13px; color:#6b7280;">
      Page <?= $cpage ?> of <?= $total_pages ?> (<?= $total_rows ?> total completed)
    </span>
  </div>
  <?php endif; ?>

<!-- Modal -->
<div id="ipophilModal">
  <div class="modal-content">
    <h3>Set Date Submitted to IPOPHIL</h3>
    <input type="date" id="ipophilDateInput" class="modal-input">
    <input type="hidden" id="ipophilIpId">
    <div class="modal-buttons">
      <button class="modal-btn cancel-btn" onclick="closeIPOPHILModal()">Cancel</button>
      <button class="modal-btn save-btn" onclick="saveIPOPHILDate()">Save</button>
    </div>
  </div>
</div>

<!-- View Application Details Modal (Completed) -->
<div id="reviewModalCompleted" class="modal">
  <div class="modal-backdrop"></div>
  <div class="modal-content modal-lg">
    <div class="modal-header">
      <h2>Application Details</h2>
      <button type="button" class="modal-close-completed">&times;</button>
    </div>

    <div class="modal-body">
      <!-- Details Grid -->
      <div class="details-grid">
        <p><strong>Tracking ID:</strong> <span id="modal_tracking_completed"></span></p>
        <p><strong>Title:</strong><span id="modal_title_completed"></span></p>
        <p><strong>Authors:</strong> <span id="modal_authors_completed"></span></p>
        <p><strong>Classification:</strong> <span id="modal_classification_completed"></span></p>
        <p><strong>Campus:</strong> <span id="modal_campus_completed"></span></p>
        <p><strong>Department:</strong> <span id="modal_department_completed"></span></p>
        <p><strong>Date Submitted to ITSO:</strong> <span id="modal_itso_date_completed"></span></p>
        <p><strong>Date Submitted to IPOPHIL:</strong> <span id="modal_ipophil_date_completed"></span></p>
        <p><strong>Expiration Date:</strong> <span id="modal_expiration_completed"></span></p>
      </div>

      <div class="divider"></div>

      <!-- Abstract Section -->
      <div class="abstract-section">
        <p><strong>Abstract:</strong></p>
        <div id="modal_abstract_completed" style="background: #f8f9fa; border: 1px solid #ddd; border-radius: 8px; padding: 12px; max-height: 200px; overflow-y: auto; font-size: 0.9rem; line-height: 1.6; color: #333; white-space: pre-wrap;"></div>
      </div>

      <div class="divider"></div>

      <!-- Uploaded Files -->
      <div id="modal_files_completed" class="file-section">
        <p><strong>Uploaded Files:</strong></p>
        <div id="modal_all_files_completed"></div> 
      </div>
    </div>
  </div>
</div>

<script>
function copyToClipboard(text, element) {
  if (navigator.clipboard && window.isSecureContext) {
    navigator.clipboard.writeText(text).then(() => showCopiedFeedback(element));
  } else {
    const textarea = document.createElement("textarea");
    textarea.value = text;
    document.body.appendChild(textarea);
    textarea.select();
    try { document.execCommand("copy"); showCopiedFeedback(element); }
    catch (err) { console.error("Fallback copy failed:", err); }
    document.body.removeChild(textarea);
  }
}
function showCopiedFeedback(element) {
  const originalHTML = element.innerHTML;
  element.innerHTML = "Copied!";
  element.style.color = "green";
  setTimeout(() => { element.innerHTML = originalHTML; element.style.color = ""; }, 1500);
}

// Modal functions
function openIPOPHILModal(ipId, currentDate) {
  document.getElementById('ipophilIpId').value = ipId;
  document.getElementById('ipophilDateInput').value = currentDate && currentDate !== '0000-00-00' ? currentDate : '';
  document.getElementById('ipophilModal').style.display = 'flex';
}
function closeIPOPHILModal() {
  document.getElementById('ipophilModal').style.display = 'none';
}
function saveIPOPHILDate() {
  const ipId = document.getElementById('ipophilIpId').value;
  const date = document.getElementById('ipophilDateInput').value;
  if (!date) return alert('Please select a date');
  
  fetch('admin_includes/update_ipophil_date.php', {
    method: 'POST',
    headers: { 'Content-Type': 'application/json' },
    body: JSON.stringify({ ip_id: ipId, date_submitted_to_ipophil: date })
  })
  .then(res => res.json())
  .then(data => {
    if (data.success) {
      // Redirect to current page with tab and page number preserved
      const urlParams = new URLSearchParams(window.location.search);
      const currentPage = urlParams.get('cpage') || '1';
      window.location.href = `admin_dashboard.php?page=all_applications&tab=completed&cpage=${currentPage}`;
    }
    else alert('Failed to update date');
  });
}

// Review Modal Functions (Completed Tab - Same as Ongoing)
(function() {
  if (window.completedModalInitialized) return;
  window.completedModalInitialized = true;

  document.addEventListener("DOMContentLoaded", function() {
    const modal = document.getElementById('reviewModalCompleted');
    if (!modal) return;
    
    const closeBtn = modal.querySelector('.modal-close-completed');
    const backdrop = modal.querySelector('.modal-backdrop');
    
    // Use event delegation for completed tab buttons
    document.addEventListener('click', function(e) {
      if (e.target.closest('.review-btn') && e.target.closest('#tab-completed')) {
        const button = e.target.closest('.review-btn');
        const data = button.dataset;
        
        // DEBUG: Log the raw files data
        console.log('Raw files data:', data.files);
        
        document.getElementById('modal_tracking_completed').textContent = data.tracking || '-';
        document.getElementById('modal_title_completed').textContent = data.title || '-';
        document.getElementById('modal_authors_completed').textContent = data.authors || '-';
        document.getElementById('modal_classification_completed').textContent = data.classification || '-';
        document.getElementById('modal_campus_completed').textContent = data.campus || '-';
        document.getElementById('modal_department_completed').textContent = data.department_name || '-';
        
        // Display dates with proper formatting (N/A in gray if missing)
        document.getElementById('modal_itso_date_completed').innerHTML = 
          data.itso_date === 'N/A' ? '<span style="color: gray;">N/A</span>' : data.itso_date;
        document.getElementById('modal_ipophil_date_completed').innerHTML = 
          data.ipophil_date === 'N/A' ? '<span style="color: gray;">N/A</span>' : data.ipophil_date;
        document.getElementById('modal_expiration_completed').innerHTML = 
          data.expiration === 'N/A' ? '<span style="color: gray;">N/A</span>' : data.expiration;
        
        document.getElementById('modal_abstract_completed').textContent = data.abstract || 'No abstract provided';
        
        // Decode HTML entities before rendering (because data-files is htmlspecialchars-encoded)
        const filesHtml = data.files ? decodeHTMLEntities(data.files) : '<p style="color: gray;">No files uploaded</p>';
        console.log('Decoded files HTML:', filesHtml);
        document.getElementById('modal_all_files_completed').innerHTML = filesHtml;

        modal.classList.add('active');
      }
    });
    
    // Helper: Decode HTML entities (e.g., &lt; → <, &quot; → ")
    function decodeHTMLEntities(text) {
      const textarea = document.createElement('textarea');
      textarea.innerHTML = text;
      return textarea.value;
    }

    // Close modal
    if (closeBtn) closeBtn.addEventListener('click', () => modal.classList.remove('active'));
    if (backdrop) backdrop.addEventListener('click', () => modal.classList.remove('active'));
  });
})();
</script>

</body>
</html>
