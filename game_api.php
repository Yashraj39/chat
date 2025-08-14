<?php
header('Content-Type: application/json');

$action = $_GET['action'] ?? '';
$room = preg_replace('/[^A-Za-z0-9_\-]/', '', $_GET['room'] ?? 'main');
$name = preg_replace('/[^A-Za-z0-9_\-]/', '', $_GET['name'] ?? '');
$dir = $_GET['dir'] ?? null;
$cols = (int)($_GET['cols'] ?? 40);
$rows = (int)($_GET['rows'] ?? 30);

$filename = __DIR__ . "/game_room_{$room}.json";

$state = load_state();

// Cleanup inactive players on every request
cleanup_inactive_players();

// On first load (empty food), spawn some food and save immediately
if (empty($state['food'])) {
  for ($i = 0; $i < 5; $i++) spawn_food();
  save_state();
}

// Update game state (move snakes, handle collisions, food) before any response
update_game_state();

switch ($action) {
  case 'join':
    if (!$name) {
      send_error('No player name given');
      break;
    }
    if (isset($state['players'][$name])) {
      send_error('Name already taken');
      break;
    }
    // Assign random color (pastel)
    $color = random_color();
    // Assign random position not colliding with others
    $pos = find_free_position();
    $state['players'][$name] = [
      'snake' => [$pos],
      'dir' => 'R',
      'score' => 0,
      'color' => $color,
      'alive' => true,
      'last_move' => microtime(true),
    ];
    save_state();
    send_json(['ok' => true, 'color' => $color]);
    break;

  case 'leave':
    if ($name && isset($state['players'][$name])) {
      unset($state['players'][$name]);
      save_state();
    }
    send_json(['ok' => true]);
    break;

  case 'set_dir':
    if ($name && isset($state['players'][$name]) && $dir && in_array($dir, ['U','D','L','R'])) {
      $player = &$state['players'][$name];
      // Prevent 180 turn
      if (!is_opposite_direction($player['dir'], $dir)) {
        $player['dir'] = $dir;
      }
      save_state();
      send_json(['ok' => true]);
    } else {
      send_error('Invalid set_dir');
    }
    break;

  case 'get_state':
    send_json($state);
    break;

  default:
    send_error('Unknown action');
    break;
}

// --- Functions ---

function load_state() {
  global $filename, $cols, $rows;
  if (file_exists($filename)) {
    $data = file_get_contents($filename);
    $state = json_decode($data, true);
    if (!$state) $state = [];
  } else {
    $state = [];
  }
  if (!isset($state['players'])) $state['players'] = [];
  if (!isset($state['food'])) $state['food'] = [];
  if (!isset($state['cols'])) $state['cols'] = $cols;
  if (!isset($state['rows'])) $state['rows'] = $rows;
  if (!isset($state['last_update'])) $state['last_update'] = microtime(true);
  return $state;
}

function save_state() {
  global $filename, $state;
  file_put_contents($filename, json_encode($state));
}

function send_json($data) {
  echo json_encode($data);
  exit;
}

function send_error($msg) {
  send_json(['ok' => false, 'error' => $msg]);
}

function random_color() {
  $r = rand(100, 255);
  $g = rand(100, 255);
  $b = rand(100, 255);
  return sprintf("#%02x%02x%02x", $r, $g, $b);
}

function find_free_position() {
  global $state;
  $cols = $state['cols'];
  $rows = $state['rows'];
  $tries = 1000;

  while ($tries-- > 0) {
    $x = rand(0, $cols - 1);
    $y = rand(0, $rows - 1);
    if (!is_occupied($x, $y)) {
      return [$x, $y];
    }
  }
  return [0, 0]; // fallback
}

function is_occupied($x, $y) {
  global $state;
  foreach ($state['players'] as $p) {
    if (!$p['alive']) continue;
    foreach ($p['snake'] as $seg) {
      if ($seg[0] === $x && $seg[1] === $y) return true;
    }
  }
  foreach ($state['food'] as $f) {
    if ($f[0] === $x && $f[1] === $y) return true;
  }
  return false;
}

function is_opposite_direction($d1, $d2) {
  return ($d1 === 'U' && $d2 === 'D') || ($d1 === 'D' && $d2 === 'U') ||
         ($d1 === 'L' && $d2 === 'R') || ($d1 === 'R' && $d2 === 'L');
}

function cleanup_inactive_players() {
  global $state;
  $now = microtime(true);
  $timeout = 15; // seconds

  foreach ($state['players'] as $name => $p) {
    if (($p['last_move'] ?? 0) && ($now - $p['last_move'] > $timeout)) {
      unset($state['players'][$name]);
    }
  }
}

function update_game_state() {
  global $state;
  $now = microtime(true);
  $elapsed = $now - $state['last_update'];
  $update_interval = 0.12; // ~14 FPS for smoother

  if ($elapsed < $update_interval) return;

  $cols = $state['cols'];
  $rows = $state['rows'];

  $state_changed = false;

  foreach ($state['players'] as $name => &$p) {
    if (!$p['alive']) continue;

    $snake = $p['snake'];
    $dir = $p['dir'];
    $head = $snake[0];
    $new_head = move_head($head, $dir, $cols, $rows);

    // Check collision with self
    if (collides($new_head, $p['snake'])) {
      $p['alive'] = false;
      $state_changed = true;
      continue;
    }

    // Check collision with others
    foreach ($state['players'] as $oname => $op) {
      if ($oname === $name) continue;
      if (!$op['alive']) continue;
      if (collides($new_head, $op['snake'])) {
        $p['alive'] = false;
        $state_changed = true;
        continue 2;
      }
    }

    // Check food collision
    $ate_food = false;
    foreach ($state['food'] as $k => $food) {
      if ($food[0] === $new_head[0] && $food[1] === $new_head[1]) {
        $ate_food = true;
        unset($state['food'][$k]);
        $state['food'] = array_values($state['food']);
        $p['score'] = ($p['score'] ?? 0) + 1;
        $state_changed = true;
        break;
      }
    }

    array_unshift($snake, $new_head);
    if (!$ate_food) {
      array_pop($snake);
    } else {
      spawn_food();
    }
    $p['snake'] = $snake;
    $p['last_move'] = $now;
    $state_changed = true;
  }
  $state['last_update'] = $now;

  if ($state_changed) {
    save_state();
  }
}

function move_head($head, $dir, $cols, $rows) {
  $x = $head[0];
  $y = $head[1];
  switch ($dir) {
    case 'U': $y = ($y - 1 + $rows) % $rows; break;
    case 'D': $y = ($y + 1) % $rows; break;
    case 'L': $x = ($x - 1 + $cols) % $cols; break;
    case 'R': $x = ($x + 1) % $cols; break;
  }
  return [$x, $y];
}

function collides($pos, $snake) {
  foreach ($snake as $seg) {
    if ($seg[0] === $pos[0] && $seg[1] === $pos[1]) return true;
  }
  return false;
}

function spawn_food() {
  global $state;
  $pos = find_free_position();
  $state['food'][] = $pos;
  save_state();
}