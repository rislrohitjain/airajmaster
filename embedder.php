
<?php
require 'config.php';

set_time_limit(0);
echo "<h2>Generating Embeddings...</h2>";

// Select records that don't have embeddings yet
// We use a LEFT JOIN to find missing embeddings
$sql = "
    SELECT m.id, m.content_text 
    FROM master_data m 
    LEFT JOIN data_embeddings e ON m.id = e.master_id 
    WHERE e.id IS NULL 
    LIMIT 1000"; // Process in batches of 1000 to avoid timeouts

while (true) {
    $stmt = $pdo->query($sql);
    $rows = $stmt->fetchAll();

    if (count($rows) == 0) {
        break; // No more records to process
    }

    foreach ($rows as $row) {
        $text = $row['content_text'];
        
        // 1. Get Embedding from Ollama (using nomic-embed-text for speed)
        $response = callOllama('/api/embeddings', [
            'model' => 'nomic-embed-text:latest', 
            'prompt' => $text
        ]);

        if (isset($response['embedding'])) {
            $vector = $response['embedding'];
            $serializedVector = serialize($vector); // Store array as string

            // 2. Save to DB
            $ins = $pdo->prepare("INSERT INTO data_embeddings (master_id, embedding) VALUES (?, ?)");
            $ins->execute([$row['id'], $serializedVector]);
        }
    }
    
    echo "Processed batch of " . count($rows) . " records...<br>";
    flush();
}

echo "All embeddings generated.";
?>