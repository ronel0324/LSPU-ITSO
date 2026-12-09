<?php
session_start();
if (!isset($_SESSION['user_id'])) {
    header("Location: login.php");
    exit();
}

error_reporting(E_ALL);
ini_set('display_errors', 1);

include 'db_connect.php';

$ip_id = isset($_GET['ip_id']) ? (int)$_GET['ip_id'] : 0;

if ($ip_id <= 0) {
    die("Invalid IP ID");
}

// Fetch the record
$stmt = $conn->prepare("
    SELECT ip_id, tracking_id, title, project_file, highlighted_pdf, chairperson_highlights
    FROM intellectual_properties
    WHERE ip_id = ?
");
$stmt->bind_param("i", $ip_id);
$stmt->execute();
$result = $stmt->get_result();

if ($result->num_rows === 0) {
    die("Application not found");
}

$row = $result->fetch_assoc();
$stmt->close();

// Parse chairperson highlights
$chair_highlights = [];
if (!empty($row['chairperson_highlights'])) {
    $decoded = json_decode($row['chairperson_highlights'], true);
    if (is_array($decoded)) {
        $chair_highlights = $decoded;
    }
}

// Determine which PDF to display          <-- IDAGDAG ITO
$pdf_to_display = null;
if (!empty($row['highlighted_pdf'])) {
    $pdf_to_display = 'uploads/' . $row['highlighted_pdf'];
} elseif (!empty($row['project_file'])) {
    $pdf_to_display = 'uploads/' . $row['project_file'];
}

// Download link: highlighted PDF lang
$download_pdf  = null;
$download_name = 'highlighted.pdf';
if (!empty($row['highlighted_pdf'])) {
    $download_pdf  = 'uploads/' . rawurlencode(basename($row['highlighted_pdf']));
    $safe_tracking = preg_replace('/[^A-Za-z0-9._-]+/', '_', $row['tracking_id'] ?: 'application');
    $download_name = $safe_tracking . '_highlighted.pdf';
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>View Highlights - <?= htmlspecialchars($row['title']) ?></title>
    <link rel="icon" type="image/png" href="assets/imgs/ITSO.png">
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <style>
        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
        }

        body {
            font-family: 'Inter', sans-serif;
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            min-height: 100vh;
            padding: 20px;
        }

        .container {
            max-width: 1400px;
            margin: 0 auto;
            background: white;
            border-radius: 12px;
            box-shadow: 0 10px 40px rgba(0,0,0,0.1);
            overflow: hidden;
        }

        .header {
            background: linear-gradient(135deg, #28453D 0%, #1a2f28 100%);
            color: white;
            padding: 24px 32px;
            display: flex;
            justify-content: space-between;
            align-items: center;
        }

        .header h1 {
            font-size: 24px;
            font-weight: 700;
            display: flex;
            align-items: center;
            gap: 12px;
        }

        .header-info {
            display: flex;
            flex-direction: column;
            align-items: flex-end;
            gap: 4px;
        }

        .tracking-id {
            font-size: 14px;
            opacity: 0.9;
            font-weight: 500;
        }

        .back-btn {
            background: rgba(255,255,255,0.2);
            color: white;
            border: none;
            padding: 10px 20px;
            border-radius: 8px;
            cursor: pointer;
            font-size: 14px;
            font-weight: 500;
            display: flex;
            align-items: center;
            gap: 8px;
            transition: all 0.3s ease;
        }

        .back-btn:hover {
            background: rgba(255,255,255,0.3);
            transform: translateY(-1px);
        }

        .header-actions {
            display: flex;
            gap: 10px;
        }

        .download-btn {
            background: #99CCFF;
            color: #1a2f28;
            border: none;
            padding: 10px 20px;
            border-radius: 8px;
            cursor: pointer;
            font-size: 14px;
            font-weight: 600;
            display: flex;
            align-items: center;
            gap: 8px;
            text-decoration: none;
            transition: all 0.3s ease;
        }

        .download-btn:hover {
            background: #7fb8f0;
            transform: translateY(-1px);
        }

        .content {
            display: grid;
            grid-template-columns: 1fr 400px;
            gap: 0;
            height: calc(100vh - 140px);
        }

        .pdf-viewer {
            background: #f8f9fa;
            padding: 20px;
            border-right: 1px solid #e5e7eb;
            overflow: auto;
        }

        .pdf-viewer iframe {
            width: 100%;
            height: 100%;
            border: none;
            border-radius: 8px;
            box-shadow: 0 4px 12px rgba(0,0,0,0.1);
        }

        .highlights-panel {
            background: white;
            overflow-y: auto;
            padding: 24px;
        }

        .panel-header {
            display: flex;
            align-items: center;
            gap: 12px;
            margin-bottom: 20px;
            padding-bottom: 16px;
            border-bottom: 2px solid #e5e7eb;
        }

        .panel-header i {
            font-size: 24px;
            color: #667eea;
        }

        .panel-header h2 {
            font-size: 18px;
            font-weight: 700;
            color: #1f2937;
        }

        .no-highlights {
            text-align: center;
            padding: 40px 20px;
            color: #9ca3af;
        }

        .no-highlights i {
            font-size: 48px;
            margin-bottom: 16px;
            opacity: 0.5;
        }

        .highlight-item {
            background: #f9fafb;
            border-left: 4px solid #99CCFF;
            padding: 16px;
            margin-bottom: 16px;
            border-radius: 8px;
            transition: all 0.2s ease;
        }

        .highlight-item:hover {
            background: #f3f7fc;
            box-shadow: 0 2px 8px rgba(0,0,0,0.05);
        }

        .highlight-number {
            display: inline-block;
            background: #6aa6e0;
            color: white;
            font-size: 12px;
            font-weight: 700;
            padding: 4px 10px;
            border-radius: 12px;
            margin-bottom: 12px;
        }

        .highlight-sentence {
            background: white;
            padding: 12px;
            border-radius: 6px;
            margin-bottom: 12px;
            font-size: 14px;
            line-height: 1.6;
            color: #374151;
            border: 1px solid #e5e7eb;
        }

        .highlight-reason-label {
            font-size: 12px;
            font-weight: 600;
            color: #6b7280;
            margin-bottom: 6px;
            text-transform: uppercase;
            letter-spacing: 0.5px;
        }

        .highlight-reason {
            background: #eef4fb;
            padding: 12px;
            border-radius: 6px;
            font-size: 14px;
            line-height: 1.6;
            color: #2c4a6b;
            border: 1px solid #c5dcf5;
        }

        .info-banner {
            background: #dbeafe;
            border-left: 4px solid #3b82f6;
            padding: 16px;
            margin-bottom: 24px;
            border-radius: 8px;
        }

        .info-banner p {
            color: #1e40af;
            font-size: 14px;
            line-height: 1.6;
        }

        .info-banner strong {
            font-weight: 600;
        }

        @media (max-width: 1024px) {
            .content {
                grid-template-columns: 1fr;
            }

            .pdf-viewer {
                height: 50vh;
                border-right: none;
                border-bottom: 1px solid #e5e7eb;
            }

            .highlights-panel {
                height: auto;
            }
        }

        .no-pdf-message {
            display: flex;
            flex-direction: column;
            align-items: center;
            justify-content: center;
            height: 100%;
            color: #9ca3af;
            text-align: center;
            padding: 40px;
        }

        .no-pdf-message i {
            font-size: 64px;
            margin-bottom: 20px;
            opacity: 0.3;
        }

        .no-pdf-message h3 {
            font-size: 18px;
            font-weight: 600;
            margin-bottom: 8px;
            color: #6b7280;
        }

        .no-pdf-message p {
            font-size: 14px;
        }
    </style>
</head>
<body>
    <div class="container">
        <div class="header">
            <div>
                <h1>
                    <i class="fas fa-highlighter"></i>
                    Revision Feedback
                </h1>
                <div style="font-size: 14px; opacity: 0.9; margin-top: 8px;">
                    <?= htmlspecialchars($row['title']) ?>
                </div>
            </div>
            <div class="header-info">
                <div class="tracking-id">
                    <i class="fas fa-tag"></i> <?= htmlspecialchars($row['tracking_id']) ?>
                </div>
                <div class="header-actions">
                    <?php if ($download_pdf): ?>
                        <a class="download-btn"
                           href="<?= htmlspecialchars($download_pdf) ?>"
                           download="<?= htmlspecialchars($download_name) ?>">
                            <i class="fas fa-download"></i> Download PDF
                        </a>
                    <?php endif; ?>
                    <button class="back-btn" onclick="history.back()">
                        <i class="fas fa-arrow-left"></i> Back
                    </button>
                </div>
            </div>
        </div>

        <div class="content">
            <!-- PDF Viewer -->
            <div class="pdf-viewer">
                <?php if ($pdf_to_display): ?>
                    <iframe src="<?= htmlspecialchars($pdf_to_display) ?>#toolbar=0&navpanes=0&scrollbar=1"></iframe>
                <?php else: ?>
                    <div class="no-pdf-message">
                        <i class="fas fa-file-pdf"></i>
                        <h3>No PDF Available</h3>
                        <p>No project file or highlighted PDF found for this application.</p>
                    </div>
                <?php endif; ?>
            </div>

            <!-- Highlights Panel -->
            <div class="highlights-panel">
                <div class="panel-header">
                    <i class="fas fa-list-ul"></i>
                    <h2>Revision Notes</h2>
                </div>

                <?php if (!empty($chair_highlights)): ?>
                    <div class="info-banner">
                        <p>
                            <i class="fas fa-info-circle"></i>
                            <strong>For Revision:</strong> The Director/Chairperson has highlighted sections that need to be revised. Please review each highlighted sentence and its corresponding reason below.
                        </p>
                    </div>

                    <?php foreach ($chair_highlights as $index => $highlight): ?>
                        <div class="highlight-item">
                            <div class="highlight-number">
                                <i class="fas fa-hashtag"></i> <?= $index + 1 ?>
                            </div>
                            
                            <div class="highlight-sentence">
                                <i class="fas fa-quote-left" style="color: #d1d5db; font-size: 12px; margin-right: 4px;"></i>
                                <?= htmlspecialchars($highlight['sentence'] ?? 'No sentence') ?>
                                <i class="fas fa-quote-right" style="color: #d1d5db; font-size: 12px; margin-left: 4px;"></i>
                            </div>

                            <div class="highlight-reason-label">
                                <i class="fas fa-comment-dots"></i> Reason for Revision
                            </div>
                            <div class="highlight-reason">
                                <?php if (!empty($highlight['reason'])): ?>
                                    <?= nl2br(htmlspecialchars($highlight['reason'])) ?>
                                <?php else: ?>
                                    <em style="color: #5b7fa6;">No reason provided</em>
                                <?php endif; ?>
                            </div>
                        </div>
                    <?php endforeach; ?>
                <?php else: ?>
                    <div class="no-highlights">
                        <i class="fas fa-highlighter"></i>
                        <p>No highlights found.</p>
                        <p style="font-size: 14px; margin-top: 8px;">
                            The Director/Chairperson has not added any revision notes yet.
                        </p>
                    </div>
                <?php endif; ?>
            </div>
        </div>
    </div>
</body>
</html>