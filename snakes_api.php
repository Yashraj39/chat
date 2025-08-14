<?php
session_start();
header('Content-Type: application/json; charset=utf-8');
require 'conn.php';

if (!isset($conn) || !($conn instanceof mysqli)) {
    echo json_encode(['ok'=>false,'msg'=>'DB connection error']); exit;
}

function jout($arr){ echo json_encode($arr); exit; }
function nowsec(){ return time(); }

function fresh_state($room){
    return [
        "room"=>$room,
        "phase"=>"lobby",
        "players"=>[],
        "order"=>[],
        "turnIdx"=>0,
        "dice"=>0,
        "winner"=>null,
        "log"=>[],
        "boardSize"=>100,
        "snakes"=>[16=>6,47=>26,49=>11,56=>53,62=>19,64=>60,87=>24,93=>73,95=>75,98=>78],
        "ladders"=>[1=>38,4=>14,9=>31,21=>42,28=>84,36=>44,51=>67,71=>91,80=>100]
    ];
}

function add_log(&$S,$msg){
    $S['log'][]=['t'=>nowsec(),'msg'=>$msg];
    if(count($S['log'])>80) $S['log']=array_slice($S['log'],-80);
}

function table_exists($conn){
    $res=@mysqli_query($conn,"SHOW TABLES LIKE 'snakes_games'");
    return ($res && mysqli_num_rows($res)>0);
}
if(!table_exists($conn)) jout(['ok'=>false,'msg'=>'Table not found']);

function load_state($conn,$room){
    $stmt=mysqli_prepare($conn,"SELECT state FROM snakes_games WHERE room=? LIMIT 1");
    if(!$stmt) return null;
    mysqli_stmt_bind_param($stmt,"s",$room);
    mysqli_stmt_execute($stmt);
    mysqli_stmt_store_result($stmt);
    if(mysqli_stmt_num_rows($stmt)===0){mysqli_stmt_close($stmt); return null;}
    mysqli_stmt_bind_result($stmt,$state);
    mysqli_stmt_fetch($stmt);
    mysqli_stmt_close($stmt);
    return json_decode($state,true);
}

function save_state($conn,$room,$S){
    $json=json_encode($S);
    $stmt=mysqli_prepare($conn,"UPDATE snakes_games SET state=? WHERE room=?");
    if($stmt){
        mysqli_stmt_bind_param($stmt,"ss",$json,$room);
        mysqli_stmt_execute($stmt);
        if(mysqli_affected_rows($conn)===0){
            mysqli_stmt_close($stmt);
            $stmt2=mysqli_prepare($conn,"INSERT INTO snakes_games(room,state) VALUES(?,?)");
            if($stmt2){ mysqli_stmt_bind_param($stmt2,"ss",$room,$json); mysqli_stmt_execute($stmt2); mysqli_stmt_close($stmt2); }
        } else mysqli_stmt_close($stmt);
    } else {
        $r=mysqli_real_escape_string($conn,$room);
        $j=mysqli_real_escape_string($conn,$json);
        @mysqli_query($conn,"INSERT INTO snakes_games(room,state) VALUES('$r','$j')");
    }
}

function find_player_index($S,$user){
    foreach($S['players'] as $i=>$p) if($p['user']===$user) return $i;
    return -1;
}

$action = $_GET['action'] ?? '';
$room = preg_replace('/[^A-Za-z0-9_\-]/','', $_GET['room'] ?? '');

if($action==='setnick'){
    $nick=trim($_POST['nick']??'');
    if(!$nick) jout(['ok'=>false,'msg'=>'Nick required']);
    $_SESSION['username']=$nick;
    jout(['ok'=>true,'nick'=>$nick]);
}

$user=$_SESSION['username']??'';
if(!$user) jout(['ok'=>false,'msg'=>'Set nick via action=setnick']);

// CREATE
if($action==='create'){
    if(!$room) jout(['ok'=>false,'msg'=>'Room required']);
    $S=load_state($conn,$room);
    if($S!==null) jout(['ok'=>false,'msg'=>'Room exists']);
    $S=fresh_state($room);
    add_log($S,$user." created lobby ".$room);
    save_state($conn,$room,$S);
    jout(['ok'=>true,'state'=>$S]);
}

