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
$ppage = isset($_GET['ppage']) ? max(1, (int)$_GET['ppage']) : 1;

// Build WHERE clause base — Chairperson limited sa sariling campus OR applications without campus but created by users from their campus
$whereBase = "ip.status = 'Pending' AND ip.deleted_at IS NULL";
if ($currentRole === 'Chairperson' && !empty($currentCampusId)) {
    // Show applications where:
    // 1. Application campus matches chairperson's campus, OR
    // 2. Application has no campus but submitter is from chairperson's campus
    $whereBase .= " AND (ip.campus_id = " . (int)$currentCampusId . " 
                    OR (ip.campus_id IS NULL AND submitter.campus_id = " . (int)$currentCampusId . "))";
}

// Count total pending applications
$count_sql = "
  SELECT COUNT(*) as total
  FROM intellectual_properties ip
  LEFT JOIN users submitter ON ip.created_by_user_id = submitter.id
  WHERE $whereBase
";
$count_result = $conn->query($count_sql);
$total_rows = $count_result->fetch_assoc()['total']; 
$total_pages = max(1, (int)ceil($total_rows / $per_page));

// I-clamp kung sobra sa total pages
if ($ppage > $total_pages) $ppage = $total_pages;
$offset = ($ppage - 1) * $per_page;

// -----------------------
// MAIN QUERY (with LIMIT/OFFSET)
// -----------------------
$sql = "
  SELECT ip.*, c.campus_name, d.department_name
  FROM intellectual_properties ip
  LEFT JOIN campuses c ON ip.campus_id = c.campus_id
  LEFT JOIN departments d ON ip.department_id = d.department_id
  LEFT JOIN users submitter ON ip.created_by_user_id = submitter.id
  WHERE $whereBase
  ORDER BY ip.created_at ASC, ip.ip_id ASC
  LIMIT $per_page OFFSET $offset
";
$result = $conn->query($sql);

// Helper para buo-in yung pagination links, keeping existing query params
function buildPendingPageUrl($p) {
    $params = $_GET;
    $params['page'] = 'all_applications'; // siguraduhin nasa tamang page
    $params['ppage'] = $p;
    $params['tab'] = 'pending';
    return 'admin_dashboard.php?' . http_build_query($params);
}
?>

<style>
/* Vertical line separator for pending table */
.table-pending .table-row-card > div:not(:last-child) {
  border-right: 1px solid #ddd;
}

.table-pending .table-header > div:not(:last-child) {
  border-right: 1px solid #ddd;
}
</style>

<div class="table-container table-pending">
  <div class="table-header">
    <div>Title</div>
    <div>Authors</div>
    <div>Classification</div>
    <div>Status</div>
    <div>Campus</div>
    <div>Department</div>
    <div>Action</div>
  </div>

  <div class="table-body">
    <?php if ($result && $result->num_rows > 0): ?>
        <?php while ($row = $result->fetch_assoc()): ?>
            <?php
                $tracking = htmlspecialchars($row['tracking_id'] ?? '', ENT_QUOTES);
                $similarity = (float)($row['similarity_score'] ?? 0);
                $readiness  = (float)($row['readiness_score']  ?? 0);
                $hasPdf = !empty($row['project_file']);

            ?>
            <div class='table-row-card'>
                <div data-label='Title'>
                    <strong><?= $row['title'] ?></strong><br>
                    <small class='tracking-id' onclick='copyToClipboard("<?= $tracking ?>", this)'>
                        <i class="fas fa-copy" style="font-size: 12px;"></i>
                        <?= $row['tracking_id'] ?>
                    </small>
                </div>

                <div data-label='Authors'><?= disp($row['authors']) ?></div>
                <div data-label='Classification'><?= $row['classification'] ?></div>
                <div data-label='Status'>
                    <span class='status-badge status-pending'><?= $row['status'] ?></span>
                </div>
                <div data-label='Campus'><?= disp($row['campus_name']) ?></div>
                <div data-label='Department'><?= disp($row['department_name']) ?></div>

                <div data-label='Action'>
    <!-- Check icon opens modal -->
    <button type="button" class="accept-btn"
        onclick='openApprovalModal(
            <?= json_encode($row['ip_id']) ?>,
            <?= json_encode($similarity) ?>,
            <?= json_encode($readiness) ?>,
            <?= json_encode($hasPdf) ?>
        )'>
        <i class="fas fa-check-circle"></i>
    </button>
    <button type="button" class="delete-btn"
    onclick='deletePendingApp(<?= json_encode($row['ip_id']) ?>, this)'>
    <i class="fas fa-trash"></i>
  </button>
    <?php if (!empty($row['remarks'])): ?>
        <p class="remarks">⚠ <?= $row['remarks'] ?></p>
    <?php endif; ?>
