<?php
include 'db_connect.php';
require_once 'includes/csrf.php';

if (!isset($_SESSION['username'])) {
    header("Location: login.php");
    exit();
}

$backUrl = "login.php";
if (isset($_SESSION['role'])) {
    $backUrl = ($_SESSION['role'] === 'Chairperson' || $_SESSION['role'] === 'Director')
        ? "admin_dashboard.php?page=dashboard_content"
        : "index.php";
}

// Get all campuses
$campusQuery = "SELECT campus_id, campus_name FROM campuses";
$campusResult = $conn->query($campusQuery);
?>

<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <title>New IP Application</title>
  <script src="assets/libs/tailwind/tailwind.min.js"></script>
  <script src="assets/libs/sweetalert2/sweetalert2.all.min.js"></script>
</head>
<body class="bg-gray-100">


<div class="w-full p-6">

  <!-- Header -->
  <div class="flex flex-col md:flex-row items-start md:items-center gap-2 md:gap-4">
    <a href="<?php echo $backUrl; ?>" class="border border-gray-300 px-4 py-2 rounded-md hover:bg-gray-200 transition text-sm md:text-base">
      ← Back to Dashboard
    </a>
    <div>
      <h1 class="text-xl md:text-2xl font-bold">New IP Application</h1>
      <p class="text-gray-500 text-sm md:text-base">Submit a new intellectual property application</p>
    </div>
  </div>

  <!-- Progress -->
<div class="bg-white rounded-lg shadow p-4 md:p-6 border overflow-hidden w-full" data-tour="create-progress">
    <div class="space-y-3 md:space-y-4 mb-4 md:mb-6">
      <div class="flex flex-col sm:flex-row justify-between items-start sm:items-center gap-1 sm:gap-0">
        <h3 class="font-medium text-sm md:text-base">
          Step <span id="current-step">1</span> of 4: <span id="step-title">Basic Information</span>
        </h3>
        <span class="text-gray-500 text-xs md:text-sm">
          <span id="progress-percent">25</span>% Complete
        </span>
      </div>
      <div class="w-full bg-gray-200 rounded-full h-2">
        <div id="progress-bar" class="bg-blue-600 h-2 rounded-full transition-all" style="width: 25%"></div>
      </div>
    </div>
  </div>

  <!-- Draft indicator (fixed position) -->
  <div id="draft-indicator" class="hidden fixed top-20 right-4 bg-green-100 border border-green-400 text-green-700 px-4 py-2 rounded shadow-lg z-50 text-sm">
    💾 Draft saved
  </div>

  <!-- FORM START -->
  <form id="application-form-steps" action="add_entry1.php" method="POST" enctype="multipart/form-data" class="space-y-4" data-tour="create-form">
    <?php echo csrf_field(); ?>

    <!-- Step 1 -->
<div id="step-1" class="space-y-4 w-full" data-tour="create-basic"> 
      <div>
        <label class="block text-sm md:text-base font-medium mb-1">Title <font color="red">*</font></label>
        <input type="text" name="title" class="w-full border rounded px-3 py-2" placeholder="Enter title" required>
      </div>

        <div id="authors-section" data-tour="create-authors">
    <label class="block text-sm md:text-base font-medium mb-1">Inventors / Authors <font color="red">*</font></label>
    
    <!-- main author -->
    <div class="flex items-center gap-2 mb-2">
      <input type="text" name="authors[]" class="w-full border rounded px-3 py-2" placeholder="Enter author name" required>
      <!-- add button -->
      <button type="button" id="add-author-btn" 
              class="bg-green-500 text-white px-3 py-2 rounded hover:bg-green-600 text-sm">
        +
      </button>
    </div>
  </div>

      <div>
        <label class="block text-sm md:text-base font-medium mb-1">Classification <font color="red">*</font></label>
        <select name="classification" class="w-full border rounded px-3 py-2" required>
          <option value="">--Select--</option>
          <option value="Copyright">Copyright</option>
          <option value="Patent">Patent</option>
          <option value="Trademark">Trademark</option>
          <option value="Utility Model">Utility Model</option>
          <option value="Industrial Design">Industrial Design</option>
        </select>
      </div>
