<?php
$db = require __DIR__ . '/config.php';
$conn = new mysqli($db['host'], $db['user'], $db['pass'], $db['dbname']);
 
if($conn->connect_error){
    die("Connection Failed: " . $conn->connect_error);
}
 
echo "Database Connected Successfully!";
?>