<!DOCTYPE html>
<html lang="en">
<head>

<script src="assets/libs/tailwind/tailwind.min.js"></script>
<style>
.tab-content {
  transition: opacity 0.3s ease-in-out;
}
.hidden {
  display: none;
}

.tab-button {
  transition: all 0.3s ease-in-out;
}
.tab-button.active {
  background-color: #0051ff8a;
  color: #fff;
}

@supports (-webkit-clip-path: polygon(0 0, 0 100%, 100% 100%, 100% 0)) or (clip-path: polygon(0 0, 0 100%, 100% 100%, 100% 0)) {
  .arrow-tabs {
    display: flex;
    overflow-x: auto;
    width: 100%;
    justify-content: center;
  }

  .arrow-tab {
    position: relative;
    padding: 14px 40px;
    text-align: center;
    color: #333;
    font-weight: 600;
    transition: all 0.3s ease;
    cursor: pointer;
    user-select: none;
    min-width: 150px;
    background-color: #fff;
    outline: 2px solid #3D6157;
    outline-offset: -2px;
    border: none;
    -webkit-clip-path: polygon(0% 0%, 84% 0%, 100% 50%, 84% 100%, 0% 100%, 16% 50%);
    clip-path: polygon(0% 0%, 84% 0%, 100% 50%, 84% 100%, 0% 100%, 16% 50%);
    margin-right: -20px;
  }

  .arrow-tab::before {
    content: "";
    position: absolute;
    inset: 0;
    border: 2px solid #3D6157;
    clip-path: inherit;
    pointer-events: none;
    border-radius: inherit;
  }

  .arrow-tab:hover {
    background-color: #f3f3f3;
    box-shadow: 0 0 6px rgba(61, 97, 87, 0.4);
  }

  .arrow-tab:nth-child(1):hover {
    background-color: #3D6157;
    box-shadow: 0 0 8px rgba(61, 97, 87, 0.6);
  }

  .arrow-tab:nth-child(2):hover {
    background-color: #7BA094; 
    box-shadow: 0 0 8px rgba(123, 160, 148, 0.6);
  }

  .arrow-tab:nth-child(3):hover {
    background-color: #28453D;
    box-shadow: 0 0 8px rgba(40, 69, 61, 0.8);
  }

  .arrow-tab.active {
    background-color: #28453D;
    color: #fff;
    border-color: #28453D;
    box-shadow: 0 6px 10px rgba(40, 69, 61, 0.4);
  }

  .arrow-tab:first-child {
    border-radius: 10px 0 0 10px;
    -webkit-clip-path: polygon(0% 0%, 84% 0%, 100% 50%, 84% 100%, 0% 100%);
    clip-path: polygon(0% 0%, 84% 0%, 100% 50%, 84% 100%, 0% 100%);
  }

  .arrow-tab:last-child {
    border-radius: 0 10px 10px 0;
    -webkit-clip-path: polygon(0% 0%, 100% 0%, 100% 100%, 0% 100%, 16% 50%);
    clip-path: polygon(0% 0%, 100% 0%, 100% 100%, 0% 100%, 16% 50%);
    margin-right: 0;
  }
}

.notif-modal-overlay {
  display: none;
  position: fixed;
  inset: 0;
  background: rgba(0, 0, 0, 0.5);
  z-index: 999;
  justify-content: center;
  align-items: center;
}

.notif-modal {
  background: #ffffff;
  border-radius: 14px;
  box-shadow: 0 10px 30px rgba(0,0,0,0.25);
  width: 95%;
  max-width: 1500px;
  padding: 25px 35px 30px;
  color: #1f2937;
  position: relative;
  animation: popIn 0.3s ease;
}

@keyframes popIn {
  from { opacity: 0; transform: scale(0.95); }
  to { opacity: 1; transform: scale(1); }
}

.notif-modal-header {
  display: flex;
  align-items: center;
  gap: 10px;
  border-bottom: 2px solid #f3f4f6;
  padding-bottom: 15px;
  margin-bottom: 15px;
}

.notif-modal-header i {
  font-size: 22px;
  color: #28453D;
}

.notif-modal-header h2 {
  font-size: 20px;
  font-weight: 700;
  color: #1f2937;
  margin: 0;
}

.notif-modal-body {
  height: 520px;
  display: flex;
  flex-direction: column;
}

#notifTableWrapper {
  flex: 1;
  overflow-y: auto;       
  min-height: 0;         
}

#notifPagination {
  flex-shrink: 0;
  margin-top: 14px;
  padding-top: 10px;
  border-top: 1px solid #f3f4f6;
}

.notif-modal-body h3 {
  font-size: 15px;
  font-weight: 700;
  color: #28453D;
  margin: 20px 0 10px;
  padding: 10px 14px;
  background: #eef2f0;
  border-left: 4px solid #28453D;
  border-radius: 6px;
  display: flex;
  align-items: center;
  gap: 8px;
}

