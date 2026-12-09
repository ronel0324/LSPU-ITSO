<?php
include 'db_connect.php';

$role = $_SESSION['role'] ?? '';

// Chairperson at Director lang ang pwedeng mag-access
if (!in_array($role, ['Chairperson', 'Director'], true)) {
    echo "<p>Access denied. Chairperson or Director role required.</p>";
    exit();
}

// --- Campus scoping (Chairperson lang, Director makikita lahat) ---
$currentCampusId = $_SESSION['campus_id'] ?? null;
$campusFilterSql = "";
if ($role === 'Chairperson' && !empty($currentCampusId)) {
    // Include applications where campus matches OR (campus is NULL but submitter is from chairperson's campus)
    $campusFilterSql = " AND (ip.campus_id = " . (int)$currentCampusId . " 
                         OR (ip.campus_id IS NULL AND ip.created_by_user_id IN (SELECT id FROM users WHERE campus_id = " . (int)$currentCampusId . ")))";
}

// Fetch applications (Director: lahat ng campus; Chairperson: sariling campus lang)
$query = "
SELECT ip.ip_id, ip.tracking_id, ip.title, ip.abstract, ip.classification, ip.status,
       ip.applicant_name, ip.authors, ip.email, ip.campus_id, ip.department_id,
       ip.date_submitted_to_itso, ip.date_submitted_to_ipophil, ip.submitted,
       ip.application_form, ip.project_file, ip.endorsement_letter, 
       ip.application_fee, ip.issued_certificate,
       c.campus_name, d.department_name
FROM intellectual_properties ip
LEFT JOIN campuses c ON ip.campus_id = c.campus_id
LEFT JOIN departments d ON ip.department_id = d.department_id
WHERE ip.deleted_at IS NULL 
  AND ip.tracking_id IS NOT NULL 
  AND ip.tracking_id != ''
  AND ip.status != 'For Revision'
  $campusFilterSql
ORDER BY ip.created_at DESC
";

$stmt = $conn->prepare($query);
$stmt->execute();
$result = $stmt->get_result();
?>

