<?php
// timezone_test.php
date_default_timezone_set('Asia/Manila');

echo "Current Timezone: " . date_default_timezone_get() . "<br>";
echo "Current Time: " . date('Y-m-d H:i:s') . "<br>";
echo "Time +1 hour: " . date('Y-m-d H:i:s', strtotime('+1 hour')) . "<br>";
echo "Time +24 hours: " . date('Y-m-d H:i:s', strtotime('+24 hours')) . "<br>";

// Test database time
require_once 'config/database.php';
$dbTime = $pdo->query("SELECT NOW() as db_time")->fetch();
echo "Database Time: " . $dbTime['db_time'] . "<br>";