// JOIN
if($action==='join'){
    if(!$room) jout(['ok'=>false,'msg'=>'Room required']);
    $S=load_state($conn,$room);
    if($S===null) jout(['ok'=>false,'msg'=>'Room not found']);
    if($S['phase']!=='lobby') jout(['ok'=>false,'msg'=>'Match already started']);
    if(find_player_index($S,$user)!==-1) jout(['ok'=>true,'state'=>$S]);
    if(count($S['players'])>=4) jout(['ok'=>false,'msg'=>'Room full']);
    
    $S['players'][]=['user'=>$user,'pos'=>0,'joinedAt'=>nowsec()];
    add_log($S,$user." joined the game");

    // AUTO START when 4 players
    if(count($S['players'])===4){
        $order=[];
        foreach($S['players'] as $p) $order[]=$p['user'];
        $S['order']=$order;
        $S['turnIdx']=0;
        $S['dice']=0;
        $S['phase']='playing';
        add_log($S,"Match auto-started!");
    }

    save_state($conn,$room,$S);
    jout(['ok'=>true,'state'=>$S]);
}

// STATE
if($action==='state'){
    $S=load_state($conn,$room);
    if($S===null) jout(['ok'=>false,'msg'=>'Room not found']);
    jout(['ok'=>true,'state'=>$S]);
}

// ROLL
if($action==='roll'){
    $S=load_state($conn,$room);
    if($S===null) jout(['ok'=>false,'msg'=>'Room not found']);
    if($S['phase']!=='playing') jout(['ok'=>false,'msg'=>'Not playing']);
    if($S['order'][$S['turnIdx']]!==$user) jout(['ok'=>false,'msg'=>'Not your turn']);
    if($S['dice']!==0) jout(['ok'=>false,'msg'=>'Already rolled']);
    $roll=mt_rand(1,6);
    $S['dice']=$roll;
    add_log($S,$user." rolled a ".$roll);
    save_state($conn,$room,$S);
    jout(['ok'=>true,'state'=>$S]);
}

// MOVE
if($action==='move'){
    $S=load_state($conn,$room);
    if($S===null) jout(['ok'=>false,'msg'=>'Room not found']);
    if($S['phase']!=='playing') jout(['ok'=>false,'msg'=>'Not playing']);
    if($S['order'][$S['turnIdx']]!==$user) jout(['ok'=>false,'msg'=>'Not your turn']);
    $dice=$S['dice'];
    if($dice===0) jout(['ok'=>false,'msg'=>'Roll first']);
    
    $pi=find_player_index($S,$user);
    $pos=$S['players'][$pi]['pos'];
    $newPos=$pos+$dice;
    if($newPos>100) $newPos=$pos; // must land exactly on 100
    if(isset($S['snakes'][$newPos])) $newPos=$S['snakes'][$newPos];
    if(isset($S['ladders'][$newPos])) $newPos=$S['ladders'][$newPos];
    $S['players'][$pi]['pos']=$newPos;
    add_log($S,$user." moved to ".$newPos);
    
    // check winner
    if($newPos===100){ $S['winner']=$user; $S['phase']='finished'; add_log($S,"Winner: ".$user); }
    
    $S['dice']=0;
    if($S['phase']!=='finished') $S['turnIdx']=($S['turnIdx']+1)%count($S['order']);
    save_state($conn,$room,$S);
    jout(['ok'=>true,'state'=>$S]);
}

// LEAVE
if($action==='leave'){
    $S=load_state($conn,$room);
    if($S===null) jout(['ok'=>false,'msg'=>'Room not found']);
    $pi=find_player_index($S,$user);
    if($pi>=0){
        array_splice($S['players'],$pi,1);
        $S['order']=array_values(array_filter($S['order'],fn($u)=>$u!==$user));
        if(count($S['players'])===0) $S=fresh_state($room);
        add_log($S,$user." left");
        save_state($conn,$room,$S);
    }
    jout(['ok'=>true,'state'=>$S]);
}

jout(['ok'=>false,'msg'=>'Unknown action']);
