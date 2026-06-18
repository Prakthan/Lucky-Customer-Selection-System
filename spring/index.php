<?php
session_start();

$dataFile  = 'customers.json';
$spinFile  = 'spin_state.json';

function loadCustomers($file) {
    if (!file_exists($file)) file_put_contents($file, json_encode([]));
    return json_decode(file_get_contents($file), true) ?: [];
}
function saveCustomers($file, $data) {
    file_put_contents($file, json_encode(array_values($data), JSON_PRETTY_PRINT));
}
function loadSpinState($file) {
    if (!file_exists($file)) file_put_contents($file, json_encode(['spinning'=>false,'startTime'=>0,'duration'=>0,'winnerIdx'=>-1,'winnerId'=>'','resolvedAt'=>0]));
    return json_decode(file_get_contents($file), true);
}
function saveSpinState($file, $state) {
    file_put_contents($file, json_encode($state));
}

$accounts = [
    'admin' => ['password' => 'admin123', 'role' => 'admin'],
    'user'  => ['password' => '123',  'role' => 'user'],
];

$action = $_POST['action'] ?? $_GET['action'] ?? '';

if ($action === 'logout') { session_destroy(); header('Location: index.php'); exit; }

if ($action === 'login' && $_SERVER['REQUEST_METHOD'] === 'POST') {
    $mode = trim($_POST['mode'] ?? '');
    $p    = trim($_POST['password'] ?? '');

    if ($mode === 'user') {
        if ($p === $accounts['user']['password']) {
            $_SESSION['role']     = 'user';
            $_SESSION['username'] = 'user';
            header('Location: index.php'); exit;
        } else {
            $_SESSION['login_error'] = 'Wrong password. Please try again.';
            header('Location: index.php'); exit;
        }
    } else {
        $u = trim($_POST['username'] ?? '');
        if (isset($accounts[$u]) && $accounts[$u]['password'] === $p && $accounts[$u]['role'] === 'admin') {
            $_SESSION['role']     = 'admin';
            $_SESSION['username'] = $u;
            header('Location: index.php'); exit;
        } else {
            $_SESSION['login_error'] = 'Invalid username or password.';
            header('Location: index.php?mode=admin'); exit;
        }
    }
}

$role = $_SESSION['role'] ?? '';

if ($action === 'spin_state' && $role !== '') {
    header('Content-Type: application/json');
    echo json_encode(loadSpinState($spinFile));
    exit;
}

if ($action === 'list' && $role !== '') {
    header('Content-Type: application/json');
    $customers = loadCustomers($dataFile);
    if ($role === 'user') {
        $customers = array_map(fn($c) => [
            'id'          => $c['id'],
            'customer_id' => $c['customer_id'] ?? $c['id'],
            'name'        => $c['name'] ?? '',
            'won'         => $c['won'],
        ], $customers);
    }
    echo json_encode(['customers' => array_values($customers)]);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && $role === 'admin') {
    header('Content-Type: application/json');
    $customers = loadCustomers($dataFile);

    if ($action === 'add') {
        $name  = trim($_POST['name']  ?? '');
        $email = trim($_POST['email'] ?? '');
        $phone = trim($_POST['phone'] ?? '');
        if ($name === '') { echo json_encode(['success'=>false,'message'=>'Name required.']); exit; }
        $maxNum = 0;
        foreach ($customers as $c)
            if (preg_match('/CUS-(\d+)/', $c['customer_id'] ?? '', $m)) $maxNum = max($maxNum, (int)$m[1]);
        $custId = 'CUS-' . str_pad($maxNum + 1, 3, '0', STR_PAD_LEFT);
        $c = ['id'=>uniqid(),'customer_id'=>$custId,'name'=>htmlspecialchars($name),'email'=>htmlspecialchars($email),'phone'=>htmlspecialchars($phone),'won'=>false,'added_at'=>date('Y-m-d H:i:s')];
        $customers[] = $c;
        saveCustomers($dataFile, $customers);
        echo json_encode(['success'=>true,'customer'=>$c]); exit;
    }

    if ($action === 'delete') {
        $id = $_POST['id'] ?? '';
        $customers = array_filter($customers, fn($c) => $c['id'] !== $id);
        saveCustomers($dataFile, $customers);
        echo json_encode(['success'=>true]); exit;
    }

    if ($action === 'clear_winners') {
        foreach ($customers as &$c) $c['won'] = false;
        saveCustomers($dataFile, $customers);
        saveSpinState($spinFile, ['spinning'=>false,'startTime'=>0,'duration'=>0,'winnerIdx'=>-1,'winnerId'=>'','resolvedAt'=>0]);
        echo json_encode(['success'=>true]); exit;
    }

    if ($action === 'start_spin') {
        $winnerIdx = (int)($_POST['winnerIdx'] ?? 0);
        $winnerId  = trim($_POST['winnerId']  ?? '');
        $duration  = (int)($_POST['duration']  ?? 8000);
        $state = [
            'spinning'   => true,
            'startTime'  => round(microtime(true) * 1000),
            'duration'   => $duration,
            'winnerIdx'  => $winnerIdx,
            'winnerId'   => $winnerId,
            'resolvedAt' => 0,
        ];
        saveSpinState($spinFile, $state);
        echo json_encode(['success'=>true,'state'=>$state]); exit;
    }

    if ($action === 'pick_by_id') {
        $id = $_POST['id'] ?? '';
        foreach ($customers as &$c) {
            if ($c['id'] === $id) {
                $c['won'] = true;
                saveCustomers($dataFile, $customers);
                $state = loadSpinState($spinFile);
                $state['spinning']   = false;
                $state['resolvedAt'] = round(microtime(true) * 1000);
                saveSpinState($spinFile, $state);
                echo json_encode(['success'=>true,'winner'=>$c]); exit;
            }
        }
        echo json_encode(['success'=>false,'message'=>'Not found.']); exit;
    }
}

$loginError = $_SESSION['login_error'] ?? '';
unset($_SESSION['login_error']);
$isLoggedIn = isset($_SESSION['role']);
$isAdmin    = $role === 'admin';
$isUser     = $role === 'user';

