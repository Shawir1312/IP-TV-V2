<?php
session_start();
require_once __DIR__ . '/../config.php';

// If already logged in
if (isset($_SESSION['admin_logged_in']) && $_SESSION['admin_logged_in'] === true) {
    header('Location: index.php');
    exit;
}

$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $user = $_POST['username'] ?? '';
    $pass = $_POST['password'] ?? '';
    $csrf = $_POST['csrf_token'] ?? '';

    if (empty($_SESSION['csrf_token']) || !hash_equals($_SESSION['csrf_token'], $csrf)) {
        $error = 'Invalid CSRF token.';
    } else {
        // Verify against database
        $pdo = get_db();
        $stmt = $pdo->prepare("SELECT id, password_hash FROM admin_users WHERE username = ?");
        $stmt->execute([$user]);
        $admin = $stmt->fetch();

        if ($admin && password_verify($pass, $admin['password_hash'])) {
            session_regenerate_id(true);
            $_SESSION['admin_logged_in'] = true;
            $_SESSION['admin_username'] = $user;
            header('Location: index.php');
            exit;
        } else {
            sleep(1); // Bruteforce delay
            $error = 'Username atau password salah!';
        }
    }
}

generate_csrf_token();
?>
<!DOCTYPE html>
<html lang="id">
<head>
<meta charset="UTF-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<title>Login Admin — IPTV Manager</title>
<link rel="stylesheet" href="assets/admin.css?v=<?= time() ?>">
<link href="https://fonts.googleapis.com/css2?family=Exo+2:wght@400;500;600;700;800;900&display=swap" rel="stylesheet">
<style>
*,*::before,*::after{box-sizing:border-box;margin:0;padding:0}
:root{--red:#D42B2B;--blue:#1B3FA6;--blue-d:#122B7A;--g50:#F8FAFF;--g100:#F0F3FA;--g200:#E0E6F5;--g400:#8A95B8;--g700:#3A4468}
body{font-family:'Exo 2',sans-serif;min-height:100vh;display:flex;overflow:hidden;background:#0D1B5E}
.L{width:55%;background:linear-gradient(135deg,#0D1B5E,var(--blue-d) 50%,#8B1414);display:flex;flex-direction:column;align-items:center;justify-content:center;position:relative;overflow:hidden}
.L::before{content:'';position:absolute;inset:0;background:url("data:image/svg+xml,%3Csvg width='60' height='60' xmlns='http://www.w3.org/2000/svg'%3E%3Ccircle cx='30' cy='30' r='3' fill='%23ffffff' fill-opacity='0.03'/%3E%3C/svg%3E")}
.lc{position:relative;z-index:1;text-align:center;padding:40px}
.lc img{max-width:280px;filter:drop-shadow(0 10px 30px rgba(0,0,0,.4));animation:fl 6s ease-in-out infinite}
@keyframes fl{0%,100%{transform:translateY(0)}50%{transform:translateY(-10px)}}
.lc-t{color:#fff;font-size:1.3rem;font-weight:700;margin-top:22px;letter-spacing:3px;text-transform:uppercase;opacity:.9}
.lc-s{color:rgba(255,255,255,.55);font-size:.82rem;margin-top:6px}
.R{width:45%;background:#fff;display:flex;align-items:center;justify-content:center;padding:40px;position:relative}
.R::before{content:'';position:absolute;top:0;left:0;width:5px;height:100%;background:linear-gradient(to bottom,var(--red),var(--blue))}
.bx{width:100%;max-width:380px}
.bx-t{font-size:1.85rem;font-weight:800;color:var(--blue-d);line-height:1.1}
.bx-t span{color:var(--red)}
.dv{width:44px;height:4px;background:linear-gradient(to right,var(--red),var(--blue));border-radius:2px;margin:12px 0}
.bx-s{color:var(--g400);font-size:.84rem;margin-bottom:28px}
.fl{display:block;font-size:.7rem;font-weight:700;color:var(--g700);text-transform:uppercase;letter-spacing:1.2px;margin-bottom:6px}
.fc{width:100%;padding:12px 15px;border:2px solid var(--g200);border-radius:10px;font-family:'Exo 2',sans-serif;font-size:.92rem;color:var(--g700);background:var(--g50);transition:.2s;outline:none}
.fc:focus{border-color:var(--blue);background:#fff;box-shadow:0 0 0 4px rgba(27,63,166,.08)}
.fg{margin-bottom:18px}
.sbtn{width:100%;padding:13px;background:linear-gradient(135deg,var(--blue),var(--blue-d));color:#fff;border:none;border-radius:10px;font-family:'Exo 2',sans-serif;font-size:.95rem;font-weight:700;letter-spacing:1px;cursor:pointer;transition:.3s;margin-top:6px}
.sbtn:hover{transform:translateY(-1px);box-shadow:0 6px 20px rgba(27,63,166,.4)}
.err{background:#FEE2E2;border-left:4px solid var(--red);color:#DC2626;padding:10px 14px;border-radius:8px;font-size:.84rem;margin-bottom:18px}
.ft{margin-top:28px;padding-top:18px;border-top:1px solid var(--g200);display:flex;justify-content:space-between;align-items:center;font-size:.73rem;color:var(--g400)}
.ft strong{color:var(--blue)}
@media(max-width:768px){.L{display:none}.R{width:100%}}
</style>
</head>
<body>
<div class="L">
    <div class="lc">
        <img src="assets/logo.png" alt="S.NET">
        <div class="lc-t">IPTV Manager</div>
        <div class="lc-s">Live Streaming Proxy Server</div>
    </div>
</div>
<div class="R">
    <div class="bx">
        <div class="bx-t">Login <span>Admin</span></div>
        <div class="dv"></div>
        <div class="bx-s">Masuk ke panel IPTV Manager S.NET</div>
        <?php if($error):?><div class="err">⚠️ <?=htmlspecialchars($error)?></div><?php endif;?>
        <form method="POST" action="login.php" id="loginForm">
            <input type="hidden" name="csrf_token" value="<?= $_SESSION['csrf_token'] ?>">
            <div class="fg"><label class="fl">Username</label><input type="text" name="username" id="username" class="fc" required autofocus value="<?=htmlspecialchars($_POST['username']??'')?>"></div>
            <div class="fg"><label class="fl">Password</label><input type="password" name="password" id="password" class="fc" required></div>
            <button type="submit" class="sbtn" id="submitBtn">🚀 Masuk ke Sistem</button>
        </form>
        <div class="ft"><span>&copy; <?=date('Y')?> <strong>S.NET</strong> — IPTV Streaming</span><span style="font-family:monospace;background:var(--g100);padding:2px 7px;border-radius:4px">v1.2</span></div>
    </div>
</div>
<script>
document.getElementById('loginForm').addEventListener('submit',function(){
  var btn=document.getElementById('submitBtn');
  btn.disabled=true;
  btn.textContent='⏳ Memproses...';
  btn.style.opacity='0.8';
});
</script>
</body>
</html>