</div>
            </div>
        <?php endwhile; ?>
    <?php else: ?>
        <p class='no-data'>No pending applications</p>
    <?php endif; ?>
  </div>
</div>

  <!-- Pagination Controls -->
  <?php if ($total_pages > 1): ?>
  <div class="pagination-container" style="display:flex; justify-content:center; align-items:center; gap:6px; margin-top:20px; flex-wrap:wrap;">

    <?php if ($ppage > 1): ?>
      <a href="<?= buildPendingPageUrl($ppage - 1) ?>" class="page-btn">‹ Prev</a>
    <?php endif; ?>

    <?php
      $range = 2;
      $start = max(1, $ppage - $range);
      $end = min($total_pages, $ppage + $range);

      if ($start > 1) {
          echo '<a href="' . buildPendingPageUrl(1) . '" class="page-btn">1</a>';
          if ($start > 2) echo '<span class="page-dots">...</span>';
      }

      for ($i = $start; $i <= $end; $i++):
        $active = ($i == $ppage) ? 'active' : '';
    ?>
      <a href="<?= buildPendingPageUrl($i) ?>" class="page-btn <?= $active ?>"><?= $i ?></a>
    <?php endfor; ?>

    <?php
      if ($end < $total_pages) {
          if ($end < $total_pages - 1) echo '<span class="page-dots">...</span>';
          echo '<a href="' . buildPendingPageUrl($total_pages) . '" class="page-btn">' . $total_pages . '</a>';
      }
    ?>

    <?php if ($ppage < $total_pages): ?>
      <a href="<?= buildPendingPageUrl($ppage + 1) ?>" class="page-btn">Next ›</a>
    <?php endif; ?>

    <span style="margin-left:15px; font-size:13px; color:#6b7280;">
      Page <?= $ppage ?> of <?= $total_pages ?> (<?= $total_rows ?> total pending)
    </span>
  </div>
  <?php endif; ?>

<!-- =============================================
     APPROVAL MODAL — AI Analysis Results
     Same layout as add_entry1.php result page
     ============================================= -->
