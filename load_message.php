<?php
require 'conn.php';
session_start();

$currentUser = $_SESSION['username'];
$res = mysqli_query($conn, "SELECT id, username, messages FROM `23bca699`.`chat` ORDER BY id ASC");

$lastUser = null;

while ($row = $res->fetch_assoc()) {
    $isMyMessage = ($row['username'] === $currentUser);
    $messageClass = $isMyMessage ? 'my-message' : 'other-message';
    $usernameClass = $isMyMessage ? 'my-username' : 'other-username';

    if ($row['username'] !== $lastUser) {
        echo "<div class='{$messageClass}'>";
        echo "<p class='username {$usernameClass}'>" . htmlspecialchars($row['username']) . "</p>";
    } else {
        echo "<div class='{$messageClass}'>";
    }

    echo "<p class='message'>" . htmlspecialchars($row['messages']) . "</p>";

    if ($isMyMessage) {
        echo "<button class='delete-btn' title='Delete' onclick='deleteMessage({$row['id']})'>
                    <svg xmlns='http://www.w3.org/2000/svg' viewBox='0 0 24 24' width='16' height='16' fill='white'>
                        <path d='M3 6h18v2H3V6zm2 3h14l-1.5 12.5a1 1 0 0 1-1 .5H8a1 1 0 0 1-1-.5L5 9zm5 2v8h2v-8h-2zm4 0v8h2v-8h-2z'/>
                    </svg>
                </button>";

    }

    echo "</div>";

    $lastUser = $row['username'];
}
?>