<?php
include("includes/auth_check.php");
include("db_connect.php");

// Silent background asset downloader
$js_dir = __DIR__ . '/js';
$tess_dir = $js_dir . '/tessdata';

$required_files = [
    'js/tesseract.min.js' => 'https://cdn.jsdelivr.net/npm/tesseract.js@5/dist/tesseract.min.js',
    'js/worker.min.js' => 'https://cdn.jsdelivr.net/npm/tesseract.js@5/dist/worker.min.js',
    'js/tesseract-core.wasm.js' => 'https://cdn.jsdelivr.net/npm/tesseract.js-core@5/tesseract-core.wasm.js',
    'js/tesseract-core-simd.wasm.js' => 'https://cdn.jsdelivr.net/npm/tesseract.js-core@5/tesseract-core-simd.wasm.js',
    'js/tesseract-core-lstm.wasm.js' => 'https://cdn.jsdelivr.net/npm/tesseract.js-core@5/tesseract-core-lstm.wasm.js',
    'js/tesseract-core-simd-lstm.wasm.js' => 'https://cdn.jsdelivr.net/npm/tesseract.js-core@5/tesseract-core-simd-lstm.wasm.js',
    'js/tessdata/eng.traineddata.gz' => 'https://raw.githubusercontent.com/naptha/tessdata/gh-pages/4.0.0/eng.traineddata.gz'
];

$assets_missing = false;
foreach ($required_files as $local => $remote) {
    $local_path = __DIR__ . '/' . $local;
    if (!file_exists($local_path) || filesize($local_path) < 1000) {
        $assets_missing = true;
        break;
    }
}

// Silently download assets on page load if missing
if ($assets_missing) {
    if (!file_exists($js_dir)) {
        mkdir($js_dir, 0777, true);
    }
    if (!file_exists($tess_dir)) {
        mkdir($tess_dir, 0777, true);
    }
    
    $ctx = stream_context_create([
        'http' => [
            'header' => "User-Agent: Mozilla/5.0 (Windows NT 10.0; Win64; x64)\r\n",
            'timeout' => 60
        ]
    ]);
    
    foreach ($required_files as $local => $remote) {
        $local_path = __DIR__ . '/' . $local;
        if (!file_exists($local_path) || filesize($local_path) < 1000) {
            $success = @copy($remote, $local_path, $ctx);
            if (!$success) {
                $content = @file_get_contents($remote, false, $ctx);
                if ($content !== false && strlen($content) > 0) {
                    file_put_contents($local_path, $content);
                }
            }
        }
    }
    
    // Re-check after silent download
    $assets_missing = false;
    foreach ($required_files as $local => $remote) {
        $local_path = __DIR__ . '/' . $local;
        if (!file_exists($local_path) || filesize($local_path) < 1000) {
            $assets_missing = true;
            break;
        }
    }
}

$feedback_status = ""; // "granted" or "denied"
$driver_name = "";
$driver_role = "";
$driver_dept = "";
$logged_plate = "";
$selected_gate = "";
$error_msg = "";

