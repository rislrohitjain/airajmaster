<?php
/**
 * AIRJAMASTER AI - ULTIMATE EDITION (v4.0)
 * Features: Light/Dark Mode, Smart Suggestions, Google Maps, Profile Integration
 */

// ==============================================================================
// 1. BACKEND: DATABASE & AI LOGIC
// ==============================================================================
$host = 'localhost';
$db   = 'airajmaster';
$user = 'root';
$pass = '';

try {
    $dsn = "mysql:host=$host;dbname=$db;charset=utf8mb4";
    $pdo = new PDO($dsn, $user, $pass, [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC
    ]);
} catch (\PDOException $e) {
    if ($_SERVER['REQUEST_METHOD'] === 'POST') die(json_encode(['error' => "DB Error: " . $e->getMessage()]));
}

function callOllama($endpoint, $data) {
    $ch = curl_init("http://localhost:11434" . $endpoint);
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($ch, CURLOPT_POST, true);
    curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($data));
    curl_setopt($ch, CURLOPT_HTTPHEADER, ['Content-Type: application/json']);
    $res = curl_exec($ch);
    curl_close($ch);
    return json_decode($res, true);
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['query'])) {
    header('Content-Type: application/json');
    $query = trim($_POST['query']);
    $lang  = $_POST['lang'] ?? 'English';
    $start = microtime(true);

    // 1. Embedding
    $emb = callOllama('/api/embeddings', ['model' => 'nomic-embed-text', 'prompt' => $query, 'keep_alive' => -1]);
    if (!isset($emb['embedding'])) { echo json_encode(['type' => 'error', 'content' => 'AI Offline']); exit; }
    $qVec = $emb['embedding'];

    // 2. MySQL Filter
    $kwd = '+' . str_replace(' ', ' +', preg_replace('/[^a-zA-Z0-9\p{L} ]/u', '', $query));
    $stmt = $pdo->prepare("SELECT e.master_id, e.embedding FROM data_embeddings e JOIN master_data m ON e.master_id = m.id WHERE MATCH(m.content_text) AGAINST(:k IN BOOLEAN MODE) LIMIT 100");
    $stmt->execute(['k' => $kwd]);
    $rows = $stmt->fetchAll();
    if (count($rows) < 3) $rows = $pdo->query("SELECT master_id, embedding FROM data_embeddings LIMIT 1000")->fetchAll();

    // 3. Vector Math
    $res = []; $nA = 0; foreach ($qVec as $v) $nA += $v*$v; $sA = sqrt($nA);
    foreach ($rows as $r) {
        $dB = unserialize($r['embedding']);
        $dot = 0; $nB = 0;
        foreach ($qVec as $i => $v) { $dot += $v * $dB[$i]; $nB += $dB[$i] * $dB[$i]; }
        if ($nB > 0) { $sim = $dot / ($sA * sqrt($nB)); if ($sim > 0.38) $res[$r['master_id']] = $sim; }
    }
    arsort($res); $top3 = array_slice($res, 0, 3, true);

    // 4. Response
    $resp = ['type' => 'ai', 'content' => 'No data found.', 'next_question' => ''];
    if (!empty($top3)) {
        $ids = implode(',', array_keys($top3));
        $data = $pdo->query("SELECT raw_json FROM master_data WHERE id IN ($ids) ORDER BY FIELD(id, $ids)")->fetchAll(PDO::FETCH_COLUMN);
        
        if (reset($top3) > 0.85) {
            $json = json_decode($data[0], true);
            $html = "<table class='data-table'>";
            foreach ($json as $k => $v) $html .= "<tr><th>" . ucwords(strtolower(str_replace('_',' ',$k))) . "</th><td>$v</td></tr>";
            $html .= "</table>";
            $resp = ['type' => 'direct', 'content' => $html, 'next_question' => "Show map of " . ($json['DISTRICT_ENG'] ?? 'this area')];
        } else {
            $ctx = json_encode($data, JSON_UNESCAPED_UNICODE);
            $prompt = "CONTEXT: $ctx \n QUERY: $query \n LANG: $lang \n INST: Answer query. If Hindi needed, use Devanagari script. Keep short. Suggest 1 next question.";
            $ai = callOllama('/api/generate', ['model' => 'gemma3:4b', 'prompt' => $prompt, 'stream' => false, 'keep_alive' => -1, 'options' => ['num_predict' => 150]]);
            $resp = ['type' => 'ai', 'content' => nl2br($ai['response'] ?? 'Error'), 'next_question' => 'Ask for more details?'];
        }
    }
    $resp['time'] = round(microtime(true) - $start, 3);
    echo json_encode($resp); exit;
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Airjamaster AI - Rohit Jain</title>
    <link rel="icon" href="data:image/svg+xml,<svg xmlns=%22http://www.w3.org/2000/svg%22 viewBox=%220 0 100 100%22><text y=%22.9em%22 font-size=%2290%22>🤖</text></svg>">
    
    <link href="https://fonts.googleapis.com/icon?family=Material+Symbols+Outlined" rel="stylesheet">
    <link href="https://fonts.googleapis.com/css2?family=Noto+Sans+Devanagari:wght@400;500;700&family=Outfit:wght@300;400;500;600&display=swap" rel="stylesheet">
    
    <style>
        :root {
            /* DARK MODE (Default) */
            --bg-body: #131314;
            --bg-sidebar: #1e1f20;
            --bg-card: #282932;
            --bg-hover: #2c2d2e;
            --bg-input: #1e1f20;
            --text-main: #e3e3e3;
            --text-muted: #c4c7c5;
            --accent: #a8c7fa;
            --border-color: #444746;
            --sidebar-width-expanded: 280px;
            --sidebar-width-collapsed: 72px;
        }

        /* LIGHT MODE OVERRIDES */
        body.light-mode {
            --bg-body: #ffffff;
            --bg-sidebar: #f0f4f9;
            --bg-card: #ffffff;
            --bg-hover: #e1e5ea;
            --bg-input: #f0f4f9;
            --text-main: #1f1f1f;
            --text-muted: #444746;
            --accent: #0b57d0;
            --border-color: #e0e0e0;
        }

        body {
            margin: 0;
            font-family: 'Outfit', 'Noto Sans Devanagari', sans-serif;
            background-color: var(--bg-body);
            color: var(--text-main);
            display: flex;
            height: 100vh;
            overflow: hidden;
            transition: background-color 0.3s;
        }

        /* SIDEBAR */
        .sidebar {
            width: var(--sidebar-width-expanded);
            background-color: var(--bg-sidebar);
            display: flex; flex-direction: column; padding: 20px 12px;
            transition: width 0.3s, background-color 0.3s;
            z-index: 100; border-right: 1px solid var(--border-color);
        }
        .sidebar.collapsed { width: var(--sidebar-width-collapsed); }
        .sidebar.collapsed .logo-text, .sidebar.collapsed .new-chat-text, .sidebar.collapsed .nav-text, .sidebar.collapsed .badge-text { display: none; }
        
        .top-row { display: flex; align-items: center; justify-content: space-between; margin-bottom: 30px; padding: 0 10px; }
        .menu-btn { cursor: pointer; padding: 8px; border-radius: 50%; color: var(--text-muted); }
        .menu-btn:hover { background: var(--bg-hover); color: var(--text-main); }
        
        .logo { font-weight: 600; font-size: 1.2rem; color: var(--text-main); display: flex; align-items: center; gap: 8px; }
        .logo span { color: var(--accent); }

        .new-chat-btn {
            background-color: var(--bg-hover);
            color: var(--text-muted); border: none; padding: 12px 20px;
            border-radius: 25px; display: flex; align-items: center; gap: 12px;
            cursor: pointer; font-size: 0.9rem; margin-bottom: 20px; transition: 0.2s;
            white-space: nowrap; overflow: hidden;
        }
        .new-chat-btn:hover { background-color: var(--border-color); color: var(--text-main); }

        .nav-item {
            display: flex; align-items: center; gap: 16px; padding: 12px 16px;
            color: var(--text-muted); cursor: pointer; border-radius: 25px;
            margin-bottom: 4px; transition: 0.2s; white-space: nowrap; overflow: hidden;
        }
        .nav-item:hover { background-color: var(--bg-hover); color: var(--text-main); }
        .location-badge { font-size: 0.75rem; color: var(--text-muted); margin-top: 10px; padding-left: 16px; }

        /* MAIN CONTENT */
        .main-content { flex: 1; display: flex; flex-direction: column; position: relative; background: var(--bg-body); }
        .chat-container { flex: 1; overflow-y: auto; padding: 40px 0; display: flex; flex-direction: column; gap: 30px; width: 100%; max-width: 850px; margin: 0 auto; }

        .welcome-screen { display: flex; flex-direction: column; align-items: center; justify-content: center; height: 100%; text-align: center; padding: 20px; }
        .gradient-text {
            background: linear-gradient(90deg, #4b90ff, #ff5546);
            -webkit-background-clip: text; background-clip: text; color: transparent;
            font-size: 3rem; font-weight: 500; margin-bottom: 10px;
        }

        /* INPUT AREA */
        .input-area { padding: 20px; background-color: var(--bg-body); width: 100%; max-width: 850px; margin: 0 auto; box-sizing: border-box; }
        .input-wrapper {
            background-color: var(--bg-input); border-radius: 30px; padding: 8px 16px;
            display: flex; align-items: center; gap: 10px; border: 1px solid var(--border-color);
            transition: 0.3s;
        }
        .input-wrapper:focus-within { border-color: var(--accent); background-color: var(--bg-body); }

        .input-box { flex: 1; background: transparent; border: none; color: var(--text-main); font-size: 1rem; padding: 12px 0; font-family: inherit; }
        .input-box:focus { outline: none; }
        .icon-btn { background: none; border: none; color: var(--text-muted); cursor: pointer; padding: 10px; border-radius: 50%; display: flex; align-items: center; transition: 0.2s; }
        .icon-btn:hover { background-color: var(--bg-hover); color: var(--text-main); }
        .icon-btn.active { color: #f28b82; background: rgba(242, 139, 130, 0.1); }

        /* MESSAGES */
        .message { display: flex; gap: 16px; animation: fadeIn 0.3s ease; padding: 0 20px; }
        .user-msg { justify-content: flex-end; }
        .avatar { width: 32px; height: 32px; border-radius: 50%; display: flex; align-items: center; justify-content: center; flex-shrink: 0; }
        .ai-avatar { background: linear-gradient(135deg, #4285f4, #d96570); color: white; }
        .user-avatar { background: var(--border-color); color: var(--text-main); }

        .msg-content { max-width: 85%; line-height: 1.6; font-size: 1rem; color: var(--text-main); }
        .user-msg .msg-content { background: var(--bg-hover); padding: 12px 20px; border-radius: 18px 18px 4px 18px; }
        
        .msg-actions { display: flex; gap: 10px; margin-top: 8px; opacity: 0; transition: opacity 0.2s; }
        .message:hover .msg-actions { opacity: 1; }
        .action-icon { font-size: 18px; color: var(--text-muted); cursor: pointer; }
        .action-icon:hover { color: var(--accent); }

        /* SUGGESTION BOX (NEXT QUESTION) */
        .suggestion-box {
            margin-top: 15px;
            background: var(--bg-input);
            border: 1px solid var(--border-color);
            border-radius: 12px;
            padding: 12px 16px;
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 15px;
            animation: slideUp 0.3s ease;
        }
        .suggestion-text { font-size: 0.95rem; color: var(--accent); font-weight: 500; }
        .suggestion-actions { display: flex; gap: 8px; }
        .sug-btn {
            background: var(--bg-hover); border: none; color: var(--text-main);
            padding: 6px 12px; border-radius: 6px; cursor: pointer; font-size: 0.8rem;
            display: flex; align-items: center; gap: 5px; transition: 0.2s;
        }
        .sug-btn:hover { background: var(--border-color); }
        .sug-btn.primary { background: var(--accent); color: #fff; }
        .sug-btn.primary:hover { opacity: 0.9; }

        /* DATA TABLE */
        .data-table { width: 100%; border-collapse: collapse; margin-top: 10px; background: var(--bg-input); border-radius: 8px; overflow: hidden; font-family: 'Noto Sans Devanagari', sans-serif; }
        .data-table th, .data-table td { padding: 12px 15px; border-bottom: 1px solid var(--border-color); text-align: left; color: var(--text-main); }
        .data-table th { background: var(--bg-hover); color: var(--accent); width: 35%; }

        /* FOOTER DISCLAIMER */
        .footer-disclaimer {
            text-align: center; font-size: 0.75rem; color: var(--text-muted);
            padding: 10px 0; margin-top: 5px;
        }

        /* MODALS */
        .modal { position: fixed; top: 0; left: 0; width: 100%; height: 100%; background: rgba(0,0,0,0.8); z-index: 2000; display: none; align-items: center; justify-content: center; backdrop-filter: blur(5px); }
        .modal-box { background: var(--bg-card); padding: 30px; border-radius: 20px; width: 90%; max-width: 500px; position: relative; color: var(--text-main); box-shadow: 0 10px 30px rgba(0,0,0,0.5); }
        .close-icon { position: absolute; top: 15px; right: 15px; cursor: pointer; color: var(--text-muted); }
        .map-frame { width: 100%; height: 200px; border: 0; border-radius: 12px; margin-top: 15px; background: #eee; }
        .profile-section { display: flex; gap: 15px; align-items: center; margin-bottom: 15px; }
        .profile-pic { width: 60px; height: 60px; border-radius: 50%; background: #ddd; object-fit: cover; }
        
        select.lang-select { background: var(--bg-hover); color: var(--text-main); border: none; padding: 5px; border-radius: 4px; cursor: pointer; }
        
        @media (max-width: 768px) {
            .sidebar { position: fixed; left: -100%; height: 100%; width: 280px; }
            .sidebar.mobile-open { left: 0; box-shadow: 5px 0 20px rgba(0,0,0,0.5); }
            .sidebar.collapsed { width: 280px; }
            .input-area, .chat-container { width: 100%; max-width: 100%; }
            .overlay { position: fixed; top: 0; left: 0; width: 100%; height: 100%; background: rgba(0,0,0,0.6); z-index: 90; display: none; backdrop-filter: blur(2px); }
            .overlay.show { display: block; }
        }
        @keyframes fadeIn { from { opacity: 0; transform: translateY(10px); } to { opacity: 1; transform: translateY(0); } }
        @keyframes slideUp { from { opacity: 0; transform: translateY(10px); } to { opacity: 1; transform: translateY(0); } }
    </style>
</head>
<body>

    <div class="overlay" id="mobileOverlay" onclick="toggleSidebarMobile()"></div>

    <nav class="sidebar" id="sidebar">
        <div class="top-row">
            <div class="logo">
                <span class="material-symbols-outlined">smart_toy</span>
                <span class="logo-text">Airjamaster</span>
            </div>
            <div class="menu-btn" onclick="toggleSidebar()">
                <span class="material-symbols-outlined">menu</span>
            </div>
        </div>

        <button class="new-chat-btn" onclick="location.reload()">
            <span class="material-symbols-outlined">add</span>
            <span class="new-chat-text">New chat</span>
        </button>

        <div class="nav-item" onclick="openModal('about')">
            <span class="material-symbols-outlined">info</span>
            <span class="nav-text">About</span>
        </div>
        <div class="nav-item" onclick="openModal('settings')">
            <span class="material-symbols-outlined">settings</span>
            <span class="nav-text">Settings</span>
        </div>
        <div class="nav-item" onclick="openModal('help')">
            <span class="material-symbols-outlined">person</span>
            <span class="nav-text">Help (Rohit)</span>
        </div>

        <div class="spacer"></div>
        <div class="location-badge badge-text">Jaipur, Rajasthan</div>
    </nav>

    <div class="main-content">
        <div class="chat-container" id="chatContainer">
            <div class="welcome-screen" id="welcomeScreen">
                <div class="gradient-text">Hello, Developer</div>
                <h2 style="color: var(--text-muted); font-weight: 400;">How can I help you today?</h2>
            </div>
        </div>

        <div class="input-area">
            <div class="input-wrapper">
                <button class="icon-btn" onclick="toggleSidebarMobile()" style="display: none;" id="mobileMenuBtn">
                    <span class="material-symbols-outlined">menu</span>
                </button>
                <input type="text" class="input-box" id="userInput" placeholder="Ask about Rajasthan Data..." autocomplete="off">
                <select class="lang-select" id="langSelect">
                    <option value="English">ENG</option>
                    <option value="Hindi">HIN</option>
                </select>
                <button class="icon-btn" id="micBtn" onclick="startDictation()" title="Voice Input"><span class="material-symbols-outlined">mic</span></button>
                <button class="icon-btn" onclick="sendMessage()" title="Send"><span class="material-symbols-outlined">send</span></button>
            </div>
            <div class="footer-disclaimer">
                Rohit AI's Model can make mistakes, so double-check it.
            </div>
        </div>
    </div>

    <div id="welcomeModal" class="modal" style="display: flex;">
        <div class="modal-box" style="text-align: center;">
            <span class="material-symbols-outlined close-icon" onclick="closeModal('welcome')">close</span>
            <h2>👋 Welcome to Airjamaster</h2>
            <p>Your AI assistant for Rajasthan Government Data.</p>
            <button class="new-chat-btn" style="margin: 20px auto; width: auto;" onclick="closeModal('welcome')">Start Exploring</button>
        </div>
    </div>

    <div id="settingsModal" class="modal">
        <div class="modal-box">
            <span class="material-symbols-outlined close-icon" onclick="closeModal('settings')">close</span>
            <h3>Settings</h3>
            <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 15px;">
                <span>Theme Mode</span>
                <button class="sug-btn" onclick="toggleTheme()">Switch Light/Dark</button>
            </div>
            <p>Language: Auto/Mangal Support</p>
            <button class="new-chat-btn" style="width:100%; justify-content:center; background:#ff5546;" onclick="location.reload()">Clear Chat History</button>
        </div>
    </div>

    <div id="aboutModal" class="modal">
        <div class="modal-box">
            <span class="material-symbols-outlined close-icon" onclick="closeModal('about')">close</span>
            <h3>About AI Model</h3>
            <p><strong>Core Function:</strong> Retrieves Rajasthan Master Data (Villages, Panchayats, Banks) instantly using Vector Embeddings.</p>
            <p><strong>Tech Stack:</strong> PHP 8, MySQL (Vector Search), Ollama (Gemma 3).</p>
            <p><strong>Purpose:</strong> To help developers and officials find normalized data without scraping manually.</p>
        </div>
    </div>

    <div id="helpModal" class="modal">
        <div class="modal-box">
            <span class="material-symbols-outlined close-icon" onclick="closeModal('help')">close</span>
            <h3>Developer Contact</h3>
            <div class="profile-section">
                <img src="https://ui-avatars.com/api/?name=Rohit+Jain&background=random" class="profile-pic" alt="Rohit Jain">
                <div>
                    <h4 style="margin:0;">Rohit Jain</h4>
                    <span style="font-size: 0.9rem; color: var(--accent);">Full Stack Developer</span>
                </div>
            </div>
            <p>Email: contact@rohitjain.dev</p>
            <p>Location: Jaipur, Rajasthan</p>
            <iframe class="map-frame" src="https://www.google.com/maps/embed?pb=!1m18!1m12!1m3!1d227748.3825624477!2d75.65046970649679!3d26.88544791796718!2m3!1f0!2f0!3f0!3m2!1i1024!2i768!4f13.1!3m3!1m2!1s0x396c4adf4c57e281%3A0xce1c63a0cf22e09!2sJaipur%2C%20Rajasthan!5e0!3m2!1sen!2sin!4v1709283472611!5m2!1sen!2sin" allowfullscreen="" loading="lazy"></iframe>
        </div>
    </div>

    <script>
        const sidebar = document.getElementById('sidebar');
        const overlay = document.getElementById('mobileOverlay');
        const input = document.getElementById('userInput');
        const chatContainer = document.getElementById('chatContainer');
        const welcomeScreen = document.getElementById('welcomeScreen');
        let loadingInterval;

        // Theme Logic
        function toggleTheme() {
            document.body.classList.toggle('light-mode');
            const isLight = document.body.classList.contains('light-mode');
            localStorage.setItem('theme', isLight ? 'light' : 'dark');
        }
        if (localStorage.getItem('theme') === 'light') document.body.classList.add('light-mode');

        // Sidebar Logic
        function toggleSidebar() { window.innerWidth <= 768 ? toggleSidebarMobile() : sidebar.classList.toggle('collapsed'); }
        function toggleSidebarMobile() { sidebar.classList.toggle('mobile-open'); overlay.classList.toggle('show'); }
        window.addEventListener('resize', () => { if (window.innerWidth > 768) { document.getElementById('mobileMenuBtn').style.display='none'; } else { document.getElementById('mobileMenuBtn').style.display='block'; sidebar.classList.remove('collapsed'); } });

        // Modal Logic
        function openModal(id) { document.getElementById(id + 'Modal').style.display = 'flex'; }
        function closeModal(id) { document.getElementById(id + 'Modal').style.display = 'none'; }

        // Chat Logic
        async function sendMessage(text = null) {
            const query = text || input.value.trim();
            if (!query) return;

            welcomeScreen.style.display = 'none';
            if(!text) input.value = '';
            addMessage(query, 'user');
            
            const loadingId = addLoading();
            const formData = new FormData();
            formData.append('query', query);
            formData.append('lang', document.getElementById('langSelect').value);

            try {
                const res = await fetch(window.location.href, { method: 'POST', body: formData });
                const data = await res.json();
                
                clearInterval(loadingInterval);
                document.getElementById(loadingId).remove();
                
                addMessage(data.content, 'ai', data.time);
                
                // Add Suggestion Box if next question exists
                if (data.next_question) {
                    addSuggestion(data.next_question);
                }
                
                // Speak response
                speakText(data.content.replace(/<[^>]*>?/gm, ''));

            } catch (e) {
                clearInterval(loadingInterval);
                document.getElementById(loadingId).remove();
                addMessage("Error connecting to brain.", 'ai');
            }
        }

        function addMessage(content, sender, time = null) {
            const div = document.createElement('div');
            div.className = `message ${sender}-msg`;
            
            let actionsHtml = '';
            if (sender === 'ai') {
                actionsHtml = `
                    <div class="msg-actions">
                        <span class="material-symbols-outlined action-icon" onclick="toggleAudio(this.closest('.message').querySelector('.msg-content').innerText, this)" title="Play">volume_up</span>
                        <span class="material-symbols-outlined action-icon" onclick="copyToClipboard(this.closest('.message').querySelector('.msg-content').innerText, this)" title="Copy">content_copy</span>
                        <span style="font-size:12px; color:var(--text-muted); margin-top:3px;">${time ? '⏱ '+time+'s' : ''}</span>
                    </div>`;
            }

            const avatarHtml = sender === 'ai' ? `<div class="avatar ai-avatar"><span class="material-symbols-outlined" style="font-size:18px">smart_toy</span></div>` : `<div class="avatar user-avatar"><span class="material-symbols-outlined" style="font-size:18px">person</span></div>`;
            div.innerHTML = sender === 'ai' ? `${avatarHtml}<div style="width:100%"><div class="msg-content">${content}</div>${actionsHtml}</div>` : `<div class="msg-content">${content}</div>${avatarHtml}`;
            chatContainer.appendChild(div);
            chatContainer.scrollTop = chatContainer.scrollHeight;
        }

        // New Logic for Distinct Next Question Button
        function addSuggestion(question) {
            const div = document.createElement('div');
            div.style.paddingLeft = "48px"; // Align with text
            div.style.paddingRight = "20px";
            div.innerHTML = `
                <div class="suggestion-box">
                    <span class="suggestion-text">✨ Next: ${question}</span>
                    <div class="suggestion-actions">
                        <button class="sug-btn" onclick="copyToClipboard('${question}', this)">
                            <span class="material-symbols-outlined" style="font-size:16px">content_copy</span>
                        </button>
                        <button class="sug-btn primary" onclick="sendMessage('${question}')">
                            <span class="material-symbols-outlined" style="font-size:16px">send</span> Ask
                        </button>
                    </div>
                </div>
            `;
            chatContainer.appendChild(div);
            chatContainer.scrollTop = chatContainer.scrollHeight;
        }

        function addLoading() {
            const id = 'loader-' + Date.now();
            const div = document.createElement('div'); div.id = id; div.className = 'message ai-msg';
            div.innerHTML = `<div class="avatar ai-avatar"><span class="material-symbols-outlined" style="font-size:18px">smart_toy</span></div><div class="msg-content" style="color:#888; font-style:italic;"><span id="${id}-txt">Thinking...</span></div>`;
            chatContainer.appendChild(div); chatContainer.scrollTop = chatContainer.scrollHeight;
            
            const steps = ["Digitizing...", "Scanning DB...", "Filtering...", "Synthesizing..."];
            let i = 0;
            const txt = div.querySelector(`#${id}-txt`);
            loadingInterval = setInterval(() => { if(i < steps.length) { txt.innerText = steps[i++]; } }, 800);
            return id;
        }

        function toggleAudio(text, icon) {
            if (window.speechSynthesis.speaking) { window.speechSynthesis.cancel(); icon.innerText='volume_up'; return; }
            const u = new SpeechSynthesisUtterance(text); u.lang = document.getElementById('langSelect').value === 'Hindi'?'hi-IN':'en-US';
            u.onstart=()=>{icon.innerText='stop_circle'}; u.onend=()=>{icon.innerText='volume_up'};
            window.speechSynthesis.speak(u);
        }

        function copyToClipboard(text, btn) {
            navigator.clipboard.writeText(text);
            const original = btn.innerHTML;
            btn.innerHTML = `<span class="material-symbols-outlined" style="font-size:16px">check</span>`;
            setTimeout(() => btn.innerHTML = original, 2000);
        }

        function startDictation() {
            if (!window.webkitSpeechRecognition) return alert("Use Chrome");
            const r = new webkitSpeechRecognition(); r.lang = document.getElementById('langSelect').value === 'Hindi'?"hi-IN":"en-US";
            document.getElementById('micBtn').classList.add('active');
            r.onresult = (e) => { input.value = e.results[0][0].transcript; document.getElementById('micBtn').classList.remove('active'); sendMessage(); };
            r.start();
        }

        input.addEventListener('keypress', (e) => { if(e.key === 'Enter') sendMessage(); });
    </script>
</body>
</html>