</div>

    <!-- Step 2 -->
  <div id="step-2" class="space-y-4 hidden" data-tour="create-applicant">
    <div>
      <label class="block text-sm md:text-base font-medium mb-1">Applicant Name <font color="red">*</font></label>
      <input type="text" name="applicant_name" class="w-full border rounded px-3 py-2" required>
    </div>

      <div>
        <label class="block text-sm md:text-base font-medium mb-1">Campus</label>
        <select name="campus_id" class="w-full border rounded px-3 py-2">
          <option value="">-- Select Campus --</option>
          <?php while($row = $campusResult->fetch_assoc()): ?>
            <option value="<?= $row['campus_id']; ?>"><?= htmlspecialchars($row['campus_name']); ?></option>
          <?php endwhile; ?>
        </select>
      </div>

      <div>
        <label class="block text-sm md:text-base font-medium mb-1">Department</label>
        <select name="department_id" id="departmentSelect" class="w-full border rounded px-3 py-2">
          <option value="">--Select Department--</option>
        </select>
      </div>
</div>

    <!-- Step 3 -->
    <div id="step-3" class="space-y-4 hidden" data-tour="create-dates">
      <div>
        <label class="block text-sm md:text-base font-medium mb-1">Date Filed to ITSO </label>
        <input type="date" name="date_submitted_to_itso" class="w-full border rounded px-3 py-2">
      </div>
      <div>
        <label class="block text-sm md:text-base font-medium mb-1">Date Filed to IPOPHL</label>
        <input type="date" name="date_submitted_to_ipophil" class="w-full border rounded px-3 py-2">
      </div>
      <div class="flex items-center space-x-2">
        <label class="text-sm md:text-base">Submitted to IPOPHL</label>
        <label class="text-[10px] md:text-[12px]"><i>(Check if already submitted to IPOPHL)</i></label>
        <input type="checkbox" name="submitted_to_ipophil" value="1" class="h-6 w-6">
      </div>
      <input type="hidden" name="status" value="Pending">
    </div>

    <!-- Step 4 -->
    <div id="step-4" class="space-y-4 hidden">
      <h3 class="font-medium text-sm md:text-base">Abstract & Upload Files</h3>
      
      <!-- Abstract Field -->
      <div data-tour="create-abstract">
        <label class="block text-sm md:text-base font-medium mb-1">Abstract <span class="text-gray-400 font-normal">(required if no supporting PDF will be uploaded)</span></label>
        <textarea name="abstract" rows="4" class="w-full border rounded px-3 py-2" placeholder="Briefly describe the invention/work..."></textarea>
      </div>
      
      <hr class="my-4">
      
      <p class="text-gray-500 text-xs md:text-sm">*Max size per file: 100MB.</p>

      <div data-tour="create-files">
      <label class="block text-sm md:text-base font-medium mb-1">Application Form <i>(*pdf only)</i></label>
      <input type="file" name="application_form" accept=".pdf" class="w-full border rounded px-3 py-2">
      <label class="block text-sm md:text-base font-medium mb-1">Project File <i>(*pdf only)</i></label>
      <input type="file" name="project_file" accept=".pdf" class="w-full border rounded px-3 py-2">
      <label class="block text-sm md:text-base font-medium mb-1">Endorsement Letter <i>(*pdf only)</i></label>
      <input type="file" name="endorsement_letter" accept=".pdf" class="w-full border rounded px-3 py-2">
      <label class="block text-sm md:text-base font-medium mb-1"> Application Fee <p class="text-grat-500 text-xs md:text-sm"><i>*reciept from ipophil</i></label>
      <input type="file" name="application_fee" class="w-full border rounded px-3 py-2">
      <label class="block text-sm md:text-base font-medium mb-1">Issued Certificate <p class="text-grat-500 text-xs md:text-sm"><i>*certificate from ipophil, if already issued (optional)</i></label>
      <input type="file" name="issued_certificate" class="w-full border rounded px-3 py-2">
      </div>
    </div>

    <!-- Navigation -->
    <div class="flex flex-col sm:flex-row justify-between mt-6 gap-2 sm:gap-0" data-tour="create-nav">
      <button type="button" id="prev-btn" onclick="prevStep()" class="border px-4 py-2 rounded hover:bg-gray-200 disabled:opacity-50" disabled>
        ← Previous
      </button>
      <button type="button" id="next-btn" onclick="nextStep()" class="bg-blue-600 text-white px-4 py-2 rounded hover:bg-blue-700">
        Next →
      </button>
      <button type="submit" id="submit-btn" class="hidden bg-green-600 text-white px-4 py-2 rounded hover:bg-green-700">
        Submit Application
      </button>
    </div>

  </form>
</div>

<!-- Loading Overlay -->
<div id="loading-overlay" class="fixed inset-0 z-50 flex flex-col items-center justify-center bg-white bg-opacity-90 hidden">
  <div class="flex flex-col items-center gap-4">
    <!-- Spinner -->
    <svg class="animate-spin h-14 w-14 text-blue-600" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24">
      <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle>
      <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8v8z"></path>
    </svg>
    <p class="text-lg font-semibold text-gray-700">Submitting Application...</p>
    <p class="text-sm text-gray-500">Analyzing your document.<br>Please wait and do not close this page.</p>
  </div>
