<?php
// C:\xampp\htdocs\rotc\api\test_api.php

header("Access-Control-Allow-Origin: *");
header("Content-Type: application/json; charset=UTF-8");

$response = [
    "success" => true,
    "message" => "API is working",
    "timestamp" => date('Y-m-d H:i:s'),
    "php_version" => phpversion(),
    "server" => $_SERVER['SERVER_NAME']
];

echo json_encode($response);
?>