<div id="approvalModal" class="fixed inset-0 z-[9999] flex items-center justify-center bg-black/60 backdrop-blur-sm" style="display:none;">
  <div class="bg-white rounded-2xl shadow-2xl w-full max-w-2xl max-h-[90vh] overflow-y-auto mx-4">

    <!-- Header -->
    <div class="flex items-center justify-between px-6 py-4 border-b border-gray-100">
      <div class="flex items-center gap-3">
        <!-- success checkmark -->
        <svg xmlns="http://www.w3.org/2000/svg" width="28" height="28" fill="#198754" class="bi bi-check-circle-fill" viewBox="0 0 16 16">
          <path d="M16 8A8 8 0 1 1 0 8a8 8 0 0 1 16 0zm-3.97-3.03a.75.75 0 0 0-1.08.022L7.477 9.417 5.384 7.323a.75.75 0 0 0-1.06 1.06L6.97 11.03a.75.75 0 0 0 1.079-.02l3.992-4.99a.75.75 0 0 0-.01-1.05z"/>
        </svg>
        <div>
          <h3 class="text-base font-bold text-gray-800">ITSO Model Analysis Results</h3>
          <p id="modal_tracking_label" class="text-xs text-gray-400 mt-0.5"></p>
        </div>
      </div>
      <button onclick="closeApprovalModal()" class="text-gray-400 hover:text-gray-600 text-2xl leading-none">&times;</button>
    </div>

    <!-- Body -->
    <div class="p-6 space-y-5">

      <!-- Score Cards — same style as add_entry1.php -->
      <div class="grid grid-cols-2 gap-4">

        <!-- Similarity Score Card -->
        <div id="similarity_card" class="rounded-lg p-4" style="border-left: 5px solid #0d6efd; background-color: #f1f7fe;">
          <p class="text-xs font-bold text-gray-500 uppercase mb-1">Semantic Similarity Score</p>
          <p id="modal_similarity_pct" class="text-3xl font-bold text-gray-800">—</p>
          <p class="text-xs text-gray-400 mt-1">Compared against current document archives.</p>
        </div>

        <!-- Readiness Score Card -->
        <div class="rounded-lg p-4" style="border-left: 5px solid #198754; background-color: #f2f9f5;">
          <p class="text-xs font-bold text-gray-500 uppercase mb-1">IP Registration Readiness</p>
          <p id="modal_readiness_pct" class="text-3xl font-bold text-green-600">—</p>

        </div>

      </div>
      <!-- Why this readiness score? -->
        <div id="readiness_factors_section" class="hidden rounded-lg p-4" style="border-left:5px solid #198754; background-color:#f2f9f5;">
        <p class="text-xs font-bold text-gray-500 uppercase mb-2"></p>
        <table class="w-full text-sm">
            <tbody id="readiness_factors_body"></tbody>
        </table>
        <p id="readiness_factors_summary" class="text-xs text-gray-500 mt-2"></p>
        </div>

      <!-- Similarity Report Button (shown only when flagged) -->
      <div id="similarity_report_section" class="hidden">
        <button type="button"
          id="similarity_report_btn"
          onclick="openSimilarityReport()"
          class="w-full font-bold py-3 px-4 rounded-lg text-white transition-all text-sm">
        </button>
        <p id="similarity_report_note" class="text-xs text-center mt-1"></p>
      </div>

      <!-- Download Highlighted PDF Button -->
      <div class="mt-3" id="download_pdf_wrap">
        <a id="download_pdf_btn" href="#" data-url=""
          onclick="return downloadHighlightedPdf(event)"
          class="w-full block text-center bg-green-600 hover:bg-green-700 text-white font-bold py-3 px-6 rounded-lg shadow shadow-green-200 transition-all active:scale-95">
          <span id="download_pdf_label"><i class="fas fa-download mr-2"></i> Download Highlighted PDF</span>
        </a>
        <p class="text-xs text-center text-gray-500 mt-1">PDF includes ML model highlights and similarity analysis</p>
      </div>

      <!-- Proceed Button -->
      <form id="approveForm" method="POST" action="update_status.php">
        <input type="hidden" name="ip_id" id="modal_ip_id_pending">
        <input type="hidden" name="new_status" value="Ongoing">
        <input type="hidden" name="source" id="pending_source_url" value="">
        <button type="submit"
          class="w-full bg-blue-600 hover:bg-blue-700 text-white font-bold py-3 px-6 rounded-lg shadow shadow-blue-200 transition-all active:scale-95 mt-2">
          Proceed to Review
        </button>
      </form>

    </div>
  </div>
</div>

<!-- =============================================
     SIMILARITY REPORT MODAL (inner)
     ============================================= -->
