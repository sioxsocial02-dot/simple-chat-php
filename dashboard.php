<?php
date_default_timezone_set('Asia/Dhaka');
require_once __DIR__ . '/mail_helper.php';

$messages_file  = "messages.json";
$login_log_file = "login_log.json";
$visit_log_file = "visit_log.json";
$active_file    = "active_users.json";
$settings_file  = "settings.json";

$siteSettings   = loadSiteSettings($settings_file);
$active_timeout = (int)($siteSettings['logout_timeout'] ?? 120);

// Load data
$messages     = file_exists($messages_file)  ? json_decode(file_get_contents($messages_file),  true) : [];
$logs         = file_exists($login_log_file) ? json_decode(file_get_contents($login_log_file), true) : [];
$visits       = file_exists($visit_log_file) ? json_decode(file_get_contents($visit_log_file), true) : [];
$active_users = file_exists($active_file)    ? json_decode(file_get_contents($active_file),    true) : [];
$audit_log    = array_reverse($siteSettings['audit_log'] ?? []);

if(!is_array($messages))     $messages = [];
if(!is_array($logs))         $logs = [];
if(!is_array($visits))       $visits = [];
if(!is_array($active_users)) $active_users = [];

// ---- MESSAGE STATS ----
$totalMessages = count($messages);
$todayStr = date('Y-m-d');
$todayMessages = 0;
$uniqueNames = [];
$latestMsg = null;
foreach($messages as $m) {
    if(date('Y-m-d', $m['time']) === $todayStr) $todayMessages++;
    $nm = $m['name'] ?? '';
    if($nm) $uniqueNames[$nm] = ($uniqueNames[$nm] ?? 0) + 1;
    if(!$latestMsg || $m['time'] > $latestMsg['time']) $latestMsg = $m;
}
$uniqueNameCount = count($uniqueNames);
$recentMessages  = array_slice(array_reverse(array_values($messages)), 0, 10);

// ---- HOURLY ACTIVITY (24h distribution of all messages) ----
$hourly = array_fill(0, 24, 0);
$activeDays = [];
foreach($messages as $m) {
    $h = (int)date('G', $m['time']);
    $hourly[$h]++;
    $activeDays[date('Y-m-d', $m['time'])] = true;
}
$peakHour = array_search(max($hourly), $hourly);
$avgPerActiveDay = count($activeDays) ? round($totalMessages / count($activeDays), 1) : 0;

// ---- TOP SENDERS (leaderboard) ----
$topSenders = $uniqueNames;
arsort($topSenders);
$topSenders = array_slice($topSenders, 0, 8, true);
$topSenderMax = $topSenders ? max($topSenders) : 1;

// ---- NEW VISITORS TODAY ----
$firstSeen = [];
foreach($visits as $v) {
    $ip = $v['ip'] ?? '?';
    $d  = $v['date'] ?? '';
    if(!isset($firstSeen[$ip]) || $d < $firstSeen[$ip]) $firstSeen[$ip] = $d;
}
$newVisitorsToday = 0;
foreach($firstSeen as $ip=>$d) if($d === $todayStr) $newVisitorsToday++;

// ---- AVG MESSAGE LENGTH ----
$avgMsgLen = $totalMessages ? round(array_sum(array_map(fn($m)=>mb_strlen($m['content']??''), $messages)) / $totalMessages) : 0;

// ---- VISIT STATS ----
$stats = [];
foreach($logs as $entry) {
    $ip = $entry['ip'];
    $stats[$ip]['count']  = ($stats[$ip]['count'] ?? 0) + 1;
    $stats[$ip]['device'] = $entry['device'];
    $stats[$ip]['last']   = $entry['time'];
}
arsort($stats);

$now = time();
$online = []; $offline = [];
foreach($active_users as $ip => $info) {
    $diff = $now - $info['time'];
    if($diff <= $active_timeout) {
        $online[$ip] = ['device'=>$info['device'],'last'=>date("H:i:s",$info['time'])];
    } else {
        $mins=$diff/60; $secs=$diff%60;
        $offline[$ip] = ['device'=>$info['device'],'ago'=>($mins>0?floor($mins)."m {$secs}s":"{$secs}s")." আগে"];
    }
}

$daily = [];
$cutoff30 = strtotime('-30 days');
foreach($visits as $v) {
    if(($v['ts']??0)>=$cutoff30) { $d=$v['date']??''; $daily[$d]=($daily[$d]??0)+1; }
}
ksort($daily);

$ipVisits = [];
foreach($visits as $v) {
    $ip=$v['ip']??'?';
    if(!isset($ipVisits[$ip])) $ipVisits[$ip]=['count'=>0,'last_date'=>'','last_time'=>'','device'=>$v['device']??'?'];
    $ipVisits[$ip]['count']++;
    if($v['date'].$v['time']>$ipVisits[$ip]['last_date'].$ipVisits[$ip]['last_time']) {
        $ipVisits[$ip]['last_date']=$v['date']??'';
        $ipVisits[$ip]['last_time']=$v['time']??'';
        $ipVisits[$ip]['device']=$v['device']??'?';
    }
}
arsort($ipVisits);

$totalVisits = count($visits);
$uniqueIPs   = count($ipVisits);
$totalLogins = count($logs);
$onlineCount = count($online);

$devCount = ['Mobile'=>0,'Tablet'=>0,'Desktop'=>0,'Unknown'=>0];
foreach($visits as $v) { $d=$v['device']??'Unknown'; $devCount[$d]=($devCount[$d]??0)+1; }

$recentVisits = array_reverse(array_slice($visits,-50));

