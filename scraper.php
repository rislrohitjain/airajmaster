<?php
// scraper.php
echo "Pl. remove die at line 3";die;
require 'config.php';
set_time_limit(0);

// ================== GLOBAL LIMIT CONFIG ==================
// define('MAX_ROWS_PER_URL', 100);     
define('MAX_ROWS_PER_URL', 200000); // infinite mode
// ========================================================

// 1. COOKIE FILE
$cookieFile = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'raj_cookies.txt';
if (file_exists($cookieFile)) unlink($cookieFile);

// 2. TARGETS
$targets = [
    "DIVISION" => [
        "init_url" => "https://rajmasters.rajasthan.gov.in/Home/List?master=DIVISION%20RAJASTHAN",
        "search_name" => "DIVISION_ENG",
        "category" => "DIVISION"
    ],
    "POLICE_STATION" => [
        "init_url" => "https://rajmasters.rajasthan.gov.in/Home/List?master=POLICE%20STATION",
        "search_name" => "POLICE_STATION_ENG",
        "category" => "POLICE_STATION"
    ],
    "VILLAGE" => [
        "init_url" => "https://rajmasters.rajasthan.gov.in/Home/List?master=VILLAGE%20RAJASTHAN",
        "search_name" => "VILLAGE_ENG",
        "category" => "VILLAGE"
    ],
    "GRAM_PANCHAYAT" => [
        "init_url" => "https://rajmasters.rajasthan.gov.in/Home/List?master=GRAM%20PANCHAYAT%20RAJASTHAN",
        "search_name" => "GP_ENG",
        "category" => "GRAM_PANCHAYAT"
    ],
    
    "VILLAGE_WISE_POPULATION" => [
        "init_url" => "https://rajmasters.rajasthan.gov.in/Home/List?master=VILLAGE%20WISE%20POPULATION",
        "search_name" => "VILLAGE_POP_ENG",
        "category" => "VILLAGE_WISE_POPULATION"
    ],
    "WARD" => [
        "init_url" => "https://rajmasters.rajasthan.gov.in/Home/List?master=WARD%20RAJASTHAN",
        "search_name" => "WARD_ENG",
        "category" => "WARD"
    ],
    "PINCODE" => [
        "init_url" => "https://rajmasters.rajasthan.gov.in/Home/List?master=PINCODE%20RAJASTHAN",
        "search_name" => "PINCODE",
        "category" => "PINCODE"
    ],
	
	// "BANK" => [
        // "init_url" => "https://rajmasters.rajasthan.gov.in/Home/List?master=BANK%20BRANCH%20INDIA",
        // "search_name" => "BANK_ENG",
        // "category" => "BANK"
    // ],
];

// 3. REQUEST FUNCTION
function makeRequest($url, $method, $postData, $cookieFile, $referer = "")
{
    $ch = curl_init($url);
    $headers = [
        "User-Agent: Mozilla/5.0",
        "Accept: application/json, text/javascript, */*; q=0.01",
        "X-Requested-With: XMLHttpRequest",
        "Origin: https://rajmasters.rajasthan.gov.in"
    ];
    if ($referer) $headers[] = "Referer: $referer";

    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_FOLLOWLOCATION => true,
        CURLOPT_SSL_VERIFYPEER => false,
        CURLOPT_COOKIEJAR => $cookieFile,
        CURLOPT_COOKIEFILE => $cookieFile,
        CURLOPT_HTTPHEADER => $headers
    ]);

    if ($method === 'POST') {
        $json = json_encode($postData);
        curl_setopt($ch, CURLOPT_POST, true);
        curl_setopt($ch, CURLOPT_POSTFIELDS, $json);
        curl_setopt($ch, CURLOPT_HTTPHEADER, array_merge($headers, [
            "Content-Type: application/json",
            "Content-Length: " . strlen($json)
        ]));
    }

    $response = curl_exec($ch);
    if (curl_errno($ch)) {
        echo "<div style='color:red'>Curl Error: " . curl_error($ch) . "</div>";
    }
    curl_close($ch);
    return $response;
}

// --------------------------------------------------------

echo "<h2>Starting Scraper</h2>";
echo "<strong>Limit per URL:</strong> " . MAX_ROWS_PER_URL . "<hr>";

foreach ($targets as $config) {

    echo "<h3>Processing: {$config['category']}</h3>";

    // PER URL COUNTER
    $savedForThisUrl = 0;

    // INIT SESSION
    makeRequest($config['init_url'], 'GET', [], $cookieFile);
    usleep(500000);

    $page = 1;
    $hasMore = true;
    $apiUrl = "https://rajmasters.rajasthan.gov.in/Home/ListData";

    while ($hasMore) {

        $payload = [
            "DivisionId" => "", "DistrictId" => "0", "TehsilId" => "0",
            "BlockId" => "0", "GpId" => "0", "CityTypeId" => "0",
            "CityId" => "0", "PD_Id" => "0", "RangeId" => "0",
            "CircleId" => "0", "searchText" => "", "CasteCategoryId" => "0",
            "BankId" => "0",
            "searchName" => $config['search_name'],
            "Size" => 500,
            "Page" => $page
        ];

        $response = makeRequest($apiUrl, 'POST', $payload, $cookieFile, $config['init_url']);
        $data = json_decode($response, true);
        $rows = $data['data'] ?? [];

        if (empty($rows)) break;

        $count = 0;
        $stopAll = false;

        try {
            $pdo->beginTransaction();

            foreach ($rows as $row) {

                if ($savedForThisUrl >= MAX_ROWS_PER_URL) {
                    $stopAll = true;
                    break;
                }

                $flat = [];
                array_walk_recursive($row, function ($v) use (&$flat) {
                    $flat[] = $v;
                });

                $stmt = $pdo->prepare("
                    INSERT INTO master_data (source_url, category, content_text, raw_json)
                    VALUES (?, ?, ?, ?)
                ");

                $stmt->execute([
                    $config['init_url'],
                    $config['category'],
                    implode(' ', $flat),
                    json_encode($row, JSON_UNESCAPED_UNICODE)
                ]);

                $savedForThisUrl++;
                $count++;
            }

            $pdo->commit();

        } catch (Exception $e) {
            $pdo->rollBack();
            echo "<div style='color:red'>DB Error: {$e->getMessage()}</div>";
            break;
        }

        echo "Saved $count | URL Total: $savedForThisUrl / " . MAX_ROWS_PER_URL . "<br>";

        if ($stopAll) break;

        $page++;
        flush();
    }

    echo "<hr>";
}

echo "<h3>Done.</h3>";