<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <title>Edit Applications</title>
  <link rel="stylesheet" href="assets/css/coord_content.css">
  <script src="assets/libs/sweetalert2/sweetalert2.all.min.js"></script>
  <style>
    .edit-wrapper {
      padding: 20px;
    }
    
    .edit-wrapper h2 {
      display: flex;
      align-items: center;
      gap: 8px;
      font-size: 1.3rem;
      font-weight: 700;
      color: #1f2937;
      margin-bottom: 4px;
    }
    
    .edit-wrapper h2 i {
      font-size: 22px;
      color: #6b7280;
    }
    
    .edit-sub {
      font-size: 13px;
      color: #9ca3af;
      margin-bottom: 18px;
    }
    
    .search-box-edit {
      margin-bottom: 14px;
      position: relative;
      max-width: 400px;
    }
    
    .search-box-edit input {
      width: 100%;
      padding: 8px 12px 8px 35px;
      border: 1px solid #d1d5db;
      border-radius: 8px;
      font-size: 14px;
    }
    
    .search-box-edit i {
      position: absolute;
      left: 12px;
      top: 50%;
      transform: translateY(-50%);
      color: #9ca3af;
    }
    
    .edit-table {
      width: 100%;
      border-collapse: collapse;
      font-size: 13.5px;
      background: #fff;
      border-radius: 10px;
      overflow: hidden;
      box-shadow: 0 1px 4px rgba(0,0,0,0.06);
    }
    
    .edit-table thead tr {
      background: #f3f4f6;
    }
    
    .edit-table th {
      text-align: left;
      padding: 10px 12px;
      font-weight: 600;
      color: #ffffff;
      font-size: 12.5px;
      text-transform: uppercase;
      letter-spacing: 0.3px;
      background: #374151;
    }
    
    .edit-table td {
      padding: 10px 12px;
      border-top: 1px solid #f1f1f1;
      color: #374151;
      vertical-align: middle;
    }
    
    .edit-table tr:hover {
      background: #fafafa;
    }
    
    .edit-btn {
      background: #3b82f6;
      color: #fff;
      border: none;
      padding: 6px 12px;
      border-radius: 6px;
      cursor: pointer;
      font-size: 13px;
      font-weight: 600;
      display: inline-flex;
      align-items: center;
      gap: 5px;
      transition: all 0.15s ease;
    }
    
    .edit-btn:hover {
      background: #2563eb;
    }
    
    .edit-btn i {
      font-size: 14px;
    }
    
    /* Edit Modal Styles */
    .edit-modal-overlay {
      display: none;
      position: fixed;
      inset: 0;
      background: rgba(0,0,0,0.6);
      z-index: 9999;
      align-items: center;
      justify-content: center;
      overflow-y: auto;
      padding: 20px;
    }
    
    .edit-modal-overlay.show {
      display: flex;
    }
    
    .edit-modal-box {
      background: #fff;
      border-radius: 12px;
      padding: 30px;
      max-width: 700px;
      width: 100%;
      max-height: 90vh;
      overflow-y: auto;
      animation: editModalPop 0.3s ease;
      position: relative;
      z-index: 10000;
    }
    
    @keyframes editModalPop {
      from { opacity: 0; transform: scale(0.9); }
      to { opacity: 1; transform: scale(1); }
    }
    
    .edit-modal-header {
      display: flex;
      justify-content: space-between;
      align-items: center;
      margin-bottom: 20px;
      padding-bottom: 15px;
      border-bottom: 2px solid #e5e7eb;
    }
    
    .edit-modal-header h3 {
      font-size: 1.4rem;
      font-weight: 700;
      color: #1f2937;
      display: flex;
      align-items: center;
      gap: 8px;
    }
    
    .edit-modal-close {
      font-size: 2rem;
      color: #9ca3af;
      cursor: pointer;
      transition: color 0.2s;
    }
    
    .edit-modal-close:hover {
      color: #374151;
    }
    
    .edit-form-group {
      margin-bottom: 16px;
    }
    
    .edit-form-group label {
      display: block;
      font-weight: 600;
      margin-bottom: 6px;
      color: #374151;
      font-size: 13px;
    }
    
    .edit-form-group input,
    .edit-form-group select,
    .edit-form-group textarea {
      width: 100%;
      padding: 8px 12px;
      border: 1px solid #d1d5db;
      border-radius: 6px;
      font-size: 14px;
    }
    
    .edit-form-group input:focus,
    .edit-form-group select:focus,
    .edit-form-group textarea:focus {
      outline: none;
      border-color: #3b82f6;
      box-shadow: 0 0 0 3px rgba(59, 130, 246, 0.1);
    }
    
    .edit-modal-buttons {
      display: flex;
      gap: 10px;
      margin-top: 20px;
      padding-top: 20px;
      border-top: 1px solid #e5e7eb;
    }
    
    .edit-modal-btn {
      flex: 1;
      padding: 10px;
      border: none;
      border-radius: 8px;
      cursor: pointer;
      font-weight: 600;
      font-size: 14px;
      transition: all 0.15s;
    }
    
    .edit-modal-btn.cancel {
      background: #f3f4f6;
      color: #374151;
    }
    
    .edit-modal-btn.cancel:hover {
      background: #e5e7eb;
    }
    
    .edit-modal-btn.save {
      background: #10b981;
      color: #fff;
    }
    
    .edit-modal-btn.save:hover {
      background: #059669;
    }
    
    .authors-container {
      margin-top: 8px;
    }
    
    .author-row {
      display: flex;
      gap: 8px;
      margin-bottom: 8px;
    }
    
    .author-row input {
      flex: 1;
    }
    
    .author-btn {
      padding: 6px 10px;
      border: none;
      border-radius: 6px;
      cursor: pointer;
      font-weight: 600;
      font-size: 12px;
      transition: all 0.15s;
    }
    
    .author-btn.add {
      background: #10b981;
      color: #fff;
      padding: 6px 10px;
      font-size: 12px;
    }
    
    .author-btn.add:hover {
      background: #059669;
    }
    
    .author-btn.remove {
      background: #ef4444;
      color: #fff;
      padding: 6px 10px;
      font-size: 12px;
    }
    
    .author-btn.remove:hover {
      background: #dc2626;
    }
    
    .no-data {
      text-align: center;
      padding: 60px 20px;
      color: #9ca3af;
    }
    
    .no-data i {
      font-size: 46px;
      display: block;
      margin-bottom: 10px;
      color: #d1d5db;
    }
    
    .no-data h3 {
      color: #4b5563;
      margin-bottom: 4px;
    }
    
    /* Override SweetAlert z-index to appear above edit modal */
    .swal2-container {
      z-index: 99999 !important;
    }
  </style>
</head>
<body>

