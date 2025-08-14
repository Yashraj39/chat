<?php
require 'conn.php';
session_start();

if (!isset($_SESSION['username'])) {
    exit('Unauthorized');
}

$currentUser = $_SESSION['username'];

if (isset($_POST['id'])) {
    $id = intval($_POST['id']);
    mysqli_query($conn, "DELETE FROM `23bca699`.`chat` WHERE id = $id AND username = '$currentUser'");
    echo "success";
}
?>