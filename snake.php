<?php
require 'conn.php';
session_start();
$username = isset($_SESSION['username']) ? preg_replace('/[^A-Za-z0-9_\-]/', '', $_SESSION['username']) : '';
?>
<!doctype html>
<html>

<head>
  <meta charset="utf-8" />
  <title>Snake Arena</title>
  <style>
    html,
    body {
      margin: 0;
      padding: 0;
      width: 100%;
      height: 100%;
      background: #111;
      overflow: hidden;
      font-family: Arial, Helvetica, sans-serif;
      color: #ddd;
    }

    #top {
      position: fixed;
      top: 0;
      left: 0;
      width: 100%;
      background: rgba(0, 0, 0, 0.7);
      display: flex;
      justify-content: space-between;
      align-items: center;
      padding: 8px 20px;
      box-sizing: border-box;
      z-index: 10;
    }

    #info {
      font-size: 14px;
      color: #aaa;
    }

    button {
      padding: 8px 12px;
      border-radius: 6px;
      border: none;
      background: #2a9d8f;
      color: #fff;
      cursor: pointer;
    }

    #players {
      position: fixed;
      right: 0;
      top: 50px;
      background: rgba(0, 0, 0, 0.6);
      padding: 8px;
      max-height: calc(100% - 60px);
      overflow: auto;
      font-size: 13px;
      min-width: 150px;
    }

    canvas {
      display: block;
      position: absolute;
      top: 0;
      left: 0;
      z-index: 1;
      background: #061014;
    }
  </style>
</head>

<body>
  <div id="top">
    <div>
      <strong>Snake Arena</strong>
      <div id="info">Arrow keys/WASD to move • ?room=roomname to join a specific room</div>
    </div>
    <div>
      <button id="joinBtn">Join</button>
      <button id="leaveBtn" style="display:none">Leave</button>
    </div>
  </div>

  <canvas id="game"></canvas>
  <div id="players"></div>

  <script>
    const USERNAME = "<?php echo addslashes($username); ?>";
    const room = (new URLSearchParams(window.location.search)).get('room') || 'main';
    const canvas = document.getElementById('game');
    const ctx = canvas.getContext('2d');

    let tileSize = 20;
    let cols = 0;
    let rows = 0;
    let joined = false;
    let myName = USERNAME || '';
    let pollInterval = 120;
    let pollTimer = null;
    let colorForMe = null;

    function resizeGame() {
      canvas.width = window.innerWidth;
      canvas.height = window.innerHeight;
      cols = Math.floor(canvas.width / tileSize);
      rows = Math.floor(canvas.height / tileSize);
    }
    window.addEventListener('resize', resizeGame);
    resizeGame();

    document.getElementById('joinBtn').addEventListener('click', () => join());
    document.getElementById('leaveBtn').addEventListener('click', () => leave());

    window.addEventListener('keydown', e => {
      if (!joined) return;
      const k = e.key;
      if (k === 'ArrowUp' || k === 'w' || k === 'W') sendDir('U');
      if (k === 'ArrowDown' || k === 's' || k === 'S') sendDir('D');
      if (k === 'ArrowLeft' || k === 'a' || k === 'A') sendDir('L');
      if (k === 'ArrowRight' || k === 'd' || k === 'D') sendDir('R');
    });

    function join() {
      if (!myName) {
        myName = prompt("Enter player name (no spaces):", "player" + Math.floor(Math.random() * 900 + 100));
        if (!myName) return;
        myName = myName.replace(/\s+/g, '_').replace(/[^A-Za-z0-9_\-]/g, '');
      }
      fetch(`game_api.php?action=join&room=${encodeURIComponent(room)}&name=${encodeURIComponent(myName)}&cols=${cols}&rows=${rows}`)
        .then(res => res.json())
        .then(j => {
          if (j.ok) {
            joined = true;
            document.getElementById('joinBtn').style.display = 'none';
            document.getElementById('leaveBtn').style.display = 'inline-block';
            colorForMe = j.color;
            startPolling();
          } else {
            alert('Join failed: ' + (j.error || 'unknown'));
          }
        }).catch(console.error);
    }

    function leave() {
      fetch(`game_api.php?action=leave&room=${encodeURIComponent(room)}&name=${encodeURIComponent(myName)}`)
        .finally(() => {
          joined = false;
          stopPolling();
          document.getElementById('joinBtn').style.display = 'inline-block';
          document.getElementById('leaveBtn').style.display = 'none';
        });
    }

    function sendDir(dir) {
      fetch(`game_api.php?action=set_dir&room=${encodeURIComponent(room)}&name=${encodeURIComponent(myName)}&dir=${dir}`)
        .catch(console.error);
    }

    async function getState() {
      try {
        const res = await fetch(`game_api.php?action=get_state&room=${encodeURIComponent(room)}&ts=${Date.now()}`);
        const j = await res.json();
        drawState(j);
      } catch (e) {
        console.error(e);
      }
    }

    function startPolling() {
      if (pollTimer) clearInterval(pollTimer);
      getState();
      pollTimer = setInterval(getState, pollInterval);
    }
    function stopPolling() {
      if (pollTimer) clearInterval(pollTimer);
      pollTimer = null;
    }

    function drawState(state) {
      if (!state) return;
      ctx.fillStyle = "#061014";
      ctx.fillRect(0, 0, canvas.width, canvas.height);

      if (state.food) {
        for (const f of state.food) {
          drawCell(f[0], f[1], '#e63946');
        }
      }

      const players = state.players || {};
      let playersHtml = '';
      for (const [name, p] of Object.entries(players)) {
        const col = p.color || '#8ecae6';
        if (!p.alive) {
          playersHtml += `<div style="opacity:.5">${escapeHtml(name)} (dead)</div>`;
          continue;
        }
        playersHtml += `<div>${escapeHtml(name)} — ${p.score || p.snake?.length || 0}</div>`;
        if (p.snake) {
          for (let i = 0; i < p.snake.length; i++) {
            const s = p.snake[i];
            const shade = i === 0 ? shadeColor(col, -30) : col;
            drawCell(s[0], s[1], shade);
          }
        }
      }
      document.getElementById('players').innerHTML = playersHtml;
    }

    function drawCell(x, y, color) {
      ctx.fillStyle = color;
      ctx.fillRect(x * tileSize + 1, y * tileSize + 1, tileSize - 2, tileSize - 2);
    }

    function escapeHtml(s) { return String(s).replace(/&/g, '&amp;').replace(/</g, '&lt;'); }

    function shadeColor(color, percent) {
      if (!color || color[0] !== '#') return color;
      const num = parseInt(color.slice(1), 16);
      let r = (num >> 16) + percent;
      let g = ((num >> 8) & 0x00FF) + percent;
      let b = (num & 0x0000FF) + percent;
      r = Math.max(0, Math.min(255, r));
      g = Math.max(0, Math.min(255, g));
      b = Math.max(0, Math.min(255, b));
      return '#' + (r.toString(16).padStart(2, '0')) + (g.toString(16).padStart(2, '0')) + (b.toString(16).padStart(2, '0'));
    }

    if (USERNAME) {
      myName = USERNAME;
      join();
    }
  </script>
</body>

</html>