/* Helper function for Rank Badges */
function getRankBadge($cnt) {
    if ($cnt >= 50) return '<span class="badge badge-purple">🏆 Platinum</span>';
    if ($cnt >= 20) return '<span class="badge badge-yellow">🥇 Gold</span>';
    if ($cnt >= 5)  return '<span class="badge badge-blue">🥈 Silver</span>';
    return '<span class="badge badge-green">🥉 Bronze</span>';
}
?>
<!DOCTYPE html>
<html lang="bn">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width,initial-scale=1">
<title>Dashboard · Simple Chat</title>
<link href="https://fonts.googleapis.com/css2?family=Tiro+Bangla:ital@0;1&display=swap" rel="stylesheet">
<link rel="stylesheet" href="https://cdn-uicons.flaticon.com/2.6.0/uicons-regular-rounded/css/uicons-regular-rounded.css">
<style>
.fi{line-height:1;vertical-align:middle}
*,*::before,*::after{box-sizing:border-box;margin:0;padding:0}
:root{
  --bg:#0d1117;--bg2:#161b22;--bg3:#1c2433;--border:#2a3444;
  --text:#e6edf3;--muted:#8b949e;
  --teal:#00b89c;--teal-d:#007a68;--teal-g:rgba(0,184,156,.2);
  --blue:#58a6ff;--purple:#bc8cff;--orange:#f0883e;--green:#3fb950;--red:#f85149;--yellow:#e3b341;
}
html,body{height:100%}
body{font-family:'Tiro Bangla',serif;background:var(--bg);color:var(--text);min-height:100vh}
.dash-root{display:flex;flex-direction:column;min-height:100vh}
/* NAV */
.topnav{display:flex;align-items:center;gap:12px;padding:9px 20px;background:var(--bg2);border-bottom:1px solid var(--border);position:sticky;top:0;z-index:100}
.nav-logo{width:28px;height:28px;background:linear-gradient(135deg,var(--teal),var(--teal-d));border-radius:8px;display:flex;align-items:center;justify-content:center;font-size:.92rem;flex-shrink:0}
.nav-title{font-weight:700;font-size:.88rem;flex:1}
.nav-badge{font-size:.7rem;padding:2px 9px;background:var(--teal-g);border:1px solid var(--teal);color:var(--teal);border-radius:20px}
.nav-time{font-size:.72rem;color:var(--muted)}
.nav-links{display:flex;gap:8px}
.nav-link{text-decoration:none;color:var(--muted);font-size:.78rem;padding:4px 11px;border:1px solid var(--border);border-radius:8px;transition:color .2s,border-color .2s}
.nav-link:hover{color:var(--teal);border-color:var(--teal)}
.nav-link.admin{color:var(--orange);border-color:rgba(240,136,62,.4)}
.nav-link.admin:hover{color:var(--orange);border-color:var(--orange);background:rgba(240,136,62,.1)}
/* LAYOUT */
.dash-main{padding:24px;max-width:1200px;width:100%;margin:0 auto;flex:1}
/* TABS */
.tab-bar{display:flex;gap:6px;margin-bottom:22px;flex-wrap:wrap}
.tab-btn{padding:8px 18px;background:var(--bg3);border:1px solid var(--border);border-radius:20px;color:var(--muted);font-size:.85rem;font-family:inherit;cursor:pointer;transition:all .2s}
.tab-btn.active,.tab-btn:hover{background:var(--teal-g);border-color:var(--teal);color:var(--teal);transform:translateY(-1px)}
.tab-panel{display:none}
.tab-panel.active{display:block;animation:fadeIn .3s ease}
@keyframes fadeIn{from{opacity:0;transform:translateY(6px)}to{opacity:1;transform:translateY(0)}}
/* STAT CARDS */
.stat-grid{display:grid;grid-template-columns:repeat(auto-fit,minmax(165px,1fr));gap:14px;margin-bottom:28px}
.stat-card{background:var(--bg2);border:1px solid var(--border);border-radius:16px;padding:20px;display:flex;flex-direction:column;gap:6px;transition:border-color .2s,transform .2s;cursor:default}
.stat-card:hover{border-color:var(--teal);transform:translateY(-2px)}
.stat-icon{font-size:1.4rem;margin-bottom:2px}
.stat-label{font-size:.75rem;color:var(--muted);text-transform:uppercase;letter-spacing:.5px}
.stat-value{font-size:2rem;font-weight:700;line-height:1.1}
.stat-sub{font-size:.75rem;color:var(--muted)}
.c-teal{color:var(--teal)}.c-blue{color:var(--blue)}.c-green{color:var(--green)}.c-orange{color:var(--orange)}.c-purple{color:var(--purple)}.c-yellow{color:var(--yellow)}
/* SECTION */
.section{margin-bottom:28px}
.section-header{display:flex;align-items:center;gap:10px;margin-bottom:14px}
.section-title{font-size:1rem;font-weight:700}
.section-count{font-size:.75rem;color:var(--muted);background:var(--bg3);border:1px solid var(--border);padding:2px 8px;border-radius:20px}
.section-line{flex:1;height:1px;background:var(--border)}
/* CHART */
.chart-card{background:var(--bg2);border:1px solid var(--border);border-radius:16px;padding:20px;margin-bottom:28px}
.chart-title{font-size:.9rem;font-weight:600;margin-bottom:16px}
.bar-chart{display:flex;align-items:flex-end;gap:4px;height:100px;overflow-x:auto;padding-bottom:4px}
.bar-col{display:flex;flex-direction:column;align-items:center;gap:4px;flex:1;min-width:28px}
.bar-col .bar{width:100%;background:linear-gradient(180deg,var(--teal),var(--teal-d));border-radius:4px 4px 0 0;min-height:2px;cursor:default}
.bar-col .bar:hover{opacity:.8}
.bar-col .bar-label{font-size:.6rem;color:var(--muted);text-align:center;transform:rotate(-35deg);white-space:nowrap}
/* TABLE */
.table-wrap{background:var(--bg2);border:1px solid var(--border);border-radius:16px;overflow:hidden;overflow-x:auto}
table{width:100%;border-collapse:collapse;min-width:400px}
thead tr{background:var(--bg3)}
th{padding:10px 14px;text-align:left;font-size:.78rem;font-weight:600;color:var(--muted);text-transform:uppercase;letter-spacing:.5px;border-bottom:1px solid var(--border);white-space:nowrap}
td{padding:10px 14px;font-size:.87rem;border-bottom:1px solid var(--border)}
tr:last-child td{border-bottom:none}
tbody tr{transition:background .15s}
tbody tr:hover{background:var(--bg3)}
.badge{display:inline-block;padding:2px 8px;border-radius:20px;font-size:.72rem;font-weight:600}
.badge-green{background:rgba(63,185,80,.15);color:var(--green);border:1px solid rgba(63,185,80,.3)}
.badge-orange{background:rgba(240,136,62,.15);color:var(--orange);border:1px solid rgba(240,136,62,.3)}
.badge-blue{background:rgba(88,166,255,.15);color:var(--blue);border:1px solid rgba(88,166,255,.3)}
.badge-purple{background:rgba(188,140,255,.15);color:var(--purple);border:1px solid rgba(188,140,255,.3)}
.badge-red{background:rgba(248,81,73,.15);color:var(--red);border:1px solid rgba(248,81,73,.3)}
.badge-yellow{background:rgba(227,179,65,.15);color:var(--yellow);border:1px solid rgba(227,179,65,.3)}
.badge-teal{background:var(--teal-g);color:var(--teal);border:1px solid var(--teal)}
.ip-mono{font-family:monospace;color:var(--teal);font-size:.85rem}
.no-data{padding:32px;text-align:center;color:var(--muted);font-size:.88rem}
/* DEVICE VISUAL BAR */
.device-progress-bar{display:flex;height:10px;border-radius:6px;overflow:hidden;background:var(--bg3);margin-bottom:12px}
.device-progress-segment{height:100%;transition:width .4s ease}
.device-row{display:flex;gap:10px;flex-wrap:wrap;margin-bottom:8px}
.device-item{display:flex;align-items:center;gap:7px;background:var(--bg3);border:1px solid var(--border);border-radius:10px;padding:8px 14px;font-size:.82rem}
.device-dot{width:10px;height:10px;border-radius:50%;flex-shrink:0}
/* ONLINE */
.online-dot{display:inline-block;width:8px;height:8px;border-radius:50%;background:var(--green);margin-right:5px;animation:blink 2s infinite}
.offline-dot{display:inline-block;width:8px;height:8px;border-radius:50%;background:var(--red);margin-right:5px}
@keyframes blink{50%{opacity:.3}}
/* LEADERBOARD */
.leaderboard{display:flex;flex-direction:column;gap:10px}
.lb-row{display:flex;align-items:center;gap:12px;background:var(--bg2);border:1px solid var(--border);border-radius:12px;padding:10px 14px;transition:border-color .2s}
.lb-row:hover{border-color:var(--teal)}
.lb-rank{font-size:.85rem;font-weight:700;color:var(--muted);width:26px;flex-shrink:0}
.lb-row:nth-child(1) .lb-rank{color:var(--yellow)}
.lb-row:nth-child(2) .lb-rank{color:#c8c8d0}
.lb-row:nth-child(3) .lb-rank{color:#cd8a4e}
.lb-info{flex:1;min-width:0}
.lb-name{font-size:.85rem;font-weight:600;margin-bottom:5px;overflow:hidden;text-overflow:ellipsis;white-space:nowrap;display:flex;align-items:center;gap:8px}
.lb-bar-track{height:6px;background:var(--bg3);border-radius:4px;overflow:hidden}
.lb-bar-fill{height:100%;background:linear-gradient(90deg,var(--teal),var(--teal-d));border-radius:4px;transition:width .4s ease}
.lb-count{font-size:.9rem;font-weight:700;color:var(--teal);flex-shrink:0;min-width:30px;text-align:right}
/* SEARCH BAR */
.search-bar{display:flex;gap:10px;margin-bottom:16px;flex-wrap:wrap}
.search-bar input,.search-bar select{padding:10px 14px;background:var(--bg3);border:1px solid var(--border);border-radius:10px;color:var(--text);font-size:.88rem;font-family:inherit;flex:1;min-width:140px}
.search-bar input:focus,.search-bar select:focus{outline:none;border-color:var(--teal)}
/* MSG CARD */
.msg-card{background:var(--bg2);border:1px solid var(--border);border-radius:14px;padding:14px 16px;margin-bottom:10px;transition:border-color .2s}
.msg-card:hover{border-color:var(--border)}
.msg-card-header{display:flex;align-items:center;gap:10px;margin-bottom:8px;flex-wrap:wrap}
.msg-sender{font-weight:600;color:var(--teal);font-size:.88rem}
.msg-time{font-size:.75rem;color:var(--muted)}
.msg-body{color:var(--text);font-size:.9rem;line-height:1.5;word-break:break-word}
.msg-tags{display:flex;gap:5px;margin-top:8px;flex-wrap:wrap}
/* FOOTER */
.dash-footer{text-align:center;padding:16px;color:var(--muted);font-size:.78rem;border-top:1px solid var(--border)}
/* REFRESH TOGGLE */
.refresh-toggle{display:flex;align-items:center;gap:6px;font-size:.76rem;color:var(--muted);cursor:pointer;
  padding:5px 10px;border:1px solid var(--border);border-radius:20px;transition:border-color .2s,color .2s;user-select:none}
.refresh-toggle:hover{border-color:var(--teal);color:var(--teal)}
.refresh-toggle.paused{border-color:var(--yellow);color:var(--yellow)}
.search-bar button{flex:0 0 auto}
@media(max-width:600px){
  .topnav{padding:8px 12px;flex-wrap:wrap}
  .dash-main{padding:14px}
  .stat-value{font-size:1.6rem}
  .nav-links{gap:4px}
  .search-bar{flex-direction:column}
  .search-bar input,.search-bar select,.search-bar button{width:100%}
  .tab-btn{padding:7px 13px;font-size:.8rem}
  .stat-grid{gap:10px}
}
@media(max-width:400px){
  .stat-grid{grid-template-columns:repeat(2,1fr)}
  .nav-title{font-size:.9rem}
}
</style>
</head>
<body>
<div class="dash-root">

<nav class="topnav">
  <div class="nav-logo"><i class="fi fi-rr-dashboard"></i></div>
  <div class="nav-title">Tutor Dashboard</div>
  <?php if($onlineCount): ?>
  <div class="nav-badge"><i class="fi fi-rr-circle-small" style="color:var(--online, #3fb950)"></i> <?= $onlineCount ?> Online</div>
  <?php endif; ?>
  <div class="nav-time" id="navTime"></div>
  <div class="refresh-toggle" id="refreshToggle" onclick="toggleAutoRefresh()" title="অটো-রিফ্রেশ চালু/বন্ধ করুন"><i class="fi fi-rr-refresh"></i> <span id="refreshLabel">অটো-রিফ্রেশ (১ মিনিট)</span></div>
  <div class="nav-links">
    <button type="button" class="nav-link" style="background:none;cursor:pointer;font-family:inherit" onclick="downloadBackup()" title="সব ডেটার ব্যাকআপ ডাউনলোড করুন"><i class="fi fi-rr-download"></i> ব্যাকআপ</button>
    <a class="nav-link admin" href="admin.php"><i class="fi fi-rr-lock"></i> Admin</a>
    <a class="nav-link" href="index.php"><i class="fi fi-rr-arrow-left"></i> চ্যাট</a>
  </div>
</nav>

<div class="dash-main">

  <!-- TABS -->
  <div class="tab-bar">
    <button class="tab-btn active" data-tab="overview"><i class="fi fi-rr-stats"></i> সারসংক্ষেপ</button>
    <button class="tab-btn" data-tab="messages"><i class="fi fi-rr-comment"></i> বার্তা</button>
    <button class="tab-btn" data-tab="users"><i class="fi fi-rr-users"></i> ব্যবহারকারী</button>
    <button class="tab-btn" data-tab="visits"><i class="fi fi-rr-globe"></i> ভিজিট</button>
    <button class="tab-btn" data-tab="audit"><i class="fi fi-rr-shield-check"></i> অডিট লগ (<?= count($audit_log) ?>)</button>
  </div>

  <!-- ========= OVERVIEW TAB ========= -->
  <div class="tab-panel active" id="tab-overview">

    <!-- STAT CARDS: Messages -->
    <div class="stat-grid">
      <div class="stat-card">
        <div class="stat-icon"><i class="fi fi-rr-comment"></i></div>
        <div class="stat-label">মোট বার্তা</div>
        <div class="stat-value c-teal"><?= $totalMessages ?></div>
        <div class="stat-sub">সকল সময়ের</div>
      </div>
      <div class="stat-card">
        <div class="stat-icon"><i class="fi fi-rr-calendar"></i></div>
        <div class="stat-label">আজকের বার্তা</div>
        <div class="stat-value c-green"><?= $todayMessages ?></div>
        <div class="stat-sub"><?= date('d M Y') ?></div>
      </div>
      <div class="stat-card">
        <div class="stat-icon"><i class="fi fi-rr-user"></i></div>
        <div class="stat-label">অনন্য প্রেরক</div>
        <div class="stat-value c-blue"><?= $uniqueNameCount ?></div>
        <div class="stat-sub">ভিন্ন নাম</div>
      </div>
      <div class="stat-card">
        <div class="stat-icon"><i class="fi fi-rr-globe"></i></div>
        <div class="stat-label">মোট ভিজিট</div>
        <div class="stat-value c-purple"><?= number_format($totalVisits) ?></div>
        <div class="stat-sub">৫ মাসের রেকর্ড</div>
      </div>
      <div class="stat-card">
        <div class="stat-icon"><i class="fi fi-rr-key"></i></div>
        <div class="stat-label">মোট লগইন</div>
        <div class="stat-value c-orange"><?= $totalLogins ?></div>
        <div class="stat-sub">সফল প্রবেশ</div>
      </div>
      <div class="stat-card">
        <div class="stat-icon"><i class="fi fi-rr-circle-small" style="color:var(--online, #3fb950)"></i></div>
        <div class="stat-label">এখন অনলাইন</div>
        <div class="stat-value c-green"><?= $onlineCount ?></div>
        <div class="stat-sub">সক্রিয় ব্যবহারকারী</div>
      </div>
      <div class="stat-card">
        <div class="stat-icon"><i class="fi fi-rr-chart-histogram"></i></div>
        <div class="stat-label">গড় বার্তা/দিন</div>
        <div class="stat-value c-teal"><?= $avgPerActiveDay ?></div>
        <div class="stat-sub">সক্রিয় দিনগুলোতে</div>
      </div>
      <div class="stat-card">
        <div class="stat-icon"><i class="fi fi-rr-clock"></i></div>
        <div class="stat-label">ব্যস্ততম সময়</div>
        <div class="stat-value c-purple"><?= $totalMessages ? sprintf('%02d:00', $peakHour) : '—' ?></div>
        <div class="stat-sub">সর্বোচ্চ বার্তা</div>
      </div>
      <div class="stat-card">
        <div class="stat-icon"><i class="fi fi-rr-user-add"></i></div>
        <div class="stat-label">নতুন ভিজিটর</div>
        <div class="stat-value c-blue"><?= $newVisitorsToday ?></div>
        <div class="stat-sub">আজকের</div>
      </div>
    </div>

    <!-- RECENT MESSAGES -->
    <?php if(!empty($recentMessages)): ?>
    <div class="section">
      <div class="section-header">
        <div class="section-title"><i class="fi fi-rr-comment"></i> সাম্প্রতিক বার্তা</div>
        <div class="section-count">সর্বশেষ <?= count($recentMessages) ?>টি</div>
        <div class="section-line"></div>
      </div>
      <?php foreach($recentMessages as $m): ?>
      <?php
        $hidden   = $m['hidden']   ?? false;
        $pinned   = $m['pinned']   ?? false;
        $archived = $m['archived'] ?? false;
        $tags     = $m['tags']     ?? [];
      ?>
      <div class="msg-card" style="<?= $hidden?'opacity:.5':'' ?>">
        <div class="msg-card-header">
          <span class="msg-sender"><i class="fi fi-rr-user"></i> <?= htmlspecialchars($m['name']??'—') ?></span>
          <span class="msg-time"><?= date('d M Y, H:i', $m['time']) ?></span>
          <?php if($pinned): ?><span class="badge badge-yellow"><i class="fi fi-rr-bookmark"></i> Pinned</span><?php endif; ?>
          <?php if($hidden): ?><span class="badge badge-red"><i class="fi fi-rr-eye"></i> Hidden</span><?php endif; ?>
          <?php if($archived): ?><span class="badge badge-orange"><i class="fi fi-rr-box"></i> Archived</span><?php endif; ?>
          <?php foreach($tags as $tag): ?><span class="badge badge-teal"><?= htmlspecialchars($tag) ?></span><?php endforeach; ?>
        </div>
        <div class="msg-body"><?= htmlspecialchars($m['content']??'') ?></div>
      </div>
      <?php endforeach; ?>
    </div>
    <?php endif; ?>

    <!-- DAILY CHART -->
    <?php if(!empty($daily)): ?>
    <div class="chart-card">
      <div class="chart-title"><i class="fi fi-rr-stats"></i> দৈনিক ভিজিট (গত ৩০ দিন)</div>
      <div class="bar-chart" id="barChart"></div>
    </div>
    <?php endif; ?>

    <!-- HOURLY ACTIVITY -->
    <?php if($totalMessages>0): ?>
    <div class="chart-card">
      <div class="chart-title"><i class="fi fi-rr-clock"></i> ২৪-ঘন্টাভিত্তিক বার্তা পিক-আওয়ার এনালাইসিস</div>
      <div class="bar-chart" id="hourlyChart" style="height:90px"></div>
    </div>
    <?php endif; ?>

    <!-- TOP SENDERS LEADERBOARD -->
    <?php if(!empty($topSenders)): ?>
    <div class="section">
      <div class="section-header">
        <div class="section-title"><i class="fi fi-rr-trophy"></i> শীর্ষ সক্রিয় প্রেরক লিডারবোর্ড</div>
        <div class="section-line"></div>
      </div>
      <div class="leaderboard">
        <?php $vListLower = array_map('mb_strtolower', $siteSettings['verified_users'] ?? []); $rank=1; foreach($topSenders as $nm=>$cnt): 
          $isVer = in_array(mb_strtolower($nm), $vListLower, true);
        ?>
        <div class="lb-row">
          <div class="lb-rank">#<?= $rank++ ?></div>
          <div class="lb-info">
            <div class="lb-name"><?= htmlspecialchars($nm) ?><?= $isVer ? getInstagramVerifiedBadgeSvg() : '' ?> <?= getRankBadge($cnt) ?></div>
            <div class="lb-bar-track"><div class="lb-bar-fill" style="width:<?= round($cnt/$topSenderMax*100) ?>%"></div></div>
          </div>
          <div class="lb-count"><?= $cnt ?>টি</div>
        </div>
        <?php endforeach; ?>
      </div>
    </div>
    <?php endif; ?>

    <!-- DEVICE BREAKDOWN VISUAL BAR -->
    <?php if($totalVisits>0): ?>
    <div class="section">
      <div class="section-header">
        <div class="section-title"><i class="fi fi-rr-mobile"></i> ডিভাইস ভিত্তিক ব্যবহারকারী অনুপাত</div>
        <div class="section-line"></div>
      </div>
      <div class="device-progress-bar">
        <?php
          $dColors=['Mobile'=>'#00b89c','Desktop'=>'#58a6ff','Tablet'=>'#bc8cff','Unknown'=>'#8b949e'];
          foreach($devCount as $dk=>$dv):
            if($dv==0) continue;
            $pct = $totalVisits ? round($dv/$totalVisits*100, 1) : 0;
        ?>
        <div class="device-progress-segment" style="width:<?= $pct ?>%;background:<?= $dColors[$dk]??'#888' ?>" title="<?= $dk ?>: <?= $dv ?> (<?= $pct ?>%)"></div>
        <?php endforeach; ?>
      </div>
      <div class="device-row">
        <?php $dEmoji=['Mobile'=>'<i class="fi fi-rr-mobile"></i>','Desktop'=>'<i class="fi fi-rr-laptop"></i>','Tablet'=>'<i class="fi fi-rr-tablet"></i>','Unknown'=>'<i class="fi fi-rr-interrogation"></i>'];
              foreach($devCount as $dk=>$dv): if($dv==0) continue; ?>
        <div class="device-item">
          <div class="device-dot" style="background:<?= $dColors[$dk]??'#888' ?>"></div>
          <?= $dEmoji[$dk]??'' ?> <?= $dk ?>
          <strong style="color:<?= $dColors[$dk]??'#888' ?>"><?= $dv ?></strong>
          <span style="color:var(--muted);font-size:.72rem">(<?= $totalVisits?round($dv/$totalVisits*100):0 ?>%)</span>
        </div>
        <?php endforeach; ?>
      </div>
    </div>
    <?php endif; ?>

    <!-- ONLINE NOW -->
    <div class="section">
      <div class="section-header">
        <div class="section-title"><span class="online-dot"></span>এখন অনলাইন</div>
        <div class="section-count"><?= count($online) ?></div>
        <div class="section-line"></div>
      </div>
      <div class="table-wrap">
        <?php if(empty($online)): ?>
        <div class="no-data">বর্তমানে কেউ অনলাইন নেই।</div>
        <?php else: ?>
        <table>
          <thead><tr><th>IP ঠিকানা</th><th>ডিভাইস</th><th>সর্বশেষ সক্রিয়</th><th>অবস্থা</th></tr></thead>
          <tbody>
          <?php foreach($online as $ip=>$d): ?>
          <tr>
            <td><span class="ip-mono"><?= htmlspecialchars($ip) ?></span></td>
            <td><?= htmlspecialchars($d['device']) ?></td>
            <td><?= htmlspecialchars($d['last']) ?></td>
            <td><span class="badge badge-green"><i class="fi fi-rr-circle-small" style="color:var(--online, #3fb950)"></i> অনলাইন</span></td>
          </tr>
          <?php endforeach; ?>
          </tbody>
        </table>
        <?php endif; ?>
      </div>
    </div>

  </div><!-- /tab-overview -->

  <!-- ========= MESSAGES TAB ========= -->
  <div class="tab-panel" id="tab-messages">
    <div class="section-header">
      <div class="section-title"><i class="fi fi-rr-comment"></i> সব বার্তা</div>
      <div class="section-count"><?= $totalMessages ?></div>
      <div class="section-line"></div>
    </div>

    <!-- Search & Filter -->
    <div class="search-bar">
      <input type="text" id="msgSearch" placeholder="বার্তায় খুঁজুন...">
      <select id="msgFilterName">
        <option value="">সব প্রেরক</option>
        <?php foreach(array_keys($uniqueNames) as $n): ?>
        <option value="<?= htmlspecialchars($n) ?>"><?= htmlspecialchars($n) ?></option>
        <?php endforeach; ?>
      </select>
      <select id="msgSort">
        <option value="newest">নতুন আগে</option>
        <option value="oldest">পুরনো আগে</option>
      </select>
      <button type="button" class="action-btn" style="padding:10px 14px;background:var(--bg3);border:1px solid var(--border);border-radius:10px;color:var(--text);font-size:.88rem;font-family:inherit;cursor:pointer" onclick="exportMsgsCsv()"><i class="fi fi-rr-upload"></i> CSV এক্সপোর্ট</button>
    </div>

    <div id="msgListContainer">
      <?php $allMsgs = array_reverse(array_values($messages)); ?>
      <?php foreach($allMsgs as $m): ?>
      <?php
        $hidden   = $m['hidden']   ?? false;
        $pinned   = $m['pinned']   ?? false;
        $archived = $m['archived'] ?? false;
        $tags     = $m['tags']     ?? [];
        $src      = $m['source']   ?? 'chat';
      ?>
      <div class="msg-card" 
           data-name="<?= htmlspecialchars(strtolower($m['name']??'')) ?>"
           data-text="<?= htmlspecialchars(strtolower($m['content']??'')) ?>"
           data-time="<?= $m['time'] ?>"
           style="<?= $hidden?'opacity:.45':'' ?>">
        <div class="msg-card-header">
          <span class="msg-sender"><i class="fi fi-rr-user"></i> <?= htmlspecialchars($m['name']??'—') ?></span>
          <span class="msg-time"><?= date('d M Y, H:i', $m['time']) ?></span>
          <span style="font-size:.7rem;color:var(--muted)">#<?= $m['id'] ?></span>
          <?php if($pinned): ?><span class="badge badge-yellow"><i class="fi fi-rr-bookmark"></i></span><?php endif; ?>
          <?php if($hidden): ?><span class="badge badge-red"><i class="fi fi-rr-eye"></i> Hidden</span><?php endif; ?>
          <?php if($archived): ?><span class="badge badge-orange"><i class="fi fi-rr-box"></i></span><?php endif; ?>
          <?php foreach($tags as $tag): ?><span class="badge badge-teal"><?= htmlspecialchars($tag) ?></span><?php endforeach; ?>
        </div>
        <div class="msg-body"><?= htmlspecialchars($m['content']??'') ?></div>
      </div>
      <?php endforeach; ?>
    </div>
    <div id="msgEmpty" style="display:none" class="no-data">কোনো বার্তা পাওয়া যায়নি।</div>
  </div><!-- /tab-messages -->

  <!-- ========= USERS TAB ========= -->
  <div class="tab-panel" id="tab-users">
    <div class="section-header">
      <div class="section-title"><i class="fi fi-rr-users"></i> প্রেরক তালিকা</div>
      <div class="section-count"><?= $uniqueNameCount ?> জন</div>
      <div class="section-line"></div>
    </div>
    <?php if(empty($uniqueNames)): ?>
    <div class="no-data">কোনো বার্তা প্রেরক নেই।</div>
    <?php else: ?>
    <div class="table-wrap">
      <table>
        <thead><tr><th>#</th><th>নাম</th><th>মোট বার্তা</th><th>শেয়ার</th><th>র‍্যাঙ্ক</th><th>কার্যক্রম</th></tr></thead>
        <tbody>
        <?php arsort($uniqueNames); $ri=1; foreach($uniqueNames as $nm=>$cnt): ?>
        <tr>
          <td style="color:var(--muted)"><?= $ri++ ?></td>
          <td><strong><?= htmlspecialchars($nm) ?></strong></td>
          <td><strong style="color:var(--teal)"><?= $cnt ?></strong></td>
          <td style="color:var(--muted)"><?= $totalMessages?round($cnt/$totalMessages*100):0 ?>%</td>
          <td><?= getRankBadge($cnt) ?></td>
          <td>
            <button class="badge badge-blue" style="cursor:pointer;border:none;font-family:inherit"
                    onclick="filterByUser('<?= htmlspecialchars(addslashes($nm)) ?>')">
              <i class="fi fi-rr-comment"></i> বার্তা দেখুন
            </button>
          </td>
        </tr>
        <?php endforeach; ?>
        </tbody>
      </table>
    </div>
    <?php endif; ?>
  </div><!-- /tab-users -->

  <!-- ========= VISITS TAB ========= -->
  <div class="tab-panel" id="tab-visits">
    <!-- IP Visit Report -->
    <div class="section">
      <div class="section-header">
        <div class="section-title"><i class="fi fi-rr-globe"></i> IP ভিজিট রিপোর্ট (৫ মাস)</div>
        <div class="section-count"><?= count($ipVisits) ?> IP</div>
        <div class="section-line"></div>
        <button type="button" class="action-btn" style="padding:6px 12px;background:var(--bg3);border:1px solid var(--border);border-radius:9px;color:var(--text);font-size:.78rem;font-family:inherit;cursor:pointer;white-space:nowrap" onclick="exportIpCsv()"><i class="fi fi-rr-upload"></i> CSV</button>
      </div>
      <div class="table-wrap">
        <?php if(empty($ipVisits)): ?>
        <div class="no-data">কোনো ভিজিট ডেটা নেই।</div>
        <?php else: ?>
        <table>
          <thead><tr><th>#</th><th>IP ঠিকানা</th><th>ডিভাইস</th><th>মোট ভিজিট</th><th>শেষ তারিখ</th><th>শেষ সময়</th></tr></thead>
          <tbody>
          <?php $ri=1; foreach($ipVisits as $ip=>$d): ?>
          <tr>
            <td style="color:var(--muted)"><?= $ri++ ?></td>
            <td><span class="ip-mono"><?= htmlspecialchars($ip) ?></span></td>
            <td>
              <?php
              $bmap=['Mobile'=>'badge-green','Desktop'=>'badge-blue','Tablet'=>'badge-purple'];
              $emap=['Mobile'=>'<i class="fi fi-rr-mobile"></i>','Desktop'=>'<i class="fi fi-rr-laptop"></i>','Tablet'=>'<i class="fi fi-rr-tablet"></i>'];
              $bc=$bmap[$d['device']]??'badge-orange';
              $em=$emap[$d['device']]??'<i class="fi fi-rr-interrogation"></i>';
              ?>
              <span class="badge <?= $bc ?>"><?= $em ?> <?= htmlspecialchars($d['device']) ?></span>
            </td>
            <td><strong style="color:var(--teal)"><?= $d['count'] ?></strong></td>
            <td><?= htmlspecialchars($d['last_date']) ?></td>
            <td style="color:var(--muted)"><?= htmlspecialchars($d['last_time']) ?></td>
          </tr>
          <?php endforeach; ?>
          </tbody>
        </table>
        <?php endif; ?>
      </div>
    </div>

    <!-- Recent Visits -->
    <div class="section">
      <div class="section-header">
        <div class="section-title"><i class="fi fi-rr-clock"></i> সাম্প্রতিক ভিজিট</div>
        <div class="section-count">সর্বশেষ ৫০টি</div>
        <div class="section-line"></div>
      </div>
      <div class="table-wrap">
        <?php if(empty($recentVisits)): ?>
        <div class="no-data">কোনো ভিজিট লগ নেই।</div>
        <?php else: ?>
        <table>
          <thead><tr><th>IP ঠিকানা</th><th>ডিভাইস</th><th>তারিখ</th><th>সময়</th></tr></thead>
          <tbody>
          <?php foreach($recentVisits as $v): ?>
          <tr>
            <td><span class="ip-mono"><?= htmlspecialchars($v['ip']??'?') ?></span></td>
            <td>
              <?php $dev=$v['device']??'Unknown';
              $bc=['Mobile'=>'badge-green','Desktop'=>'badge-blue','Tablet'=>'badge-purple'][$dev]??'badge-orange';
              $em=['Mobile'=>'<i class="fi fi-rr-mobile"></i>','Desktop'=>'<i class="fi fi-rr-laptop"></i>','Tablet'=>'<i class="fi fi-rr-tablet"></i>'][$dev]??'<i class="fi fi-rr-interrogation"></i>'; ?>
              <span class="badge <?= $bc ?>"><?= $em ?> <?= htmlspecialchars($dev) ?></span>
            </td>
            <td><?= htmlspecialchars($v['date']??'?') ?></td>
            <td style="color:var(--muted)"><?= htmlspecialchars($v['time']??'?') ?></td>
          </tr>
          <?php endforeach; ?>
          </tbody>
        </table>
        <?php endif; ?>
      </div>
    </div>

    <!-- Login History -->
    <div class="section">
      <div class="section-header">
        <div class="section-title"><i class="fi fi-rr-key"></i> লগইন ইতিহাস (৬০ দিন)</div>
        <div class="section-count"><?= count($logs) ?></div>
        <div class="section-line"></div>
      </div>
      <div class="table-wrap">
        <?php if(empty($logs)): ?>
        <div class="no-data">কোনো লগইন ডেটা নেই।</div>
        <?php else: ?>
        <table>
          <thead><tr><th>IP ঠিকানা</th><th>ডিভাইস</th><th>তারিখ ও সময়</th></tr></thead>
          <tbody>
          <?php foreach(array_reverse($logs) as $l): ?>
          <tr>
            <td><span class="ip-mono"><?= htmlspecialchars($l['ip']) ?></span></td>
            <td><?php $dev=$l['device'];
              $bc=['Mobile'=>'badge-green','Desktop'=>'badge-blue','Tablet'=>'badge-purple'][$dev]??'badge-orange';
              $em=['Mobile'=>'<i class="fi fi-rr-mobile"></i>','Desktop'=>'<i class="fi fi-rr-laptop"></i>','Tablet'=>'<i class="fi fi-rr-tablet"></i>'][$dev]??'<i class="fi fi-rr-interrogation"></i>'; ?>
              <span class="badge <?= $bc ?>"><?= $em ?> <?= htmlspecialchars($dev) ?></span>
            </td>
            <td><?= htmlspecialchars($l['time']) ?></td>
          </tr>
          <?php endforeach; ?>
          </tbody>
        </table>
        <?php endif; ?>
      </div>
    </div>

    <!-- Offline -->
    <?php if(!empty($offline)): ?>
    <div class="section">
      <div class="section-header">
        <div class="section-title"><span class="offline-dot"></span>সম্প্রতি অফলাইন</div>
        <div class="section-count"><?= count($offline) ?></div>
        <div class="section-line"></div>
      </div>
      <div class="table-wrap">
        <table>
          <thead><tr><th>IP ঠিকানা</th><th>ডিভাইস</th><th>কতক্ষণ আগে</th></tr></thead>
          <tbody>
          <?php foreach($offline as $ip=>$d): ?>
          <tr>
            <td><span class="ip-mono"><?= htmlspecialchars($ip) ?></span></td>
            <td><?= htmlspecialchars($d['device']) ?></td>
            <td style="color:var(--muted)"><?= htmlspecialchars($d['ago']) ?></td>
          </tr>
          <?php endforeach; ?>
          </tbody>
        </table>
      </div>
    </div>
    <?php endif; ?>
  </div><!-- /tab-visits -->

  <!-- ========= AUDIT LOG TAB ========= -->
  <div class="tab-panel" id="tab-audit">
    <div class="section-header">
      <div class="section-title"><i class="fi fi-rr-shield-check"></i> সিকিউরিটি অডিট ও কার্যকলাপ ইতিহাস</div>
      <div class="section-count"><?= count($audit_log) ?>টি কার্যকলাপ</div>
      <div class="section-line"></div>
    </div>
    <div class="table-wrap">
      <?php if(empty($audit_log)): ?>
      <div class="no-data">এখনো কোনো সিকিউরিটি অডিট রেকর্ড জমা হয়নি।</div>
      <?php else: ?>
      <table>
        <thead><tr><th>সময়</th><th>কার্যক্রম</th><th>বিবরণ</th><th>IP ঠিকানা</th></tr></thead>
        <tbody>
        <?php foreach($audit_log as $entry): ?>
        <tr>
          <td style="white-space:nowrap;color:var(--muted)"><?= htmlspecialchars($entry['timestamp'] ?? '') ?></td>
          <td><strong style="color:var(--orange)"><?= htmlspecialchars($entry['action'] ?? '') ?></strong></td>
          <td><?= htmlspecialchars($entry['details'] ?? '—') ?></td>
          <td><span class="ip-mono"><?= htmlspecialchars($entry['ip'] ?? 'UNKNOWN') ?></span></td>
        </tr>
        <?php endforeach; ?>
        </tbody>
      </table>
      <?php endif; ?>
    </div>
  </div><!-- /tab-audit -->

</div><!-- dash-main -->

<div class="dash-footer">
  Tutor Dashboard · ডেটা সংরক্ষণ ৫ মাস · Asia/Dhaka
</div>
</div>

<script>
// Clock
function tick(){const n=new Date();document.getElementById('navTime').textContent=n.toLocaleDateString('bn-BD')+' '+n.toLocaleTimeString('bn-BD')}
tick();setInterval(tick,1000);

// Bar chart
const daily=<?= json_encode($daily) ?>;
const keys=Object.keys(daily),vals=Object.values(daily),max=Math.max(...vals,1);
const chart=document.getElementById('barChart');
if(chart){
  keys.forEach((k,i)=>{
    const pct=Math.round(vals[i]/max*100);
    const col=document.createElement('div');col.className='bar-col';
    col.innerHTML=`<div class="bar" style="height:${pct}%" title="${k}: ${vals[i]} ভিজিট"></div><span class="bar-label">${k.slice(5)}</span>`;
    chart.appendChild(col);
  });
  chart.scrollLeft=chart.scrollWidth;
}

// Hourly activity chart
const hourly=<?= json_encode(array_values($hourly)) ?>;
const hchart=document.getElementById('hourlyChart');
if(hchart){
  const hmax=Math.max(...hourly,1);
  hourly.forEach((v,h)=>{
    const pct=Math.round(v/hmax*100);
    const col=document.createElement('div');col.className='bar-col';
    const label=(h.toString().padStart(2,'0'))+':00';
    col.innerHTML=`<div class="bar" style="height:${pct}%;background:linear-gradient(180deg,var(--purple),#7c5cd6)" title="${label}: ${v} বার্তা"></div><span class="bar-label">${h}</span>`;
    hchart.appendChild(col);
  });
}

// Tabs
document.querySelectorAll('.tab-btn').forEach(btn=>{
  btn.addEventListener('click',()=>{
    document.querySelectorAll('.tab-btn').forEach(b=>b.classList.remove('active'));
    document.querySelectorAll('.tab-panel').forEach(p=>p.classList.remove('active'));
    btn.classList.add('active');
    document.getElementById('tab-'+btn.dataset.tab).classList.add('active');
  });
});

// Message search/filter
const msgSearch=document.getElementById('msgSearch'),
      msgFilterName=document.getElementById('msgFilterName'),
      msgSort=document.getElementById('msgSort'),
      msgContainer=document.getElementById('msgListContainer'),
      msgEmpty=document.getElementById('msgEmpty');

function filterMsgs(){
  const q=msgSearch.value.trim().toLowerCase();
  const n=msgFilterName.value.toLowerCase();
  const sort=msgSort.value;
  const cards=[...msgContainer.querySelectorAll('.msg-card')];
  let visible=0;
  cards.sort((a,b)=>sort==='newest'?b.dataset.time-a.dataset.time:a.dataset.time-b.dataset.time);
  cards.forEach(c=>{msgContainer.appendChild(c)});
  cards.forEach(c=>{
    const dText = (c.dataset.text || '').toLowerCase();
    const dName = (c.dataset.name || '').toLowerCase();
    const matchQ = !q || dText.includes(q) || dName.includes(q);
    const matchN = !n || dName === n;
    const show = matchQ && matchN;
    c.style.display = show ? '' : 'none';
    if(show) visible++;
  });
  msgEmpty.style.display=visible===0?'block':'none';
}
if(msgSearch){
  msgSearch.addEventListener('input',filterMsgs);
  msgFilterName.addEventListener('change',filterMsgs);
  msgSort.addEventListener('change',filterMsgs);
}

// Filter by user from Users tab
function filterByUser(name){
  document.querySelectorAll('.tab-btn').forEach(b=>b.classList.remove('active'));
  document.querySelectorAll('.tab-panel').forEach(p=>p.classList.remove('active'));
  document.querySelector('[data-tab="messages"]').classList.add('active');
  document.getElementById('tab-messages').classList.add('active');
  document.getElementById('msgFilterName').value=name;
  filterMsgs();
}

// ── CSV export: messages ──
function exportMsgsCsv(){
  const cards=[...msgContainer.querySelectorAll('.msg-card')].filter(c=>c.style.display!=='none');
  if(!cards.length){alert('এক্সপোর্ট করার মতো কোনো বার্তা নেই');return}
  let csv='নাম,সময়,বার্তা\n';
  cards.forEach(c=>{
    const name=(c.querySelector('.msg-sender')?.textContent||'').trim();
    const time=(c.querySelector('.msg-time')?.textContent||'').trim();
    const body=(c.querySelector('.msg-body')?.textContent||'').replace(/"/g,'""').replace(/\n/g,' ');
    csv+=`"${name}","${time}","${body}"\n`;
  });
  downloadCsv(csv,'dashboard_messages_'+new Date().toISOString().split('T')[0]+'.csv');
}

// ── CSV export: IP visits ──
function exportIpCsv(){
  const rows=[...document.querySelectorAll('#tab-visits .table-wrap')[0]?.querySelectorAll('tbody tr')||[]];
  if(!rows.length){alert('এক্সপোর্ট করার মতো কোনো ডেটা নেই');return}
  let csv='#,IP ঠিকানা,ডিভাইস,মোট ভিজিট,শেষ তারিখ,শেষ সময়\n';
  rows.forEach(r=>{
    const cells=[...r.querySelectorAll('td')].map(td=>td.textContent.trim().replace(/"/g,'""'));
    csv+=cells.map(v=>`"${v}"`).join(',')+'\n';
  });
  downloadCsv(csv,'dashboard_ip_visits_'+new Date().toISOString().split('T')[0]+'.csv');
}

// ── Full data backup (JSON) ──
function downloadBackup(){
  const backup={
    exported_at:new Date().toISOString(),
    messages:<?= json_encode(array_values($messages), JSON_UNESCAPED_UNICODE) ?>,
    login_log:<?= json_encode(array_values($logs), JSON_UNESCAPED_UNICODE) ?>,
    visit_log:<?= json_encode(array_values($visits), JSON_UNESCAPED_UNICODE) ?>,
    active_users:<?= json_encode($active_users, JSON_UNESCAPED_UNICODE) ?>
  };
  const blob=new Blob([JSON.stringify(backup,null,2)],{type:'application/json;charset=utf-8;'});
  const a=document.createElement('a');
  a.href=URL.createObjectURL(blob);
  a.download='schat_backup_'+new Date().toISOString().split('T')[0]+'.json';
  a.click();
  URL.revokeObjectURL(a.href);
}

function downloadCsv(csv,filename){
  const blob=new Blob(['\uFEFF'+csv],{type:'text/csv;charset=utf-8;'});
  const a=document.createElement('a');
  a.href=URL.createObjectURL(blob);
  a.download=filename;
  a.click();
  URL.revokeObjectURL(a.href);
}

// ── Auto-refresh toggle (1 minute live monitoring) ──
let autoRefreshTimer=null;
const refreshToggleEl=document.getElementById('refreshToggle'),refreshLabelEl=document.getElementById('refreshLabel');

function startAutoRefresh(){
  autoRefreshTimer=setTimeout(()=>location.reload(),60000);
}
function toggleAutoRefresh(){
  const paused=localStorage.getItem('dash_refresh_paused')==='1';
  if(paused){
    localStorage.removeItem('dash_refresh_paused');
  } else {
    localStorage.setItem('dash_refresh_paused','1');
    if(autoRefreshTimer)clearTimeout(autoRefreshTimer);
  }
  applyRefreshState();
}
function applyRefreshState(){
  const paused=localStorage.getItem('dash_refresh_paused')==='1';
  if(refreshToggleEl){
    refreshToggleEl.classList.toggle('paused',paused);
    refreshLabelEl.textContent=paused?'অটো-রিফ্রেশ বন্ধ':'অটো-রিফ্রেশ (১ মিনিট)';
  }
  if(!paused && !autoRefreshTimer) startAutoRefresh();
}
applyRefreshState();
</script>
</body>
</html>
