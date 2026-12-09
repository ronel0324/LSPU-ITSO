<?php
session_start();
error_reporting(E_ALL);
ini_set('display_errors', 1);

include 'db_connect.php';

// Check authorization
if (!isset($_SESSION['username']) || !in_array($_SESSION['role'], ['Chairperson', 'Director'])) {
    header("Location: login.php");
    exit();
}

$ip_id = isset($_GET['ip_id']) ? (int)$_GET['ip_id'] : 0;

if (!$ip_id) {
    die("Invalid IP ID");
}

// Fetch the record
$stmt = $conn->prepare("
    SELECT ip_id, tracking_id, title, project_file,
           matched_sentences, chairperson_highlights
    FROM intellectual_properties
    WHERE ip_id = ?
    LIMIT 1
");
$stmt->bind_param("i", $ip_id);
$stmt->execute();
$result = $stmt->get_result();
$row = $result->fetch_assoc();
$stmt->close();

if (!$row) {
    die("Record not found");
}

// Parse ML matched sentences
$ml_sentences = [];
if (!empty($row['matched_sentences'])) {
    $decoded = json_decode($row['matched_sentences'], true);
    if (is_array($decoded)) {
        foreach ($decoded as $match) {
            if (isset($match['submitted'])) {
                $ml_sentences[] = $match['submitted'];
            }
        }
    }
}

// Parse chairperson highlights
$chair_highlights = [];
if (!empty($row['chairperson_highlights'])) {
    $decoded = json_decode($row['chairperson_highlights'], true);
    if (is_array($decoded)) {
        $chair_highlights = $decoded;
    }
}

$pdf_file = "uploads/" . $row['project_file'];
$pdf_exists = !empty($row['project_file']) && file_exists($pdf_file);
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>PDF Highlight Editor - <?= htmlspecialchars($row['tracking_id']) ?></title>
    <link href="assets/libs/bootstrap/bootstrap.min.css" rel="stylesheet">
    <link href="assets/libs/font-awesome/all.min.css" rel="stylesheet">
    <script src="assets/libs/sweetalert2/sweetalert2.all.min.js"></script>
    <style>
        body {
            background-color: #f5f7fa;
            font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif;
            margin: 0;
            padding: 0;
        }
        .header-section {
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            color: white;
            padding: 20px 0;
            box-shadow: 0 4px 6px rgba(0,0,0,0.1);
        }
        .main-container {
            display: flex;
            height: calc(100vh - 80px);
        }
        .pdf-viewer {
            flex: 1;
            background: #525659;
            overflow: hidden;
            position: relative;
        }
        .pdf-viewer iframe {
            width: 100%;
            height: 100%;
            border: none;
        }
        .sidebar {
            width: 350px;
            background: white;
            box-shadow: -2px 0 10px rgba(0,0,0,0.1);
            overflow-y: auto;
            padding: 20px;
        }
        .legend-box {
            background: #f8f9fa;
            border-radius: 8px;
            padding: 15px;
            margin-bottom: 20px;
        }
        .legend-item {
            margin: 8px 0;
        }
        .legend-color {
            display: inline-block;
            width: 30px;
            height: 15px;
            border-radius: 3px;
            margin-right: 8px;
            vertical-align: middle;
        }
        .highlight-item {
            background: white;
            border: 1px solid #dee2e6;
            border-radius: 8px;
            padding: 15px;
            margin-bottom: 15px;
            transition: all 0.2s;
        }
        .highlight-item:hover {
            box-shadow: 0 3px 10px rgba(0,0,0,0.1);
        }
        .highlight-sentence {
            font-style: italic;
            color: #495057;
            margin-bottom: 10px;
            padding: 10px;
            background-color: #f8f9fa;
            border-left: 4px solid #0d6efd;
            border-radius: 4px;
            font-size: 13px;
        }
        .btn-download-pdf {
            position: fixed;
            bottom: 30px;
            right: 380px;
            z-index: 1000;
            box-shadow: 0 4px 12px rgba(0,0,0,0.3);
        }
        .no-pdf-message {
            display: flex;
            align-items: center;
            justify-content: center;
            height: 100%;
            color: white;
            font-size: 18px;
        }
    </style>
</head>
<body>
    <div class="header-section">
        <div class="container-fluid px-4">
            <h1 class="h4 mb-0"><i class="fas fa-highlighter me-2"></i> PDF Highlight Editor</h1>
            <p class="mb-0 small">Tracking ID: <?= htmlspecialchars($row['tracking_id']) ?> | <?= htmlspecialchars($row['title']) ?></p>
        </div>
    </div>

    <div class="main-container">
        <!-- PDF Viewer -->
        <div class="pdf-viewer">
            <?php if ($pdf_exists): ?>
                <iframe src="<?= htmlspecialchars($pdf_file) ?>#toolbar=1&navpanes=0&scrollbar=1" type="application/pdf"></iframe>
            <?php else: ?>
                <div class="no-pdf-message">
                    <div class="text-center">
                        <i class="fas fa-file-pdf fa-3x mb-3"></i>
                        <p>No PDF file available</p>
                    </div>
                </div>
            <?php endif; ?>
        </div>

        <!-- Sidebar -->
        <div class="sidebar">
            <div class="legend-box">
                <strong><i class="fas fa-info-circle me-2"></i> Highlights Legend:</strong>
                <div class="legend-item">
                    <span class="legend-color" style="background-color: #fff8dc; border: 1px solid #ffc107;"></span>
                    <span>ML Model (<?= count($ml_sentences) ?>)</span>
                </div>
                <div class="legend-item">
                    <span class="legend-color" style="background-color: #d4edff; border: 1px solid #0d6efd;"></span>
                    <span>Your Marks (<?= count($chair_highlights) ?>)</span>
                </div>
            </div>

            <h5 class="mb-3"><i class="fas fa-marker me-2"></i> Your Highlights (<?= count($chair_highlights) ?>)</h5>
            
            <!-- Add New Highlight Form -->
            <div class="card border-primary mb-3">
                <div class="card-body">
                    <h6 class="card-title"><i class="fas fa-plus-circle me-2"></i>Add New Highlight</h6>
                    <div class="mb-2">
                        <label class="form-label small fw-bold">Sentence to Highlight:</label>
                        <textarea id="newSentence" class="form-control form-control-sm" rows="3" 
                                  placeholder="Paste or type the sentence you want to highlight..."></textarea>
                    </div>
                    <div class="mb-2">
                        <label class="form-label small fw-bold">Reason for Revision:</label>
                        <input type="text" id="newReason" class="form-control form-control-sm" 
                               placeholder="Why does this need revision?">
                    </div>
                    <button class="btn btn-primary btn-sm w-100" onclick="addHighlight()">
                        <i class="fas fa-plus me-1"></i> Add Highlight
                    </button>
                </div>
            </div>
            
            <div id="highlightsList">
                <?php if (empty($chair_highlights)): ?>
                    <p class="text-muted text-center py-3 small">
                        <i class="fas fa-info-circle me-1"></i>
                        No custom highlights yet. Add one above!
                    </p>
                <?php else: ?>
                    <?php foreach ($chair_highlights as $index => $highlight): ?>
                        <div class="highlight-item" data-index="<?= $index ?>">
                            <div class="d-flex justify-content-between align-items-start mb-2">
                                <strong class="text-primary small">Highlight <?= $index + 1 ?></strong>
                                <button class="btn btn-sm btn-danger" onclick="removeHighlight(<?= $index ?>)">
                                    <i class="fas fa-trash"></i>
                                </button>
                            </div>
                            <div class="highlight-sentence">
                                "<?= htmlspecialchars(substr($highlight['sentence'], 0, 100)) ?><?= strlen($highlight['sentence']) > 100 ? '...' : '' ?>"
                            </div>
                            <div class="small text-muted">
                                <strong>Reason:</strong> <?= htmlspecialchars($highlight['reason']) ?>
                            </div>
                        </div>
                    <?php endforeach; ?>
                <?php endif; ?>
            </div>

            <a href="generate_highlighted_pdf.php?ip_id=<?= $ip_id ?>" class="btn btn-success w-100 mt-3" target="_blank">
                <i class="fas fa-download me-2"></i> Download Highlighted PDF
            </a>
            
            <a href="admin_dashboard.php?page=all_applications" class="btn btn-outline-secondary w-100 mt-2">
                <i class="fas fa-arrow-left me-2"></i> Back to Dashboard
            </a>

            <div class="alert alert-info mt-3 small">
                <strong><i class="fas fa-lightbulb me-1"></i> Tip:</strong> Download the highlighted PDF to see both ML model highlights (yellow) and add your own annotations using a PDF editor.
            </div>
        </div>
    </div>

    <script src="assets/libs/bootstrap/bootstrap.bundle.min.js"></script>
    <script>
        let highlights = <?= json_encode($chair_highlights) ?>;

        function addHighlight() {
            const sentence = document.getElementById('newSentence').value.trim();
            const reason = document.getElementById('newReason').value.trim();

            if (!sentence) {
                Swal.fire({
                    icon: 'warning',
                    title: 'Missing Information',
                    text: 'Please enter the sentence to highlight'
                });
                return;
            }

            if (!reason) {
                Swal.fire({
                    icon: 'warning',
                    title: 'Missing Information',
                    text: 'Please provide a reason for this revision'
                });
                return;
            }

            // Add to highlights array
            highlights.push({
                sentence: sentence,
                reason: reason
            });

            // Save to database
            saveHighlights('Highlight added successfully!');

            // Clear form
            document.getElementById('newSentence').value = '';
            document.getElementById('newReason').value = '';
        }

        function removeHighlight(index) {
            Swal.fire({
                title: 'Remove Highlight?',
                text: 'This highlight will be permanently removed',
                icon: 'warning',
                showCancelButton: true,
                confirmButtonColor: '#d33',
                confirmButtonText: 'Yes, remove it'
            }).then((result) => {
                if (result.isConfirmed) {
                    highlights.splice(index, 1);
                    saveHighlights('Highlight removed successfully!');
                }
            });
        }

        function saveHighlights(successMessage = 'Highlights saved successfully!') {
            fetch('save_chairperson_highlights.php', {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json'
                },
                body: JSON.stringify({
                    ip_id: <?= $ip_id ?>,
                    highlights: highlights
                })
            })
            .then(response => response.json())
            .then(data => {
                if (data.success) {
                    Swal.fire({
                        icon: 'success',
                        title: 'Saved',
                        text: successMessage,
                        timer: 2000
                    }).then(() => {
                        location.reload();
                    });
                } else {
                    throw new Error(data.error || 'Unknown error');
                }
            })
            .catch(error => {
                Swal.fire({
                    icon: 'error',
                    title: 'Save Failed',
                    text: error.message
                });
            });
        }

        // Allow text selection from PDF (users can copy text and paste into the form)
        document.addEventListener('DOMContentLoaded', function() {
            // Keyboard shortcut: Ctrl+Shift+H to focus on sentence field
            document.addEventListener('keydown', function(e) {
                if (e.ctrlKey && e.shiftKey && e.key === 'H') {
                    e.preventDefault();
                    document.getElementById('newSentence').focus();
                    Swal.fire({
                        icon: 'info',
                        title: 'Quick Tip',
                        text: 'Select text from the PDF, copy it (Ctrl+C), and paste it here!',
                        timer: 3000,
                        toast: true,
                        position: 'top-end',
                        showConfirmButton: false
                    });
                }
            });
        });
    </script>
</body>
</html>
