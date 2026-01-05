<?php
/**
 * AIRJAMASTER AI - ULTIMATE EDITION (v3.0)
 * Features: Collapsible Sidebar, Mangal Font, Manual Audio Control, Mobile Optimized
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
    $kwd = '+' . str_replace(' ', ' +', preg_replace('/[^a-zA-Z0-9\p{L} ]/u', '', $query)); // Support Unicode keywords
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
            $ctx = json_encode($data, JSON_UNESCAPED_UNICODE); // Keep Hindi chars
            $prompt = "CONTEXT: $ctx \n QUERY: $query \n LANG: $lang \n INST: Answer query. If Hindi needed, use Devanagari script. Keep short. Suggest 1 next question.";
            $ai = callOllama('/api/generate', ['model' => 'gemma3:4b', 'prompt' => $prompt, 'stream' => false, 'keep_alive' => -1, 'options' => ['num_predict' => 150]]);
            $resp = ['type' => 'ai', 'content' => nl2br($ai['response'] ?? 'Error'), 'next_question' => 'Ask details?'];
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
    <title>Airjamaster AI - Rajasthan Data</title>
    <link rel="icon" href="data:image/svg+xml,<svg xmlns=%22http://www.w3.org/2000/svg%22 viewBox=%220 0 100 100%22><text y=%22.9em%22 font-size=%2290%22>🤖</text></svg>">
    
    <link href="https://fonts.googleapis.com/icon?family=Material+Symbols+Outlined" rel="stylesheet">
    <link href="https://fonts.googleapis.com/css2?family=Noto+Sans+Devanagari:wght@400;500;700&family=Outfit:wght@300;400;500;600&display=swap" rel="stylesheet">
    
    <style>
        :root {
            --bg-body: #131314;
            --bg-sidebar: #1e1f20;
            --bg-hover: #2c2d2e;
            --text-main: #e3e3e3;
            --text-muted: #c4c7c5;
            --accent: #a8c7fa;
            --sidebar-width-expanded: 280px;
            --sidebar-width-collapsed: 72px;
        }

        body {
            margin: 0;
            font-family: 'Outfit', 'Noto Sans Devanagari', sans-serif; /* Mangal Support */
            background-color: var(--bg-body);
            color: var(--text-main);
            display: flex;
            height: 100vh;
            overflow: hidden;
        }

        /* 1. SIDEBAR (Collapsible Desktop / Drawer Mobile) */
        .sidebar {
            width: var(--sidebar-width-expanded);
            background-color: var(--bg-sidebar);
            display: flex;
            flex-direction: column;
            padding: 20px 12px;
            transition: width 0.3s cubic-bezier(0.4, 0, 0.2, 1);
            z-index: 100;
            border-right: 1px solid #333;
        }

        /* Collapsed State (Desktop) */
        .sidebar.collapsed { width: var(--sidebar-width-collapsed); }
        .sidebar.collapsed .logo-text,
        .sidebar.collapsed .new-chat-text,
        .sidebar.collapsed .nav-text,
        .sidebar.collapsed .badge-text { display: none; }
        .sidebar.collapsed .new-chat-btn { padding: 10px; justify-content: center; border-radius: 50%; width: 40px; height: 40px; }
        
        .top-row { display: flex; align-items: center; justify-content: space-between; margin-bottom: 30px; padding: 0 10px; }
        .menu-btn { cursor: pointer; padding: 8px; border-radius: 50%; color: var(--text-muted); }
        .menu-btn:hover { background: var(--bg-hover); color: white; }
        
        .logo { font-weight: 600; font-size: 1.2rem; color: var(--text-main); display: flex; align-items: center; gap: 8px; }
        .logo span { color: var(--accent); }

        .new-chat-btn {
            background-color: #37393b;
            color: var(--text-muted);
            border: none;
            padding: 12px 20px;
            border-radius: 25px;
            display: flex;
            align-items: center;
            gap: 12px;
            cursor: pointer;
            font-size: 0.9rem;
            margin-bottom: 20px;
            transition: 0.2s;
            white-space: nowrap; overflow: hidden;
        }
        .new-chat-btn:hover { background-color: #444746; color: white; box-shadow: 0 1px 3px rgba(0,0,0,0.3); }

        .nav-item {
            display: flex; align-items: center; gap: 16px;
            padding: 12px 16px;
            color: var(--text-muted);
            cursor: pointer;
            border-radius: 25px;
            margin-bottom: 4px;
            transition: 0.2s;
            white-space: nowrap; overflow: hidden;
        }
        .nav-item:hover { background-color: var(--bg-hover); color: white; }
        .nav-item .material-symbols-outlined { font-size: 22px; }

        .spacer { flex: 1; }
        .location-badge { font-size: 0.75rem; color: #555; margin-top: 10px; padding-left: 16px; }

        /* 2. MAIN CONTENT */
        .main-content {
            flex: 1;
            display: flex;
            flex-direction: column;
            position: relative;
            background: var(--bg-body);
        }

        .chat-container {
            flex: 1;
            overflow-y: auto;
            padding: 40px 0;
            display: flex;
            flex-direction: column;
            gap: 30px;
            scroll-behavior: smooth;
            width: 100%;
            max-width: 850px;
            margin: 0 auto;
        }

        .welcome-screen {
            display: flex; flex-direction: column; align-items: center; justify-content: center;
            height: 100%; text-align: center; padding: 20px;
        }
        .gradient-text {
            background: linear-gradient(90deg, #4b90ff, #ff5546);
            -webkit-background-clip: text; background-clip: text; color: transparent;
            font-size: 3rem; font-weight: 500; margin-bottom: 10px;
        }

        /* 3. INPUT AREA */
        .input-area {
            padding: 20px;
            background-color: var(--bg-body);
            width: 100%;
            max-width: 850px;
            margin: 0 auto;
            box-sizing: border-box;
        }
        
        .input-wrapper {
            background-color: #1e1f20;
            border-radius: 30px;
            padding: 8px 16px;
            display: flex; align-items: center; gap: 10px;
            border: 1px solid #444746;
            transition: 0.3s;
        }
        .input-wrapper:focus-within { background-color: #282932; border-color: var(--accent); }

        .input-box {
            flex: 1; background: transparent; border: none; color: white;
            font-size: 1rem; padding: 12px 0; font-family: inherit;
        }
        .input-box:focus { outline: none; }

        .icon-btn {
            background: none; border: none; color: var(--text-muted);
            cursor: pointer; padding: 10px; border-radius: 50%;
            display: flex; align-items: center; transition: 0.2s;
        }
        .icon-btn:hover { background-color: rgba(255,255,255,0.1); color: white; }
        .icon-btn.active { color: #f28b82; background: rgba(242, 139, 130, 0.1); }

        /* CHAT BUBBLES */
        .message { display: flex; gap: 16px; animation: fadeIn 0.3s ease; padding: 0 20px; }
        .user-msg { justify-content: flex-end; }
        
        .avatar {
            width: 32px; height: 32px; border-radius: 50%;
            display: flex; align-items: center; justify-content: center;
            flex-shrink: 0;
        }
        .ai-avatar { background: linear-gradient(135deg, #4285f4, #d96570); color: white; }
        .user-avatar { background: #444746; color: white; }

        .msg-content {
            max-width: 85%;
            line-height: 1.6;
            font-size: 1rem;
        }
        .user-msg .msg-content {
            background: #2b2c2e; padding: 12px 20px;
            border-radius: 18px 18px 4px 18px;
        }
        
        .msg-actions {
            display: flex; gap: 10px; margin-top: 8px; opacity: 0; transition: opacity 0.2s;
        }
        .message:hover .msg-actions { opacity: 1; }
        .action-icon { font-size: 18px; color: #777; cursor: pointer; }
        .action-icon:hover { color: var(--accent); }

        /* DATA TABLE */
        .data-table {
            width: 100%; border-collapse: collapse; margin-top: 10px;
            background: #1a1a1a; border-radius: 8px; overflow: hidden;
            font-family: 'Noto Sans Devanagari', sans-serif; /* Mangal Support */
        }
        .data-table th, .data-table td { padding: 12px 15px; border-bottom: 1px solid #333; text-align: left; }
        .data-table th { background: #252627; color: var(--accent); width: 35%; }

        /* MOBILE RESPONSIVE */
        @media (max-width: 768px) {
            .sidebar { position: fixed; left: -100%; height: 100%; width: 280px; }
            .sidebar.mobile-open { left: 0; box-shadow: 5px 0 20px rgba(0,0,0,0.5); }
            .sidebar.collapsed { width: 280px; /* Don't collapse on mobile, just hide/show */ }
            
            .input-area, .chat-container { width: 100%; max-width: 100%; }
            .chat-container { padding: 20px 0; }
            
            /* Overlay for mobile */
            .overlay {
                position: fixed; top: 0; left: 0; width: 100%; height: 100%;
                background: rgba(0,0,0,0.6); z-index: 90; display: none;
                backdrop-filter: blur(2px);
            }
            .overlay.show { display: block; }
        }

        /* MODALS */
        .modal { position: fixed; top: 0; left: 0; width: 100%; height: 100%; background: rgba(0,0,0,0.8); z-index: 2000; display: none; align-items: center; justify-content: center; backdrop-filter: blur(5px); }
        .modal-box { background: #282932; padding: 30px; border-radius: 20px; width: 90%; max-width: 500px; text-align: center; position: relative; }
        .close-icon { position: absolute; top: 15px; right: 15px; cursor: pointer; color: #888; }
        
        /* Language Select */
        select.lang-select { background: #333; color: white; border: none; padding: 5px; border-radius: 4px; cursor: pointer; }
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
            <span class="material-symbols-outlined">help</span>
            <span class="nav-text">Help</span>
        </div>

        <div class="spacer"></div>
        <div class="location-badge badge-text">Jaipur, Rajasthan</div>
    </nav>

    <div class="main-content">
        <div class="chat-container" id="chatContainer">
            <div class="welcome-screen" id="welcomeScreen">
                <div class="gradient-text">Hello, Developer</div>
                <h2 style="color: #c4c7c5; font-weight: 400;">How can I help you today?</h2>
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
                    <option value="Hindi">HIN</option> </select>

                <button class="icon-btn" id="micBtn" onclick="startDictation()" title="Voice Input">
                    <span class="material-symbols-outlined">mic</span>
                </button>
                <button class="icon-btn" onclick="sendMessage()" title="Send">
                    <span class="material-symbols-outlined">send</span>
                </button>
            </div>
        </div>
    </div>

    <div id="welcomeModal" class="modal" style="display: flex;">
        <div class="modal-box">
            <span class="material-symbols-outlined close-icon" onclick="document.getElementById('welcomeModal').style.display='none'">close</span>
            <h2>👋 Welcome to Airjamaster</h2>
            <p>Your AI assistant for Rajasthan Government Data.</p>
            <button class="new-chat-btn" style="margin: 20px auto; width: auto;" onclick="document.getElementById('welcomeModal').style.display='none'">Start</button>
        </div>
    </div>

    <div id="settingsModal" class="modal">
        <div class="modal-box">
            <span class="material-symbols-outlined close-icon" onclick="document.getElementById('settingsModal').style.display='none'">close</span>
            <h3>Settings</h3>
            <p>Theme: Dark (Fixed)</p>
            <p>Language: Auto/Mangal Support</p>
            <button class="new-chat-btn" style="width:100%; justify-content:center; background:#ff5546;" onclick="location.reload()">Clear History</button>
        </div>
    </div>

    <script>
        // DOM Elements
        const sidebar = document.getElementById('sidebar');
        const overlay = document.getElementById('mobileOverlay');
        const mobileBtn = document.getElementById('mobileMenuBtn');
        const input = document.getElementById('userInput');
        const chatContainer = document.getElementById('chatContainer');
        const welcomeScreen = document.getElementById('welcomeScreen');
        let currentAudio = null; // Track audio playback

        // Responsive Sidebar Logic
        function checkWidth() {
            if (window.innerWidth <= 768) {
                mobileBtn.style.display = 'block';
                sidebar.classList.remove('collapsed'); // Reset collapsed state on mobile
            } else {
                mobileBtn.style.display = 'none';
                overlay.classList.remove('show');
                sidebar.classList.remove('mobile-open');
            }
        }
        window.addEventListener('resize', checkWidth);
        checkWidth();

        function toggleSidebar() {
            if (window.innerWidth <= 768) {
                toggleSidebarMobile();
            } else {
                sidebar.classList.toggle('collapsed');
            }
        }

        function toggleSidebarMobile() {
            sidebar.classList.toggle('mobile-open');
            overlay.classList.toggle('show');
        }

       function openModal(id) {
			const modal = document.getElementById(id + 'Modal');
			if (modal) {
				modal.style.display = 'flex';
			}
		}
        // --- AUDIO CONTROL (Manual Play/Stop) ---
        function toggleAudio(text, iconElement) {
            // If playing, stop it
            if (window.speechSynthesis.speaking) {
                window.speechSynthesis.cancel();
                iconElement.textContent = 'volume_up'; // Reset icon
                return;
            }

            // Start playing
            const utterance = new SpeechSynthesisUtterance(text.replace(/<[^>]*>?/gm, ''));
            utterance.lang = document.getElementById('langSelect').value === 'Hindi' ? 'hi-IN' : 'en-US';
            
            utterance.onstart = () => { iconElement.textContent = 'stop_circle'; };
            utterance.onend = () => { iconElement.textContent = 'volume_up'; };
            
            window.speechSynthesis.speak(utterance);
        }

        // --- CLIPBOARD ---
        function copyToClipboard(text, icon) {
            navigator.clipboard.writeText(text.replace(/<[^>]*>?/gm, ''));
            const original = icon.textContent;
            icon.textContent = 'check';
            setTimeout(() => icon.textContent = original, 2000);
        }

        // --- MESSAGING LOGIC ---
        async function sendMessage() {
		const query = input.value.trim();
		if (!query) return;

		// 1. UI Updates
		welcomeScreen.style.display = 'none';
		addMessage(query, 'user');
		input.value = '';

		// Start the "Smart Loading" animation
		const loadingId = addLoading();

		const formData = new FormData();
		formData.append('query', query);
		formData.append('lang', document.getElementById('langSelect').value);

		try {
			const res = await fetch(window.location.href, { method: 'POST', body: formData });
			const data = await res.json();
			
			// --- STOP ANIMATION HERE ---
			clearInterval(loadingInterval); // <--- CRITICAL LINE
			document.getElementById(loadingId).remove();

			// Show Answer
			addMessage(data.content, 'ai', data.time);
			
			// (Optional) Handle suggestions...

		} catch (e) {
			clearInterval(loadingInterval); // Stop on error too
			document.getElementById(loadingId).remove();
			addMessage("Error connecting to brain.", 'ai');
		}
	}

        function addMessage(content, sender, time = null) {
            const div = document.createElement('div');
            div.className = `message ${sender}-msg`;
            
            // Build Actions for AI messages (Play, Copy)
            let actionsHtml = '';
            if (sender === 'ai') {
                // We use .innerText retrieval in onclick to avoid quote escaping issues completely
                actionsHtml = `
                    <div class="msg-actions">
                        <span class="material-symbols-outlined action-icon" onclick="toggleAudio(this.closest('.message').querySelector('.msg-content').innerText, this)" title="Play">volume_up</span>
                        <span class="material-symbols-outlined action-icon" onclick="copyToClipboard(this.closest('.message').querySelector('.msg-content').innerText, this)" title="Copy">content_copy</span>
                        <span style="font-size:12px; color:#666; margin-top:3px;">
                            ${time ? '⏱ ' + time + 's' : ''} 
                        </span>
                    </div>`;
            }

            const avatarHtml = sender === 'ai' 
                ? `<div class="avatar ai-avatar"><span class="material-symbols-outlined" style="font-size:18px">smart_toy</span></div>` 
                : `<div class="avatar user-avatar"><span class="material-symbols-outlined" style="font-size:18px">person</span></div>`;

            // HTML Structure
            div.innerHTML = sender === 'ai' 
                ? `${avatarHtml}<div style="width:100%"><div class="msg-content">${content}</div>${actionsHtml}</div>`
                : `<div class="msg-content">${content}</div>${avatarHtml}`;
            
            chatContainer.appendChild(div);
            chatContainer.scrollTop = chatContainer.scrollHeight;
        }

        // Global variable to store the timer so we can stop it later
		let loadingInterval; 

		function addLoading() {
			const id = 'loader-' + Date.now();
			const div = document.createElement('div');
			div.id = id;
			div.className = 'message ai-msg';
			
			// Initial State
			div.innerHTML = `
				<div class="avatar ai-avatar"><span class="material-symbols-outlined" style="font-size:18px">smart_toy</span></div>
				<div class="msg-content" style="color:#888; font-style:italic;">
					<span id="${id}-text">Analyzing query...</span>
				</div>
			`;
			
			chatContainer.appendChild(div);
			chatContainer.scrollTop = chatContainer.scrollHeight;

			// --- SMART STATUS UPDATES ---
			const steps = [
				"Digitizing query (Vector Embedding)...",  // Step 1
				"Scanning Rajasthan Master Database...",   // Step 2
				"Comparing 40,000+ records...",            // Step 3
				"Filtering relevant matches...",           // Step 4
				"Synthesizing answer with Gemma..."        // Step 5 (Only if slow)
			];

			let stepIndex = 0;
			const statusText = div.querySelector(`#${id}-text`);

			loadingInterval = setInterval(() => {
				if (stepIndex < steps.length) {
					// Fade out, change text, fade in
					statusText.style.opacity = 0.5;
					setTimeout(() => {
						statusText.innerText = steps[stepIndex];
						statusText.style.opacity = 1;
						stepIndex++;
					}, 200);
				}
			}, 800); // Update every 800ms

			return id;
		}

        // --- VOICE INPUT ---
        function startDictation() {
            if (!window.webkitSpeechRecognition) return alert("Use Chrome/Edge for Voice");
            const r = new webkitSpeechRecognition();
            r.lang = document.getElementById('langSelect').value === 'Hindi' ? "hi-IN" : "en-US";
            document.getElementById('micBtn').classList.add('active');
            r.onresult = (e) => { input.value = e.results[0][0].transcript; document.getElementById('micBtn').classList.remove('active'); sendMessage(); };
            r.onerror = () => { document.getElementById('micBtn').classList.remove('active'); };
            r.start();
        }

        input.addEventListener('keypress', (e) => { if(e.key === 'Enter') sendMessage(); });
    </script>
</body>
</html>