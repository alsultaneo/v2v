<?php
require_once __DIR__ . '/server.php';

cleanUp($uploads_dir);
deleteInactiveRooms();
rateLimit($_SERVER['REMOTE_ADDR'] ?? '0.0.0.0');

if (!isset($_SESSION['visited'])) {
    v2v_log('web_visit');
    $_SESSION['visited'] = true;
}

if (isset($_POST['create_room'])) {
    do { $rid = genId(); $rf = $rooms_dir . $rid . '.json'; } while (file_exists($rf));
    file_put_contents($rf, json_encode([
        'id' => $rid, 'created_at' => time(), 'last_activity' => time(),
        'messages' => [], 'participants' => []
    ], JSON_PRETTY_PRINT), LOCK_EX);
    v2v_log('web_room_create', $rid);
    header("Location: index.php?room=$rid"); exit();
}

if (isset($_POST['join_room'])) {
    $rid = preg_replace('/[^0-9]/', '', trim($_POST['room_id'] ?? ''));
    if (strlen($rid) === 6 && file_exists($rooms_dir . $rid . '.json')) {
        v2v_log('web_room_join', $rid);
        header("Location: index.php?room=$rid"); exit();
    }
    $error = 'Room not found';
    v2v_log('web_room_join_fail', $rid, ['error' => 'not_found']);
}

