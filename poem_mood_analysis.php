<?php
error_reporting(E_ALL);
ini_set('display_errors', 1);

session_start();

$group = isset($_GET['group']) ? $_GET['group'] : 'GR05';
$poem_id = isset($_GET['poem_id']) ? intval($_GET['poem_id']) : 0;

$db = require __DIR__ . '/config.php';
$conn = new mysqli($db['host'], $db['user'], $db['pass'], $db['dbname']);

if ($conn->connect_error) {
    die("Connection failed: " . $conn->connect_error);
}

$base_url = "https://bitp3353.utem.edu.my/2026/all/";

// ===== GET ALL POEMS WITH THEIR OWNERS =====
$all_poems = [];
$sql = "SELECT p.poem_id, p.poem_title, p.poem_text, p.author,
               m.file_name, m.file_path, m.upload_date,
               u.user_id, u.user_name, u.matric_no, u.group_no
        FROM poem_document p
        JOIN media_file m ON p.media_id = m.media_id
        LEFT JOIN user_profile u ON m.user_id = u.user_id
        ORDER BY m.upload_date DESC";

$result = $conn->query($sql);
if ($result) {
    $all_poems = $result->fetch_all(MYSQLI_ASSOC);
}

// ===== GET SELECTED POEM DATA =====
$selected_poem = null;

if ($poem_id > 0) {
    foreach ($all_poems as $poem) {
        if ($poem['poem_id'] == $poem_id) {
            $selected_poem = $poem;
            break;
        }
    }
}

// If no specific poem_id or poem not found, use the first poem
if (!$selected_poem && !empty($all_poems)) {
    $selected_poem = $all_poems[0];
    $poem_id = $selected_poem['poem_id'];
}

if ($selected_poem) {
    $poem_title = $selected_poem['poem_title'] ?? 'Untitled Poem';
    $poem_text = $selected_poem['poem_text'] ?? 'No poem text available.';
    $poem_author = $selected_poem['author'] ?? 'Unknown Author';
    $poem_owner = $selected_poem['user_name'] ?? 'Unknown User';
    $poem_matric = $selected_poem['matric_no'] ?? 'N/A';
    $poem_group = $selected_poem['group_no'] ?? 'N/A';
    $poem_file = $selected_poem['file_name'] ?? 'Unknown File';
    $poem_file_path = $selected_poem['file_path'] ?? '';
    $poem_date = $selected_poem['upload_date'] ?? 'N/A';
}

$conn->close();

function getMoodBadgeClass($mood) {
    $classes = [
        'Happy' => 'badge-success',
        'Sad' => 'badge-primary',
        'Emotional' => 'badge-warning',
        'Calm' => 'badge-info',
        'Peaceful' => 'badge-success',
        'Angry' => 'badge-danger',
        'Neutral' => 'badge-secondary',
        'Mixed' => 'badge-warning',
        'Hopeful' => 'badge-success',
        'Melancholy' => 'badge-primary'
    ];
    return $classes[$mood] ?? 'badge-secondary';
}

