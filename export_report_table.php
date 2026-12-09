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
// Wala nang jpgraph na kailangan dito — table lang ang laman, kaya mas mabilis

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
$monthFilter = $_GET['month'] ?? null;
$yearFilter = $_GET['year'] ?? null;
$classificationFilter = $_GET['classification'] ?? null;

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
if ($monthFilter) $where .= " AND MONTH(ip.date_submitted_to_itso) = '".intval($monthFilter)."'";
if ($yearFilter) $where .= " AND YEAR(ip.date_submitted_to_itso) = '".intval($yearFilter)."'";
if ($classificationFilter) $where .= " AND ip.classification = '".$conn->real_escape_string($classificationFilter)."'";

// Alisin yung mga raw/model-feed records na walang tracking_id —
// hindi yun aktwal na application, kaya di dapat kasama sa report/export
$where .= " AND ip.tracking_id IS NOT NULL AND ip.tracking_id != ''";

// --- Fetch data ---
$sql = "SELECT ip.*, c.campus_name, d.department_name
        FROM intellectual_properties ip 
        LEFT JOIN campuses c ON ip.campus_id = c.campus_id 
        LEFT JOIN departments d ON ip.department_id = d.department_id
        $where 
        ORDER BY ip.classification, ip.date_submitted_to_itso DESC";
$result = $conn->query($sql);

$groupedData = [];
$hasData = false;
while ($row = $result->fetch_assoc()) {
    $hasData = true;
    $dept = $row['department_name'] ?? 'Unassigned (No Department)';
    $class = $row['classification'] ?? 'Unspecified Classification';
    $groupedData[$dept][$class][] = $row;
}

// If no data, stop execution
if (!$hasData) {
    echo "<script>alert('No applications found for your selected filters.'); window.history.back();</script>";
    exit;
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
  <h4 style='text-align:center;'>(" . htmlspecialchars($campusName) . ") &mdash; Table Report</h4></h1>
</div>";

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
$dompdf->stream("ip_monitoring_table_report.pdf", ["Attachment"=>false]);
?>