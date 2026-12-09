<?php

// --- Campus scoping (Chairperson lang, Director makikita lahat) ---
$currentCampusId = $_SESSION['campus_id'] ?? null;
$campusFilterParam = null;
$campusFilterSql = "";

if ($_SESSION['role'] === 'Chairperson' && !empty($currentCampusId)) {
    $campusFilterParam = (int)$currentCampusId;
    // Include applications where campus matches OR (campus is NULL but submitter is from chairperson's campus)
    $campusFilterSql = " AND (campus_id = " . (int)$currentCampusId . " 
                         OR (campus_id IS NULL AND created_by_user_id IN (SELECT id FROM users WHERE campus_id = " . (int)$currentCampusId . ")))";
}

$currentYear = date('Y');
$selectedYear = isset($_GET['year']) ? (int)$_GET['year'] : $currentYear;

// Query for monthly data (filtered by selected year)
$monthlyData = [];

$stmt = $conn->prepare("
    SELECT MONTH(date_submitted_to_itso) AS month, COUNT(*) AS total 
    FROM intellectual_properties 
    WHERE date_submitted_to_itso IS NOT NULL 
      AND YEAR(date_submitted_to_itso) = ?
      AND tracking_id IS NOT NULL AND tracking_id != ''
      AND deleted_at IS NULL
      $campusFilterSql
    GROUP BY MONTH(date_submitted_to_itso)
");
$stmt->bind_param("i", $selectedYear);

$stmt->execute();
$result = $stmt->get_result();

while ($row = $result->fetch_assoc()) {
    $monthlyData[(int)$row['month']] = (int)$row['total'];
}
$stmt->close();

// Ensure all 12 months are present
for ($m = 1; $m <= 12; $m++) {
    if (!isset($monthlyData[$m])) {
        $monthlyData[$m] = 0;
    }
}

ksort($monthlyData);

// Approved submissions per month
$approvedMonthlyData = [];

$stmt = $conn->prepare("
    SELECT MONTH(date_submitted_to_itso) AS month, COUNT(*) AS total
    FROM intellectual_properties
    WHERE status='completed'
      AND YEAR(date_submitted_to_itso) = ?
      AND deleted_at IS NULL
      $campusFilterSql
    GROUP BY MONTH(date_submitted_to_itso)
");
$stmt->bind_param("i", $selectedYear);

$stmt->execute();
$resultApproved = $stmt->get_result();

while ($row = $resultApproved->fetch_assoc()) {
    $approvedMonthlyData[(int)$row['month']] = (int)$row['total'];
}
$stmt->close();

for ($m = 1; $m <= 12; $m++) {
    if (!isset($approvedMonthlyData[$m])) {
        $approvedMonthlyData[$m] = 0;
    }
}
ksort($approvedMonthlyData);

// Compute approval rate %
$approvalRate = [];
for ($m = 1; $m <= 12; $m++) {
    if ($monthlyData[$m] > 0) {
        $approvalRate[$m] = round(($approvedMonthlyData[$m] / $monthlyData[$m]) * 100, 1);
    } else {
        $approvalRate[$m] = 0;
    }
}

$totalSubmissions = array_sum($monthlyData);
$totalApproved = array_sum($approvedMonthlyData);
$averageApprovalRate = ($totalSubmissions > 0) ? round(($totalApproved / $totalSubmissions) * 100, 1) : 0;

// --- Statistics ---

$approved_count = 0;
$stmt = $conn->prepare("SELECT COUNT(*) as approved_count FROM intellectual_properties WHERE status = 'Completed' AND tracking_id IS NOT NULL AND tracking_id != '' AND deleted_at IS NULL $campusFilterSql");
$stmt->execute();
$result_approved = $stmt->get_result();
if ($result_approved && $result_approved->num_rows > 0) {
    $approved_count = $result_approved->fetch_assoc()['approved_count'];
}
$stmt->close();

$rejected_count = 0;
$stmt = $conn->prepare("SELECT COUNT(*) as rejected_count FROM intellectual_properties WHERE status = 'Pending' AND tracking_id IS NOT NULL AND tracking_id != '' AND deleted_at IS NULL $campusFilterSql");
$stmt->execute();
$result_rejected = $stmt->get_result();
if ($result_rejected && $result_rejected->num_rows > 0) {
    $rejected_count = $result_rejected->fetch_assoc()['rejected_count'];
}
$stmt->close();

$ongoing_count = 0;
$stmt = $conn->prepare("SELECT COUNT(*) as ongoing_count FROM intellectual_properties WHERE status = 'Ongoing' AND tracking_id IS NOT NULL AND tracking_id != '' AND deleted_at IS NULL $campusFilterSql");
$stmt->execute();
$result_ongoing = $stmt->get_result();
if ($result_ongoing && $result_ongoing->num_rows > 0) {
    $ongoing_count = $result_ongoing->fetch_assoc()['ongoing_count'];
}
$stmt->close();

$all_count = 0;
$stmt = $conn->prepare("SELECT COUNT(*) as all_count FROM intellectual_properties WHERE tracking_id IS NOT NULL AND tracking_id != '' AND deleted_at IS NULL $campusFilterSql");
$stmt->execute();
$result_all = $stmt->get_result();
if ($result_all && $result_all->num_rows > 0) {
    $all_count = $result_all->fetch_assoc()['all_count'];
}
$stmt->close();

$pending_count = 0;
$stmt = $conn->prepare("SELECT COUNT(*) AS total FROM intellectual_properties WHERE status='pending' AND tracking_id IS NOT NULL AND tracking_id != '' AND deleted_at IS NULL $campusFilterSql");
$stmt->execute();
$result_pending = $stmt->get_result();
if ($result_pending && $result_pending->num_rows > 0) {
    $pending_count = $result_pending->fetch_assoc()['total'];
}
$stmt->close();

$active_users = $conn->query("SELECT COUNT(*) AS total FROM users WHERE status='approved'")->fetch_assoc()['total'];

?>

<div style="background: #e2f6fc56; padding: 25px; border-radius: 10px;">
    
<!-- Card Section -->
<div class="cardBox" data-tour="dash-stats">

    <!-- All Data -->
    <div class="card all">
        <div>
            <div class="numbers"><?php echo $all_count; ?></div>
            <div class="cardName">All Applications</div>
        </div>
        <div class="iconBx">
            <i class="fas fa-database"></i>
        </div>
    </div>

    <!-- Approved -->
    <div class="card completed">
        <div>
            <div class="numbers"><?php echo $approved_count; ?></div>
            <div class="cardName">Completed</div>
        </div>
        <div class="iconBx">
            <i class="fas fa-check-circle"></i>
        </div>
    </div>

    <!-- Pending Review -->
    <div class="card pending">
        <div>
            <div class="numbers"><?php echo $pending_count; ?></div>
            <div class="cardName">Pending Review</div>
        </div>
        <div class="iconBx">
            <i class="fas fa-exclamation-circle"></i>
        </div>
    </div>

    <!-- Approval Rate -->
<div class="card ongoing">
    <div>
        <div class="numbers"><?php echo $averageApprovalRate; ?>%</div>
        <div class="cardName">Approval Rate</div>
    </div>
    <div class="iconBx">
        <i class="fas fa-chart-bar"></i>
    </div>
</div>
</div>

<!-- Chart Section -->
<div class="charts" style="display: flex; flex-wrap: wrap; gap: 15px; margin-top: 20px;">
    <div data-tour="dash-pie" style="flex: 1; min-width: 250px; background: #f0f0f035; padding: 10px; border-radius: 8px; box-shadow: 0 1px 4px rgba(0,0,0,0.42);">
        <h4 style="text-align:center; font-size:14px; margin-bottom:8px;">📊 Applications Overview (Pie)</h4>
        <canvas id="pieChart" style="max-height:220px;"></canvas>
    </div>

    <div data-tour="dash-bar" style="flex: 1; min-width: 250px; background: #f0f0f035; padding: 10px; border-radius: 8px; box-shadow: 0 1px 4px rgba(0, 0, 0, 0.42);">
    <?php
$years = [];

$stmt = $conn->prepare("
    SELECT DISTINCT YEAR(date_submitted_to_itso) AS year 
    FROM intellectual_properties 
    WHERE date_submitted_to_itso IS NOT NULL 
      AND deleted_at IS NULL
      $campusFilterSql
    ORDER BY year DESC
");
$stmt->execute();
$yearResult = $stmt->get_result();

while ($row = $yearResult->fetch_assoc()) {
    $years[] = $row['year'];
}
$stmt->close();
?>

<!-- Year filter -->
<form method="GET" style="margin-bottom: 10px; text-align:center;">
    <label for="year" style="font-size:14px;"><i class="fas fa-calendar-alt"></i> Select Year:</label>
    <select name="year" id="year" onchange="this.form.submit()" 
        style="padding:4px 8px; border-radius:6px; border:1px solid #ccc;">
        <?php foreach ($years as $year): ?>
            <option value="<?php echo $year; ?>" 
                <?php echo ($year == $selectedYear) ? 'selected' : ''; ?>>
                <?php echo $year; ?>
            </option>
        <?php endforeach; ?>
    </select>
</form>    
    <h4 style="text-align:center; font-size:14px; margin-bottom:8px;"></h4>
        <canvas id="barChart" style="max-height:220px;"></canvas>
    </div>
</div>

<!-- Recent Activity Section -->
<section class="recent-activity" data-tour="dash-activity">
  <div class="section-header">
    <h2>Recent Activity</h2>
  </div>

<?php
include 'db_connect.php';
date_default_timezone_set('Asia/Manila');

$activities = [];

$stmt = $conn->prepare("
    (SELECT tracking_id AS id, title AS name, classification AS type, date_submitted_to_itso AS date_action, 'New Application Submitted' AS activity_type
     FROM intellectual_properties
     WHERE date_submitted_to_itso IS NOT NULL
       AND deleted_at IS NULL
       $campusFilterSql)
    UNION ALL
    (SELECT tracking_id AS id, title AS name, classification AS type, updated_at AS date_action, CONCAT('Status updated to ', status) AS activity_type
     FROM intellectual_properties
     WHERE updated_at IS NOT NULL
       AND deleted_at IS NULL
       $campusFilterSql)
    ORDER BY date_action DESC
    LIMIT 5
");
$stmt->execute();
$result = $stmt->get_result();

if ($result && $result->num_rows > 0) {
    while ($row = $result->fetch_assoc()) {
        $activity = htmlspecialchars($row['activity_type']);
        $name = htmlspecialchars($row['name'] ?? '');
        $type = htmlspecialchars($row['type'] ?? '');
        $date = !empty($row['date_action']) ? date("F d, Y", strtotime($row['date_action'])) : 'N/A';

        echo "
        <div class='activity-card'>
          <div class='activity-icon'>
            <i class='fas fa-bell'></i>
          </div>
          <div class='activity-details'>
            <h3>{$activity}</h3>
            <p><strong>Tracking ID:</strong> {$row['id']}</p>
            <p><strong>Title:</strong> {$name}</p>
            <p><strong>Type:</strong> {$type}</p>
            <p class='submitted'><i class='fas fa-calendar' style='vertical-align: middle; margin-right: 5px;'></i>{$date}</p>
          </div>
        </div>
        ";
    }
} else {
    echo '<p class="no-activity">No recent activities found.</p>';
}
?>
</section>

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

</div>


<script src="assets/libs/chart.js/chart.umd.min.js"></script>
<script>
    const completed = <?php echo $approved_count; ?>;
    const pending = <?php echo $rejected_count; ?>;
    const ongoing = <?php echo $ongoing_count; ?>;
    const total = <?php echo $all_count; ?>;

    // Pie Chart
    new Chart(document.getElementById("pieChart"), {
        type: "pie",
        data: {
            labels: ["Completed", "Pending", "Ongoing"],
            datasets: [{
                data: [completed, pending, ongoing],
                backgroundColor: ["#2ecc7090", "#f1c40f90", "#3498db90"],
                borderColor: "#fff",
                borderWidth: 2
            }]
        },
        options: {
            responsive: true,
            plugins: {
                legend: {
                    position: "bottom"
                }
            }
        }
    });

// Bar Chart
const ctxBar = document.getElementById('barChart').getContext('2d');

const showValuePlugin = {
  id: 'showValue',
  afterDatasetsDraw(chart) {
    const { ctx } = chart;
    chart.data.datasets.forEach((dataset, i) => {
      const meta = chart.getDatasetMeta(i);
      meta.data.forEach((bar, index) => {
        const value = dataset.data[index];
        ctx.save();
        ctx.fillStyle = '#334155';
        ctx.font = 'bold 12px sans-serif';
        ctx.textAlign = 'center';
        ctx.fillText(value, bar.x, bar.y - 6);
        ctx.restore();
      });
    });
  }
};

const monthlyDataValues = <?php echo json_encode(array_values($monthlyData)); ?>;

new Chart(ctxBar, {
    type: 'bar',
    data: {
        labels: [
            "Jan","Feb","Mar","Apr","May","Jun",
            "Jul","Aug","Sep","Oct","Nov","Dec"
        ],
        datasets: [{
            label: "Submissions per Month",
            data: monthlyDataValues,
            backgroundColor: "rgba(54, 162, 235, 0.6)",
            borderColor: "rgba(54, 162, 235, 0.6)",
            borderWidth: 1,
            borderRadius: 6
        }]
    },
    plugins: [showValuePlugin],
    options: {
        responsive: true,
        layout: {
            padding: { top: 5 }
        },
        plugins: {
            legend: { display: false },
            title: {
                display: true,
                text: "📈 Intellectual Properties Submitted per Month",
                font: { size: 14 },
                padding: { bottom: 20 }
            }
        },
        scales: {
            y: {
                beginAtZero: true,
                suggestedMax: Math.ceil(Math.max(...monthlyDataValues) * 1.2),
                ticks: { stepSize: Math.ceil(Math.max(...monthlyDataValues) / 8) || 1 }
            }
        }
    }
});
// Chat Widget Functionality
const chatToggle = document.getElementById('chatToggle');
const chatBox = document.getElementById('chatBox');
const closeChat = document.getElementById('closeChat');
const chatMessages = document.getElementById('chatMessages');
const chatInput = document.getElementById('chatInput');
const sendChat = document.getElementById('sendChat');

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
        addBubble("Please enter an Tracking ID", "error");
        return;
    }

    addBubble("You: " + input, "user");
    chatInput.value = '';

        fetch('itsobot.php?tracking_id=' + encodeURIComponent(input))
            .then(res => res.json())
            .then(data => {
                if(data.success) addBubble(data.message, "system");
                else addBubble(data.message, "error");
            })
            .catch(err => addBubble("Error: Unable to fetch data.", "error"));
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
    if (chatBox) {
        chatBox.style.display = 'flex';
        showWelcome();
    }
});

function toggleNotifDropdown() {
  const dropdown = document.getElementById('notifDropdown');
  if (dropdown) {
    dropdown.style.display = (dropdown.style.display === 'block') ? 'none' : 'block';
  }
}

window.addEventListener('click', function(e) {
  if (!e.target.closest('.notif-bell')) {
    const dropdown = document.getElementById('notifDropdown');
    if (dropdown) {
      dropdown.style.display = 'none';
    }
  }
});

// ===== REALTIME ADMIN DASHBOARD UPDATES =====
function updateAdminDashboard() {
  console.log('🔄 Admin Dashboard: Fetching updates...');
  
  fetch('admin_includes/fetch_admin_dashboard_counts.php')
    .then(res => {
      console.log('Admin fetch response status:', res.status);
      return res.json();
    })
    .then(data => {
      if (!data.success) {
        console.error('❌ Admin dashboard update failed:', data.error || 'Unknown error');
        return;
      }

      console.log('📦 Admin data received from server:', {
        timestamp: data.timestamp,
        counts: data.counts
      });

      const counts = data.counts;
      
      const allCard = document.querySelector('.card.all .numbers');
      const approvedCard = document.querySelector('.card.completed .numbers');
      const pendingCard = document.querySelector('.card.pending .numbers');
      const approvalRateCard = document.querySelector('.card.ongoing .numbers');
      
      if (allCard) allCard.textContent = counts.all;
      if (approvedCard) approvedCard.textContent = counts.approved;
      if (pendingCard) pendingCard.textContent = counts.pending;
      if (approvalRateCard) approvalRateCard.textContent = counts.approval_rate + '%';
      
      if (typeof Chart !== 'undefined') {
        const pieChartCanvas = document.getElementById('pieChart');
        if (pieChartCanvas) {
          const existingChart = Chart.getChart(pieChartCanvas);
          if (existingChart) {
            existingChart.data.datasets[0].data = [counts.approved, counts.pending, counts.ongoing];
            existingChart.update('none');
          }
        }
      }

      console.log('✅ Admin dashboard updated at ' + new Date().toLocaleTimeString());
      console.log('Counts:', data.counts);
    })
    .catch(err => {
      console.error('❌ Error fetching admin dashboard updates:', err);
    });
}

console.log('🔄 Admin Dashboard: Starting realtime updates (5 second interval)');
setInterval(updateAdminDashboard, 5000);

setTimeout(() => {
  console.log('🔄 Running initial admin dashboard update...');
  updateAdminDashboard();
}, 2000);

</script>