<?php
require_once __DIR__ . '/config.php';

session_start();
header('Content-Type: text/html; charset=utf-8');
header('X-Frame-Options: DENY');
header('X-Content-Type-Options: nosniff');
header('Referrer-Policy: strict-origin-when-cross-origin');

$rooms_dir   = __DIR__ . '/rooms/';
$uploads_dir = __DIR__ . '/uploads/';
$admin_dir   = __DIR__ . '/admin/';
$rate_dir    = __DIR__ . '/ratelimit/';
$v2v_dir     = __DIR__ . '/v2v/';

foreach ([$rooms_dir, $uploads_dir, $admin_dir, $rate_dir, $v2v_dir] as $d) {
    if (!is_dir($d)) mkdir($d, 0755, true);
}

function v2v_log($action, $room_id = '', $meta = []) {
    global $v2v_dir;
    $entry = [
        'ts'      => time(),
        'dt'      => date('Y-m-d H:i:s'),
        'action'  => $action,
        'room'    => $room_id,
        'ip'      => hash('sha256', ($_SERVER['REMOTE_ADDR'] ?? '0') . ':v2v_2026'),
        'ua'      => substr($_SERVER['HTTP_USER_AGENT'] ?? '', 0, 150),
        'sid'     => session_id() ?: 'none',
        'meta'    => $meta,
    ];
    $file = $v2v_dir . 'v2v_' . date('Y-m-d') . '.jsonl';
    $fp = fopen($file, 'a');
    if ($fp) {
        flock($fp, LOCK_EX);
        fwrite($fp, json_encode($entry, JSON_UNESCAPED_UNICODE) . "\n");
        flock($fp, LOCK_UN);
        fclose($fp);
    }
    v2v_analytics($action, $room_id, $meta);
}

function v2v_analytics($action, $room_id = '', $meta = []) {
    global $admin_dir;
    $file = $admin_dir . 'analytics.json';
    $fp = fopen($file, 'c+');
    if ($fp && flock($fp, LOCK_EX)) {
        $content = stream_get_contents($fp);
        $data = $content ? json_decode($content, true) : [
            'total_visits' => 0, 'total_rooms_created' => 0, 'total_rooms_joined' => 0,
            'total_messages' => 0, 'total_audio' => 0, 'total_images' => 0,
            'total_files' => 0, 'total_participants' => 0, 'total_pings' => 0,
            'total_errors' => 0, 'total_rate_limits' => 0, 'total_decrypt_fails' => 0,
            'daily' => [], 'hourly' => [], 'actions' => []
        ];
        $today = date('Y-m-d');
        $hour  = date('Y-m-d H:00');
        if (!isset($data['daily'][$today]))
            $data['daily'][$today] = ['visits'=>0,'rooms_created'=>0,'rooms_joined'=>0,
                'messages'=>0,'audio'=>0,'images'=>0,'files'=>0,'participants'=>0,
                'pings'=>0,'errors'=>0,'rate_limits'=>0,'decrypt_fails'=>0];
        if (!isset($data['hourly'][$hour]))
            $data['hourly'][$hour] = ['messages'=>0,'files'=>0,'visits'=>0];
        $data['actions'][$action] = ($data['actions'][$action] ?? 0) + 1;

        switch ($action) {
            case 'visit': case 'web_visit':
                $data['total_visits']++; $data['daily'][$today]['visits']++; $data['hourly'][$hour]['visits']++; break;
            case 'room_create': case 'web_room_create':
                $data['total_rooms_created']++; $data['daily'][$today]['rooms_created']++; break;
            case 'room_join': case 'web_room_join':
                $data['total_rooms_joined']++; $data['daily'][$today]['rooms_joined']++; break;
            case 'msg_send':
                $data['total_messages']++; $data['daily'][$today]['messages']++; $data['hourly'][$hour]['messages']++;
                if (!empty($meta['type'])) {
                    if ($meta['type']==='audio') { $data['total_audio']++; $data['daily'][$today]['audio']++; }
                    if ($meta['type']==='image') { $data['total_images']++; $data['daily'][$today]['images']++; }
                }
                break;
            case 'file_upload':
                $data['total_files']++; $data['daily'][$today]['files']++; $data['hourly'][$hour]['files']++; break;
            case 'participant_add':
                $data['total_participants']++; $data['daily'][$today]['participants']++; break;
            case 'ping':
                $data['total_pings']++; $data['daily'][$today]['pings']++; break;
            case 'rate_limit_hit':
                $data['total_rate_limits']++; $data['daily'][$today]['rate_limits']++; break;
            case 'api_error': case 'security_alert':
                $data['total_errors']++; $data['daily'][$today]['errors']++; break;
            case 'decrypt_fail':
                $data['total_decrypt_fails']++; $data['daily'][$today]['decrypt_fails']++; break;
        }
        if (count($data['daily']) > 30)
            $data['daily'] = array_slice($data['daily'], -30, null, true);
        if (count($data['hourly']) > 72)
            $data['hourly'] = array_slice($data['hourly'], -72, null, true);

        ftruncate($fp, 0); rewind($fp);
        fwrite($fp, json_encode($data, JSON_PRETTY_PRINT));
        flock($fp, LOCK_UN);
        fclose($fp);
    }
}

function genId($len = 6) {
    return str_pad(mt_rand(1, pow(10, $len) - 1), $len, '0', STR_PAD_LEFT);
}

function rateLimit($ip) {
    global $rate_dir;
    $file = $rate_dir . md5($ip) . '.json';
    $now  = time();
    $data = @json_decode(@file_get_contents($file), true);
    if (!$data || ($now - ($data['t'] ?? 0)) > RATE_LIMIT_WINDOW)
        $data = ['c' => 0, 't' => $now];
    $data['c']++;
    file_put_contents($file, json_encode($data), LOCK_EX);
    if ($data['c'] > RATE_LIMIT_MAX) {
        v2v_log('rate_limit_hit', '', ['count' => $data['c']]);
        http_response_code(429);
        header('Content-Type: application/json');
        die(json_encode(['success' => false, 'error' => 'Rate limit exceeded']));
    }
}

function cleanUp($dir) {
    $files = glob($dir . '*');
    $now   = time();
    foreach ($files as $f) {
        if (is_file($f) && $now - filemtime($f) > ROOM_TTL) @unlink($f);
    }
    $files = glob($dir . '*');
    if (count($files) > MAX_FILES_DIR) {
        usort($files, fn($a,$b) => filemtime($a) - filemtime($b));
        for ($i = 0; $i < count($files) - MAX_FILES_DIR; $i++)
            if (is_file($files[$i])) @unlink($files[$i]);
    }
}

function deleteInactiveRooms() {
    global $rooms_dir;
    $now = time();
    foreach (glob($rooms_dir . '*.json') as $file) {
        $rd = @json_decode(@file_get_contents($file), true);
        if (($rd['last_activity'] ?? 0) < $now - ROOM_TTL) {
            $rid = basename($file, '.json');
            @unlink($file);
            v2v_log('room_expire', $rid, ['age_h' => round(($now - ($rd['last_activity'] ?? 0)) / 3600, 1)]);
        }
    }
}

function validateMime($tmpPath) {
    $allowed = ['image/jpeg','image/png','image/gif','image/webp',
                'audio/webm','audio/ogg','audio/wav','audio/mp4','audio/mpeg',
                'video/webm','video/mp4','application/octet-stream'];
    $finfo = new finfo(FILEINFO_MIME_TYPE);
    $mime  = $finfo->file($tmpPath);
    return in_array($mime, $allowed) ? $mime : false;
}
