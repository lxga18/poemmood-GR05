<?php
/**
 * config.php
 * Detects whether the app is running on Madam's server or on local XAMPP,
 * and returns the correct database credentials automatically.
 *
 * Usage in any page:
 *   $db = require __DIR__ . '/config.php';
 *   $conn = new mysqli($db['host'], $db['user'], $db['pass'], $db['dbname']);
 */

$isLecturerServer = stripos($_SERVER['HTTP_HOST'] ?? '', 'bitp3353.utem.edu.my') !== false;

return $isLecturerServer
    ? [
        'host'   => '127.0.0.1',
        'user'   => 'GR05',
        'pass'   => '123456',
        'dbname' => 'gr05',
      ]
    : [
        'host'   => 'localhost',
        'user'   => 'root',
        'pass'   => '',
        'dbname' => 'gr05',
      ];