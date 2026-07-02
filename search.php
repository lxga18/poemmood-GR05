<?php
error_reporting(E_ALL);
ini_set('display_errors', 1);

session_start();

$group = isset($_GET['group']) ? $_GET['group'] : 'GR05';

$db = require __DIR__ . '/config.php';
$conn = new mysqli($db['host'], $db['user'], $db['pass'], $db['dbname']);

if ($conn->connect_error) {
    die("Connection failed: " . $conn->connect_error);
}

// Set connection timeout
$conn->query("SET SESSION wait_timeout = 28800");
$conn->query("SET SESSION interactive_timeout = 28800");

$base_url = "https://bitp3353.utem.edu.my/2026/all/";
$results = [];
$search_performed = false;
$search_type_display = '';
$result_count = 0;
$search_time = 0;

if (isset($_GET['search']) && $_GET['search'] === '1') {
    $search_performed = true;
    $start_time = microtime(true);
    
    $keyword = trim($_GET['keyword'] ?? '');
    $search_type = $_GET['search_type'] ?? '';
    $media_type = $_GET['media_type'] ?? '';
    $file_format = $_GET['file_format'] ?? '';
    $mood_category = $_GET['mood_category'] ?? '';
    $expression_type = $_GET['expression_type'] ?? '';
    $min_confidence = intval($_GET['min_confidence'] ?? 0);
    $date_range = $_GET['date_range'] ?? '';
    $sort_by = $_GET['sort_by'] ?? 'relevance';
    
    $search_type_display = $search_type ?: 'All';
    
    // ===== BUILD THE SEARCH QUERY =====
    // Using COALESCE to handle missing columns safely
    $sql = "SELECT 
                m.media_id, 
                m.file_name, 
                m.media_type, 
                m.file_format, 
                m.file_size, 
                m.upload_date,
                m.file_path,
                u.user_id,
                u.user_name, 
                u.matric_no, 
                u.group_no,
                p.poem_id,
                p.poem_title,
                p.poem_text,
                t.mood_category,
                t.keywords,
                t.confidence_score as mood_confidence,
                f.expression_id,
                f.smile_level,
                f.expression_type,
                f.glasses_detected,
                f.environment
            FROM media_file m
            LEFT JOIN user_profile u ON m.user_id = u.user_id
            LEFT JOIN poem_document p ON p.media_id = m.media_id
            LEFT JOIN text_mood_analysis t ON t.poem_id = p.poem_id
            LEFT JOIN facial_expression_analysis f ON f.media_id = m.media_id
            WHERE 1=1";
    
    $params = [];
    $types = "";
    
    // ===== KEYWORD SEARCH =====
    if (!empty($keyword)) {
        $sql .= " AND (m.file_name LIKE ? 
                       OR u.user_name LIKE ? 
                       OR p.poem_title LIKE ? 
                       OR p.poem_text LIKE ? 
                       OR t.keywords LIKE ?
                       OR t.mood_category LIKE ?)";
        $params[] = "%$keyword%";
        $params[] = "%$keyword%";
        $params[] = "%$keyword%";
        $params[] = "%$keyword%";
        $params[] = "%$keyword%";
        $params[] = "%$keyword%";
        $types .= "ssssss";
    }
    
    // ===== MEDIA TYPE FILTER =====
    if (!empty($media_type)) {
        $sql .= " AND m.media_type = ?";
        $params[] = $media_type;
        $types .= "s";
    }
    
    // ===== FILE FORMAT FILTER =====
    if (!empty($file_format)) {
        $sql .= " AND m.file_format = ?";
        $params[] = $file_format;
        $types .= "s";
    }
    
    // ===== SEARCH TYPE SPECIFIC FILTERS =====
    if ($search_type === 'ABR') {
        // Attribute-Based Retrieval - use media attributes
        // Already handled by media_type and file_format filters
    } elseif ($search_type === 'TBR') {
        // Text-Based Retrieval - only return items with poem/mood data
        $sql .= " AND p.poem_id IS NOT NULL";
        
        if (!empty($mood_category)) {
            $sql .= " AND t.mood_category = ?";
            $params[] = $mood_category;
            $types .= "s";
        }
    } elseif ($search_type === 'CBR') {
        // Content-Based Retrieval - only return images with facial analysis
        $sql .= " AND f.expression_id IS NOT NULL AND m.media_type = 'image'";
        
        if (!empty($expression_type)) {
            $sql .= " AND f.expression_type = ?";
            $params[] = $expression_type;
            $types .= "s";
        }
    }
    
    // ===== DATE RANGE FILTER =====
    if (!empty($date_range)) {
        $date_conditions = [
            'today' => "DATE(m.upload_date) = CURDATE()",
            'week' => "m.upload_date >= DATE_SUB(NOW(), INTERVAL 7 DAY)",
            'month' => "m.upload_date >= DATE_SUB(NOW(), INTERVAL 30 DAY)",
            '3months' => "m.upload_date >= DATE_SUB(NOW(), INTERVAL 3 MONTH)"
        ];
        if (isset($date_conditions[$date_range])) {
            $sql .= " AND " . $date_conditions[$date_range];
        }
    }
    
    // ===== SORT BY =====
    switch ($sort_by) {
        case 'date_newest':
            $sql .= " ORDER BY m.upload_date DESC";
            break;
        case 'date_oldest':
            $sql .= " ORDER BY m.upload_date ASC";
            break;
        case 'confidence':
            // Use COALESCE to handle missing confidence columns
            $sql .= " ORDER BY COALESCE(t.confidence_score, 0) DESC";
            break;
        default:
            $sql .= " ORDER BY m.upload_date DESC";
            break;
    }
    
    // ===== EXECUTE QUERY =====
    if (!empty($params)) {
        $stmt = $conn->prepare($sql);
        if ($stmt) {
            $stmt->bind_param($types, ...$params);
            $stmt->execute();
            $results = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
            $stmt->close();
        }
    } else {
        // If no params, try a simpler query
        $simple_sql = "SELECT 
                            m.*, 
                            u.user_name, 
                            u.matric_no, 
                            u.group_no
                        FROM media_file m
                        LEFT JOIN user_profile u ON m.user_id = u.user_id
                        ORDER BY m.upload_date DESC
                        LIMIT 10";
        $result = $conn->query($simple_sql);
        if ($result) {
            $results = $result->fetch_all(MYSQLI_ASSOC);
        }
    }
    
    // ===== If no results from database, try fallback =====
    if (empty($results) && !empty($keyword)) {
        $fallback_sql = "SELECT 
                            m.*, 
                            u.user_name, 
                            u.matric_no, 
                            u.group_no
                        FROM media_file m
                        LEFT JOIN user_profile u ON m.user_id = u.user_id
                        WHERE m.file_name LIKE ? OR u.user_name LIKE ?
                        ORDER BY m.upload_date DESC
                        LIMIT 10";
        $stmt = $conn->prepare($fallback_sql);
        if ($stmt) {
            $keyword_param = "%$keyword%";
            $stmt->bind_param("ss", $keyword_param, $keyword_param);
            $stmt->execute();
            $fallback_results = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
            $stmt->close();
            
            if (!empty($fallback_results)) {
                $results = $fallback_results;
            }
        }
    }
    
    $result_count = count($results);
    $search_time = round((microtime(true) - $start_time) * 1000, 2);
}

