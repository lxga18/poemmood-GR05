<?php
error_reporting(E_ALL);
ini_set('display_errors', 1);

session_start();

$group = isset($_GET['group']) ? $_GET['group'] : 'GR05';
$user_id = isset($_GET['user_id']) ? intval($_GET['user_id']) : 0;

// Database connection with timeout settings
$db = require __DIR__ . '/config.php';
$conn = new mysqli($db['host'], $db['user'], $db['pass'], $db['dbname']);

// Check connection
if ($conn->connect_error) {
    die("Connection failed: " . $conn->connect_error);
}

// Set connection timeout
$conn->query("SET SESSION wait_timeout = 28800");
$conn->query("SET SESSION interactive_timeout = 28800");

$base_url = "https://bitp3353.utem.edu.my/2026/all/";

$user = null;
$media_files = [];
$poem = null;
$face_data = null;

// Get user profile - handle if user_id is 0 or invalid
if ($user_id > 0) {
    $sql = "SELECT user_id, user_name, matric_no, group_no, phone_no, life_motto 
            FROM user_profile 
            WHERE user_id = ?";
    $stmt = $conn->prepare($sql);
    if ($stmt) {
        $stmt->bind_param("i", $user_id);
        $stmt->execute();
        $user = $stmt->get_result()->fetch_assoc();
        $stmt->close();
    }
}

// If no user found or user_id was 0, get first user in group
if (!$user) {
    $sql = "SELECT user_id, user_name, matric_no, group_no, phone_no, life_motto 
            FROM user_profile 
            WHERE group_no = ?
            LIMIT 1";
    $stmt = $conn->prepare($sql);
    if ($stmt) {
        $stmt->bind_param("s", $group);
        $stmt->execute();
        $user = $stmt->get_result()->fetch_assoc();
        if ($user) {
            $user_id = $user['user_id'];
        }
        $stmt->close();
    }
}

// If still no user, use default
if (!$user) {
    $user = [
        'user_id' => 0,
        'user_name' => 'No User Found',
        'matric_no' => 'N/A',
        'group_no' => $group,
        'phone_no' => 'N/A',
        'life_motto' => 'No motto set.'
    ];
    $user_id = 0;
}

// Get media files for this user only if we have a valid user_id
if ($user_id > 0) {
    $media_sql = "SELECT * FROM media_file WHERE user_id = ? ORDER BY upload_date DESC";
    $stmt = $conn->prepare($media_sql);
    if ($stmt) {
        $stmt->bind_param("i", $user_id);
        $stmt->execute();
        $media_files = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
        $stmt->close();
    }
}

// Get poem document if exists
if ($user_id > 0) {
    $poem_sql = "SELECT p.*, m.file_path, m.file_name 
                 FROM poem_document p 
                 JOIN media_file m ON p.media_id = m.media_id 
                 WHERE m.user_id = ?";
    $stmt = $conn->prepare($poem_sql);
    if ($stmt) {
        $stmt->bind_param("i", $user_id);
        $stmt->execute();
        $poem = $stmt->get_result()->fetch_assoc();
        $stmt->close();
    }
}

// Get facial expression analysis
if ($user_id > 0) {
    $face_sql = "SELECT f.*, m.file_path, m.file_name 
                 FROM facial_expression_analysis f 
                 JOIN media_file m ON f.media_id = m.media_id 
                 WHERE m.user_id = ?";
    $stmt = $conn->prepare($face_sql);
    if ($stmt) {
        $stmt->bind_param("i", $user_id);
        $stmt->execute();
        $face_data = $stmt->get_result()->fetch_assoc();
        $stmt->close();
    }
}

$conn->close();

function getMediaIcon($type) {
    $icons = [
        'image' => '🖼️',
        'document' => '📄',
        'audio' => '🎵',
        'video' => '🎬'
    ];
    return $icons[strtolower(trim($type))] ?? '📁';
}

