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

// -----------------------
// CAMPUS-BASED ACCESS CONTROL
// -----------------------
$currentRole = $_SESSION['role'] ?? null;
$currentCampusId = $_SESSION['campus_id'] ?? null;

// -----------------------
// PAGINATION SETTINGS
// -----------------------
$per_page = 5;
$opage = isset($_GET['opage']) ? max(1, (int)$_GET['opage']) : 1;

$whereBase = "ip.status = 'Ongoing' AND ip.tracking_id IS NOT NULL AND ip.tracking_id != ''";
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

if ($opage > $total_pages) $opage = $total_pages;
$offset = ($opage - 1) * $per_page;

$sql = "
SELECT ip.*, c.campus_name, d.department_name
FROM intellectual_properties ip
LEFT JOIN campuses c ON ip.campus_id = c.campus_id
LEFT JOIN departments d ON ip.department_id = d.department_id
LEFT JOIN users submitter ON ip.created_by_user_id = submitter.id
WHERE $whereBase
ORDER BY ip.updated_at DESC
LIMIT $per_page OFFSET $offset
";

$result = $conn->query($sql);

function buildOngoingPageUrl($p) {
    $params = $_GET;
    $params['page'] = 'all_applications';
    $params['opage'] = $p;
    $params['tab'] = 'ongoing';
    return 'admin_dashboard.php?' . http_build_query($params);
}
?>

<style>

#modal_all_files p {
  display: flex;
  justify-content: space-between;
  align-items: center;
  margin: 8px 0;
  background: #f7f9fa;
  padding: 6px 10px;
  border-radius: 6px;
}

#modal_all_files p strong {
  flex: 1;
}

#modal_all_files a.view-btn {
  margin-left: 10px;
}

/* Vertical line separator for ongoing table */
.table-ongoing .table-row-card > div:not(:last-child) {
  border-right: 1px solid #ddd;
}

.table-ongoing .table-header > div:not(:last-child) {
  border-right: 1px solid #ddd;
}

.modal {
  display: none;
  position: fixed;
  inset: 0;
  z-index: 1000;
  align-items: center;
  justify-content: center;
  padding: 1rem;
  opacity: 0;
  visibility: hidden;
  transition: all 0.3s ease;
}

.modal.active {
  display: flex;
  opacity: 1;
  visibility: visible;
}

.modal-backdrop {
  position: absolute;
  inset: 0;
  background: rgba(20, 20, 20, 0.55);
  backdrop-filter: blur(8px);
  transition: opacity 0.3s ease;
}

