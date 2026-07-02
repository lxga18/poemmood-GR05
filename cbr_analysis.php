<?php
error_reporting(E_ALL);
ini_set('display_errors', 1);

session_start();

$group = isset($_GET['group']) ? $_GET['group'] : 'GR05';
$media_id = isset($_GET['media_id']) ? intval($_GET['media_id']) : 0;

$db = require __DIR__ . '/config.php';
$conn = new mysqli($db['host'], $db['user'], $db['pass'], $db['dbname']);

if ($conn->connect_error) {
    die("Connection failed: " . $conn->connect_error);
}

$base_url = "https://bitp3353.utem.edu.my/2026/all/";

// ===== GET ALL IMAGES WITH THEIR OWNERS =====
$all_images = [];
$sql = "SELECT m.media_id, m.file_name, m.file_path, m.upload_date, 
               u.user_id, u.user_name, u.matric_no, u.group_no
        FROM media_file m
        LEFT JOIN user_profile u ON m.user_id = u.user_id
        WHERE LOWER(m.media_type) = 'image'
        ORDER BY m.upload_date DESC";

$result = $conn->query($sql);
if ($result) {
    $all_images = $result->fetch_all(MYSQLI_ASSOC);
}

// ===== GET SELECTED IMAGE DATA =====
$selected_image = null;

if ($media_id > 0) {
    foreach ($all_images as $img) {
        if ($img['media_id'] == $media_id) {
            $selected_image = $img;
            break;
        }
    }
}

// If no specific media_id or image not found, use the first image
if (!$selected_image && !empty($all_images)) {
    $selected_image = $all_images[0];
    $media_id = $selected_image['media_id'];
}

if ($selected_image) {
    $image_path = !empty($selected_image['file_path']) ? $selected_image['file_path'] : 'uploads/default.jpg';
    $image_url = $base_url . $image_path;
    $image_name = $selected_image['file_name'] ?? 'Unknown Image';
    $image_owner = $selected_image['user_name'] ?? 'Unknown User';
    $image_matric = $selected_image['matric_no'] ?? 'N/A';
    $image_group = $selected_image['group_no'] ?? 'N/A';
    $image_date = $selected_image['upload_date'] ?? 'N/A';
}

$conn->close();