<div id="similarityReportModal" class="fixed inset-0 z-[10000] flex items-center justify-center bg-black/70 backdrop-blur-sm" style="display:none;">
  <div class="bg-white rounded-2xl shadow-2xl w-full max-w-4xl max-h-[90vh] overflow-hidden mx-4 flex flex-col">

    <!-- Header -->
    <div id="report_modal_header" class="px-6 py-4 flex items-center justify-between text-white">
      <h5 id="report_modal_title" class="font-bold text-base"></h5>
      <button onclick="closeSimilarityReport()" class="text-white text-2xl leading-none opacity-80 hover:opacity-100">&times;</button>
    </div>

    <!-- Body -->
    <div class="p-6 overflow-y-auto flex-1">

      <!-- Most similar doc -->
      <div id="report_similar_doc_box" class="rounded-lg p-3 mb-5 text-sm hidden" style="background-color:#fff0f0; border-left:4px solid #dc3545;">
        <strong>⚠️ Most Similar Existing Record:</strong>
        <span id="report_similar_doc_title" class="block mt-1 font-semibold"></span>
      </div>

      <p class="text-xs text-gray-400 mb-4">
        The following sentences from the submitted document are semantically similar to the existing record above.
        Higher percentage means stronger similarity.
      </p>

      <!-- Sentence list -->
      <div id="report_sentences"></div>
      
      <!-- Pagination -->
      <div id="report_pagination"></div>

    </div>

    <div class="px-6 py-4 border-t border-gray-100 flex justify-end">
      <button onclick="closeSimilarityReport()" class="bg-gray-200 hover:bg-gray-300 text-gray-700 font-semibold px-5 py-2 rounded-lg text-sm">Close</button>
    </div>

  </div>
</div>

<script>
// Holds matched sentences for the currently open record
let _matchedSentences   = [];
let _mostSimilarTitle   = '';
let _currentSimScore    = 0;
let _currentPage        = 1;
const _itemsPerPage     = 20; // Show 20 sentences per page

function openApprovalModal(ipId, similarity, readiness, hasPdf) {
    const simScore  = parseFloat(similarity) || 0;
    const readScore = parseFloat(readiness)  || 0;

    // ---- populate basics ----
    document.getElementById('modal_ip_id_pending').value = ipId;
    
    // ---- Set download PDF link with cache busting ----
    // ---- Download PDF button: ipakita lang kung may PDF ----
    const pdfWrap = document.getElementById('download_pdf_wrap');
    const pdfBtn  = document.getElementById('download_pdf_btn');
    setPdfLoading(false); // i-reset tuwing magbubukas ng modal
    if (hasPdf) {
        pdfBtn.dataset.url = `generate_highlighted_pdf.php?ip_id=${ipId}&t=${Date.now()}`;
        pdfWrap.style.display = '';
    } else {
        pdfBtn.dataset.url = '';
        pdfWrap.style.display = 'none';
    }
    
    // ---- Set dynamic source URL with current page and tab ----
    const urlParams = new URLSearchParams(window.location.search);
    const currentPage = urlParams.get('ppage') || '1';
    const sourceUrl = `admin_dashboard.php?page=all_applications&tab=pending&ppage=${currentPage}`;
    document.getElementById('pending_source_url').value = sourceUrl;

    const simPct  = (simScore  * 100).toFixed(1);
    const readPct = (readScore * 100).toFixed(1);

    document.getElementById('modal_similarity_pct').textContent = simPct  + '%';
    document.getElementById('modal_readiness_pct').textContent  = readPct + '%';

    renderReadinessFactors(null);

    // ---- readiness interpretation ----

    // ---- similarity card color ----
    const simCard = document.getElementById('similarity_card');
    if (simScore >= 0.70) {
        simCard.style.borderLeftColor   = '#dc3545';
        simCard.style.backgroundColor   = '#fdf3f4';
        document.getElementById('modal_similarity_pct').className = 'text-3xl font-bold text-red-600';
    } else {
        simCard.style.borderLeftColor   = '#0d6efd';
        simCard.style.backgroundColor   = '#f1f7fe';
        document.getElementById('modal_similarity_pct').className = 'text-3xl font-bold text-gray-800';
    }

    _currentSimScore = simScore;

    // ---- fetch matched sentences from DB ----
    fetch(`fetch_ip_details.php?ip_id=${ipId}`)
        .then(r => r.json())
        .then(data => {
            _matchedSentences = data.matched_sentences || [];
            _mostSimilarTitle = data.most_similar_title || '';

            renderReadinessFactors(data.readiness_factors); 

            document.getElementById('modal_tracking_label').textContent =
                'Tracking ID: ' + (data.tracking_id || '');

            // ---- show/hide similarity report button ----
            const section = document.getElementById('similarity_report_section');
            const btn     = document.getElementById('similarity_report_btn');
            const note    = document.getElementById('similarity_report_note');

            if (simScore >= 0.70 && _matchedSentences.length > 0) {
                btn.textContent  = '🔴 View Similarity Report — ' + _matchedSentences.length + ' flagged sentence' + (_matchedSentences.length > 1 ? 's' : '');
                btn.className    = 'w-full font-bold py-3 px-4 rounded-lg text-white transition-all text-sm bg-red-500 hover:bg-red-600';
                note.textContent = '⚠️ High similarity detected — possible duplicate';
                note.className   = 'text-xs text-center mt-1 text-red-500';
                section.classList.remove('hidden');
            } else if (simScore >= 0.40 && _matchedSentences.length > 0) {
                btn.textContent  = '🟡 View Related Work Report — ' + _matchedSentences.length + ' related sentence' + (_matchedSentences.length > 1 ? 's' : '');
                btn.className    = 'w-full font-bold py-3 px-4 rounded-lg text-white transition-all text-sm bg-yellow-400 hover:bg-yellow-500';
                note.textContent = 'ℹ️ Related existing work detected — not a duplicate';
                note.className   = 'text-xs text-center mt-1 text-yellow-600';
                section.classList.remove('hidden');
            } else {
                section.classList.add('hidden');
            }
        })
        .catch(() => {
            document.getElementById('similarity_report_section').classList.add('hidden');
            renderReadinessFactors(null);  
        });

    document.getElementById('approvalModal').style.display = 'flex';
}