<div class="edit-wrapper">
  <h2><i class="fas fa-edit"></i> Edit Applications</h2>
  <p class="edit-sub">
    <?php if ($role === 'Director'): ?>
      Modify existing applications from all campuses
    <?php else: ?>
      Modify existing applications from your campus
    <?php endif; ?>
  </p>

  <!-- Search Box -->
  <div class="search-box-edit" data-tour="edit-search">
    <i class="fas fa-search"></i>
    <input type="text" id="searchInput" placeholder="Search by Tracking ID or Title...">
  </div>

  <?php if ($result->num_rows > 0): ?>
    <table class="edit-table" data-tour="edit-table">
      <thead>
        <tr>
          <th>Tracking ID</th>
          <th>Title</th>
          <th>Classification</th>
          <th>Status</th>
          <th>Action</th>
        </tr>
      </thead>
      <tbody id="applicationTableBody">
        <?php while ($row = $result->fetch_assoc()): ?>
          <tr class="app-row">
            <td><strong><?= htmlspecialchars($row['tracking_id']); ?></strong></td>
            <td><?= htmlspecialchars($row['title']); ?></td>
            <td><?= htmlspecialchars($row['classification']); ?></td>
            <td><?= htmlspecialchars($row['status']); ?></td>
            <td>
              <button class="edit-btn" onclick='openEditModal(<?= json_encode($row, JSON_HEX_APOS | JSON_HEX_QUOT); ?>)'>
                <i class="fas fa-pencil-alt"></i> Edit
              </button>
            </td>
          </tr>
        <?php endwhile; ?>
      </tbody>
    </table>
  <?php else: ?>
    <div class="no-data">
      <i class="fas fa-folder-open"></i>
      <h3>No applications found</h3>
      <p>There are no applications to edit.</p>
    </div>
  <?php endif; ?>
</div>

<!-- Edit Modal -->
<div id="editModalOverlay" class="edit-modal-overlay">
  <div class="edit-modal-box" data-tour="edit-modal">
    <div class="edit-modal-header">
      <h3><i class="fas fa-edit"></i> Edit Application</h3>
      <span class="edit-modal-close" onclick="closeEditModal()">&times;</span>
    </div>

    <form id="editApplicationForm">
      <input type="hidden" name="ip_id" id="edit_ip_id">

      <div class="edit-form-group">
        <label>Title *</label>
        <input type="text" name="title" id="edit_title" required>
      </div>

      <div class="edit-form-group">
        <label>Abstract <span style="font-weight:400; color:#9ca3af;">(required kung walang Project File na PDF)</span></label>
        <textarea name="abstract" id="edit_abstract" rows="4"></textarea>
      </div>

      <div class="edit-form-group" data-tour="edit-authors">
        <label>Authors *</label>
        <div id="authorsContainer" class="authors-container"></div>
        <button type="button" class="author-btn add" onclick="addAuthorField()">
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
          $campusQuery = $conn->query("SELECT campus_id, campus_name FROM campuses");
          while ($campus = $campusQuery->fetch_assoc()):
          ?>
            <option value="<?= $campus['campus_id']; ?>"><?= htmlspecialchars($campus['campus_name']); ?></option>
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
        <small id="current_date_itso" style="color: #6b7280; font-size: 12px; margin-top: 4px; display: block;"></small>
      </div>

      <div class="edit-form-group" data-tour="edit-ipophil">
        <label>Date Submitted to IPOPHIL</label>
        <input type="date" name="date_submitted_to_ipophil" id="edit_date_submitted_to_ipophil">
        <small id="current_date_ipophil" style="color: #6b7280; font-size: 12px; margin-top: 4px; display: block;"></small>
      </div>

      <div class="edit-form-group">
        <label style="display: flex; align-items: center; gap: 8px; cursor: pointer;">
          <input type="checkbox" name="submitted_to_ipophil" id="edit_submitted_to_ipophil" value="1">
          Submitted to IPOPHIL
        </label>
      </div>

      <div style="margin-top: 24px; padding-top: 20px; border-top: 2px solid #e5e7eb;" data-tour="edit-files">
        <h4 style="font-size: 15px; font-weight: 700; color: #374151; margin-bottom: 12px;">
          <i class="fas fa-file-upload"></i> Upload Files
        </h4>
        <p style="font-size: 12px; color: #6b7280; margin-bottom: 16px;">
          <i class="fas fa-info-circle"></i> Upload new files to replace existing ones (optional)
        </p>

        <div class="edit-form-group">
          <label>Application Form <i style="font-size: 11px; color: #9ca3af;">(PDF only)</i></label>
          <input type="file" name="application_form" id="edit_application_form" accept=".pdf">
          <small id="current_application_form" style="color: #6b7280; font-size: 12px; margin-top: 4px; display: block;"></small>
        </div>

        <div class="edit-form-group">
          <label>Project File <i style="font-size: 11px; color: #9ca3af;">(PDF only)</i></label>
          <input type="file" name="project_file" id="edit_project_file" accept=".pdf">
          <small id="current_project_file" style="color: #6b7280; font-size: 12px; margin-top: 4px; display: block;"></small>
        </div>

        <div class="edit-form-group">
          <label>Endorsement Letter <i style="font-size: 11px; color: #9ca3af;">(PDF only)</i></label>
          <input type="file" name="endorsement_letter" id="edit_endorsement_letter" accept=".pdf">
          <small id="current_endorsement_letter" style="color: #6b7280; font-size: 12px; margin-top: 4px; display: block;"></small>
        </div>

        <div class="edit-form-group">
          <label>Application Fee <i style="font-size: 11px; color: #9ca3af;">(Receipt from IPOPHIL)</i></label>
          <input type="file" name="application_fee" id="edit_application_fee">
          <small id="current_application_fee" style="color: #6b7280; font-size: 12px; margin-top: 4px; display: block;"></small>
        </div>

        <div class="edit-form-group">
          <label>Issued Certificate <i style="font-size: 11px; color: #9ca3af;">(Certificate from IPOPHIL, if already issued)</i></label>
          <input type="file" name="issued_certificate" id="edit_issued_certificate">
          <small id="current_issued_certificate" style="color: #6b7280; font-size: 12px; margin-top: 4px; display: block;"></small>
        </div>
      </div>

      <div class="edit-modal-buttons" data-tour="edit-save">
        <button type="button" class="edit-modal-btn cancel" onclick="closeEditModal()">Cancel</button>
        <button type="submit" class="edit-modal-btn save">
          <i class="fas fa-save"></i> Save Changes
        </button>
      </div>
    </form>
  </div>
