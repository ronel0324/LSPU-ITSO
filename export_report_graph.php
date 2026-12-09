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
// PRODUCTION: Keep DEBUG TEMPORARILY for graph issues - CHANGE TO 0 after fixing
// ⚠️ TODO: Set ini_set('display_errors', '0'); after resolving graph generation issues
ini_set('display_errors', '0'); // ✅ FIXED: Production ready
error_reporting(E_ALL);

require 'dompdf/autoload.inc.php';
use Dompdf\Dompdf;

include 'db_connect.php';
require_once 'includes/jpgraph/src/jpgraph.php';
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

// ---- SAME FILTERS AS reports.php (same param names, same source field) ----
$campusFilter = $_GET['campus'];
$departmentFilter = $_GET['department_id'] ?? null;
$startDate = isset($_GET['start_date']) && !empty($_GET['start_date']) ? $conn->real_escape_string($_GET['start_date']) : null;
$endDate = isset($_GET['end_date']) && !empty($_GET['end_date']) ? $conn->real_escape_string($_GET['end_date']) : null;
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

// --- Get Department Name ---
$departmentName = null;
if (!empty($departmentFilter)) {
    if ($departmentFilter === 'unassigned') {
        $departmentName = 'Unassigned (No Department)';
    } else {
        $deptSQL = "SELECT department_name FROM departments WHERE department_id = '".$conn->real_escape_string($departmentFilter)."' LIMIT 1";
        $deptResult = $conn->query($deptSQL);
        if ($deptResult && $deptResult->num_rows > 0) {
            $deptRow = $deptResult->fetch_assoc();
            $departmentName = $deptRow['department_name'];
        } else {
            $departmentName = $departmentFilter; // fallback kung walang match
        }
    }
}

// --- Build WHERE dynamically — same fields/order as reports.php's $whereClauses,
// para laging magkatugma ang binibilang ng graph sa ipinapakita ng reports table ---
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
// Kapag pumili ng date range ang user sa reports.php, dapat masalamin din
// iyon dito — mababawasan ang mga taon/bars na lalabas, at tama lang iyon
// dahil ganun din ang gawi ng reports.php table sa parehong filter.
if ($startDate) {
    $where .= " AND DATE(ip.date_submitted_to_itso) >= '".$startDate."'";
}
if ($endDate) {
    $where .= " AND DATE(ip.date_submitted_to_itso) <= '".$endDate."'";
}
if ($classificationFilter) $where .= " AND ip.classification = '".$conn->real_escape_string($classificationFilter)."'";

// Alisin yung mga raw/model-feed records na walang tracking_id —
// hindi yun aktwal na application, kaya di dapat kasama sa report/export
$where .= " AND ip.tracking_id IS NOT NULL AND ip.tracking_id != ''";
$where .= " AND ip.date_submitted_to_itso IS NOT NULL AND YEAR(ip.date_submitted_to_itso) > 0";
// Huwag isama yung mga naka-Trash Bin na (soft-deleted) records sa export
$where .= " AND ip.deleted_at IS NULL";

// --- Query: Applications per Year (same date basis at WHERE gaya ng reports.php) ---
$yearSQL = "SELECT YEAR(ip.date_submitted_to_itso) as yr, COUNT(*) as total
            FROM intellectual_properties ip
            $where
            GROUP BY yr
            ORDER BY yr ASC";
$yearResult = $conn->query($yearSQL);

$yearLabels = [];
$yearCounts = [];
$hasData = false;

while ($row = $yearResult->fetch_assoc()) {
    $yearLabels[] = (string)$row['yr'];
    $yearCounts[] = (int)$row['total'];
    if ((int)$row['total'] > 0) $hasData = true;
}

// If no data, stop execution
if (!$hasData) {
    echo "<script>alert('No applications found for your selected filters.'); window.history.back();</script>";
    exit;
}

// --- Generate Yearly Bar Chart (landscape, mas malaki) ---
$yearGraph = new Graph(950, 430);
$yearGraph->SetScale("textlin");
$yearGraph->SetFrame(false);
$yearGraph->title->SetFont(FF_FONT2, FS_BOLD, 14);
$yearGraph->SetMargin(60, 40, 60, 60);

$yearGraph->xaxis->SetTickLabels($yearLabels);
$yearGraph->xaxis->SetFont(FF_FONT1, FS_NORMAL, 10);
$yearGraph->yaxis->title->Set("Number of Applications");
$yearGraph->yaxis->title->SetFont(FF_FONT1, FS_NORMAL, 10);
$yearGraph->yaxis->SetTitleMargin(45);