$conn->close();

// ===== GET FILTER OPTIONS =====
$media_types = ['', 'image', 'audio', 'video', 'document'];
$file_formats = ['', 'jpg', 'jpeg', 'png', 'gif', 'mp3', 'wav', 'mp4', 'avi', 'pdf', 'doc', 'docx'];
$mood_categories = ['', 'Happy', 'Sad', 'Emotional', 'Calm', 'Peaceful', 'Angry', 'Neutral', 'Mixed', 'Hopeful', 'Melancholy'];
$expression_types = ['', 'Smiling', 'Neutral', 'Sad', 'Angry', 'Surprised', 'Happy', 'Fearful'];
$date_ranges = [
    '' => 'All Time',
    'today' => 'Today',
    'week' => 'Last 7 Days',
    'month' => 'Last 30 Days',
    '3months' => 'Last 3 Months'
];
$sort_options = [
    'date_newest' => 'Date (Newest)',
    'date_oldest' => 'Date (Oldest)',
    'confidence' => 'Confidence'
];

function getMediaIcon($type) {
    $icons = [
        'image' => '🖼️',
        'document' => '📄',
        'audio' => '🎵',
        'video' => '🎬'
    ];
    return $icons[$type] ?? '📁';
}

function getConfidenceClass($score) {
    $score = intval($score);
    if ($score >= 70) return 'high';
    if ($score >= 50) return 'medium';
    return 'low';
}