$loginMode   = $_GET['mode'] ?? '';
$isUserLogin = ($loginMode !== 'admin');
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width,initial-scale=1">
<title>Lucky Draw System</title>
<style>
:root{
  --primary:#6c47ff;--primary-light:#ede9ff;--primary-dark:#4b2ecc;
  --gold:#f5a623;--gold-light:#fff8e8;--danger:#ef4444;
  --bg:#f8f7ff;--card:#fff;--border:#e2e0f0;
  --text:#1a1525;--muted:#7c7a90;--radius:14px;
  --shadow:0 2px 20px rgba(108,71,255,.1);
}
*{box-sizing:border-box;margin:0;padding:0;}
body{font-family:'Segoe UI',system-ui,sans-serif;background:var(--bg);color:var(--text);min-height:100vh;}

nav{background:linear-gradient(135deg,#6c47ff,#a78bfa);color:#fff;padding:.9rem 1.5rem;display:flex;align-items:center;justify-content:space-between;flex-wrap:wrap;gap:.5rem;}
.nav-brand{font-size:1.1rem;font-weight:700;display:flex;align-items:center;gap:10px;}
.role-pill{border-radius:99px;font-size:.72rem;font-weight:700;padding:2px 11px;border:1px solid rgba(255,255,255,.4);background:rgba(255,255,255,.18);}
.nav-right{display:flex;align-items:center;gap:10px;}
.nav-user{background:rgba(255,255,255,.22);border-radius:99px;padding:3px 14px;font-size:.8rem;font-weight:600;}
.nav-btn{background:rgba(255,255,255,.18);border:1px solid rgba(255,255,255,.3);color:#fff;border-radius:8px;padding:6px 14px;font-size:.84rem;font-weight:600;cursor:pointer;transition:background .2s;text-decoration:none;}
.nav-btn:hover{background:rgba(255,255,255,.32);}

.login-wrap{min-height:100vh;display:flex;align-items:center;justify-content:center;background:linear-gradient(135deg,#6c47ff 0%,#a78bfa 50%,#38bdf8 100%);padding:1rem;}
.login-card{background:#fff;border-radius:22px;padding:2.6rem 2.2rem;width:400px;max-width:100%;box-shadow:0 20px 60px rgba(108,71,255,.28);}
.login-logo{text-align:center;margin-bottom:1.8rem;}
.login-logo .ico{font-size:3.2rem;display:block;margin-bottom:.5rem;}
.login-logo h1{font-size:1.55rem;font-weight:700;}
.login-logo p{font-size:.85rem;color:var(--muted);margin-top:4px;}
.form-label{display:block;font-size:.76rem;font-weight:600;color:var(--muted);text-transform:uppercase;letter-spacing:.5px;margin-bottom:5px;}
.form-input{width:100%;padding:11px 14px;border:1.5px solid var(--border);border-radius:10px;font-size:.95rem;color:var(--text);background:var(--bg);transition:border .2s,box-shadow .2s;margin-bottom:1.1rem;}
.form-input:focus{outline:none;border-color:var(--primary);box-shadow:0 0 0 3px rgba(108,71,255,.13);}
.btn-login{width:100%;padding:13px;border:none;border-radius:11px;cursor:pointer;background:linear-gradient(135deg,var(--primary),#a78bfa);color:#fff;font-size:1rem;font-weight:700;box-shadow:0 4px 16px rgba(108,71,255,.3);transition:opacity .2s,transform .2s;}
.btn-login:hover{opacity:.9;transform:translateY(-1px);}
.login-error{background:#fef2f2;border:1px solid #fca5a5;color:var(--danger);border-radius:9px;padding:10px 14px;font-size:.88rem;margin-bottom:1rem;text-align:center;}
.user-login-note{display:flex;align-items:center;gap:10px;background:#f0fdf4;border:1px solid #bbf7d0;border-radius:10px;padding:10px 14px;font-size:.84rem;color:#15803d;font-weight:600;margin-bottom:1.2rem;}
.user-login-note .dot{width:9px;height:9px;border-radius:50%;background:#22c55e;flex-shrink:0;}

.container{max-width:1280px;margin:0 auto;padding:2rem 1rem;}
.admin-grid{display:grid;grid-template-columns:300px 1fr;gap:1.5rem;align-items:start;}
@media(max-width:900px){.admin-grid{grid-template-columns:1fr;}.container{padding:1rem .75rem;}}
.card{background:var(--card);border:1px solid var(--border);border-radius:var(--radius);padding:1.4rem;box-shadow:var(--shadow);margin-bottom:1.4rem;}
.card:last-child{margin-bottom:0;}
.card h2{font-size:1rem;font-weight:600;margin-bottom:1rem;display:flex;align-items:center;gap:7px;}

label{display:block;font-size:.76rem;font-weight:600;color:var(--muted);text-transform:uppercase;letter-spacing:.5px;margin-bottom:4px;}
input[type=text],input[type=email],input[type=tel]{width:100%;padding:9px 13px;border:1px solid var(--border);border-radius:8px;font-size:.9rem;background:var(--bg);color:var(--text);transition:border .2s,box-shadow .2s;margin-bottom:.8rem;}
input:focus{outline:none;border-color:var(--primary);box-shadow:0 0 0 3px rgba(108,71,255,.12);}
.btn{display:inline-flex;align-items:center;justify-content:center;gap:6px;padding:9px 18px;border-radius:9px;font-size:.9rem;font-weight:600;border:none;cursor:pointer;transition:all .2s;}
.btn-primary{background:var(--primary);color:#fff;width:100%;}
.btn-primary:hover{background:var(--primary-dark);transform:translateY(-1px);}
.btn-danger{background:transparent;color:var(--danger);border:1px solid #fca5a5;padding:4px 9px;font-size:.74rem;}
.btn-danger:hover{background:#fef2f2;}
.btn-ghost{background:transparent;color:var(--muted);border:1px solid var(--border);}
.btn-ghost:hover{background:var(--bg);}

.stats-row{display:flex;gap:8px;margin-bottom:1rem;}
.stat-box{flex:1;background:var(--bg);border-radius:10px;padding:8px;text-align:center;border:1px solid var(--border);}
.stat-box .num{font-size:1.4rem;font-weight:700;color:var(--primary);}
.stat-box .lbl{font-size:.66rem;color:var(--muted);margin-top:1px;}

.search-bar{width:100%;padding:8px 12px;border:1px solid var(--border);border-radius:8px;font-size:.88rem;margin-bottom:.9rem;background:var(--bg);color:var(--text);}
.search-bar:focus{outline:none;border-color:var(--primary);}
#customerList{list-style:none;max-height:360px;overflow-y:auto;}
#customerList li{display:flex;align-items:center;gap:9px;padding:8px 0;border-bottom:1px solid var(--border);}
#customerList li:last-child{border-bottom:none;}
.avatar{width:38px;height:38px;border-radius:50%;background:var(--primary-light);color:var(--primary);font-weight:700;font-size:.82rem;display:flex;align-items:center;justify-content:center;flex-shrink:0;}
.cust-info{flex:1;min-width:0;}
.cust-id{font-size:.68rem;font-weight:700;background:#f1f0fe;color:var(--primary);border:1px solid #d1ccff;border-radius:6px;padding:1px 7px;display:inline-block;margin-bottom:2px;letter-spacing:.3px;}
.cust-name{font-weight:600;font-size:.9rem;white-space:nowrap;overflow:hidden;text-overflow:ellipsis;}
.cust-meta{font-size:.72rem;color:var(--muted);}
.badge-won{background:var(--gold-light);color:var(--gold);border:1px solid #fde68a;border-radius:99px;font-size:.67rem;font-weight:700;padding:2px 7px;white-space:nowrap;}
.empty-state{text-align:center;padding:2rem 1rem;color:var(--muted);font-size:.88rem;}

.wheel-section{display:flex;flex-direction:column;align-items:center;padding:.5rem 0;}
.wheel-outer{position:relative;margin:0 auto 1.2rem;overflow:visible;}
.wheel-pointer{position:absolute;top:-13px;left:50%;transform:translateX(-50%);width:0;height:0;border-left:17px solid transparent;border-right:17px solid transparent;border-top:36px solid #1a1525;z-index:10;filter:drop-shadow(0 3px 6px rgba(0,0,0,.3));}
.wheel-hub{position:absolute;top:50%;left:50%;transform:translate(-50%,-50%);width:50px;height:50px;border-radius:50%;background:#fff;border:4px solid #1a1525;display:flex;align-items:center;justify-content:center;font-size:1.3rem;cursor:pointer;z-index:10;box-shadow:0 2px 10px rgba(0,0,0,.2);transition:background .2s;}
.wheel-hub:hover{background:var(--primary-light);}
.wheel-hub-view{position:absolute;top:50%;left:50%;transform:translate(-50%,-50%);width:50px;height:50px;border-radius:50%;background:#fff;border:4px solid #1a1525;display:flex;align-items:center;justify-content:center;font-size:1.3rem;z-index:10;box-shadow:0 2px 10px rgba(0,0,0,.2);}
#spinBtn{width:100%;max-width:360px;padding:14px;border-radius:12px;background:linear-gradient(135deg,var(--primary),#a78bfa);color:#fff;font-size:1.05rem;font-weight:700;border:none;cursor:pointer;box-shadow:0 4px 16px rgba(108,71,255,.3);transition:opacity .2s,transform .2s;margin-top:.5rem;}
#spinBtn:hover:not(:disabled){opacity:.9;transform:translateY(-2px);}
#spinBtn:disabled{opacity:.4;cursor:not-allowed;transform:none;}
.wheel-placeholder{border-radius:50%;border:3px dashed var(--border);background:var(--bg);display:flex;align-items:center;justify-content:center;flex-direction:column;gap:12px;color:var(--muted);font-size:.88rem;text-align:center;padding:2rem;margin:0 auto 1.2rem;}
.wheel-placeholder .ph-icon{font-size:3.2rem;}

#tickerBox{
  position:absolute;top:-58px;left:50%;transform:translateX(-50%);
  background:#1a1525;color:#fff;font-size:14px;font-weight:800;
  padding:6px 20px;border-radius:8px;letter-spacing:1.5px;
  min-width:100px;text-align:center;z-index:20;
  box-shadow:0 2px 12px rgba(0,0,0,.35);border:2px solid var(--gold);
  pointer-events:none;display:none;white-space:nowrap;
}

.user-wrap{min-height:calc(100vh - 55px);display:flex;align-items:center;justify-content:center;padding:1.5rem .75rem;}
.user-card{background:var(--card);border:1px solid var(--border);border-radius:22px;padding:1.5rem 1.5rem;max-width:520px;width:100%;box-shadow:0 8px 40px rgba(108,71,255,.13);display:flex;flex-direction:column;align-items:center;}
@media(max-width:500px){.user-card{padding:1.2rem 1rem;border-radius:16px;}}
.user-title{font-size:1.45rem;font-weight:700;margin-bottom:.3rem;text-align:center;}
.user-sub{font-size:.85rem;color:var(--muted);margin-bottom:1.2rem;text-align:center;}
.live-dot-wrap{display:flex;align-items:center;gap:6px;font-size:.76rem;color:#16a34a;font-weight:600;background:#f0fdf4;border:1px solid #bbf7d0;border-radius:99px;padding:4px 13px;margin-bottom:1.3rem;}
.live-dot{width:8px;height:8px;border-radius:50%;background:#22c55e;animation:blink 1.4s infinite;}
@keyframes blink{0%,100%{opacity:1}50%{opacity:.3}}
.status-msg{text-align:center;font-size:.88rem;color:var(--muted);background:var(--bg);border:1px solid var(--border);border-radius:10px;padding:.7rem 1.2rem;width:100%;max-width:420px;margin-top:.5rem;}
.prog-wrap{width:100%;max-width:420px;margin-top:1rem;}
.prog-label{font-size:.7rem;color:var(--muted);margin-bottom:4px;display:flex;justify-content:space-between;}
.prog-track{height:4px;background:var(--border);border-radius:99px;overflow:hidden;}
.prog-fill{height:100%;background:linear-gradient(90deg,var(--primary),#a78bfa);width:0%;transition:width .12s linear;border-radius:99px;}

.spin-badge{display:none;align-items:center;gap:8px;font-size:.82rem;font-weight:700;color:var(--primary);background:var(--primary-light);border:1px solid #c4b8ff;border-radius:99px;padding:5px 16px;margin-bottom:1rem;}
.spin-badge.active{display:flex;}
.spin-ring{width:14px;height:14px;border:2px solid var(--primary);border-top-color:transparent;border-radius:50%;animation:spinring .6s linear infinite;}
@keyframes spinring{to{transform:rotate(360deg)}}

#winnerModal{display:none;position:fixed;inset:0;background:rgba(20,15,50,.68);z-index:1000;backdrop-filter:blur(8px);align-items:center;justify-content:center;padding:1rem;}
#winnerModal.active{display:flex;}
.modal-box{background:#fff;border-radius:24px;padding:3rem 2.5rem;text-align:center;max-width:440px;width:100%;animation:popIn .45s cubic-bezier(.34,1.56,.64,1);}
@media(max-width:480px){.modal-box{padding:2rem 1.5rem;border-radius:18px;}}
@keyframes popIn{from{transform:scale(.55);opacity:0}to{transform:scale(1);opacity:1}}
.trophy{font-size:5rem;margin-bottom:.4rem;}
.modal-title{color:var(--primary);font-size:1.55rem;font-weight:700;margin-bottom:.2rem;}
.modal-cid{font-size:.8rem;font-weight:700;background:#f1f0fe;color:var(--primary);border:1px solid #d1ccff;border-radius:8px;padding:3px 12px;display:inline-block;margin:.5rem 0;}
.modal-winner-name{font-size:2rem;font-weight:800;color:var(--text);margin:.3rem 0;}
.modal-detail{font-size:.88rem;color:var(--muted);margin-bottom:1.5rem;}
.btn-close-modal{display:inline-flex;align-items:center;justify-content:center;gap:6px;padding:12px 32px;border-radius:11px;font-size:.96rem;font-weight:700;border:none;cursor:pointer;background:linear-gradient(135deg,var(--primary),#a78bfa);color:#fff;box-shadow:0 4px 16px rgba(108,71,255,.3);transition:opacity .2s,transform .2s;}
.btn-close-modal:hover{opacity:.9;transform:translateY(-1px);}

#confettiCanvas{position:fixed;inset:0;pointer-events:none;z-index:1001;width:100%;height:100%;}
@keyframes burstRing{0%{transform:translate(-50%,-50%) scale(0);opacity:1;}60%{opacity:.7;}100%{transform:translate(-50%,-50%) scale(1);opacity:0;}}
.burst-ring{position:fixed;left:50%;top:50%;width:340px;height:340px;border-radius:50%;border:6px solid var(--gold);pointer-events:none;z-index:1002;animation:burstRing .9s cubic-bezier(.2,.8,.4,1) forwards;}
.burst-ring:nth-child(2){animation-delay:.12s;border-color:var(--primary);width:260px;height:260px;}
.burst-ring:nth-child(3){animation-delay:.24s;border-color:#22c55e;width:190px;height:190px;}
@keyframes sparkleOut{0%{transform:translate(0,0) scale(1);opacity:1;}100%{transform:translate(var(--tx),var(--ty)) scale(0);opacity:0;}}
.sparkle{position:fixed;left:50%;top:50%;width:10px;height:10px;border-radius:50%;pointer-events:none;z-index:1002;animation:sparkleOut .8s ease-out forwards;}

.toast{position:fixed;bottom:24px;left:50%;transform:translateX(-50%) translateY(80px);background:#1a1525;color:#fff;padding:11px 24px;border-radius:99px;font-size:.86rem;font-weight:500;z-index:2000;transition:transform .35s cubic-bezier(.34,1.56,.64,1);white-space:nowrap;max-width:90vw;text-align:center;}
.toast.show{transform:translateX(-50%) translateY(0);}

@media(max-width:480px){
  nav{padding:.7rem 1rem;}
  .nav-brand{font-size:.95rem;}
  .nav-user{display:none;}
  .stat-box .num{font-size:1.1rem;}
  #spinBtn{font-size:.93rem;padding:12px;}
  .user-title{font-size:1.2rem;}
  canvas{max-width:100%;}
}
</style>
</head>
<body>

<canvas id="confettiCanvas"></canvas>

<div id="winnerModal">
  <div class="modal-box">
    <div class="trophy">🏆</div>
    <div class="modal-title">Lucky Winner!</div>
    <div class="modal-cid" id="modalCid">—</div>
    <div class="modal-winner-name" id="modalName"></div>
    <div class="modal-detail" id="modalDetail"></div>
    <button class="btn-close-modal" onclick="closeModal()">🎊 Close</button>
  </div>
</div>

<div id="toast" class="toast"></div>

<?php if (!$isLoggedIn): ?>

<?php if ($isUserLogin): ?>
<div class="login-wrap">
  <div class="login-card">
    <div class="login-logo">
      <span class="ico"><img src="quick.jpg" style="height:70px;width:90px;"></span>
      <h1>Viewer Access</h1>
      <p>Enter your password to watch the draw live</p>
    </div>
    <?php if ($loginError): ?>
      <div class="login-error">⚠️ <?= htmlspecialchars($loginError) ?></div>
    <?php endif; ?>
    <div class="user-login-note">
      <span class="dot"></span>
      Logging in as <strong style="margin-left:4px">Viewer</strong>
    </div>
    <form method="POST">
      <input type="hidden" name="action" value="login">
      <input type="hidden" name="mode" value="user">
      <label class="form-label" for="password">Password</label>
      <input class="form-input" type="password" id="password" name="password" placeholder="Enter password" required autofocus>
      <button type="submit" class="btn-login">▶ Watch Live Draw</button>
    </form>
    <div style="text-align:center;margin-top:1.2rem;">
      <a href="?mode=admin" style="font-size:.78rem;color:var(--muted);text-decoration:none;">🔑 Admin login →</a>
    </div>
  </div>
</div>

<?php else: ?>
<div class="login-wrap">
  <div class="login-card">
    <div class="login-logo">
      <span class="ico"><img src="quick.jpg" style="height:70px;width:90px;"></span>
      <h1>Admin Login</h1>
      <p>Sign in with your admin credentials</p>
    </div>
    <?php if ($loginError): ?>
      <div class="login-error">⚠️ <?= htmlspecialchars($loginError) ?></div>
    <?php endif; ?>
    <form method="POST">
      <input type="hidden" name="action" value="login">
      <input type="hidden" name="mode" value="admin">
      <label class="form-label" for="username">Username</label>
      <input class="form-input" type="text" id="username" name="username" placeholder="Enter admin username" required autofocus>
      <label class="form-label" for="password">Password</label>
      <input class="form-input" type="password" id="password" name="password" placeholder="Enter password" required>
      <button type="submit" class="btn-login">🔑 Admin Sign In</button>
    </form>
    <div style="text-align:center;margin-top:1rem;">
      <a href="index.php" style="font-size:.8rem;color:var(--primary);font-weight:600;text-decoration:none;">← Back to Viewer login</a>
    </div>
  </div>
</div>
<?php endif; ?>

<?php elseif ($isAdmin): ?>
<nav>
  <div class="nav-brand"><img src="quick.jpg" style="height:50px;width:50px;"> Quick Credit <span class="role-pill">👑 ADMIN</span></div>
  <div class="nav-right">
    <span class="nav-user">👤 <?= htmlspecialchars($_SESSION['username']) ?></span>
    <a class="nav-btn" href="?action=logout">🚪 Logout</a>
  </div>
</nav>
<div class="container">
  <div class="admin-grid">
    <div>
      <div class="card">
        <h2>➕ Add Customer</h2>
        <label>Full Name *</label>
        <input type="text" id="name" placeholder="e.g. Kasun Perera">
        <label>Recovery Officer</label>
        <input type="text" id="email" placeholder=" ">
        <label>Phone</label>
        <input type="tel" id="phone" placeholder="e.g. 077 123 4567">
        <button class="btn btn-primary" onclick="addCustomer()">➕ Add Customer</button>
      </div>
      <div class="card">
        <h2>📊 Statistics</h2>
        <div class="stats-row">
          <div class="stat-box"><div class="num" id="totalCount">0</div><div class="lbl">Total</div></div>
          <div class="stat-box"><div class="num" id="eligibleCount">0</div><div class="lbl">Eligible</div></div>
          <div class="stat-box"><div class="num" id="wonCount">0</div><div class="lbl">Won</div></div>
        </div>
        <button class="btn btn-ghost" onclick="clearWinners()" style="width:100%;font-size:.84rem">↩ Reset All Winners</button>
      </div>
      <div class="card">
        <h2>👥 Customer List</h2>
        <input class="search-bar" type="text" id="searchBox" placeholder="🔍 Search by name, ID, email…" oninput="renderList()">
        <ul id="customerList"></ul>
      </div>
    </div>
    <div class="card" style="margin-bottom:0">
      <h2>🎡 Spin the Wheel <span style="font-size:.72rem;color:var(--muted);font-weight:400;margin-left:6px">(Admin controls)</span></h2>
      <div class="wheel-section">
        <div id="wheelArea"></div>
        <button id="spinBtn" onclick="spinWheel()" disabled>🎰 Spin &amp; Pick Winner!</button>
      </div>
    </div>
  </div>
</div>

<?php elseif ($isUser): ?>
<nav>
  <div class="nav-brand"><img src="quick.jpg" style="height:50px;width:50px;"> Quick Credit <span class="role-pill">👤 VIEWER</span></div>
  <div class="nav-right">
    <span class="nav-user">👤 <?= htmlspecialchars($_SESSION['username']) ?></span>
    <a class="nav-btn" href="?action=logout">🚪 Logout</a>
  </div>
</nav>
<div class="user-wrap">
  <div class="user-card">
    <div class="user-title">🎡 Lucky Draw — Live Wheel</div>
    <div class="user-sub">Customer IDs &amp; names shown on wheel. Winner announced live!</div>
    <div class="live-dot-wrap"><span class="live-dot"></span>LIVE &nbsp;·&nbsp; Synced with admin</div>
    <div class="spin-badge" id="spinBadge"><span class="spin-ring"></span> Wheel is spinning…</div>
    <div id="wheelArea"></div>
    <div class="status-msg" id="statusMsg">⏳ Waiting for admin to spin…</div>
    <div class="prog-wrap">
      <div class="prog-label"><span>Next refresh</span><span id="lastUpdated">—</span></div>
      <div class="prog-track"><div class="prog-fill" id="progressFill"></div></div>
    </div>
  </div>
</div>
<?php endif; ?>

<script>
const ROLE = <?= json_encode($role) ?>;
const WC   = ['#6c47ff','#f5a623','#22c55e','#ef4444','#a78bfa','#38bdf8','#fb7185','#fbbf24','#34d399','#f472b6','#60a5fa','#4ade80','#fb923c','#e879f9'];

let customers     = [];
let isSpinning    = false;
let currentAngle  = 0;
let animFrame;
let lastWinnerIds = new Set();
let lastTickerIdx = -1;
let userSpinning  = false;

// ── Shared easing (MUST be identical for admin & user) ──────────────────────
function easeInOutCubic(t) {
  return t < 0.5 ? 4*t*t*t : 1 - Math.pow(-2*t + 2, 3) / 2;
}

async function api(action, body = {}) {
  const fd = new FormData(); fd.append('action', action);
  Object.entries(body).forEach(([k,v]) => fd.append(k, v));
  return (await fetch('index.php', {method:'POST', body:fd})).json();
}
async function fetchCustomers() {
  return ((await (await fetch('index.php?action=list')).json()).customers) || [];
}
async function fetchSpinState() {
  return (await fetch('index.php?action=spin_state')).json();
}
function initials(n) { return n.split(' ').filter(Boolean).map(w=>w[0]).join('').toUpperCase().slice(0,2); }
function getSZ() { return window.innerWidth <= 380 ? 260 : window.innerWidth <= 500 ? 300 : 380; }

function segLabel(seg) {
  if (ROLE === 'user' && seg.name) {
    return seg.customer_id + ' ' + seg.name.split(' ')[0];
  }
  return seg.customer_id || seg.id.slice(-5);
}

function updateTicker(segs, angle) {
  const ticker = document.getElementById('tickerBox');
  if (!ticker || !isSpinning) return;
  const n   = segs.length;
  const arc = (2 * Math.PI) / n;
  const norm = (((-angle) % (2*Math.PI)) + 2*Math.PI) % (2*Math.PI);
  const idx  = Math.floor(norm / arc) % n;
  ticker.style.display = 'block';
  if (idx !== lastTickerIdx) {
    lastTickerIdx = idx;
    ticker.textContent = segLabel(segs[idx]);
    ticker.style.background = '#f5a623';
    ticker.style.color = '#1a1525';
    setTimeout(() => { ticker.style.background = '#1a1525'; ticker.style.color = '#fff'; }, 80);
  }
}

function hideTicker() {
  const ticker = document.getElementById('tickerBox');
  if (ticker) ticker.style.display = 'none';
  lastTickerIdx = -1;
}

function drawWheel(segs, angle, sz) {
  const cv = document.getElementById('wheelCanvas'); if (!cv) return;
  const ctx = cv.getContext('2d');
  const cx = sz/2, cy = sz/2, r = sz/2 - 3;
  const n = segs.length, arc = (2*Math.PI)/n;

  const norm      = (((-angle) % (2*Math.PI)) + 2*Math.PI) % (2*Math.PI);
  const activeIdx = Math.floor(norm / arc) % n;

  ctx.clearRect(0, 0, sz, sz);

  segs.forEach((seg, i) => {
    const s = angle + i*arc - Math.PI/2, e = s + arc;
    const isActive = (i === activeIdx);

    ctx.beginPath(); ctx.moveTo(cx, cy); ctx.arc(cx, cy, r, s, e); ctx.closePath();
    ctx.fillStyle = WC[i%WC.length];
    ctx.globalAlpha = isActive ? 1 : 0.82;
    ctx.fill();
    ctx.globalAlpha = 1;
    ctx.strokeStyle = isActive ? '#fff' : 'rgba(255,255,255,.75)';
    ctx.lineWidth   = isActive ? 3 : 2;
    ctx.stroke();

    const label = segLabel(seg);
    const mid = s + arc/2;
    const lr = r * (isActive ? 0.62 : 0.72);
    const lx = cx + Math.cos(mid)*lr;
    const ly = cy + Math.sin(mid)*lr;

    const baseFontSize = n > 20 ? 7 : n > 12 ? 8 : n > 8 ? 9 : n > 5 ? 10 : 11;
    const fontSize = isActive ? Math.min(baseFontSize * 2.2, 22) : baseFontSize;

    ctx.save();
    ctx.translate(lx, ly);
    ctx.rotate(mid + Math.PI/2);

    const parts = label.split(' ');
    const line1 = parts[0];
    const line2 = parts.slice(1).join(' ');

    ctx.font = `800 ${fontSize}px 'Segoe UI',sans-serif`;
    const tw1   = ctx.measureText(line1).width;
    const tw2   = line2 ? ctx.measureText(line2).width : 0;
    const maxTW = Math.max(tw1, tw2);
    const lineH = fontSize + 3;
    const totalH = line2 ? lineH * 2 + 2 : lineH;
    const pw = maxTW + (isActive ? 16 : 10);
    const ph = totalH + (isActive ? 10 : 8);

    if (isActive) {
      ctx.fillStyle   = '#f5a623';
      ctx.shadowColor = 'rgba(245,166,35,0.7)';
      ctx.shadowBlur  = 12;
    } else {
      ctx.fillStyle  = 'rgba(0,0,0,0.28)';
      ctx.shadowBlur = 0;
    }
    ctx.beginPath();
    ctx.roundRect(-pw/2, -ph/2, pw, ph, isActive ? 6 : 3);
    ctx.fill();
    ctx.shadowBlur = 0;

    ctx.fillStyle    = isActive ? '#1a1525' : '#fff';
    ctx.textAlign    = 'center';
    ctx.textBaseline = 'middle';
    ctx.shadowColor  = isActive ? 'rgba(0,0,0,.15)' : 'rgba(0,0,0,.5)';
    ctx.shadowBlur   = isActive ? 2 : 3;

    if (line2) {
      ctx.fillText(line1, 0, -lineH/2);
      ctx.fillText(line2, 0,  lineH/2);
    } else {
      ctx.fillText(line1, 0, 0);
    }
    ctx.restore();
  });

  ctx.beginPath(); ctx.arc(cx, cy, r, 0, 2*Math.PI);
  ctx.strokeStyle = 'rgba(108,71,255,.35)'; ctx.lineWidth = 5; ctx.stroke();

  const hr = sz > 300 ? 25 : 19;
  ctx.beginPath(); ctx.arc(cx, cy, hr, 0, 2*Math.PI);
  ctx.fillStyle = '#fff'; ctx.shadowColor = 'rgba(0,0,0,.2)'; ctx.shadowBlur = 6;
  ctx.fill(); ctx.strokeStyle = '#1a1525'; ctx.lineWidth = 3; ctx.stroke();
  ctx.shadowBlur = 0;

  updateTicker(segs, angle);
}

function buildWheelDOM(eligible, sz) {
  const area = document.getElementById('wheelArea');
  const hub  = ROLE === 'admin'
    ? `<div class="wheel-hub" onclick="spinWheel()" title="Spin!">▶</div>`
    : `<div class="wheel-hub-view">🎡</div>`;
  area.innerHTML = `<div class="wheel-outer" style="width:${sz}px;height:${sz}px;"><div id="tickerBox"></div><div class="wheel-pointer"></div><canvas id="wheelCanvas" width="${sz}" height="${sz}"></canvas>${hub}</div>`;
}

function showPlaceholder(msg, sz) {
  cancelAnimationFrame(animFrame);
  document.getElementById('wheelArea').innerHTML =
    `<div class="wheel-placeholder" style="width:${sz}px;height:${sz}px"><div class="ph-icon">🎡</div><div>${msg}</div></div>`;
}

function startIdle(segs, sz) {
  cancelAnimationFrame(animFrame);
  (function tick() {
    currentAngle += 0.004;
    drawWheel(segs, currentAngle, sz);
    animFrame = requestAnimationFrame(tick);
  })();
}

// ── Core spin animation — used by BOTH admin and user ───────────────────────
// totalDuration : full intended spin duration in ms
// alreadyElapsed: ms already elapsed before this call (0 for admin, >0 for user joining mid-spin)
function runSpinAnimation(segs, sz, winnerIdx, totalDuration, alreadyElapsed, onDone) {
  cancelAnimationFrame(animFrame);
  const n   = segs.length;
  const arc = (2 * Math.PI) / n;
  // Target: winner segment centred under pointer + many full rotations
  const totalRotations = 60 * 2 * Math.PI;
  const targetAngle    = -((winnerIdx + 0.5) * arc) + totalRotations;

  // Snap currentAngle to where the wheel mathematically IS right now
  if (alreadyElapsed > 0) {
    const tJoin      = Math.min(alreadyElapsed / totalDuration, 1);
    const progAtJoin = easeInOutCubic(tJoin);
    currentAngle     = targetAngle * progAtJoin;
  }

  const wallStart = performance.now();

  function animate(now) {
    const sinceJoin  = now - wallStart;
    const totalSoFar = alreadyElapsed + sinceJoin;
    const t          = Math.min(totalSoFar / totalDuration, 1);
    currentAngle     = targetAngle * easeInOutCubic(t);
    drawWheel(segs, currentAngle, sz);
    if (t < 1) {
      animFrame = requestAnimationFrame(animate);
    } else {
      currentAngle = ((currentAngle % (2*Math.PI)) + 2*Math.PI) % (2*Math.PI);
      hideTicker();
      if (onDone) onDone();
    }
  }
  animate(performance.now());
}

// ── ADMIN spin ───────────────────────────────────────────────────────────────
async function spinWheel() {
  if (isSpinning) return;
  const el = customers.filter(c => !c.won);
  if (el.length < 2) { showToast('⚠️ Need at least 2 eligible customers!'); return; }
  isSpinning = true;
  document.getElementById('spinBtn').disabled = true;
  cancelAnimationFrame(animFrame);

  const sz       = getSZ();
  const wi       = Math.floor(Math.random() * el.length);
  const duration = 60000;

  await api('start_spin', { winnerIdx: wi, winnerId: el[wi].id, duration });
  buildWheelDOM(el, sz);

  // Admin always starts from 0 elapsed
  runSpinAnimation(el, sz, wi, duration, 0, async () => {
    isSpinning = false;
    await api('pick_by_id', { id: el[wi].id });
    customers.forEach(c => { if (c.id === el[wi].id) c.won = true; });
    renderList(); updateStats(); buildAdminWheel();
    showWinnerModal(el[wi]);
    document.getElementById('spinBtn').disabled = false;
  });
}

function buildAdminWheel() {
  const el  = customers.filter(c => !c.won);
  const sz  = getSZ();
  const btn = document.getElementById('spinBtn');
  if (el.length < 2) {
    showPlaceholder(customers.length === 0 ? 'Add at least 2 customers<br>to spin the wheel' : 'All winners picked!', sz);
    if (btn) btn.disabled = true;
    return;
  }
  if (btn) btn.disabled = isSpinning;
  buildWheelDOM(el, sz);
  drawWheel(el, currentAngle, sz);
}

async function addCustomer() {
  const name  = document.getElementById('name').value.trim();
  const email = document.getElementById('email').value.trim();
  const phone = document.getElementById('phone').value.trim();
  if (!name) { showToast('⚠️ Name is required!'); return; }
  const r = await api('add', {name, email, phone});
  if (r.success) {
    customers.push(r.customer);
    ['name','email','phone'].forEach(id => document.getElementById(id).value = '');
    renderList(); updateStats(); buildAdminWheel();
    showToast(`✅ Added! ID: ${r.customer.customer_id}`);
  } else showToast('❌ ' + r.message);
}

async function deleteCustomer(id) {
  if (!confirm('Delete this customer?')) return;
  await api('delete', {id});
  customers = customers.filter(c => c.id !== id);
  renderList(); updateStats(); buildAdminWheel();
  showToast('🗑 Deleted.');
}

async function clearWinners() {
  if (!confirm('Reset all winners?')) return;
  await api('clear_winners');
  customers.forEach(c => c.won = false);
  renderList(); updateStats(); buildAdminWheel();
  showToast('↩ Winners reset.');
}

function renderList() {
  const q  = (document.getElementById('searchBox')?.value || '').toLowerCase();
  const f  = customers.filter(c =>
    (c.name||'').toLowerCase().includes(q) ||
    (c.customer_id||'').toLowerCase().includes(q) ||
    (c.email||'').toLowerCase().includes(q) ||
    (c.phone||'').includes(q)
  );
  const ul = document.getElementById('customerList');
  if (!f.length) { ul.innerHTML = `<div class="empty-state">${customers.length===0?'🙁 No customers yet.':'🔍 No results.'}</div>`; return; }
  ul.innerHTML = f.map(c => `
    <li>
      <div class="avatar" style="${c.won?'background:#fff8e8;color:#f5a623':''}">${initials(c.name)}</div>
      <div class="cust-info">
        <div><span class="cust-id">${c.customer_id}</span>${c.won?' <span class="badge-won">🏆 Winner</span>':''}</div>
        <div class="cust-name">${c.name}</div>
        <div class="cust-meta">${[c.email,c.phone].filter(Boolean).join(' · ')||'No contact info'}</div>
      </div>
      <button class="btn btn-danger" onclick="deleteCustomer('${c.id}')">🗑</button>
    </li>`).join('');
}

function updateStats() {
  document.getElementById('totalCount').textContent    = customers.length;
  document.getElementById('eligibleCount').textContent = customers.filter(c=>!c.won).length;
  document.getElementById('wonCount').textContent      = customers.filter(c=>c.won).length;
}

// ── USER refresh loop ────────────────────────────────────────────────────────
async function userRefresh() {
  const [newList, spinState] = await Promise.all([fetchCustomers(), fetchSpinState()]);

  // Detect new winners and show modal
  newList.forEach(c => {
    if (c.won && !lastWinnerIds.has(c.id)) {
      lastWinnerIds.add(c.id);
      if (!spinState.spinning) setTimeout(() => showWinnerModal(c), 500);
    }
  });
  newList.forEach(c => { if (c.won) lastWinnerIds.add(c.id); });

  customers = newList;
  const el  = customers.filter(c => !c.won);
  const sz  = getSZ();

  if (spinState.spinning && spinState.startTime > 0) {
    const elapsed   = Date.now() - spinState.startTime;
    const duration  = spinState.duration;
    const remaining = duration - elapsed;

    // Only start animation if there is still meaningful time left
    if (remaining > 500 && !userSpinning && el.length >= 2) {
      userSpinning = true;
      isSpinning   = true;

      const badge = document.getElementById('spinBadge');
      if (badge) badge.classList.add('active');

      buildWheelDOM(el, sz);

      // Pass the FULL duration + how much has already elapsed
      // so easing perfectly matches admin's wheel position
      runSpinAnimation(el, sz, spinState.winnerIdx, duration, elapsed, () => {
        isSpinning   = false;
        userSpinning = false;
        const badge = document.getElementById('spinBadge');
        if (badge) badge.classList.remove('active');
      });
    }
  } else if (!userSpinning) {
    // No active spin — show idle wheel or placeholder
    if (el.length < 2) {
      showPlaceholder(customers.length === 0 ? 'Waiting for the draw to begin…' : 'All winners picked!', sz);
    } else {
      if (!document.getElementById('wheelCanvas')) {
        buildWheelDOM(el, sz);
        startIdle(el, sz);
      }
    }
  }

  // Update status message
  const won = customers.filter(c => c.won);
  const msg = document.getElementById('statusMsg');
  if (msg) {
    if (spinState.spinning)     msg.innerHTML = `🎡 <strong>Wheel is spinning!</strong> Please wait…`;
    else if (!customers.length) msg.textContent = '⏳ Waiting for customers…';
    else if (el.length < 2)    msg.textContent = `✅ Done! ${won.length} winner${won.length>1?'s':''} selected.`;
    else msg.innerHTML = `🎡 <strong>${el.length}</strong> on wheel &nbsp;·&nbsp; <strong>${won.length}</strong> winner${won.length!==1?'s':''} so far`;
  }

  const lu = document.getElementById('lastUpdated');
  if (lu) lu.textContent = new Date().toLocaleTimeString();
}

let progTimer;
function startProgress() {
  let p = 0; clearInterval(progTimer);
  const fill = document.getElementById('progressFill');
  progTimer = setInterval(() => {
    p = Math.min(p + 2, 100);
    if (fill) fill.style.width = p + '%';
    if (p >= 100) clearInterval(progTimer);
  }, 100);
}

function showWinnerModal(w) {
  document.getElementById('modalCid').textContent = w.customer_id || '—';
  document.getElementById('modalName').textContent = w.name || '';
  if (ROLE === 'admin') {
    document.getElementById('modalDetail').textContent = [w.email, w.phone].filter(Boolean).join(' · ') || 'No contact info';
  } else {
    document.getElementById('modalDetail').textContent = 'Congratulations to the winner!';
  }
  document.getElementById('winnerModal').classList.add('active');
  launchConfetti();
  launchParticleBurst();
}

function closeModal() {
  document.getElementById('winnerModal').classList.remove('active');
  stopConfetti();
}

function launchParticleBurst() {
  document.querySelectorAll('.burst-ring,.sparkle').forEach(el => el.remove());
  for (let i = 0; i < 3; i++) {
    const ring = document.createElement('div');
    ring.className = 'burst-ring';
    ring.style.animationDelay = (i * 0.12) + 's';
    document.body.appendChild(ring);
    setTimeout(() => ring.remove(), 1200);
  }
  const sparkColors = ['#6c47ff','#f5a623','#22c55e','#ef4444','#a78bfa','#38bdf8','#fb7185','#fbbf24'];
  for (let i = 0; i < 24; i++) {
    const angle = (i / 24) * 2 * Math.PI;
    const dist  = 120 + Math.random() * 160;
    const tx    = Math.cos(angle) * dist + 'px';
    const ty    = Math.sin(angle) * dist + 'px';
    const s = document.createElement('div');
    s.className = 'sparkle';
    s.style.cssText = `background:${sparkColors[i%sparkColors.length]};--tx:${tx};--ty:${ty};width:${6+Math.random()*8}px;height:${6+Math.random()*8}px;animation-delay:${Math.random()*.2}s;animation-duration:${.6+Math.random()*.5}s;`;
    document.body.appendChild(s);
    setTimeout(() => s.remove(), 1000);
  }
}

// ── Boot ─────────────────────────────────────────────────────────────────────
(async () => {
  if (!ROLE) return;
  if (ROLE === 'admin') {
    customers = await fetchCustomers();
    renderList(); updateStats(); buildAdminWheel();
  } else if (ROLE === 'user') {
    await userRefresh();
    setInterval(() => { startProgress(); userRefresh(); }, 3000);
  }
})();

function showToast(msg) {
  const t = document.getElementById('toast');
  t.textContent = msg; t.classList.add('show');
  setTimeout(() => t.classList.remove('show'), 2800);
}

let cfRun = false, cfAnim;
const CC = ['#6c47ff','#f5a623','#22c55e','#ef4444','#a78bfa','#38bdf8','#fb7185'];
function launchConfetti() {
  const cv = document.getElementById('confettiCanvas');
  cv.width = innerWidth; cv.height = innerHeight;
  const ctx = cv.getContext('2d');
  const p = Array.from({length:220}, () => ({
    x: Math.random()*cv.width, y: Math.random()*-cv.height,
    w: 7+Math.random()*10, h: 4+Math.random()*7,
    r: Math.random()*Math.PI*2, dr: (Math.random()-.5)*.22,
    vy: 1.8+Math.random()*4.5, vx: (Math.random()-.5)*3.5,
    color: CC[0|Math.random()*CC.length],
    shape: Math.random() > .5 ? 'rect' : 'circle'
  }));
  cfRun = true;
  (function draw() {
    ctx.clearRect(0,0,cv.width,cv.height);
    p.forEach(q => {
      q.x+=q.vx; q.y+=q.vy; q.r+=q.dr;
      if(q.y>cv.height){q.y=-20;q.x=Math.random()*cv.width;}
      ctx.save(); ctx.translate(q.x,q.y); ctx.rotate(q.r);
      ctx.fillStyle=q.color;
      if (q.shape === 'circle') {
        ctx.beginPath(); ctx.arc(0,0,q.w/2,0,Math.PI*2); ctx.fill();
      } else {
        ctx.fillRect(-q.w/2,-q.h/2,q.w,q.h);
      }
      ctx.restore();
    });
    if(cfRun) cfAnim = requestAnimationFrame(draw);
  })();
}
function stopConfetti() {
  cfRun = false; cancelAnimationFrame(cfAnim);
  document.getElementById('confettiCanvas').getContext('2d').clearRect(0,0,9999,9999);
}

document.getElementById('winnerModal').addEventListener('click', e => { if(e.target===document.getElementById('winnerModal'))closeModal(); });
document.addEventListener('keydown', e => { if(e.key==='Escape')closeModal(); });
</script>
</body>
</html>