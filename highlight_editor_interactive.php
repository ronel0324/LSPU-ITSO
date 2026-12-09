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
    <link href="assets/libs/sweetalert2/sweetalert2.min.css" rel="stylesheet">
    <style>
        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
        }
        
        body {
            font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif;
            background: #f5f7fa;
            overflow: hidden;
        }
        
        .header-bar {
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            color: white;
            padding: 15px 20px;
            box-shadow: 0 2px 10px rgba(0,0,0,0.1);
            display: flex;
            justify-content: space-between;
            align-items: center;
        }
        
        .header-info h1 {
            font-size: 20px;
            margin: 0;
        }
        
        .header-info p {
            margin: 0;
            font-size: 13px;
            opacity: 0.9;
        }
        
        .main-layout {
            display: flex;
            height: calc(100vh - 60px);
        }
        
        .pdf-container {
            flex: 1;
            background: #525659;
            position: relative;
            overflow: auto;
            display: flex;
            flex-direction: column;
            align-items: center;
            padding: 20px;
        }
        
        #pdf-canvas {
            max-width: 100%;
            box-shadow: 0 4px 20px rgba(0,0,0,0.3);
            cursor: text;
        }
        
        .pdf-controls {
            position: sticky;
            top: 0;
            background: rgba(255,255,255,0.95);
            padding: 10px;
            border-radius: 8px;
            margin-bottom: 10px;
            display: flex;
            gap: 10px;
            align-items: center;
            box-shadow: 0 2px 10px rgba(0,0,0,0.1);
            z-index: 10;
        }
        
        .sidebar {
            width: 380px;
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
            display: flex;
            align-items: center;
            margin: 8px 0;
        }
        
        .legend-color {
            width: 30px;
            height: 15px;
            border-radius: 3px;
            margin-right: 10px;
        }
        
        .highlight-mode-box {
            background: #e3f2fd;
            border: 2px solid #2196f3;
            border-radius: 8px;
            padding: 15px;
            margin-bottom: 20px;
        }
        
        .highlight-mode-box.active {
            background: #c8e6c9;
            border-color: #4caf50;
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
            box-shadow: 0 3px 10px rgba(0,0,0,0.15);
            transform: translateY(-2px);
        }
        
        .highlight-sentence {
            font-style: italic;
            color: #495057;
            padding: 10px;
            background-color: #f8f9fa;
            border-left: 4px solid #0d6efd;
            border-radius: 4px;
            font-size: 13px;
            margin-bottom: 10px;
        }
        
        .selection-popup {
            position: fixed;
            background: white;
            padding: 10px;
            border-radius: 8px;
            box-shadow: 0 4px 20px rgba(0,0,0,0.3);
            display: none;
            z-index: 1000;
        }
        
        .btn-icon {
            width: 36px;
            height: 36px;
            padding: 0;
            display: inline-flex;
            align-items: center;
            justify-content: center;
        }
    </style>
