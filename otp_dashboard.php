<?php
// Configuration for the dashboard
$logFile = 'otp_bot.log';
$dbFile = 'otp_deduplication.db';

// Function to read the last N lines of a file
function tailFile($filepath, $lines = 50) {
    if (!file_exists($filepath)) {
        return "Log file not found.";
    }
    $handle = fopen($filepath, "r");
    if (!$handle) {
        return "Could not open log file.";
    }
    $buffer = [];
    $pos = -1;
    $i = 0;
    while (fseek($handle, $pos, SEEK_END) === 0) {
        $char = fgetc($handle);
        if ($char === "\n") {
            $i++;
        }
        if ($char !== false) {
            array_unshift($buffer, $char);
        }
        if ($i >= $lines && $char === "\n") {
            break;
        }
        $pos--;
    }
    fclose($handle);
    return implode('', $buffer);
}

// Trigger the OTP bot if the button is clicked
$message = '';
$messageType = '';
if (isset($_POST['trigger_bot'])) {
    // Execute the otp_bot.php script by making an internal request
    // This is safer than exec() as it runs within the web server's context
    $botUrl = 'http' . (isset($_SERVER['HTTPS'] ) ? 's' : '') . '://' . $_SERVER['HTTP_HOST'] . dirname($_SERVER['PHP_SELF']) . '/otp_bot.php?action=trigger';
    $response = file_get_contents($botUrl);
    
    if ($response === false) {
        $message = "Error triggering bot. Check server logs.";
        $messageType = 'error';
    } else {
        $message = "OTP Bot triggered. Check Telegram for new messages and logs below.";
        $messageType = 'success';
    }
}

// Get current configuration from otp_bot.php (by including it, but preventing execution)
ob_start();
include 'otp_bot.php';
ob_end_clean();

$apiUrl = defined('API_URL') ? API_URL : 'N/A';
$telegramBotToken = defined('TELEGRAM_BOT_TOKEN') ? TELEGRAM_BOT_TOKEN : 'N/A';
$telegramChatIds = defined('TELEGRAM_CHAT_IDS') ? implode(', ', TELEGRAM_CHAT_IDS) : 'N/A';
$sqliteDbFile = defined('SQLITE_DB_FILE') ? SQLITE_DB_FILE : 'N/A';

?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>OTP Bot Dashboard</title>
    <style>
        body {
            font-family: Arial, sans-serif;
            margin: 20px;
            background-color: #f4f4f4;
            color: #333;
        }
        .container {
            max-width: 900px;
            margin: 0 auto;
            background-color: #fff;
            padding: 20px;
            border-radius: 8px;
            box-shadow: 0 2px 4px rgba(0, 0, 0, 0.1);
        }
        h1, h2 {
            color: #0056b3;
        }
        .button-container {
            margin-bottom: 20px;
        }
        .trigger-button {
            background-color: #28a745;
            color: white;
            padding: 10px 20px;
            border: none;
            border-radius: 5px;
            cursor: pointer;
            font-size: 16px;
        }
        .trigger-button:hover {
            background-color: #218838;
        }
        .log-output {
            background-color: #e9e9e9;
            border: 1px solid #ddd;
            padding: 15px;
            border-radius: 5px;
            max-height: 400px;
            overflow-y: scroll;
            white-space: pre-wrap;
            font-family: "Courier New", Courier, monospace;
            font-size: 14px;
        }
        .message {
            padding: 10px;
            margin-bottom: 15px;
            border-radius: 5px;
            font-weight: bold;
        }
        .message.success {
            background-color: #d4edda;
            color: #155724;
            border-color: #c3e6cb;
        }
        .message.error {
            background-color: #f8d7da;
            color: #721c24;
            border-color: #f5c6cb;
        }
        .config-table {
            width: 100%;
            border-collapse: collapse;
            margin-bottom: 20px;
        }
        .config-table th, .config-table td {
            border: 1px solid #ddd;
            padding: 8px;
            text-align: left;
        }
        .config-table th {
            background-color: #f2f2f2;
        }
    </style>
</head>
<body>
    <div class="container">
        <h1>OTP Bot Dashboard</h1>

        <?php if ($message): ?>
            <div class="message <?php echo $messageType; ?>">
                <?php echo $message; ?>
            </div>
        <?php endif; ?>

        <div class="button-container">
            <form method="post">
                <button type="submit" name="trigger_bot" class="trigger-button">Check for New OTPs</button>
            </form>
        </div>

        <h2>Current Configuration</h2>
        <table class="config-table">
            <tr>
                <th>Setting</th>
                <th>Value</th>
            </tr>
            <tr>
                <td>API URL</td>
                <td><?php echo htmlspecialchars($apiUrl); ?></td>
            </tr>
            <tr>
                <td>Telegram Bot Token (first 10 chars)</td>
                <td><?php echo htmlspecialchars(substr($telegramBotToken, 0, 10) . '...'); ?></td>
            </tr>
            <tr>
                <td>Telegram Chat IDs</td>
                <td><?php echo htmlspecialchars($telegramChatIds); ?></td>
            </tr>
            <tr>
                <td>SQLite DB File</td>
                <td><?php echo htmlspecialchars($sqliteDbFile); ?></td>
            </tr>
            <tr>
                <td>Log File</td>
                <td><?php echo htmlspecialchars($logFile); ?></td>
            </tr>
        </table>

        <h2>Bot Activity Log (Last 50 lines)</h2>
        <div class="log-output">
            <?php echo nl2br(htmlspecialchars(tailFile($logFile))); ?>
        </div>
    </div>
</body>
</html>
