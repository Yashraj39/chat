<?php

require 'conn.php';
session_start();

if (isset($_POST['btnSubmit']) && $_POST['btnSubmit'] == 'send') {
    $_SESSION['username'] = $_POST['username'];
    header("Location:chat.php");
    exit;
}

?>

<!DOCTYPE html>
<html lang="en">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Document</title>
    <link rel="stylesheet" href="style.css">
    <link rel="stylesheet" href="bootstrap.min.css">
</head>

<body>
    <div class="outer">
        <form class="input-box" method="post">
            <input class="form-control" placeholder="Enter Your Name:" name="username" maxlength="12" required>
            <button class="btn btn-dark" type="submit" name="btnSubmit" value="send">Submit</button>
        </form>
    </div>
</body>

</html>