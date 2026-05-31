<?php
session_start();
if (empty($_SESSION['admin_logged_in']) || $_SESSION['admin_logged_in'] !== true) {
    header('Location: login.php');
    exit;
}
require_once __DIR__ . '/../config.php';
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Channel Manager - IPTV Admin</title>
    <link rel="stylesheet" href="assets/admin.css?v=<?= time() ?>">
    <script src="https://cdn.jsdelivr.net/npm/hls.js@1"></script>
    <script src="https://cdn.jsdelivr.net/npm/mpegts.js@1.7.3/dist/mpegts.min.js"></script>
    <script>
        const CSRF_TOKEN = <?= json_encode($_SESSION['csrf_token']) ?>;
    </script>
    <style>
        .channel-list {
            max-height: 400px;
            overflow-y: auto;
            border-top: 1px solid var(--g200);
            background: #fff;
        }
        .channel-item {
            padding: 12px 18px;
            border-bottom: 1px solid var(--g100);
            display: flex;
            justify-content: space-between;
            align-items: center;
            transition: background 0.2s;
        }
        .channel-item:hover {
            background: var(--g50);
        }
        .channel-item.active {
            border-left: 4px solid var(--blue);
            background: #F0FDF4; /* light green tint */
        }
        .channel-info {
            display: flex;
            align-items: center;
            gap: 15px;
        }
        .channel-logo {
            width: 44px;
            height: 44px;
            object-fit: contain;
            background: var(--g50);
            border: 1px solid var(--g200);
            border-radius: 8px;
            padding: 2px;
        }
        .channel-name {
            font-weight: 700;
            color: var(--g900);
            font-size: 0.9rem;
        }
        .channel-group {
            font-size: 0.7rem;
            color: var(--g500);
            background: var(--g100);
            padding: 2px 6px;
            border-radius: 4px;
            margin-top: 4px;
            display: inline-block;
        }
        .filter-bar {
            display: flex;
            gap: 10px;
            padding: 15px 18px;
            background: #fff;
        }
        /* Modal for Preview */
        .preview-player {
            width: 100%;
            background: #000;
            margin-top: 15px;
            border-radius: 8px;
            box-shadow: 0 10px 30px rgba(0,0,0,0.2);
        }
    </style>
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
        <a href="index.php" class="na"><div class="ni">🏠</div>Dashboard</a>
        <a href="channel.php" class="na on"><div class="ni">📺</div>Channel Manager</a>
      </div>
    </nav>
    <main class="main">
        <div class="ph">
            <div><div class="ph-t">📺 Channel Manager</div><div class="ph-s">Ganti channel dan URL sumber stream secara real-time.</div></div>
        </div>

        <div id="alert-container"></div>

        <div class="frow2" style="margin-bottom:16px;">
            <!-- Form Card for Manual Input -->
            <div class="card" style="margin-bottom:0">
                <div class="ch"><div class="ct">✏️ Manual Input / Aktif Saat Ini</div></div>
                <div class="cb">
                    <form id="channel-form">
                        <div class="fg">
                            <label class="fl">Nama Channel</label>
                            <input type="text" id="channel_name" class="fc" required placeholder="Contoh: TVRI Nasional">
                        </div>
                        <div class="fg">
                            <label class="fl">Link Stream URL</label>
                            <textarea id="stream_url" class="fc" required placeholder="http://provider.com/live.m3u8"></textarea>
                        </div>
                        <div style="display: flex; gap: 10px;">
                            <button type="submit" class="btn bp" style="flex:1; justify-content:center">💾 Simpan & Terapkan</button>
                            <button type="button" class="btn bo" onclick="testUrl()">Test Koneksi</button>
                        </div>
                        <div id="test-result" style="margin-top: 15px; font-weight: 600; font-size: 0.85rem"></div>
                    </form>
                </div>
            </div>

            <!-- Import M3U Playlist Card -->
            <div class="card" style="margin-bottom:0">
                <div class="ch"><div class="ct">📥 Import Playlist M3U</div></div>
                <div class="cb">
                    <form id="import-form">
                        <div class="fg">
                            <label class="fl">URL M3U Playlist</label>
                            <input type="text" id="playlist_url" class="fc" required placeholder="https://mgi24.github.io/tvdigital/idwork.m3u">
                        </div>
                        <button type="submit" class="btn bw" id="btn-import">⚡ Import / Update Playlist</button>
                        <div id="import-status" style="margin-top: 10px; font-size: 0.8rem; color: var(--g500); font-weight:500;"></div>
                    </form>

                    <div style="margin-top: 25px;">
                        <div class="fl">Riwayat Link (Manual)</div>
                        <div class="tw" style="border:1px solid var(--g200); border-radius:8px">
                            <table class="dt">
                                <thead>
                                    <tr>
                                        <th>Nama Channel</th>
                                        <th>Aksi</th>
                                    </tr>
                                </thead>
                                <tbody id="history-table-body">
                                    <tr><td colspan="2" class="empty" style="padding:20px">Memuat riwayat...</td></tr>
                                </tbody>
                            </table>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <!-- M3U Channels List -->
        <div class="card">
            <div class="ch">
                <div class="ct">📋 Daftar Channel dari Playlist</div>
                <span id="playlist-total-count" class="bdg bblue" style="font-size:0.75rem">0 Channel</span>
            </div>
            
            <div class="filter-bar">
                <input type="text" id="filter-search" class="fc" placeholder="Cari nama channel..." onkeyup="filterPlaylist()" style="flex:1">
                <select id="filter-group" class="fsel" onchange="filterPlaylist()" style="flex:1">
                    <option value="">Semua Kategori</option>
                </select>
            </div>

            <div class="channel-list" id="playlist-container">
                <div class="empty">
                    <div class="eico">📡</div>
                    Belum ada playlist yang diimport.<br>Silakan import M3U di atas.
                </div>
            </div>
        </div>
    </main>
