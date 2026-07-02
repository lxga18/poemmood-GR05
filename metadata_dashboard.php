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

// ===== STATISTICS =====

// Total users
$result = $conn->query("SELECT COUNT(*) as count FROM user_profile");
$total_users = $result ? $result->fetch_assoc()['count'] : 0;

// Total media files
$result = $conn->query("SELECT COUNT(*) as count FROM media_file");
$total_media = $result ? $result->fetch_assoc()['count'] : 0;

// Total poems
$result = $conn->query("SELECT COUNT(*) as count FROM poem_document");
$total_poems = $result ? $result->fetch_assoc()['count'] : 0;

// Total facial analyses
$result = $conn->query("SELECT COUNT(*) as count FROM facial_expression_analysis");
$total_faces = $result ? $result->fetch_assoc()['count'] : 0;

// Total text mood analyses
$result = $conn->query("SELECT COUNT(*) as count FROM text_mood_analysis");
$total_moods = $result ? $result->fetch_assoc()['count'] : 0;

// Total search logs
$result = $conn->query("SELECT COUNT(*) as count FROM search_log");
$total_searches = $result ? $result->fetch_assoc()['count'] : 0;

// ===== GROUP MEMBERS =====
$group_members = [];
$sql = "SELECT user_id, user_name, matric_no, phone_no, life_motto
        FROM user_profile
        WHERE group_no = ?
        ORDER BY user_name ASC";
$stmt = $conn->prepare($sql);
if ($stmt) {
    $stmt->bind_param("s", $group);
    $stmt->execute();
    $group_members = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
    $stmt->close();
}

// ===== MEDIA BY TYPE =====
$media_types = ['image', 'audio', 'video', 'document'];
$media_counts = [];
foreach ($media_types as $type) {
    $result = $conn->query("SELECT COUNT(*) as count FROM media_file WHERE media_type = '$type'");
    $media_counts[$type] = $result ? $result->fetch_assoc()['count'] : 0;
}

// ===== USERS PER GROUP (for group selector only) =====
$groups = [];
$result = $conn->query("SELECT group_no, COUNT(*) as count FROM user_profile GROUP BY group_no ORDER BY group_no");
if ($result) {
    while ($row = $result->fetch_assoc()) {
        $groups[] = $row;
    }
}

