<?php
// Kick's Centrifugo chat, fMP4 playlists, relative segment addresses, YouTube chat-only closing.

/** A fake chat connection whose socket is memory, to see what we send. */
function fake_chat(): array
{
    return ['sock' => fopen('php://memory', 'w+'), 'raw' => '', 'proto' => 'centrifugo', 'room' => 4242];
}
/** The text frames written to a fake socket, unmasked. */
function sent_frames(array $chat): array
{
    rewind($chat['sock']);
    $b = stream_get_contents($chat['sock']);
    $out = [];
    while (strlen($b) >= 6) {
        $len = ord($b[1]) & 0x7f;
        $off = 2;
        if ($len === 126) { $len = unpack('n', substr($b, 2, 2))[1]; $off = 4; }
        $mask = substr($b, $off, 4);
        $p = substr($b, $off + 4, $len);
        $t = '';
        for ($i = 0; $i < strlen($p); $i++) $t .= $p[$i] ^ $mask[$i % 4];
        $out[] = $t;
        $b = (string)substr($b, $off + 4 + $len);
    }
    return $out;
}

$GLOBALS['logFile'] = temp_dir() . '/log.txt';

// Connect reply -> subscribe to the chat room; ping {} -> pong {}.
$c = fake_chat();
$out = [];
kick_centrifugo_frame($c, '{"id":1,"connect":{"client":"abc","version":"6"}}', $out);
same(json_decode(sent_frames($c)[0] ?? 'null', true), ['subscribe' => ['channel' => 'chatrooms.4242.v2'], 'id' => 2], 'subscribes after connect');
$c = fake_chat();
kick_centrifugo_frame($c, "{}\n", $out);
same(sent_frames($c), ['{}'], 'answers a ping');

// Publications: the event name plus its data as a JSON string (the Pusher shape), several per frame.
$msg = ['id' => 'm1', 'content' => 'hello [emote:1:KEKW]', 'created_at' => '2026-11-28T10:00:00+00:00', 'sender' => ['username' => 'Viewer_1']];
$pub1 = json_encode(['push' => ['channel' => 'chatrooms.4242.v2', 'pub' => ['data' => ['event' => 'App\\Events\\ChatMessageEvent', 'data' => json_encode($msg)]]]]);
$pub2 = json_encode(['push' => ['channel' => 'chatrooms.4242.v2', 'pub' => ['data' => ['event' => 'App\\Events\\StreamHostEvent', 'data' => ['host_username' => 'Big', 'number_viewers' => 50]]]]]);
$c = fake_chat();
$out = [];
kick_centrifugo_frame($c, $pub1 . "\n" . $pub2, $out);
same(array_column($out, 'text'), ['Viewer_1: hello KEKW', '** Big is raiding with 50 viewers'], 'two publications in one frame');
// A bare message without an event name.
$out = [];
kick_centrifugo_frame($c, json_encode(['push' => ['pub' => ['data' => $msg]]]), $out);
same($out[0]['text'] ?? null, 'Viewer_1: hello KEKW', 'bare message publication');
// Errors are logged, not crashed on.
$out = [];
kick_centrifugo_frame($c, '{"id":2,"error":{"code":103,"message":"permission denied"}}', $out);
check(strpos((string)file_get_contents($GLOBALS['logFile']), 'permission denied (code 103)') !== false, 'Centrifugo error logged');

// Pusher refusing the key: logged and the connection given up (retried later).
$c = fake_chat();
$c['proto'] = 'pusher';
$out = [];
kick_chat_frame($c, json_encode(['event' => 'pusher:error', 'data' => ['code' => 4001, 'message' => 'App key x not in this cluster']]), $out);
check(!empty($c['dead']), 'Pusher error closes the chat');
check(strpos((string)file_get_contents($GLOBALS['logFile']), 'not in this cluster (code 4001)') !== false, 'Pusher error logged');

// Segment addresses relative to the playlist.
same(hls_abs_url('seg1.ts', 'https://a.b/x/y/index.m3u8?t=1'), 'https://a.b/x/y/seg1.ts', 'relative segment');
same(hls_abs_url('/z/seg1.ts', 'https://a.b/x/y/index.m3u8'), 'https://a.b/z/seg1.ts', 'root-relative segment');
same(hls_abs_url('https://c.d/s.ts', 'https://a.b/x/i.m3u8'), 'https://c.d/s.ts', 'absolute segment kept');
same(hls_abs('seg1.ts', 'https://a.b/x/i.m3u8'), 'https://a.b/x/seg1.ts', 'record.php helper agrees');

// fMP4 playlists: the init segment is noticed.
$GLOBALS['hlsInit'] = null;
[$segs] = parse_media_playlist("#EXTM3U\n#EXT-X-MEDIA-SEQUENCE:5\n#EXT-X-MAP:URI=\"init.mp4\"\n#EXTINF:2.0,live\nseg5.m4s\n");
same($GLOBALS['hlsInit'], 'init.mp4', 'EXT-X-MAP init segment found');
same($segs[0]['url'] ?? null, 'seg5.m4s', 'fMP4 segment listed');
$GLOBALS['hlsInit'] = null;

// 2.1 status page: alerts are matched to the right part.
same(status_part_of('YouTube refuses the video (cozy)'), 'youtube_video', 'status: YouTube video');
same(status_part_of('Kick refuses this server (x)'), 'kick', 'status: Kick');
same(status_part_of('MP4 conversion failed: abc'), 'conversion', 'status: conversion');
same(status_part_of('YouTube upload failed: abc'), 'upload', 'status: upload');
same(status_part_of('Twitch token stopped working'), 'twitch_login', 'status: Twitch login');
same(status_part_of('Summary ready: abc'), null, 'status: good news is no incident');
