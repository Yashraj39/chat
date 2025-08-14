<?php
// uno_api.php
// Simple, robust UNO backend (mysqli procedural). Requires conn.php in same folder.
// Always returns JSON. Designed to avoid PHP-version-specific features.

header('Content-Type: application/json; charset=utf-8');

// turn off PHP error display (do not show HTML errors to clients)
@ini_set('display_errors', 0);
error_reporting(0);

// helper to send JSON and exit
function send($arr) { echo json_encode($arr); exit; }

// require conn.php (must define $conn via mysqli_connect)
$cnFile = __DIR__ . '/conn.php';
if (!file_exists($cnFile)) send(array('ok'=>false,'error'=>'conn.php not found'));
require_once $cnFile;
if (!isset($conn) || !$conn) send(array('ok'=>false,'error'=>'Database connection not available'));

// small helper for escaping
function esc($c, $s) { return mysqli_real_escape_string($c, (string)$s); }

/* ------------------------
   Create tables if missing
   ------------------------ */
$sql = "
CREATE TABLE IF NOT EXISTS `uno_rooms` (
  `room` VARCHAR(100) NOT NULL PRIMARY KEY,
  `host` VARCHAR(100),
  `max_players` INT DEFAULT 4,
  `players` LONGTEXT,
  `started` TINYINT(1) DEFAULT 0,
  `deck` LONGTEXT,
  `discard` LONGTEXT,
  `turn` INT DEFAULT 0,
  `direction` INT DEFAULT 1,
  `last_action` TEXT,
  `updated_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
";
@mysqli_query($conn, $sql);

$sql = "
CREATE TABLE IF NOT EXISTS `uno_hands` (
  `room` VARCHAR(100) NOT NULL,
  `player` VARCHAR(100) NOT NULL,
  `hand` LONGTEXT,
  PRIMARY KEY (`room`, `player`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
";
@mysqli_query($conn, $sql);

$sql = "
CREATE TABLE IF NOT EXISTS `uno_players` (
  `id` INT AUTO_INCREMENT PRIMARY KEY,
  `room` VARCHAR(100) NOT NULL,
  `player` VARCHAR(100) NOT NULL,
  `joined_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
";
@mysqli_query($conn, $sql);

$sql = "
CREATE TABLE IF NOT EXISTS `uno_moves` (
  `id` INT AUTO_INCREMENT PRIMARY KEY,
  `room` VARCHAR(100) NOT NULL,
  `move_data` LONGTEXT,
  `created_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
";
@mysqli_query($conn, $sql);

/* ------------------------
   Card & deck helpers
   ------------------------ */
function make_card($color, $value) {
    return array('id' => uniqid('', true) . '-' . mt_rand(1000,9999), 'color' => $color, 'value' => $value);
}
function create_deck() {
    $colors = array('red','green','blue','yellow');
    $specials = array('Skip','Reverse','Draw Two');
    $deck = array();
    foreach ($colors as $c) {
        $deck[] = make_card($c, 0);
        for ($i=1;$i<=9;$i++) {
            $deck[] = make_card($c, $i);
            $deck[] = make_card($c, $i);
        }
        foreach ($specials as $s) {
            $deck[] = make_card($c, $s);
            $deck[] = make_card($c, $s);
        }
    }
    shuffle($deck);
    return $deck;
}
function reshuffle_from_discard(&$state) {
    if (empty($state['discard'])) return;
    $top = array_pop($state['discard']);
    $new = $state['discard'];
    shuffle($new);
    $state['deck'] = array_merge($state['deck'], $new);
    $state['discard'] = array($top);
}

/* ------------------------
   DB read/write helpers
   ------------------------ */
function row_to_state($row) {
    return array(
        'room' => $row['room'],
        'host' => $row['host'],
        'max_players' => intval($row['max_players']),
        'players' => $row['players'] ? json_decode($row['players'], true) : array(),
        'started' => intval($row['started']) === 1,
        'deck' => $row['deck'] ? json_decode($row['deck'], true) : array(),
        'discard' => $row['discard'] ? json_decode($row['discard'], true) : array(),
        'turn' => intval($row['turn']),
        'direction' => intval($row['direction']),
        'last_action' => isset($row['last_action']) ? $row['last_action'] : ''
    );
}
function save_room($conn, $state) {
    $room = esc($conn, $state['room']);
    $host = esc($conn, $state['host']);
    $maxp = intval($state['max_players']);
    $players = esc($conn, json_encode($state['players']));
    $started = $state['started'] ? 1 : 0;
    $deck = esc($conn, json_encode($state['deck']));
    $discard = esc($conn, json_encode($state['discard']));
    $turn = intval($state['turn']);
    $dir = intval($state['direction']);
    $last = esc($conn, isset($state['last_action']) ? $state['last_action'] : '');
    $sql = "INSERT INTO uno_rooms (room, host, max_players, players, started, deck, discard, turn, direction, last_action)
            VALUES ('$room','$host',$maxp,'$players',$started,'$deck','$discard',$turn,$dir,'$last')
            ON DUPLICATE KEY UPDATE host=VALUES(host), max_players=VALUES(max_players), players=VALUES(players),
              started=VALUES(started), deck=VALUES(deck), discard=VALUES(discard), turn=VALUES(turn), direction=VALUES(direction), last_action=VALUES(last_action)";
    @mysqli_query($conn, $sql);
}
function get_hand($conn, $room, $player) {
    $q = "SELECT hand FROM uno_hands WHERE room = '".esc($conn,$room)."' AND player = '".esc($conn,$player)."' LIMIT 1";
    $res = mysqli_query($conn, $q);
    if (!$res) return array();
    $row = mysqli_fetch_assoc($res);
    if (!$row) return array();
    return $row['hand'] ? json_decode($row['hand'], true) : array();
}
function set_hand($conn, $room, $player, $hand) {
    $room_e = esc($conn, $room);
    $player_e = esc($conn, $player);
    $hand_j = esc($conn, json_encode($hand));
    $sql = "INSERT INTO uno_hands (room, player, hand) VALUES ('$room_e','$player_e','$hand_j')
            ON DUPLICATE KEY UPDATE hand=VALUES(hand)";
    @mysqli_query($conn, $sql);
}
function remove_hand_player($conn, $room, $player) {
    @mysqli_query($conn, "DELETE FROM uno_hands WHERE room = '".esc($conn,$room)."' AND player = '".esc($conn,$player)."'");
}

/* ------------------------
   Prepare client state (hide other hands)
   ------------------------ */
function get_state_for_client($conn, $room, $requester) {
    $res = mysqli_query($conn, "SELECT * FROM uno_rooms WHERE room = '".esc($conn,$room)."' LIMIT 1");
    if (!$res) return null;
    $row = mysqli_fetch_assoc($res);
    if (!$row) return null;
    $st = row_to_state($row);
    $playerData = array();
    foreach ($st['players'] as $p) {
        $hand = get_hand($conn, $room, $p);
        $playerData[$p] = array('handCount' => count($hand));
        if ($p === $requester) $playerData[$p]['hand'] = $hand;
    }
    return array(
        'room' => $st['room'],
        'host' => $st['host'],
        'maxPlayers' => $st['max_players'],
        'players' => $st['players'],
        'started' => $st['started'],
        'deck' => $st['deck'],
        'discard' => $st['discard'],
        'turn' => $st['turn'],
        'direction' => $st['direction'],
        'lastActionText' => $st['last_action'],
        'playerData' => $playerData
    );
}

/* ------------------------
   Turn helpers + transactions
   ------------------------ */
function advance_turn($state, $steps) {
    if (!isset($steps)) $steps = 1;
    $n = count($state['players']);
    if ($n == 0) return 0;
    $dir = isset($state['direction']) ? $state['direction'] : 1;
    $idx = $state['turn'];
    $idx = ($idx + ($dir * $steps)) % $n;
    if ($idx < 0) $idx += $n;
    return $idx;
}
function tx_start($conn) { @mysqli_query($conn, "START TRANSACTION"); }
function tx_commit($conn) { @mysqli_query($conn, "COMMIT"); }
function tx_rollback($conn) { @mysqli_query($conn, "ROLLBACK"); }

/* ------------------------
   Routing
   ------------------------ */
$action = isset($_GET['action']) ? $_GET['action'] : 'get_state';
$room = isset($_GET['room']) ? preg_replace('/[^A-Za-z0-9_\-]/', '', $_GET['room']) : 'main';
$name = isset($_GET['name']) ? preg_replace('/[^A-Za-z0-9_\- ]/', '', $_GET['name']) : '';
$cardId = isset($_GET['cardId']) ? $_GET['cardId'] : '';

if ($action === 'create_room') {
    if (!$name) send(array('ok'=>false,'error'=>'missing name'));
    $maxPlayers = isset($_GET['maxPlayers']) ? intval($_GET['maxPlayers']) : 4;
    $state = array(
        'room' => $room,
        'host' => $name,
        'max_players' => max(2, min(8, $maxPlayers)),
        'players' => array($name),
        'started' => false,
        'deck' => array(),
        'discard' => array(),
        'turn' => 0,
        'direction' => 1,
        'last_action' => $name . ' created the room'
    );
    save_room($conn, $state);
    set_hand($conn, $room, $name, array());
    send(array('ok'=>true,'state'=>get_state_for_client($conn,$room,$name)));
}

if ($action === 'join') {
    if (!$name) send(array('ok'=>false,'error'=>'missing name'));
    tx_start($conn);
    $res = mysqli_query($conn, "SELECT * FROM uno_rooms WHERE room = '".esc($conn,$room)."' FOR UPDATE");
    $row = $res ? mysqli_fetch_assoc($res) : null;
    if (!$row) {
        $state = array(
            'room' => $room,
            'host' => $name,
            'max_players' => 4,
            'players' => array($name),
            'started' => false,
            'deck' => array(),
            'discard' => array(),
            'turn' => 0,
            'direction' => 1,
            'last_action' => $name . ' created the room (auto)'
        );
        save_room($conn,$state);
        set_hand($conn,$room,$name,array());
        tx_commit($conn);
        send(array('ok'=>true,'state'=>get_state_for_client($conn,$room,$name),'host'=>$name));
    }
    $state = row_to_state($row);
    if ($state['started']) { tx_commit($conn); send(array('ok'=>false,'error'=>'game already started')); }
    if (in_array($name, $state['players'])) { tx_commit($conn); send(array('ok'=>true,'state'=>get_state_for_client($conn,$room,$name),'host'=>$state['host'])); }
    if (count($state['players']) >= $state['max_players']) { tx_commit($conn); send(array('ok'=>false,'error'=>'room full')); }
    $state['players'][] = $name;
    $state['last_action'] = $name . ' joined the room';
    save_room($conn,$state);
    set_hand($conn,$room,$name,array());
    tx_commit($conn);
    send(array('ok'=>true,'state'=>get_state_for_client($conn,$room,$name),'host'=>$state['host']));
}

if ($action === 'leave') {
    if (!$name) send(array('ok'=>false,'error'=>'missing name'));
    tx_start($conn);
    $res = mysqli_query($conn, "SELECT * FROM uno_rooms WHERE room = '".esc($conn,$room)."' FOR UPDATE");
    $row = $res ? mysqli_fetch_assoc($res) : null;
    if (!$row) { tx_commit($conn); send(array('ok'=>false,'error'=>'room not found')); }
    $state = row_to_state($row);
    $idx = array_search($name, $state['players']);
    if ($idx !== false) {
        array_splice($state['players'],$idx,1);
        if ($state['started']) {
            if ($idx < $state['turn']) $state['turn'] = max(0, $state['turn'] - 1);
            if ($state['turn'] >= count($state['players'])) $state['turn'] = 0;
        } else {
            if ($state['host'] === $name) $state['host'] = isset($state['players'][0]) ? $state['players'][0] : '';
        }
        $state['last_action'] = $name . ' left the room';
        save_room($conn,$state);
        remove_hand_player($conn,$room,$name);
    }
    tx_commit($conn);
    send(array('ok'=>true));
}

if ($action === 'start') {
    if (!$name) send(array('ok'=>false,'error'=>'missing name'));
    tx_start($conn);
    $res = mysqli_query($conn, "SELECT * FROM uno_rooms WHERE room = '".esc($conn,$room)."' FOR UPDATE");
    $row = $res ? mysqli_fetch_assoc($res) : null;
    if (!$row) { tx_commit($conn); send(array('ok'=>false,'error'=>'room not found')); }
    $state = row_to_state($row);
    if ($state['host'] !== $name) { tx_commit($conn); send(array('ok'=>false,'error'=>'only host can start')); }
    if ($state['started']) { tx_commit($conn); send(array('ok'=>false,'error'=>'already started')); }
    if (count($state['players']) < 2) { tx_commit($conn); send(array('ok'=>false,'error'=>'need at least 2 players')); }

    $state['deck'] = create_deck();
    foreach ($state['players'] as $p) {
        $hand = array();
        for ($i=0;$i<7;$i++) {
            if (empty($state['deck'])) reshuffle_from_discard($state);
            $hand[] = array_pop($state['deck']);
        }
        set_hand($conn,$room,$p,$hand);
    }
    if (empty($state['deck'])) $state['deck'] = create_deck();
    $state['discard'] = array(array_pop($state['deck']));
    $state['started'] = true;
    $state['turn'] = 0;
    $state['direction'] = 1;
    $state['last_action'] = $name . ' started the game';
    save_room($conn,$state);
    tx_commit($conn);
    send(array('ok'=>true,'state'=>get_state_for_client($conn,$room,$name)));
}

if ($action === 'get_state') {
    $res = mysqli_query($conn, "SELECT * FROM uno_rooms WHERE room = '".esc($conn,$room)."' LIMIT 1");
    if (!$res) send(array('ok'=>false,'error'=>'room not found'));
    $row = mysqli_fetch_assoc($res);
    if (!$row) send(array('ok'=>false,'error'=>'room not found'));
    send(array('ok'=>true,'state'=>get_state_for_client($conn,$room,$name)));
}

if ($action === 'play') {
    if (!$name || !$cardId) send(array('ok'=>false,'error'=>'missing parameters'));
    tx_start($conn);
    $res = mysqli_query($conn, "SELECT * FROM uno_rooms WHERE room = '".esc($conn,$room)."' FOR UPDATE");
    $row = $res ? mysqli_fetch_assoc($res) : null;
    if (!$row) { tx_rollback($conn); send(array('ok'=>false,'error'=>'room not found')); }
    $state = row_to_state($row);
    if (!$state['started']) { tx_rollback($conn); send(array('ok'=>false,'error'=>'game not started')); }
    $turnName = isset($state['players'][$state['turn']]) ? $state['players'][$state['turn']] : null;
    if ($turnName !== $name) { tx_rollback($conn); send(array('ok'=>false,'error'=>'not your turn')); }
    $hand = get_hand($conn,$room,$name);
    $foundIdx = null;
    for ($i=0;$i<count($hand);$i++) {
        if ($hand[$i]['id'] === $cardId) { $foundIdx = $i; break; }
    }
    if ($foundIdx === null) { tx_rollback($conn); send(array('ok'=>false,'error'=>'card not found in hand')); }
    $card = $hand[$foundIdx];
    $top = end($state['discard']);
    $playable = false;
    if (!$top) $playable = true;
    else {
        if ($card['color'] === $top['color']) $playable = true;
        if ((string)$card['value'] === (string)$top['value']) $playable = true;
    }
    if (!$playable) { tx_rollback($conn); send(array('ok'=>false,'error'=>'card not playable')); }
    array_splice($hand,$foundIdx,1);
    set_hand($conn,$room,$name,$hand);
    $state['discard'][] = $card;
    $state['last_action'] = $name . ' played ' . $card['color'] . ' ' . $card['value'];
    $playersCount = count($state['players']);

    if ($card['value'] === 'Reverse') {
        $state['direction'] = ($state['direction'] ? $state['direction'] : 1) * -1;
        $state['turn'] = advance_turn($state, 1);
    } elseif ($card['value'] === 'Skip') {
        $state['turn'] = advance_turn($state, 2);
    } elseif ($card['value'] === 'Draw Two') {
        $nextIdx = advance_turn($state, 1);
        $nextPlayer = $state['players'][$nextIdx];
        for ($d=0;$d<2;$d++) {
            if (empty($state['deck'])) reshuffle_from_discard($state);
            if (empty($state['deck'])) break;
            $drawn = array_pop($state['deck']);
            $nhand = get_hand($conn,$room,$nextPlayer);
            $nhand[] = $drawn;
            set_hand($conn,$room,$nextPlayer,$nhand);
        }
        $state['last_action'] .= " — {$nextPlayer} drew 2";
        $state['turn'] = ($nextIdx + ($state['direction'] ? $state['direction'] : 1)) % $playersCount;
        if ($state['turn'] < 0) $state['turn'] += $playersCount;
    } else {
        $state['turn'] = advance_turn($state, 1);
    }

    if (count($hand) === 0) {
        $state['last_action'] .= " • {$name} finished!";
    }

    save_room($conn,$state);
    tx_commit($conn);
    send(array('ok'=>true,'state'=>get_state_for_client($conn,$room,$name)));
}

if ($action === 'draw') {
    if (!$name) send(array('ok'=>false,'error'=>'missing name'));
    tx_start($conn);
    $res = mysqli_query($conn, "SELECT * FROM uno_rooms WHERE room = '".esc($conn,$room)."' FOR UPDATE");
    $row = $res ? mysqli_fetch_assoc($res) : null;
    if (!$row) { tx_rollback($conn); send(array('ok'=>false,'error'=>'room not found')); }
    $state = row_to_state($row);
    if (!$state['started']) { tx_rollback($conn); send(array('ok'=>false,'error'=>'game not started')); }
    $turnName = isset($state['players'][$state['turn']]) ? $state['players'][$state['turn']] : null;
    if ($turnName !== $name) { tx_rollback($conn); send(array('ok'=>false,'error'=>'not your turn')); }
    if (empty($state['deck'])) reshuffle_from_discard($state);
    if (empty($state['deck'])) { tx_rollback($conn); send(array('ok'=>false,'error'=>'no cards to draw')); }
    $card = array_pop($state['deck']);
    $hand = get_hand($conn,$room,$name);
    $hand[] = $card;
    set_hand($conn,$room,$name,$hand);
    $state['last_action'] = $name . ' drew a card';
    $state['turn'] = advance_turn($state, 1);
    save_room($conn,$state);
    tx_commit($conn);
    send(array('ok'=>true,'state'=>get_state_for_client($conn,$room,$name)));
}

send(array('ok'=>false,'error'=>'unknown action'));