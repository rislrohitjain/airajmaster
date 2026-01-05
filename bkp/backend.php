 <?php
// backend.php
header('Content-Type: application/json');
require 'config.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    echo json_encode(['status' => 'error', 'message' => 'Invalid Request']);
    exit;
}

$userQuery = trim($_POST['query'] ?? '');
if (empty($userQuery)) {
    echo json_encode(['status' => 'error', 'message' => 'Query cannot be empty']);
    exit;
}

$startTime = microtime(true);

// ---------------------------------------------------------
// STEP 1: Generate Embedding (Required for Math)
// ---------------------------------------------------------
$embResponse = callOllama('/api/embeddings', [
    'model' => 'nomic-embed-text',
    'prompt' => $userQuery,
    'keep_alive' => -1 // LOW RESOURCE: Keeps model in RAM
]);

if (!isset($embResponse['embedding'])) {
    echo json_encode(['status' => 'error', 'message' => 'AI Engine Offline']);
    exit;
}
$queryVector = $embResponse['embedding'];

// ---------------------------------------------------------
// STEP 2: MySQL Pre-Filter (Low CPU Usage Strategy)
// ---------------------------------------------------------
// Reduces calculations from 100k to ~50 rows
$searchTerms = preg_replace('/[^a-zA-Z0-9 ]/', '', $userQuery);
$keywords = '+' . str_replace(' ', ' +', $searchTerms);

$sql = "SELECT e.master_id, e.embedding 
        FROM data_embeddings e
        JOIN master_data m ON e.master_id = m.id 
        WHERE MATCH(m.content_text) AGAINST(:keywords IN BOOLEAN MODE)
        LIMIT 100";

$stmt = $pdo->prepare($sql);
$stmt->execute(['keywords' => $keywords]);
$candidates = $stmt->fetchAll();

// Fallback if no keywords found
if (count($candidates) < 3) {
    $stmt = $pdo->query("SELECT master_id, embedding FROM data_embeddings LIMIT 1000");
    $candidates = $stmt->fetchAll();
}

// ---------------------------------------------------------
// STEP 3: Vector Math (Cosine Similarity)
// ---------------------------------------------------------
$results = [];
$normA = 0;
foreach ($queryVector as $val) $normA += $val * $val;
$sqrtNormA = sqrt($normA);

foreach ($candidates as $row) {
    $dbVector = unserialize($row['embedding']);
    $dotProduct = 0;
    $normB = 0;
    
    // Fast loop
    foreach ($queryVector as $i => $val) {
        $dotProduct += $val * $dbVector[$i];
        $normB += $dbVector[$i] * $dbVector[$i];
    }
    
    if ($normB > 0) {
        $similarity = $dotProduct / ($sqrtNormA * sqrt($normB));
        if ($similarity > 0.38) {
            $results[$row['master_id']] = $similarity;
        }
    }
}

arsort($results);
$topMatches = array_slice($results, 0, 3, true);

// ---------------------------------------------------------
// STEP 4: Decision Engine (Hybrid)
// ---------------------------------------------------------
$responsePayload = [
    'status' => 'success',
    'time' => 0,
    'type' => 'unknown',
    'content' => ''
];

if (!empty($topMatches)) {
    $bestScore = reset($topMatches);
    $ids = implode(',', array_keys($topMatches));
    
    $dataStmt = $pdo->query("SELECT raw_json FROM master_data WHERE id IN ($ids) ORDER BY FIELD(id, $ids)");
    $rowsData = $dataStmt->fetchAll(PDO::FETCH_COLUMN);

    // === PATH A: DIRECT HIT (FASTEST) ===
    if ($bestScore > 0.82) {
        $jsonData = json_decode($rowsData[0], true);
        
        $tableHtml = "<div class='badge direct'>⚡ High Confidence Match (" . round($bestScore*100) . "%)</div>";
        $tableHtml .= "<table class='modern-table'>";
        foreach ($jsonData as $k => $v) {
            $keyName = ucwords(strtolower(str_replace('_', ' ', $k)));
            $tableHtml .= "<tr><th>{$keyName}</th><td>{$v}</td></tr>";
        }
        $tableHtml .= "</table>";
        
        $responsePayload['type'] = 'direct';
        $responsePayload['content'] = $tableHtml;
        
    } else {
        // === PATH B: AI GENERATION (SMARTER) ===
        $contextString = json_encode($rowsData, JSON_PRETTY_PRINT);
        
        $prompt = "CONTEXT: $contextString \n USER QUERY: $userQuery \n INSTRUCTION: Answer strictly based on context. Keep it short.";
        
        $genResponse = callOllama('/api/generate', [
            'model' => 'gemma3:4b',
            'prompt' => $prompt,
            'stream' => false,
            'keep_alive' => -1,
            'options' => ['num_ctx' => 2048, 'num_predict' => 100]
        ]);
        
        $responsePayload['type'] = 'ai';
        $responsePayload['content'] = nl2br(htmlspecialchars($genResponse['response'] ?? 'AI Error'));
    }
} else {
    $responsePayload['content'] = "Sorry, I couldn't find any data matching that query.";
}

$responsePayload['time'] = round(microtime(true) - $startTime, 3);
echo json_encode($responsePayload);
?>