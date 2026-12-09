(function () {
  // Guard: kung hindi nag-load ang driver.js
  if (!window.driver || !window.driver.js) {
    console.warn('driver.js not loaded');
    return;
  }
  const driverFn = window.driver.js.driver;

  // Lumilipat muna ng tab, saka ibinabalik ang element na ihahighlight
  function goTab(tabId, selector) {
    return function () {
      const btn = document.querySelector('.arrow-tab[onclick*="' + tabId + '"]');
      if (btn && typeof showTab === 'function') showTab(tabId, btn);
      return document.querySelector(selector);
    };
  }

  // Lumilipat muna ng step sa Create Application form, saka ibinabalik ang element
  // (hindi ginagamit ang nextStep() para hindi ma-block ng validation)
  function createStep(n, selector) {
    return function () {
      if (typeof currentStep !== 'undefined' && typeof updateStep === 'function') {
        currentStep = n;
        updateStep();
      }
      return document.querySelector(selector);
    };
  }

  // ---- Edit Applications helpers ----
  function isEditModalOpen() {
    const o = document.getElementById('editModalOverlay');
    return !!(o && o.classList.contains('show'));
  }

  function openFirstEditModal() {
    if (!isEditModalOpen()) {
      document.querySelector('.app-row .edit-btn')?.click();
    }
  }

  function closeEditModalSafe() {
    if (isEditModalOpen() && typeof closeEditModal === 'function') {
      closeEditModal();
    }
  }

  function buildTour(userId, role) {
    let tour; // para magamit sa loob ng onNextClick / onPrevClick

    const roleLabel = role ? role.charAt(0).toUpperCase() + role.slice(1) : '';

    const steps = [
      { popover: { title: 'Welcome, ' + roleLabel + '!',
          description: 'Here is a quick tour of the system.' } },

      { element: '[data-tour="nav-dashboard"]',
        popover: { title: 'Dashboard',
          description: 'Your home page. It shows an overview of applications at a glance.',
          side: 'right' } }
    ];

    // Dashboard-only steps (skipped on other pages)
    if (document.querySelector('[data-tour="dash-stats"]')) {
      steps.push(
        { element: '[data-tour="dash-stats"]',
          popover: { title: 'Overall Statistics',
            description: 'A summary of all applications:' +
              '<ul style="padding-left:18px; margin:6px 0 0;">' +
              '<li><b>All Applications</b>: the total number of applications</li>' +
              '<li><b>Approved</b>: applications with a completed review</li>' +
              '<li><b>Pending Review</b>: applications awaiting action</li>' +
              '<li><b>Approval Rate</b>: the percentage of submitted applications that are approved</li>' +
              '</ul>',
            side: 'bottom' } },

        { element: '[data-tour="dash-pie"]',
          popover: { title: 'Applications Overview',
            description: 'A pie chart showing how applications are split between ' +
              'Completed, Pending, and Ongoing.',
            side: 'top' } },

        { element: '[data-tour="dash-bar"]',
          popover: { title: 'Submissions per Month',
            description: 'The number of applications submitted each month. ' +
              'Use the year dropdown to view other years.',
            side: 'top' } },

        { element: '[data-tour="dash-activity"]',
          popover: { title: 'Recent Activity',
            description: 'The latest submissions and status updates appear here.',
            side: 'top' } }
      );
    }

    steps.push(
      { element: '[data-tour="nav-review"]',
        popover: { title: 'Review Application',
          description: 'Review submitted applications, then approve them or return them for revision.',
          side: 'right' } }
    );

    // Review Application page-only steps (skipped on other pages)
    if (document.querySelector('[data-tour="rev-tabs"]')) {
      steps.push(
        { element: '[data-tour="rev-search"]',
          popover: { title: 'Search',
            description: 'Search by title, author, or tracking ID. It looks through all three tabs ' +
              'and jumps to the tab that has results.',
            side: 'bottom' } },

        { element: '[data-tour="rev-bell"]',
          popover: { title: 'Expiration Notifications',
            description: 'Click to see two lists:' +
              '<ul style="padding-left:18px; margin:6px 0 0;">' +
              '<li><b>Upcoming Expirations</b>: applications about to expire, with the days left</li>' +
              '<li><b>Expired Applications</b>: applications already expired, with how many days ago</li>' +
              '</ul>',
            side: 'left' } },

        { element: '[data-tour="rev-tabs"]',
          popover: { title: 'Application Stages',
            description: 'Every application moves through three stages: ' +
              '<b>Pending</b>, then <b>Ongoing</b>, then <b>Completed</b>. Click a tab to switch.',
            side: 'bottom' } },

        // ---- PENDING ----
        { element: goTab('tab-pending', '#tab-pending'),
          popover: { title: 'Pending Applications',
            description: 'All newly submitted applications land here, waiting for your action.',
            side: 'top' } }
      );

      if (document.querySelector('#tab-pending .accept-btn')) {
        steps.push(
          { element: goTab('tab-pending', '#tab-pending .accept-btn'),
            popover: { title: 'Accept',
              description: 'Click to open the approval window. You can see the model results there: ' +
                'the <b>similarity score</b> and the <b>readiness score</b>. ' +
                'Accepting moves the application to Ongoing.',
              side: 'left' } }
        );
      }

      if (document.querySelector('#tab-pending .delete-btn')) {
        steps.push(
          { element: goTab('tab-pending', '#tab-pending .delete-btn'),
            popover: { title: 'Move to Trash',
              description: 'Deleted applications go to the Trash Bin and are permanently removed after 30 days.',
              side: 'left' } }
        );
      }

      // ---- ONGOING ----
      steps.push(
        { element: goTab('tab-ongoing', '#tab-ongoing'),
          popover: { title: 'Ongoing Applications',
            description: 'Accepted applications are double-checked here.',
            side: 'top' } }
      );

      if (document.querySelector('#tab-ongoing .review-btn')) {
        steps.push(
          { element: goTab('tab-ongoing', '#tab-ongoing .review-btn'),
            popover: { title: 'Review',
              description: 'Open the application and its PDF files. Then decide:' +
                '<ul style="padding-left:18px; margin:6px 0 0;">' +
                '<li><b>Approve</b>: moves it to Completed</li>' +
                '<li><b>For Revision</b>: returns it to the Coordinator to be corrected</li>' +
                '</ul>',
              side: 'left' } }
        );
      }

      // ---- COMPLETED ----
      steps.push(
        { element: goTab('tab-completed', '#tab-completed'),
          popover: { title: 'Completed Applications',
            description: 'Approved applications are stored here, together with their expiration date.',
            side: 'top' } }
      );

      if (document.querySelector('#tab-completed [data-label="Expiration Date"]')) {
        steps.push(
          { element: goTab('tab-completed', '#tab-completed [data-label="Expiration Date"]'),
            popover: { title: 'Expiration Date',
              description: 'The date the application expires. Applications that are expiring soon ' +
                'or already expired also appear in the notification bell.',
              side: 'top' } }
        );
      }
    }

    // ---- EDIT APPLICATIONS ----
    steps.push(
      { element: '[data-tour="nav-edit"]',
        popover: { title: 'Edit Applications',
          description: 'Update the details and files of existing applications.',
          side: 'right' } }
    );

    // Edit Applications page-only steps (skipped on other pages)
    let hasEditModalSteps = false;
    if (document.querySelector('[data-tour="edit-table"]')) {
      steps.push(
        { element: '[data-tour="edit-search"]',
          popover: { title: 'Search',
            description: 'Filter the list by Tracking ID, title, or any text in the row.',
            side: 'bottom' } },

        { element: '[data-tour="edit-table"]',
          popover: { title: 'Applications List',
            description: 'Chairpersons see applications from their own campus; Directors see all campuses.',
            side: 'top' } }
      );

      if (document.querySelector('.app-row .edit-btn')) {
        hasEditModalSteps = true;

        steps.push(
          { element: '.app-row .edit-btn',
            popover: { title: 'Edit',
              description: 'Click to open the edit window for an application. Click Next and we will open one.',
              side: 'left',
              onNextClick: () => {
                openFirstEditModal();
                setTimeout(() => tour.moveNext(), 400); // hintayin ang modal animation
              } } },

          { element: '[data-tour="edit-modal"]',
            popover: { title: 'Edit Window',
              description: 'Change the title, abstract, classification, applicant, campus, and department here.',
              side: 'left',
              onPrevClick: () => {
                closeEditModalSafe();
                setTimeout(() => tour.movePrevious(), 100);
              } } },

          { element: '[data-tour="edit-authors"]',
            popover: { title: 'Authors',
              description: 'Add or remove authors. At least one author is required.',
              side: 'left' } },

          { element: '[data-tour="edit-ipophil"]',
            popover: { title: 'IPOPHIL Submission',
              description: 'Set the submission dates and tick <b>Submitted to IPOPHIL</b> once filed.',
              side: 'left' } },

          { element: '[data-tour="edit-files"]',
            popover: { title: 'Upload Files',
              description: 'Upload a new file only if you want to replace the current one. ' +
                'Leave it empty to keep the existing file.',
              side: 'left' } },

          { element: '[data-tour="edit-save"]',
            popover: { title: 'Save or Cancel',
              description: 'Save Changes updates the application; Cancel closes this window without saving.',
              side: 'top',
              onNextClick: () => {
                closeEditModalSafe(); // para makita ulit ang sidebar
                setTimeout(() => tour.moveNext(), 100);
              } } }
        );
      }
    }

    // ---- CREATE APPLICATION ----
    steps.push(
      { element: '[data-tour="nav-create"]',
        popover: { title: 'Create Application',
          description: 'Start a new application.',
          side: 'right',
          // Kung galing sa modal steps, buksan ulit ang modal pag Back
          onPrevClick: () => {
            if (hasEditModalSteps) {
              openFirstEditModal();
              setTimeout(() => tour.movePrevious(), 400);
            } else {
              tour.movePrevious();
            }
          } } }
    );

    // Create Application page-only steps (skipped on other pages)
    if (document.querySelector('[data-tour="create-form"]')) {
      steps.push(
        { element: '[data-tour="create-progress"]',
          popover: { title: 'Application Steps',
            description: 'The form has 4 steps. This bar shows which step you are on and how much is left.',
            side: 'bottom' } },

        { element: createStep(1, '[data-tour="create-basic"]'),
          popover: { title: 'Step 1: Basic Information',
            description: 'Enter the <b>title</b> and choose the <b>classification</b> ' +
              '(Copyright, Patent, Trademark, Utility Model, or Industrial Design).',
            side: 'top' } },

        { element: createStep(1, '[data-tour="create-authors"]'),
          popover: { title: 'Inventors / Authors',
            description: 'Type the main author, then click <b>+</b> to add co-authors. ' +
              'Click <b>&ndash;</b> to remove one.',
            side: 'top' } },

        { element: createStep(2, '[data-tour="create-applicant"]'),
          popover: { title: 'Step 2: Applicant',
            description: 'Enter the applicant name, then pick the <b>campus</b>. ' +
              'The department list loads based on the campus you choose.',
            side: 'top' } },

        { element: createStep(3, '[data-tour="create-dates"]'),
          popover: { title: 'Step 3: Filing Dates',
            description: 'Set the date filed to ITSO and to IPOPHL. ' +
              'Tick <b>Submitted to IPOPHL</b> only if it was already submitted.',
            side: 'top' } },

        { element: createStep(4, '[data-tour="create-abstract"]'),
          popover: { title: 'Step 4: Abstract',
            description: 'Briefly describe the work. The abstract is required if you will not upload a Project File PDF.',
            side: 'top' } },

        { element: createStep(4, '[data-tour="create-files"]'),
          popover: { title: 'Upload Files',
            description: 'Upload the application form, project file, endorsement letter, application fee receipt, ' +
              'and issued certificate (if any). Maximum size is 100MB per file. Most files must be PDF.',
            side: 'top' } },

        { element: createStep(4, '[data-tour="create-nav"]'),
          popover: { title: 'Submit',
            description: 'Click <b>Submit Application</b> when everything is ready. ' +
              'Your progress is saved as a draft in this browser, but uploaded files are not, ' +
              'so re-upload them if you come back.',
            side: 'top' } }
      );
    }

    // Reports page-only steps (skipped on other pages)
if (document.querySelector('[data-tour="rep-campus"]')) {
  steps.push(
          { element: '[data-tour="nav-form"]',
        popover: { title: 'Application Forms',
          description: 'Access the application forms.',
          side: 'right' } },
    { element: '[data-tour="rep-campus"]',
      popover: { title: 'Campus',
        description: 'Select a campus to load its report. Chairpersons can only view their own campus; ' +
          'Directors can view all campuses, including applications with no campus assigned.',
        side: 'bottom' } },

    { element: '[data-tour="rep-export"]',
      popover: { title: 'Generate PDF',
        description: 'Export the report as a PDF: <b>Graph Only</b>, or <b>Graph/Table</b>. ' +
          'These are enabled once a campus is selected and there are matching applications.',
        side: 'bottom' } }
  );

  if (document.querySelector('[data-tour="rep-department"]')) {
    steps.push(
      { element: '[data-tour="rep-department"]',
        popover: { title: 'Department',
          description: 'Narrow the report to one department. Leave it on All Departments to include everything in the campus.',
          side: 'bottom' } },

      { element: '[data-tour="rep-classification"]',
        popover: { title: 'Classification',
          description: 'Filter by Copyright, Patent, Trademark, Utility Model, or Industrial Design. ' +
            'This filter applies to the page only, not to the PDF export.',
          side: 'bottom' } },

      { element: '[data-tour="rep-daterange"]',
        popover: { title: 'Date Range',
          description: 'Filter by the date filed to ITSO. Pick dates on the calendars or use a preset like Last 7 days. ' +
            'Click <b>Apply</b> to filter, or <b>Clear</b> to remove it.',
          side: 'left' } }
    );
  }

  if (document.querySelector('[data-tour="rep-results"]')) {
    steps.push(
      { element: '[data-tour="rep-results"]',
        popover: { title: 'Report Table',
          description: 'Applications grouped by classification. Each row shows the tracking ID, title, department, authors, status, and filing date.',
          side: 'top' } }
    );
  }
}

    // ---- NATITIRANG NAV ----
    steps.push(
      { element: '[data-tour="nav-accounts"]',
        popover: { title: 'Manage Accounts',
          description: 'Approve or manage user accounts. A number badge means accounts are waiting for approval.',
          side: 'right' } },
      { element: '[data-tour="nav-trash"]',
        popover: { title: 'Trash Bin',
          description: 'Deleted items are stored here.',
          side: 'right' } },
      { element: '[data-tour="nav-tour"]',
        popover: { title: 'Take a Tour',
          description: 'Click here anytime to replay this tour.',
          side: 'right' } },
      { element: '#toggleBtn',
        popover: { title: 'Collapse Sidebar',
          description: 'Click to collapse or expand the menu.',
          side: 'bottom' } }
    );

    // Alisin ang mga step na ang element ay wala sa DOM (hal. nav item na wala sa role)
    const finalSteps = steps.filter(s => {
      if (!s.element) return true;                  // welcome step
      if (typeof s.element === 'function') return true;
      return !!document.querySelector(s.element);
    });

    tour = driverFn({
      showProgress: true,
      allowClose: true,
      nextBtnText: 'Next',
      prevBtnText: 'Back',
      doneBtnText: 'Finish',
      popoverClass: 'itso-tour',
      overlayColor: '#000',
      overlayOpacity: 0.6,
      stagePadding: 6,
      stageRadius: 8,
      onDestroyed: () => {
        // Isara ang edit modal kung nakabukas pa
        closeEditModalSafe();

        // Ibalik sa Pending tab pagkatapos ng tour
        if (document.querySelector('[data-tour="rev-tabs"]') && typeof showTab === 'function') {
          const btn = document.querySelector('.arrow-tab[onclick*="tab-pending"]');
          if (btn) showTab('tab-pending', btn);
        }

        // Ibalik sa Step 1 ang Create Application form
        if (document.querySelector('[data-tour="create-form"]') &&
            typeof currentStep !== 'undefined' && typeof updateStep === 'function') {
          currentStep = 1;
          updateStep();
        }
      },
      steps: finalSteps
    });

    return tour;
  }

  window.initAdminTour = function (userId, role) {
    // Buuin ang tour sa mismong pag-click para fresh ang DOM checks
    document.addEventListener('click', function (e) {
      const btn = e.target.closest('#startTourBtn');
      if (!btn) return;
      e.preventDefault();
      buildTour(userId, role).drive();
    });
  };
})();