<?php
require_once 'conn.php';

if (!$conn) die("DB connection error");

$sql = "CREATE TABLE IF NOT EXISTS snakes_games (
    id INT AUTO_INCREMENT PRIMARY KEY,
    room VARCHAR(64) NOT NULL UNIQUE,
    state LONGTEXT NOT NULL,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8";

if(mysqli_query($conn,$sql)){
    echo "OK — table snakes_games ready";
} else {
    echo "Error creating table: " . mysqli_error($conn);
}
?>