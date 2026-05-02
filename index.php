<?php
require_once __DIR__ . '/api.php';

$room_id = preg_replace('/[^0-9]/', '', $_GET['room'] ?? '');
if ($room_id && file_exists($rooms_dir . $room_id . '.json')) {
    v2v_log('web_room_view', $room_id);
    require __DIR__ . '/views/room.php';
    exit();
}
require __DIR__ . '/views/main.php';
exit();
