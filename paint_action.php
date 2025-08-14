<?php
// paint_action.php
// Simple file-based stroke store for offline LAN use.
// Stores strokes in data/canvas.json

session_start();
$u = isset($_SESSION['username']) ? $_SESSION['username'] : 'guest';
$datadir = __DIR__ . '/data';
if (!is_dir($datadir)) mkdir($datadir, 0777, true);
$file = $datadir . '/canvas.json';

// load existing
$strokes = [];
if (file_exists($file)) {
    $txt = file_get_contents($file);
    $strokes = $txt ? json_decode($txt, true) : [];
    if (!is_array($strokes)) $strokes = [];
}

$action = isset($_REQUEST['action']) ? $_REQUEST['action'] : 'get';

if ($action === 'get') {
    // optional: support since_ts to only send new ones
    $since = isset($_GET['since_ts']) ? intval($_GET['since_ts']) : 0;
    $out = [];
    foreach ($strokes as $s) {
        if (isset($s['ts']) && $s['ts'] <= $since) continue;
        $out[] = $s;
    }
    header('Content-Type: application/json');
    echo json_encode(['strokes' => $out]);
    exit;
}

if ($action === 'save' && $_SERVER['REQUEST_METHOD'] === 'POST') {
    $raw = isset($_POST['stroke']) ? $_POST['stroke'] : '{}';
    $stroke = json_decode($raw, true);
    if ($stroke && is_array($stroke)) {
        // add user and timestamp if missing
        if (!isset($stroke['user']) || !$stroke['user']) $stroke['user'] = $u;
        if (!isset($stroke['ts']) || !$stroke['ts']) $stroke['ts'] = time();
        // sanitize minimal: ensure id and points exist
        if (!isset($stroke['id'])) $stroke['id'] = uniqid('s_', true);
        if (!isset($stroke['points']) || !is_array($stroke['points'])) $stroke['points'] = [];
        // append
        $strokes[] = $stroke;
        // keep file safe: write with lock
        file_put_contents($file, json_encode($strokes), LOCK_EX);
        echo json_encode(['ok'=>1]);
        exit;
    }
    echo json_encode(['error'=>'bad_stroke']);
    exit;
}

if ($action === 'clear') {
    $strokes = [];
    file_put_contents($file, json_encode($strokes), LOCK_EX);
    echo json_encode(['ok'=>1]);
    exit;
}

echo json_encode(['error'=>'unknown_action']);