</div>

<script>
// Search functionality
document.getElementById('searchInput').addEventListener('input', function() {
  const filter = this.value.toLowerCase();
  const rows = document.querySelectorAll('.app-row');
  
  rows.forEach(row => {
    const text = row.textContent.toLowerCase();
    row.style.display = text.includes(filter) ? '' : 'none';
  });
});

// Authors array
let authorsData = [];

function openEditModal(data) {
  // Set form values
  document.getElementById('edit_ip_id').value = data.ip_id;
  document.getElementById('edit_title').value = data.title || '';
  document.getElementById('edit_abstract').value = data.abstract || '';
  document.getElementById('edit_email').value = data.email || '';
  document.getElementById('edit_classification').value = data.classification || '';
  document.getElementById('edit_applicant_name').value = data.applicant_name || '';
  document.getElementById('edit_campus_id').value = data.campus_id || '';
  
  // Handle dates - convert '0000-00-00' to empty string for display
  const itsoDate = data.date_submitted_to_itso;
  const ipophilDate = data.date_submitted_to_ipophil;
  
  if (itsoDate && itsoDate !== '0000-00-00') {
    document.getElementById('edit_date_submitted_to_itso').value = itsoDate;
    document.getElementById('current_date_itso').textContent = 'Current: ' + formatDate(itsoDate);
  } else {
    document.getElementById('edit_date_submitted_to_itso').value = '';
    document.getElementById('current_date_itso').textContent = 'Current: No date set';
  }
  
  if (ipophilDate && ipophilDate !== '0000-00-00') {
    document.getElementById('edit_date_submitted_to_ipophil').value = ipophilDate;
    document.getElementById('current_date_ipophil').textContent = 'Current: ' + formatDate(ipophilDate);
  } else {
    document.getElementById('edit_date_submitted_to_ipophil').value = '';
    document.getElementById('current_date_ipophil').textContent = 'Current: No date set';
  }
  
  document.getElementById('edit_submitted_to_ipophil').checked = data.submitted == 1;
  
  // Display current file names
  const files = {
    'application_form': data.application_form,
    'project_file': data.project_file,
    'endorsement_letter': data.endorsement_letter,
    'application_fee': data.application_fee,
    'issued_certificate': data.issued_certificate
  };
  
  Object.keys(files).forEach(field => {
    const fileName = files[field];
    const displayElement = document.getElementById('current_' + field);
    if (fileName && fileName !== '0' && fileName !== 'X') {
      displayElement.innerHTML = `<i class="fas fa-file"></i> Current: <strong>${fileName}</strong>`;
    } else {
      displayElement.textContent = 'Current: No file uploaded';
    }
  });

  // Parse authors
  authorsData = [];
  if (data.authors) {
    try {
      authorsData = data.authors.split(',').map(a => a.trim()).filter(a => a);
    } catch(e) {
      authorsData = [data.authors];
    }
  }
  
  renderAuthors();
  
  // Load departments for selected campus
  loadDepartmentsForEdit(data.department_id);
  
  // Show modal
  document.getElementById('editModalOverlay').classList.add('show');
}