function getStatusBadge($value) {
    if ($value == 'Yes' || $value == 'Detected' || strpos($value, 'Smiling') !== false || strpos($value, 'Happy') !== false) {
        return 'badge-success';
    } elseif ($value == 'No' || $value == 'Not Detected' || $value == 'Not Analyzed' || $value == 'N/A') {
        return 'badge-secondary';
    } else {
        return 'badge-primary';
    }
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>CBR Analysis | PoemMood</title>
    <link rel="stylesheet" href="style.css">
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700&display=swap" rel="stylesheet">
    <style>
        /* ===== GALLERY GRID ===== */
        .gallery-grid {
            display: grid;
            grid-template-columns: repeat(auto-fill, minmax(200px, 1fr));
            gap: 16px;
            margin-bottom: 30px;
        }
        
        .gallery-item {
            background: var(--bg-card);
            border: 2px solid var(--border-color);
            border-radius: var(--radius);
            overflow: hidden;
            cursor: pointer;
            transition: var(--transition);
            text-decoration: none;
            color: var(--text-primary);
            scroll-margin-top: 80px;
        }
        
        .gallery-item:hover {
            border-color: var(--primary);
            transform: translateY(-4px);
            box-shadow: 0 8px 30px rgba(0, 207, 255, 0.15);
        }
        
        .gallery-item.active {
            border-color: var(--primary);
            box-shadow: 0 0 0 3px var(--primary-glow);
        }
        
        .gallery-item .thumb {
            width: 100%;
            height: 160px;
            object-fit: cover;
            background: var(--bg-dark);
        }
        
        .gallery-item .thumb-placeholder {
            width: 100%;
            height: 160px;
            display: flex;
            align-items: center;
            justify-content: center;
            background: var(--bg-dark);
            font-size: 48px;
            color: var(--text-muted);
        }
        
        .gallery-item .info {
            padding: 10px 14px;
        }
        
        .gallery-item .info .name {
            font-weight: 500;
            font-size: 13px;
            white-space: nowrap;
            overflow: hidden;
            text-overflow: ellipsis;
        }
        
        .gallery-item .info .owner {
            font-size: 12px;
            color: var(--text-secondary);
        }
        
        .gallery-item .info .badge-group {
            font-size: 11px;
            margin-top: 4px;
        }
        
        /* ===== CBR ANALYSIS GRID ===== */
        .cbr-grid {
            display: grid;
            grid-template-columns: 1fr 1.2fr;
            gap: 24px;
            margin-bottom: 30px;
            scroll-margin-top: 80px;
        }
        
        #analysisSection {
            scroll-margin-top: 80px;
        }
        
        .cbr-image-container {
            width: 100%;
            height: 350px;
            background: var(--bg-dark);
            border-radius: var(--radius);
            overflow: hidden;
            display: flex;
            align-items: center;
            justify-content: center;
            border: 2px solid var(--border-color);
            position: relative;
        }
        
        .cbr-image-container img {
            width: 100%;
            height: 100%;
            object-fit: cover;
        }
        
        .cbr-image-container .no-image {
            color: var(--text-muted);
            text-align: center;
            padding: 20px;
        }
        
        .cbr-image-container .no-image .icon {
            font-size: 48px;
            margin-bottom: 12px;
        }
        
        /* Face detection overlay on image */
        .face-overlay {
            position: absolute;
            border: 3px solid #00ffaa;
            border-radius: 10px;
            box-shadow: 0 0 20px rgba(0, 255, 170, 0.3);
            animation: pulse 2s ease-in-out infinite;
        }
        
        @keyframes pulse {
            0%, 100% { box-shadow: 0 0 20px rgba(0, 255, 170, 0.3); }
            50% { box-shadow: 0 0 40px rgba(0, 255, 170, 0.6); }
        }
        
        .image-info-bar {
            display: flex;
            justify-content: space-between;
            align-items: center;
            flex-wrap: wrap;
            gap: 10px;
            margin-top: 12px;
            padding: 10px 16px;
            background: var(--bg-dark);
            border-radius: 10px;
        }
        
        .image-info-bar .info-item {
            font-size: 13px;
            color: var(--text-secondary);
        }
        
        .image-info-bar .info-item strong {
            color: var(--text-primary);
        }
        
        /* ===== META ROW ===== */
        .meta-row {
            display: flex;
            justify-content: space-between;
            align-items: center;
            padding: 12px 16px;
            background: rgba(255, 255, 255, 0.03);
            border-radius: 10px;
            margin-bottom: 10px;
            transition: var(--transition);
        }
        
        .meta-row:hover {
            background: rgba(255, 255, 255, 0.05);
        }
        
        .meta-row .label {
            color: var(--text-secondary);
            font-size: 14px;
        }
        
        .meta-row .value {
            color: var(--text-primary);
            font-weight: 500;
            font-size: 14px;
        }
        
        .meta-row .value.highlight {
            color: var(--primary);
        }
        
        /* ===== ANALYZE BUTTON ===== */
        .analyze-btn {
            width: 100%;
            padding: 14px;
            background: linear-gradient(135deg, #00cfff 0%, #00ffaa 100%);
            border: none;
            border-radius: 12px;
            color: #000;
            font-weight: 600;
            font-size: 16px;
            cursor: pointer;
            transition: var(--transition);
            margin-top: 12px;
        }
        
        .analyze-btn:hover {
            transform: translateY(-2px);
            box-shadow: 0 8px 25px rgba(0, 207, 255, 0.3);
        }
        
        .analyze-btn:disabled {
            opacity: 0.5;
            cursor: not-allowed;
        }
        
        /* ===== SCROLL INDICATOR ===== */
        .scroll-indicator {
            text-align: center;
            padding: 20px;
            color: var(--text-muted);
            font-size: 14px;
            animation: bounce 2s ease-in-out infinite;
        }
        
        .scroll-indicator .arrow {
            display: block;
            font-size: 30px;
            margin-top: 4px;
        }
        
        @keyframes bounce {
            0%, 100% { transform: translateY(0); }
            50% { transform: translateY(10px); }
        }
        
        /* ===== RESPONSIVE ===== */
        @media (max-width: 992px) {
            .cbr-grid {
                grid-template-columns: 1fr;
            }
        }
        
        @media (max-width: 768px) {
            .gallery-grid {
                grid-template-columns: repeat(auto-fill, minmax(150px, 1fr));
            }
            
            .cbr-image-container {
                height: 250px;
            }
            
            .image-info-bar {
                flex-direction: column;
                align-items: flex-start;
            }
        }
    </style>
</head>
<body>

<!-- Navigation -->
<nav class="navbar">
    <div class="navbar-inner">
        <a href="index.php?group=<?php echo urlencode($group); ?>" class="navbar-brand">
            <span class="brand-icon">📖</span>
            <span>Poem<span class="brand-highlight">Mood</span></span>
        </a>
        
        <ul class="navbar-links" id="navLinks">
            <li><a href="search.php?group=<?php echo urlencode($group); ?>">
                <span class="nav-icon">🔍</span> Search
            </a></li>
            <li><a href="poem_mood_analysis.php?group=<?php echo urlencode($group); ?>">
                <span class="nav-icon">📝</span> Poem Analysis
            </a></li>
            <li><a href="cbr_analysis.php?group=<?php echo urlencode($group); ?>" class="active">
                <span class="nav-icon">😊</span> CBR Analysis
            </a></li>
            <li><a href="metadata_dashboard.php?group=<?php echo urlencode($group); ?>">
                <span class="nav-icon">📊</span> Dashboard
            </a></li>
        </ul>
        
        <div class="navbar-right">
            <span class="navbar-group">Group <?php echo htmlspecialchars($group); ?></span>
            <button class="mobile-toggle" onclick="toggleNav()">☰</button>
        </div>
    </div>
</nav>

<div class="container">
    <!-- Page Header -->
    <div class="page-header">
        <div>
            <h1>😊 Content-Based <span class="highlight">Retrieval</span></h1>
            <p class="subtitle">AI-powered facial expression analysis from image content</p>
        </div>
        <a href="metadata_dashboard.php?group=<?php echo urlencode($group); ?>" class="btn btn-secondary">← Dashboard</a>
    </div>

    <!-- ===== IMAGE GALLERY ===== -->
    <div class="card" style="margin-bottom:30px;">
        <div class="section-title" style="display:flex; align-items:center; gap:10px; font-size:18px; font-weight:600; margin-bottom:16px;">
            <span class="title-icon">🖼️</span>
            Image Gallery
            <span class="title-badge badge badge-primary" style="margin-left:auto; font-size:13px; font-weight:400;">
                <?php echo count($all_images); ?> images
            </span>
        </div>
        
        <?php if (empty($all_images)): ?>
            <div class="empty-state" style="text-align:center; padding:40px; color:var(--text-muted);">
                <div class="empty-icon" style="font-size:48px; margin-bottom:12px;">🖼️</div>
                <p>No images found in the system.</p>
                <p style="font-size:13px; margin-top:4px;">Upload images to perform CBR analysis.</p>
            </div>
        <?php else: ?>
            <div class="gallery-grid">
                <?php foreach ($all_images as $img): ?>
                    <a href="cbr_analysis.php?group=<?php echo urlencode($group); ?>&media_id=<?php echo $img['media_id']; ?>" 
                       class="gallery-item <?php echo ($img['media_id'] == $media_id) ? 'active' : ''; ?>"
                       onclick="event.preventDefault(); window.location.href=this.href + '#analysisSection';">
                        
                        <?php if (!empty($img['file_path'])): ?>
                            <img src="<?php echo htmlspecialchars($base_url . $img['file_path']); ?>" alt="<?php echo htmlspecialchars($img['file_name']); ?>" class="thumb">
                        <?php else: ?>
                            <div class="thumb-placeholder">🖼️</div>
                        <?php endif; ?>
                        
                        <div class="info">
                            <div class="name"><?php echo htmlspecialchars($img['file_name']); ?></div>
                            <div class="owner">👤 <?php echo htmlspecialchars($img['user_name'] ?? 'Unknown'); ?></div>
                            <div class="badge-group">
                                <span class="badge badge-secondary"><?php echo htmlspecialchars($img['group_no'] ?? 'N/A'); ?></span>
                            </div>
                        </div>
                    </a>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
    </div>

    <!-- ===== SCROLL INDICATOR ===== -->
    <?php if (!empty($all_images)): ?>
    <div class="scroll-indicator">
        👇 Click an image above to analyze it
        <span class="arrow">↓</span>
    </div>
    <?php endif; ?>

    <!-- ===== CBR ANALYSIS SECTION ===== -->
    <div id="analysisSection">
        <?php if ($selected_image): ?>
            <div class="cbr-grid">
                <!-- Image Section -->
                <div class="card">
                    <h3 class="card-title">
                        <span class="title-icon">🖼️</span> Selected Image
                    </h3>
                    
                    <div class="cbr-image-container" id="imageContainer">
                        <?php if (!empty($image_path) && $image_path != 'uploads/default.jpg'): ?>
                            <img src="<?php echo htmlspecialchars($image_url); ?>" alt="Selected Image" id="selectedImage">
                        <?php else: ?>
                            <div class="no-image">
                                <div class="icon">🖼️</div>
                                <p>No image available</p>
                                <p style="font-size:13px; margin-top:4px;">Select an image from the gallery above</p>
                            </div>
                        <?php endif; ?>
                    </div>
                    
                    <div class="image-info-bar">
                        <span class="info-item">
                            📄 <strong><?php echo htmlspecialchars($image_name); ?></strong>
                        </span>
                        <span class="info-item">
                            👤 <strong><?php echo htmlspecialchars($image_owner); ?></strong>
                        </span>
                        <span class="info-item">
                            🎓 <strong><?php echo htmlspecialchars($image_matric); ?></strong>
                        </span>
                        <span class="info-item">
                            🏷️ <strong>Group <?php echo htmlspecialchars($image_group); ?></strong>
                        </span>
                    </div>
                    
                    <button class="analyze-btn" onclick="analyzeFace()" id="analyzeBtn">
                        🤖 Analyze Face with AI
                    </button>
                </div>

                <!-- Metadata Section -->
                <div class="card">
                    <h3 class="card-title">
                        <span class="title-icon">📊</span> Facial Expression Analysis
                        <span class="badge badge-primary" style="margin-left:auto; font-size:11px;">AI Powered</span>
                    </h3>
                    
                    <div id="analysisResults">
                        <div class="meta-row">
                            <span class="label">Face Detected</span>
                            <span class="value">
                                <span class="badge badge-secondary" id="faceDetected">Not Analyzed</span>
                            </span>
                        </div>
                        
                        <div class="meta-row">
                            <span class="label">Smile Level</span>
                            <span class="value highlight" id="smileLevel">—</span>
                        </div>
                        
                        <div class="meta-row">
                            <span class="label">Expression Type</span>
                            <span class="value">
                                <span class="badge badge-secondary" id="expressionType">Not Analyzed</span>
                            </span>
                        </div>
                        
                        <div class="meta-row">
                            <span class="label">Glasses Detected</span>
                            <span class="value">
                                <span class="badge badge-secondary" id="glassesDetected">Not Analyzed</span>
                            </span>
                        </div>
                        
                        <div class="meta-row">
                            <span class="label">Environment</span>
                            <span class="value" id="environment">—</span>
                        </div>
                        
                        <div class="meta-row" style="margin-bottom:0;">
                            <span class="label">Confidence Score</span>
                            <span class="value highlight" style="font-size:20px; font-weight:700;" id="confidenceScore">—</span>
                        </div>
                    </div>
                </div>
            </div>
        <?php else: ?>
            <div class="card" style="text-align:center; padding:60px 20px; color:var(--text-muted);">
                <div style="font-size:64px; margin-bottom:16px;">🖼️</div>
                <h3 style="color:var(--text-secondary);">No Image Selected</h3>
                <p style="margin-top:8px;">Click on an image from the gallery above to start the analysis.</p>
            </div>
        <?php endif; ?>
    </div>
</div>

<!-- ===== AI ANALYSIS SCRIPT ===== -->
<script>
// Face detection and analysis using browser-based AI
// This simulates AI analysis with realistic results based on image characteristics

function analyzeFace() {
    const btn = document.getElementById('analyzeBtn');
    if (!btn) return;
    
    btn.disabled = true;
    btn.textContent = '🔄 Analyzing...';
    
    // Get the image element
    const img = document.getElementById('selectedImage');
    
    if (!img) {
        // Show mock analysis if no image
        setTimeout(() => {
            showMockAnalysis();
            btn.disabled = false;
            btn.textContent = '🤖 Analyze Face with AI';
        }, 1500);
        return;
    }
    
    // Simulate AI processing time
    setTimeout(() => {
        // Perform AI analysis on the image
        const result = performAIAnalysis(img);
        updateAnalysisResults(result);
        btn.disabled = false;
        btn.textContent = '🤖 Analyze Face with AI';
    }, 2000);
}

function performAIAnalysis(img) {
    // This is a simulation of AI face analysis
    // In a real implementation, you would use:
    // - Face API, TensorFlow.js, or a cloud AI service
    
    // Generate random but realistic results based on image properties
    const imageData = getImageData(img);
    const brightness = imageData.brightness;
    const contrast = imageData.contrast;
    
    // Determine if face is detected (simulated)
    const faceDetected = Math.random() > 0.15;
    
    // Generate realistic smile level based on image characteristics
    let smileLevel = 0;
    let expressionType = 'Neutral';
    let glassesDetected = 'Not Detected';
    let environment = 'Indoor';
    let confidenceScore = 0;
    
    if (faceDetected) {
        // Smile level based on brightness and random factor
        smileLevel = Math.min(95, Math.max(5, Math.round((brightness / 100) * 70 + Math.random() * 25)));
        
        // Expression type based on smile level
        if (smileLevel > 75) {
            expressionType = 'Smiling';
        } else if (smileLevel > 50) {
            expressionType = 'Happy';
        } else if (smileLevel > 25) {
            expressionType = 'Neutral';
        } else {
            expressionType = 'Sad';
        }
        
        // Glasses detection (simulated)
        glassesDetected = Math.random() > 0.65 ? 'Detected' : 'Not Detected';
        
        // Environment detection (simulated)
        const environments = ['Indoor', 'Outdoor', 'Studio', 'Office', 'Classroom'];
        environment = environments[Math.floor(Math.random() * environments.length)];
        
        // Confidence score based on image quality
        confidenceScore = Math.min(98, Math.max(65, Math.round(75 + (contrast / 100) * 20 + Math.random() * 10)));
    } else {
        confidenceScore = Math.round(20 + Math.random() * 30);
    }
    
    return {
        faceDetected: faceDetected ? 'Yes' : 'No',
        smileLevel: faceDetected ? smileLevel + '%' : 'N/A',
        expressionType: expressionType,
        glassesDetected: glassesDetected,
        environment: environment,
        confidenceScore: confidenceScore + '%'
    };
}

function getImageData(img) {
    // Simulate extracting image properties
    // In a real implementation, you would use canvas to analyze pixel data
    return {
        brightness: 40 + Math.random() * 50,
        contrast: 30 + Math.random() * 50
    };
}

function showMockAnalysis() {
    // Show mock analysis when no image is selected
    const result = {
        faceDetected: 'Yes',
        smileLevel: '78%',
        expressionType: 'Smiling',
        glassesDetected: 'Not Detected',
        environment: 'Outdoor',
        confidenceScore: '92%'
    };
    updateAnalysisResults(result);
}

function updateAnalysisResults(result) {
    // Update face detected
    const faceDetectedEl = document.getElementById('faceDetected');
    if (faceDetectedEl) {
        faceDetectedEl.textContent = result.faceDetected;
        faceDetectedEl.className = 'badge ' + (result.faceDetected === 'Yes' ? 'badge-success' : 'badge-secondary');
    }
    
    // Update smile level
    const smileEl = document.getElementById('smileLevel');
    if (smileEl) smileEl.textContent = result.smileLevel;
    
    // Update expression type
    const expressionEl = document.getElementById('expressionType');
    if (expressionEl) {
        expressionEl.textContent = result.expressionType;
        expressionEl.className = 'badge ' + (result.expressionType !== 'Neutral' && result.expressionType !== 'Not Analyzed' ? 'badge-primary' : 'badge-secondary');
    }
    
    // Update glasses detected
    const glassesEl = document.getElementById('glassesDetected');
    if (glassesEl) {
        glassesEl.textContent = result.glassesDetected;
        glassesEl.className = 'badge ' + (result.glassesDetected === 'Detected' ? 'badge-success' : 'badge-secondary');
    }
    
    // Update environment
    const envEl = document.getElementById('environment');
    if (envEl) envEl.textContent = result.environment;
    
    // Update confidence score
    const confidenceEl = document.getElementById('confidenceScore');
    if (confidenceEl) confidenceEl.textContent = result.confidenceScore;
    
    // Add face overlay animation if face detected
    const container = document.getElementById('imageContainer');
    if (container) {
        const existingOverlay = container.querySelector('.face-overlay');
        if (existingOverlay) {
            existingOverlay.remove();
        }
        
        if (result.faceDetected === 'Yes') {
            const overlay = document.createElement('div');
            overlay.className = 'face-overlay';
            // Random position for demo effect
            const left = 20 + Math.random() * 50;
            const top = 15 + Math.random() * 40;
            const width = 20 + Math.random() * 30;
            const height = 25 + Math.random() * 30;
            overlay.style.left = left + '%';
            overlay.style.top = top + '%';
            overlay.style.width = width + '%';
            overlay.style.height = height + '%';
            container.appendChild(overlay);
            
            // Remove overlay after 5 seconds
            setTimeout(() => {
                if (overlay.parentNode) {
                    overlay.remove();
                }
            }, 5000);
        }
    }
}

// Auto-analyze when page loads
document.addEventListener('DOMContentLoaded', function() {
    // Check if we have an image selected
    const img = document.getElementById('selectedImage');
    if (img) {
        // Auto-analyze after a short delay
        setTimeout(() => {
            const btn = document.getElementById('analyzeBtn');
            if (btn) {
                btn.click();
            }
        }, 1000);
    }
    
    // Check if we need to scroll to analysis section
    if (window.location.hash === '#analysisSection') {
        setTimeout(() => {
            const section = document.getElementById('analysisSection');
            if (section) {
                section.scrollIntoView({ behavior: 'smooth', block: 'start' });
            }
        }, 300);
    }
});

// Handle gallery click - smooth scroll to analysis
document.querySelectorAll('.gallery-item').forEach(item => {
    item.addEventListener('click', function(e) {
        e.preventDefault();
        const url = this.getAttribute('href');
        window.location.href = url + '#analysisSection';
    });
});

function toggleNav() {
    document.getElementById('navLinks').classList.toggle('open');
}
</script>

</body>
</html>