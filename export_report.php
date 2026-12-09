<?php
// IMPORTANT: session_start() must be the very first thing in the file —
// walang ibang require/include/echo/whitespace bago ito, kundi mababasag
// yung binary PDF output pag may na-output na kahit konting text (headers
// already sent warning) bago pa man mag-stream ang PDF.
if (session_status() == PHP_SESSION_NONE) session_start();

// Never echo PHP errors/warnings/deprecations into this script's output —
// binary PDF stream ang inililikha dito, kaya kahit konting text na
// naka-leak (hal. mula sa null values sa legacy/unassigned records)
// ay sisira sa buong PDF file na natatanggap ng browser.
ini_set('display_errors', '0');
error_reporting(E_ALL); // panatilihing naka-log pa rin sa error log, wag lang ipakita sa output

require 'dompdf/autoload.inc.php';
use Dompdf\Dompdf;

include 'db_connect.php';
require_once 'includes/jpgraph/src/jpgraph.php';
require_once 'includes/jpgraph/src/jpgraph_pie.php';
require_once 'includes/jpgraph/src/jpgraph_pie3d.php';
require_once 'includes/jpgraph/src/jpgraph_bar.php';

// ---- SAME AUTH/PERMISSION RULES AS reports.php ----
if (!isset($_SESSION['username']) ||
   ($_SESSION['role'] != "Chairperson" && $_SESSION['role'] != "Director")) {
    header("Location: login.php");
    exit();
}
$currentRole = $_SESSION['role'];
$currentCampusId = $_SESSION['campus_id'] ?? null;

// --- Campus mandatory ---
if (empty($_GET['campus'])) {
    die("Error: You must select a Campus to generate the PDF.");
}

$campusFilter = $_GET['campus'];
$departmentFilter = $_GET['department_id'] ?? null;
$startDate = isset($_GET['start_date']) && !empty($_GET['start_date']) ? $conn->real_escape_string($_GET['start_date']) : null;
$endDate = isset($_GET['end_date']) && !empty($_GET['end_date']) ? $conn->real_escape_string($_GET['end_date']) : null;
$classificationFilter = isset($_GET['classification']) && $_GET['classification'] !== '' ? $conn->real_escape_string($_GET['classification']) : null;

// "Unassigned" campus — Director role lang ang pwede
$isUnassignedFilter = ($campusFilter === 'unassigned');
if ($isUnassignedFilter && $currentRole !== 'Director') {
    die("Error: You are not allowed to export this filter.");
}

// Chairperson — palaging i-force sa sariling campus, kahit ano pa ang laman ng URL
if ($currentRole === 'Chairperson') {
    if (empty($currentCampusId) || $campusFilter !== (string)$currentCampusId) {
        die("Error: You are not allowed to export this campus.");
    }
}

// Department full names
$departmentNames = [
    'CCS' => 'College of Computer Studies',
    'CFND' => 'College of Food Nutrition and Dietetics',
    'CIT' => 'College of Industrial Technology',
    'CTE' => 'College of Teacher Education',
    'CA' => 'College of Agriculture',
    'CAS' => 'College of Arts and Sciences',
    'CBAA' => 'College of Business, Administration and Accountancy',
    'COE' => 'College of Engineering',
    'CCJE' => 'College of Criminal Justice Education',
    'COF' => 'College of Fisheries',
    'CIHTM' => 'College of International Hospitality and Tourism Management',
    'CNAH' => 'College of Nursing and Allied Health',
    'COL' => 'College of Law',
];

// --- Get Campus Name ---
$campusName = 'N/A';
if ($isUnassignedFilter) {
    $campusName = 'Unassigned (No Campus)';
} elseif ($campusFilter) {
    $campusSQL = "SELECT campus_name FROM campuses WHERE campus_id = '".$conn->real_escape_string($campusFilter)."' LIMIT 1";
    $campusResult = $conn->query($campusSQL);
    if ($campusResult && $campusResult->num_rows > 0) {
        $campusRow = $campusResult->fetch_assoc();
        $campusName = $campusRow['campus_name'];
    }
}

// --- Build WHERE dynamically ---
if ($isUnassignedFilter) {
    $where = "WHERE ip.campus_id IS NULL";
} else {
    $where = "WHERE ip.campus_id = '".$conn->real_escape_string($campusFilter)."'";
}

if (!empty($departmentFilter)) {
    if ($departmentFilter === 'unassigned') {
        $where .= " AND ip.department_id IS NULL";
    } else {
        $where .= " AND ip.department_id = '".$conn->real_escape_string($departmentFilter)."'";
    }
}
if ($startDate) $where .= " AND DATE(ip.date_submitted_to_itso) >= '".$startDate."'";
if ($endDate) $where .= " AND DATE(ip.date_submitted_to_itso) <= '".$endDate."'";
if ($classificationFilter) $where .= " AND ip.classification = '".$classificationFilter."'";