.notif-modal-body h3:first-child {
  margin-top: 0;
}

.notif-table {
  width: 100%;
  border-collapse: collapse;
  font-size: 15px;
}

.notif-table th {
  background: #f3f4f6;
  color: #374151;
  text-align: left;
  padding: 12px 10px;
  font-weight: 700;
  border-right: 2px solid #e5e7eb;
}

.notif-table th:first-child { border-radius: 8px 0 0 8px; }
.notif-table th:last-child { border-radius: 0 8px 8px 0; }

.notif-table td {
  padding: 12px 10px;
  border-bottom: 1px solid #e9e7e7;
  border-right: 2px solid #e9e7e7;
}

.notif-table tr:hover td {
  background: #f9fafb;
}

.notif-badge {
  font-weight: 700;
  padding: 4px 10px;
  border-radius: 20px;
  font-size: 13px;
  display: inline-block;
}

.notif-badge.warning {
  background: #fef3c7;
  color: #92400e;
}

.notif-badge.danger {
  background: #fee2e2;
  color: #b91c1c;
}

.notif-empty {
  color: #9ca3af;
  font-size: 14px;
  padding: 10px 0 20px;
}

.notif-close-btn {
  position: absolute;
  top: 18px;
  right: 20px;
  font-size: 1.6rem;
  line-height: 1;
  color: #9ca3af;
  cursor: pointer;
  border: none;
  background: none;
  transition: color 0.2s ease;
}

.notif-close-btn:hover {
  color: #374151;
}

.notif-tracking {
  cursor: pointer;
  color: #28453D;
  font-weight: 600;
  display: inline-flex;
  align-items: center;
  gap: 5px;
  transition: color 0.2s ease;
}

.notif-tracking:hover {
  color: #16a34a;
  text-decoration: underline;
}

.notif-tracking i {
  opacity: 0.6;
}

#scrollTopBtn {
  display: none;
  position: fixed;
  bottom: 90px;
  right: 20px;
  z-index: 99999;
  color: black;
  border: solid 1px;
  padding: 12px 14px;
  border-radius: 50%;
  cursor: pointer;
  font-size: 16px;
  box-shadow: 0 4px 8px rgba(0,0,0,0.3);
  transition: opacity 0.3s ease, transform 0.2s ease;
}
#scrollTopBtn:hover {
  background-color: #28453D;
  color: white;
  transform: scale(1.1);
}

#modal_similarity_circle,
#modal_readiness_circle {
  transition: stroke-dashoffset 1s ease;
  transform: rotate(-90deg);
  transform-origin: center;
}

#modal_similarity_text_circle,
#modal_readiness_text_circle {
  font-size: 0.9em;
  font-weight: 700;
  fill: #111827;
}

.pagination-container {
  display: flex;
  justify-content: center;
  align-items: center;
  gap: 6px;
  margin-top: 20px;
  flex-wrap: wrap;
}

.page-btn {
  padding: 8px 14px;
  border: 1px solid #d1d5db;
  border-radius: 6px;
  color: #28453D;
  text-decoration: none;
  font-size: 13px;
  font-weight: 500;
  transition: all 0.2s ease;
  background: #fff;
}

.page-btn:hover {
  background: #28453D;
  color: #fff;
  border-color: #28453D;
}

.page-btn.active {
  background: #28453D;
  color: #fff;
  border-color: #28453D;
  font-weight: 600;
}

.page-dots {
  padding: 0 4px;
  color: #9ca3af;
}

.table-header, .table-body .table-row-card {
  display: grid;
  grid-template-columns: repeat(8, 1fr);
  text-align: center;
  align-items: center;
}

.table-pending .table-header,
.table-pending .table-row-card {
  display: grid;
  grid-template-columns: 1.5fr 1.0fr 1fr 0.1fr 1fr 1.2fr 0.8fr;
  text-align: center;
  align-items: center;
}

.table-ongoing .table-header,
.table-ongoing .table-row-card {
  display: grid;
  grid-template-columns: 1fr 1fr 0.6fr 0.5fr 1fr 1fr 0.5fr;
  text-align: center;
  align-items: center;
}

.table-completed .table-header,
.table-completed .table-row-card {
  grid-template-columns: 1.5fr 1.3fr 0.8fr 0.7fr 1fr 0.8fr 0.8fr 0.6fr;
}

.notif-tab-buttons {
  display: flex;
  gap: 12px;
  margin-bottom: 18px;
}

.notif-tab-btn {
  position: relative;
  flex: 1;
  padding: 12px 20px;
  border: 2px solid #28453D;
  border-radius: 10px;
  background: #fff;
  color: #28453D;
  font-weight: 700;
  font-size: 14px;
  cursor: pointer;
  transition: all 0.2s ease;
  display: flex;
  align-items: center;
  justify-content: center;
  gap: 8px;
}

