<?php
// proxy_stream.php - Real-Time Relay Proxy Server (CDN Style)
require_once __DIR__ . '/config.php';
require_once __DIR__ . '/session_tracker.php';
require_once __DIR__ . '/logger.php';

// Disable timeout & output buffering
set_time_limit(0);
while (ob_get_level() > 0) {
    ob_end_clean();
}

$start_time = date('Y-m-d H:i:s');
$is_main_request = !isset($_GET['url']);
$token = null;

if ($is_main_request) {
    $token = init_session_tracking();
    if ($token) {
        setcookie('session_token', $token, time() + 86400, '/', '', false, true);
        log_start();
    }
} else {
    if (isset($_COOKIE['session_token'])) {
        update_session_ping($_COOKIE['session_token']);
    }
}

// Konfigurasi Cache Relay
define('CACHE_DIR', __DIR__ . '/cache/');
if (!is_dir(CACHE_DIR)) {
    @mkdir(CACHE_DIR, 0777, true);
}
define('M3U8_CACHE_TTL', 2);
define('TS_CACHE_TTL', 300); // 5 Menit TTL agar buffer player aman

// Probabilistic Garbage Collection (5% chance)
if (rand(1, 100) <= 5) {
    cleanup_cache();
}

function get_current_stream_url() {
    $pdo = get_db();
    $stmt = $pdo->prepare("SELECT stream_url FROM channels WHERE is_active = 1 LIMIT 1");
    $stmt->execute();
    $row = $stmt->fetch();
    return $row ? $row['stream_url'] : null;
}

function rel2abs($rel, $base) {
    if (parse_url($rel, PHP_URL_SCHEME) != '') return $rel;
    if (strlen($rel) === 0) return $base;
    if ($rel[0] == '#' || $rel[0] == '?') return $base . $rel;
    $parsed = parse_url($base);
    $scheme = $parsed['scheme'] ?? 'http';
    $host = $parsed['host'] ?? '';
    $port = isset($parsed['port']) ? ':' . $parsed['port'] : '';
    $path = $parsed['path'] ?? '/';
    $path = preg_replace('#/[^/]*$#', '', $path);
    if (strlen($rel) > 0 && $rel[0] == '/') $path = '';
    $abs = "$host$port$path/$rel";
    $re = array('#(/\.?/)#', '#/(?!\.\.)[^/]+/\.\./#');
    for ($n = 1; $n > 0; $abs = preg_replace($re[1], '/', $abs, -1, $n)) {}
    return $scheme . '://' . $abs;
}

function validate_proxy_url($url) {
    $parsed = parse_url($url);
    if (!$parsed || !isset($parsed['host'])) return false;
    $host = $parsed['host'];
    $ip = gethostbyname($host);
    if (filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE) === false) {
        return false;
    }
    $scheme = strtolower($parsed['scheme'] ?? '');
    if ($scheme !== 'http' && $scheme !== 'https') return false;
    return true;
}

function cleanup_cache() {
    $now = time();
    $files = @glob(CACHE_DIR . '*');
    if (!$files) return;
    foreach ($files as $file) {
        if (!is_file($file)) continue;
        if (substr($file, -5) === '.lock') continue; 
        $mtime = filemtime($file);
        $age = $now - $mtime;
        if (strpos($file, '_m3u8') !== false) {
            if ($age > 5) @unlink($file);
        } else {
            if ($age > TS_CACHE_TTL) @unlink($file);
        }
    }
}

// === DECODE URL ===
if ($is_main_request) {
    $target_url = get_current_stream_url();
} else {
    $raw_url = $_GET['url'] ?? '';
    $target_url = base64_decode($raw_url, true);
    if ($target_url === false) {
        http_response_code(400);
        die("Invalid URL parameter.");
    }
}

if (!$target_url) {
    http_response_code(404);
    die("Stream URL not found.");
}

if (!validate_proxy_url($target_url)) {
    http_response_code(403);
    die("URL not allowed.");
}

$url_path = strtolower(parse_url($target_url, PHP_URL_PATH) ?? '');
$is_m3u8 = (stripos($url_path, '.m3u8') !== false) || $is_main_request;

$hash = md5($target_url);
if ($is_m3u8) {
    $hash .= "_m3u8";
}

$cache_file = CACHE_DIR . $hash . ($is_m3u8 ? '.m3u8' : '.ts');
$lock_file  = $cache_file . '.lock';
$tmp_file   = $cache_file . '.tmp';

