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
    SELECT ip_id, tracking_id, title, project_file, matched_sentences, highlighted_pdf, chairperson_highlights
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

// Does a highlighted PDF already exist?
$has_highlighted = !empty($row['highlighted_pdf']) && file_exists("uploads/" . $row['highlighted_pdf']);

// Generation is NOT done here anymore (the generator sends a file download and exit()s,
// which was causing the unwanted download). The page asks the generator for JSON via JS instead.
$needs_generation = !$has_highlighted
    && !empty($row['project_file'])
    && (!empty($ml_sentences) || !empty($chair_highlights));

// Pick which PDF to show
$pdf_file = "uploads/" . $row['project_file'];

if ($has_highlighted) {
    $pdf_file = "uploads/" . $row['highlighted_pdf'];
    $pdf_type = "Highlighted PDF (ML + your highlights)";
} else {
    $pdf_type = "Original PDF (no highlights)";
}

$pdf_exists = !empty($row['project_file']) && file_exists($pdf_file);

// Cache-buster so the iframe always shows the newest highlighted PDF
$pdf_src = $pdf_file . (file_exists($pdf_file) ? '?v=' . filemtime($pdf_file) : '');
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>ML Highlights Viewer - <?= htmlspecialchars($row['tracking_id']) ?></title>
    <link href="assets/libs/bootstrap/bootstrap.min.css" rel="stylesheet">
    <link href="assets/libs/font-awesome/all.min.css" rel="stylesheet">
    <link href="assets/libs/sweetalert2/sweetalert2.min.css" rel="stylesheet">
    <script src="https://cdnjs.cloudflare.com/ajax/libs/pdf.js/3.11.174/pdf.min.js"></script>
    <style>
        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
        }

        :root {
            --pastel-blue: #a8c5e6;
            --pastel-blue-bg: #eef4fb;
            --pastel-blue-text: #5b7fa6;
            --pastel-blue-dark: #8fb4dc;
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
            overflow: hidden;
        }

        .pdf-container {
            display: flex;
            flex-direction: column;
        }

        .pdf-toolbar {
            display: flex;
            align-items: center;
            gap: 8px;
            background: #323639;
            color: #fff;
            padding: 6px 12px;
            font-size: 13px;
            flex-shrink: 0;
        }

        .pdf-toolbar .pdf-type { flex: 1; opacity: 0.9; }

        .pdf-toolbar button, .pdf-toolbar a {
            background: rgba(255,255,255,0.15);
            color: #fff;
            border: none;
            border-radius: 4px;
            padding: 3px 10px;
            font-size: 13px;
            text-decoration: none;
            cursor: pointer;
        }

        .pdf-toolbar button:hover, .pdf-toolbar a:hover { background: rgba(255,255,255,0.3); }

        .pdf-scroll {
            flex: 1;
            overflow: auto;
            padding: 16px;
        }

        .pdf-page {
            position: relative;
            margin: 0 auto 14px;
            background: #fff;
            box-shadow: 0 2px 8px rgba(0,0,0,0.4);
        }

        .pdf-page canvas { display: block; }

        /* Selectable text layer on top of the canvas */
        .textLayer {
            position: absolute;
            inset: 0;
            overflow: hidden;
            line-height: 1;
            text-align: initial;
        }

        .textLayer span, .textLayer br {
            color: transparent;
            position: absolute;
            white-space: pre;
            cursor: text;
            transform-origin: 0% 0%;
        }

        .textLayer ::selection { background: rgba(153, 204, 255, 0.55); }

        .pdf-selecting .pdf-scroll { outline: 3px solid #99CCFF; outline-offset: -3px; }

        .sidebar {
            width: 380px;
            background: white;
            box-shadow: -2px 0 10px rgba(0,0,0,0.1);
            overflow-y: auto;
            padding: 20px;
        }

        .info-box {
            background: #fff8dc;
            border-left: 4px solid #ffc107;
            border-radius: 8px;
            padding: 15px;
            margin-bottom: 20px;
        }

        .info-box h5 {
            color: #856404;
            margin-bottom: 10px;
        }

        .info-box p {
            margin: 0;
            font-size: 14px;
            color: #533f03;
        }

        .sentence-list {
            max-height: calc(100vh - 400px);
            overflow-y: auto;
        }

        .sentence-item {
            background: #f8f9fa;
            border-left: 3px solid #ffc107;
            padding: 12px;
            margin-bottom: 10px;
            border-radius: 4px;
            font-size: 13px;
            line-height: 1.6;
        }

        .sentence-number {
            font-weight: bold;
            color: #856404;
            margin-bottom: 5px;
        }

        .no-pdf-message {
            display: flex;
            align-items: center;
            justify-content: center;
            height: 100%;
            color: white;
            font-size: 18px;
        }

        .highlight-item {
            transition: all 0.2s;
        }

        .highlight-item:hover {
            transform: translateX(5px);
            box-shadow: 0 2px 8px rgba(0,0,0,0.1);
        }

        .chair-highlight-item {
            background: var(--pastel-blue-bg);
            border-left: 3px solid var(--pastel-blue);
            padding: 10px;
            margin-bottom: 10px;
            border-radius: 4px;
        }

        .chair-highlight-title {
            color: var(--pastel-blue-text);
            font-weight: 600;
        }

        .btn-pastel {
            background: var(--pastel-blue);
            border: 1px solid var(--pastel-blue);
            color: #2c4a6b;
        }

        .btn-pastel:hover {
            background: var(--pastel-blue-dark);
            border-color: var(--pastel-blue-dark);
            color: #fff;
        }

        .add-highlight-box {
            background: linear-gradient(135deg, #eef4fb 0%, #f6f0fa 100%);
            border-radius: 10px;
            padding: 15px;
            margin-bottom: 20px;
            border: 2px dashed var(--pastel-blue);
        }

        @keyframes pulse {
            0%, 100% { opacity: 1; }
            50% { opacity: 0.8; }
        }
    </style>
</head>
<body>
    <div class="header-bar">
        <div class="header-info">
            <h1><i class="fas fa-highlighter me-2"></i>Similarity Highlights</h1>
            <p>Tracking ID: <?= htmlspecialchars($row['tracking_id']) ?> | <?= htmlspecialchars($row['title']) ?></p>
        </div>
        <div>
            <button onclick="goBack()" class="btn btn-light btn-sm" style="cursor: pointer;">
                <i class="fas fa-arrow-left me-1"></i> Back
            </button>
        </div>
    </div>

    <div class="main-layout">
        <!-- PDF Viewer (Shows highlighted PDF if available) -->
        <div class="pdf-container">
            <?php if ($pdf_exists): ?>
                <div class="pdf-toolbar">
                    <span class="pdf-type"><i class="fas fa-info-circle me-2"></i><?= htmlspecialchars($pdf_type) ?></span>
                    <button type="button" onclick="zoomOut()" title="Zoom out"><i class="fas fa-search-minus"></i></button>
                    <button type="button" onclick="zoomFit()" title="Fit width"><i class="fas fa-expand"></i></button>
                    <button type="button" onclick="zoomIn()" title="Zoom in"><i class="fas fa-search-plus"></i></button>
                    <a href="<?= htmlspecialchars($pdf_file) ?>" download title="Download PDF"><i class="fas fa-download"></i></a>
                </div>
                <div id="pdfScroll" class="pdf-scroll"><div id="pdfPages"></div></div>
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
            <div class="info-box">
                <h5><i class="fas fa-robot me-2"></i>Similarity Detection</h5>
                <p>The model flagged <strong><?= count($ml_sentences) ?> sentences</strong> as potentially similar to existing records.</p>
            </div>

            <!-- Add Custom Highlight Form -->
            <div class="add-highlight-box">
                <h6 class="mb-3"><i class="fas fa-plus-circle me-2"></i>Add Custom Highlight</h6>

                <!-- Selection Mode Toggle -->
                <div class="mb-3">
                    <button id="toggleSelectionBtn" class="btn btn-outline-secondary btn-sm w-100" onclick="toggleSelectionMode()">
                        <i class="fas fa-mouse-pointer me-1"></i> Enable Text Selection Mode
                    </button>
                    <small class="text-muted d-block mt-1" style="font-size: 11px;">
                        <span id="selectionHint">
                            💡 Tip: Click button above, then select text from PDF.<br>
                            Or manually copy-paste text below.
                        </span>
                    </small>
                </div>

                <div class="mb-2">
                    <label class="form-label small fw-bold">Sentence to Highlight:</label>
                    <textarea id="newSentence" class="form-control form-control-sm" rows="3"
                              placeholder="Text will appear here automatically when you select..."
                              style="background: #f8f9fa;"></textarea>
                </div>
                <div class="mb-2">
                    <label class="form-label small fw-bold">Reason for Revision:</label>
                    <input type="text" id="newReason" class="form-control form-control-sm"
                           placeholder="Why does this need attention?">
                </div>
                <button class="btn btn-pastel btn-sm w-100" onclick="addHighlight()">
                    <i class="fas fa-plus me-1"></i> Add Highlight
                </button>
            </div>

            <!-- Your Custom Highlights -->
            <h6 class="mb-3"><i class="fas fa-marker me-2"></i>Your Custom Highlights (<?= count($chair_highlights) ?>)</h6>

            <div id="chairHighlightsList" style="max-height: 300px; overflow-y: auto; margin-bottom: 20px;">
                <?php if (empty($chair_highlights)): ?>
                    <p class="text-muted text-center py-3 small">
                        <i class="fas fa-info-circle me-1"></i>
                        No custom highlights yet. Add one above!
                    </p>
                <?php else: ?>
                    <?php foreach ($chair_highlights as $index => $highlight): ?>
                        <div class="highlight-item chair-highlight-item">
                            <div class="d-flex justify-content-between align-items-start mb-1">
                                <strong class="chair-highlight-title small">Highlight <?= $index + 1 ?></strong>
                                <button class="btn btn-sm btn-danger" style="padding: 2px 6px; font-size: 11px;" onclick="removeHighlight(<?= $index ?>)">
                                    <i class="fas fa-trash"></i>
                                </button>
                            </div>
                            <div style="font-size: 12px; color: #495057; margin-bottom: 5px; font-style: italic;">
                                "<?= htmlspecialchars(mb_substr($highlight['sentence'], 0, 80)) ?><?= mb_strlen($highlight['sentence']) > 80 ? '...' : '' ?>"
                            </div>
                            <div style="font-size: 11px; color: #6c757d;">
                                <strong>Reason:</strong> <?= htmlspecialchars($highlight['reason']) ?>
                            </div>
                        </div>
                    <?php endforeach; ?>
                <?php endif; ?>
            </div>

            <div class="alert alert-info">
                <strong><i class="fas fa-info-circle me-2"></i>How highlights work</strong>
                <ul class="mb-0 mt-2 small">
                    <li>ML flagged sentences are highlighted in <span style="background:#fff8dc;padding:2px 4px;"><strong>YELLOW</strong></span></li>
                    <li>Your custom highlights are shown in <span style="background:#d6e8fc;padding:2px 4px;"><strong>BLUE</strong></span></li>
                    <li>The PDF updates automatically when you add or remove a highlight</li>
                    <li>To download the PDF, use the download button on the PDF toolbar</li>
                </ul>
            </div>

            <h6 class="mt-4 mb-3"><i class="fas fa-list me-2"></i>Flagged Sentences (<?= count($ml_sentences) ?>)</h6>

            <div class="sentence-list">
                <?php if (empty($ml_sentences)): ?>
                    <p class="text-muted text-center py-4">
                        <i class="fas fa-check-circle fa-2x mb-2 d-block text-success"></i>
                        No similar sentences detected by ML model.
                    </p>
                <?php else: ?>
                    <?php foreach ($ml_sentences as $index => $sentence): ?>
                        <div class="sentence-item">
                            <div class="sentence-number">Sentence <?= $index + 1 ?></div>
                            <div><?= htmlspecialchars($sentence) ?></div>
                        </div>
                    <?php endforeach; ?>
                <?php endif; ?>
            </div>
        </div>
    </div>

    <script src="assets/libs/bootstrap/bootstrap.bundle.min.js"></script>
    <script src="assets/libs/sweetalert2/sweetalert2.all.min.js"></script>
    <script>
        const ipId = <?= $ip_id ?>;
        let chairHighlights = <?= json_encode($chair_highlights) ?>;
        let selectionMode = false;
        const needsGeneration = <?= $needs_generation ? 'true' : 'false' ?>;

        function toggleSelectionMode() {
            selectionMode = !selectionMode;
            const btn = document.getElementById('toggleSelectionBtn');
            const hint = document.getElementById('selectionHint');
            const textarea = document.getElementById('newSentence');

            if (selectionMode) {
                btn.className = 'btn btn-pastel btn-sm w-100';
                btn.innerHTML = '<i class="fas fa-check me-1"></i> Selection Mode ACTIVE - Drag text now';
                hint.innerHTML = '✅ Selection mode ON<br>Drag mouse over any text to capture it';
                hint.style.color = '#5b7fa6';
                hint.style.fontWeight = 'bold';

                textarea.style.background = '#eef4fb';
                textarea.style.borderColor = '#a8c5e6';
                textarea.placeholder = '✨ Drag text from anywhere - it will appear here!';

                document.addEventListener('mouseup', captureSelection);
                document.querySelector('.pdf-container').classList.add('pdf-selecting');
            } else {
                btn.className = 'btn btn-outline-secondary btn-sm w-100';
                btn.innerHTML = '<i class="fas fa-mouse-pointer me-1"></i> Enable Text Selection Mode';
                hint.innerHTML = '💡 Tip: Click button above, then drag text from anywhere.<br>Or manually copy-paste text below.';
                hint.style.color = '#6c757d';
                hint.style.fontWeight = 'normal';

                textarea.style.background = '#f8f9fa';
                textarea.style.borderColor = '#ced4da';
                textarea.placeholder = 'Text will appear here automatically when you select...';

                document.removeEventListener('mouseup', captureSelection);
                document.querySelector('.pdf-container').classList.remove('pdf-selecting');
            }
        }

        function captureSelection(e) {
            if (!selectionMode) return;

            const selection = window.getSelection();
            const pdfScroll = document.getElementById('pdfScroll');
            // Only capture text selected inside the PDF viewer
            if (!pdfScroll || !selection.anchorNode || !pdfScroll.contains(selection.anchorNode)) return;
            const selectedText = selection.toString().replace(/\s+/g, ' ').trim();

            if (selectedText.length >= 10) {
                document.getElementById('newSentence').value = selectedText;

                Swal.fire({
                    icon: 'success',
                    title: 'Text Captured!',
                    html: `<p class="mb-2">Selected text has been added to the form.</p><p class="small text-muted">Now add a reason and click "Add Highlight"</p>`,
                    toast: true,
                    position: 'top-end',
                    timer: 2500,
                    showConfirmButton: false,
                    timerProgressBar: true
                });

                setTimeout(() => {
                    document.getElementById('newReason').focus();
                }, 500);

                selection.removeAllRanges();
            }
        }

        function addHighlight() {
            const sentence = document.getElementById('newSentence').value.trim();
            const reason = document.getElementById('newReason').value.trim();

            if (!sentence) {
                Swal.fire({
                    icon: 'warning',
                    title: 'Missing Information',
                    text: 'Please enter the sentence to highlight',
                    toast: true,
                    position: 'top-end',
                    timer: 3000,
                    showConfirmButton: false
                });
                return;
            }

            if (sentence.length < 10) {
                Swal.fire({
                    icon: 'warning',
                    title: 'Too Short',
                    text: 'Please enter at least 10 characters',
                    toast: true,
                    position: 'top-end',
                    timer: 3000,
                    showConfirmButton: false
                });
                return;
            }

            if (!reason) {
                Swal.fire({
                    icon: 'warning',
                    title: 'Missing Reason',
                    text: 'Please provide a reason for this highlight',
                    toast: true,
                    position: 'top-end',
                    timer: 3000,
                    showConfirmButton: false
                });
                return;
            }

            chairHighlights.push({
                sentence: sentence,
                reason: reason,
                added_at: new Date().toISOString()
            });

            saveHighlights('Highlight added!');
        }

        function removeHighlight(index) {
            Swal.fire({
                title: 'Remove Highlight?',
                text: 'This will be removed from the PDF',
                icon: 'warning',
                showCancelButton: true,
                confirmButtonColor: '#d33',
                confirmButtonText: 'Yes, remove',
                cancelButtonText: 'Cancel'
            }).then((result) => {
                if (result.isConfirmed) {
                    chairHighlights.splice(index, 1);
                    saveHighlights('Highlight removed!');
                }
            });
        }

        // Ask the generator (silent mode = JSON only, no download)
        function regenerateHighlightedPDF() {
            return fetch(`generate_highlighted_pdf.php?ip_id=${ipId}&silent=1`)
                .then(r => r.json())
                .then(d => {
                    if (!d.success) throw new Error(d.error || 'PDF regeneration failed');
                    return d;
                });
        }

        function saveHighlights(message) {
            return fetch('save_chairperson_highlights.php', {
                method: 'POST',
                headers: { 'Content-Type': 'application/json' },
                body: JSON.stringify({
                    ip_id: ipId,
                    highlights: chairHighlights
                })
            })
            .then(response => response.json())
            .then(data => {
                if (!data.success) throw new Error(data.error || 'Save failed');

                Swal.fire({
                    title: 'Saved',
                    text: message + ' Regenerating PDF...',
                    allowOutsideClick: false,
                    showConfirmButton: false,
                    didOpen: () => Swal.showLoading()
                });

                // Wait for the new PDF before reloading
                return regenerateHighlightedPDF();
            })
            .then(() => reloadKeepingPosition())
            .catch(error => {
                Swal.fire({
                    icon: 'error',
                    title: 'Error',
                    text: error.message
                });
            });
        }

        // First open: build the highlighted PDF if it doesn't exist yet (no download)
        if (needsGeneration) {
            Swal.fire({
                title: 'Preparing highlighted PDF...',
                text: 'Please wait, this may take a few seconds.',
                allowOutsideClick: false,
                showConfirmButton: false,
                didOpen: () => Swal.showLoading()
            });

            regenerateHighlightedPDF()
                .then(d => {
                    if (d.file) {
                        location.reload();
                    } else {
                        Swal.close();
                    }
                })
                .catch(err => {
                    Swal.fire({
                        icon: 'error',
                        title: 'Could not generate highlights',
                        text: err.message
                    });
                });
        }

        // ===== PDF viewer (PDF.js) - lets text selection work in this page =====
        const pdfUrl = <?= json_encode($pdf_exists ? $pdf_src : '') ?>;
        let pdfDoc = null;
        let pdfZoom = null;        // null = fit width
        let pdfScale = 1;
        let renderToken = 0;

        // Position saved before a reload (so the PDF doesn't jump back to the top)
        const POS_KEY = 'mlhl_pos_' + ipId;
        let pendingRatio = null;
        try {
            const saved = JSON.parse(sessionStorage.getItem(POS_KEY) || 'null');
            if (saved) {
                sessionStorage.removeItem(POS_KEY);
                pendingRatio = typeof saved.ratio === 'number' ? saved.ratio : null;
                if (saved.zoom === null || typeof saved.zoom === 'number') pdfZoom = saved.zoom;
                const sb = document.querySelector('.sidebar');
                if (sb && typeof saved.side === 'number') sb.scrollTop = saved.side;
            }
        } catch (e) {}

        function reloadKeepingPosition() {
            try {
                const scroller = document.getElementById('pdfScroll');
                const sb = document.querySelector('.sidebar');
                sessionStorage.setItem(POS_KEY, JSON.stringify({
                    ratio: scroller && scroller.scrollHeight ? scroller.scrollTop / scroller.scrollHeight : 0,
                    zoom: pdfZoom,
                    side: sb ? sb.scrollTop : 0
                }));
            } catch (e) {}
            location.reload();
        }

        async function renderAllPages() {
            const token = ++renderToken;
            const container = document.getElementById('pdfPages');
            const scroller = document.getElementById('pdfScroll');

            // Remember where the user is before the pages are cleared
            let ratio = pendingRatio;
            if (ratio === null) {
                ratio = scroller.scrollHeight > 0 ? scroller.scrollTop / scroller.scrollHeight : 0;
            }
            pendingRatio = null;

            container.innerHTML = '';
            const availWidth = scroller.clientWidth - 32;
            const dpr = window.devicePixelRatio || 1;

            // Pass 1: create every page placeholder at its final size so scrolling can be restored right away
            const items = [];
            for (let n = 1; n <= pdfDoc.numPages; n++) {
                const page = await pdfDoc.getPage(n);
                if (token !== renderToken) return;
                const base = page.getViewport({ scale: 1 });
                const scale = pdfZoom !== null ? pdfZoom : Math.max(0.5, availWidth / base.width);
                if (n === 1) pdfScale = scale;
                const viewport = page.getViewport({ scale });

                const wrap = document.createElement('div');
                wrap.className = 'pdf-page';
                wrap.style.width = viewport.width + 'px';
                wrap.style.height = viewport.height + 'px';
                container.appendChild(wrap);
                items.push({ page, viewport, scale, wrap });
            }

            scroller.scrollTop = ratio * scroller.scrollHeight;

            // Pass 2: draw each page
            for (const it of items) {
                if (token !== renderToken) return;
                const { page, viewport, scale, wrap } = it;

                const canvas = document.createElement('canvas');
                canvas.width = Math.floor(viewport.width * dpr);
                canvas.height = Math.floor(viewport.height * dpr);
                canvas.style.width = viewport.width + 'px';
                canvas.style.height = viewport.height + 'px';

                const textDiv = document.createElement('div');
                textDiv.className = 'textLayer';
                textDiv.style.setProperty('--scale-factor', scale);

                wrap.appendChild(canvas);
                wrap.appendChild(textDiv);

                await page.render({
                    canvasContext: canvas.getContext('2d'),
                    viewport: viewport,
                    transform: dpr !== 1 ? [dpr, 0, 0, dpr, 0, 0] : null
                }).promise;

                const textContent = await page.getTextContent();
                if (token !== renderToken) return;
                pdfjsLib.renderTextLayer({
                    textContentSource: textContent,
                    container: textDiv,
                    viewport: viewport,
                    textDivs: []
                });
            }
        }

        function zoomIn()  { pdfZoom = Math.min(4, (pdfZoom ?? pdfScale) + 0.25); if (pdfDoc) renderAllPages(); }
        function zoomOut() { pdfZoom = Math.max(0.5, (pdfZoom ?? pdfScale) - 0.25); if (pdfDoc) renderAllPages(); }
        function zoomFit() { pdfZoom = null; if (pdfDoc) renderAllPages(); }

        if (pdfUrl && window.pdfjsLib) {
            pdfjsLib.GlobalWorkerOptions.workerSrc = 'https://cdnjs.cloudflare.com/ajax/libs/pdf.js/3.11.174/pdf.worker.min.js';
            pdfjsLib.getDocument(pdfUrl).promise
                .then(doc => { pdfDoc = doc; return renderAllPages(); })
                .catch(err => {
                    document.getElementById('pdfPages').innerHTML =
                        '<p style="color:#fff;text-align:center;padding:40px;">Could not load PDF: ' + err.message + '</p>';
                });

            let resizeTimer;
            window.addEventListener('resize', () => {
                clearTimeout(resizeTimer);
                resizeTimer = setTimeout(() => { if (pdfDoc && pdfZoom === null) renderAllPages(); }, 250);
            });
        }

        // PWA-friendly back navigation
        function goBack() {
            if (window.history.length > 1 && document.referrer) {
                window.history.back();
            } else {
                window.location.href = 'admin_dashboard.php?page=all_applications&tab=ongoing';
            }
        }
    </script>
</body>
</html>