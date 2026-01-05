<?php 

$host = 'localhost'; $db = 'airajmaster'; $user = 'root'; $pass = '';

	try {
		$pdo = new PDO("mysql:host=$host;dbname=$db;charset=utf8mb4", $user, $pass, [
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
	$res = curl_exec($ch); curl_close($ch);
	return json_decode($res, true);
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['query'])) {
    header('Content-Type: application/json');
    $query = trim($_POST['query']);
    $lang  = $_POST['lang'] ?? 'English';
    $start = microtime(true);
    
    // 1. Embedding
    $emb = callOllama('/api/embeddings', ['model' => 'nomic-embed-text', 'prompt' => $query, 'keep_alive' => -1]);
    if (!isset($emb['embedding'])) { 
        echo json_encode(['type' => 'error', 'content' => 'AI Offline']); 
        exit; 
    }
    $qVec = $emb['embedding'];

    // 2. Initial Filter (Full-text search)
    $kwd = '+' . str_replace(' ', ' +', preg_replace('/[^a-zA-Z0-9\p{L} ]/u', '', $query));
    $stmt = $pdo->prepare("SELECT e.master_id, e.embedding FROM data_embeddings e 
                           JOIN master_data m ON e.master_id = m.id 
                           WHERE MATCH(m.content_text) AGAINST(:k IN BOOLEAN MODE) LIMIT 100");
    $stmt->execute(['k' => $kwd]);
    $rows = $stmt->fetchAll();

    // Fallback: If text search finds nothing, grab a larger pool for vector comparison
    if (count($rows) < 3) {
        $rows = $pdo->query("SELECT master_id, embedding FROM data_embeddings LIMIT 1000")->fetchAll();
    }

    // 3. Math (Cosine Similarity)
    $res = []; 
    $nA = 0; 
    foreach ($qVec as $v) $nA += $v * $v; 
    $sA = sqrt($nA);

    if ($sA > 0) {
        foreach ($rows as $r) {
            // Unserialize vector stored in DB
            $dB = @unserialize($r['embedding']);
            if (!is_array($dB)) continue;

            $dot = 0; $nB = 0;
            foreach ($qVec as $i => $v) { 
                $valB = $dB[$i] ?? 0;
                $dot += $v * $valB; 
                $nB += $valB * $valB; 
            }
            
            if ($nB > 0) { 
                $sim = $dot / ($sA * sqrt($nB)); 
                if ($sim > 0.38) $res[$r['master_id']] = $sim; 
            }
        }
    }
    
    arsort($res); 
    $topHits = array_slice($res, 0, 10, true);

    // 4. Response Logic
    if (empty($topHits)) {
        echo json_encode(['type' => 'ai', 'content' => 'No relevant data found.']);
        exit;
    }

    $ids = implode(',', array_keys($topHits));
    $dataRows = $pdo->query("SELECT id, raw_json FROM master_data WHERE id IN ($ids) ORDER BY FIELD(id, $ids)")->fetchAll();
    // echo "<pre>";print_r($topHits);die;
	
    // Check for Direct Hit (> 0.85 similarity)
    if (reset($topHits) > 0.50) { //0.85
        $json = json_decode($dataRows[0]['raw_json'], true);
		// echo "<pre>";print_r($json);die;
		
        $html = renderDataTable($json); // Helper function for cleaner code
        $resp = [
            'type' => 'direct', 
            'content' => $html, 
            'next_question' => "Show map of " . ($json['DISTRICT_ENG'] ?? 'this area')
        ];
    } else {
        // AI Synthesis Hit
		// echo "<pre>";print_r($dataRows);die;
        $contextStrings = array_column($dataRows, 'raw_json');
		
        $ctx = json_encode($contextStrings, JSON_UNESCAPED_UNICODE);
		// echo "<pre>";print_r($ctx);die;
        
       
		// $prompt = "Context: $ctx\nQ: $query\nLang: $lang\nRule: Short, end '###' + 1 follow-up.";

		// $ai = callOllama('/api/generate', [
			// 'model' => 'gemma3:4b',
			// 'prompt' => $prompt, 
			// 'stream' => false, 
			// 'options' => [
				// 'num_predict' => 40,      // Even lower limit to force brevity
				// 'temperature' => 0.1,     // Lower temp makes the model more "decisive" and faster
				// 'top_k' => 10,            // Narrower search window for faster token selection
				// 'num_thread' => 8,        // Match this to your physical CPU cores
				// 'num_ctx' => 1024         // Reducing context window size saves massive RAM/time
			// ]
		// ]); 
		
		
		 // Prompt को थोड़ा और सख्त किया गया है ताकि '###' अंत में ही आए
		$prompt = "Context: $ctx\nQ: $query\nLang: $lang\nRule: Answer strictly in one sentence. End with '###' then ask 1 follow-up question.";

		$ai = callOllama('/api/generate', [
			'model' => 'llama3.2:1b',
			'prompt' => $prompt, 
			'stream' => false, 
			'options' => [
				'num_predict' => 80,       // 50 से थोड़ा बढ़ाया ताकि जवाब कटे नहीं
				'temperature' => 0.1,
				'top_k' => 20,
				'num_thread' => 4,
				'num_ctx' => 2048,
				'num_batch' => 128,
				'low_vram' => true
			]
		]);

		// 1. Check if AI response exists
		$fullText = $ai['response'] ?? '';

		if (empty(trim($fullText))) {
			$resp = [
				'type' => 'ai', 
				'content' => 'System is busy, please try again.', 
				'next_question' => 'Should I try again?'
			];
		} else {
			// 2. Split response by separator
			$parts = explode('###', $fullText);

			// 3. Clean and Validate parts
			$content = trim($parts[0] ?? 'No answer provided.');
			$nextQ = trim($parts[1] ?? '');

			// 4. Fallback if index 0 is empty (if AI started with ###)
			if ($content === "" && !empty($nextQ)) {
				$content = $nextQ;
				$nextQ = "Do you have more questions?";
			}

			$resp = [
				'type' => 'ai', 
				'content' => nl2br($content), 
				'next_question' => $nextQ
			];
		}

    }

    $resp['time'] = round(microtime(true) - $start, 3);
    echo json_encode($resp);exit;
}

/**
 * Helper to render the table
 */
function renderDataTable($json) {
	
    $html = "<table class='data-table'>";
    foreach ($json as $k => $v) {
		// echo "<pre>";print_r($v['Value']);die;
		$value = $v['Value'];
        $cleanVal = htmlspecialchars($value);
        $label = ucwords(strtolower(str_replace('_',' ',$k)));
        $html .= "<tr><th>$label</th><td class='val-cell'><span>$cleanVal</span></td></tr>";
    }
    return $html . "</table>";
}
?>