.notif-tab-btn:hover {
  background: #eef2f0;
}

.notif-tab-btn.active {
  background: #28453D;
  color: #fff;
  box-shadow: 0 4px 8px rgba(40, 69, 61, 0.3);
}

.notif-tab-count {
  position: absolute;
  top: -9px;
  right: 10px;
  background: #dc2626;
  color: #fff;
  font-size: 11px;
  font-weight: 700;
  min-width: 20px;
  height: 20px;
  border-radius: 50%;
  display: inline-flex;
  align-items: center;
  justify-content: center;
  padding: 0 4px;
  box-shadow: 0 0 0 2px #fff;
}

</style>
</head>
<body>

 <div class="search-notif-container">
        <!-- Search Bar -->
        <div class="search-box" data-tour="rev-search">
            <input type="text" placeholder="Search here">
            <i class="fas fa-search"></i>
        </div> 

        <!-- Notification Bell -->
        <div class="notif-bell" data-tour="rev-bell">
            <button onclick="document.getElementById('notifModal').style.display='flex'">
                <i class="fa-solid fa-triangle-exclamation"></i>
                <?php if ($notif_count > 0): ?>
                    <span class="notif-count"><?= $notif_count ?></span>
                <?php endif; ?>
            </button>
        </div>
</div>

<!-- Notification Modal -->
<div id="notifModal" class="notif-modal-overlay">
  <div class="notif-modal">
    <button class="notif-close-btn" onclick="document.getElementById('notifModal').style.display='none'">&times;</button>

    <div class="notif-modal-header">
      <i class="fa-solid fa-triangle-exclamation"></i>
      <h2>Notifications</h2>
    </div>

    <!-- Tab Buttons -->
    <div class="notif-tab-buttons">
      <button type="button" class="notif-tab-btn active" onclick="showNotifTab('upcoming', this)">
        <i class="fa-regular fa-clock"></i> Upcoming Expirations
        <?php if (count($upcoming_notifications) > 0): ?>
          <span class="notif-tab-count"><?= count($upcoming_notifications) ?></span>
        <?php endif; ?>
      </button>
      <button type="button" class="notif-tab-btn" onclick="showNotifTab('expired', this)">
        <i class="fa-regular fa-circle-xmark"></i> Expired Applications
        <?php if (count($expired_notifications) > 0): ?>
          <span class="notif-tab-count"><?= count($expired_notifications) ?></span>
        <?php endif; ?>
      </button>
    </div>

    <div class="notif-modal-body">
      <div id="notifTableWrapper"></div>
      <div id="notifPagination" class="pagination-container"></div>
    </div>

  </div>
</div>

<!-- Table Section -->
    <div class="recentEntry">
      

        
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

<!-- Section Header -->

<!-- Tab Buttons -->
<div class="arrow-tabs mt-10" data-tour="rev-tabs">
  <div class="arrow-tab active" onclick="showTab('tab-pending', this)">Pending</div>
  <div class="arrow-tab" onclick="showTab('tab-ongoing', this)">Ongoing</div>
  <div class="arrow-tab" onclick="showTab('tab-completed', this)">Completed</div>
</div>

<!-- Tab Content -->
<div class="tab-content mt-4" id="tab-pending" style="display: block;">
  <?php include 'table_pending.php'; ?>
</div>

<div class="tab-content mt-4" id="tab-ongoing" style="display: none;">
  <?php include 'table_ongoing.php'; ?>
</div>

<div class="tab-content mt-4" id="tab-completed" style="display: none;">
  <?php include 'table_completed.php'; ?>
</div>

<!-- Scroll to Top Button -->
<button id="scrollTopBtn" title="Go to top">
  <i class="fas fa-arrow-up"></i>
</button>
    </div>


<!-- Custom Delete Confirmation Modal (Chairperson) -->
<div id="chairDeleteModal" style="display:none; position:fixed; inset:0; background: rgba(0,0,0,0.6); z-index: 9999; align-items:center; justify-content:center;">
  <div class="modal-content" style="max-width: 420px; background: #fff; border-radius: 12px; padding: 30px; text-align: center; border-top: 5px solid #ef4444;">

    <div style="width: 60px; height: 60px; background: #fee2e2; border-radius: 50%; display: flex; align-items: center; justify-content: center; margin: 0 auto 20px;">
      <i class="fas fa-trash" style="font-size: 30px; color: #dc2626;"></i>
    </div>

    <h3 style="margin: 0 0 10px; color: #1f2937; font-family: 'Inter', sans-serif;">Move to Trash?</h3>

    <p style="color: #6b7280; font-size: 14px; margin-bottom: 5px; line-height: 1.5;">
      You are about to delete:
    </p>

    <p id="chairDeleteAppName" style="color: #28453D; font-weight: 600; font-size: 15px; margin-bottom: 15px; background: #f3f4f6; padding: 10px; border-radius: 6px; word-break: break-word;">
      "Application Title Here"
    </p>

    <p style="color: #9ca3af; font-size: 12px; margin-bottom: 25px;">
      <i class="fas fa-clock" style="vertical-align: middle;"></i>
      It will be permanently deleted after 30 days.
    </p>

    <div style="display: flex; gap: 10px;">
      <button onclick="closeChairDeleteModal()" style="flex: 1; padding: 12px 10px; background: #f3f4f6; color: #374151; border: none; border-radius: 8px; cursor: pointer; font-weight: 600; font-size: 14px;">
        Cancel
      </button>
      <button id="confirmChairDeleteBtn" style="flex: 1; padding: 12px 10px; background: #dc2626; color: #fff; border: none; border-radius: 8px; cursor: pointer; font-weight: 600; font-size: 14px;">
        Delete
      </button>
    </div>

  </div>