if (isset($_POST['verify'])) {
    $plate_number = strtoupper(trim($_POST['plate_number']));
    $gate_name = isset($_POST['gate_name']) ? trim($_POST['gate_name']) : '';

    if (empty($plate_number) || empty($gate_name)) {
        $_SESSION['error_msg'] = "Please enter a plate number and select a gate location.";
    } else {
        // Read gate statuses to check if gate is currently offline
        $status_file = __DIR__ . '/gate_status.json';
        $gate_status = ['Main Gate' => 'Active', 'Back Gate' => 'Active'];
        clearstatcache();
        if (file_exists($status_file)) {
            $decoded = json_decode(file_get_contents($status_file), true);
            if (is_array($decoded)) {
                foreach ($decoded as $k => $v) {
                    $normalized_k = ($k === 'Main Gate' || $k === 'Back Gate') ? $k : (($k === 'Main Gate Cam' || strpos($k, 'Main') !== false) ? 'Main Gate' : 'Back Gate');
                    $normalized_v = (strcasecmp($v, 'Active') === 0) ? 'Active' : 'Offline';
                    $gate_status[$normalized_k] = $normalized_v;
                }
            }
        }

        if (isset($gate_status[$gate_name]) && strcasecmp($gate_status[$gate_name], 'Active') !== 0) {
            $_SESSION['error_msg'] = "Error: The selected gate ($gate_name) is currently OFFLINE / SUSPENDED. Camera capture aborted.";
            header("Location: verify_plate.php");
            exit();
        }

        // Validation check for Ghanaian/realistic plate format
        $standardRegex = '/^[A-Z]{2}-\d{1,4}-\d{2}$/i';
        $dvRegex = '/^DV-\d{1,4}(-\d{2})?$/i';
        $gvRegex = '/^GV-\d{1,4}(-\d{2})?$/i';
        $fallbackRegex = '/^[A-Z0-9-]{4,15}$/i';

        if (!preg_match($standardRegex, $plate_number) && 
            !preg_match($dvRegex, $plate_number) && 
            !preg_match($gvRegex, $plate_number) && 
            !preg_match($fallbackRegex, $plate_number)) {
            
            $_SESSION['error_msg'] = "Error: Invalid plate number format. Use realistic formats like GS-1234-23, DV-1234, or GV-1234.";
            header("Location: verify_plate.php");
            exit();
        }

        $logged_plate = $plate_number;
        $selected_gate = $gate_name;

        // Prepared statement to fetch registration details securely including Email, Phone, and Ownership Type
        $stmt = mysqli_prepare($conn, "
            SELECT v.Plate_Number, v.Ownership_Type, u.Full_Name, u.Email, u.Phone_Number, u.Role, u.Faculty 
            FROM Vehicles v 
            JOIN Users u ON v.User_ID = u.User_ID 
            WHERE v.Plate_Number = ?
        ");

        if ($stmt) {
            mysqli_stmt_bind_param($stmt, "s", $plate_number);
            mysqli_stmt_execute($stmt);
            $result = mysqli_stmt_get_result($stmt);

            if ($row = mysqli_fetch_assoc($result)) {
                $feedback_status = "granted";
                $driver_name = $row['Full_Name'];
                $driver_email = $row['Email'];
                $driver_phone = $row['Phone_Number'];
                $driver_role = $row['Role'];
                $driver_dept = $row['Faculty'];
                $driver_ownership = $row['Ownership_Type'];

                // Log entry into Access_Logs
                $log_stmt = mysqli_prepare($conn, "
                    INSERT INTO Access_Logs (Plate_Number, Gate_Name, Status) 
                    VALUES (?, ?, 'Access Granted')
                ");
                if ($log_stmt) {
                    mysqli_stmt_bind_param($log_stmt, "ss", $plate_number, $gate_name);
                    mysqli_stmt_execute($log_stmt);
                    mysqli_stmt_close($log_stmt);
                }
            } else {
                $feedback_status = "denied";

                // Log failed entry into Access_Logs
                $log_stmt = mysqli_prepare($conn, "
                    INSERT INTO Access_Logs (Plate_Number, Gate_Name, Status) 
                    VALUES (?, ?, 'Access Denied / Flagged')
                ");
                if ($log_stmt) {
                    mysqli_stmt_bind_param($log_stmt, "ss", $plate_number, $gate_name);
                    mysqli_stmt_execute($log_stmt);
                    mysqli_stmt_close($log_stmt);
                }
            }
            mysqli_stmt_close($stmt);

            // Set session variables to persist information over redirect
            $_SESSION['feedback_status'] = $feedback_status;
            $_SESSION['driver_name'] = $driver_name;
            $_SESSION['driver_email'] = $driver_email;
            $_SESSION['driver_phone'] = isset($_SESSION['driver_phone']) ? $_SESSION['driver_phone'] : '';
            $_SESSION['driver_role'] = $driver_role;
            $_SESSION['driver_dept'] = $driver_dept;
            $_SESSION['driver_ownership'] = $driver_ownership;
            $_SESSION['logged_plate'] = $plate_number;
            $_SESSION['selected_gate'] = $gate_name;
        } else {
            $_SESSION['error_msg'] = "System error occurred. Failed to query DB.";
        }
    }
    
    // Redirect to the same page to prevent duplicate form submissions
    header("Location: verify_plate.php");
    exit();
}

// Check and clear session flash data
if (isset($_SESSION['feedback_status'])) {
    $feedback_status = $_SESSION['feedback_status'];
    $driver_name = $_SESSION['driver_name'];
    $driver_email = $_SESSION['driver_email'];
    $driver_phone = isset($_SESSION['driver_phone']) ? $_SESSION['driver_phone'] : '';
    $driver_role = $_SESSION['driver_role'];
    $driver_dept = $_SESSION['driver_dept'];
    $driver_ownership = isset($_SESSION['driver_ownership']) ? $_SESSION['driver_ownership'] : '';
    $logged_plate = $_SESSION['logged_plate'];
    $selected_gate = $_SESSION['selected_gate'];
    
    unset($_SESSION['feedback_status']);
    unset($_SESSION['driver_name']);
    unset($_SESSION['driver_email']);
    unset($_SESSION['driver_phone']);
    unset($_SESSION['driver_role']);
    unset($_SESSION['driver_dept']);
    unset($_SESSION['driver_ownership']);
    unset($_SESSION['logged_plate']);
    unset($_SESSION['selected_gate']);
}
if (isset($_SESSION['error_msg'])) {
    $error_msg = $_SESSION['error_msg'];
    unset($_SESSION['error_msg']);
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="description" content="Verify vehicle license plates captured by the gate camera. Automated verification triggers gate opens or security flags.">
    <title>Plate Verification | RMU Digital Gate System</title>
    <link rel="stylesheet" href="css/style.css?v=1.1">
    <style>
        .scanner-container {
            position: relative;
            width: 100%;
            height: 0;
            padding-bottom: 75%;
            background-color: #000;
            border-radius: 8px;
            overflow: hidden;
            border: 1.5px solid var(--border-color);
        }
        #webcam-stream {
            position: absolute;
            top: 0;
            left: 0;
            width: 100%;
            height: 100%;
            object-fit: cover;
        }
        #scanner-line {
            position: absolute;
            left: 10%;
            width: 80%;
            height: 3px;
            background-color: #10b981;
            box-shadow: 0 0 10px #10b981, 0 0 20px #10b981;
            opacity: 0.8;
            animation: scanAnimation 2s infinite ease-in-out;
        }
        #camera-flash {
            display: none;
            position: absolute;
            top: 0;
            left: 0;
            width: 100%;
            height: 100%;
            background-color: #ffffff;
            z-index: 100;
        }
        @keyframes scanAnimation {
            0% { top: 15%; }
            50% { top: 85%; }
            100% { top: 15%; }
        }
    </style>
    <?php if (!$assets_missing): ?>
        <script src="js/tesseract.min.js"></script>
    <?php endif; ?>
</head>
<body>

<header>
    <?php include("includes/navbar.php"); ?>
</header>

<main class="container">
    <div class="card">
        <h1>Verify Plate (Gate Input)</h1>
        <p>This panel processes plate number strings sent by cameras to determine access permissions.</p>

        <!-- Feedback Messages -->
        <?php if (!empty($error_msg)): ?>
            <div class="alert alert-danger" role="alert" id="error-alert">
                <?= $error_msg; ?>
            </div>
        <?php endif; ?>

        <?php if ($feedback_status === "granted"): ?>
            <div class="alert alert-success" role="alert" id="access-granted-alert">
                <h3 style="margin-bottom: 8px; font-size: 18px;">🔓 ACCESS GRANTED - GATE OPENING</h3>
                <p style="margin: 0; color: inherit; font-size: 15px;">
                    <strong>Plate:</strong> <?= htmlspecialchars($logged_plate); ?> (<?= htmlspecialchars($driver_ownership); ?> Vehicle)<br>
                    <strong>Owner:</strong> <?= htmlspecialchars($driver_name); ?> (<?= htmlspecialchars($driver_role); ?>)<br>
                    <strong>Contact:</strong> <?= htmlspecialchars($driver_email); ?><?= !empty($driver_phone) ? ' / ' . htmlspecialchars($driver_phone) : ''; ?><br>
                    <strong><?= ($driver_role === 'Administrative and Support Staff') ? 'Office / Unit' : (($driver_role === 'Affiliate') ? 'Affiliation' : 'Faculty'); ?>:</strong> <?= htmlspecialchars($driver_dept); ?><br>
                    <strong>Gate Location:</strong> <?= htmlspecialchars($selected_gate); ?><br>
                    <em>Command: Signal sent to lift barrier.</em>
                </p>
            </div>
        <?php elseif ($feedback_status === "denied"): ?>
            <div class="alert alert-danger alert-danger-flash" role="alert" id="access-denied-alert">
                <h3 style="margin-bottom: 8px; font-size: 18px;">🚨 ACCESS DENIED - SECURITY OFFICER FLAGGED</h3>
                <p style="margin: 0; color: inherit; font-size: 15px;">
                    <strong>Plate:</strong> <?= htmlspecialchars($logged_plate); ?><br>
                    <strong>Gate Location:</strong> <?= htmlspecialchars($selected_gate); ?><br>
                    <strong>Status:</strong> Unrecognized vehicle. The gate remains locked.<br>
                    <em>Command: Alert dispatched to security monitors.</em>
                </p>
            </div>
        <?php endif; ?>

        <!-- Form inside card layout -->
        <form method="POST" action="verify_plate.php" id="verify-plate-form">
            <div class="form-group">
                <label for="plate_number">Captured Plate Number</label>
                <div style="display: flex; gap: 10px; align-items: center;">
                    <input type="text" name="plate_number" id="plate_number" placeholder="Enter captured plate number..." value="<?= htmlspecialchars($logged_plate); ?>" style="flex: 1;" required>
                    <button type="button" id="open-webcam-btn" style="white-space: nowrap; padding: 12px 18px; font-size: 14px; background-color: #10b981; box-shadow: 0 4px 6px -1px rgba(16, 185, 129, 0.2);">
                        📸 Scan Plate
                    </button>
                </div>
            </div>

            <div class="form-group">
                <label for="gate_name">Active Gate Location</label>
                <select name="gate_name" id="gate_name" required>
                    <option value="" disabled <?= empty($selected_gate) ? 'selected' : ''; ?>>Select active gate...</option>
                    <option value="Main Gate" <?= $selected_gate === 'Main Gate' ? 'selected' : ''; ?>>Main Gate</option>
                    <option value="Back Gate" <?= $selected_gate === 'Back Gate' ? 'selected' : ''; ?>>Back Gate</option>
                </select>
            </div>

            <div class="btn-container">
                <input type="submit" name="verify" value="Simulate Camera Verification" id="submit-btn">
            </div>
        </form>
    </div>
</main>

<!-- Webcam Scanning Modal Overlay -->
<div id="webcam-modal" style="display: none; position: fixed; top: 0; left: 0; width: 100vw; height: 100vh; background-color: rgba(15, 23, 42, 0.85); z-index: 2000; align-items: center; justify-content: center; backdrop-filter: blur(8px); padding: 20px;">
    <div class="card" style="width: 100%; max-width: 640px; border-top: 4px solid #10b981; padding: 25px; margin-top: 0; box-shadow: 0 20px 25px -5px rgba(0,0,0,0.3); max-height: 90vh; overflow-y: auto;">
        <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 15px;">
            <h2 style="margin: 0; font-size: 20px;">Live Camera OCR Scanner</h2>
            <span id="close-modal-btn" style="cursor: pointer; font-size: 24px; color: var(--text-secondary);">&times;</span>
        </div>
        
        <div class="scanner-container">
            <video id="webcam-stream" autoplay playsinline></video>
            <div id="scanner-line"></div>
            <div id="camera-flash"></div>
        </div>

        <div style="margin-top: 15px; background-color: #0f172a; padding: 12px 15px; border-radius: 6px; border: 1.5px solid var(--border-color);">
            <div style="font-size: 11px; text-transform: uppercase; letter-spacing: 0.05em; color: var(--text-secondary); margin-bottom: 4px;">Live Scanner Diagnostic Output</div>
            <div id="ocr-diagnostic-readout" style="font-family: monospace; font-size: 18px; font-weight: bold; color: #10b981; min-height: 24px;">Initializing OCR Engine...</div>
        </div>

        <div style="margin-top: 15px; font-size: 13px; color: var(--text-secondary); display: flex; gap: 8px; align-items: flex-start; line-height: 1.4;">
            <span style="font-size: 16px;">💡</span>
            <span><strong>Scanning Tips:</strong> Center the license plate inside the scanner window. Hold the camera/paper steady. Ensure clear, bright lighting (avoid heavy shadows or lens glare). For handwritten numbers, write in bold uppercase black marker on white paper.</span>
        </div>
        
        <div style="display: flex; justify-content: flex-end; gap: 10px; margin-top: 20px; border-top: 1px solid var(--border-color); padding-top: 15px;">
            <button type="button" id="cancel-webcam-btn" style="background-color: var(--text-secondary); box-shadow: none;">Cancel</button>
        </div>
    </div>
</div>

<footer class="text-center" style="margin-top: 40px; color: var(--text-secondary); font-size: 14px;">
    <p>&copy; <?= date("Y"); ?> Regional Maritime University. Automated Gate System Project.</p>
</footer>

<script>
    const plateInput = document.getElementById('plate_number');
    if (plateInput) {
        plateInput.addEventListener('input', function(e) {
            let val = e.target.value.toUpperCase();
            val = val.replace(/[^A-Z0-9-]/g, '');
            
            // If the user has manually typed a second hyphen, do not auto-format to avoid messing up manual formats
            let hyphenCount = (val.match(/-/g) || []).length;
            if (hyphenCount < 2) {
                let clean = val.replace(/-/g, '');
                if (clean.length > 2) {
                    let prefix = clean.substring(0, 2);
                    let rest = clean.substring(2);
                    
                    if (/^[A-Z]{2}$/.test(prefix)) {
                        let numMatch = rest.match(/^\d+/);
                        if (numMatch) {
                            let num = numMatch[0];
                            let year = "";
                            if (num.length > 4) {
                                year = num.substring(4, 6);
                                num = num.substring(0, 4);
                            }
                            
                            let formatted = prefix + '-' + num;
                            if (year.length > 0) {
                                formatted += '-' + year;
                            }
                            val = formatted;
                        }
                    }
                }
            }
            e.target.value = val;
        });

        plateInput.addEventListener('change', function(e) {
            let val = e.target.value;
            if (val.length === 0) return;
            
            const standardRegex = /^[A-Z]{2}-\d{1,4}-\d{2}$/;
            const dvRegex = /^DV-\d{1,4}(-\d{2})?$/;
            const gvRegex = /^GV-\d{1,4}(-\d{2})?$/;
            const fallbackRegex = /^[A-Z0-9-]{4,15}$/;
            
            const isValid = standardRegex.test(val) || dvRegex.test(val) || gvRegex.test(val) || fallbackRegex.test(val);
            if (!isValid) {
                alert("Warning: Plate number format may be invalid.\nRealistic Ghanaian formats: XX-1234-23 (Standard), DV-1234 (Trade), or GV-1234 (Government).");
            }
        });
    }

    // Camera Stream & OCR Controller
    const openWebcamBtn = document.getElementById('open-webcam-btn');
    const webcamModal = document.getElementById('webcam-modal');
    const closeModalBtn = document.getElementById('close-modal-btn');
    const cancelWebcamBtn = document.getElementById('cancel-webcam-btn');
    const video = document.getElementById('webcam-stream');
    const cameraFlash = document.getElementById('camera-flash');
    const ocrDiagnostics = document.getElementById('ocr-diagnostic-readout');

    let stream = null;
    let ocrWorker = null;
    let scanInterval = null;
    let scanTimeout = null;
    let isOcrBusy = false;
    let hasFoundMatch = false;

    // Check if script is loaded
    const isLibraryLoaded = typeof Tesseract !== 'undefined';

    async function initOcr() {
        if (!isLibraryLoaded) {
            ocrDiagnostics.textContent = "OCR Error: Assets not downloaded yet. Please reload the page.";
            return;
        }
        if (ocrWorker) return;
        try {
            ocrDiagnostics.textContent = "Loading local OCR engine assets...";
            ocrWorker = await Tesseract.createWorker('eng', 1, {
                workerPath: 'js/worker.min.js',
                corePath: 'js/tesseract-core.wasm.js',
                langPath: 'js/tessdata',
                logger: m => {
                    if (m.status === 'recognizing text') {
                        ocrDiagnostics.textContent = `Analyzing Frame: ${Math.round(m.progress * 100)}%`;
                    }
                }
            });

            await ocrWorker.setParameters({
                tessedit_char_whitelist: 'ABCDEFGHIJKLMNOPQRSTUVWXYZ0123456789-',
                tessedit_pageseg_mode: '7' // Single line text segmentation
            });
            
            ocrDiagnostics.textContent = "[Scanning...] Align plate in video frame.";
        } catch (err) {
            ocrDiagnostics.textContent = "OCR Initialization failed. Check browser console.";
            console.error("Tesseract Init Error:", err);
        }
    }

    async function startCamera() {
        hasFoundMatch = false;
        ocrDiagnostics.textContent = "Opening webcam stream...";
        try {
            stream = await navigator.mediaDevices.getUserMedia({
                video: { facingMode: 'environment', width: { ideal: 1280 }, height: { ideal: 720 } }
            });
            video.srcObject = stream;
            webcamModal.style.display = 'flex';
            
            // Initialize OCR worker in parallel
            await initOcr();
            
            // Start recursive scanning loop
            if (isLibraryLoaded && ocrWorker) {
                scanInterval = setInterval(processFrame, 1200);
            } else if (!isLibraryLoaded) {
                ocrDiagnostics.textContent = "⚠️ Assets are downloading in the background. Please wait, then re-open.";
            }
            
            // 15 seconds timeout
            scanTimeout = setTimeout(() => {
                if (!hasFoundMatch) {
                    if (scanInterval) {
                        clearInterval(scanInterval);
                        scanInterval = null;
                    }
                    if (stream) {
                        stream.getTracks().forEach(track => track.stop());
                        stream = null;
                    }
                    ocrDiagnostics.textContent = "❌ No number plate found.";
                    ocrDiagnostics.style.color = "#ef4444"; // Highlight in red
                }
            }, 15000);
            
        } catch (err) {
            alert("Webcam Access Denied/Unavailable. Please ensure camera permissions are active.");
            console.error("Camera Access Error:", err);
            stopCamera();
        }
    }

    function stopCamera() {
        if (scanInterval) {
            clearInterval(scanInterval);
            scanInterval = null;
        }
        if (scanTimeout) {
            clearTimeout(scanTimeout);
            scanTimeout = null;
        }
        if (stream) {
            stream.getTracks().forEach(track => track.stop());
            stream = null;
        }
        webcamModal.style.display = 'none';
        cameraFlash.style.display = 'none';
        ocrDiagnostics.style.color = "#10b981"; // Reset diagnostic text color
    }

    // Capture, preprocess and perform local OCR on a video frame
    async function processFrame() {
        if (isOcrBusy || !ocrWorker || hasFoundMatch || !stream) return;
        
        isOcrBusy = true;
        
        try {
            // Create offscreen canvas to capture and preprocess frame
            const canvas = document.createElement('canvas');
            canvas.width = 640;
            canvas.height = 480;
            const ctx = canvas.getContext('2d');
            
            // Draw central window region of the video feed to focus on the plate
            ctx.drawImage(video, 0, 0, canvas.width, canvas.height);
            
            // Apply Image Preprocessing: Grayscale & Contrast Boosting
            const imgData = ctx.getImageData(0, 0, canvas.width, canvas.height);
            const data = imgData.data;
            
            for (let i = 0; i < data.length; i += 4) {
                const r = data[i];
                const g = data[i+1];
                const b = data[i+2];
                
                // Grayscale conversions using standard luminosity formula
                const gray = 0.299 * r + 0.587 * g + 0.114 * b;
                
                // Boost contrast: Scale values away from midtone (128)
                const factor = 3.0; // Higher contrast multiplier
                let contrasted = factor * (gray - 128) + 128;
                
                // Clamp limits
                if (contrasted < 0) contrasted = 0;
                if (contrasted > 255) contrasted = 255;
                
                data[i] = contrasted;     // Red
                data[i+1] = contrasted;   // Green
                data[i+2] = contrasted;   // Blue
            }
            
            ctx.putImageData(imgData, 0, 0);
            
            // Send preprocessed canvas to Tesseract.js local worker
            const result = await ocrWorker.recognize(canvas);
            const rawText = result.data.text;
            
            // Clean read string by whitelisting character set
            let recognized = rawText.toUpperCase().replace(/[^A-Z0-9-]/g, '').trim();
            
            // Format check and feedback
            if (recognized.length > 0) {
                ocrDiagnostics.textContent = `Detected Text: "${recognized}"`;
                
                // Regex check for plate structures
                const standardRegex = /^[A-Z]{2}-\d{1,4}-\d{2}$/;
                const dvRegex = /^DV-\d{1,4}(-\d{2})?$/;
                const gvRegex = /^GV-\d{1,4}(-\d{2})?$/;
                
                // Check direct matches or extract a clean sub-string matching standard plate formats
                let matchedPlate = "";
                
                if (standardRegex.test(recognized)) {
                    matchedPlate = recognized;
                } else if (dvRegex.test(recognized)) {
                    matchedPlate = recognized;
                } else if (gvRegex.test(recognized)) {
                    matchedPlate = recognized;
                } else {
                    // Try to find a sub-segment plate matching (e.g. GS-1234-23 embedded in noise)
                    const subStandard = recognized.match(/[A-Z]{2}-\d{1,4}-\d{2}/);
                    const subDv = recognized.match(/DV-\d{1,4}(-\d{2})?/);
                    const subGv = recognized.match(/GV-\d{1,4}(-\d{2})?/);
                    
                    if (subStandard) {
                        matchedPlate = subStandard[0];
                    } else if (subDv) {
                        matchedPlate = subDv[0];
                    } else if (subGv) {
                        matchedPlate = subGv[0];
                    } else if (recognized.length >= 4 && recognized.length <= 12 && /\d/.test(recognized) && /[A-Z]/.test(recognized)) {
                        // Fallback: If it's a medium-sized string containing at least one digit and letter
                        matchedPlate = recognized;
                    }
                }
                
                if (matchedPlate.length > 0) {
                    hasFoundMatch = true;
                    ocrDiagnostics.textContent = `🎯 Match Found: ${matchedPlate}!`;
                    
                    // Flash effect
                    cameraFlash.style.display = 'block';
                    cameraFlash.style.opacity = '1';
                    
                    setTimeout(() => {
                        cameraFlash.style.transition = 'opacity 0.3s ease-out';
                        cameraFlash.style.opacity = '0';
                        
                        setTimeout(() => {
                            plateInput.value = matchedPlate;
                            plateInput.dispatchEvent(new Event('input'));
                            stopCamera();
                        }, 300);
                    }, 80);
                }
            } else {
                ocrDiagnostics.textContent = "[Scanning...] Align plate in video window.";
            }
        } catch (err) {
            console.error("Frame recognition error:", err);
        } finally {
            isOcrBusy = false;
        }
    }

    if (openWebcamBtn) openWebcamBtn.addEventListener('click', startCamera);
    if (closeModalBtn) closeModalBtn.addEventListener('click', stopCamera);
    if (cancelWebcamBtn) cancelWebcamBtn.addEventListener('click', stopCamera);
</script>

</body>
</html>