</head>
<body>
    <div class="header-bar">
        <div class="header-info">
            <h1><i class="fas fa-highlighter me-2"></i>PDF Highlight Editor</h1>
            <p>Tracking ID: <?= htmlspecialchars($row['tracking_id']) ?> | <?= htmlspecialchars($row['title']) ?></p>
        </div>
        <div>
            <a href="generate_highlighted_pdf.php?ip_id=<?= $ip_id ?>" class="btn btn-success btn-sm" target="_blank">
                <i class="fas fa-download me-1"></i> Download PDF
            </a>
            <a href="admin_dashboard.php?page=all_applications" class="btn btn-light btn-sm">
                <i class="fas fa-arrow-left me-1"></i> Back
            </a>
        </div>
    </div>

    <div class="main-layout">
        <!-- PDF Viewer -->
        <div class="pdf-container">
            <?php if ($pdf_exists): ?>
                <div class="pdf-controls">
                    <button class="btn btn-sm btn-secondary btn-icon" id="prev-page" title="Previous Page">
                        <i class="fas fa-chevron-left"></i>
                    </button>
                    <span id="page-info">Page <span id="page-num">1</span> / <span id="page-count">?</span></span>
                    <button class="btn btn-sm btn-secondary btn-icon" id="next-page" title="Next Page">
                        <i class="fas fa-chevron-right"></i>
                    </button>
                    <span style="margin-left: 20px;">Zoom:</span>
                    <button class="btn btn-sm btn-secondary btn-icon" id="zoom-out">
                        <i class="fas fa-search-minus"></i>
                    </button>
                    <span id="zoom-level">100%</span>
                    <button class="btn btn-sm btn-secondary btn-icon" id="zoom-in">
                        <i class="fas fa-search-plus"></i>
                    </button>
                </div>
                <canvas id="pdf-canvas"></canvas>
            <?php else: ?>
                <div style="color: white; text-align: center; margin-top: 100px;">
                    <i class="fas fa-file-pdf fa-4x mb-3"></i>
                    <p>No PDF file available</p>
                </div>
            <?php endif; ?>
        </div>

        <!-- Sidebar -->
        <div class="sidebar">
            <div class="legend-box">
                <strong><i class="fas fa-info-circle me-2"></i>Highlights Legend:</strong>
                <div class="legend-item">
                    <span class="legend-color" style="background-color: #fff8dc; border: 1px solid #ffc107;"></span>
                    <span>ML Model (<?= count($ml_sentences) ?>)</span>
                </div>
                <div class="legend-item">
                    <span class="legend-color" style="background-color: #d4edff; border: 1px solid #0d6efd;"></span>
                    <span>Your Marks (<?= count($chair_highlights) ?>)</span>
                </div>
            </div>

            <div class="highlight-mode-box" id="highlight-mode-status">
                <strong><i class="fas fa-mouse-pointer me-2"></i>Highlight Mode: ON</strong>
                <p class="small mb-0 mt-2">
                    <i class="fas fa-hand-pointer me-1"></i>
                    Select text with your mouse to add highlight
                </p>
            </div>

            <h5 class="mb-3"><i class="fas fa-marker me-2"></i>Your Highlights (<?= count($chair_highlights) ?>)</h5>
            
            <div id="highlightsList">
                <?php if (empty($chair_highlights)): ?>
                    <p class="text-muted text-center py-3 small">
                        <i class="fas fa-info-circle me-1"></i>
                        No highlights yet. Select text in the PDF!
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
        </div>
    </div>

    <!-- Selection Popup -->
    <div class="selection-popup" id="selection-popup">
        <button class="btn btn-primary btn-sm" id="btn-highlight-selection">
            <i class="fas fa-highlighter me-1"></i> Highlight This
        </button>
    </div>

    <!-- PDF.js Library -->
    <script src="https://cdnjs.cloudflare.com/ajax/libs/pdf.js/3.11.174/pdf.min.js"></script>
    <script src="assets/libs/bootstrap/bootstrap.bundle.min.js"></script>
    <script src="assets/libs/sweetalert2/sweetalert2.all.min.js"></script>
    
    <script>
        const ipId = <?= $ip_id ?>;
        let highlights = <?= json_encode($chair_highlights) ?>;
        let pdfDoc = null;
        let pageNum = 1;
        let pageRendering = false;
        let pageNumPending = null;
        let scale = 1.5;
        const canvas = document.getElementById('pdf-canvas');
        const ctx = canvas ? canvas.getContext('2d') : null;
        let selectedText = '';

        <?php if ($pdf_exists): ?>
        // Initialize PDF.js
        pdfjsLib.GlobalWorkerOptions.workerSrc = 'https://cdnjs.cloudflare.com/ajax/libs/pdf.js/3.11.174/pdf.worker.min.js';

        // Load PDF
        const url = '<?= $pdf_file ?>';
        const loadingTask = pdfjsLib.getDocument(url);
        
        loadingTask.promise.then(function(pdf) {
            pdfDoc = pdf;
            document.getElementById('page-count').textContent = pdf.numPages;
            renderPage(pageNum);
        }).catch(function(error) {
            console.error('Error loading PDF:', error);
            Swal.fire({
                icon: 'error',
                title: 'Failed to Load PDF',
                text: error.message
            });
        });

        function renderPage(num) {
            pageRendering = true;
            pdfDoc.getPage(num).then(function(page) {
                const viewport = page.getViewport({scale: scale});
                canvas.height = viewport.height;
                canvas.width = viewport.width;

                const renderContext = {
                    canvasContext: ctx,
                    viewport: viewport
                };
                
                const renderTask = page.render(renderContext);
                renderTask.promise.then(function() {
                    pageRendering = false;
                    if (pageNumPending !== null) {
                        renderPage(pageNumPending);
                        pageNumPending = null;
                    }
                });
            });

            document.getElementById('page-num').textContent = num;
        }

        function queueRenderPage(num) {
            if (pageRendering) {
                pageNumPending = num;
            } else {
                renderPage(num);
            }
        }

        function onPrevPage() {
            if (pageNum <= 1) return;
            pageNum--;
            queueRenderPage(pageNum);
        }

        function onNextPage() {
            if (pageNum >= pdfDoc.numPages) return;
            pageNum++;
            queueRenderPage(pageNum);
        }

        function onZoomIn() {
            scale += 0.2;
            document.getElementById('zoom-level').textContent = Math.round(scale * 100) + '%';
            queueRenderPage(pageNum);
        }

        function onZoomOut() {
            if (scale <= 0.5) return;
            scale -= 0.2;
            document.getElementById('zoom-level').textContent = Math.round(scale * 100) + '%';
            queueRenderPage(pageNum);
        }

        document.getElementById('prev-page').addEventListener('click', onPrevPage);
        document.getElementById('next-page').addEventListener('click', onNextPage);
        document.getElementById('zoom-in').addEventListener('click', onZoomIn);
        document.getElementById('zoom-out').addEventListener('click', onZoomOut);

        // Text Selection Handling
        document.addEventListener('mouseup', function(e) {
            const selection = window.getSelection();
            selectedText = selection.toString().trim();
            
            if (selectedText.length > 10) {
                const popup = document.getElementById('selection-popup');
                popup.style.display = 'block';
                popup.style.left = e.pageX + 'px';
                popup.style.top = (e.pageY - 50) + 'px';
            } else {
                document.getElementById('selection-popup').style.display = 'none';
            }
        });

        document.getElementById('btn-highlight-selection').addEventListener('click', function() {
            document.getElementById('selection-popup').style.display = 'none';
            
            if (!selectedText) return;

            Swal.fire({
                title: 'Add Highlight',
                html: `
                    <p class="text-start small mb-2">Selected text:</p>
                    <div class="text-start p-2 bg-light border rounded mb-3" style="max-height: 150px; overflow-y: auto;">
                        <em>"${selectedText.substring(0, 200)}${selectedText.length > 200 ? '...' : ''}"</em>
                    </div>
                    <input type="text" id="reason-input" class="swal2-input" placeholder="Reason for revision">
                `,
                showCancelButton: true,
                confirmButtonText: 'Add Highlight',
                preConfirm: () => {
                    const reason = document.getElementById('reason-input').value;
                    if (!reason) {
                        Swal.showValidationMessage('Please provide a reason');
                        return false;
                    }
                    return reason;
                }
            }).then((result) => {
                if (result.isConfirmed) {
                    highlights.push({
                        sentence: selectedText,
                        reason: result.value
                    });
                    saveHighlights('Highlight added successfully!');
                }
            });

            window.getSelection().removeAllRanges();
        });

        // Click outside popup to hide it
        document.addEventListener('click', function(e) {
            const popup = document.getElementById('selection-popup');
            if (!popup.contains(e.target) && e.target.id !== 'btn-highlight-selection') {
                popup.style.display = 'none';
            }
        });
        <?php endif; ?>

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
                    ip_id: ipId,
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
    </script>
</body>
</html>