// Helper function to format date
function formatDate(dateString) {
  if (!dateString || dateString === '0000-00-00') return 'No date';
  const date = new Date(dateString);
  const options = { year: 'numeric', month: 'long', day: 'numeric' };
  return date.toLocaleDateString('en-US', options);
}

function closeEditModal() {
  document.getElementById('editModalOverlay').classList.remove('show');
}

function renderAuthors() {
  const container = document.getElementById('authorsContainer');
  container.innerHTML = '';
  
  if (authorsData.length === 0) {
    authorsData.push('');
  }
  
  authorsData.forEach((author, index) => {
    const row = document.createElement('div');
    row.className = 'author-row';
    row.innerHTML = `
      <input type="text" class="author-input" value="${author}" data-index="${index}" required>
      ${authorsData.length > 1 ? `<button type="button" class="author-btn remove" onclick="removeAuthor(${index})"><i class="fas fa-minus"></i></button>` : ''}
    `;
    container.appendChild(row);
  });
  
  // Update authorsData on input change
  document.querySelectorAll('.author-input').forEach(input => {
    input.addEventListener('input', function() {
      const idx = parseInt(this.getAttribute('data-index'));
      authorsData[idx] = this.value;
    });
  });
}

function addAuthorField() {
  authorsData.push('');
  renderAuthors();
}

function removeAuthor(index) {
  authorsData.splice(index, 1);
  renderAuthors();
}

function loadDepartmentsForEdit(selectedDeptId = null) {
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

// Add event listener for campus change
document.getElementById('edit_campus_id').addEventListener('change', function() {
  loadDepartmentsForEdit();
});

// Form submission
document.getElementById('editApplicationForm').addEventListener('submit', async function(e) {
  e.preventDefault();
  
  const formData = new FormData(this);
  
  // Add authors as comma-separated string
  formData.delete('authors');
  formData.append('authors', authorsData.filter(a => a.trim()).join(', '));
  
  // Show loading state
  const saveBtn = this.querySelector('.edit-modal-btn.save');
  const originalText = saveBtn.innerHTML;
  saveBtn.disabled = true;
  saveBtn.innerHTML = '<i class="fas fa-spinner fa-spin"></i> Saving...';
  
  console.log('Submitting form...');
  console.log('Authors:', authorsData.filter(a => a.trim()).join(', '));
  
  try {
    const response = await fetch('admin_includes/update_application.php', {
      method: 'POST',
      body: formData
    });
    
    console.log('Response status:', response.status);
    
    // Check if response is JSON
    const contentType = response.headers.get('content-type');
    console.log('Content-Type:', contentType);
    
    if (!contentType || !contentType.includes('application/json')) {
      const text = await response.text();
      console.error('Non-JSON response:', text);
      
      Swal.fire({
        icon: 'error',
        title: 'Server Error',
        html: '<pre style="text-align: left; font-size: 12px; max-height: 300px; overflow: auto;">' + text + '</pre>',
        confirmButtonColor: '#ef4444'
      });
      saveBtn.disabled = false;
      saveBtn.innerHTML = originalText;
      return;
    }
    
    const result = await response.json();
    console.log('Result:', result);
    
    if (result.success) {
      // Close the edit modal first
      closeEditModal();
      
      Swal.fire({
        icon: 'success',
        title: 'Success!',
        text: 'Application updated successfully',
        confirmButtonColor: '#10b981'
      }).then(() => {
        window.location.reload();
      });
    } else {
      Swal.fire({
        icon: 'error',
        title: 'Error',
        text: result.message || 'Failed to update application',
        confirmButtonColor: '#ef4444'
      });
      saveBtn.disabled = false;
      saveBtn.innerHTML = originalText;
    }
  } catch (error) {
    console.error('Catch error:', error);
    Swal.fire({
      icon: 'error',
      title: 'Error',
      text: error.message || 'An error occurred while updating the application',
      confirmButtonColor: '#ef4444'
    });
    saveBtn.disabled = false;
    saveBtn.innerHTML = originalText;
  }
});

// Click outside modal to close
document.getElementById('editModalOverlay').addEventListener('click', function(e) {
  if (e.target === this) {
    closeEditModal();
  }
});
</script>

</body>
</html>