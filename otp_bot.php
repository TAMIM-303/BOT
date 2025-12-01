<?php
/**
 * OTP Bot - PHP Version
 * Monitors API endpoint and forwards messages to Telegram group
 */

// Configuration
define("API_URL", "http://147.135.212.197/crapi/had/viewstats?token=RVJRRTRSQnlakFNGdmNXXmWSl11BglJyhoWUin54klJ0l5d&dt1=2024-03-16%2011:00:00&dt2=2026-03-18%20%2010:00:00&records=200" );
define("TELEGRAM_BOT_TOKEN", "8251538835:AAGgG4zM6IijPCW2o9mcvBdCoXkZ_WLPzBQ");
define("TELEGRAM_CHAT_IDS", ["-1002751494377"]); // Use an array for multiple chat IDs
define("SQLITE_DB_FILE", "otp_deduplication.db");
define("LOG_FILE", "otp_bot.log");

/**
 * Log a message with timestamp
 */
function logMessage($level, $message) {
    $timestamp = date("Y-m-d H:i:s");
    $logEntry = "[$timestamp] [$level] $message" . PHP_EOL;
    file_put_contents(LOG_FILE, $logEntry, FILE_APPEND | LOCK_EX);
    echo $logEntry; // Also output to console
}

/**
 * Initialize SQLite database connection and create table if not exists
 */
function getDbConnection() {
    try {
        $db = new PDO("sqlite:" . SQLITE_DB_FILE);
        $db->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
        $db->exec("CREATE TABLE IF NOT EXISTS processed_otps (id TEXT PRIMARY KEY)");
        logMessage("INFO", "SQLite database connected and table checked/created.");
        return $db;
    } catch (PDOException $e) {
        logMessage("ERROR", "SQLite connection or table creation error: " . $e->getMessage());
        return null;
    }
}

/**
 * Check if a message ID has been processed
 */
function isProcessed($db, $messageId) {
    try {
        $stmt = $db->prepare("SELECT COUNT(*) FROM processed_otps WHERE id = ?");
        $stmt->execute([$messageId]);
        return $stmt->fetchColumn() > 0;
    } catch (PDOException $e) {
        logMessage("ERROR", "SQLite check error for ID $messageId: " . $e->getMessage());
        return false;
    }
}

/**
 * Add a message ID to processed list
 */
function addProcessedId($db, $messageId) {
    try {
        $stmt = $db->prepare("INSERT OR IGNORE INTO processed_otps (id) VALUES (?)");
        $stmt->execute([$messageId]);
        // Check if a row was actually inserted (not ignored)
        return $stmt->rowCount() > 0;
    } catch (PDOException $e) {
        logMessage("ERROR", "SQLite insert error for ID $messageId: " . $e->getMessage());
        return false;
    }
}

/**
 * Fetch data from the API endpoint
 */
function fetchApiData($apiUrl) {
    $ch = curl_init();
    curl_setopt($ch, CURLOPT_URL, $apiUrl);
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($ch, CURLOPT_TIMEOUT, 10);
    curl_setopt($ch, CURLOPT_FOLLOWLOCATION, true);
    curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, false);
    
    $response = curl_exec($ch);
    $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE );
    $error = curl_error($ch);
    curl_close($ch);
    
    if ($error) {
        logMessage("ERROR", "cURL error: $error");
        return null;
    }
    
    if ($httpCode >= 200 && $httpCode < 300 ) {
        $data = json_decode($response, true);
        if (json_last_error() === JSON_ERROR_NONE) {
            return $data;
        } else {
            logMessage("ERROR", "Error parsing JSON response: " . json_last_error_msg());
            return null;
        }
    } else {
        logMessage("ERROR", "HTTP error: $httpCode" );
        return null;
    }
}

/**
 * Send message to Telegram group
 */