$yearBarPlot = new BarPlot($yearCounts);
$yearBarPlot->SetFillColor("#28453D");
$yearBarPlot->SetWidth(0.5);
$yearBarPlot->value->Show();
$yearBarPlot->value->SetFormat('%d');
$yearBarPlot->value->SetFont(FF_FONT1, FS_BOLD, 10);

$yearGraph->Add($yearBarPlot);

ob_start();
$yearGraph->Stroke();
$yearImage = ob_get_clean();
$base64YearGraph = base64_encode($yearImage);

// --- Logos as base64 ---
$logoFile = __DIR__ . '/assets/imgs/logo.png';
$bgLogoFile = __DIR__ . '/assets/imgs/bglogo.png';
if (!file_exists($logoFile) || !file_exists($bgLogoFile)) die('Logo files not found!');

$logoSrc = 'data:image/png;base64,' . base64_encode(file_get_contents($logoFile));
$bgLogoSrc = 'data:image/png;base64,' . base64_encode(file_get_contents($bgLogoFile));

// --- Build PDF HTML ---
// Note: pinalitan ang defaultFont mula 'OldeEnglish' patungong 'Helvetica' —
// dating buong document ang naka-OldeEnglish (kasi siya ang default font),
// kaya ngayon in-apply na lang ito directly sa "Laguna State Polytechnic
// University" line mismo, hindi na sa buong header.
$html = "<style>
@font-face { font-family: 'OldeEnglish'; src: url('fonts/OldeEnglish.ttf') format('truetype'); }
.header-container { width:100%; margin-bottom:14px; }
.logo { width:95px; }
.logo1 { width:65px; }
.university-name { font-family:'OldeEnglish', serif; font-size:30px; margin:2px 0; font-weight:bold; }
h1, h4 { font-family:Arial,sans-serif; margin:8px 0; }
h1 { text-align:center; font-size:20px; }
h4 { font-size:14px; text-align:center; color:#444; }
</style>";

// Header table na hindi na naka-stretch sa buong page (walang width:100% at
// margin:auto ang ginamit) — kaya magkalapit na yung dalawang logo sa magkabilang
// gilid mismo ng "Laguna State Polytechnic University" text block, hindi na
// nakakalat sa sulok ng buong pahina. Pinalaki rin ang buong header (logos,
// text, spacing) dahil landscape ang layout — may extra width na dapat gamitin.
$html .= "
<div class='header-container'>
  <table style='margin:0 auto 10px auto; border-collapse:collapse;'>
    <tr>
      <td style='width:80px; text-align:right; padding-right:16px; vertical-align:middle;'>
        <img src='$logoSrc' class='logo'>
      </td>
      <td style='text-align:center; vertical-align:middle; white-space:nowrap;'>
        <p style='text-align:center;font-size:16px;margin:0;'>Republic of the Philippines</p>
        <p class='university-name' style='text-align:center;'>Laguna State Polytechnic University</p>
        <p style='text-align:center;font-size:16px;margin:0;'>Province of Laguna</p>
      </td>
      <td style='width:80px; text-align:left; padding-left:16px; vertical-align:middle;'>
        <img src='$bgLogoSrc' class='logo1'>
      </td>
    </tr>
  </table>

  <h1>Innovation Technology Support Office</h1><br>
  <h4>
    Campus: " . htmlspecialchars($campusName) . "
    " . ($departmentName ? " &nbsp;|&nbsp; Department: " . htmlspecialchars($departmentName) : "") . "
    " . ($classificationFilter ? " &nbsp;|&nbsp; Classification: " . htmlspecialchars($classificationFilter) : "") . "
    " . (($startDate || $endDate) ? " &nbsp;|&nbsp; Date Range: " . htmlspecialchars($startDate ? date("M j, Y", strtotime($startDate)) : "Earliest") . " to " . htmlspecialchars($endDate ? date("M j, Y", strtotime($endDate)) : "Latest") : "") . "
  </h4>

  <div style='width:100%; text-align:center; margin-top:10px;'>
    <img src='data:image/png;base64,$base64YearGraph' style='max-width:100%;' alt='Applications per Year'>
  </div>
</div>";

// --- Render PDF (LANDSCAPE) ---
$options = new \Dompdf\Options();
$options->set('defaultFont', 'Helvetica');
$options->set('isRemoteEnabled', true);
$dompdf = new Dompdf($options);
$dompdf->loadHtml($html);
$dompdf->setPaper('A4','landscape');
$dompdf->render();
$dompdf->stream("ip_monitoring_graph_report.pdf", ["Attachment"=>false]);
?>