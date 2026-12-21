<?php
// 2.4: live Twitch clips (triggers), clips with a title of your own, questions over all recordings, moments without the old limit.

$set = live_clip_settings(['on' => true, 'words' => ['clip it', 'KEKW'], 'max' => 99]);
same($set['max'], 20, 'live clips: the maximum has a maximum');
same(live_clip_settings(['on' => false]), null, 'switched off');
same(live_clip_settings(null), null, 'never set: off');
same(live_clip_settings(['on' => true, 'triggers' => ['raid', 'x']])['triggers'], ['raid'], 'unknown triggers are dropped');

$now = 1800000000;
$msg = function (int $t, string $text, int $bits = 0) { static $i = 0; return ['id' => 'm' . (++$i), 'ts' => $t, 'text' => $text] + ($bits ? ['bits' => $bits] : []); };
// Ten quiet minutes (one message every 5 seconds), then a burst.
$lc = [];
for ($t = $now - 600; $t < $now; $t += 5) if (live_feed($lc, [$msg($t, 'a: hello')], $set, $t, $now - 3600)) check(false, 'no trigger in quiet chat');
$burst = [];
for ($i = 0; $i < 14; $i++) $burst[] = $msg($now - $i % 8, "u$i: LOL");
$h = live_feed($lc, $burst, $set, $now, $now - 3600);
same($h['kind'] ?? null, 'burst', 'a chat burst');
same(live_feed($lc, $burst, $set, $now + 5, $now - 3600), null, 'not again within three minutes');
$lc2 = [];
for ($t = $now - 600; $t < $now; $t++) if (live_feed($lc2, [$msg($t, 'a: hi')], $set, $t, $now - 3600)) check(false, 'steady busy chat is no burst');
same(live_feed($lc2, $burst, $set, $now, $now - 3600), null, 'the same 14 messages in a busy chat are no burst');
$lc3 = [];
same(live_feed($lc3, $burst, $set, $now, $now - 60), null, 'the first minutes of a recording: too early to know what is normal');

$lc = [];
same(live_feed($lc, [$msg($now, 'a: CLIP IT!'), $msg($now, 'a: clip it'), $msg($now, 'b: please clip it')], $set, $now, $now), null, 'words: two chatters are not enough, one who repeats counts once');
same(live_feed($lc, [$msg($now + 4, 'c: omg clip it')], $set, $now + 4, $now)['kind'] ?? null, 'words', 'words: three chatters');
$lc = [];
same(live_feed($lc, [$msg($now, 'a: unclip item'), $msg($now, 'b: eclip its'), $msg($now, 'c: clip item')], $set, $now, $now), null, 'words: whole words only');
$lc = [];
same(live_feed($lc, [$msg($now, '** 24 raiders from Someone have joined!')], $set, $now, $now)['kind'] ?? null, 'raid', 'a raid');
$lc = [];
same(live_feed($lc, [$msg($now, '** X is gifting 5 Tier 1 Subs to the community!')], $set, $now, $now), null, 'five gift subs: not yet');
same(live_feed($lc, [$msg($now, '** X is gifting 20 Tier 1 Subs to the community!')], $set, $now, $now)['kind'] ?? null, 'gifts', 'twenty gift subs');
$lc = [];
same(live_feed($lc, [$msg($now, 'a: cheer1000 wow', 1000)], $set, $now, $now)['kind'] ?? null, 'cheer', 'a big cheer');
$lc = [];
same(live_feed($lc, [$msg($now - 300, '** 24 raiders from Someone have joined!')], $set, $now, $now), null, 'a message from five minutes ago is no live moment');
same(format_chat_line('@bits=1500;display-name=Ann;id=1;tmi-sent-ts=1800000000000 :ann!ann@x PRIVMSG #c :cheer1500')['bits'] ?? 0, 1500, 'bits are read from the message');
$lc = [];
foreach ([100, 104, 98, 101] as $i => $v) same(live_viewers($lc, $v, $set, $now + 60 * $i), null, 'steady viewers');
same(live_viewers($lc, 190, $set, $now + 300)['kind'] ?? null, 'viewers', 'a jump in viewers');