if (isset($_GET['api'])) {
    header('Content-Type: application/json; charset=utf-8');
    $action  = $_GET['action'] ?? $_POST['action'] ?? '';
    $room_id = preg_replace('/[^0-9]/', '', $_GET['room'] ?? $_POST['room'] ?? '');

    switch ($action) {

        case 'api_schema':
            v2v_log('api_schema_request');
            die(json_encode(['version' => API_VERSION, 'e2e' => true,
                'note' => 'All payloads AES-256-GCM encrypted client-side. Server is zero-knowledge.',
                'endpoints' => [
                    'POST ?api=1&action=create_room'                        => 'Create room',
                    'POST ?api=1&action=join_room&room=ID'                  => 'Validate room',
                    'POST ?api=1&action=send_message&room=ID'               => 'Send encrypted message',
                    'GET  ?api=1&action=get_messages&room=ID&last_id=0'     => 'Long-poll messages',
                    'GET  ?api=1&action=get_history&room=ID'                => 'Last 100 messages',
                    'POST ?api=1&action=add_participant&room=ID'            => 'Add encrypted participant',
                    'GET  ?api=1&action=get_participants&room=ID'           => 'Participant list',
                    'POST ?api=1&action=upload_file&room=ID'                => 'Upload encrypted file blob',
                    'GET  ?api=1&action=room_info&room=ID'                  => 'Room metadata',
                    'POST ?api=1&action=ping&room=ID'                       => 'Keepalive ping',
                ]], JSON_PRETTY_PRINT));

        case 'create_room':
            do { $rid = genId(); $rf = $rooms_dir . $rid . '.json'; } while (file_exists($rf));
            file_put_contents($rf, json_encode([
                'id' => $rid, 'created_at' => time(), 'last_activity' => time(),
                'messages' => [], 'participants' => []
            ], JSON_PRETTY_PRINT), LOCK_EX);
            v2v_log('room_create', $rid, ['method' => 'api']);
            die(json_encode(['success' => true, 'room_id' => $rid, 'api_version' => API_VERSION]));

        case 'join_room':
            if (!$room_id || !file_exists($rooms_dir . $room_id . '.json')) {
                v2v_log('room_join_fail', $room_id, ['error' => 'not_found']);
                http_response_code(404);
                die(json_encode(['success' => false, 'error' => 'Room not found']));
            }
            v2v_log('room_join', $room_id);
            die(json_encode(['success' => true, 'room_id' => $room_id]));

        case 'room_info':
            if (!$room_id || !file_exists($rooms_dir . $room_id . '.json')) {
                http_response_code(404); die(json_encode(['success' => false, 'error' => 'Not found']));
            }
            $rd = json_decode(file_get_contents($rooms_dir . $room_id . '.json'), true);
            v2v_log('room_info', $room_id);
            die(json_encode(['success' => true, 'room_id' => $room_id,
                'created_at' => $rd['created_at'] ?? 0,
                'last_activity' => $rd['last_activity'] ?? 0,
                'message_count' => count($rd['messages'] ?? []),
                'participant_count' => count($rd['participants'] ?? [])]));

        case 'ping':
            if (!$room_id || !file_exists($rooms_dir . $room_id . '.json')) {
                http_response_code(404); die(json_encode(['success' => false]));
            }
            $fp = fopen($rooms_dir . $room_id . '.json', 'c+');
            if ($fp && flock($fp, LOCK_EX)) {
                $rd = json_decode(stream_get_contents($fp), true);
                $rd['last_activity'] = time();
                ftruncate($fp, 0); rewind($fp);
                fwrite($fp, json_encode($rd, JSON_PRETTY_PRINT));
                fflush($fp); flock($fp, LOCK_UN); fclose($fp);
            }
            v2v_log('ping', $room_id);
            die(json_encode(['success' => true, 'pong' => time()]));

        case 'send_message':
            if (!$room_id || !file_exists($rooms_dir . $room_id . '.json')) {
                v2v_log('msg_send_fail', $room_id, ['error' => 'not_found']);
                http_response_code(404); die(json_encode(['success' => false, 'error' => 'Room not found']));
            }
            $input = json_decode(file_get_contents('php://input'), true) ?? $_POST;
            $fp = fopen($rooms_dir . $room_id . '.json', 'c+');
            if (!$fp || !flock($fp, LOCK_EX)) {
                http_response_code(500); die(json_encode(['success' => false, 'error' => 'Lock failed']));
            }
            $rd = json_decode(stream_get_contents($fp), true);
            if (!$rd) { flock($fp, LOCK_UN); fclose($fp); http_response_code(500); die(json_encode(['success' => false])); }

            $mid = intval(microtime(true) * 1000);
            $msg = [
                'id'      => $mid,
                'payload' => $input['payload'] ?? '',
                'iv'      => $input['iv'] ?? '',
                'type'    => $input['type'] ?? 'text',
                'time'    => time(),
            ];
            if (!empty($input['file']))     $msg['file']     = $input['file'];
            if (!empty($input['file_iv']))  $msg['file_iv']  = $input['file_iv'];
            if (!empty($input['duration'])) $msg['duration'] = intval($input['duration']);

            $rd['messages'][] = $msg;
            if (count($rd['messages']) > 500)
                $rd['messages'] = array_slice($rd['messages'], -500);
            $rd['last_activity'] = time();
            ftruncate($fp, 0); rewind($fp);
            fwrite($fp, json_encode($rd, JSON_PRETTY_PRINT));
            fflush($fp); flock($fp, LOCK_UN); fclose($fp);

            v2v_log('msg_send', $room_id, ['type' => $msg['type'], 'has_file' => !empty($msg['file'])]);
            die(json_encode(['success' => true, 'message_id' => $mid]));

        case 'get_messages':
            if (!$room_id || !file_exists($rooms_dir . $room_id . '.json')) die(json_encode([]));
            $last_id = intval($_GET['last_id'] ?? 0);
            $rf = $rooms_dir . $room_id . '.json';
            session_write_close();
            for ($i = 0; $i < 15; $i++) {
                clearstatcache(true, $rf);
                $rd = json_decode(file_get_contents($rf), true);
                $new = array_values(array_filter($rd['messages'] ?? [], fn($m) => $m['id'] > $last_id));
                if (!empty($new)) {
                    v2v_log('msg_poll_success', $room_id, ['count' => count($new)]);
                    die(json_encode($new, JSON_UNESCAPED_UNICODE));
                }
                sleep(1);
            }
            v2v_log('msg_poll_empty', $room_id);
            die(json_encode([]));

        case 'get_history':
            if (!$room_id || !file_exists($rooms_dir . $room_id . '.json')) die(json_encode([]));
            $rd = json_decode(file_get_contents($rooms_dir . $room_id . '.json'), true);
            $history = array_slice($rd['messages'] ?? [], -100);
            v2v_log('history_request', $room_id, ['count' => count($history)]);
            die(json_encode($history, JSON_UNESCAPED_UNICODE));

        case 'add_participant':
            if (!$room_id || !file_exists($rooms_dir . $room_id . '.json')) {
                http_response_code(404); die(json_encode(['success' => false, 'error' => 'Room not found']));
            }
            $input = json_decode(file_get_contents('php://input'), true) ?? $_POST;
            $fp = fopen($rooms_dir . $room_id . '.json', 'c+');
            if ($fp && flock($fp, LOCK_EX)) {
                $rd = json_decode(stream_get_contents($fp), true);
                $p = ['p' => $input['payload'] ?? '', 'i' => $input['iv'] ?? '', 't' => time()];
                $rd['participants'][] = $p;
                if (count($rd['participants']) > 50)
                    $rd['participants'] = array_slice($rd['participants'], -50);
                ftruncate($fp, 0); rewind($fp);
                fwrite($fp, json_encode($rd, JSON_PRETTY_PRINT));
                fflush($fp); flock($fp, LOCK_UN); fclose($fp);
                v2v_log('participant_add', $room_id);
            }
            die(json_encode(['success' => true]));

        case 'get_participants':
            if (!$room_id || !file_exists($rooms_dir . $room_id . '.json')) die(json_encode([]));
            $rd = json_decode(file_get_contents($rooms_dir . $room_id . '.json'), true);
            $cutoff = time() - 120;
            $active = array_values(array_filter($rd['participants'] ?? [], fn($p) => ($p['t'] ?? 0) > $cutoff));
            die(json_encode($active));

        case 'upload_file':
            if (!$room_id || !file_exists($rooms_dir . $room_id . '.json')) {
                http_response_code(404); die(json_encode(['success' => false]));
            }
            if (empty($_FILES['file'])) {
                http_response_code(400); die(json_encode(['success' => false, 'error' => 'No file']));
            }
            $f = $_FILES['file'];
            if ($f['size'] > MAX_FILE_SIZE) {
                die(json_encode(['success' => false, 'error' => 'File too large']));
            }
            if (!validateMime($f['tmp_name'])) {
                die(json_encode(['success' => false, 'error' => 'Invalid file type']));
            }
            $fid  = bin2hex(random_bytes(16));
            $dest = $uploads_dir . $fid;
            if (!move_uploaded_file($f['tmp_name'], $dest)) {
                http_response_code(500); die(json_encode(['success' => false, 'error' => 'Upload failed']));
            }
            v2v_log('file_upload', $room_id, ['size' => $f['size']]);
            die(json_encode(['success' => true, 'file_id' => $fid]));

        case 'delete_message':
            if (!$room_id || !file_exists($rooms_dir . $room_id . '.json')) {
                http_response_code(404); die(json_encode(['success' => false]));
            }
            $input  = json_decode(file_get_contents('php://input'), true) ?? $_POST;
            $msg_id = intval($input['message_id'] ?? 0);
            if (!$msg_id) die(json_encode(['success' => false]));

            $fp = fopen($rooms_dir . $room_id . '.json', 'c+');
            if ($fp && flock($fp, LOCK_EX)) {
                $rd = json_decode(stream_get_contents($fp), true);
                foreach ($rd['messages'] as $idx => $m) {
                    if ($m['id'] === $msg_id) {
                        array_splice($rd['messages'], $idx, 1);
                        ftruncate($fp, 0); rewind($fp);
                        fwrite($fp, json_encode($rd, JSON_PRETTY_PRINT));
                        fflush($fp); flock($fp, LOCK_UN); fclose($fp);
                        v2v_log('msg_delete', $room_id, ['msg_id' => $msg_id]);
                        die(json_encode(['success' => true]));
                    }
                }
                flock($fp, LOCK_UN); fclose($fp);
            }
            die(json_encode(['success' => false, 'error' => 'Not found or unauthorized']));

        default:
            v2v_log('api_error', $room_id, ['action' => $action]);
            http_response_code(400);
            die(json_encode(['success' => false, 'error' => 'Unknown action']));
    }
}