function wait_for_cache($cache_file, $lock_file) {
    $attempts = 0;
    // Maksimal tunggu 30 detik (50ms x 600) untuk mencegah client 502 Bad Gateway saat TVRI lambat merespon
    while (!file_exists($cache_file) && file_exists($lock_file) && $attempts < 600) {
        usleep(50000); // 50ms wait
        $attempts++;
    }
}

if ($is_m3u8) {
    header('Content-Type: application/vnd.apple.mpegurl');
    header('Cache-Control: no-cache, no-store, must-revalidate');
    header('Access-Control-Allow-Origin: *');
    header('X-Content-Type-Options: nosniff');
    
    $is_fresh = file_exists($cache_file) && (time() - filemtime($cache_file)) <= M3U8_CACHE_TTL;
    
    if (!$is_fresh) {
        // Fetch M3U8 without locking to avoid blocking clients during playlist update
        $ch = curl_init();
        curl_setopt($ch, CURLOPT_URL, $target_url);
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($ch, CURLOPT_FOLLOWLOCATION, true);
        curl_setopt($ch, CURLOPT_USERAGENT, 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) VLC/3.0.18');
        curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, false);
        curl_setopt($ch, CURLOPT_SSL_VERIFYHOST, false);
        curl_setopt($ch, CURLOPT_TIMEOUT, 10);
        $content = curl_exec($ch);
        $http_code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);
        
        if ($http_code == 200 && !empty($content)) {
            $lines = explode("\n", $content);
            $output = "";
            $is_master = false;
            
            // Cek apakah master playlist
            foreach ($lines as $line) {
                if (strpos($line, '#EXT-X-STREAM-INF') !== false) {
                    $is_master = true; break;
                }
            }
            
            if ($is_master) {
                // Parse master playlist dan cari bandwidth tertinggi
                $max_bw = -1;
                $best_variant_lines = [];
                $header_lines = [];
                
                $current_ext = "";
                $current_bw = 0;
                
                foreach ($lines as $line) {
                    $l = trim($line);
                    if (empty($l)) continue;
                    
                    if (strpos($l, '#EXTM3U') === 0 || strpos($l, '#EXT-X-VERSION') === 0 || strpos($l, '#EXT-X-INDEPENDENT-SEGMENTS') === 0 || strpos($l, '#EXT-X-MEDIA') === 0) {
                        if (preg_match('/URI="([^"]+)"/', $l, $matches)) {
                            $original_uri = $matches[1];
                            $absolute_uri = rel2abs($original_uri, $target_url);
                            $proxied_uri = "proxy_stream.php?url=" . urlencode(base64_encode($absolute_uri));
                            $l = str_replace('URI="' . $original_uri . '"', 'URI="' . $proxied_uri . '"', $l);
                        }
                        $header_lines[] = $l;
                    } elseif (strpos($l, '#EXT-X-STREAM-INF') === 0) {
                        $current_ext = $l;
                        // Kadang ada multiple spasi atau urutan beda
                        if (preg_match('/BANDWIDTH=(\d+)/', $l, $m)) {
                            $current_bw = (int)$m[1];
                        }
                    } elseif ($l[0] !== '#' && $current_ext !== "") {
                        $absolute_url = rel2abs($l, $target_url);
                        $proxied_url = "proxy_stream.php?url=" . urlencode(base64_encode($absolute_url));
                        
                        if ($current_bw > $max_bw) {
                            $max_bw = $current_bw;
                            $best_variant_lines = [$current_ext, $proxied_url];
                        }
                        $current_ext = "";
                    }
                }
                
                $output = implode("\n", $header_lines) . "\n";
                if (!empty($best_variant_lines)) {
                    $output .= implode("\n", $best_variant_lines) . "\n";
                }
            } else {
                // Media playlist biasa
                foreach ($lines as $line) {
                    $line = trim($line);
                    if (empty($line)) continue;
                    if ($line[0] === '#') {
                        if (preg_match('/URI="([^"]+)"/', $line, $matches)) {
                            $original_uri = $matches[1];
                            $absolute_uri = rel2abs($original_uri, $target_url);
                            $proxied_uri = "proxy_stream.php?url=" . urlencode(base64_encode($absolute_uri));
                            $line = str_replace('URI="' . $original_uri . '"', 'URI="' . $proxied_uri . '"', $line);
                        }
                        $output .= $line . "\n";
                    } else {
                        $absolute_url = rel2abs($line, $target_url);
                        $proxied_url = "proxy_stream.php?url=" . urlencode(base64_encode($absolute_url));
                        $output .= $proxied_url . "\n";
                    }
                }
            }
            file_put_contents($cache_file, $output);
            echo $output;
        } else {
            // Fallback to cache if source fails temporarily
            if (file_exists($cache_file)) {
                readfile($cache_file);
            } else {
                http_response_code(502);
                die("Source playlist unavailable.");
            }
        }
    } else {
        readfile($cache_file);
    }
} else {
    // TS CHUNK - FAST NATIVE FETCH & SERVE
    header('Cache-Control: public, max-age=3600');
    header('Access-Control-Allow-Origin: *');
    header('X-Content-Type-Options: nosniff');
    
    if (!file_exists($cache_file) || filesize($cache_file) == 0) {
        $fp_lock = fopen($lock_file, 'c');
        if ($fp_lock && flock($fp_lock, LOCK_EX | LOCK_NB)) {
            
            $fp_cache = fopen($tmp_file, 'w');
            if ($fp_cache) {
                // Send header immediately to trigger player download start
                header('Content-Type: video/MP2T');
                header('X-Accel-Buffering: no');
                
                $ch = curl_init();
                curl_setopt($ch, CURLOPT_URL, $target_url);
                curl_setopt($ch, CURLOPT_FOLLOWLOCATION, true);
                curl_setopt($ch, CURLOPT_USERAGENT, 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) VLC/3.0.18');
                curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, false);
                curl_setopt($ch, CURLOPT_SSL_VERIFYHOST, false);
                curl_setopt($ch, CURLOPT_CONNECTTIMEOUT, 5);
                curl_setopt($ch, CURLOPT_TIMEOUT, 30);
                
                // Variabel bantuan untuk threshold
                $bytes_downloaded = 0;
                
                // CDN Buffer Delay for Continuous Streams
                $is_buffering = $is_main_request ? true : false;
                $startup_buffer = "";
                $buffer_target = 6 * 1024 * 1024; // 6MB buffer (~30 detik delay)
                
                curl_setopt($ch, CURLOPT_WRITEFUNCTION, function($ch, $data) use ($fp_cache, &$bytes_downloaded, &$is_buffering, &$startup_buffer, $buffer_target) {
                    $len = strlen($data);
                    
                    // Simpan ke disk (cache CDN)
                    fwrite($fp_cache, $data);
                    
                    if ($is_buffering) {
                        $startup_buffer .= $data;
                        // Tunggu sampai terkumpul 2MB (10 detik) sebelum dikirim, agar client punya buffer besar
                        if (strlen($startup_buffer) >= $buffer_target) {
                            $is_buffering = false;
                            echo $startup_buffer;
                            $startup_buffer = ""; // kosongkan RAM
                            @flush();
                            if (ob_get_level() > 0) @ob_flush();
                        }
                    } else {
                        // Stream ke layar
                        echo $data;
                        $bytes_downloaded += $len;
                        
                        // Flush ke koneksi klien HANYA tiap 128KB (mencegah CPU load 100% dan PHP nge-hang)
                        if ($bytes_downloaded >= 131072) {
                            @flush();
                            if (ob_get_level() > 0) @ob_flush();
                            $bytes_downloaded = 0;
                        }
                    }
                    
                    // Batalkan curl jika klien disconnect
                    if (connection_aborted()) return 0;
                    return $len;
                });
                
                curl_exec($ch);
                $http_code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
                curl_close($ch);
                fclose($fp_cache);
                
                // Pastikan file sukses ditarik
                if ($http_code == 200) {
                    rename($tmp_file, $cache_file);
                } else {
                    @unlink($tmp_file);
                }
            }
            
            flock($fp_lock, LOCK_UN);
            fclose($fp_lock);
            @unlink($lock_file);
            
        } else {
            // Client 2..N : Wait for Client 1 to finish downloading 
            if ($fp_lock) fclose($fp_lock);
            wait_for_cache($cache_file, $lock_file);
        }
    }
    
    // Serve dari Cache lokal
    if (file_exists($cache_file) && filesize($cache_file) > 0) {
        header('Content-Type: video/MP2T');
        header('X-Accel-Buffering: no');
        readfile($cache_file);
    } else {
        http_response_code(502);
        die("Source stream unavailable or timeout.");
    }
}

if ($is_main_request && $token) {
    log_stop($start_time);
}
?>