// ---- clips with your own title, and from a live clip
$d = temp_dir();
put("$d/video.mp4"); put("$d/ai_extras.json", json_encode(['clips' => [[10, 40, 'Old title'], [50, 80, 'Two']]]));
put("$d/live_clips.json", json_encode([['id' => 'aaaa1111', 't' => 100, 'len' => 45, 'state' => 'made', 'title' => 'Live one'], ['id' => 'bbbb2222', 't' => 5, 'state' => 'failed', 'title' => '']]));
same(clip_request($d, 0, 'short', '', 'center', 'My <b>title</b>'), null, 'a Short with a title of my own');
same(clip_request($d, -1, 'short', '', 'center', '', 'aaaa1111'), null, 'a Short from a live clip');
check(clip_request($d, -1, 'short', '', 'center', '', 'aaaa1111') !== null, '... only once');
check(clip_request($d, -1, 'short', '', 'center', '', 'cccc3333') !== null, 'an unknown live clip');
$c = ai_read("$d/clips.json");
same([$c[0]['title'], $c[1]['title'], $c[1]['start'], $c[1]['end'], $c[1]['live']], ['My title', 'Live one', 100, 145, 'aaaa1111'], 'both are queued as asked');
ai_update("$d/clips.json", function (array &$l) { $l[0]['state'] = 'done'; $l[0]['thumb'] = 5; });
same(clip_change($d, $c[0]['id'], 'Better', 'main'), null, 'another title and an upload afterwards');
$c = ai_read("$d/clips.json")[0];
same([$c['title'], $c['upload'], $c['send'], isset($c['thumb'])], ['Better', 'main', true, false], 'uploaded by the next run, with a new thumbnail');
check(clip_change($d, 'ffffffff', 'x', null) !== null, 'an unknown clip');
live_clips_judge($d, [['aaaa1111', 'weak', 'only <i>greetings</i>'], ['bbbb2222', 'delete', ''], 'x']);
$l = live_clips_load($d);
same([$l[0]['verdict'], $l[0]['verdict_why'], isset($l[1]['verdict'])], ['weak', 'only greetings', false], 'verdicts from the summary, only known words');
check(strpos(live_clips_text($d), 'aaaa1111 at 0:01:40 (45 s)') !== false && strpos(live_clips_text($d), 'bbbb2222') === false, 'the summary hears of clips that were made');
same(auto_shorts_settings(['count' => 9, 'upload' => 'a', 'layout' => 'x']), ['count' => 5, 'upload' => 'a', 'layout' => 'facecam'], 'automatic Shorts: at most 5');
same(auto_shorts_settings(['count' => 0]), null, 'automatic Shorts: off');
check(strpos((string)twitch_clips_begin(temp_dir(), 'https://evil/x'), 'not a Client ID') !== false, 'a Client ID is letters and digits');

// ---- the end of a growing part: fMP4 gets its header back
$box = function (string $type, string $data) { return pack('N', 8 + strlen($data)) . $type . $data; };
$init = $box('ftyp', 'iso5' . str_repeat("\0", 8)) . $box('moov', str_repeat('m', 500));
$frag = $box('moof', str_repeat('f', 100)) . $box('mdat', str_repeat('d', 5000));
put("$d/p.ts", $init . str_repeat($frag, 10));
$tail = live_tail("$d/p.ts", 12000);
check(strpos($tail, $init) === 0 && substr($tail, strlen($init), strlen($frag)) === $frag && strlen($tail) < 13000, 'fMP4: header plus whole pieces from the end');
put("$d/q.ts", str_repeat('G', 5000));
same(strlen(live_tail("$d/q.ts", 2000)), 2000, 'MPEG-TS: simply the end');

// ---- questions over all recordings
$b = temp_dir();
mkdir("$b/recordings");
check(asks_change($b, 'add', ['q' => 'x']) !== null, 'a question needs three characters');
same(asks_change($b, 'add', ['q' => "Has it\nhappened?", 'channel' => 'panda']), null, 'a question');
check(asks_change($b, 'add', ['q' => 'And this?']) !== null, 'one at a time');
$q = asks_load($b)[0];
same([$q['q'], $q['channel'], $q['state']], ['Has it happened?', 'panda', 'queued'], 'kept as asked');
check(asks_change($b, 'delete', ['id' => $q['id']]) !== null, 'not while it is being answered');
ai_update("$b/recordings/.asks.json", function (array &$x) { $x['items'][0]['state'] = 'done'; $x['items'][0]['saved'] = ['on' => false, 'since' => 5, 'seen' => ['a/b'], 'hits' => []]; });
same(asks_change($b, 'save', ['id' => $q['id'], 'on' => true]), null, 'look in every new stream');
$sv = asks_load($b)[0]['saved'];
check($sv['on'] === true && $sv['since'] > 5 && $sv['seen'] === ['a/b'], 'streams from now on, without the ones already seen');
same(asks_change($b, 'delete', ['id' => $q['id']]), null, 'deleted');
same(asks_load($b), [], '... and gone');
same(asks_found("Yes, [#1 1:02:03].\n<found>yes</found>"), ['Yes, [#1 1:02:03].', true], 'the answer and whether it was found');
same(asks_found('No.'), ['No.', false], 'no line: not found');

// ---- moments: every hit, or one per minute, without the old limit of 50
$m = temp_dir() . '/panda/r1';
$lines = '';
for ($i = 0; $i < 300; $i++) $lines .= '[' . date('Y-m-d H:i:s', $now + $i * 20) . "] u: gg $i\n";
put("$m/chat.txt", $lines);
put("$m/meta.json", json_encode(['video_start' => date('Y-m-d H:i:s', $now) . '.000', 'timezone' => date_default_timezone_get()]));
$rule = ['id' => 'r', 'enabled' => true, 'channel' => '', 'type' => 'text', 'value' => 'gg', 'label' => 'GG', 'title' => false];
same(count(moments_scan($m, [$rule], 'panda')['moments']), 100, 'one per minute: 100 minutes, 100 moments (it stopped at 50)');
$all = moments_scan($m, [$rule + ['every' => true]], 'panda')['moments'];
same(count($all), 300, 'every hit');
$desc = moments_description(array_merge($all, [[99999.0, 'RAID', 'x']]));
check(substr_count($desc, ' GG') === 20 && strpos($desc, 'RAID') !== false && strpos($desc, '… and 280 more') !== false, 'the YouTube description stays short and keeps the other rule');