</div>

<script>
let currentStep = 1;
const totalSteps = 4;
const DRAFT_KEY = 'itso_application_draft_chairperson';
const DRAFT_STEP_KEY = 'itso_application_step_chairperson';

let draftSaveTimer = null;
let isSubmitting = false;

function validateAbstractOrPdf() {
  const projectFileInput = document.querySelector('input[name="project_file"]');
  const abstractInput = document.querySelector('textarea[name="abstract"]');
  const hasPdf = projectFileInput && projectFileInput.files && projectFileInput.files.length > 0;
  const hasAbstract = abstractInput && abstractInput.value.trim().length > 0;

  if (!hasPdf && !hasAbstract) {
    abstractInput.setCustomValidity('Abstract is required if Project File not attached.');
    abstractInput.reportValidity();
    return false;
  }
  if (abstractInput) abstractInput.setCustomValidity('');
  return true;
}

document.addEventListener('DOMContentLoaded', () => {
  const abstractInput = document.querySelector('textarea[name="abstract"]');
  if (abstractInput) {
    abstractInput.addEventListener('input', () => {
      abstractInput.setCustomValidity('');
    });
  }
});

function saveDraft() {
  if (isSubmitting) return;
  
  const formData = new FormData(document.getElementById('application-form-steps'));
  const draftData = {};
  
  formData.forEach((value, key) => {
    if (key !== 'application_form' && key !== 'project_file' && key !== 'endorsement_letter' && 
        key !== 'application_fee' && key !== 'issued_certificate') {
      if (!draftData[key]) {
        draftData[key] = value;
      } else if (Array.isArray(draftData[key])) {
        draftData[key].push(value);
      } else {
        draftData[key] = [draftData[key], value];
      }
    }
  });
  
  const authors = [];
  document.querySelectorAll('input[name="authors[]"]').forEach(input => {
    if (input.value.trim()) authors.push(input.value);
  });
  draftData.authors = authors;
  
  let hasData = false;
  Object.keys(draftData).forEach(key => {
    if (key === 'authors' && draftData.authors && draftData.authors.length > 0) {
      hasData = true;
    } else if (key === 'status') {
      return;
    } else if (key !== 'authors' && draftData[key] && String(draftData[key]).trim()) {
      hasData = true;
    }
  });
  
  if (!hasData) {
    return;
  }
  
  localStorage.setItem(DRAFT_STEP_KEY, currentStep);
  localStorage.setItem(DRAFT_KEY, JSON.stringify(draftData));
  
  showDraftSaved();
}

function loadDraft() {
  const savedDraft = localStorage.getItem(DRAFT_KEY);
  const savedStep = localStorage.getItem(DRAFT_STEP_KEY);
  
  if (!savedDraft) return false;
  
  try {
    const draftData = JSON.parse(savedDraft);
    
    // Restore authors
    if (draftData.authors && draftData.authors.length > 0) {
      const authorsSection = document.getElementById('authors-section');
      const firstAuthorInput = authorsSection.querySelector('input[name="authors[]"]');
      
      // Set first author
      if (firstAuthorInput && draftData.authors[0]) {
        firstAuthorInput.value = draftData.authors[0];
      }
      
      // Add co-authors
      for (let i = 1; i < draftData.authors.length; i++) {
        const newAuthorDiv = document.createElement("div");
        newAuthorDiv.classList.add("flex", "items-center", "gap-2", "mb-2");
        newAuthorDiv.innerHTML = `
          <input type="text" name="authors[]" class="w-full border rounded px-3 py-2" placeholder="Enter co-author name" value="${draftData.authors[i]}" required>
          <button type="button" class="remove-author bg-red-500 text-white px-3 py-2 rounded hover:bg-red-600 text-sm">–</button>
        `;
        authorsSection.appendChild(newAuthorDiv);
        
        newAuthorDiv.querySelector(".remove-author").addEventListener("click", () => {
          newAuthorDiv.remove();
          saveDraft();
        });
      }
    }
    
    // Restore other fields
    Object.keys(draftData).forEach(key => {
      if (key === 'authors') return; // Already handled
      
      const field = document.querySelector(`[name="${key}"]`);
      if (field) {
        if (field.type === 'checkbox') {
          field.checked = draftData[key] === '1';
        } else {
          field.value = draftData[key];
        }
        
        if (key === 'campus_id' && draftData[key]) {
          field.dispatchEvent(new Event('change'));
          
          setTimeout(() => {
            if (draftData.department_id) {
              const deptField = document.querySelector('[name="department_id"]');
              if (deptField) deptField.value = draftData.department_id;
            }
          }, 500);
        }
      }
    });
    
    // Restore step
    if (savedStep) {
      currentStep = parseInt(savedStep);
      updateStep();
    }
    
    return true;
    
  } catch (e) {
    console.error('Error loading draft:', e);
    return false;
  }
}

