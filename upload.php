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

$uploadDir = "uploads/";
$descFile = "descriptions.txt";

if (!is_dir($uploadDir))
    mkdir($uploadDir, 0777, true);
if (!file_exists($descFile))
    file_put_contents($descFile, "");

if (isset($_FILES['file']) && isset($_POST['description'])) {
    $filename = basename($_FILES['file']['name']);
    $description = trim($_POST['description']);
    $targetPath = $uploadDir . $filename;

    if (move_uploaded_file($_FILES['file']['tmp_name'], $targetPath)) {
        file_put_contents($descFile, "$filename|$description\n", FILE_APPEND);
        $msg = "File uploaded successfully!";
    } else {
        $msg = "Upload failed!";
    }
}

$descriptions = [];
if (file_exists($descFile)) {
    $lines = file($descFile, FILE_IGNORE_NEW_LINES);
    foreach ($lines as $line) {
        list($f, $d) = explode("|", $line, 2);
        $descriptions[$f] = $d;
    }
}
?>
<!DOCTYPE html>
<html>
<head>
    <title>File Upload & Download</title>
    <link rel="stylesheet" href="style.css">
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
    <button class="menu-btn2" onclick="openSidebar()">&#9776;</button>

    <!-- Sidebar -->
    <div id="mySidebar" class="sidebar">
        <a href="javascript:void(0)" onclick="closeSidebar()">❌ Close</a>
        <a href="chat.php">💬 Chat</a>
        <a href="game.php">🎮 Games</a>
        <a href="upload.php">📁 Upload File</a>
        <link rel="stylesheet" href="./style.css">
    </div>

    <div style="margin-left:70px; padding:20px;">
        <h2>Upload a File</h2>

        <?php if (!empty($msg)) echo "<div class='message'>$msg</div>"; ?>

        <form action="" method="post" enctype="multipart/form-data">
            <input type="file" name="file" required>
            <textarea name="description" placeholder="Enter a description (optional)"></textarea>
            <button type="submit">Upload</button>
            <link rel="stylesheet" href="./upload.css">
        </form>

        <h2>Available Files</h2>
        <ul>
            <?php
            $files = array_diff(scandir($uploadDir), [".", ".."]);
            foreach ($files as $file) {
                $desc = isset($descriptions[$file]) ? $descriptions[$file] : "No description";
                echo "<li><a href='$uploadDir$file' download>$file</a><div class='desc'>$desc</div></li>";
            }
            ?>
        </ul>
    </div>

</body>
</html>