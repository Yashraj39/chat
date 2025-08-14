<?php
// paint.php
session_start();
require 'conn.php'; // optional if you want DB; used only to reuse session logic
$username = isset($_SESSION['username']) ? $_SESSION['username'] : 'guest';
?>
<!DOCTYPE html>
<html>
<head>
<meta charset="utf-8">
<title>Pixel Paint (Multiplayer)</title>
<style>
  body{font-family: Arial, sans-serif;background:#f4f4f4;margin:0;display:flex;flex-direction:column;height:100vh}
  .topbar{display:flex;align-items:center;gap:10px;padding:10px;background:#fff;border-bottom:1px solid #ddd}
  .tools{margin-left:auto;display:flex;gap:8px;align-items:center}
  #canvasWrap{flex:1;display:flex;justify-content:center;align-items:center;padding:10px}
  canvas{background:white;border:2px solid #333;border-radius:6px;touch-action:none}
  .btn{padding:6px 10px;border-radius:6px;border:0;cursor:pointer;background:#2d89ef;color:#fff}
  .btn.red{background:#e74c3c}
  .small{padding:6px}
  .status{font-size:14px;color:#333}
  label{font-size:13px}
</style>
</head>
<body>
  <div class="topbar">
    <div class="status">Pixel Paint — you: <strong><?php echo htmlspecialchars($username); ?></strong></div>

    <div class="tools">
      <label>Color <input id="color" type="color" value="#000000"></label>
      <label>Size <input id="size" type="range" min="1" max="30" value="4"></label>
      <button id="clearBtn" class="btn red">Clear</button>
      <button id="downloadBtn" class="btn">Download</button>
    </div>
  </div>

  <div id="canvasWrap">
    <canvas id="paintCanvas" width="800" height="600"></canvas>
  </div>

<script>
/* Minimal multiplayer canvas script
 - sends strokes to paint_action.php?action=save
 - polls paint_action.php?action=get for strokes and renders them
*/

// settings
const POLL_MS = 1200;
const API = 'paint_action.php';

// canvas setup
const canvas = document.getElementById('paintCanvas');
const ctx = canvas.getContext('2d');
let drawing = false;
let currentStroke = null;
let lastTimestamp = 0;
let localId = Date.now() + '-' + Math.floor(Math.random()*1000);

// drawing helpers
function getPos(e){
  const rect = canvas.getBoundingClientRect();
  if (e.touches && e.touches[0]) {
    return { x: e.touches[0].clientX - rect.left, y: e.touches[0].clientY - rect.top };
  }
  return { x: e.clientX - rect.left, y: e.clientY - rect.top };
}

function drawStrokeOnCanvas(stroke){
  // stroke: {id, user, color, size, points:[{x,y}], ts}
  if (!stroke || !stroke.points || stroke.points.length===0) return;
  ctx.lineJoin = 'round';
  ctx.lineCap = 'round';
  ctx.strokeStyle = stroke.color;
  ctx.lineWidth = stroke.size;
  ctx.beginPath();
  const p0 = stroke.points[0];
  ctx.moveTo(p0.x, p0.y);
  for (let i=1;i<stroke.points.length;i++){
    const p = stroke.points[i];
    ctx.lineTo(p.x, p.y);
  }
  ctx.stroke();
}

// capture events
canvas.addEventListener('mousedown', e => {
  drawing = true;
  const p = getPos(e);
  currentStroke = { id: localId + '-' + Date.now(), user: '', color: document.getElementById('color').value, size: parseInt(document.getElementById('size').value,10), points: [p], ts: Date.now() };
});
canvas.addEventListener('touchstart', e => { e.preventDefault(); drawing=true; const p=getPos(e); currentStroke={ id: localId + '-' + Date.now(), user:'', color: document.getElementById('color').value, size: parseInt(document.getElementById('size').value,10), points:[p], ts:Date.now() }; }, {passive:false});

canvas.addEventListener('mousemove', e => {
  if (!drawing) return;
  const p = getPos(e);
  currentStroke.points.push(p);
  drawStrokeOnCanvas({color:currentStroke.color,size:currentStroke.size,points:[ currentStroke.points[currentStroke.points.length-2], p ]});
});
canvas.addEventListener('touchmove', e => { e.preventDefault(); if(!drawing) return; const p = getPos(e); currentStroke.points.push(p); drawStrokeOnCanvas({color:currentStroke.color,size:currentStroke.size,points:[ currentStroke.points[currentStroke.points.length-2], p ]}); }, {passive:false});

function endStroke(){
  if (!drawing || !currentStroke) { drawing=false; currentStroke=null; return; }
  drawing=false;
  // send stroke to server
  const payload = { action:'save', stroke: currentStroke };
  ajaxPost(API, payload, function(resp){ /* ignore */ });
  currentStroke = null;
}
canvas.addEventListener('mouseup', endStroke);
canvas.addEventListener('mouseleave', endStroke);
canvas.addEventListener('touchend', e => { e.preventDefault(); endStroke(); }, {passive:false});
canvas.addEventListener('touchcancel', endStroke);

// AJAX helpers
function ajaxGet(url, cb){
  const xhr = new XMLHttpRequest();
  xhr.open('GET', url, true);
  xhr.onload = function(){ if (this.status===200) cb(this.responseText); };
  xhr.send();
}
function ajaxPost(url, data, cb){
  const xhr = new XMLHttpRequest();
  xhr.open('POST', url, true);
  xhr.setRequestHeader('Content-Type','application/x-www-form-urlencoded');
  xhr.onload = function(){ if (this.status===200) cb(this.responseText); };
  const body = Object.keys(data).map(k=>encodeURIComponent(k)+'='+encodeURIComponent(typeof data[k]==='object'?JSON.stringify(data[k]):data[k])).join('&');
  xhr.send(body);
}

// fetch & render strokes
let knownIds = new Set();
function loadStrokes(){
  ajaxGet(API + '?action=get&since_ts=' + lastTimestamp, function(text){
    try {
      const res = JSON.parse(text);
      if (!res || !res.strokes) return;
      for (let st of res.strokes){
        if (knownIds.has(st.id)) continue;
        drawStrokeOnCanvas(st);
        knownIds.add(st.id);
        if (st.ts && st.ts > lastTimestamp) lastTimestamp = st.ts;
      }
      // optional: trim knownIds if it grows huge
    } catch(err){ /* ignore parse */ }
  });
}

// clear handler
document.getElementById('clearBtn').addEventListener('click', function(){
  if (!confirm('Clear canvas for everyone?')) return;
  ajaxPost(API, { action:'clear' }, function(){ ctx.clearRect(0,0,canvas.width,canvas.height); knownIds.clear(); lastTimestamp = 0; });
});

// download
document.getElementById('downloadBtn').addEventListener('click', function(){
  const a = document.createElement('a');
  a.download = 'paint.png';
  a.href = canvas.toDataURL('image/png');
  a.click();
});

// polling
setInterval(loadStrokes, POLL_MS);
window.onload = function(){ loadStrokes(); };

// resize behaviour: keep canvas size fixed (800x600). You can add responsive later.
</script>
</body>
</html>