// Alisin yung mga raw/model-feed records na walang tracking_id —
// hindi yun aktwal na application, kaya di dapat kasama sa report/export
$where .= " AND ip.tracking_id IS NOT NULL AND ip.tracking_id != ''";


// --- Query for chart ---
$chartSQL = "SELECT ip.status, COUNT(*) as total 
             FROM intellectual_properties ip 
             $where 
             GROUP BY ip.status";
$chartResult = $conn->query($chartSQL);
$statusCounts = ['Pending' => 0, 'Ongoing' => 0, 'Completed' => 0];
while ($row = $chartResult->fetch_assoc()) {
    if (isset($statusCounts[$row['status']])) $statusCounts[$row['status']] = (int)$row['total'];
}

$chartResult = $conn->query($chartSQL);
$statusCounts = ['Pending' => 0, 'Ongoing' => 0, 'Completed' => 0];

$hasData = false;
while ($row = $chartResult->fetch_assoc()) {
    if (isset($statusCounts[$row['status']])) {
        $statusCounts[$row['status']] = (int)$row['total'];
        if ($row['total'] > 0) $hasData = true;
    }
}

// If no data, stop execution
if (!$hasData) {
    echo "<script>alert('No applications found for your selected filters.'); window.history.back();</script>";
    exit;
}

// --- Query for Applications per Department ---
$deptSQL = "SELECT d.department_name, COUNT(*) as total
            FROM intellectual_properties ip
            LEFT JOIN departments d ON ip.department_id = d.department_id
            $where
            GROUP BY d.department_name
            ORDER BY total DESC";

$deptResult = $conn->query($deptSQL);

$deptLabels = [];      // short codes for x-axis (won't get cut off)
$deptLegend = [];      // "CODE - Full Name" for reference below the chart
$deptCounts = [];

while ($row = $deptResult->fetch_assoc()) {
    $fullName = $row['department_name'] ?? 'Unassigned';
    // reverse-lookup: find the short code whose full name matches
    $shortCode = array_search($fullName, $departmentNames);
    if ($shortCode === false) $shortCode = $fullName; // fallback if no match found

    $deptLabels[] = $shortCode;
    $deptLegend[] = $shortCode . ' - ' . $fullName;
    $deptCounts[] = (int)$row['total'];
}

// --- Generate Department Bar Chart ---
$deptGraph = new Graph(650, 320);
$deptGraph->SetScale("textlin");
$deptGraph->SetFrame(false);
$deptGraph->title->Set("Applications per Department");
$deptGraph->SetMargin(50, 30, 40, 70); // left, right, top, bottom - extra bottom room for labels

$deptGraph->xaxis->SetTickLabels($deptLabels);
$deptGraph->xaxis->SetFont(FF_FONT1, FS_NORMAL, 8); // smaller font so short codes fit cleanly
$deptGraph->xaxis->SetLabelAngle(0); // codes are short now, no need to angle them

$deptBarPlot = new BarPlot($deptCounts);
$deptBarPlot->SetFillColor("#6f42c1");
$deptBarPlot->value->Show();
$deptBarPlot->value->SetFormat('%d');

$deptGraph->Add($deptBarPlot);

// capture image
ob_start();
$deptGraph->Stroke();
$deptImage = ob_get_clean();
$base64DeptGraph = base64_encode($deptImage);

// --- Fetch data ---
$sql = "SELECT ip.*, c.campus_name, d.department_name
        FROM intellectual_properties ip 
        LEFT JOIN campuses c ON ip.campus_id = c.campus_id 
        LEFT JOIN departments d ON ip.department_id = d.department_id
        $where 
        ORDER BY ip.classification, ip.date_submitted_to_itso DESC";
$result = $conn->query($sql);

$groupedData = [];
while ($row = $result->fetch_assoc()) {
    $dept = $row['department_name'] ?? 'Unassigned (No Department)';
    $class = $row['classification'] ?? 'Unspecified Classification';
    $groupedData[$dept][$class][] = $row;
}


// --- Logos as base64 ---
$logoFile = __DIR__ . '/assets/imgs/logo.png';
$bgLogoFile = __DIR__ . '/assets/imgs/bglogo.png';
if (!file_exists($logoFile) || !file_exists($bgLogoFile)) die('Logo files not found!');