.modal-content {
  position: relative;
  background: linear-gradient(145deg, #ffffff, #f9f9f9);
  border: none;
  border-radius: 12px;
  box-shadow: 0 20px 60px rgba(0,0,0,0.25);
  overflow: hidden;
  width: 100%;
  max-height: 85vh;
  transform: translateY(30px);
  transition: all 0.3s ease-in-out;
}

.modal.active .modal-content {
  transform: translateY(0);
}

.modal-lg {
  max-width: 700px;
}

/* Header */
.modal-header {
  display: flex;
  justify-content: space-between;
  align-items: center;
  background: #28453D;
  color: #fff;
  padding: 1rem 1.5rem;
  border-bottom: 3px solid #28453D;
}

.modal-header h2 {
  font-size: 1.3rem;
  font-weight: 600;
  letter-spacing: 0.5px;
}

.modal-close {
  background: rgba(255,255,255,0.2);
  border: none;
  border-radius: 8px;
  font-size: 1.3rem;
  color: #fff;
  cursor: pointer;
  transition: 0.2s ease;
}

.modal-close:hover {
  background: rgba(255,255,255,0.35);
}

/* Body */
.modal-body {
  padding: 1.5rem;
  overflow-y: auto;
  max-height: 65vh;
  color: #222;
  line-height: 1.6;
}

.details-grid p {
  margin: 0.3rem 0;
  font-size: 0.95rem;
}

.details-grid strong {
  color: #000000ff;
  font-weight: 600;
}

/* Divider */
.divider {
  border-top: 1px solid #ddd;
  margin: 1.2rem 0;
}

/* Uploaded Files */
.file-section p {
  margin-bottom: 0.5rem;
  font-weight: 600;
}

/* Remarks */
.remarks-box {
  border: 1px solid #ccc;
  border-radius: 8px;
  padding: 12px;
  background-color: #f8f9fa;
}

.remarks-box label {
  font-weight: 600;
  display: block;
  margin-bottom: 6px;
  color: #333;
}

.remarks-box textarea {
  width: 100%;
  resize: vertical;
  border: 1px solid #bbb;
  border-radius: 6px;
  padding: 8px;
  font-size: 0.95rem;
  font-family: inherit;
  transition: border-color 0.2s ease;
}

.remarks-box textarea:focus {
  border-color: #0bb5b5;
  outline: none;
  box-shadow: 0 0 4px rgba(11,181,181,0.4);
}

/* Footer */
.modal-footer {
  display: flex;
  justify-content: flex-end;
  gap: 10px;
  padding: 1rem 1.5rem;
  border-top: 1px solid #ddd;
  background: #fafafa;
}

/* Buttons */
.approve-btns,
.disapprove-btns {
  display: inline-block;
  min-width: 120px;
  padding: 8px 16px;
  font-size: 14px;
  font-weight: 600;
  border: none;
  border-radius: 6px;
  cursor: pointer;
  transition: all 0.2s ease-in-out;
  text-align: center;
  justify-content: center;
}

.approve-btns {
  background: linear-gradient(135deg, #2ecc70a2, #2ecc70a2);
  color: white;
}

.approve-btns:hover {
  background: linear-gradient(135deg, #27ae60, #219150);
  transform: translateY(-1px);
}

.disapprove-btns {
  background: linear-gradient(135deg, #e74d3cc6, #e74d3cc6);
  color: white;
}

.disapprove-btns:hover {
  background: linear-gradient(135deg, #c0392b, #a93226);
  transform: translateY(-1px);
}

.view-btn {
  display: inline-block;
  background: linear-gradient(135deg, #3498db, #2980b9);
  color: #fff;
  text-decoration: none;
  padding: 6px 14px;
  border-radius: 6px;
  font-size: 13px;
  font-weight: 600;
  transition: all 0.2s ease-in-out;
  outline: none;
  border: none;
}

.view-btn:hover {
  background: linear-gradient(135deg, #2980b9, #2471a3);
  transform: translateY(-1px);
}

.view-btn:focus,
.view-btn:active {
  outline: none;
  box-shadow: none;
  filter: brightness(100%);
}
</style>

<div class="table-container table-ongoing">
  <!-- Table Header -->
  <div class="table-header">
    <div>Title</div>
    <div>Authors</div>
    <div>Classification</div>
    <div>Status</div>
    <div>Campus</div>
    <div>Department</div>
    <div></div>
  </div>

  <!-- Table Body -->
  <div class="table-body">
    <?php
    if ($result && $result->num_rows > 0) {
    while ($row = $result->fetch_assoc()) {

        // Build files HTML for this row
        $files_html = ""; // reset for each row
        $tracking = htmlspecialchars($row['tracking_id'] ?? '', ENT_QUOTES);

        if (!empty($row['endorsement_letter'])) {
                $files_html .= "<p>
                  Endorsement Letter: 
                  <span class='file-name'>{$row['endorsement_letter']}</span> 
                  <a href='uploads/{$row['endorsement_letter']}' target='_blank' class='view-btn'>View</a>
                </p>";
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
                    <span class='status-badge status-ongoing'>{$row['status']}</span>
                </div>
                <div data-label='Campus'>" . disp($row['campus_name']) . "</div>
                <div data-label='Department'>" . htmlspecialchars(disp($row['department_name']), ENT_QUOTES) . "</div>
                <div data-label='Action'>
                    <!-- Review Button -->
                    <button type='button' class='review-btn' 
                            data-id='{$row['ip_id']}'
                            data-tracking='{$row['tracking_id']}'
                            data-title='{$row['title']}'
                            data-authors='{$row['authors']}'
                            data-classification='{$row['classification']}'
                            data-campus='" . disp($row['campus_name']) . "'
                            data-department_name='".htmlspecialchars(disp($row['department_name']), ENT_QUOTES)."'
                            data-applicant_name='{$row['applicant_name']}'
                            data-abstract='".htmlspecialchars($row['abstract'] ?? '', ENT_QUOTES)."'
                            data-files='".htmlspecialchars($files_html ?? '', ENT_QUOTES)."'
                            data-haspdf='" . (!empty(trim((string)($row['project_file'] ?? ''))) ? '1' : '0') . "'
                            >
                        <i class='fas fa-eye'></i>
                    </button>
                </div>
            </div>";
        }
    } else {
        echo "<p class='no-data'>No ongoing applications</p>";
    }
    ?>
  </div>
</div>

  <!-- Pagination Controls -->
  <?php if ($total_pages > 1): ?>
  <div class="pagination-container" style="display:flex; justify-content:center; align-items:center; gap:6px; margin-top:20px; flex-wrap:wrap;">

    <?php if ($opage > 1): ?>
      <a href="<?= buildOngoingPageUrl($opage - 1) ?>" class="page-btn">‹ Prev</a>
    <?php endif; ?>

    <?php
      $range = 2;
      $start = max(1, $opage - $range);
      $end = min($total_pages, $opage + $range);

      if ($start > 1) {
          echo '<a href="' . buildOngoingPageUrl(1) . '" class="page-btn">1</a>';
          if ($start > 2) echo '<span class="page-dots">...</span>';
      }

      for ($i = $start; $i <= $end; $i++):
        $active = ($i == $opage) ? 'active' : '';
    ?>
      <a href="<?= buildOngoingPageUrl($i) ?>" class="page-btn <?= $active ?>"><?= $i ?></a>
    <?php endfor; ?>

    <?php
      if ($end < $total_pages) {
          if ($end < $total_pages - 1) echo '<span class="page-dots">...</span>';
          echo '<a href="' . buildOngoingPageUrl($total_pages) . '" class="page-btn">' . $total_pages . '</a>';
      }
    ?>

    <?php if ($opage < $total_pages): ?>
      <a href="<?= buildOngoingPageUrl($opage + 1) ?>" class="page-btn">Next ›</a>
    <?php endif; ?>

    <span style="margin-left:15px; font-size:13px; color:#6b7280;">
      Page <?= $opage ?> of <?= $total_pages ?> (<?= $total_rows ?> total ongoing)
    </span>
  </div>
  <?php endif; ?>

<!-- 🌟 Custom Review Modal -->
<div id="reviewModal" class="modal">
  <div class="modal-backdrop"></div>
  <div class="modal-content modal-lg">
    <div class="modal-header">
      <h2>Review Application</h2>
      <button type="button" class="modal-close">&times;</button>
    </div>

    <div class="modal-body">
      <form method="POST" action="update_status.php" id="ongoingReviewForm">
        <input type="hidden" name="ip_id" id="modal_ip_id_ongoing">
        <input type="hidden" name="tab" value="ongoing">
        <input type="hidden" name="source" id="ongoing_source_url" value="">

        <!-- Details Grid -->
        <div class="details-grid">
          <p><strong>Tracking ID:</strong> <span id="modal_tracking"></span></p>
          <p><strong>Title:</strong> <span id="modal_title"></span></p>
          <p><strong>Authors:</strong> <span id="modal_authors"></span></p>
          <p><strong>Classification:</strong> <span id="modal_classification"></span></p>
          <p><strong>Campus:</strong> <span id="modal_campus"></span></p>
          <p><strong>Department:</strong> <span id="modal_department_name"></span></p>
          <p><strong>Applicant Name:</strong> <span id="modal_applicant_name"></span></p>
        </div>

        <div class="divider"></div>

        <!-- Abstract Section -->
        <div class="abstract-section">
          <p><strong>Abstract:</strong></p>
          <div id="modal_abstract" style="background: #f8f9fa; border: 1px solid #ddd; border-radius: 8px; padding: 12px; max-height: 200px; overflow-y: auto; font-size: 0.9rem; line-height: 1.6; color: #333; white-space: pre-wrap;"></div>
        </div>

        <div class="divider"></div>

        <!-- Uploaded Files -->
        <div id="modal_files" class="file-section">
          <p><strong>Uploaded Files:</strong></p>
          <div id="modal_all_files"></div> 
        </div>

        <div class="divider"></div>

        <!-- PDF Highlight Section -->
        <div class="pdf-highlight-section" style="background-color: #f8f9fa; border-radius: 8px; padding: 15px; border-left: 4px solid #0d6efd; margin-bottom: 15px;">
          <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 10px;">
            <strong style="font-size: 0.95rem;"><i class="fas fa-highlighter" style="margin-right: 8px;"></i> Document Analysis & Highlights</strong>
          </div>
          <p style="font-size: 0.85rem; color: #6c757d; margin-bottom: 12px;">
            View the full document with ML model highlights and add your own revision marks.
          </p>
          <div style="display: flex; gap: 10px;">
            <a id="view_pdf_btn_ongoing" href="#" data-url=""
              onclick="return ongoingDownloadPdf(event)"
              style="flex: 1; text-align: center; background-color: #198754; color: white; padding: 10px; border-radius: 6px; text-decoration: none; font-weight: 600; font-size: 0.9rem;">
              <span id="ongoing_pdf_label"><i class="fas fa-download" style="margin-right: 6px;"></i> Download PDF</span>
            </a>
            <a id="edit_highlights_btn_ongoing" href="#" style="flex: 1; text-align: center; background-color: #0d6efd; color: white; padding: 10px; border-radius: 6px; text-decoration: none; font-weight: 600; font-size: 0.9rem;">
              <i class="fas fa-edit" style="margin-right: 6px;"></i> Edit Highlights
            </a>
          </div>
          <p style="font-size: 0.8rem; color: #6c757d; margin-top: 10px; margin-bottom: 0;">
            <i class="fas fa-info-circle" style="margin-right: 4px;"></i> The highlighted PDF is automatically attached to this review. Use "Edit Highlights" to mark additional sentences for revision.
          </p>
        </div>

        <!-- Remarks Section -->
        <div class="remarks-box">
          <label for="remarks">Remarks:</label>
          <textarea id="remarks" name="remarks" rows="3" placeholder="Enter remarks or feedback here..."></textarea>
          <p style="font-size: 0.8rem; color: #6c757d; margin-top: 8px; margin-bottom: 0;">
            <i class="fas fa-paperclip" style="margin-right: 4px;"></i> The highlighted PDF with ML analysis is automatically included with your remarks.
          </p>
        </div>
        
        <div class="modal-footer">
          <button type="submit" name="new_status" value="Completed" class="approve-btns">Approve</button>
          <button type="submit" name="new_status" value="For Revision" class="disapprove-btns">For Revision</button>
        </div>
      </form>
    </div>
  </div>
</div>

<script>
document.addEventListener("DOMContentLoaded", function() {
  const modal = document.getElementById('reviewModal');
  const closeBtn = modal.querySelector('.modal-close');
  const backdrop = modal.querySelector('.modal-backdrop');
  
  // Use event delegation for ongoing tab buttons
  document.addEventListener('click', function(e) {
    // Check if clicked element is a review button inside ongoing tab
    if (e.target.closest('.review-btn') && e.target.closest('#tab-ongoing')) {
      const button = e.target.closest('.review-btn');
      
      // set id field for ongoing review modal
      document.getElementById('modal_ip_id_ongoing').value = button.dataset.id;
      
      // ---- Set PDF and Edit Highlights links ----
      const ipId = button.dataset.id;

      const pdfBtn = document.getElementById('view_pdf_btn_ongoing');
      ongoingSetPdfLoading(false); // reset tuwing magbubukas
      if (button.dataset.haspdf === '1') {
        pdfBtn.dataset.url = `generate_highlighted_pdf.php?ip_id=${ipId}&t=${Date.now()}`;
        pdfBtn.style.display = '';
      } else {
        pdfBtn.dataset.url = '';
        pdfBtn.style.display = 'none';
      }
      document.getElementById('edit_highlights_btn_ongoing').href = `view_ml_highlights.php?ip_id=${ipId}`;
      
      // ---- Set dynamic source URL with current page and tab ----
      const urlParams = new URLSearchParams(window.location.search);
      const currentPage = urlParams.get('opage') || '1';
      const sourceUrl = `admin_dashboard.php?page=all_applications&tab=ongoing&opage=${currentPage}`;
      document.getElementById('ongoing_source_url').value = sourceUrl;
      
      document.getElementById('modal_tracking').textContent = button.dataset.tracking;
      document.getElementById('modal_title').textContent = button.dataset.title;
      document.getElementById('modal_authors').textContent = button.dataset.authors;
      document.getElementById('modal_classification').textContent = button.dataset.classification;
      document.getElementById('modal_campus').textContent = button.dataset.campus;
      document.getElementById('modal_department_name').textContent = button.dataset.department_name;
      document.getElementById('modal_applicant_name').textContent = button.dataset.applicant_name;
      document.getElementById('modal_abstract').textContent = button.dataset.abstract || '(No abstract provided)';
      
      document.getElementById('modal_all_files').innerHTML = button.dataset.files;

      modal.classList.add('active');
    }
  });

  // Close modal
  closeBtn.addEventListener('click', () => modal.classList.remove('active'));
  backdrop.addEventListener('click', () => modal.classList.remove('active'));
});

let _ongoingPdfDownloading = false;

function ongoingSetPdfLoading(isLoading) {
  _ongoingPdfDownloading = isLoading;
  const btn   = document.getElementById('view_pdf_btn_ongoing');
  const label = document.getElementById('ongoing_pdf_label');
  if (!btn || !label) return;

  if (isLoading) {
    btn.style.opacity = '0.6';
    btn.style.pointerEvents = 'none';
    btn.style.cursor = 'not-allowed';
    label.innerHTML = '<i class="fas fa-spinner fa-spin" style="margin-right: 6px;"></i> Generating PDF...';
  } else {
    btn.style.opacity = '';
    btn.style.pointerEvents = '';
    btn.style.cursor = '';
    label.innerHTML = '<i class="fas fa-download" style="margin-right: 6px;"></i> Download PDF';
  }
}

async function ongoingDownloadPdf(e) {
  e.preventDefault();
  if (_ongoingPdfDownloading) return false;

  const btn = document.getElementById('view_pdf_btn_ongoing');
  const url = btn.dataset.url;
  if (!url) return false;

  ongoingSetPdfLoading(true);
  try {
    const res = await fetch(url);
    if (!res.ok) throw new Error('HTTP ' + res.status);

    const blob = await res.blob();
    if (blob.type && blob.type.includes('text/html')) {
      throw new Error('Server did not return a PDF');
    }

    let filename = 'highlighted.pdf';
    const cd = res.headers.get('Content-Disposition') || '';
    const m = cd.match(/filename\*?=(?:UTF-8'')?"?([^";]+)"?/i);
    if (m) filename = decodeURIComponent(m[1]);

    const blobUrl = URL.createObjectURL(blob);
    const a = document.createElement('a');
    a.href = blobUrl;
    a.download = filename;
    document.body.appendChild(a);
    a.click();
    a.remove();
    setTimeout(() => URL.revokeObjectURL(blobUrl), 1000);
  } catch (err) {
    console.error(err);
    alert('Failed to generate the PDF. Please try again.');
  } finally {
    ongoingSetPdfLoading(false);
  }
  return false;
}

</script>