function sendTelegramMessage($botToken, $chatId, $message) {
    $telegramApiUrl = "https://api.telegram.org/bot$botToken/sendMessage";
    
    $inlineKeyboard = [
        [
            ["text" => "Developed By", "url" => "https://t.me/Unknown_Father"],
            ["text" => "Number Group", "url" => "https://t.me/SYCLONE_VIP_NUMBER"]
        ]
    ];

    $data = [
        "chat_id" => $chatId,
        "text" => $message,
        "parse_mode" => "HTML",
        "reply_markup" => json_encode(["inline_keyboard" => $inlineKeyboard] )
    ];
    
    $ch = curl_init();
    curl_setopt($ch, CURLOPT_URL, $telegramApiUrl);
    curl_setopt($ch, CURLOPT_POST, true);
    curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($data));
    curl_setopt($ch, CURLOPT_HTTPHEADER, [
        "Content-Type: application/json"
    ]);
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($ch, CURLOPT_TIMEOUT, 10);
    curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, false);
    
    $response = curl_exec($ch);
    $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE );
    $error = curl_error($ch);
    curl_close($ch);
    
    if ($error) {
        logMessage("ERROR", "Telegram cURL error for chat ID $chatId: $error");
        return false;
    }
    
    if ($httpCode >= 200 && $httpCode < 300 ) {
        logMessage("INFO", "Message sent to Telegram chat ID $chatId: " . substr($message, 0, 50) . "...");
        return true;
    } else {
        $responseData = json_decode($response, true);
        $errorDescription = isset($responseData["description"]) ? $responseData["description"] : "Unknown error";
        logMessage("ERROR", "Telegram API error ($httpCode ) for chat ID $chatId: $errorDescription");
        return false;
    }
}

/**
 * Format the API data into a readable message
 */
function formatMessage($dataItem) {
    $dt = isset($dataItem["dt"]) ? $dataItem["dt"] : "Unknown time";
    $num = isset($dataItem["num"]) ? $dataItem["num"] : "Unknown number";
    $cl1 = isset($dataItem["cl1"]) ? $dataItem["cl1"] : "Unknown service";
    $message = isset($dataItem["message"]) ? $dataItem["message"] : "No message";
    $payout = isset($dataItem["payout"]) ? $dataItem["payout"] : "Unknown payout";

    // Extract OTP and App from message if possible, otherwise use placeholders
    $otp = "N/A";
    $app = "Unknown App";

    // Attempt to extract OTP (simple regex for 4-6 digits)
    if (preg_match("/\b(\d{4,6})\b/", $message, $matches)) {
        $otp = $matches[1];
    }

    // Attempt to extract App name (very basic, might need refinement)
    if (preg_match("/from\s+([a-zA-Z0-9]+)/i", $message, $matches)) {
        $app = $matches[1];
    } elseif (preg_match("/([a-zA-Z0-9]+)\s+confirmation/i", $message, $matches)) {
        $app = $matches[1];
    } elseif (preg_match("/([a-zA-Z0-9]+)\s+OTP/i", $message, $matches)) {
        $app = $matches[1];
    }

    $formattedMessage = "✉️ <b>New OTP Received!</b>\n\n";
    $formattedMessage .= "⏰ <b>Time:</b> " . date("Y-m-d H:i:s", strtotime($dt)) . "\n";
    $formattedMessage .= "🌐 <b>Number:</b> $num\n";
    $formattedMessage .= "📲 <b>App:</b> $app\n";
    $formattedMessage .= "🔑 <b>OTP:</b> $otp\n";
    $formattedMessage .= "📝 <b>Message:</b>\n";
    $formattedMessage .= "<pre>" . htmlspecialchars($message) . "</pre>\n\n"; // Use <pre> for message to preserve formatting
    $formattedMessage .= "⚡️ <b>Stay alert for more OTPs!</b>\n\n";
    
    return $formattedMessage;
}

/**
 * Create a unique ID for each message to avoid duplicates.
 * This ID is based on the phone number and the full message content.
 */
function createMessageId($dataItem ) {
    $num = isset($dataItem["num"]) ? $dataItem["num"] : "";
    $message = isset($dataItem["message"]) ? $dataItem["message"] : "";
    return md5($num . "_" . $message);
}

/**
 * Process new messages from API and send to Telegram
 */
