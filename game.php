<?php
require 'conn.php';
session_start();

$username = null;

if (!isset($_SESSION['username'])) {
    header("Location:index.php");
    exit;
} else {
    $username = $_SESSION['username'];
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8" />
  <title>Games - ChatApp</title>
  <link rel="stylesheet" href="bootstrap.min.css" />
  <link rel="stylesheet" href="style.css" />
  <style>
    /* Cards container */
    .games-container {
      max-width: 1000px;
      margin: 80px auto 40px; /* some top margin to avoid fixed menu */
      display: flex;
      gap: 30px;
      justify-content: center;
      flex-wrap: wrap;
      padding: 0 20px;
    }
    /* Individual game card */
    .game-card {
      background: white;
      border-radius: 20px;
      width: 280px;
      height: 280px;
      box-shadow: 0 4px 12px rgba(0,0,0,0.15);
      display: flex;
      flex-direction: column;
      align-items: center;
      justify-content: center;
      text-align: center;
      cursor: pointer;
      transition: transform 0.25s ease, box-shadow 0.25s ease;
      user-select: none;
    }
    .game-card:hover {
      transform: translateY(-10px);
      box-shadow: 0 10px 25px rgba(0,0,0,0.25);
    }
    .game-card img {
      width: 140px;
      height: 140px;
      object-fit: contain;
      margin-bottom: 25px;
    }
    .game-card h3 {
      margin: 0 0 15px;
      font-weight: 600;
      color: #222;
      font-size: 24px;
    }
    .game-card a.play-btn {
      display: inline-block;
      padding: 10px 30px;
      background: #f0a500;
      border-radius: 12px;
      color: white;
      font-weight: 600;
      text-decoration: none;
      transition: background 0.3s ease;
    }
    .game-card a.play-btn:hover {
      background: #cf8500;
    }
    @media(max-width: 650px) {
      .games-container {
        flex-direction: column;
        gap: 25px;
      }
      .game-card {
        width: 90vw;
        height: auto;
        padding: 40px 20px;
      }
      .game-card img {
        width: 120px;
        height: 120px;
      }
    }
  </style>
  <script>
    function openSidebar() {
      document.getElementById("mySidebar").style.width = "200px";
    }
    function closeSidebar() {
      document.getElementById("mySidebar").style.width = "0";
    }
  </script>
</head>
<body>
  <!-- Hamburger Menu Button -->
  <button class="menu-btn" onclick="openSidebar()">&#9776;</button>

  <!-- Sidebar -->
  <div id="mySidebar" class="sidebar">
    <a href="javascript:void(0)" onclick="closeSidebar()">❌ Close</a>
    <a href="chat.php">💬 Chat</a>
    <a href="game.php">🎮 Games</a>
    <a href="upload.php">📁 Upload File</a>
  </div>

  <!-- Games cards container -->
  <div class="games-container">
    <!-- Snake game card -->
    <div class="game-card">
      <img src="snake-icon.png" alt="Snake Game" />
      <h3>Snake Game</h3>
      <a class="play-btn" href="./snake.php">Play Now</a>
    </div>

    <!-- Uno game card -->
    <div class="game-card">
      <img src="snakes-icon.png" alt="Snake & ladder" />
      <h3>Snake & ladder</h3>
      <a class="play-btn" href="snakes.html">Play Now</a>
    </div>
  </div>
</body>
</html>