$logoSrc = 'data:image/png;base64,' . base64_encode(file_get_contents($logoFile));
$bgLogoSrc = 'data:image/png;base64,' . base64_encode(file_get_contents($bgLogoFile));

// --- Build PDF HTML ---
$html = "<style>
@font-face { font-family: 'OldeEnglish'; src: url('fonts/OldeEnglish.ttf') format('truetype'); }
.header-container { width:100%; margin-bottom:20px; }
.logo { width:80px; }
.logo1 { width:55px; }
table { border-collapse:collapse; width:100%; margin-bottom:30px; font-family:Arial,sans-serif; }
th, td { border:1px solid #000; padding:5px; font-size:12px; }
thead { background-color:#f2f2f2; }
h1, h3, h4 { font-family:Arial,sans-serif; margin:10px 0; }
h1 { text-align:center; font-size:16px; }
h3 { font-size:16px; } 
h4 { font-size:12px; }
</style>";

$html .= "
<div class='header-container'>
  <table style='width:100%;margin-bottom:10px;'>
    <tr>
      <td style='width:80px;text-align:center;'>
        <img src='$logoSrc' class='logo'>
      </td>
      <td style='text-align:left;padding-left:10px;'>
        <p style='text-align:center;font-size:16px;margin:0;'>Republic of the Philippines</p>
        <p style='text-align:center;font-size:28px;margin:0;font-weight:bold;'>Laguna State Polytechnic University</p>
        <p style='text-align:center;font-size:16px;margin:0;'>Province of Laguna</p>
      </td>
      <td style='width:80px;text-align:center;'>
        <img src='$bgLogoSrc' class='logo1'>
      </td>
    </tr>
  </table>

  <h1>Innovation Technology Support Office 
  <h4 style='text-align:center;'>(" . htmlspecialchars($campusName) . ")</h4></h1>

  <h4 style='text-align:center; color:#444;'>
    " . ($classificationFilter ? "Classification: " . htmlspecialchars($classificationFilter) : "") . "
    " . (($startDate || $endDate) ? " &nbsp;|&nbsp; Date Range: " . htmlspecialchars($startDate ? date("M j, Y", strtotime($startDate)) : "Earliest") . " to " . htmlspecialchars($endDate ? date("M j, Y", strtotime($endDate)) : "Latest") : "") . "
  </h4>

  <div style='width:100%; margin-top:20px; text-align:center;'>
    <img src='data:image/png;base64,$base64DeptGraph' style='width:100%; max-width:700px;' alt='Department Bar Chart'>
  </div>
</div>

<div style='page-break-before: always;'></div>";

// --- Tables ---
foreach ($groupedData as $dept => $classifications) {
    $fullDeptName = $departmentNames[$dept] ?? $dept;
    $html .= "<h3>".htmlspecialchars($fullDeptName)."</h3>";
    foreach ($classifications as $class => $records) {
        $html .= "<h4>".htmlspecialchars($class)."</h4><table><thead>
<tr><th>Tracking ID</th><th>Title</th><th>Classification</th><th>Campus</th><th>Department</th><th>Authors</th><th>Status</th><th>Filing Date</th></tr>
</thead><tbody>";
        foreach ($records as $row) {
            $fullDept = $departmentNames[$row['department_name']] ?? ($row['department_name'] ?? 'Unassigned (No Department)');

            $rawDate = $row['date_submitted_to_itso'] ?? null;
            $filingDate = (!empty($rawDate) && $rawDate !== '0000-00-00')
                ? date("F j, Y", strtotime($rawDate))
                : 'N/A';

            $html .= "<tr>
<td>".htmlspecialchars($row['tracking_id'] ?? '')."</td>
<td>".htmlspecialchars($row['title'] ?? '')."</td>
<td>".htmlspecialchars($row['classification'] ?? '')."</td>
<td>".htmlspecialchars($row['campus_name'] ?? 'Unassigned (No Campus)')."</td>
<td>".htmlspecialchars($fullDept)."</td>
<td>".htmlspecialchars($row['authors'] ?? '')."</td>
<td>".htmlspecialchars($row['status'] ?? '')."</td>
<td>".htmlspecialchars($filingDate)."</td>
</tr>";
        }
        $html .= "</tbody></table>";
    }
}

// --- Render PDF ---
$options = new \Dompdf\Options();
$options->set('defaultFont', 'OldeEnglish');
$options->set('isRemoteEnabled', true);
$dompdf = new Dompdf($options);
$dompdf->loadHtml($html);
$dompdf->setPaper('A4','portrait');
$dompdf->render();
$dompdf->stream("ip_monitoring_report.pdf", ["Attachment"=>false]);
?>