function processNewMessages($apiData) {
    $db = getDbConnection();
    if (!$db) {
        logMessage("ERROR", "Could not connect to database. Aborting OTP processing.");
        return;
    }

    if (!$apiData || !isset($apiData["status"]) || $apiData["status"] !== "success") {
        logMessage("WARNING", "API returned unsuccessful status or no data");
        return;
    }
    
    $dataList = isset($apiData["data"]) ? $apiData["data"] : [];
    if (empty($dataList)) {
        logMessage("INFO", "No data found in API response");
        return;
    }
    
    $newMessagesSent = 0;
    
    foreach ($dataList as $item) {
        $messageId = createMessageId($item);
        $num = isset($item["num"]) ? $item["num"] : "Unknown number";

        // Check if already processed before attempting to add/send
        if (isProcessed($db, $messageId)) {
            logMessage("INFO", "Duplicate OTP detected and skipped for $num");
        } else {
            // If not processed, add it and then send
            if (addProcessedId($db, $messageId)) {
                $formattedMessage = formatMessage($item);
                foreach (TELEGRAM_CHAT_IDS as $chatId) {
                    if (sendTelegramMessage(TELEGRAM_BOT_TOKEN, $chatId, $formattedMessage)) {
                        $newMessagesSent++;
                    } else {
                        logMessage("WARNING", "Failed to send message to Telegram chat ID $chatId for OTP from $num");
                    }
                }
            } else {
                logMessage("ERROR", "Failed to add message ID $messageId to database for $num. Skipping send.");
            }
        }
    }
    
    if ($newMessagesSent > 0) {
        logMessage("INFO", "Processed and sent $newMessagesSent new unique messages.");
    } else {
        logMessage("INFO", "No new unique messages to process.");
    }
}

/**
 * Main function to process OTPs
 */
function processOtpsOnce() {
    logMessage("INFO", "Processing OTPs...");
    try {
        $apiData = fetchApiData(API_URL);
        if ($apiData) {
            processNewMessages($apiData);
        }
    } catch (Exception $e) {
        logMessage("ERROR", "Unexpected error during OTP processing: " . $e->getMessage());
    }
}

// Handle web triggering
if (isset($_GET["action"]) && $_GET["action"] === "trigger") {
    processOtpsOnce();
} else if (php_sapi_name() === "cli") {
    // Handle command line arguments for testing or single execution
    if ($argc > 1) {
        switch ($argv[1]) {
            case "test":
                echo "Testing Telegram bot connection...\n";
                echo "Bot Token: " . TELEGRAM_BOT_TOKEN . "\n";
                echo "Chat IDs: " . implode(", ", TELEGRAM_CHAT_IDS) . "\n\n";
                
                echo "1. Testing bot info...\n";
                if (testBotInfo()) {
                    echo "✓ Bot token is valid\n";
                } else {
                    echo "✗ Bot token is invalid\n";
                }
                
                echo "\n2. Testing send message...\n";
                foreach (TELEGRAM_CHAT_IDS as $chatId) {
                    echo "Attempting to send to chat ID: $chatId\n";
                    testSendMessage($chatId);
                }
                break;
                
            case "run_once":
                processOtpsOnce();
                break;
                
            default:
                echo "Usage: php otp_bot.php [test|run_once]\n";
                break;
        }
    }
} else {
    logMessage("INFO", "otp_bot.php accessed directly without 'action=trigger'. No action taken. Intended for web triggering.");
}

// Helper functions for CLI testing (can be removed in production if not needed)
function testBotInfo() {
    $url = "https://api.telegram.org/bot" . TELEGRAM_BOT_TOKEN . "/getMe";
    $ch = curl_init( );
    curl_setopt($ch, CURLOPT_URL, $url);
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    curl_setopt($ch, CURLOPT_TIMEOUT, 10);
    curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, false);
    $response = curl_exec($ch);
    $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE );
    curl_close($ch);
    echo "Bot info status: $httpCode\n";
    echo "Bot info response: $response\n";
    return $httpCode === 200;
}

function testSendMessage($chatId ) {
    $testMessage = "Test message from OTP bot (PHP version) to chat ID $chatId";
    $result = sendTelegramMessage(TELEGRAM_BOT_TOKEN, $chatId, $testMessage);
    if ($result) {
        echo "✓ Message sent successfully to chat ID $chatId\n";
    } else {
        echo "✗ Failed to send message to chat ID $chatId\n";
    }
    return $result;
}

?>