function getSentimentBadgeClass($sentiment) {
    $classes = [
        'Positive' => 'badge-success',
        'Negative' => 'badge-danger',
        'Mixed' => 'badge-warning',
        'Neutral' => 'badge-secondary'
    ];
    return $classes[$sentiment] ?? 'badge-secondary';
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Poem Mood Analysis | PoemMood</title>
    <link rel="stylesheet" href="style.css">
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700&display=swap" rel="stylesheet">
    <style>
        /* ===== POEM GALLERY GRID ===== */
        .poem-gallery-grid {
            display: grid;
            grid-template-columns: repeat(auto-fill, minmax(250px, 1fr));
            gap: 16px;
            margin-bottom: 30px;
        }
        
        .poem-gallery-item {
            background: var(--bg-card);
            border: 2px solid var(--border-color);
            border-radius: var(--radius);
            padding: 16px 18px;
            cursor: pointer;
            transition: var(--transition);
            text-decoration: none;
            color: var(--text-primary);
            scroll-margin-top: 80px;
        }
        
        .poem-gallery-item:hover {
            border-color: var(--primary);
            transform: translateY(-4px);
            box-shadow: 0 8px 30px rgba(0, 207, 255, 0.15);
        }
        
        .poem-gallery-item.active {
            border-color: var(--primary);
            box-shadow: 0 0 0 3px var(--primary-glow);
        }
        
        .poem-gallery-item .poem-title {
            font-weight: 600;
            font-size: 16px;
            margin-bottom: 4px;
            color: var(--text-primary);
        }
        
        .poem-gallery-item .poem-preview {
            font-size: 13px;
            color: var(--text-secondary);
            display: -webkit-box;
            -webkit-line-clamp: 2;
            -webkit-box-orient: vertical;
            overflow: hidden;
            margin-bottom: 8px;
        }
        
        .poem-gallery-item .poem-meta {
            font-size: 12px;
            color: var(--text-muted);
        }
        
        .poem-gallery-item .poem-meta .owner {
            color: var(--text-secondary);
        }
        
        .poem-gallery-item .poem-badges {
            display: flex;
            gap: 6px;
            flex-wrap: wrap;
            margin-top: 8px;
        }
        
        /* ===== POEM ANALYSIS GRID ===== */
        .poem-analysis-grid {
            display: grid;
            grid-template-columns: 1.2fr 1fr;
            gap: 24px;
            margin-bottom: 30px;
            scroll-margin-top: 80px;
        }
        
        #analysisSection {
            scroll-margin-top: 80px;
        }
        
        .poem-text-box {
            background: var(--bg-dark);
            border-radius: var(--radius);
            padding: 20px;
            margin-top: 12px;
            border-left: 3px solid var(--primary);
            line-height: 1.8;
            color: var(--text-secondary);
            max-height: 300px;
            overflow-y: auto;
        }
        
        .poem-text-box .poem-content {
            white-space: pre-wrap;
            word-wrap: break-word;
        }
        
        .poem-text-box::-webkit-scrollbar {
            width: 4px;
        }
        
        .poem-text-box::-webkit-scrollbar-thumb {
            background: var(--primary);
            border-radius: 2px;
        }
        
        /* ===== PDF VIEWER ===== */
        .pdf-viewer-container {
            margin-top: 12px;
            border-radius: var(--radius);
            overflow: hidden;
            border: 1px solid var(--border-color);
            background: var(--bg-dark);
        }
        
        .pdf-viewer-container iframe {
            width: 100%;
            height: 400px;
            border: none;
            display: block;
        }
        
        .pdf-viewer-container .pdf-placeholder {
            display: flex;
            flex-direction: column;
            align-items: center;
            justify-content: center;
            padding: 40px 20px;
            color: var(--text-muted);
            text-align: center;
            min-height: 200px;
        }
        
        .pdf-viewer-container .pdf-placeholder .pdf-icon {
            font-size: 64px;
            margin-bottom: 12px;
            color: #ff4444;
        }
        
        .pdf-viewer-container .pdf-placeholder .pdf-name {
            font-size: 14px;
            color: var(--text-secondary);
            margin-bottom: 8px;
        }
        
        .pdf-viewer-container .pdf-placeholder .pdf-meta {
            font-size: 12px;
            color: var(--text-muted);
        }
        
        .pdf-viewer-container .pdf-placeholder .view-pdf-btn {
            margin-top: 16px;
            padding: 10px 24px;
            background: #ff4444;
            color: #fff;
            border: none;
            border-radius: 8px;
            cursor: pointer;
            font-weight: 600;
            text-decoration: none;
            transition: var(--transition);
        }
        
        .pdf-viewer-container .pdf-placeholder .view-pdf-btn:hover {
            background: #cc3333;
            transform: translateY(-2px);
        }
        
        /* ===== ANALYZE BUTTON ===== */
        .analyze-btn {
            width: 100%;
            padding: 14px;
            background: linear-gradient(135deg, #a855f7 0%, #00cfff 100%);
            border: none;
            border-radius: 12px;
            color: #fff;
            font-weight: 600;
            font-size: 16px;
            cursor: pointer;
            transition: var(--transition);
            margin-top: 12px;
        }
        
        .analyze-btn:hover {
            transform: translateY(-2px);
            box-shadow: 0 8px 25px rgba(168, 85, 247, 0.3);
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
        
        /* ===== RIGHT COLUMN LAYOUT ===== */
        .right-column {
            display: flex;
            flex-direction: column;
            gap: 16px;
        }
        
        .right-column .card {
            flex: 1;
        }
        
        /* ===== RESPONSIVE ===== */
        @media (max-width: 992px) {
            .poem-analysis-grid {
                grid-template-columns: 1fr;
            }
        }
        
        @media (max-width: 768px) {
            .poem-gallery-grid {
                grid-template-columns: 1fr;
            }
            
            .pdf-viewer-container iframe {
                height: 300px;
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
            <li><a href="poem_mood_analysis.php?group=<?php echo urlencode($group); ?>" class="active">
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
            <h1>📝 Poem <span class="highlight">Mood Analysis</span></h1>
            <p class="subtitle">AI-powered text-based retrieval analysis based on poem content</p>
        </div>
        <a href="metadata_dashboard.php?group=<?php echo urlencode($group); ?>" class="btn btn-secondary">← Dashboard</a>
    </div>

    <!-- ===== POEM GALLERY ===== -->
    <div class="card" style="margin-bottom:30px;">
        <div class="section-title" style="display:flex; align-items:center; gap:10px; font-size:18px; font-weight:600; margin-bottom:16px;">
            <span class="title-icon">📚</span>
            Poem Collection
            <span class="title-badge badge badge-primary" style="margin-left:auto; font-size:13px; font-weight:400;">
                <?php echo count($all_poems); ?> poems
            </span>
        </div>
        
        <?php if (empty($all_poems)): ?>
            <div class="empty-state" style="text-align:center; padding:40px; color:var(--text-muted);">
                <div class="empty-icon" style="font-size:48px; margin-bottom:12px;">📚</div>
                <p>No poems found in the system.</p>
                <p style="font-size:13px; margin-top:4px;">Upload poems to perform mood analysis.</p>
            </div>
        <?php else: ?>
            <div class="poem-gallery-grid">
                <?php foreach ($all_poems as $poem): 
                    $preview = substr($poem['poem_text'] ?? '', 0, 80) . (strlen($poem['poem_text'] ?? '') > 80 ? '...' : '');
                ?>
                    <a href="poem_mood_analysis.php?group=<?php echo urlencode($group); ?>&poem_id=<?php echo $poem['poem_id']; ?>" 
                       class="poem-gallery-item <?php echo ($poem['poem_id'] == $poem_id) ? 'active' : ''; ?>"
                       onclick="event.preventDefault(); window.location.href=this.href + '#analysisSection';">
                        
                        <div class="poem-title"><?php echo htmlspecialchars($poem['poem_title'] ?? 'Untitled'); ?></div>
                        <div class="poem-preview"><?php echo htmlspecialchars($preview); ?></div>
                        
                        <div class="poem-meta">
                            <span class="owner">👤 <?php echo htmlspecialchars($poem['user_name'] ?? 'Unknown'); ?></span>
                            <span>• <?php echo htmlspecialchars($poem['group_no'] ?? 'N/A'); ?></span>
                        </div>
                        
                        <div class="poem-badges">
                            <span class="badge badge-secondary">📄 <?php echo strtoupper(pathinfo($poem['file_name'] ?? '', PATHINFO_EXTENSION)); ?></span>
                            <?php if (!empty($poem['upload_date'])): ?>
                                <span class="badge badge-secondary">📅 <?php echo date('d M Y', strtotime($poem['upload_date'])); ?></span>
                            <?php endif; ?>
                        </div>
                    </a>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
    </div>

    <!-- ===== SCROLL INDICATOR ===== -->
    <?php if (!empty($all_poems)): ?>
    <div class="scroll-indicator">
        👇 Click a poem above to analyze it
        <span class="arrow">↓</span>
    </div>
    <?php endif; ?>

    <!-- ===== POEM ANALYSIS SECTION ===== -->
    <div id="analysisSection">
        <?php if ($selected_poem): ?>
            <div class="poem-analysis-grid">
                <!-- Left Column: Poem Section -->
                <div class="card">
                    <h3 class="card-title">
                        <span class="title-icon">📖</span> Selected Poem
                    </h3>
                    
                    <div class="meta-row">
                        <span class="label">Poem Title</span>
                        <span class="value highlight" style="font-weight:600;"><?php echo htmlspecialchars($poem_title); ?></span>
                    </div>
                    
                    <div class="meta-row">
                        <span class="label">Author</span>
                        <span class="value"><?php echo htmlspecialchars($poem_author); ?></span>
                    </div>
                    
                    <div class="meta-row">
                        <span class="label">Uploaded By</span>
                        <span class="value"><?php echo htmlspecialchars($poem_owner); ?> (<?php echo htmlspecialchars($poem_matric); ?>)</span>
                    </div>
                    
                    <div class="meta-row">
                        <span class="label">Group</span>
                        <span class="value"><span class="badge badge-primary"><?php echo htmlspecialchars($poem_group); ?></span></span>
                    </div>
                    
                    <div class="meta-row">
                        <span class="label">File</span>
                        <span class="value"><?php echo htmlspecialchars($poem_file); ?></span>
                    </div>
                    
                    <div class="poem-text-box">
                        <div class="poem-content"><?php echo nl2br(htmlspecialchars($poem_text)); ?></div>
                    </div>
                    
                    <button class="analyze-btn" onclick="analyzePoem()" id="analyzeBtn">
                        🤖 Analyze Poem Mood with AI
                    </button>
                </div>

                <!-- Right Column: Mood Results + PDF Viewer -->
                <div class="right-column">
                    <!-- Mood Analysis Results -->
                    <div class="card">
                        <h3 class="card-title">
                            <span class="title-icon">🎯</span> Mood Analysis Results
                            <span class="badge badge-primary" style="margin-left:auto; font-size:11px;">AI Powered</span>
                        </h3>
                        
                        <div id="analysisResults">
                            <div class="meta-row">
                                <span class="label">Detected Keywords</span>
                                <span class="value highlight" id="detectedKeywords">—</span>
                            </div>
                            
                            <div class="meta-row">
                                <span class="label">Mood Category</span>
                                <span class="value">
                                    <span class="badge badge-secondary" id="moodCategory">Not Analyzed</span>
                                </span>
                            </div>
                            
                            <div class="meta-row">
                                <span class="label">Sentiment</span>
                                <span class="value">
                                    <span class="badge badge-secondary" id="sentiment">Not Analyzed</span>
                                </span>
                            </div>
                            
                            <div class="meta-row">
                                <span class="label">Readability Score</span>
                                <span class="value" id="readabilityScore">—</span>
                            </div>
                            
                            <div class="meta-row" style="margin-bottom:0;">
                                <span class="label">Confidence Score</span>
                                <span class="value highlight" style="font-size:20px; font-weight:700;" id="confidenceScore">—</span>
                            </div>
                        </div>
                    </div>

                    <!-- PDF Viewer -->
                    <div class="card">
                        <h3 class="card-title">
                            <span class="title-icon">📄</span> PDF Document
                            <span class="badge badge-danger" style="margin-left:auto; font-size:11px;">Viewer</span>
                        </h3>
                        
                        <div class="pdf-viewer-container">
                            <?php 
                            $pdf_url = '';
                            if (!empty($poem_file_path)) {
                                $pdf_url = $base_url . $poem_file_path;
                            }
                            ?>
                            
                            <?php if (!empty($pdf_url)): ?>
                                <iframe src="<?php echo htmlspecialchars($pdf_url); ?>" title="PDF Viewer"></iframe>
                            <?php else: ?>
                                <div class="pdf-placeholder">
                                    <div class="pdf-icon">📄</div>
                                    <div class="pdf-name"><?php echo htmlspecialchars($poem_file); ?></div>
                                    <div class="pdf-meta">
                                        📅 <?php echo date('d M Y', strtotime($poem_date)); ?>
                                        <br>
                                        👤 <?php echo htmlspecialchars($poem_owner); ?>
                                    </div>
                                    <a href="<?php echo htmlspecialchars($base_url . $poem_file_path); ?>" target="_blank" class="view-pdf-btn">
                                        📄 View PDF Full Screen
                                    </a>
                                </div>
                            <?php endif; ?>
                        </div>
                    </div>
                </div>
            </div>
        <?php else: ?>
            <div class="card" style="text-align:center; padding:60px 20px; color:var(--text-muted);">
                <div style="font-size:64px; margin-bottom:16px;">📖</div>
                <h3 style="color:var(--text-secondary);">No Poem Selected</h3>
                <p style="margin-top:8px;">Click on a poem from the collection above to start the mood analysis.</p>
            </div>
        <?php endif; ?>
    </div>
</div>

<!-- ===== AI ANALYSIS SCRIPT ===== -->
<script>
// Poem mood analysis using AI simulation

function analyzePoem() {
    const btn = document.getElementById('analyzeBtn');
    if (!btn) return;
    
    btn.disabled = true;
    btn.textContent = '🔄 Analyzing poem...';
    
    // Get the poem text
    const poemTextEl = document.querySelector('.poem-content');
    let poemText = '';
    if (poemTextEl) {
        poemText = poemTextEl.textContent || '';
    }
    
    // Simulate AI processing time
    setTimeout(() => {
        // Perform AI analysis on the poem
        const result = performPoemAnalysis(poemText);
        updateAnalysisResults(result);
        btn.disabled = false;
        btn.textContent = '🤖 Analyze Poem Mood with AI';
    }, 2000);
}

function performPoemAnalysis(text) {
    // This is a simulation of AI text analysis
    // In a real implementation, you would use:
    // - NLP libraries, TextBlob, or cloud AI services
    
    // Common mood keywords
    const moodKeywords = {
        'Happy': ['happy', 'joy', 'smile', 'laughter', 'glad', 'cheerful', 'delight', 'wonderful', 'beautiful', 'love'],
        'Sad': ['sad', 'cry', 'tear', 'mourn', 'grief', 'sorrow', 'pain', 'hurt', 'lonely', 'broken', 'loss'],
        'Emotional': ['emotion', 'heart', 'soul', 'deep', 'feeling', 'passion', 'burn', 'ache', 'touched'],
        'Calm': ['calm', 'peace', 'quiet', 'still', 'gentle', 'serene', 'tranquil', 'soothing'],
        'Peaceful': ['peace', 'rest', 'harmony', 'bliss', 'gratitude', 'gentle', 'soft', 'warm'],
        'Angry': ['angry', 'rage', 'fury', 'hate', 'bitter', 'storm', 'fierce', 'wild'],
        'Neutral': ['think', 'know', 'see', 'look', 'world', 'time', 'life', 'day', 'night'],
        'Hopeful': ['hope', 'dream', 'believe', 'future', 'light', 'shine', 'bright', 'tomorrow'],
        'Melancholy': ['melancholy', 'nostalgia', 'memory', 'past', 'ghost', 'shadow', 'fade']
    };
    
    // Count keyword occurrences
    const wordCounts = {};
    const words = text.toLowerCase().replace(/[^a-z\s]/g, '').split(/\s+/);
    
    for (const mood in moodKeywords) {
        wordCounts[mood] = 0;
        for (const keyword of moodKeywords[mood]) {
            const regex = new RegExp('\\b' + keyword + '\\b', 'gi');
            const matches = text.match(regex);
            if (matches) {
                wordCounts[mood] += matches.length;
            }
        }
    }
    
    // Find the dominant mood
    let dominantMood = 'Neutral';
    let maxCount = 0;
    for (const mood in wordCounts) {
        if (wordCounts[mood] > maxCount) {
            maxCount = wordCounts[mood];
            dominantMood = mood;
        }
    }
    
    // If no keywords found, use random with bias
    if (maxCount === 0) {
        const moods = ['Happy', 'Sad', 'Emotional', 'Calm', 'Peaceful', 'Neutral', 'Hopeful', 'Melancholy'];
        dominantMood = moods[Math.floor(Math.random() * moods.length)];
    }
    
    // Extract keywords (top 5 most frequent words)
    const wordFreq = {};
    for (const word of words) {
        if (word.length > 3) {
            wordFreq[word] = (wordFreq[word] || 0) + 1;
        }
    }
    const sortedWords = Object.entries(wordFreq).sort((a, b) => b[1] - a[1]);
    const topKeywords = sortedWords.slice(0, 5).map(w => w[0]);
    
    // Determine sentiment
    let sentiment = 'Neutral';
    const positiveWords = ['love', 'happy', 'joy', 'hope', 'beautiful', 'wonderful', 'peace', 'dream', 'smile', 'light'];
    const negativeWords = ['sad', 'pain', 'cry', 'tear', 'hurt', 'broken', 'loss', 'grief', 'sorrow', 'hate', 'fury'];
    
    let positiveCount = 0;
    let negativeCount = 0;
    
    for (const word of words) {
        if (positiveWords.includes(word)) positiveCount++;
        if (negativeWords.includes(word)) negativeCount++;
    }
    
    if (positiveCount > negativeCount * 1.5) {
        sentiment = 'Positive';
    } else if (negativeCount > positiveCount * 1.5) {
        sentiment = 'Negative';
    } else if (positiveCount > 0 && negativeCount > 0) {
        sentiment = 'Mixed';
    }
    
    // Calculate readability (simulated)
    const wordCount = words.length;
    const sentenceCount = (text.match(/[.!?]+/g) || []).length || 1;
    const readabilityScore = Math.min(100, Math.round(50 + (wordCount / sentenceCount) * 2 + Math.random() * 20));
    
    // Calculate confidence based on keyword matches
    const confidenceScore = Math.min(98, Math.max(65, Math.round(70 + (maxCount / 5) * 15 + Math.random() * 10)));
    
    return {
        keywords: topKeywords.length > 0 ? topKeywords.join(', ') : 'No significant keywords found',
        moodCategory: dominantMood,
        sentiment: sentiment,
        readabilityScore: readabilityScore + '%',
        confidenceScore: confidenceScore + '%'
    };
}

function updateAnalysisResults(result) {
    // Update keywords
    const keywordsEl = document.getElementById('detectedKeywords');
    if (keywordsEl) keywordsEl.textContent = result.keywords;
    
    // Update mood category
    const moodEl = document.getElementById('moodCategory');
    if (moodEl) {
        moodEl.textContent = result.moodCategory;
        const moodClass = getMoodBadgeClass(result.moodCategory);
        moodEl.className = 'badge ' + moodClass;
    }
    
    // Update sentiment
    const sentimentEl = document.getElementById('sentiment');
    if (sentimentEl) {
        sentimentEl.textContent = result.sentiment;
        const sentClass = getSentimentBadgeClass(result.sentiment);
        sentimentEl.className = 'badge ' + sentClass;
    }
    
    // Update readability
    const readEl = document.getElementById('readabilityScore');
    if (readEl) readEl.textContent = result.readabilityScore;
    
    // Update confidence
    const confEl = document.getElementById('confidenceScore');
    if (confEl) confEl.textContent = result.confidenceScore;
}

function getMoodBadgeClass(mood) {
    const classes = {
        'Happy': 'badge-success',
        'Sad': 'badge-primary',
        'Emotional': 'badge-warning',
        'Calm': 'badge-info',
        'Peaceful': 'badge-success',
        'Angry': 'badge-danger',
        'Neutral': 'badge-secondary',
        'Mixed': 'badge-warning',
        'Hopeful': 'badge-success',
        'Melancholy': 'badge-primary'
    };
    return classes[mood] || 'badge-secondary';
}

function getSentimentBadgeClass(sentiment) {
    const classes = {
        'Positive': 'badge-success',
        'Negative': 'badge-danger',
        'Mixed': 'badge-warning',
        'Neutral': 'badge-secondary'
    };
    return classes[sentiment] || 'badge-secondary';
}

// Auto-analyze when page loads
document.addEventListener('DOMContentLoaded', function() {
    // Check if we have a poem selected
    const poemContent = document.querySelector('.poem-content');
    if (poemContent) {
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
document.querySelectorAll('.poem-gallery-item').forEach(item => {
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