// ===== LATEST UPLOADS =====
$latest_uploads = [];
$result = $conn->query("SELECT m.*, u.user_name, u.group_no 
                        FROM media_file m 
                        LEFT JOIN user_profile u ON m.user_id = u.user_id 
                        ORDER BY m.upload_date DESC 
                        LIMIT 10");
if ($result) {
    $latest_uploads = $result->fetch_all(MYSQLI_ASSOC);
}

// ===== RECENT SEARCHES =====
$recent_searches = [];
$result = $conn->query("SELECT s.*, u.user_name 
                        FROM search_log s 
                        LEFT JOIN user_profile u ON s.user_id = u.user_id 
                        ORDER BY s.search_date DESC 
                        LIMIT 5");
if ($result) {
    $recent_searches = $result->fetch_all(MYSQLI_ASSOC);
}

// ===== FILE FORMAT DISTRIBUTION =====
$formats = [];
$result = $conn->query("SELECT file_format, COUNT(*) as count FROM media_file GROUP BY file_format ORDER BY count DESC LIMIT 10");
if ($result) {
    while ($row = $result->fetch_assoc()) {
        $formats[] = $row;
    }
}

// ===== MOOD DISTRIBUTION =====
$moods = [];
$result = $conn->query("SELECT mood_category, COUNT(*) as count FROM text_mood_analysis GROUP BY mood_category ORDER BY count DESC");
if ($result) {
    while ($row = $result->fetch_assoc()) {
        $moods[] = $row;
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
    return $icons[$type] ?? '📁';
}

function getMediaColor($type) {
    $colors = [
        'image' => '#00cfff',
        'document' => '#ffaa00',
        'audio' => '#00ffaa',
        'video' => '#ff6b6b'
    ];
    return $colors[$type] ?? '#888';
}

function getMoodColor($mood) {
    $colors = [
        'Happy' => '#00ffaa',
        'Sad' => '#4488ff',
        'Emotional' => '#ff6b6b',
        'Calm' => '#00cfff',
        'Peaceful' => '#a855f7',
        'Angry' => '#ff4444',
        'Neutral' => '#888888',
        'Mixed' => '#ffaa00'
    ];
    return $colors[$mood] ?? '#888';
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Dashboard | PoemMood</title>
    <link rel="stylesheet" href="style.css">
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700&display=swap" rel="stylesheet">
    <style>
        /* ===== STATS GRID ===== */
        .stats-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(180px, 1fr));
            gap: 16px;
            margin-bottom: 30px;
        }
        
        .stat-box {
            background: var(--bg-card);
            border: 1px solid var(--border-color);
            border-radius: var(--radius);
            padding: 20px 24px;
            text-align: center;
            transition: var(--transition);
        }
        
        .stat-box:hover {
            border-color: var(--primary);
            transform: translateY(-3px);
            box-shadow: 0 8px 30px rgba(0, 207, 255, 0.08);
        }
        
        .stat-box .stat-icon {
            font-size: 28px;
            margin-bottom: 4px;
        }
        
        .stat-box .stat-number {
            font-size: 32px;
            font-weight: 700;
            color: var(--primary);
        }
        
        .stat-box .stat-label {
            color: var(--text-secondary);
            font-size: 13px;
            margin-top: 2px;
        }
        
        /* ===== SECTION TITLE ===== */
        .section-title {
            display: flex;
            align-items: center;
            gap: 10px;
            font-size: 18px;
            font-weight: 600;
            margin-bottom: 16px;
            color: var(--text-primary);
        }
        
        .section-title .title-icon {
            font-size: 22px;
        }
        
        .section-title .title-badge {
            margin-left: auto;
            font-size: 13px;
            font-weight: 400;
        }
        
        /* ===== TWO COLUMN LAYOUT ===== */
        .two-col {
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 24px;
            margin-bottom: 30px;
        }
        
        /* ===== THREE COLUMN LAYOUT ===== */
        .three-col {
            display: grid;
            grid-template-columns: 1fr 1fr 1fr;
            gap: 24px;
            margin-bottom: 30px;
        }
        
        /* ===== MEDIA TYPE BARS ===== */
        .media-bar {
            display: flex;
            height: 28px;
            border-radius: 14px;
            overflow: hidden;
            background: var(--bg-dark);
            margin-top: 8px;
        }
        
        .media-bar .segment {
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 12px;
            font-weight: 600;
            color: #000;
            transition: var(--transition);
            cursor: default;
        }
        
        .media-bar .segment:hover {
            opacity: 0.8;
        }
        
        .media-legend {
            display: flex;
            gap: 16px;
            flex-wrap: wrap;
            margin-top: 12px;
        }
        
        .media-legend .legend-item {
            display: flex;
            align-items: center;
            gap: 6px;
            font-size: 13px;
            color: var(--text-secondary);
        }
        
        .media-legend .legend-dot {
            width: 12px;
            height: 12px;
            border-radius: 50%;
        }
        
        /* ===== LIST ITEMS ===== */
        .list-item {
            display: flex;
            justify-content: space-between;
            align-items: center;
            padding: 10px 14px;
            border-bottom: 1px solid var(--border-color);
            transition: var(--transition);
        }
        
        .list-item:last-child {
            border-bottom: none;
        }
        
        .list-item:hover {
            background: rgba(255, 255, 255, 0.02);
        }
        
        .list-item .item-left {
            display: flex;
            align-items: center;
            gap: 12px;
            flex: 1;
        }
        
        .list-item .item-left .item-icon {
            font-size: 20px;
            min-width: 30px;
        }
        
        .list-item .item-left .item-name {
            font-weight: 500;
            font-size: 14px;
        }
        
        .list-item .item-left .item-meta {
            font-size: 12px;
            color: var(--text-muted);
        }
        
        .list-item .item-left .item-sub {
            font-size: 12px;
            color: var(--text-secondary);
        }
        
        .list-item .item-right {
            font-size: 13px;
            color: var(--text-secondary);
            white-space: nowrap;
        }
        
        /* ===== MEMBER AVATAR ===== */
        .member-avatar {
            width: 32px;
            height: 32px;
            border-radius: 50%;
            background: var(--primary-glow);
            border: 2px solid var(--primary);
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 14px;
            font-weight: 700;
            color: var(--primary);
            flex-shrink: 0;
        }
        
        /* ===== MOOD TAGS ===== */
        .mood-tag {
            display: inline-block;
            padding: 2px 12px;
            border-radius: 12px;
            font-size: 12px;
            font-weight: 500;
            color: #000;
        }
        
        /* ===== EMPTY STATE ===== */
        .empty-state {
            text-align: center;
            padding: 40px 20px;
            color: var(--text-muted);
        }
        
        .empty-state .empty-icon {
            font-size: 40px;
            margin-bottom: 8px;
        }
        
        /* ===== GROUP SELECTOR ===== */
        .group-selector {
            display: flex;
            gap: 8px;
            flex-wrap: wrap;
            margin-bottom: 16px;
        }
        
        .group-selector .group-btn {
            padding: 6px 16px;
            border: 1px solid var(--border-color);
            border-radius: 20px;
            background: transparent;
            color: var(--text-secondary);
            text-decoration: none;
            font-size: 13px;
            transition: var(--transition);
        }
        
        .group-selector .group-btn:hover {
            border-color: var(--primary);
            color: var(--text-primary);
        }
        
        .group-selector .group-btn.active {
            background: var(--primary-glow);
            border-color: var(--primary);
            color: var(--primary);
        }
        
        /* ===== RESPONSIVE ===== */
        @media (max-width: 1200px) {
            .three-col {
                grid-template-columns: 1fr 1fr;
            }
        }
        
        @media (max-width: 992px) {
            .two-col {
                grid-template-columns: 1fr;
            }
            .three-col {
                grid-template-columns: 1fr;
            }
        }
        
        @media (max-width: 768px) {
            .stats-grid {
                grid-template-columns: repeat(2, 1fr);
            }
        }
        
        @media (max-width: 480px) {
            .stats-grid {
                grid-template-columns: 1fr;
            }
            .list-item {
                flex-direction: column;
                align-items: flex-start;
                gap: 6px;
            }
            .list-item .item-right {
                width: 100%;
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
            <li><a href="cbr_analysis.php?group=<?php echo urlencode($group); ?>">
                <span class="nav-icon">😊</span> CBR Analysis
            </a></li>
            <li><a href="metadata_dashboard.php?group=<?php echo urlencode($group); ?>" class="active">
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
            <h1>📊 System <span class="highlight">Dashboard</span></h1>
            <p class="subtitle">Overview of all data in the PoemMood multimedia database</p>
        </div>
        <div style="display:flex; gap:12px; flex-wrap:wrap;">
            <a href="cbr_analysis.php?group=<?php echo urlencode($group); ?>" class="btn btn-secondary">← Back to CBR</a>
        </div>
    </div>

    <!-- ===== STATISTICS ===== -->
    <div class="stats-grid">
        <div class="stat-box">
            <div class="stat-icon">👥</div>
            <div class="stat-number"><?php echo $total_users; ?></div>
            <div class="stat-label">Total Users</div>
        </div>
        
        <div class="stat-box">
            <div class="stat-icon">📁</div>
            <div class="stat-number"><?php echo $total_media; ?></div>
            <div class="stat-label">Media Files</div>
        </div>
        
        <div class="stat-box">
            <div class="stat-icon">📖</div>
            <div class="stat-number"><?php echo $total_poems; ?></div>
            <div class="stat-label">Poems</div>
        </div>
    </div>

    <!-- ===== GROUP MEMBERS SECTION ===== -->
    <div class="card" style="margin-bottom:30px;">
        <div class="section-title">
            <span class="title-icon">👥</span>
            Group <?php echo htmlspecialchars($group); ?> Members
            <span class="title-badge badge badge-primary"><?php echo count($group_members); ?> members</span>
        </div>
        
        <!-- Group Selector -->
        <div class="group-selector">
            <?php foreach ($groups as $g): ?>
                <a href="metadata_dashboard.php?group=<?php echo urlencode($g['group_no']); ?>" 
                   class="group-btn <?php echo ($g['group_no'] == $group) ? 'active' : ''; ?>">
                    Group <?php echo htmlspecialchars($g['group_no']); ?> (<?php echo $g['count']; ?>)
                </a>
            <?php endforeach; ?>
        </div>
        
        <?php if (!empty($group_members)): ?>
            <?php foreach ($group_members as $member): ?>
                <div class="list-item">
                    <div class="item-left">
                        <div class="member-avatar">
                            <?php echo strtoupper(substr($member['user_name'], 0, 1)); ?>
                        </div>
                        <div>
                            <div class="item-name"><?php echo htmlspecialchars($member['user_name']); ?></div>
                            <div class="item-meta">
                                <span style="color:var(--primary); font-family:monospace;">
                                    <?php echo htmlspecialchars($member['matric_no']); ?>
                                </span>
                                <?php if (!empty($member['phone_no'])): ?>
                                    • <?php echo htmlspecialchars($member['phone_no']); ?>
                                <?php endif; ?>
                                <?php if (!empty($member['life_motto'])): ?>
                                    • "<?php echo htmlspecialchars(substr($member['life_motto'], 0, 30)) . (strlen($member['life_motto']) > 30 ? '...' : ''); ?>"
                                <?php endif; ?>
                            </div>
                        </div>
                    </div>
                    <div class="item-right">
                        <a href="profile.php?group=<?php echo urlencode($group); ?>&user_id=<?php echo $member['user_id']; ?>" 
                           class="btn btn-primary btn-sm">View Files</a>
                    </div>
                </div>
            <?php endforeach; ?>
        <?php else: ?>
            <div class="empty-state">
                <div class="empty-icon">👥</div>
                <p>No members found for Group <?php echo htmlspecialchars($group); ?></p>
            </div>
        <?php endif; ?>
    </div>

    <!-- ===== THREE COLUMN: Media Types + Moods + File Formats ===== -->
    <div class="three-col">
        <!-- Media Type Distribution -->
        <div class="card">
            <div class="section-title">
                <span class="title-icon">📊</span> Media Types
            </div>
            
            <?php 
            $total = array_sum($media_counts);
            $colors = [
                'image' => '#00cfff', 
                'audio' => '#00ffaa', 
                'video' => '#ff6b6b', 
                'document' => '#ffaa00'
            ];
            ?>
            
            <?php if ($total > 0): ?>
                <div class="media-bar">
                    <?php foreach ($media_counts as $type => $count): ?>
                        <?php if ($count > 0): ?>
                            <div class="segment" style="width: <?php echo ($count / $total * 100); ?>%; background: <?php echo $colors[$type] ?? '#888'; ?>;">
                                <?php if (($count / $total * 100) > 10): ?>
                                    <?php echo round($count / $total * 100); ?>%
                                <?php endif; ?>
                            </div>
                        <?php endif; ?>
                    <?php endforeach; ?>
                </div>
                
                <div class="media-legend">
                    <?php foreach ($media_counts as $type => $count): ?>
                        <?php if ($count > 0): ?>
                            <div class="legend-item">
                                <span class="legend-dot" style="background: <?php echo $colors[$type] ?? '#888'; ?>;"></span>
                                <?php echo ucfirst($type); ?>: <?php echo $count; ?>
                            </div>
                        <?php endif; ?>
                    <?php endforeach; ?>
                </div>
            <?php else: ?>
                <div class="empty-state">
                    <div class="empty-icon">📭</div>
                    <p>No media files</p>
                </div>
            <?php endif; ?>
        </div>

        <!-- Mood Distribution -->
        <div class="card">
            <div class="section-title">
                <span class="title-icon">🎯</span> Mood Distribution
            </div>
            
            <?php if (!empty($moods)): ?>
                <?php foreach ($moods as $m): ?>
                    <div class="list-item">
                        <div class="item-left">
                            <span class="item-icon">🎯</span>
                            <span class="item-name">
                                <span class="mood-tag" style="background: <?php echo getMoodColor($m['mood_category']); ?>;">
                                    <?php echo htmlspecialchars($m['mood_category']); ?>
                                </span>
                            </span>
                        </div>
                        <div class="item-right">
                            <span class="badge badge-secondary"><?php echo $m['count']; ?></span>
                        </div>
                    </div>
                <?php endforeach; ?>
            <?php else: ?>
                <div class="empty-state">
                    <div class="empty-icon">🎯</div>
                    <p>No mood data</p>
                </div>
            <?php endif; ?>
        </div>

        <!-- File Format Distribution -->
        <div class="card">
            <div class="section-title">
                <span class="title-icon">📄</span> Top File Formats
            </div>
            
            <?php if (!empty($formats)): ?>
                <?php foreach ($formats as $f): ?>
                    <div class="list-item">
                        <div class="item-left">
                            <span class="item-icon">📄</span>
                            <span class="item-name" style="text-transform:uppercase;"><?php echo htmlspecialchars($f['file_format']); ?></span>
                        </div>
                        <div class="item-right">
                            <span class="badge badge-secondary"><?php echo $f['count']; ?></span>
                        </div>
                    </div>
                <?php endforeach; ?>
            <?php else: ?>
                <div class="empty-state">
                    <div class="empty-icon">📄</div>
                    <p>No file formats</p>
                </div>
            <?php endif; ?>
        </div>
    </div>

    <!-- ===== TWO COLUMN: Latest Uploads + Recent Searches ===== -->
    <div class="two-col">
        <!-- Latest Uploads -->
        <div class="card">
            <div class="section-title">
                <span class="title-icon">🕐</span> Latest Uploads
            </div>
            
            <?php if (!empty($latest_uploads)): ?>
                <?php foreach (array_slice($latest_uploads, 0, 5) as $upload): ?>
                    <div class="list-item">
                        <div class="item-left">
                            <span class="item-icon"><?php echo getMediaIcon($upload['media_type']); ?></span>
                            <div>
                                <div class="item-name"><?php echo htmlspecialchars($upload['file_name']); ?></div>
                                <div class="item-sub">
                                    <?php echo htmlspecialchars($upload['user_name'] ?? 'Unknown'); ?>
                                    • <?php echo date('d M Y', strtotime($upload['upload_date'])); ?>
                                </div>
                            </div>
                        </div>
                        <div class="item-right">
                            <span class="badge" style="border-color:<?php echo getMediaColor($upload['media_type']); ?>; color:<?php echo getMediaColor($upload['media_type']); ?>;">
                                <?php echo ucfirst($upload['media_type']); ?>
                            </span>
                        </div>
                    </div>
                <?php endforeach; ?>
            <?php else: ?>
                <div class="empty-state">
                    <div class="empty-icon">📭</div>
                    <p>No uploads</p>
                </div>
            <?php endif; ?>
        </div>

        <!-- Recent Searches -->
        <div class="card">
            <div class="section-title">
                <span class="title-icon">🔍</span> Recent Searches
            </div>
            
            <?php if (!empty($recent_searches)): ?>
                <?php foreach ($recent_searches as $search): ?>
                    <div class="list-item">
                        <div class="item-left">
                            <span class="item-icon">🔍</span>
                            <div>
                                <div class="item-name">
                                    <span class="badge badge-primary" style="font-size:11px;">
                                        <?php echo htmlspecialchars($search['search_type'] ?? 'Unknown'); ?>
                                    </span>
                                    "<?php echo htmlspecialchars($search['keyword'] ?? 'N/A'); ?>"
                                </div>
                                <div class="item-sub">
                                    <?php echo htmlspecialchars($search['user_name'] ?? 'Anonymous'); ?>
                                    • <?php echo date('d M Y H:i', strtotime($search['search_date'])); ?>
                                </div>
                            </div>
                        </div>
                        <div class="item-right">
                            <span class="badge badge-secondary"><?php echo $search['search_type'] ?? 'Unknown'; ?></span>
                        </div>
                    </div>
                <?php endforeach; ?>
            <?php else: ?>
                <div class="empty-state">
                    <div class="empty-icon">🔍</div>
                    <p>No searches recorded</p>
                </div>
            <?php endif; ?>
        </div>
    </div>

</div>

<script>
function toggleNav() {
    document.getElementById('navLinks').classList.toggle('open');
}
</script>

</body>
</html>