function closeApprovalModal() {
    document.getElementById('approvalModal').style.display = 'none';
}

// ---- Open inner similarity report modal ----
function openSimilarityReport() {
    const header = document.getElementById('report_modal_header');
    const title  = document.getElementById('report_modal_title');

    if (_currentSimScore >= 0.70) {
        header.style.backgroundColor = '#dc3545';
        title.textContent = '🔴 Similarity Report — ' + (_currentSimScore * 100).toFixed(1) + '% Match';
    } else {
        header.style.backgroundColor = '#ffc107';
        title.textContent = '🟡 Related Work Report — ' + (_currentSimScore * 100).toFixed(1) + '% Match';
    }

    // Most similar doc
    const docBox   = document.getElementById('report_similar_doc_box');
    const docTitle = document.getElementById('report_similar_doc_title');
    if (_mostSimilarTitle) {
        docTitle.textContent = _mostSimilarTitle;
        docBox.classList.remove('hidden');
    } else {
        docBox.classList.add('hidden');
    }

    // Reset to first page
    _currentPage = 1;
    renderSentences();

    document.getElementById('similarityReportModal').style.display = 'flex';
}

// ---- Render sentences with pagination ----
function renderSentences() {
    const container = document.getElementById('report_sentences');
    const totalPages = Math.ceil(_matchedSentences.length / _itemsPerPage);
    
    // Calculate range
    const startIdx = (_currentPage - 1) * _itemsPerPage;
    const endIdx = Math.min(startIdx + _itemsPerPage, _matchedSentences.length);
    
    // Build HTML for current page sentences
    let html = '';
    for (let i = startIdx; i < endIdx; i++) {
        const match = _matchedSentences[i];
        const pct = (match.score * 100).toFixed(1);
        html += `
        <div class="rounded-lg mb-4 overflow-hidden border border-red-200">
          <div class="flex justify-between items-center px-4 py-2 text-sm font-bold" style="background-color:#fff0f0;">
            <span class="text-red-500">Sentence ${i + 1} of ${_matchedSentences.length}</span>
            <span class="bg-red-500 text-white text-xs px-2 py-0.5 rounded-full">${pct}%</span>
          </div>
          <div class="grid grid-cols-2 gap-0">
            <div class="p-4 text-sm" style="background-color:#fff8e1; border-left:4px solid #ffc107;">
              <p class="text-xs font-bold text-yellow-600 mb-2">📄 Submitted Document</p>
              <p class="text-gray-700">${escHtml(match.submitted)}</p>
            </div>
            <div class="p-4 text-sm border-l" style="background-color:#fdf0f0; border-left:4px solid #dc3545;">
              <p class="text-xs font-bold text-red-500 mb-2">📁 ${escHtml(_mostSimilarTitle || 'Existing Record')}</p>
              <p class="text-gray-700">${escHtml(match.reference)}</p>
            </div>
          </div>
        </div>`;
    }
    
    container.innerHTML = html;
    
    // Render pagination controls
    renderPagination(totalPages);
}

