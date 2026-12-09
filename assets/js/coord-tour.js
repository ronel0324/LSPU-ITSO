(function () {
  const driverFn = window.driver.js.driver;

  // BAGO: helpers
  const getStep = () => (typeof currentStep !== 'undefined' ? currentStep : 1);
  let startStep = 1;

  // ilipat muna sa tamang step ng form, tapos hanapin ang data-tour
  const at = (step, name) => () => {
    window.goToStep(step);
    return document.querySelector('[data-tour="' + name + '"]');
  };

  function buildTour(userId) {
    const steps = [
      { popover: { title: 'Welcome, Coordinator!',
          description: 'Here is a quick tour of the system.' } },

      { element: '[data-tour="nav-dashboard"]',
        popover: { title: 'Dashboard',
          description: 'Your home page. It shows the status of your applications at a glance.',
          side: 'right' } }
    ];

    // Dashboard-only steps (skipped on other pages)
    if (document.querySelector('[data-tour="dash-stats"]')) {
      steps.push(
        { element: '[data-tour="dash-stats"]',
          popover: { title: 'Overall Statistics',
            description: 'A summary of your department\'s applications:' +
              '<ul style="padding-left:18px; margin:6px 0 0;">' +
              '<li><b>Pending Review</b>: awaiting action</li>' +
              '<li><b>Ongoing</b>: currently under review</li>' +
              '<li><b>Completed</b>: finished reviews, with the count for this month</li>' +
              '<li><b>Approval Rate</b>: the percentage of all applications that are completed</li>' +
              '</ul>',
            side: 'bottom' } },

        { element: '[data-tour="dash-revision"]',
          popover: { title: 'For Revision',
            description: 'Applications returned by the Chairperson or Director because ' +
              'some information is missing or needs correction. Update these applications ' +
              'and resubmit them. Click a tracking ID to copy it.',
            side: 'right' } },

        { element: '[data-tour="dash-monthly"]',
          popover: { title: 'Monthly Submissions',
            description: 'The number of applications submitted each month. ' +
              'Use the year dropdown to view other years.',
            side: 'left' } },

        { element: '[data-tour="dash-activity"]',
          popover: { title: 'Recent Activity',
            description: 'The latest notifications and application updates appear here.',
            side: 'left' } }
      );
    }

    steps.push(
      { element: '[data-tour="nav-content"]',
        popover: { title: 'Intellectual Properties', description: 'View and manage all IP records here.', side: 'right' } }
    );

    // Intellectual Properties page-only steps (skipped on other pages)
    if (document.querySelector('[data-tour="ip-table"]')) {
      steps.push(
        { element: '[data-tour="ip-search"]',
          popover: { title: 'Search',
            description: 'Type a title, author, tracking ID, or any keyword to quickly filter the list.',
            side: 'bottom' } },

        { element: '[data-tour="ip-filter"]',
          popover: { title: 'Filter by Status',
            description: 'Show only applications that are For Revision, Pending, Ongoing, or Completed.',
            side: 'left' } },

        { element: '[data-tour="ip-bell"]',
          popover: { title: 'Notifications',
            description: 'Updates on your applications appear here.',
            side: 'bottom' } },

        { element: '[data-tour="ip-table"]',
          popover: { title: 'Your Applications',
            description: 'All applications for your department and campus. ' +
              'Each row shows the authors, classification, status, important dates, and remarks.',
            side: 'top' } }
      );

      if (document.querySelector('.table-container tbody tr')) {
        steps.push(
          { element: '.table-container tbody tr:first-child td:first-child',
            popover: { title: 'Title & Tracking ID',
              description: 'Click the tracking ID to copy it. Use it to track an application in the chatbot.',
              side: 'right' } },

          { element: '.table-container tbody tr:first-child .status-badge',
            popover: { title: 'Status',
              description: '<ul style="padding-left:18px; margin:6px 0 0;">' +
                '<li><b>Pending</b>: awaiting action</li>' +
                '<li><b>Ongoing</b>: under review</li>' +
                '<li><b>For Revision</b>: returned, needs correction</li>' +
                '<li><b>Completed</b>: review finished</li>' +
                '</ul>',
              side: 'left' } },

          { element: '.table-container tbody tr:first-child .update-badge',
            popover: { title: 'Update',
              description: 'Edit the details or upload new files for this application. ' +
                'Use this to fix an application marked For Revision.',
              side: 'left' } },

          { element: '.table-container tbody tr:first-child .view-badge',
            popover: { title: 'View',
              description: 'See the full details and open the uploaded files.',
              side: 'left' } },

          { element: '.table-container tbody tr:first-child .delete-badge',
            popover: { title: 'Move to Trash',
              description: 'Deleted applications go to the Trash Bin and are permanently removed after 30 days.',
              side: 'left' } }
        );
      }

      steps.push(
        { element: '[data-tour="ip-pagination"]',
          popover: { title: 'Pagination',
            description: 'Applications are shown 10 per page. Use these buttons to move between pages.',
            side: 'top' } }
      );
    }

    // BAGO: hinati ang dating huling steps.push; nav-create muna
    steps.push(
      { element: '[data-tour="nav-create"]',
        popover: { title: 'Create Application', description: 'Start a new application.', side: 'right' } }
    );

    // BAGO: Create Application page-only steps (skipped on other pages)
    if (document.querySelector('#application-form-steps')) {
      steps.push(
        { element: at(1, 'app-progress'),
          popover: { title: 'New IP Application', description: 'The application is filled out in 4 steps.', side: 'bottom' } },

        { element: at(1, 'app-title'),
          popover: { title: 'Title', description: 'Enter the title of the invention or work.', side: 'bottom' } },
        { element: at(1, 'app-authors'),
          popover: { title: 'Inventors / Authors', description: 'Enter the main author, then click <b>+</b> to add co-authors.', side: 'bottom' } },
        { element: at(1, 'app-classification'),
          popover: { title: 'Classification', description: 'Copyright, Patent, Trademark, Utility Model, or Industrial Design.', side: 'top' } },
        { element: at(1, 'app-next'),
          popover: { title: 'Next', description: 'Move to the next step. Required fields (red *) must be filled first.', side: 'top' } },

        { element: at(2, 'app-applicant'),
          popover: { title: 'Applicant Name', description: 'The person or group filing the application.', side: 'bottom' } },
        { element: at(2, 'app-campus'),
          popover: { title: 'Campus', description: 'Select the campus. This loads the matching departments.', side: 'bottom' } },
        { element: at(2, 'app-department'),
          popover: { title: 'Department', description: 'Select the department after choosing a campus.', side: 'top' } },

        { element: at(3, 'app-date-itso'),
          popover: { title: 'Date Filed to ITSO', description: 'The date the application was filed with ITSO.', side: 'bottom' } },
        { element: at(3, 'app-date-ipophl'),
          popover: { title: 'Date Filed to IPOPHL', description: 'The date it was filed with IPOPHL, if already filed.', side: 'bottom' } },
        { element: at(3, 'app-submitted'),
          popover: { title: 'Submitted to IPOPHL', description: 'Check this only if already submitted to IPOPHL.', side: 'top' } },

        { element: at(4, 'app-abstract'),
          popover: { title: 'Abstract', description: 'Briefly describe the work. <b>Required if you will not upload a Project File (PDF)</b>.', side: 'top' } },
        { element: at(4, 'app-files'),
          popover: { title: 'Upload Files',
            description: '<ul style="padding-left:18px; margin:6px 0 0;">' +
              '<li><b>Application Form</b>, <b>Project File</b>, <b>Endorsement Letter</b>: PDF only</li>' +
              '<li><b>Application Fee</b>: IPOPHL receipt (PDF, JPG, or PNG)</li>' +
              '<li><b>Issued Certificate</b>: optional</li>' +
              '</ul><p style="margin-top:6px;">Maximum size is 100MB per file.</p>',
            side: 'top' } },
        { element: at(4, 'app-submit'),
          popover: { title: 'Submit Application', description: 'When everything is complete, click here to submit.', side: 'top' } }
      );
    }

    // BAGO: natitirang sidebar steps
    steps.push(
      { element: '[data-tour="nav-form"]',
        popover: { title: 'Application Form', description: 'Access the application form.', side: 'right' } },
      { element: '[data-tour="nav-trash"]',
        popover: { title: 'Trash Bin', description: 'Deleted items are stored here.', side: 'right' } },
      { element: '[data-tour="nav-tour"]',
        popover: { title: 'Take a Tour', description: 'Click here anytime to replay this tour.', side: 'right' } },
      { element: '#toggleSidebarBtn',
        popover: { title: 'Collapse Sidebar', description: 'Click to collapse or expand the menu.', side: 'bottom' } }
    );

    return driverFn({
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
      // BAGO: ibalik ang form sa dating step
      onDestroyed: () => {
        localStorage.setItem('coordTourDone_' + userId, 'true');
        if (window.goToStep && document.querySelector('#application-form-steps')) {
          window.goToStep(startStep);
        }
      },
      steps: steps
    });
  }

  window.initCoordTour = function (userId) {
    const tour = buildTour(userId);

    document.getElementById('startTourBtn')?.addEventListener('click', (e) => {
      e.preventDefault();
      startStep = getStep();   // BAGO: itala ang step bago mag-start
      tour.drive();
    });
  };
})();