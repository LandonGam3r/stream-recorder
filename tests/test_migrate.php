<?php
// Data format version and migrations (server/migrate.php): the upgrade path from one version's stored data to the next.
if (!function_exists('migrate_data')) { check(false, 'migrate.php is loaded'); return; }

// Work on copies: the real streamer list and data version (if any) are put back at the end.
$keep = [];
foreach ([CHANNELS_FILE, RECORDINGS_DIR . '/.data-version', RECORDINGS_DIR . '/.ytdlp_hls.json'] as $f) $keep[$f] = is_file($f) ? file_get_contents($f) : null;
$GLOBALS['logFile'] = temp_dir() . '/migrate.log';
@mkdir(RECORDINGS_DIR, 0755, true);

// A fresh install: nothing to back up, straight to the newest format.
@unlink(CHANNELS_FILE); @unlink(RECORDINGS_DIR . '/.data-version');
foreach (glob(RECORDINGS_DIR . '/.backup-*', GLOB_ONLYDIR) ?: [] as $b) migrate_rmdir($b);
$hadState = (bool)glob(RECORDINGS_DIR . '/*/state.json');
if (!$hadState) {
    same(migrate_data(), 'migrated', 'fresh install: brought to the newest format');
    same(data_version(), DATA_VERSION, 'fresh install: data version written');
    same(glob(RECORDINGS_DIR . '/.backup-*', GLOB_ONLYDIR) ?: [], [], 'fresh install: no backup needed');
}

// Data from 2.1 (no version yet): a streamer list with old-style values, an outdated YouTube cache.
file_put_contents(CHANNELS_FILE, json_encode(['somestreamer' => ['enabled' => '1', 'youtube' => 'main'], 'kick-other' => ['enabled' => '0'], 'youtube-x' => true]));
file_put_contents(RECORDINGS_DIR . '/.ytdlp_hls.json', json_encode(['old' => ['url' => 'u', 'v' => 2], 'new' => ['url' => 'u', 'v' => 4]]));
@unlink(RECORDINGS_DIR . '/.data-version');
same(data_version(), 0, 'data from before 2.2 has format 0');
same(migrate_data(), 'migrated', 'old data is migrated');
same(data_version(), DATA_VERSION, 'and has the newest format afterwards');
$list = json_decode(file_get_contents(CHANNELS_FILE), true);
same([$list['somestreamer']['enabled'], $list['kick-other']['enabled'], $list['youtube-x']['enabled'], $list['somestreamer']['youtube']], [true, false, true, 'main'], 'step 1: switches are true/false, other settings kept');
same(array_keys(json_decode(file_get_contents(RECORDINGS_DIR . '/.ytdlp_hls.json'), true)), ['new'], 'step 1: outdated YouTube addresses dropped');
$b = RECORDINGS_DIR . '/.backup-0-' . DATA_VERSION;
check(is_dir($b) && is_file($b . '/' . basename(CHANNELS_FILE)) && is_file("$b/README.txt"), 'a backup of the old data was made first');
same(json_decode(file_get_contents($b . '/' . basename(CHANNELS_FILE)), true)['somestreamer']['enabled'], '1', 'the backup holds the data as it was');

// Step 2: live check-ins on/off -> "only while the dashboard is open" / off.
$sf = dirname(RECORDINGS_DIR) . '/summary_settings.json';
$sfKeep = is_file($sf) ? file_get_contents($sf) : null;
file_put_contents($sf, json_encode(['checkins' => true, 'model' => 'x']));
file_put_contents(RECORDINGS_DIR . '/.data-version', '1');
same(migrate_data(), 'migrated', 'format 1 data is migrated to the newest');
same(json_decode(file_get_contents($sf), true), ['checkins' => 'watching', 'model' => 'x'], 'step 2: check-ins on becomes "only while the dashboard is open"');
file_put_contents($sf, json_encode(['checkins' => false]));
migration_steps()[2][1]();
same(json_decode(file_get_contents($sf), true)['checkins'], 'off', 'step 2: check-ins off stays off');
migration_steps()[2][1]();
same(json_decode(file_get_contents($sf), true)['checkins'], 'off', 'step 2: running it again changes nothing');
if ($sfKeep === null) @unlink($sf); else file_put_contents($sf, $sfKeep);

// Every step can run twice (a run stopped halfway).
$before = file_get_contents(CHANNELS_FILE);
foreach (migration_steps() as [$what, $fn]) $fn();
same(file_get_contents(CHANNELS_FILE), $before, 'running the steps again changes nothing');
same(migrate_data(), 'current', 'nothing to do when the data is current');

// After a rollback: data from a newer version is left alone.
file_put_contents(RECORDINGS_DIR . '/.data-version', (string)(DATA_VERSION + 1));
same(migrate_data(), 'newer', 'data from a newer version is left alone');
same(data_version(), DATA_VERSION + 1, 'and its version is not lowered');

// Clean up: put the real files back.
foreach (glob(RECORDINGS_DIR . '/.backup-*', GLOB_ONLYDIR) ?: [] as $b) migrate_rmdir($b);
foreach ($keep as $f => $c) { if ($c === null) @unlink($f); else file_put_contents($f, $c); }
@unlink(RECORDINGS_DIR . '/.migrate.lock');