// ---- Render pagination controls ----
function renderPagination(totalPages) {
    const paginationContainer = document.getElementById('report_pagination');
    if (!paginationContainer) return;
    
    if (totalPages <= 1) {
        paginationContainer.innerHTML = '';
        return;
    }
    
    let html = `
        <div class="flex items-center justify-between mt-4 pt-4 border-t">
            <div class="text-sm text-gray-600">
                Showing ${(_currentPage - 1) * _itemsPerPage + 1} - ${Math.min(_currentPage * _itemsPerPage, _matchedSentences.length)} of ${_matchedSentences.length} sentences
            </div>
            <div class="flex gap-2">
    `;
    
    // Previous button
    if (_currentPage > 1) {
        html += `<button onclick="changePage(${_currentPage - 1})" class="px-3 py-1 bg-gray-200 hover:bg-gray-300 rounded text-sm">← Previous</button>`;
    } else {
        html += `<button disabled class="px-3 py-1 bg-gray-100 text-gray-400 rounded text-sm cursor-not-allowed">← Previous</button>`;
    }
    
    // Page numbers (show max 5 pages)
    const maxVisible = 5;
    let startPage = Math.max(1, _currentPage - Math.floor(maxVisible / 2));
    let endPage = Math.min(totalPages, startPage + maxVisible - 1);
    
    if (endPage - startPage < maxVisible - 1) {
        startPage = Math.max(1, endPage - maxVisible + 1);
    }
    
    if (startPage > 1) {
        html += `<button onclick="changePage(1)" class="px-3 py-1 bg-gray-200 hover:bg-gray-300 rounded text-sm">1</button>`;
        if (startPage > 2) {
            html += `<span class="px-2 text-gray-400">...</span>`;
        }
    }
    
    for (let i = startPage; i <= endPage; i++) {
        if (i === _currentPage) {
            html += `<button class="px-3 py-1 bg-blue-600 text-white rounded text-sm font-bold">${i}</button>`;
        } else {
            html += `<button onclick="changePage(${i})" class="px-3 py-1 bg-gray-200 hover:bg-gray-300 rounded text-sm">${i}</button>`;
        }
    }
    
    if (endPage < totalPages) {
        if (endPage < totalPages - 1) {
            html += `<span class="px-2 text-gray-400">...</span>`;
        }
        html += `<button onclick="changePage(${totalPages})" class="px-3 py-1 bg-gray-200 hover:bg-gray-300 rounded text-sm">${totalPages}</button>`;
    }
    
    // Next button
    if (_currentPage < totalPages) {
        html += `<button onclick="changePage(${_currentPage + 1})" class="px-3 py-1 bg-gray-200 hover:bg-gray-300 rounded text-sm">Next →</button>`;
    } else {
        html += `<button disabled class="px-3 py-1 bg-gray-100 text-gray-400 rounded text-sm cursor-not-allowed">Next →</button>`;
    }
    
    html += `
            </div>
        </div>
    `;
    
    paginationContainer.innerHTML = html;
}

// ---- Change page ----
function changePage(page) {
    _currentPage = page;
    renderSentences();
    // Scroll to top of modal content
    document.querySelector('#similarityReportModal .overflow-y-auto').scrollTop = 0;
}