function clearDraft() {
  localStorage.removeItem(DRAFT_KEY);
  localStorage.removeItem(DRAFT_STEP_KEY);
}

function showDraftSaved() {
  const indicator = document.getElementById('draft-indicator');
  if (indicator) {
    indicator.classList.remove('hidden');
    setTimeout(() => {
      indicator.classList.add('hidden');
    }, 2000);
  }
}

function updateStep() {
  document.querySelectorAll('[id^="step-"]').forEach(el => el.classList.add('hidden'));
  document.getElementById(`step-${currentStep}`).classList.remove('hidden');
  document.getElementById("current-step").innerText = currentStep;
  document.getElementById("progress-percent").innerText = Math.round((currentStep / totalSteps) * 100);
  document.getElementById("progress-bar").style.width = ((currentStep / totalSteps) * 100) + "%";

  document.getElementById("prev-btn").disabled = currentStep === 1;
  document.getElementById("next-btn").classList.toggle("hidden", currentStep === totalSteps);
  document.getElementById("submit-btn").classList.toggle("hidden", currentStep !== totalSteps);
  
  const hasDraft = localStorage.getItem(DRAFT_KEY);
  if (hasDraft) {
    saveDraft();
  }
}

function nextStep() {
  const currentStepEl = document.getElementById(`step-${currentStep}`);
  const inputs = currentStepEl.querySelectorAll("input, select, textarea");

  let isValid = true;

  inputs.forEach(input => {
    if (!input.checkValidity()) {
      isValid = false;
      input.reportValidity();
    }
  });

  if (isValid && currentStep < totalSteps) {
    currentStep++;
    updateStep();
  }
}

function prevStep() {
  if (currentStep > 1) {
    currentStep--;
    updateStep();
  }
}

// Load draft on page load
document.addEventListener('DOMContentLoaded', () => {
  const savedDraft = localStorage.getItem(DRAFT_KEY);
  if (savedDraft) {
    try {
      const draftData = JSON.parse(savedDraft);
      
      let hasData = false;
      Object.keys(draftData).forEach(key => {
        if (key === 'authors' && draftData.authors && draftData.authors.length > 0 && draftData.authors[0].trim()) {
          hasData = true;
        } else if (key === 'status') {
          return;
        } else if (key !== 'authors' && draftData[key] && String(draftData[key]).trim()) {
          hasData = true;
        }
      });
      
      // If has data, prompt user
      if (hasData) {
        Swal.fire({
          title: 'Draft Found',
          text: 'You have an unsaved draft. Would you like to continue from where you left off?',
          icon: 'question',
          showCancelButton: true,
          confirmButtonText: 'Continue Draft',
          cancelButtonText: 'Start Fresh',
          confirmButtonColor: '#3085d6',
          cancelButtonColor: '#6c757d'
        }).then((result) => {
          if (result.isConfirmed) {
            loadDraft();
            Swal.fire({
              title: 'Draft Restored',
              html: '<p>Your form data has been restored.</p><p class="text-sm text-gray-600 mt-2"><i class="fas fa-info-circle"></i> Note: Previously uploaded files were not saved for security reasons. Please re-upload your files.</p>',
              icon: 'info',
              confirmButtonText: 'Got it',
              confirmButtonColor: '#3085d6'
            });
          } else {
            clearDraft();
          }
        });
      }
    } catch (e) {
      console.error('Error checking draft:', e);
    }
  }
});

document.addEventListener('input', (e) => {
  if (e.target.matches('input, select, textarea')) {
    clearTimeout(draftSaveTimer);
    draftSaveTimer = setTimeout(saveDraft, 2000);
  }
});

document.addEventListener('change', (e) => {
  if (e.target.matches('input, select')) {
    clearTimeout(draftSaveTimer);
    draftSaveTimer = setTimeout(saveDraft, 500);
  }
});