function getMediaTypeBadge($type) {
    $colors = [
        'image' => '#00cfff',
        'document' => '#ffaa00',
        'audio' => '#00ffaa',
        'video' => '#ff6b6b'
    ];
    $color = $colors[$type] ?? '#888';
    return "<span class='badge' style='border-color:{$color}; color:{$color}; background:rgba(255,255,255,0.05);'>" . ucfirst($type) . "</span>";
}
?>

<!DOCTYPE html>
<html>
<head>
    <title>Search Retrieval | PoemMood</title>
    <link rel="stylesheet" href="style.css">
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css" rel="stylesheet">
    <style>
        /* ===== SEARCH CONTAINER ===== */
        .search-container {
            max-width: 1400px;
            margin: 0 auto;
            padding: 30px 24px;
        }
        
        .search-header {
            text-align: center;
            margin-bottom: 40px;
        }
        
        .search-header h1 {
            font-size: 2.5rem;
            font-weight: 700;
            margin-bottom: 8px;
        }
        
        .search-header h1 .highlight {
            color: var(--primary);
        }
        
        .search-header .subtitle {
            color: var(--text-secondary);
            font-size: 1rem;
        }
        
        /* ===== SEARCH FORM ===== */
        .search-form {
            background: var(--bg-card);
            border: 1px solid var(--border-color);
            border-radius: var(--radius);
            padding: 24px;
            margin-bottom: 30px;
        }
        
        .form-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(200px, 1fr));
            gap: 16px;
            margin-bottom: 16px;
        }
        
        .form-group label {
            display: block;
            font-size: 12px;
            font-weight: 600;
            color: var(--text-secondary);
            text-transform: uppercase;
            letter-spacing: 0.5px;
            margin-bottom: 6px;
        }
        
        .form-group input,
        .form-group select {
            width: 100%;
            padding: 10px 14px;
            background: var(--bg-dark);
            border: 1px solid var(--border-color);
            border-radius: 10px;
            color: var(--text-primary);
            font-size: 14px;
            transition: var(--transition);
        }
        
        .form-group input:focus,
        .form-group select:focus {
            outline: none;
            border-color: var(--primary);
        }
        
        .form-group input::placeholder {
            color: var(--text-muted);
        }
        
        /* ===== ADVANCED FILTERS ===== */
        .advanced-toggle {
            text-align: center;
            margin: 12px 0;
        }
        
        .toggle-link {
            color: var(--text-secondary);
            text-decoration: none;
            font-size: 14px;
            cursor: pointer;
            transition: var(--transition);
        }
        
        .toggle-link:hover {
            color: var(--primary);
        }
        
        .advanced-filters {
            display: none;
            margin-top: 16px;
            padding: 20px;
            background: var(--bg-dark);
            border-radius: var(--radius);
            border: 1px solid var(--border-color);
        }
        
        .advanced-filters.show {
            display: block;
        }
        
        .filter-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(180px, 1fr));
            gap: 16px;
        }
        
        .filter-item label {
            display: block;
            font-size: 12px;
            color: var(--text-secondary);
            margin-bottom: 4px;
        }
        
        .filter-item input[type="range"] {
            width: 100%;
            height: 4px;
            background: var(--border-color);
            border-radius: 2px;
            -webkit-appearance: none;
        }
        
        .filter-item input[type="range"]::-webkit-slider-thumb {
            -webkit-appearance: none;
            width: 16px;
            height: 16px;
            border-radius: 50%;
            background: var(--primary);
            cursor: pointer;
        }
        
        .filter-item select {
            width: 100%;
            padding: 8px 12px;
            background: var(--bg-dark);
            border: 1px solid var(--border-color);
            border-radius: 8px;
            color: var(--text-primary);
        }
        
        /* ===== SEARCH BUTTON ===== */
        .search-btn {
            width: 100%;
            padding: 14px;
            background: linear-gradient(135deg, var(--primary) 0%, #00ffaa 100%);
            border: none;
            border-radius: 12px;
            color: #000;
            font-weight: 600;
            font-size: 16px;
            cursor: pointer;
            transition: var(--transition);
        }
        
        .search-btn:hover {
            transform: translateY(-2px);
            box-shadow: 0 8px 25px rgba(0, 207, 255, 0.3);
        }
        
        /* ===== RESULTS ===== */
        .results-stats {
            display: flex;
            justify-content: space-between;
            align-items: center;
            flex-wrap: wrap;
            gap: 12px;
            padding: 12px 0;
            margin-bottom: 20px;
            border-bottom: 1px solid var(--border-color);
        }
        
        .stats-left {
            display: flex;
            gap: 20px;
            flex-wrap: wrap;
        }
        
        .stat {
            display: flex;
            align-items: center;
            gap: 6px;
            font-size: 14px;
            color: var(--text-secondary);
        }
        
        .stat i {
            color: var(--primary);
        }
        
        .stat strong {
            color: var(--text-primary);
        }
        
        .search-badge {
            padding: 4px 14px;
            background: var(--primary-glow);
            border-radius: 20px;
            font-size: 13px;
            color: var(--primary);
            border: 1px solid var(--primary);
        }
        
        /* ===== RESULT CARD ===== */
        .result-card {
            background: var(--bg-card);
            border: 1px solid var(--border-color);
            border-radius: var(--radius);
            padding: 20px 24px;
            margin-bottom: 12px;
            transition: var(--transition);
        }
        
        .result-card:hover {
            border-color: var(--primary);
        }
        
        .card-header {
            display: flex;
            align-items: center;
            gap: 12px;
            margin-bottom: 16px;
            flex-wrap: wrap;
        }
        
        .media-badge {
            display: inline-flex;
            align-items: center;
            gap: 6px;
            padding: 4px 12px;
            background: var(--bg-dark);
            border-radius: 20px;
            font-size: 13px;
            color: var(--text-secondary);
            border: 1px solid var(--border-color);
        }
        
        .result-title {
            flex: 1;
            font-size: 16px;
            font-weight: 600;
            color: var(--text-primary);
        }
        
        .confidence {
            padding: 4px 12px;
            border-radius: 20px;
            font-size: 13px;
            font-weight: 500;
        }
        
        .confidence.high { background: rgba(0, 255, 170, 0.15); color: #00ffaa; }
        .confidence.medium { background: rgba(255, 170, 0, 0.15); color: #ffaa00; }
        .confidence.low { background: rgba(255, 68, 68, 0.15); color: #ff4444; }
        
        /* ===== METADATA GRID ===== */
        .metadata-grid {
            display: grid;
            grid-template-columns: repeat(auto-fill, minmax(180px, 1fr));
            gap: 8px 16px;
            margin-bottom: 16px;
        }
        
        .metadata-item {
            display: flex;
            align-items: center;
            gap: 6px;
            font-size: 13px;
            color: var(--text-secondary);
        }
        
        .metadata-item i {
            width: 18px;
            color: var(--text-muted);
            font-size: 13px;
        }
        
        .metadata-item strong {
            color: var(--text-primary);
            font-weight: 500;
        }
        
        .card-actions {
            display: flex;
            gap: 10px;
            justify-content: flex-end;
        }
        
        .action-btn {
            padding: 6px 16px;
            background: transparent;
            border: 1px solid var(--border-color);
            border-radius: 8px;
            color: var(--text-secondary);
            text-decoration: none;
            font-size: 13px;
            transition: var(--transition);
        }
        
        .action-btn:hover {
            border-color: var(--primary);
            color: var(--primary);
        }
        
        .action-btn.primary {
            background: var(--primary);
            border-color: var(--primary);
            color: #000;
        }
        
        .action-btn.primary:hover {
            background: var(--primary-dark);
            border-color: var(--primary-dark);
        }
        
        /* ===== EMPTY STATE ===== */
        .empty-state {
            text-align: center;
            padding: 60px 20px;
            color: var(--text-muted);
        }
        
        .empty-state i {
            font-size: 48px;
            color: var(--border-color);
            margin-bottom: 16px;
        }
        
        .empty-state strong {
            color: var(--text-secondary);
        }
        
        /* ===== LOADING ===== */
        .loading {
            display: none;
            text-align: center;
            padding: 40px;
        }
        
        .loading.active {
            display: block;
        }
        
        .spinner {
            width: 40px;
            height: 40px;
            border: 3px solid var(--border-color);
            border-top-color: var(--primary);
            border-radius: 50%;
            animation: spin 0.8s linear infinite;
            margin: 0 auto;
        }
        
        @keyframes spin {
            to { transform: rotate(360deg); }
        }
        
        /* ===== SEARCH TYPE LABEL ===== */
        .search-type-label {
            display: inline-block;
            padding: 2px 10px;
            border-radius: 10px;
            font-size: 11px;
            font-weight: 600;
        }
        
        .search-type-label.abr { background: rgba(0, 207, 255, 0.15); color: #00cfff; }
        .search-type-label.tbr { background: rgba(168, 85, 247, 0.15); color: #a855f7; }
        .search-type-label.cbr { background: rgba(0, 255, 170, 0.15); color: #00ffaa; }
        
        /* ===== RESPONSIVE ===== */
        @media (max-width: 768px) {
            .search-container { padding: 16px; }
            .search-header h1 { font-size: 28px; }
            .form-grid { grid-template-columns: 1fr; }
            .filter-grid { grid-template-columns: 1fr; }
            .metadata-grid { grid-template-columns: 1fr; }
            .result-card { padding: 16px; }
            .card-header { flex-direction: column; align-items: flex-start; }
            .stats-left { gap: 12px; }
            .results-stats { flex-direction: column; align-items: flex-start; }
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
            <li><a href="search.php?group=<?php echo urlencode($group); ?>" class="active">
                <span class="nav-icon">🔍</span> Search
            </a></li>
            <li><a href="poem_mood_analysis.php?group=<?php echo urlencode($group); ?>">
                <span class="nav-icon">📝</span> Poem Analysis
            </a></li>
            <li><a href="cbr_analysis.php?group=<?php echo urlencode($group); ?>">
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

<div class="search-container">
    
    <!-- ===== HEADER ===== -->
    <div class="search-header">
        <h1>🔍 Search <span class="highlight">Retrieval</span></h1>
        <p class="subtitle">Search multimedia using ABR, TBR and CBR techniques</p>
    </div>

    <!-- ===== SEARCH FORM ===== -->
    <form method="GET" class="search-form" id="searchForm">
        <input type="hidden" name="search" value="1">
        <input type="hidden" name="group" value="<?php echo htmlspecialchars($group); ?>">
        
        <div class="form-grid">
            <div class="form-group">
                <label>🔑 Search Keyword</label>
                <input type="text" name="keyword" placeholder="Enter keyword, mood, expression..." 
                       value="<?php echo htmlspecialchars($_GET['keyword'] ?? ''); ?>">
            </div>
            
            <div class="form-group">
                <label>📋 Search Type</label>
                <select name="search_type">
                    <option value="">All Types</option>
                    <option value="ABR" <?php echo (($_GET['search_type'] ?? '') == 'ABR') ? 'selected' : ''; ?>>ABR - Attribute Based</option>
                    <option value="TBR" <?php echo (($_GET['search_type'] ?? '') == 'TBR') ? 'selected' : ''; ?>>TBR - Text Based</option>
                    <option value="CBR" <?php echo (($_GET['search_type'] ?? '') == 'CBR') ? 'selected' : ''; ?>>CBR - Content Based</option>
                </select>
            </div>
            
            <div class="form-group">
                <label>📁 Media Type</label>
                <select name="media_type">
                    <option value="">All Media</option>
                    <?php foreach ($media_types as $type): ?>
                        <?php if (empty($type)) continue; ?>
                        <option value="<?php echo $type; ?>" 
                            <?php echo (($_GET['media_type'] ?? '') == $type) ? 'selected' : ''; ?>>
                            <?php echo ucfirst($type); ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>
            
            <div class="form-group">
                <label>📄 File Format</label>
                <select name="file_format">
                    <option value="">All Formats</option>
                    <?php foreach ($file_formats as $format): ?>
                        <?php if (empty($format)) continue; ?>
                        <option value="<?php echo $format; ?>" 
                            <?php echo (($_GET['file_format'] ?? '') == $format) ? 'selected' : ''; ?>>
                            <?php echo strtoupper($format); ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>
        </div>
        
        <!-- ===== ADVANCED TOGGLE ===== -->
        <div class="advanced-toggle">
            <span class="toggle-link" onclick="toggleAdvanced()">
                <i class="fas fa-sliders-h"></i> Advanced Filters
            </span>
        </div>
        
        <!-- ===== ADVANCED FILTERS ===== -->
        <div class="advanced-filters" id="advancedFilters">
            <div class="filter-grid">
                <div class="filter-item">
                    <label>🎯 Mood Category (TBR)</label>
                    <select name="mood_category">
                        <option value="">Any Mood</option>
                        <?php foreach ($mood_categories as $mood): ?>
                            <?php if (empty($mood)) continue; ?>
                            <option value="<?php echo $mood; ?>" 
                                <?php echo (($_GET['mood_category'] ?? '') == $mood) ? 'selected' : ''; ?>>
                                <?php echo $mood; ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                
                <div class="filter-item">
                    <label>😊 Expression (CBR)</label>
                    <select name="expression_type">
                        <option value="">Any Expression</option>
                        <?php foreach ($expression_types as $expr): ?>
                            <?php if (empty($expr)) continue; ?>
                            <option value="<?php echo $expr; ?>" 
                                <?php echo (($_GET['expression_type'] ?? '') == $expr) ? 'selected' : ''; ?>>
                                <?php echo $expr; ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                
                <div class="filter-item">
                    <label>📊 Min Confidence</label>
                    <input type="range" name="min_confidence" min="0" max="100" value="<?php echo $_GET['min_confidence'] ?? 0; ?>" 
                           oninput="document.getElementById('confValue').textContent = this.value + '%'">
                    <span id="confValue" style="color:var(--primary);"><?php echo $_GET['min_confidence'] ?? 0; ?>%</span>
                </div>
                
                <div class="filter-item">
                    <label>📅 Date Range</label>
                    <select name="date_range">
                        <?php foreach ($date_ranges as $value => $label): ?>
                            <option value="<?php echo $value; ?>" 
                                <?php echo (($_GET['date_range'] ?? '') == $value) ? 'selected' : ''; ?>>
                                <?php echo $label; ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                
                <div class="filter-item">
                    <label>🔃 Sort By</label>
                    <select name="sort_by">
                        <?php foreach ($sort_options as $value => $label): ?>
                            <option value="<?php echo $value; ?>" 
                                <?php echo (($_GET['sort_by'] ?? '') == $value) ? 'selected' : ''; ?>>
                                <?php echo $label; ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
            </div>
        </div>
        
        <button type="submit" class="search-btn">
            <i class="fas fa-search"></i> Search
        </button>
    </form>

    <!-- ===== LOADING ===== -->
    <div class="loading" id="loading">
        <div class="spinner"></div>
        <p style="margin-top: 16px; color: var(--text-muted);">Searching...</p>
    </div>

    <!-- ===== RESULTS ===== -->
    <div id="results">
        <?php if ($search_performed): ?>
            <?php if (!empty($results)): ?>
                <!-- Results Stats -->
                <div class="results-stats">
                    <div class="stats-left">
                        <div class="stat"><i class="fas fa-database"></i> <strong><?php echo $result_count; ?></strong> results</div>
                        <div class="stat"><i class="fas fa-clock"></i> <strong><?php echo $search_time; ?></strong> ms</div>
                        <?php if (!empty($_GET['keyword'])): ?>
                            <div class="stat"><i class="fas fa-tag"></i> <strong><?php echo htmlspecialchars($_GET['keyword']); ?></strong></div>
                        <?php endif; ?>
                    </div>
                    <div class="search-badge">
                        <?php echo htmlspecialchars($search_type_display); ?> Search
                    </div>
                </div>
                
                <!-- Result Cards -->
                <?php foreach ($results as $row): ?>
                    <?php 
                    $confidence_score = $row['mood_confidence'] ?? 0;
                    $confClass = getConfidenceClass($confidence_score);
                    $media_type = $row['media_type'] ?? 'unknown';
                    $search_type_label = '';
                    
                    if (!empty($row['expression_id'])) {
                        $search_type_label = '<span class="search-type-label cbr">CBR</span>';
                    } elseif (!empty($row['poem_id'])) {
                        $search_type_label = '<span class="search-type-label tbr">TBR</span>';
                    } else {
                        $search_type_label = '<span class="search-type-label abr">ABR</span>';
                    }
                    ?>
                    
                    <div class="result-card">
                        <div class="card-header">
                            <span class="media-badge">
                                <?php echo getMediaIcon($media_type); ?>
                                <?php echo ucfirst($media_type); ?>
                            </span>
                            <span class="result-title">
                                <?php echo htmlspecialchars($row['file_name'] ?? 'Unknown File'); ?>
                            </span>
                            <?php echo $search_type_label; ?>
                            <?php if ($confidence_score > 0): ?>
                                <span class="confidence <?php echo $confClass; ?>">
                                    <i class="fas fa-chart-line"></i> <?php echo $confidence_score; ?>%
                                </span>
                            <?php endif; ?>
                        </div>
                        
                        <div class="metadata-grid">
                            <div class="metadata-item">
                                <i class="fas fa-user"></i> 
                                <strong>Owner:</strong> <?php echo htmlspecialchars($row['user_name'] ?? 'Unknown'); ?>
                            </div>
                            <div class="metadata-item">
                                <i class="fas fa-id-card"></i> 
                                <strong>Matric:</strong> <?php echo htmlspecialchars($row['matric_no'] ?? 'N/A'); ?>
                            </div>
                            <div class="metadata-item">
                                <i class="fas fa-users"></i> 
                                <strong>Group:</strong> <?php echo htmlspecialchars($row['group_no'] ?? 'N/A'); ?>
                            </div>
                            <div class="metadata-item">
                                <i class="fas fa-file"></i> 
                                <strong>Format:</strong> <?php echo strtoupper($row['file_format'] ?? 'Unknown'); ?>
                            </div>
                            <?php if (!empty($row['upload_date'])): ?>
                                <div class="metadata-item">
                                    <i class="fas fa-calendar"></i> 
                                    <strong>Date:</strong> <?php echo date('d M Y', strtotime($row['upload_date'])); ?>
                                </div>
                            <?php endif; ?>
                            <?php if (!empty($row['file_size'])): ?>
                                <div class="metadata-item">
                                    <i class="fas fa-weight-hanging"></i> 
                                    <strong>Size:</strong> <?php echo number_format($row['file_size'] / 1024, 1); ?> KB
                                </div>
                            <?php endif; ?>
                            
                            <!-- TBR Specific -->
                            <?php if (!empty($row['poem_title'])): ?>
                                <div class="metadata-item">
                                    <i class="fas fa-book"></i> 
                                    <strong>Poem:</strong> <?php echo htmlspecialchars($row['poem_title']); ?>
                                </div>
                            <?php endif; ?>
                            <?php if (!empty($row['mood_category'])): ?>
                                <div class="metadata-item">
                                    <i class="fas fa-smile"></i> 
                                    <strong>Mood:</strong> <?php echo htmlspecialchars($row['mood_category']); ?>
                                </div>
                            <?php endif; ?>
                            <?php if (!empty($row['keywords'])): ?>
                                <div class="metadata-item">
                                    <i class="fas fa-tags"></i> 
                                    <strong>Keywords:</strong> <?php echo htmlspecialchars($row['keywords']); ?>
                                </div>
                            <?php endif; ?>
                            
                            <!-- CBR Specific -->
                            <?php if (!empty($row['expression_type'])): ?>
                                <div class="metadata-item">
                                    <i class="fas fa-face-smile"></i> 
                                    <strong>Expression:</strong> <?php echo htmlspecialchars($row['expression_type']); ?>
                                </div>
                            <?php endif; ?>
                            <?php if (!empty($row['smile_level'])): ?>
                                <div class="metadata-item">
                                    <i class="fas fa-grin"></i> 
                                    <strong>Smile:</strong> <?php echo htmlspecialchars($row['smile_level']); ?>%
                                </div>
                            <?php endif; ?>
                            <?php if (!empty($row['glasses_detected'])): ?>
                                <div class="metadata-item">
                                    <i class="fas fa-glasses"></i> 
                                    <strong>Glasses:</strong> <?php echo htmlspecialchars($row['glasses_detected']); ?>
                                </div>
                            <?php endif; ?>
                            <?php if (!empty($row['environment'])): ?>
                                <div class="metadata-item">
                                    <i class="fas fa-tree"></i> 
                                    <strong>Environment:</strong> <?php echo htmlspecialchars($row['environment']); ?>
                                </div>
                            <?php endif; ?>
                        </div>
                        
                        <div class="card-actions">
                            <?php if (!empty($row['file_path'])): ?>
                                <a href="<?php echo htmlspecialchars($base_url . ltrim($row['file_path'], '/')); ?>" 
                                   target="_blank" rel="noopener" class="action-btn primary">View Details</a>
                            <?php else: ?>
                                <span class="action-btn" style="opacity:0.5; cursor:not-allowed;" title="File path missing">View Details</span>
                            <?php endif; ?>
                        </div>
                    </div>
                <?php endforeach; ?>
                
            <?php else: ?>
                <!-- Empty State -->
                <div class="empty-state">
                    <i class="fas fa-search"></i>
                    <p>No results found for "<strong><?php echo htmlspecialchars($_GET['keyword'] ?? ''); ?></strong>"</p>
                    <p style="font-size: 0.9rem; margin-top: 8px;">Try different keywords or adjust your filters</p>
                </div>
            <?php endif; ?>
        <?php endif; ?>
    </div>

</div>

<script>
function toggleAdvanced() {
    const filters = document.getElementById('advancedFilters');
    filters.classList.toggle('show');
}

document.getElementById('searchForm').addEventListener('submit', function() {
    document.getElementById('loading').classList.add('active');
    const resultsDiv = document.getElementById('results');
    if (resultsDiv) resultsDiv.style.opacity = '0.5';
});

function toggleNav() {
    document.getElementById('navLinks').classList.toggle('open');
}

// Show advanced filters if any are set
document.addEventListener('DOMContentLoaded', function() {
    const urlParams = new URLSearchParams(window.location.search);
    const hasAdvanced = urlParams.has('mood_category') || 
                        urlParams.has('expression_type') || 
                        urlParams.has('min_confidence') || 
                        urlParams.has('date_range') || 
                        urlParams.has('sort_by');
    if (hasAdvanced) {
        document.getElementById('advancedFilters').classList.add('show');
    }
});
</script>

</body>
</html>