</div>

    <!-- Preview Modal -->
    <div id="preview-modal" class="mo">
        <div class="md">
            <div class="mh">
                <div class="mt" id="preview-title">Preview Channel</div>
                <button class="mx" onclick="closePreview()">✕</button>
            </div>
            <div class="mb">
                <div id="preview-url" style="word-break: break-all; font-family:'JetBrains Mono',monospace; font-size: 0.75rem; color: var(--g500); margin-bottom: 10px; background:var(--g50); padding:8px; border-radius:6px; border:1px solid var(--g200)"></div>
                <video id="preview-video" class="preview-player" controls autoplay></video>
            </div>
            <div class="mf">
                <button class="btn bo" onclick="closePreview()">Batal</button>
                <button class="btn bp" id="btn-set-preview-active">✅ Terapkan sebagai Channel Aktif</button>
            </div>
        </div>
    </div>

    <script src="assets/admin.js"></script>
    <script>
        function tSB(){const s=document.getElementById('sb'),o=document.getElementById('ov'),h=document.getElementById('ham');const op=s.classList.toggle('open');o.classList.toggle('show',op);h.classList.toggle('open',op);document.body.style.overflow=op?'hidden':'';}
        function cSB(){document.getElementById('sb').classList.remove('open');document.getElementById('ov').classList.remove('show');document.getElementById('ham').classList.remove('open');document.body.style.overflow='';}

        document.addEventListener('DOMContentLoaded', () => {
            loadCurrentChannel();
            loadHistory();
            loadPlaylist();
            
            document.getElementById('channel-form').addEventListener('submit', function(e) {
                e.preventDefault();
                saveChannel();
            });

            document.getElementById('import-form').addEventListener('submit', function(e) {
                e.preventDefault();
                importPlaylist();
            });
        });

        // Override showAlert in admin.js to use SNET toast style if desired, or keep it as is.
        // The original showAlert appends to #alert-container, we can style it with .alert .ainf
        const originalShowAlert = window.showAlert;
        if(originalShowAlert) {
            window.showAlert = function(msg, type) {
                const ac = document.getElementById('alert-container');
                if(!ac) return;
                const typeClass = type === 'success' ? 'aok' : (type === 'error' ? 'aerr' : 'ainf');
                const icon = type === 'success' ? '✅' : (type === 'error' ? '❌' : 'ℹ️');
                ac.innerHTML = `<div class="alert ${typeClass}">${icon} ${msg}</div>`;
                setTimeout(() => { ac.innerHTML = ''; }, 5000);
            }
        }

        // Override render functions from admin.js to match new classes
        window.renderHistory = function() {
            const tbody = document.getElementById('history-table-body');
            tbody.innerHTML = '';
            
            if (channelHistory.length === 0) {
                tbody.innerHTML = '<tr><td colspan="2" class="empty">Belum ada riwayat</td></tr>';
                return;
            }

            channelHistory.forEach((item, index) => {
                const tr = document.createElement('tr');
                tr.innerHTML = `
                    <td>
                        <strong style="font-size:0.85rem; color:var(--g900)">${item.name}</strong>
                        <div style="font-size:0.7rem; color:var(--g400); font-family:'JetBrains Mono',monospace">${item.url.substring(0,40)}...</div>
                    </td>
                    <td>
                        <button class="btn bs bsm" onclick="useHistory(${index})" title="Gunakan"><span style="font-size:1rem">📺</span></button>
                        <button class="btn bd bsm" onclick="deleteHistory(${index})" title="Hapus"><span style="font-size:1rem">🗑️</span></button>
                    </td>
                `;
                tbody.appendChild(tr);
            });
        };

        window.renderPlaylist = function(items) {
            const container = document.getElementById('playlist-container');
            container.innerHTML = '';
            
            if (!items || items.length === 0) {
                container.innerHTML = '<div class="empty"><div class="eico">📡</div>Tidak ada channel ditemukan</div>';
                return;
            }

            items.forEach(item => {
                const div = document.createElement('div');
                div.className = 'channel-item';
                
                // Add active class if it's the current channel
                const currentName = document.getElementById('channel_name').value;
                if (currentName === item.channel_name) {
                    div.classList.add('active');
                }
                
                const safeName = (item.channel_name || '').replace(/'/g, "\\'");
                const safeUrl = (item.stream_url || '').replace(/'/g, "\\'");

                div.innerHTML = `
                    <div class="channel-info">
                        ${item.logo_url ? `<img src="${item.logo_url}" class="channel-logo" loading="lazy" onerror="this.src='data:image/svg+xml,%3Csvg xmlns=\\'http://www.w3.org/2000/svg\\' viewBox=\\'0 0 24 24\\' fill=\\'%23ccc\\'%3E%3Cpath d=\\'M21 3H3c-1.1 0-2 .9-2 2v12c0 1.1.9 2 2 2h5v2h8v-2h5c1.1 0 1.99-.9 1.99-2L23 5c0-1.1-.9-2-2-2zm0 14H3V5h18v12zm-5-6l-7 4V7z\\'/%3E%3C/svg%3E'">` 
                                    : `<div class="channel-logo" style="display:flex;align-items:center;justify-content:center;color:#aaa">📺</div>`}
                        <div>
                            <div class="channel-name">${item.channel_name}</div>
                            ${item.group_name ? `<div class="channel-group">${item.group_name}</div>` : ''}
                        </div>
                    </div>
                    <div>
                        <button class="btn bo bsm" onclick="previewChannel(${item.id})">▶️ Play</button>
                        <button class="btn bp bsm" onclick="setPlaylistChannel(${item.id})">✅ Pilih</button>
                    </div>
                `;
                container.appendChild(div);
            });
        };

    </script>
</body>
</html>