window.addEventListener('beforeunload', () => {
  if (isSubmitting) return;
  
  let hasContent = false;
  const inputs = document.querySelectorAll('#application-form-steps input[type="text"], #application-form-steps input[type="email"], #application-form-steps input[type="date"], #application-form-steps select, #application-form-steps textarea');
  
  for (let input of inputs) {
    if (input.value && input.value.trim() && input.name !== 'status') {
      hasContent = true;
      break;
    }
  }
  
  if (!hasContent) {
    localStorage.removeItem(DRAFT_KEY);
    localStorage.removeItem(DRAFT_STEP_KEY);
  }
});

updateStep();

// ===== ADD CO-AUTHORS FUNCTION =====
document.addEventListener("DOMContentLoaded", () => {
  const addBtn = document.getElementById("add-author-btn");
  const authorsSection = document.getElementById("authors-section");

  addBtn.addEventListener("click", () => {
    const newAuthorDiv = document.createElement("div");
    newAuthorDiv.classList.add("flex", "items-center", "gap-2", "mb-2");

    newAuthorDiv.innerHTML = `
      <input type="text" name="authors[]" class="w-full border rounded px-3 py-2" placeholder="Enter co-author name" required>
      <button type="button" class="remove-author bg-red-500 text-white px-3 py-2 rounded hover:bg-red-600 text-sm">–</button>
    `;

    authorsSection.appendChild(newAuthorDiv);

    newAuthorDiv.querySelector(".remove-author").addEventListener("click", () => {
      newAuthorDiv.remove();
      saveDraft();
    });
    
    saveDraft();
  });
});

const campusSelect = document.querySelector('select[name="campus_id"]');
const departmentSelect = document.getElementById('departmentSelect');

campusSelect.addEventListener('change', () => {
    const campusId = campusSelect.value;

    if (!campusId) {
        departmentSelect.innerHTML = '<option value="">--Select Department--</option>';
        return;
    }

    departmentSelect.innerHTML = '<option value="">Loading...</option>';

    fetch(`fetch_departments.php?campus_id=${campusId}`)
        .then(res => res.json())
        .then(data => {
            departmentSelect.innerHTML = '<option value="">--Select Department--</option>';
            data.forEach(dept => {
                const opt = document.createElement('option');
                opt.value = dept.department_id;
                opt.textContent = dept.department_name;
                departmentSelect.appendChild(opt);
            });
        })
        .catch(err => {
            console.error(err);
            departmentSelect.innerHTML = '<option value="">--Select Department--</option>';
        });
});

const fileRules = {
  application_form: ['pdf'],
  endorsement_letter: ['pdf'],
  project_file: ['pdf'],
  application_fee: ['pdf', 'jpg', 'jpeg', 'png'],
  issued_certificate: ['pdf']
};

document.querySelectorAll('input[type="file"]').forEach(input => {
  input.addEventListener('change', function () {
    if (!this.files.length) return;

    const file = this.files[0];
    const fieldName = this.name;
    const allowedExts = fileRules[fieldName];

    if (!allowedExts) return;

    const ext = file.name.split('.').pop().toLowerCase();

    if (!allowedExts.includes(ext)) {
      Swal.fire({
        icon: 'error',
        title: 'Invalid file type',
        html: `
          <b>${file.name}</b><br>
          Allowed file type(s): <b>${allowedExts.join(', ')}</b>
        `
      });

      this.value = '';
    }
  });
});

document.getElementById('application-form-steps').addEventListener('submit', function (e) {
  const maxSize = 100 * 1024 * 1024; // 100MB
  const fileInputs = document.querySelectorAll('input[type="file"]');
  let tooBig = false;

  fileInputs.forEach(input => {
    if (input.files.length > 0 && input.files[0].size > maxSize) {
      tooBig = true;
    }
  });

  if (tooBig) {
    e.preventDefault();
    Swal.fire({
      icon: 'error',
      title: 'FILE IS TOO BIG!',
      text: 'One of your file selected is too large. The maximum size is 100MB.',
      confirmButtonColor: '#dc3545'
    });
    return;
  }

  if (!validateAbstractOrPdf()) {
    e.preventDefault();
    Swal.fire({
      icon: 'error',
      title: 'Abstract required',
      text: 'Please provide an Abstract if Project File (PDF) not available.',
      confirmButtonColor: '#dc3545'
    });
    return;
  }

  isSubmitting = true;
  
  clearTimeout(draftSaveTimer);
  
  clearDraft();

  const submitBtn = document.getElementById('submit-btn');
  const overlay   = document.getElementById('loading-overlay');

  submitBtn.disabled = true;
  submitBtn.textContent = 'Submitting...';
  submitBtn.classList.remove('bg-green-600', 'hover:bg-green-700');
  submitBtn.classList.add('bg-gray-400', 'cursor-not-allowed');

  overlay.classList.remove('hidden');
  
});
</script>

</body>
</html>