</div>

<script src="assets/libs/chart.js/chart.umd.min.js"></script>
<script>
let globalFilterTables = null;
let currentTabType = 'pending';
const tabIdToType = { 'tab-pending': 'pending', 'tab-ongoing': 'ongoing', 'tab-completed': 'completed' };

function disp(val) {
  if (val === null || val === undefined || val === '' || val === 'null') return '-';
  return val;
}

function escAttr(str) {
  if (str === null || str === undefined) return '';
  return String(str)
    .replace(/&/g, '&amp;')
    .replace(/"/g, '&quot;')
    .replace(/'/g, '&#39;')
    .replace(/</g, '&lt;')
    .replace(/>/g, '&gt;');
}

document.addEventListener("DOMContentLoaded", () => {
  // ===== SEARCH FUNCTIONALITY =====
  const searchInput = document.querySelector(".search-box input");
  let searchDebounce = null;

  function filterTables() {
    clearTimeout(searchDebounce);
    const query = searchInput.value.trim();

    searchDebounce = setTimeout(() => {
      if (query.length === 0) {
        location.reload();
        return;
      }
      searchAllApplications(query);
    }, 300);
  }

  function reapplyCurrentSearch() {
    const query = searchInput.value.trim();
    if (query.length > 0) {
      searchAllApplications(query);
    }
  }

async function searchAllApplications(query) {
  try {
    const res = await fetch(`admin_includes/search_applications.php?type=all&q=${encodeURIComponent(query)}&t=${Date.now()}`);
    const data = await res.json();
    renderGlobalSearchResults(data);
  } catch (err) {
    console.error('Search error:', err);
  }
}

function renderGlobalSearchResults(data) {
  const grouped = { pending: [], ongoing: [], completed: [] };
  (data || []).forEach(row => {
    if (grouped[row.tab]) grouped[row.tab].push(row);
  });

  let targetTab = null;
  if (grouped.pending.length > 0) targetTab = 'tab-pending';
  else if (grouped.ongoing.length > 0) targetTab = 'tab-ongoing';
  else if (grouped.completed.length > 0) targetTab = 'tab-completed';

  ['pending', 'ongoing', 'completed'].forEach(type => {
    const tabEl = document.getElementById('tab-' + type);
    if (!tabEl) return;
    renderSearchResults(tabEl, type, grouped[type]);
  });

  if (targetTab) {
    const btn = document.querySelector(`.arrow-tab[onclick*="${targetTab}"]`);
    if (btn) {
      showTab(targetTab, btn);
      document.querySelectorAll('.arrow-tab').forEach(t => t.classList.remove('active'));
      btn.classList.add('active');
    }
  } else {
    const activeTabEl = document.getElementById(
      'tab-' + currentTabType
    );
    if (activeTabEl) {
      const tableBody = activeTabEl.querySelector('.table-body');
      if (tableBody) tableBody.innerHTML = `<p class="no-data">No results found.</p>`;
    }
  }
}

function renderSearchResults(tabEl, type, data) {
  const tableBody = tabEl.querySelector('.table-body');
  if (!tableBody) return;

  const pagination = tabEl.querySelector('.pagination-container');
  if (pagination) pagination.style.display = 'none';

  if (!data || data.length === 0) {
    tableBody.innerHTML = `<p class="no-data">No results found in this tab.</p>`;
    return;
  }

  let newHTML = '';
  data.forEach(row => {
    newHTML += buildRowCard(type, row);
  });
  tableBody.innerHTML = newHTML;

  if (type === 'ongoing') {
    attachReviewButtonListeners();
  }
}

  function buildRowCard(type, row) {
    const tracking = row.tracking_id || '';

    if (type === 'pending') {
      const similarity = parseFloat(row.similarity_score) || 0;
      const readiness = parseFloat(row.readiness_score) || 0;
      const hasPdf = !!row.project_file;
      return `
        <div class="table-row-card">
          <div data-label="Title">
            <strong>${row.title}</strong><br>
            <small class="tracking-id" onclick="copyToClipboard('${tracking}', this)">
              <i class="fas fa-copy" style="font-size: 12px;"></i>
              ${tracking}
            </small>
          </div>
          <div data-label="Authors">${escAttr(row.authors || '-')}</div>
          <div data-label="Classification">${row.classification}</div>
          <div data-label="Status"><span class="status-badge status-pending">${row.status}</span></div>
          <div data-label="Campus">${disp(row.campus_name)}</div>
          <div data-label="Department">${disp(row.department_name)}</div>
          <div data-label="Action">
            <button type="button" class="accept-btn" onclick='openApprovalModal(${row.ip_id}, ${similarity}, ${readiness}, ${hasPdf})'>
              <i class="fas fa-check-circle"></i>
            </button>
            <button type="button" class="delete-btn" onclick='deletePendingApp(${row.ip_id}, this)'>
              <i class="fas fa-trash"></i>
            </button>
            ${row.remarks ? `<p class="remarks">⚠ ${row.remarks}</p>` : ''}
          </div>
        </div>`;
    }

    if (type === 'ongoing') {
      return `
        <div class="table-row-card">
          <div data-label="Title">
            <strong>${row.title}</strong><br>
            <small class="tracking-id" onclick="copyToClipboard('${tracking}', this)">
              <i class="fas fa-copy" style="font-size: 12px;"></i>
              ${tracking}
            </small>
          </div>
          <div data-label="Authors">${escAttr(row.authors || '-')}</div>
          <div data-label="Classification">${row.classification}</div>
          <div data-label="Status"><span class="status-badge status-ongoing">${row.status}</span></div>
          <div data-label="Campus">${disp(row.campus_name)}</div>
          <div data-label="Department">${disp(row.department_name)}</div>
          <div data-label="Action">
            <button type="button" class="review-btn"
              data-id="${row.ip_id}"
              data-tracking="${tracking}"
              data-title="${escAttr(row.title)}"
              data-authors="${escAttr(row.authors)}"
              data-email="${escAttr(row.email)}"
              data-classification="${escAttr(row.classification)}"
              data-campus="${escAttr(disp(row.campus_name))}"
              data-department_name="${escAttr(disp(row.department_name))}"
              data-applicant_name="${escAttr(row.applicant_name)}"
              data-files="${escAttr(row.files_html)}">
              <i class="fas fa-eye"></i>
            </button>
          </div>
        </div>`;
    }

    if (type === 'completed') {
      return `
        <div class="table-row-card">
          <div data-label="Title">
            <strong>${row.title}</strong><br>
            <small class="tracking-id" onclick="copyToClipboard('${tracking}', this)">
              <i class="fas fa-copy" style="font-size: 12px;"></i>
              ${tracking}
            </small>
          </div>
          <div data-label="Authors">${escAttr(row.authors || '-')}</div>
          <div data-label="Classification">${row.classification}</div>
          <div data-label="Status"><span class="status-badge status-completed">${row.status}</span></div>
          <div data-label="Campus">${disp(row.campus_name)}</div>
          <div data-label="Date Submitted to IPOPHIL">${row.date_submitted_to_ipophil}</div>
          <div data-label="Expiration Date" class="${row.expiration_class}">${row.expiration_date}</div>
          <div data-label="Action">
            <button type="button" class="review-btn" 
              data-id="${row.ip_id}"
              data-tracking="${tracking}"
              data-title="${escAttr(row.title)}"
              data-authors="${escAttr(row.authors)}"
              data-classification="${escAttr(row.classification)}"
              data-campus="${escAttr(disp(row.campus_name))}"
              data-department_name="${escAttr(disp(row.department_name))}"
              data-itso_date="${row.date_submitted_to_itso}"
              data-ipophil_date="${row.date_submitted_to_ipophil}"
              data-expiration="${row.expiration_date}"
              data-abstract="${escAttr(row.abstract)}"
              data-files="${escAttr(row.files_html || '')}"
              title="View Details">
              <i class="fas fa-eye"></i>
            </button>
            <button onclick="openIPOPHILModal(${row.ip_id}, '${row.date_submitted_to_ipophil_raw || ''}')"
              title="${row.date_submitted_to_ipophil_raw ? 'Update Date' : 'Add Date'}"
              style="background:none; border:none; cursor:pointer; font-size:18px;">
              <i class="fas fa-edit"></i>
            </button>
          </div>
        </div>`;
    }

    return '';
  }

  function attachReviewButtonListeners() {
    const modal = document.getElementById('reviewModal');
    if (!modal) return;

    document.querySelectorAll('.review-btn').forEach(button => {
      button.replaceWith(button.cloneNode(true));
    });

    document.querySelectorAll('.review-btn').forEach(button => {
      button.addEventListener('click', () => {
        document.getElementById('modal_ip_id_ongoing').value = button.dataset.id;
        document.getElementById('modal_tracking').textContent = button.dataset.tracking;
        document.getElementById('modal_title').textContent = button.dataset.title;
        document.getElementById('modal_authors').textContent = button.dataset.authors;
        document.getElementById('modal_email').textContent = button.dataset.email;
        document.getElementById('modal_classification').textContent = button.dataset.classification;
        document.getElementById('modal_campus').textContent = button.dataset.campus;
        document.getElementById('modal_department_name').textContent = button.dataset.department_name;
        document.getElementById('modal_applicant_name').textContent = button.dataset.applicant_name;
        document.getElementById('modal_all_files').innerHTML = button.dataset.files;
        modal.classList.add('active');
      });
    });
  }

  globalFilterTables = reapplyCurrentSearch;

  if (searchInput) {
    searchInput.addEventListener("input", filterTables);
  }

  // ===== SCROLL TO TOP BUTTON =====
  const scrollTopBtn = document.getElementById("scrollTopBtn");

  window.addEventListener("scroll", () => {
    if (window.scrollY > 20) {
      scrollTopBtn.style.display = "block";
    } else {
      scrollTopBtn.style.display = "none";
    }
  });

  scrollTopBtn.addEventListener("click", () => {
    window.scrollTo({
      top: 0,
      behavior: "smooth"
    });
  });

  // ===== RESTORE ACTIVE TAB BASED ON URL PARAM =====
  const urlParams = new URLSearchParams(window.location.search);
  const activeTab = urlParams.get('tab');

  if (activeTab) {
    const tabMap = {
      'pending': 'tab-pending',
      'ongoing': 'tab-ongoing',
      'completed': 'tab-completed'
    };

    const targetTabId = tabMap[activeTab];
    const targetButton = document.querySelector(`.arrow-tab[onclick*="${targetTabId}"]`);

    if (targetTabId && targetButton) {
      document.querySelectorAll('.tab-content').forEach(content => {
        content.style.display = 'none';
      });
      document.querySelectorAll('.arrow-tab').forEach(tab => {
        tab.classList.remove('active');
      });
      document.getElementById(targetTabId).style.display = 'block';
      targetButton.classList.add('active');
    }
  } else {
    // ✅ NO TAB IN URL - Set default to 'pending'
    const url = new URL(window.location);
    url.searchParams.set('tab', 'pending');
    window.history.replaceState({}, '', url);
  }
});


// Chat Widget Functionality
const chatToggle = document.getElementById('chatToggle');
const chatBox = document.getElementById('chatBox');
const closeChat = document.getElementById('closeChat');
const chatMessages = document.getElementById('chatMessages');
const chatInput = document.getElementById('chatInput');
const sendChat = document.getElementById('sendChat');

// Toggle chat open/close
chatToggle.addEventListener('click', () => chatBox.style.display = 'flex');
closeChat.addEventListener('click', () => chatBox.style.display = 'none');

// Function to add chat bubbles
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

// Function to send message to backend
function sendMessage() {
    const input = chatInput.value.trim();
    if(!input) {
        addBubble("Please enter a Tracking ID", "system");
        return;
    }

    addBubble("You: " + input, "user");
    chatInput.value = '';

    fetch('itsobot.php?tracking_id=' + encodeURIComponent(input))
        .then(res => {
            console.log('Response status:', res.status);
            console.log('Response headers:', res.headers);
            if (!res.ok) {
                return res.text().then(text => {
                    throw new Error('Server error: ' + res.status + ' - ' + text);
                });
            }
            return res.text();
        })
        .then(text => {
            console.log('Response text:', text);
            const data = JSON.parse(text);
            if(data.success) addBubble(data.message, "system");
            else addBubble(data.message, "system");
        })
        .catch(err => {
            console.error('Full error:', err);
            addBubble("Error: " + err.message, "system");
        });
}

// FAQ Button Handlers
function sendFAQ(type) {
    let message = "";

    switch(type) {
        case 'how_to_register':
            message = "To apply for an Intellectual Property, gather your documents, fill the form, and submit it to Create Application.";
            break;
        case 'track_status':
            message = "To track your status, enter your Tracking ID in the chat input below and press Send.";
            chatBox.style.display = "flex";
            chatInput.focus();
            chatInput.placeholder = "Enter your IP ID here...";
            chatInput.value = "";
            break;
    }

    addBubble(message, "system");
}

sendChat.addEventListener('click', sendMessage);

chatInput.addEventListener('keypress', function(e) {
    if (e.key === 'Enter') {
        sendMessage();
    }
});

// Show welcome message + prompt when chat opens
function showWelcome() {
    addBubble("Welcome to ITSO - LSPU LBC. We are here to help you.", "system");

    setTimeout(() => {
        addBubble("Please enter your Tracking ID below to track your application:", "system");
        chatInput.focus();
    }, 1000);
}

chatToggle.addEventListener('click', () => {
    chatBox.style.display = 'flex';
    showWelcome();
});


function showTab(tabId, element) {
  document.querySelectorAll('.arrow-tab').forEach(tab => {
    tab.classList.remove('active');
  });

  element.classList.add('active');

  document.querySelectorAll('.tab-content').forEach(content => {
    content.style.display = 'none';
  });

  const target = document.getElementById(tabId);
  if (target) {
    target.style.display = 'block';
  }

  currentTabType = tabIdToType[tabId] || 'pending';
  
  // ✅ UPDATE URL to include tab parameter (for refresh persistence)
  const tabMap = {
    'tab-pending': 'pending',
    'tab-ongoing': 'ongoing',
    'tab-completed': 'completed'
  };
  
  const tabName = tabMap[tabId];
  if (tabName) {
    const url = new URL(window.location);
    url.searchParams.set('tab', tabName);
    window.history.replaceState({}, '', url);
  }
}

const notifModal = document.getElementById('notifModal');
const modalContent = notifModal.querySelector('.notif-modal');

// When clicking outside modal content
notifModal.addEventListener('click', function(e) {
  // Check if clicked target is the overlay itself
  if (e.target === notifModal) {
    notifModal.style.display = 'none';
  }
});


async function loadPendingApplications() {
  try {
    const urlParams = new URLSearchParams(window.location.search);
    const currentPpage = urlParams.get('ppage') || 1;

    const res = await fetch('admin_includes/fetch_pending_applications.php?ppage=' + currentPpage + '&t=' + new Date().getTime());
    const data = await res.json();
    const tableBody = document.querySelector('#tab-pending .table-body');
    if (!tableBody) return;

    let newHTML = '';
    if (data.length > 0) {
      data.forEach(row => {
        const similarity = parseFloat(row.similarity_score) || 0;
        const readiness = parseFloat(row.readiness_score) || 0;
        const hasPdf = !!row.project_file;
        newHTML += `
  <div class="table-row-card">
    <div data-label="Title">
      <strong>${row.title}</strong><br>
      <small class="tracking-id" onclick="copyToClipboard('${row.tracking_id}', this)">
        <i class="fas fa-copy" style="font-size: 12px;"></i>
        ${row.tracking_id}
      </small>
    </div>
    <div data-label="Authors">${escAttr(row.authors || '-')}</div>
    <div data-label="Classification">${row.classification}</div>
    <div data-label="Status"><span class="status-badge status-pending">${row.status}</span></div>
    <div data-label="Campus">${disp(row.campus_name)}</div>
    <div data-label="Department">${disp(row.department_name)}</div>
    <div data-label="Action">
  <button type="button" class="accept-btn"
  onclick='openApprovalModal(${row.ip_id}, ${similarity}, ${readiness}, ${hasPdf})'>
    <i class="fas fa-check-circle"></i>
  </button>
  <button type="button" class="delete-btn"
    onclick='deletePendingApp(${row.ip_id}, this)'>
    <i class="fas fa-trash"></i>
  </button>
  ${row.remarks ? `<p class="remarks">⚠ ${row.remarks}</p>` : ''}
</div>
  </div>
        `;
      });
    } else {
      newHTML = `<p class="no-data">No pending applications</p>`;
    }

    if (tableBody.innerHTML.trim() !== newHTML.trim()) {
      tableBody.innerHTML = newHTML;
      if (globalFilterTables) {
        globalFilterTables();
      }
    }
  } catch (err) {
    console.error('Error fetching pending apps:', err);
  }
}

// Auto-refresh every 15 seconds (but DON'T load on initial page load)
setInterval(loadPendingApplications, 15000);

// ===== Delete Confirmation Modal Logic =====
let pendingDeleteId = null;
let pendingDeleteBtn = null;

function deletePendingApp(ip_id, btnEl) {
  const card = btnEl.closest('.table-row-card');
  const title = card ? card.querySelector('[data-label="Title"] strong')?.innerText : "this application";

  pendingDeleteId = ip_id;
  pendingDeleteBtn = btnEl;

  document.getElementById('chairDeleteAppName').innerText = title || "Application";
  document.getElementById('chairDeleteModal').style.display = 'flex';
}

function closeChairDeleteModal() {
  document.getElementById('chairDeleteModal').style.display = 'none';
  pendingDeleteId = null;
  pendingDeleteBtn = null;
}

document.getElementById('confirmChairDeleteBtn').addEventListener('click', async () => {
  if (!pendingDeleteId) return;

  const btn = document.getElementById('confirmChairDeleteBtn');
  btn.disabled = true;
  btn.innerText = "Deleting...";

  const formData = new FormData();
  formData.append('action', 'soft_delete');
  formData.append('ip_id', pendingDeleteId);

  try {
    const res = await fetch('admin_includes/process_trash.php', {
      method: 'POST',
      body: formData
    });
    const data = await res.json();

    if (data.success) {
      const card = pendingDeleteBtn ? pendingDeleteBtn.closest('.table-row-card') : null;
      if (card) card.remove();
      closeChairDeleteModal();
    } else {
      alert(data.message || "Failed to delete application.");
    }
  } catch (err) {
    console.error(err);
    alert("Error deleting application.");
  } finally {
    btn.disabled = false;
    btn.innerText = "Delete";
  }
});

// Click outside modal to close
document.getElementById('chairDeleteModal').addEventListener('click', function(e) {
  if (e.target === this) closeChairDeleteModal();
});

const notifData = {
  upcoming: <?= json_encode(array_map(function($n) {
      return [
        'tracking_id'     => $n['tracking_id'],
        'title'           => $n['title'],
        'authors'         => $n['authors'],
        'classification'  => $n['classification'],
        'expiration_date' => date("F j, Y", strtotime($n['expiration_date'])),
        'days_left'       => $n['days_left']
      ];
  }, $upcoming_notifications)) ?>,
  expired: <?= json_encode(array_map(function($n) {
      return [
        'tracking_id'     => $n['tracking_id'],
        'title'           => $n['title'],
        'authors'         => $n['authors'],
        'classification'  => $n['classification'],
        'expiration_date' => date("F j, Y", strtotime($n['expiration_date'])),
        'days_left'       => $n['days_left']
      ];
  }, $expired_notifications)) ?>
};

let currentNotifTab = 'upcoming';
let currentNotifPage = 1;
const NOTIF_PER_PAGE = 5;

function showNotifTab(type, btn) {
  currentNotifTab = type;
  currentNotifPage = 1;
  document.querySelectorAll('.notif-tab-btn').forEach(b => b.classList.remove('active'));
  btn.classList.add('active');
  renderNotifTable();
}

function renderNotifTable() {
  const data = notifData[currentNotifTab] || [];
  const wrapper = document.getElementById('notifTableWrapper');
  const totalPages = Math.max(1, Math.ceil(data.length / NOTIF_PER_PAGE));
  if (currentNotifPage > totalPages) currentNotifPage = totalPages;

  if (data.length === 0) {
    wrapper.innerHTML = `<p class="notif-empty">No ${currentNotifTab === 'upcoming' ? 'upcoming expirations' : 'expired applications'}.</p>`;
    document.getElementById('notifPagination').innerHTML = '';
    return;
  }

  const start = (currentNotifPage - 1) * NOTIF_PER_PAGE;
  const pageItems = data.slice(start, start + NOTIF_PER_PAGE);
  const lastColLabel = currentNotifTab === 'upcoming' ? 'Days Left' : 'Days Past';

  let rows = '';
  pageItems.forEach(n => {
    const isExpired = currentNotifTab === 'expired';
    const badgeClass = isExpired ? 'danger' : (n.days_left <= 30 ? 'danger' : 'warning');
    const daysDisplay = isExpired ? `${Math.abs(n.days_left)} days ago` : `${n.days_left} days`;

    rows += `
      <tr>
        <td>
          <span class="notif-tracking" onclick="copyToClipboard('${n.tracking_id}', this)">
            <i class="fas fa-copy" style="font-size: 11px;"></i> ${n.tracking_id}
          </span>
        </td>
        <td>${n.title}</td>
        <td>${n.authors || '-'}</td>
        <td>${n.classification}</td>
        <td>${n.expiration_date}</td>
        <td><span class="notif-badge ${badgeClass}">${daysDisplay}</span></td>
      </tr>`;
  });

  wrapper.innerHTML = `
    <table class="notif-table">
      <tr>
        <th>Tracking ID</th>
        <th>Title</th>
        <th>Authors</th>
        <th>Classification</th>
        <th>Expiration Date</th>
        <th>${lastColLabel}</th>
      </tr>
      ${rows}
    </table>`;

  renderNotifPagination(totalPages);
}

function renderNotifPagination(totalPages) {
  const pagWrap = document.getElementById('notifPagination');
  if (totalPages <= 1) { pagWrap.innerHTML = ''; return; }

  let html = '';
  for (let i = 1; i <= totalPages; i++) {
    if (i === 1 || i === totalPages || Math.abs(i - currentNotifPage) <= 1) {
      html += `<a href="#" class="page-btn ${i === currentNotifPage ? 'active' : ''}" onclick="goNotifPage(${i}); return false;">${i}</a>`;
    } else if (i === 2 || i === totalPages - 1) {
      html += `<span class="page-dots">...</span>`;
    }
  }
  pagWrap.innerHTML = html;
}

function goNotifPage(page) {
  currentNotifPage = page;
  renderNotifTable();
  document.getElementById('notifTableWrapper').scrollIntoView({ behavior: 'smooth', block: 'nearest' });
}

document.querySelector('.notif-bell button').addEventListener('click', () => {
  renderNotifTable();
});

</script>


</body>
</html>