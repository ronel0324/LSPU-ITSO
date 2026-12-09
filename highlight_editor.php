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
    SELECT ip_id, tracking_id, title, authors, full_text, abstract,
           similarity_score, readiness_score, matched_sentences,
           chairperson_highlights, project_file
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

// Get full text
$full_text = $row['full_text'] ?? $row['abstract'] ?? '';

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
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Highlight Editor - <?= htmlspecialchars($row['tracking_id']) ?></title>
    <link href="assets/libs/bootstrap/bootstrap.min.css" rel="stylesheet">
    <link href="assets/libs/font-awesome/all.min.css" rel="stylesheet">
    <script src="assets/libs/sweetalert2/sweetalert2.all.min.js"></script>
    <style>
        body {
            background-color: #f5f7fa;
            font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif;
        }
        .header-section {
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            color: white;
            padding: 30px 0;
            margin-bottom: 30px;
            box-shadow: 0 4px 6px rgba(0,0,0,0.1);
        }
        .content-card {
            background: white;
            border-radius: 10px;
            padding: 30px;
            box-shadow: 0 2px 10px rgba(0,0,0,0.05);
            margin-bottom: 20px;
        }
        .text-content {
            font-size: 14px;
            line-height: 2;
            padding: 20px;
            background-color: #f8f9fa;
            border-radius: 8px;
            border: 1px solid #dee2e6;
            user-select: text;
            cursor: text;
        }
        .ml-highlight {
            background-color: #fff8dc;
            padding: 2px 4px;
            border-radius: 3px;
            border-bottom: 2px solid #ffc107;
            cursor: pointer;
        }
        .chair-highlight {
            background-color: #d4edff;
            padding: 2px 4px;
            border-radius: 3px;
            border-bottom: 2px solid #0d6efd;
            cursor: pointer;
            position: relative;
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
        }
        .highlight-reason {
            font-size: 13px;
            color: #6c757d;
        }
        .btn-add-highlight {
            position: fixed;
            bottom: 30px;
            right: 30px;
            width: 60px;
            height: 60px;
            border-radius: 50%;
            font-size: 24px;
            box-shadow: 0 4px 12px rgba(0,0,0,0.3);
            z-index: 1000;
        }
        .legend-box {
            background: #f8f9fa;
            border-radius: 8px;
            padding: 15px;
            margin-bottom: 20px;
        }
        .legend-item {
            display: inline-block;
            margin-right: 20px;
            margin-bottom: 5px;
        }
        .legend-color {
            display: inline-block;
            width: 30px;
            height: 15px;
            border-radius: 3px;
            margin-right: 5px;
            vertical-align: middle;
        }
        .selection-mode-banner {
            position: fixed;
            top: 0;
            left: 0;
            right: 0;
            background: linear-gradient(135deg, #0d6efd 0%, #0a58ca 100%);
            color: white;
            padding: 15px;
            text-align: center;
            font-weight: bold;
            z-index: 1050;
            display: none;
            box-shadow: 0 2px 10px rgba(0,0,0,0.2);
        }
        .selection-mode-banner.active {
            display: block;
        }
        .text-content.selection-mode {
            cursor: crosshair;
        }
        ::selection {
            background-color: #b3d7ff;
        }
    </style>
</head>
<body>
    <div class="selection-mode-banner" id="selectionBanner">
        <i class="fas fa-hand-pointer me-2"></i> Selection Mode Active - Highlight text in the document below, then click "Add Highlight"
        <button class="btn btn-light btn-sm ms-3" onclick="cancelSelection()">Cancel</button>
    </div>

    <div class="header-section">
        <div class="container">
            <h1><i class="fas fa-highlighter me-2"></i> Document Highlight Editor</h1>
            <p class="mb-0">Tracking ID: <?= htmlspecialchars($row['tracking_id']) ?> | <?= htmlspecialchars($row['title']) ?></p>
        </div>
    </div>

    <div class="container">
        <div class="row">
            <div class="col-lg-8">
                <div class="content-card">
                    <div class="d-flex justify-content-between align-items-center mb-3">
                        <h4><i class="fas fa-file-alt me-2"></i> Document Content</h4>
                        <div>
                            <a href="generate_highlighted_pdf.php?ip_id=<?= $ip_id ?>" class="btn btn-success" target="_blank">
                                <i class="fas fa-download me-1"></i> Download Highlighted PDF
                            </a>
                        </div>
                    </div>

                    <div class="legend-box">
                        <strong><i class="fas fa-info-circle me-2"></i> Legend:</strong>
                        <div class="mt-2">
                            <div class="legend-item">
                                <span class="legend-color" style="background-color: #fff8dc; border: 1px solid #ffc107;"></span>
                                <span>ML Model Flagged (<?= count($ml_sentences) ?>)</span>
                            </div>
                            <div class="legend-item">
                                <span class="legend-color" style="background-color: #d4edff; border: 1px solid #0d6efd;"></span>
                                <span>Your Highlights (<?= count($chair_highlights) ?>)</span>
                            </div>
                        </div>
                    </div>

                    <div class="text-content" id="documentContent">
                        <?= nl2br(htmlspecialchars($full_text)) ?>
                    </div>
                </div>
            </div>

            <div class="col-lg-4">
                <div class="content-card">
                    <h5 class="mb-3"><i class="fas fa-marker me-2"></i> Your Highlights (<?= count($chair_highlights) ?>)</h5>
                    
                    <div id="highlightsList">
                        <?php if (empty($chair_highlights)): ?>
                            <p class="text-muted text-center py-4">
                                <i class="fas fa-info-circle fa-2x mb-2 d-block"></i>
                                No highlights yet. Click the + button to start adding highlights for revision.
                            </p>
                        <?php else: ?>
                            <?php foreach ($chair_highlights as $index => $highlight): ?>
                                <div class="highlight-item" data-index="<?= $index ?>">
                                    <div class="d-flex justify-content-between align-items-start mb-2">
                                        <strong class="text-primary">Highlight <?= $index + 1 ?></strong>
                                        <button class="btn btn-sm btn-danger" onclick="removeHighlight(<?= $index ?>)">
                                            <i class="fas fa-trash"></i>
                                        </button>
                                    </div>
                                    <div class="highlight-sentence">
                                        "<?= htmlspecialchars($highlight['sentence']) ?>"
                                    </div>
                                    <div class="highlight-reason">
                                        <strong>Reason:</strong> <?= htmlspecialchars($highlight['reason']) ?>
                                    </div>
                                </div>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </div>

                    <button class="btn btn-primary w-100 mt-3" id="saveButton" onclick="saveHighlights()">
                        <i class="fas fa-save me-2"></i> Save All Highlights
                    </button>
                    
                    <a href="admin_dashboard.php?page=all_applications" class="btn btn-outline-secondary w-100 mt-2">
                        <i class="fas fa-arrow-left me-2"></i> Back to Dashboard
                    </a>
                </div>

                <div class="content-card mt-3">
                    <h6 class="mb-3"><i class="fas fa-robot me-2"></i> ML Model Highlights</h6>
                    <p class="text-muted small">These sentences were flagged by the AI model as potentially similar to existing records.</p>
                    <div class="badge bg-warning text-dark">
                        <?= count($ml_sentences) ?> sentence(s) flagged
                    </div>
                </div>
            </div>
        </div>
    </div>

    <button class="btn btn-primary btn-add-highlight" id="addButton" onclick="startSelection()" title="Add New Highlight">
        <i class="fas fa-plus"></i>
    </button>

    <script src="assets/libs/bootstrap/bootstrap.bundle.min.js"></script>
    <script>
        // Store highlights data
        let highlights = <?= json_encode($chair_highlights) ?>;
        let mlSentences = <?= json_encode($ml_sentences) ?>;
        let selectionMode = false;

        // Apply highlights on page load
        document.addEventListener('DOMContentLoaded', function() {
            applyMLHighlights();
            applyChairHighlights();
        });

        function highlightText(text, sentences, className) {
            let result = text;
            sentences.forEach(sentence => {
                const escaped = escapeRegExp(sentence);
                const regex = new RegExp('(' + escaped + ')', 'gi');
                result = result.replace(regex, '<span class="' + className + '">$1</span>');
            });
            return result;
        }

        function escapeRegExp(string) {
            return string.replace(/[.*+?^${}()|[\]\\]/g, '\\$&');
        }

        function applyMLHighlights() {
            const content = document.getElementById('documentContent');
            let html = content.innerHTML;
            
            mlSentences.forEach(sentence => {
                const escaped = escapeRegExp(sentence);
                const regex = new RegExp('(' + escaped + ')', 'gi');
                html = html.replace(regex, '<span class="ml-highlight">$1</span>');
            });
            
            content.innerHTML = html;
        }

        function applyChairHighlights() {
            const content = document.getElementById('documentContent');
            let html = content.innerHTML;
            
            highlights.forEach((highlight, index) => {
                const escaped = escapeRegExp(highlight.sentence);
                const regex = new RegExp('(' + escaped + ')', 'gi');
                html = html.replace(regex, '<span class="chair-highlight" data-index="' + index + '">$1</span>');
            });
            
            content.innerHTML = html;
        }

        function startSelection() {
            selectionMode = true;
            document.getElementById('selectionBanner').classList.add('active');
            document.getElementById('documentContent').classList.add('selection-mode');
            document.getElementById('addButton').style.display = 'none';
            
            // Add click listener to capture selection
            document.getElementById('documentContent').addEventListener('mouseup', captureSelection);
        }

        function cancelSelection() {
            selectionMode = false;
            document.getElementById('selectionBanner').classList.remove('active');
            document.getElementById('documentContent').classList.remove('selection-mode');
            document.getElementById('addButton').style.display = 'block';
            document.getElementById('documentContent').removeEventListener('mouseup', captureSelection);
            window.getSelection().removeAllRanges();
        }

        function captureSelection() {
            if (!selectionMode) return;
            
            const selection = window.getSelection();
            const selectedText = selection.toString().trim();
            
            if (selectedText.length < 10) {
                return; // Too short, ignore
            }
            
            // Prompt for reason
            Swal.fire({
                title: 'Add Highlight',
                html: '<div class="text-start"><strong>Selected Text:</strong><p class="mt-2 p-2 bg-light border rounded">' + selectedText + '</p></div>',
                input: 'textarea',
                inputLabel: 'Reason for Revision',
                inputPlaceholder: 'Enter the reason why this needs to be revised...',
                inputAttributes: {
                    'aria-label': 'Enter revision reason',
                    'rows': 4
                },
                showCancelButton: true,
                confirmButtonText: 'Add Highlight',
                cancelButtonText: 'Cancel',
                preConfirm: (reason) => {
                    if (!reason || reason.trim().length < 5) {
                        Swal.showValidationMessage('Please provide a reason (at least 5 characters)');
                    }
                    return reason;
                }
            }).then((result) => {
                if (result.isConfirmed) {
                    addHighlight(selectedText, result.value);
                }
                cancelSelection();
            });
        }

        function addHighlight(sentence, reason) {
            // Check for duplicates
            const isDuplicate = highlights.some(h => h.sentence.toLowerCase() === sentence.toLowerCase());
            if (isDuplicate) {
                Swal.fire('Duplicate', 'This text is already highlighted', 'warning');
                return;
            }
            
            highlights.push({
                sentence: sentence,
                reason: reason,
                added_at: new Date().toISOString()
            });
            
            refreshHighlightsList();
            applyChairHighlights();
            
            Swal.fire({
                icon: 'success',
                title: 'Highlight Added',
                text: 'Remember to save your changes',
                timer: 2000,
                showConfirmButton: false
            });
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
                    refreshHighlightsList();
                    
                    // Re-apply highlights to remove from document
                    const content = document.getElementById('documentContent');
                    content.innerHTML = <?= json_encode(nl2br(htmlspecialchars($full_text))) ?>;
                    applyMLHighlights();
                    applyChairHighlights();
                    
                    Swal.fire('Removed', 'Highlight has been removed', 'success');
                }
            });
        }

        function refreshHighlightsList() {
            const container = document.getElementById('highlightsList');
            
            if (highlights.length === 0) {
                container.innerHTML = `
                    <p class="text-muted text-center py-4">
                        <i class="fas fa-info-circle fa-2x mb-2 d-block"></i>
                        No highlights yet. Click the + button to start adding highlights for revision.
                    </p>`;
                return;
            }
            
            container.innerHTML = highlights.map((h, index) => `
                <div class="highlight-item" data-index="${index}">
                    <div class="d-flex justify-content-between align-items-start mb-2">
                        <strong class="text-primary">Highlight ${index + 1}</strong>
                        <button class="btn btn-sm btn-danger" onclick="removeHighlight(${index})">
                            <i class="fas fa-trash"></i>
                        </button>
                    </div>
                    <div class="highlight-sentence">
                        "${h.sentence}"
                    </div>
                    <div class="highlight-reason">
                        <strong>Reason:</strong> ${h.reason}
                    </div>
                </div>
            `).join('');
        }

        function saveHighlights() {
            const saveButton = document.getElementById('saveButton');
            saveButton.disabled = true;
            saveButton.innerHTML = '<span class="spinner-border spinner-border-sm me-2"></span> Saving...';
            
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
                        title: 'Saved Successfully',
                        text: `${data.count} highlight(s) saved`,
                        timer: 2000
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
            })
            .finally(() => {
                saveButton.disabled = false;
                saveButton.innerHTML = '<i class="fas fa-save me-2"></i> Save All Highlights';
            });
        }
    </script>
</body>
</html>