function closeSimilarityReport() {
    document.getElementById('similarityReportModal').style.display = 'none';
}

function escHtml(str) {
    return String(str)
        .replace(/&/g,'&amp;')
        .replace(/</g,'&lt;')
        .replace(/>/g,'&gt;')
        .replace(/"/g,'&quot;');
}

function copyToClipboard(text, el) {
    navigator.clipboard.writeText(text).then(() => {
        el.innerHTML = 'Copied!';
        setTimeout(() => { el.innerHTML = text; }, 1000);
    });
}

window.addEventListener('click', function(e) {
    if (e.target === document.getElementById('approvalModal'))        closeApprovalModal();
    if (e.target === document.getElementById('similarityReportModal')) closeSimilarityReport();
});

let _pdfDownloading = false;

function setPdfLoading(isLoading) {
    _pdfDownloading = isLoading;
    const btn   = document.getElementById('download_pdf_btn');
    const label = document.getElementById('download_pdf_label');
    if (!btn || !label) return;

    if (isLoading) {
        btn.classList.add('opacity-60', 'cursor-not-allowed', 'pointer-events-none');
        btn.setAttribute('aria-disabled', 'true');
        label.innerHTML = '<i class="fas fa-spinner fa-spin mr-2"></i> Generating PDF...';
    } else {
        btn.classList.remove('opacity-60', 'cursor-not-allowed', 'pointer-events-none');
        btn.removeAttribute('aria-disabled');
        label.innerHTML = '<i class="fas fa-download mr-2"></i> Download Highlighted PDF';
    }
}

async function downloadHighlightedPdf(e) {
    e.preventDefault();
    if (_pdfDownloading) return false;

    const btn = document.getElementById('download_pdf_btn');
    const url = btn.dataset.url;
    if (!url) return false;

    setPdfLoading(true);
    try {
        const res = await fetch(url);
        if (!res.ok) throw new Error('HTTP ' + res.status);

        const blob = await res.blob();
        if (blob.type && blob.type.includes('text/html')) {
            throw new Error('Server did not return a PDF');
        }

        // kunin ang filename mula sa header, kung wala, default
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
        setPdfLoading(false);
    }
    return false;
}

function renderReadinessFactors(rf) {
    const section = document.getElementById('readiness_factors_section');
    const body    = document.getElementById('readiness_factors_body');
    const summary = document.getElementById('readiness_factors_summary');

    if (!rf || !Array.isArray(rf.factors) || rf.factors.length === 0) {
        section.classList.add('hidden');
        body.innerHTML = '';
        summary.textContent = '';
        return;
    }

    let html = `
      <tr>
        <td class="py-1">Baseline (average prediction)</td>
        <td class="py-1 text-right">${Number(rf.baseline).toFixed(1)}%</td>
      </tr>`;

    rf.factors.forEach(f => {
        const imp = Number(f.impact) || 0;
        const cls = imp >= 0 ? 'text-green-600' : 'text-red-600';
        html += `
      <tr>
        <td class="py-1">${escHtml(f.label)} <span class="text-gray-400">(${escHtml(f.value_display)})</span></td>
        <td class="py-1 text-right font-bold ${cls}">${imp >= 0 ? '+' : ''}${imp.toFixed(1)} pts</td>
      </tr>`;
    });

    if (Math.abs(Number(rf.adjustment) || 0) >= 0.05) {
        html += `
      <tr>
        <td class="py-1">Adjusted to valid range (0–100%)</td>
        <td class="py-1 text-right">${Number(rf.adjustment).toFixed(1)} pts</td>
      </tr>`;
    }

    html += `
      <tr class="font-bold border-t border-green-200">
        <td class="py-1">Readiness score</td>
        <td class="py-1 text-right">${Number(rf.final).toFixed(1)}%</td>
      </tr>`;

    body.innerHTML = html;
    summary.textContent = rf.summary || '';
    section.classList.remove('hidden');
}
</script>