function getMediaColor($type) {
    $colors = [
        'image' => '#00cfff',
        'document' => '#ffaa00',
        'audio' => '#00ffaa',
        'video' => '#ff6b6b'
    ];
    return $colors[strtolower(trim($type))] ?? '#888';
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Profile | PoemMood</title>
    <link rel="stylesheet" href="style.css">
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700&display=swap" rel="stylesheet">
    <style>
        .empty-media {
            grid-column: 1/-1;
            text-align: center;
            padding: 40px;
            color: var(--text-muted);
            background: var(--bg-card);
            border-radius: var(--radius);
            border: 1px dashed var(--border-color);
        }
        .quick-actions-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(200px, 1fr));
            gap: 16px;
        }
        .quick-action-card {
            background: var(--bg-card);
            border: 1px solid var(--border-color);
            border-radius: var(--radius);
            padding: 24px;
            text-align: center;
            text-decoration: none;
            color: var(--text-primary);
            transition: var(--transition);
        }
        .quick-action-card:hover {
            border-color: var(--primary);
            transform: translateY(-4px);
            box-shadow: 0 8px 30px rgba(0, 207, 255, 0.1);
        }
        .quick-action-card .action-icon {
            font-size: 32px;
            margin-bottom: 8px;
        }
        .quick-action-card .action-title {
            font-weight: 600;
            margin-bottom: 4px;
        }
        .quick-action-card .action-sub {
            font-size: 12px;
            color: var(--text-muted);
        }
        .avatar-placeholder {
            width: 120px;
            height: 120px;
            border-radius: 50%;
            background: var(--primary-glow);
            border: 3px solid var(--primary);
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 48px;
            font-weight: 700;
            color: var(--primary);
            margin: 0 auto;
        }
        @media (max-width: 768px) {
            .quick-actions-grid {
                grid-template-columns: 1fr 1fr;
            }
        }
        @media (max-width: 480px) {
            .quick-actions-grid {
                grid-template-columns: 1fr;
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
            <li><a href="index.php?group=<?php echo urlencode($group); ?>">
                <span class="nav-icon">👥</span> Members
            </a></li>
            <li><a href="profile.php?group=<?php echo urlencode($group); ?>" class="active">
                <span class="nav-icon">👤</span> Profile
            </a></li>
            <li><a href="search.php?group=<?php echo urlencode($group); ?>">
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

<div class="container">
    <!-- Page Header -->
    <div class="page-header">
        <div>
            <h1>👤 User <span class="highlight">Profile</span></h1>
            <p class="subtitle">Multimedia files and analysis for <?php echo htmlspecialchars($user['user_name']); ?></p>
        </div>
        <a href="index.php?group=<?php echo urlencode($group); ?>" class="btn btn-secondary">← Back to Members</a>
    </div>

    <!-- User Info Card -->
    <div class="card" style="margin-bottom:30px;">
        <div style="display:grid; grid-template-columns:auto 1fr; gap:30px; align-items:start;">
            <div style="text-align:center;">
                <div class="avatar-placeholder">
                    <?php echo strtoupper(substr($user['user_name'], 0, 1)); ?>
                </div>
                <span class="badge badge-primary" style="margin-top:12px; display:inline-block;">
                    <?php echo htmlspecialchars($user['matric_no']); ?>
                </span>
            </div>
            <div>
                <h2 style="font-size:24px; margin-bottom:4px;"><?php echo htmlspecialchars($user['user_name']); ?></h2>
                <p style="color:var(--text-secondary); margin-bottom:8px;">
                    <span style="color:var(--primary);">Group <?php echo htmlspecialchars($user['group_no']); ?></span>
                    <?php if (!empty($user['phone_no']) && $user['phone_no'] != 'N/A'): ?>
                        • <?php echo htmlspecialchars($user['phone_no']); ?>
                    <?php endif; ?>
                </p>
                <?php if (!empty($user['life_motto']) && $user['life_motto'] != 'No motto set.'): ?>
                    <p style="color:var(--text-muted); font-style:italic; font-size:15px;">
                        "<?php echo htmlspecialchars($user['life_motto']); ?>"
                    </p>
                <?php endif; ?>
            </div>
        </div>
    </div>

    <!-- Media Files -->
    <h3 style="margin-bottom:16px; color:var(--text-secondary);">📁 Media Files</h3>
    <div class="grid-3" style="margin-bottom:30px;">
        <?php if (empty($media_files)): ?>
            <div class="empty-media">
                <div style="font-size:48px; margin-bottom:12px;">📭</div>
                <p>No media files found for this user.</p>
                <p style="font-size:13px; margin-top:4px;">Upload files to see them here.</p>
            </div>
        <?php else: ?>
            <?php foreach ($media_files as $media): ?>
                <?php
                    $file_href = !empty($media['file_path']) ? $base_url . ltrim($media['file_path'], '/') : '#';
                    $has_file = !empty($media['file_path']);
                ?>
                <a href="<?php echo htmlspecialchars($file_href); ?>"
                   <?php echo $has_file ? 'target="_blank" rel="noopener"' : 'onclick="return false;"'; ?>
                   class="card"
                   style="display:block; text-decoration:none; color:inherit; cursor:<?php echo $has_file ? 'pointer' : 'not-allowed'; ?>;">
                    <div style="font-size:32px; margin-bottom:8px;">
                        <?php echo getMediaIcon($media['media_type']); ?>
                    </div>
                    <h4 style="font-size:15px; font-weight:500; word-break:break-all;"><?php echo htmlspecialchars($media['file_name']); ?></h4>
                    <div style="display:flex; gap:8px; margin-top:6px; flex-wrap:wrap;">
                        <span class="badge" style="border-color:<?php echo getMediaColor($media['media_type']); ?>; color:<?php echo getMediaColor($media['media_type']); ?>; background:rgba(255,255,255,0.05);">
                            <?php echo strtoupper($media['file_format'] ?? 'Unknown'); ?>
                        </span>
                        <?php if (!empty($media['file_size'])): ?>
                        <span class="badge" style="background:rgba(255,255,255,0.05); color:var(--text-secondary);">
                            <?php echo number_format($media['file_size'] / 1024, 1); ?> KB
                        </span>
                        <?php endif; ?>
                    </div>
                    <?php if (!empty($media['upload_date'])): ?>
                    <div style="margin-top:12px; font-size:12px; color:var(--text-muted);">
                        📅 <?php echo date('d M Y', strtotime($media['upload_date'])); ?>
                    </div>
                    <?php endif; ?>
                    <?php if (!$has_file): ?>
                    <div style="margin-top:10px; font-size:12px; color:var(--text-muted); font-style:italic;">
                        File path missing — cannot open.
                    </div>
                    <?php endif; ?>
                </a>
            <?php endforeach; ?>
        <?php endif; ?>
    </div>

    <!-- Quick Actions -->
    <h3 style="margin-bottom:16px; color:var(--text-secondary);">🚀 Quick Actions</h3>
    <div class="quick-actions-grid">
        <a href="search.php?group=<?php echo urlencode($group); ?>" class="quick-action-card">
            <div class="action-icon">🔍</div>
            <div class="action-title">Search Retrieval</div>
            <div class="action-sub">ABR • TBR • CBR</div>
        </a>
        <a href="poem_mood_analysis.php?group=<?php echo urlencode($group); ?>" class="quick-action-card">
            <div class="action-icon">📝</div>
            <div class="action-title">Poem Mood Analysis</div>
            <div class="action-sub">Text-Based Retrieval</div>
        </a>
        <a href="cbr_analysis.php?group=<?php echo urlencode($group); ?>" class="quick-action-card">
            <div class="action-icon">😊</div>
            <div class="action-title">CBR Analysis</div>
            <div class="action-sub">Content-Based Retrieval</div>
        </a>
        <a href="metadata_dashboard.php?group=<?php echo urlencode($group); ?>" class="quick-action-card">
            <div class="action-icon">📊</div>
            <div class="action-title">Metadata Dashboard</div>
            <div class="action-sub">System Overview</div>
        </a>
    </div>
</div>

<script>
function toggleNav() {
    document.getElementById('navLinks').classList.toggle('open');
}
</script>

</body>
</html>