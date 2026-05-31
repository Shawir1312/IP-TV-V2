<?php
session_start();
if (empty($_SESSION['admin_logged_in']) || $_SESSION['admin_logged_in'] !== true) {
    header('Location: login.php');
    exit;
}

// Calculate uptime (approximate based on filemtime of config.php)
$uptime_start = filemtime(__DIR__ . '/../config.php');
$uptime_seconds = time() - $uptime_start;
$uptime_str = gmdate("H\h i\m s\s", $uptime_seconds);
// If it's more than 24 hours
if ($uptime_seconds > 86400) {
    $days = floor($uptime_seconds / 86400);
    $uptime_str = $days . "d " . gmdate("H\h i\m s\s", $uptime_seconds % 86400);
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Dashboard - IPTV Admin</title>
    <link rel="stylesheet" href="assets/admin.css?v=<?= time() ?>">
    <script>
        const CSRF_TOKEN = <?= json_encode($_SESSION['csrf_token'] ?? '') ?>;
    </script>
</head>
<body>
<header class="hdr">
  <button class="ham" id="ham" onclick="tSB()"><span></span><span></span><span></span></button>
  <img src="assets/logo.png" alt="IPTV" class="hdr-logo" onerror="this.style.display='none'">
  <div style="width:1px;height:28px;background:rgba(255,255,255,.2);flex-shrink:0"></div>
  <div class="hdr-title">IPTV Manager</div>
  <div class="hdr-r">
    <div class="hdr-badge">👤 Admin<span class="role">ROOT</span></div>
    <a href="logout.php" class="btn-lo">⏻ Keluar</a>
  </div>
</header>
<div class="ov" id="ov" onclick="cSB()"></div>
<div style="display:flex;margin-top:var(--hh)">
    <nav class="sb" id="sb">
      <div class="sb-ih"><span style="font-size:.8rem;font-weight:700;color:var(--g600)">Menu</span><button class="sb-close" onclick="cSB()">✕ Tutup</button></div>
      <div class="sb-sec">
        <div class="sb-st">Utama</div>
        <a href="index.php" class="na on"><div class="ni">🏠</div>Dashboard</a>
        <a href="channel.php" class="na"><div class="ni">📺</div>Channel Manager</a>
      </div>
    </nav>
    <main class="main">
        <div class="ph">
            <div><div class="ph-t">🏠 Dashboard Monitoring</div><div class="ph-s">Uptime Server: <strong id="server-uptime"><?= $uptime_str ?></strong></div></div>
        </div>

        <div class="stats">
            <div class="stat" style="--c:var(--blue)"><div class="stat-l">Viewer Aktif</div><div class="stat-n" id="active-count">0</div><div class="stat-d">Sedang menonton saat ini</div></div>
            <div class="stat" style="--c:#22C55E"><div class="stat-l">Status Stream</div><div class="stat-n" id="stream-status-text" style="font-size:1.5rem; margin-top:15px;"><span class="bdg bgray">Mengecek...</span></div><div class="stat-d" id="current-channel-name">-</div></div>
        </div>

        <div class="card">
            <div class="ch"><div class="ct">👥 Tabel Viewer Aktif</div></div>
            <div class="tw"><table class="dt">
                <thead>
                    <tr>
                        <th>IP Address</th>
                        <th>Waktu Mulai</th>
                        <th>Last Ping</th>
                        <th>Device / User Agent</th>
                    </tr>
                </thead>
                <tbody id="viewers-table-body">
                    <tr><td colspan="4" class="empty">Memuat data...</td></tr>
                </tbody>
            </table></div>
        </div>

        <div class="card">
            <div class="ch"><div class="ct">🖼️ Pengaturan Bingkai (Frame)</div></div>
            <div class="cb">
                <form id="frame-settings-form">
                    <div class="frow">
                        <div class="fg">
                            <label class="fl">Mode Bingkai</label>
                            <select id="frame_mode" class="fsel">
                                <option value="off">Tanpa Bingkai (Normal)</option>
                                <option value="on">Seterusnya (Selalu Tampil)</option>
                                <option value="timer">Gunakan Timer</option>
                            </select>
                        </div>
                        <div class="fg">
                            <label class="fl">Upload Gambar Bingkai Baru (Opsional)</label>
                            <input type="file" id="frame_image" class="fc" accept="image/png, image/jpeg, image/gif" style="padding-top:6px">
                        </div>
                    </div>
                    <div class="frow" id="timer-settings" style="display: none;">
                        <div class="fg">
                            <label class="fl">Durasi Tampil (Menit)</label>
                            <input type="number" id="frame_timer_on" class="fc" value="1">
                        </div>
                        <div class="fg">
                            <label class="fl">Durasi Sembunyi (Menit)</label>
                            <input type="number" id="frame_timer_off" class="fc" value="10">
                        </div>
                    </div>
                    <button type="submit" class="btn bp">💾 Simpan Pengaturan Bingkai</button>
                    <span id="frame-settings-msg" style="margin-left: 10px; font-weight:600; font-size:13px"></span>
                </form>
            </div>
        </div>

        <div class="card">
            <div class="ch"><div class="ct">📋 Log Akses Terbaru</div></div>
            <div class="cb">
                <div class="log-box" id="recent-logs">Memuat log...</div>
            </div>
        </div>
    </main>
</div>

    <script src="assets/admin.js"></script>
    <script>
        function tSB(){const s=document.getElementById('sb'),o=document.getElementById('ov'),h=document.getElementById('ham');const op=s.classList.toggle('open');o.classList.toggle('show',op);h.classList.toggle('open',op);document.body.style.overflow=op?'hidden':'';}
        function cSB(){document.getElementById('sb').classList.remove('open');document.getElementById('ov').classList.remove('show');document.getElementById('ham').classList.remove('open');document.body.style.overflow='';}
        
        // Init Dashboard refresh
        document.addEventListener('DOMContentLoaded', () => {
            refreshDashboard();
            loadFrameSettings();
            setInterval(refreshDashboard, 10000); // 10 seconds auto-refresh
            
            const frameMode = document.getElementById('frame_mode');
            const timerSettings = document.getElementById('timer-settings');
            if (frameMode && timerSettings) {
                frameMode.addEventListener('change', () => {
                    if (frameMode.value === 'timer') {
                        timerSettings.style.display = 'grid';
                    } else {
                        timerSettings.style.display = 'none';
                    }
                });
            }

            const frameForm = document.getElementById('frame-settings-form');
            if (frameForm) {
                frameForm.addEventListener('submit', (e) => {
                    e.preventDefault();
                    saveFrameSettings();
                });
            }
        });

        function loadFrameSettings() {
            fetch('api.php?action=get_channel')
                .then(res => res.json())
                .then(data => {
                    if (data.status === 'ok' && data.data && data.data.settings) {
                        const s = data.data.settings;
                        if (s.frame_mode) document.getElementById('frame_mode').value = s.frame_mode;
                        if (s.frame_timer_on) document.getElementById('frame_timer_on').value = s.frame_timer_on;
                        if (s.frame_timer_off) document.getElementById('frame_timer_off').value = s.frame_timer_off;
                        
                        if (s.frame_mode === 'timer') {
                            document.getElementById('timer-settings').style.display = 'grid';
                        }
                    }
                });
        }

        function saveFrameSettings() {
            const mode = document.getElementById('frame_mode').value;
            const tOn = document.getElementById('frame_timer_on').value;
            const tOff = document.getElementById('frame_timer_off').value;
            const fileInput = document.getElementById('frame_image');
            const msg = document.getElementById('frame-settings-msg');

            msg.textContent = 'Menyimpan...';
            msg.style.color = '#888';

            const formData = new FormData();
            formData.append('frame_mode', mode);
            formData.append('frame_timer_on', tOn);
            formData.append('frame_timer_off', tOff);
            formData.append('csrf_token', CSRF_TOKEN);
            
            if (fileInput.files.length > 0) {
                formData.append('frame_image', fileInput.files[0]);
            }

            fetch('api.php?action=save_settings', {
                method: 'POST',
                body: formData
            })
            .then(res => res.json())
            .then(data => {
                if (data.status === 'ok') {
                    msg.textContent = '✅ Disimpan';
                    msg.style.color = '#15803D';
                    fileInput.value = ''; // Reset file input
                    setTimeout(() => { msg.textContent = ''; }, 3000);
                } else {
                    msg.textContent = '❌ Gagal: ' + (data.message || '');
                    msg.style.color = 'var(--red)';
                }
            })
            .catch(err => {
                msg.textContent = '❌ Error';
                msg.style.color = 'var(--red)';
            });
        }
    </script>
</body>
</html>
