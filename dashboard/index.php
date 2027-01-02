<?php
/**
 * Stream Recorder™ dashboard - the control center of the recorder (see README).
 *
 * Put this file and player.html in a folder of your website (or run start-local.sh). Open the folder
 * in a browser and log in with the key from <recorder folder>/secret/dashboard_key.txt.
 * Settings: config.php next to this file (copy config.example.php) - all optional.
 */

// PHP warnings go to the server's error log, never onto a page (they could show server paths).
@ini_set('display_errors', '0');

// ============================ SETTINGS ============================
if (is_file(__DIR__ . '/config.php')) require __DIR__ . '/config.php';
foreach ([
    'RECORDER_DIR' => '',     // '' = find it automatically (see config.example.php)
    'COOKIE_DAYS'  => 180,
    'IO_LIMIT_MB'  => 0,      // your host's disk IO limit in MB/s, drawn in the IO graph (0 = no line)
    'DOWNLOAD_LIMIT_MB' => 'auto', // player downloads: MB/s cap. 'auto' = 80% of IO_LIMIT_MB (none without it), 0 = none
    'MAX_FAILS'    => 10,
    'FORCE_HTTPS'  => 'auto', // 'auto' = on, except for localhost / IP addresses / local names
    'TIMEZONE'     => '',     // '' = the recorder's time zone
    'ICON_FILE'    => '',     // your own page icon (png/jpg/gif/ico), '' = built-in
    'UPDATE_CHECK' => true,   // once a day, ask GitHub whether a newer version is out (nothing about you is sent)
    'UPDATE_REPO'  => 'LandonGam3r/stream-recorder', // where releases come from (change it if you run a fork)
] as $k => $v) {
    if (!defined($k)) define($k, $v);
}
const DASHBOARD_VERSION = '2.4.1';

/** Before the first cron run: the cron line to add and what the web server already has. No secrets in it. */
function first_setup_page(): void
{
    $rec = REC_DIR . '/record.php';
    $log = REC_DIR . '/cron_output.txt';
    header('Content-Type: text/html; charset=utf-8');
    $e = function ($s) { return htmlspecialchars((string)$s, ENT_QUOTES); };
    $ok = function (bool $b) { return $b ? '<b class="ok">✓</b>' : '<b class="bad">✗</b>'; };
    echo '<!DOCTYPE html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Stream Recorder™ - setup</title>'
        . '<style>body{margin:0;background:#0f1115;color:#e6e8ec;font:14px/1.5 system-ui,-apple-system,"Segoe UI",Roboto,sans-serif}main{max-width:760px;margin:40px auto;padding:0 20px}'
        . 'h1{font-size:20px}h2{font-size:15px;margin-top:26px}code,pre{background:#171a21;border:1px solid #262a33;border-radius:8px}pre{padding:12px;white-space:pre-wrap;word-break:break-all}code{padding:1px 5px}'
        . 'li{margin:6px 0}.ok{color:#3ccf91}.bad{color:#ff6b6b}.muted{color:#8b93a1}button{background:#8f7cff;color:#111;border:0;border-radius:8px;padding:6px 12px;font:inherit;font-weight:600;cursor:pointer}</style></head><body><main>'
        . '<h1>Stream Recorder™ - almost there</h1>'
        . '<p>The dashboard is installed and found the recorder. The recorder hasn\'t run yet: its first run creates your dashboard key. Add this cron job (cPanel: <b>Cron Jobs</b>, "Once Per Minute"):</p>'
        . '<pre id="line">* * * * * REC_KEY=<span id="k">…</span> /usr/local/bin/php -q ' . $e($rec) . ' &gt;&gt; ' . $e($log) . ' 2&gt;&amp;1</pre>'
        . '<p><button id="copy" type="button">Copy</button> <span class="muted" id="cm"></span></p>'
        . '<ul><li><b>REC_KEY</b> above is a new random passphrase made in your browser (the server never saw it). It encrypts your Twitch, YouTube and Claude keys. <b>Save it somewhere safe</b> and keep the same one: with another one, stored keys can\'t be read.</li>'
        . '<li><b>/usr/local/bin/php</b>: the PHP 8.3 (or newer) command on your host. cPanel hosts usually have this; others: <code>/usr/bin/php</code> or <code>/opt/cpanel/ea-php83/root/usr/bin/php</code>. The dashboard\'s setup check later shows which one the cron job really used.</li>'
        . '<li>Within a minute after saving the cron job, reload this page: it asks for the dashboard key, which is in <code>' . $e(REC_DIR . '/secret/dashboard_key.txt') . '</code> (open it with the cPanel File Manager).</li></ul>'
        . '<h2>What this web server has</h2><ul>'
        . '<li>' . $ok(PHP_VERSION_ID >= 80300) . ' PHP ' . $e(PHP_VERSION) . ' (8.3 or newer needed)</li>'
        . '<li>' . $ok(extension_loaded('curl')) . ' curl &nbsp; ' . $ok(extension_loaded('openssl')) . ' openssl &nbsp; ' . $ok(extension_loaded('mbstring')) . ' mbstring</li>'
        . '<li>' . $ok(!recorder_in_webroot()) . ' Recorder folder <code>' . $e(REC_DIR) . '</code>' . (recorder_in_webroot() ? ' is inside the website folder - move it next to public_html, not inside.' : ' is outside the website folder.') . '</li>'
        . '<li>' . $ok(is_writable(REC_DIR)) . ' The recorder folder is writable</li>'
        . '</ul><p class="muted">Full guide: docs/install-webserver.md. This page disappears once the key exists.</p>'
        . '<script nonce="' . $GLOBALS['nonce'] . '">(function(){var a=new Uint8Array(24),c="ABCDEFGHIJKLMNOPQRSTUVWXYZabcdefghijkmnopqrstuvwxyz23456789",k="";crypto.getRandomValues(a);for(var i=0;i<a.length;i++)k+=c[a[i]%c.length];'
        . 'document.getElementById("k").textContent=k;document.getElementById("copy").onclick=function(){navigator.clipboard.writeText(document.getElementById("line").textContent).then(function(){document.getElementById("cm").textContent="Copied. Save the REC_KEY part somewhere safe too."})}})();</script>'
        . '</main></body></html>';
}

/** The recorder folder: config, $RECORDER_DIR (start-local.sh), or next to / above this folder. */
function recorder_dir(): string
{
    $c = [RECORDER_DIR, (string)getenv('RECORDER_DIR'), __DIR__ . '/../server', dirname(__DIR__, 2) . '/twitch-recorder',
        dirname(__DIR__, 2) . '/stream-recorder', dirname(__DIR__, 2) . '/stream-recorder/server'];
    foreach ($c as $d) {
        if ($d !== '' && is_file(rtrim($d, '/') . '/record.php')) return rtrim(realpath($d) ?: $d, '/');
    }
    return '';
}
define('REC_DIR', recorder_dir());
// Streamer keys for Twitch / Kick / YouTube and the text archive (both next to record.php).
if (REC_DIR !== '' && is_file(REC_DIR . '/platforms.php')) require_once REC_DIR . '/platforms.php';
if (REC_DIR !== '' && is_file(REC_DIR . '/archive.php')) require_once REC_DIR . '/archive.php';
if (REC_DIR !== '' && is_file(REC_DIR . '/streamdata.php')) require_once REC_DIR . '/streamdata.php'; // viewers, emotes, bookmarks, search
foreach (REC_DIR !== '' ? ['load.php', 'summary.php', 'ai.php', 'clips.php', 'asks.php'] : [] as $f) { // 2.4: recording settings, clips, questions (in this order)
    if (!is_file(REC_DIR . "/$f") || ($f === 'ai.php' && !function_exists('summary_settings')) || (in_array($f, ['clips.php', 'asks.php'], true) && !function_exists('ai_update'))) continue;
    require_once REC_DIR . "/$f";
}
if (REC_DIR !== '' && is_file(REC_DIR . '/home.php')) require_once REC_DIR . '/home.php';             // status page parts
if (!defined('STREAMER_KEY_RE')) define('STREAMER_KEY_RE', '/^[a-z0-9_]{1,40}$/');
// ==================================================================

header('X-Robots-Tag: noindex, nofollow');
header('Cache-Control: no-store');
header('X-Frame-Options: DENY');
header('X-Content-Type-Options: nosniff');
header('Referrer-Policy: no-referrer');
// Only the app's own scripts run: each page load gets a random nonce that its <script> tags carry.
$nonce = rtrim(strtr(base64_encode(random_bytes(18)), '+/', '-_'), '=');
header("Content-Security-Policy: default-src 'none'; script-src 'nonce-$nonce'; style-src 'unsafe-inline'; connect-src 'self'; media-src 'self' blob:; img-src data: 'self'; base-uri 'none'; form-action 'self'; frame-ancestors 'none'");
header('Permissions-Policy: camera=(), microphone=(), geolocation=(), payment=(), usb=(), serial=(), midi=(), display-capture=(), screen-wake-lock=(self)');
header('Cross-Origin-Opener-Policy: same-origin');
header('Cross-Origin-Resource-Policy: same-origin');
/** The player and text pages may also show chat emotes from Twitch, BetterTTV, FrankerFaceZ and 7TV. */
function player_csp(string $nonce): string
{
    $hosts = defined('EMOTE_HOSTS') ? ' https://' . implode(' https://', EMOTE_HOSTS) : '';
    return "Content-Security-Policy: default-src 'none'; script-src 'nonce-$nonce'; style-src 'unsafe-inline'; connect-src 'self' blob:; media-src 'self' blob:; img-src data: blob:$hosts; base-uri 'none'; form-action 'self'; frame-ancestors 'none'";
}

/** Adds this page load's nonce to every <script> tag of a page we serve. */
function with_nonce(string $html): string
{
    return preg_replace('/<script(?=[\s>])/', '<script nonce="' . $GLOBALS['nonce'] . '"', $html);
}

$tz = TIMEZONE !== '' ? TIMEZONE : (string)(json_decode((string)@file_get_contents(REC_DIR . '/recordings/.settings.json'), true)['timezone'] ?? '');
if ($tz !== '' && in_array($tz, timezone_identifiers_list(), true)) date_default_timezone_set($tz);
if (REC_DIR === '') {
    http_response_code(503);
    header('Content-Type: text/plain; charset=utf-8');
    exit("Recorder folder not found. Set RECORDER_DIR in config.php next to this dashboard (see config.example.php).\n");
}

// Page icon (64x64 PNG), embedded: the page's security policy only allows images that are part of the page.
const BUILTIN_ICON = 'data:image/png;base64,iVBORw0KGgoAAAANSUhEUgAAAEAAAABACAIAAAAlC+aJAAAbLklEQVR42k16aW8lWXLdORH3ZuZbuBVZVV1d0zM9o1kgy7IhC/4lNuDfaMO/wYD9yZBtaAFkLTOS0N3TtTZZLPJtmXkjjj8kW9YXPuIBj3x5b5yIswT7MtAAAEIAEAARELJlFvfW9Ee/+tV/+o//YZzH3/32706nA2qXQsY8bM76bhj6rsWMOZXNa1mt1wYjEwLoy58cxzEQbp4t5xwd3q3Xfd8fjsdpanR2XgW0eX74fP/y6vrV8y8+7R//83/5r58fd10xmSCBBiTAp68LQihmRlMKBN0EASLJSJZCAE7+wS++Hrruhw8fD+MoluKOlt6tV7V2xbuusxYZ4WXYbDdmhUYCUkpKmBXrasmQGSHMbTiMO2eU4uvVWjhFBI3KNvRdW633h8Nhv7vanr1+/eLhb/cwIh1MIEFAAn88ZJhlZkQ+/a8gMmEJShQkCUOtL5+/OJ5OPzz+kMrinYECVuuu64dus6qlFCul1M1m47UrfWddQako1fq+H/paOusG66rVzkrtau26AYLRat91lSTMYOYN0Q1di3Y6nRL4+md/4O6CYAAMBGFGh8jlBigjQZlxuRfAHEmBRiihjO3F9tnNs/3j7vP9veg2lBS6WoZuKLVb90NEa/O8Wg9dX2stxazQSmEt3nkxczN27n3flVJKMZSy6VcRyEyjd2Xoa1HCrbQ5vHQy3h93MU8vXj5frXsFqYRCggFUGpcyEiQDCFNSAAkxEgE0EWbuEfHs/Op8sz2cDjGrmJHGav2wcrPVuodZa9F3Qz+su36gOcxId7PihcVZyE5mxWhmSzlV67pa6jzNFN1Zu44gPJaj3ZydPx72948Pm3613W5CAQIwA6VssEgKZgJoBgIkgiAlBQEH3JDL7fD5s2fuZXc4oc1wllRn3vdd33el+DxNkPqu89qLNHc3s0orLNWtoCvWefUOLPBSHNXMSK9eM8Mszc3M4MqwUkpm0ixba9Pc9/3ZeqsEKPgsSiBFghKSBFQEUqIBTJgZBcigBEUZytu37373D39/9+ljuDlKQA6rXrp+IEqb9zRa7d3oZjLRSFRI4lKHVkhA7gqBANI6moqPx5OZSyADcGWwSI0EvOtBGm2z7qGl4dgC5AW7QICCaARAgEASEkJILh+xMKfef/r0u9/90w8/3FnfsTqIWvtSS9eV1uYW6rreaYSJaWZASSApIAkzMkmAZDU6i3txgu5EKubZ4UoCMsDhmQLgXZmmicbryyunCYa0RPsRqQKBKBAMSxtKEQpFmtJSFChQSXadNQsU9uZWXJJX7/oKlWyTE0PfleqwlAqSZknBAYM5LYkCkpaQKGNxt0RkiKbILCZ3GK0p3UiDgOr1sN+/f/vm9+8+wAgFQKEEBC2PQJCQlTRAXN43mJSZEnNpc0wVr1AW66wfDEh656WwANFa64q7FXcTUpIoyQ0QKShlFQiAaKIhFRABt9IMkNyS9BTdqZHR0ovnrDS7Ox7uHx/evntr4I/jVQbm0zMIbGCYSRSdEJcpwQWHXkzwy+3FV69e1X7d93XoumLuDismR4s2x0wrboxUphulFGfJANBFV0bKKLJSS7UqMiNTEGEZcqfRWjT3pcN1YNba9/0atdQ6aPlq0kITID4VvSzkJQEj0kAiWpKiFQnZ8PLm2Zevn6+sU2v1/KwrFmKpXVcrxXmckNnVChgkeQrupCCXRIclYBRSNITRAAowRhpEpyEEQcVYrE55gtMR5rRUPwzZMmOCJDNIggmC2ROPgFxmygSIEBq0AK9JDZt++OUvfnp9dj2OU+e+2m5rP0BZzAWBnOcJSSeXwzGCCBq9VJo502hMkLJl+lMFRtLYE3BzsBgYkSKlpBAtk2myzIBj6MvPf/H1+cVW0YCFsfFf/AR+RJronJHuAElALV+/+uKLmy/p3JxvN2fn674nEEDtqrFktHkeSaUZKIJIusHgIhJw80KDwYwmONmZp5FLsxBJ0tCyGQ0IoxFQMJstXAfRMqfXX375J//mX798dhXZIIOQqQWoBEAZM5VUCkCmkhlS7eqrn7yq29LXerberreb6t7A6t7VGspxnFoLStM8Ph6PbZ4gNdRUxpzKMIGGai5lcbmYSWXKIEexkgJgkYpsrUVkJNIszUAzAl3tRB4eHm5uvvjFL35ezAEBTiVhhDIRmQVmWOYWBNKByLy+vnrx8uVgXXZdI7wWK0WhUtyMmS1Tu+Pj3d1u4nehXK+Gi/PLzdm2eF9rKV2x7WU1pVRZ5phiao+nXUTWrgasjYfjfn9//9gNZVitBZIgkIIizSmYm23qKjqsvHv1xeuXz3///fv3xZGglEZkyJxl4Z9aRhdBGiJevfri2fqM0lxrdSONdOcMqzRHyJT3Hz6Nh4MNw+Fw/P7dR+q7YTWcbYeLs4uzzebqxenZ5c2md+98PuD+8dO33317Op1OU6O0Px1ba/M4Xz+/vnn5pVqTbOk2S48pjib3zk1Dt/ES5z95/erNhw8CzAzKFMyQYsml6RkEUEhp6PuvXtz0pQgqXdckMxoxS0Pnqajux6ldXJ1ffPW6X5/t9qfHh7vdw8PxeJpO00PusmUd+sv1JvqNBxM4Had5iuOxHY57SCxlu9n6tmw3G0RLODQ5vUWk1FuZweoAO4U67wD89Cdf/dXf/27cPSYdSVIJCiikU6BsKaGIOFtvn928YEfLYm5d8dloRroB5m6UGbE9Oz/bbFbb1fnZZn+2uV/fiebw0tfS17NVZ16kFJrUzs4vfuq+n+d2GqXouqFfr5CapmOCslDKzExYWloiCB9qnVtb1fXscX357OXNs3982NWy9G2IMqkITCVIEwi2xNn52WroXcVotRQ52iImSHlxc0otIk6nA/Tt99/d3t4f9vP9w6eLs/Of/uLr6+31tu9rrUIWeqSljMW6oU4tDtPh9vbeunK1Xa/Pz6Pl3JobWoMgIQmPmAF3dzfz2pVVRRoNN8+u//Ef/ilhDuUy22jFEAk6ISMNTAxDbyb3IobTWymWzQxO6xw0j4iYc5zmb7757m//4bvLi/NkjuPI7nj/ww/b9XruV5ha6QrcHJjmHI+H09w+3d998823b95/yHFK483l1c2r61//8g+tcyElApAgyWnFWEtJWD8UH5lqL54/r12vFjOXYZZEmhJlIVAJJpToilm/qqU4S2Qg5mImmEzmBYSlUnFq8d3bd6++vPm3f/onF5eXpfjZ9mz77NnhuCvVExrnxiY4p2mMyJjmz5/uLq+vL59d1NVQq3+8vf3t336zOz56cSqX+ZoZC9VJSRnuLFZq7Vqxs7PtMPRAVgswjEiayamFLIEZQKolnADhbiLhxYoZWayjFQdDkbR+WH3x5evL1dlqqF3t5FbMHRrHKRKEtXnaHU/ToYVQuvq4ewD9+dV1tIwxr24uf/1HfxA5nnYHI0UDUmrAU0UDTMloSYiyyFJK595EwSiEaJAtDBQJIuEg0TKQIpjK4+kkyuBKuGNBsQSorbbbL794OWp+8+2bdb+5PLtZrVYiv/rya4dajm1qu9PDw+GAnDPDa9/35cMPty1mW3G9Pj8ec3W2gpkkpzKTkS0SizSkBKYBLZUpZJHNKUMITNAgSUUZRmNZKBdkOO0Oy6Rm2uF0GNrKu26aw2miWkwgIrF/vL2+fH5+fnH/+fF4Ovzi66/On11szy82q6GNU0wCphiN7YBUGF+/fn19dfP9m29fXX+xPxym/bG19uXZTR36CKVcChgdFhkElBQbw1OUKGUoMiW6EoZMGpKFogj9qBMIPh4O8+mA1aYUv3l20368zYh0zSZAmfN0f/vp1cufnG83L168mAOlerViVDInhSRPY1mEmVUHmev16uc/+/mLm5f7/W46TakWYPEuImAwtwxkZlnKqUWadatOzGyx9NqWzQhSgBsEQzEyRaZACHKzx/3j7f3j9c3L8TTuHh/WV5daJr1MLdPU5lZK/dWvf7PZrqxasbIqTgAMwMZpsTqIDJq715wnyAR0FWS9qGfbi60yx3E67B5btoQAGSHCbOH6hCkzJBGIzGSe9mObZwJaWq4IytoTnceTKHOfx+mb776BFm0vczNIDFCZgbTMKJYX283g3puvVt4X77xU7wzVzQgjglbcCowCzb3AAa8dae7mMCt9N6xW1cyBNkcs2CeJpadymmerZAKZpPb7x2iNJJTLEQEsZpCRi6JPgDQv33z35v7xft2vaTRCZEYmYLCmOecJLaCohaX3aj28WGJGznEgCRLmLFadjZCC7L34oqdW1WBSWCSOYIzH1mYSmSpmYFnKOYT1ZtPXFcQWTaG7T4/ZQn0lKMiAEG2h8gbQzWig4HZ7f//m7TuplVrMeiSiIbJJrc2tRYtoyQSs9tU7N0gLWbbae6F5ZpIgrcBARc5OmMvcSu37bt31g7m704yamuYgVQuLm7uBSLVxmlprCY0tWsuP97cpASnkQtugMILkYlM82Y9maG3+/duP09hYO69MhTQj1VqmWo5NeCpBNJqDBghmLEYUzzZFCmBjmoH0bBKtWleswCkuYpMEwTLFHNkyKTgdAI2G1DyPbWqtNRced5/vPn50K8hYzM9FINuTmbAg4GmeUfB37958Pu7MzYs5HCmAJKMtrmYqoy3iPMwcdBQQsIgYW+u8rlbroe/7dV+8ZsxzC5Bm5pAS795//PO/+ovxNEa2JxRHS6F47+aLbA9hijgdpkR88+3bx/2hFAq2PPjCO+ypipxPyE5AqM4Pt3f/9N23iw0mSSAsUw3gLLUIKFOZOSEEs4XJgGqtFbPS1c16fXW+MfhyWJEtcpIB0mma/+f//rO//D9/fhpP09TaPM5zZCZEW8wMKKnMmOdjWrv79OnP//qvn0z1pednAEzBwAR//NUEAwxwttb+5m9+u9s9Cgw0kkYKUrLN8zxHppaimtsUByEla8XYleKltGk8neZp5OF0GscTaYusKA1Ju7//+On9xyl0v/t8OD6GCCYNgBUrZCEJIELzNE+n6a/++v/uHvc0ZgLSUumERBUsZ0I+vSwJiLk7dofdYZ4LTUvHBSUYA6nTeIpUZKrFXOYsCRENgpmVvqvzYbd7vB/n02l/OE3TxfnZ0BlZZrScy253PE1TKP/iL/7y6vzixRdfDCxeihcXqzHdMAtQHsfx7duPv/3dP5ZqmQllkAYYmSkDjUjoR7eOkElcJoMIFFDU3BphVmjmtGLQPLd5no3ZMjRntiSVkYmQstK7vm76vrT5fLO5PL9YrTZ97UUJ5ffff3d3/8PZ+flht3v//Q939w9iRiLnKMziMl/yFbZs4+n4d7/7m8N4WvSKLaqKTxIYyCKjLd7OUsRGxQIHyErtu0JThgDKzRQm9+ppOU1KsqeYADVamiIyW0ZMQ+lXZwMA0u0kL6aMRp72hz/7X3/m9H/1q1+P434aAwFmIBMQvRptyZBIZeL93e3H23t3Q4DAgpJAAii0AAsSMCW4GH98sttJZS3uXqYYcw530hfbAKwlC8bknFECqYXBgILGGGPOnPvae+kcpkRfYkbM8gg9Pjwc90eD/+RnP7t+8fy//ff/cZpOmmUbp5nbk+eWqQQi87s3705TiJyfQhhAclBUJCkWEFqonBFQJg3/PzNQZAZm5lB6NyRJ0kuHiOl0BDIzxNKI0hqMQpNSifmw24fMCTrdKZPU2uzFh76Milp8dX31/OZi97BLpEE0X5XagCTcidGa2jyOYiJhxoBMCStQRoJsqSykJdqSH0JPzOWJLgmyzFCx4iRhteujBZFyP04nRCNNS5ckFA3wNh6m+0/IpN3VYaUEu1W/2XZ93+LUdat+fYbjqZgp4ze/+vV3334/jSPoNKYXpYpshC0hp5dKKSGIlQhRkTLwKRFm4YJgCqBEs2VEk6Sg1hQ5L0SbrMZMqDhLseNpHMOrgo10DyZhOU6P7z8cTgexWjZglLGUx7raX15fgdbV8oe/+uXd58/mnmjr9aavZT4cmVGtkBQiCSBpUEtA7h3aGILTSCSatMBYIkpmmjMTjpQYqeW+nnAuWClGgvACQLX4CexK/2n/eZyOZxqSsEyrJee8+3z7ze+/3x/jN3/8m+vN5Wkep9N4++kDDsfxcDq7uhpuytc///r80yczdF3/8PkBSLgJXK7ZaObJBcqlenFACRGZAOBGf6oOiLDy1D9TaU8q7SnLlOzJQJKX4gUQaWWx79xtdzzsdvubq2dcuHxECu/efPjm7e2cp4e/PF1fXAybfv+wv317e31x+fIVy4N1r557QWfw4sUdIKItiVTXVXPTPCsaQIM8o82RGRS1hGEGpMysZVu0fBG5OO8kRT31qoTJrLgUBhYnVZYomTQ386HztPu7T/nlS3jxJGlmqqY1xIvL0+70fn+aIsZ57mH0/Py4G4/TV7/8+eJfLXMd4HGezFxOA2MW3NQAZpJpZgULrXUyU2Qm3aR8SjpQ+M/EDlL8s05QksUsIyVkyitAUmH2FHQO6+Hdx7tfj+NqVVJySKnz84vXP/1imtq4Hkr1Nmab57N1PT+7/Ifv3rU2/Tv+qZmjeioVHtFaaOXmknlpOZNImVIUmSisbkwQkplLQSgzjEzLSJTMdDAAOmhPtAiEweZEi3luk0KlF8WQUklDNHWr/sPb9/e3D6uv1pQSKWDo+hdnWxiVOk5Rzqx0zsQEJqOlvJZS3J7SUcGEsXk3yGxxa5OgEkkjvHcjkXIw9CRZI3PZMyDgRKEjRCAj02kB2Y+8shCAjPS+EqBLU2YKNJl11k05v3n/9vmrl1kEpNO68814OpY2df1wBigz4Pv9frO+WHddmlXvuKw3JB1SS/hCvZzIpizWpSClIATTBWNrP6JxseBy4aSQWFqmYQH6wooIJlkcslIlS6Gaiwk8hVzLyLTSlb7/cPv506e76+fXi3PhVlaXV/sffojDmJpJaymCV1dXX3/19X4+1VrmmCNynqZG7vb71sK7IimWXBRIBYiQIlsBHZyzOY1ky1jaI8HMBqEgJZMvNh0Jya2YOWldsc6XjQTHE4QlZHGjl67Ofb+ex/bxzftnV+co1WjmZbUp62HAHDmNLWXmc8bm2fY3X/zx3e1npZQNwBinaPn23ZtstG7hP0oBysWGWAhNRoBGllQsIacISlykY0ZZmDVZkAlm9d7hKFZcw6agG5ZcDi0yQJrTZggtrKtb83Glw3H/6fbzs5c3KaGCwtCvhvWm1gLjOE4fv/+elebq6sInkJqgen9//+7D7c35ucPSmFNjBVAWKpDCIsoys1SLkEICCSVpkIFtsfVA0uTkYOvOuq7vq7GWUruh0ECU4ixGX2YdSSmzFO+3m95KLavb2x+Oj3uDlikuohRU90Jka6QUiNPc5vE4jtN0irlZ2OfdQ5yiqzUylxYILS6e4MukgrG0aNlmgyWXEjBTQhSWLSMzgzHrxbC9uNysN8UqaqnDMBTrlAmomAle6IlExCKKnDYMPWjeG6i72x+maWZSkJkpLQAFozWvPTtPJc1yimk8GqxlfPx4RxqL5dLWpYjMzNZaNiKa3ES5WSQjmi8iniEYjIuOL5IcfrYe1ueb0pmiL20ivXRsyqc8KgVEphuRgjJJhtJotatOVuuPx+nT7d3NzY2MU4TPc2SYMTOtcL3q921eNoZappntD6dP7299gMmBAroWeiNGGpFuXsC+r0uyLaMSxiXuBrXkrFaGsr44X6/P16VWopDV/JH0VK66HmAmEgJgbspiZhFZjS3Tq0kwOqpX+uF4/Hz/sD1fA0a4uxfa6XhKIhujLbaHjCUy7z5//Hw8vtjezJkdCCESQtSOhgxIsIStt2c//elP3nz/bpqOcstoi3B5QoNUnt9s67A+v3geEam55VhypQih9bWD0YwOnyWlnJDkRnPHHMWWO2mFwzIrd7tdZmwvadVbcgZ3+33fD22cxnHKVFOIKcXDw8EzE5ojjQCQ0QRkm8xNEaTMs3h3dn55fTq+fXsyhRYActHpEFT67Wq9uRrWBIZpLj6bJm9+sFiZLUajL3KZorM8Bfzm0qziXenmMWKd7hUIK+V0Ok0f27AavKttbONxtz3fPB52p9OxFI7TjDHnjPGwV1cBdu4htZhblIKSqXl+CszYRMbxdNhenL8C3rz7gIh/sWZAgGW9uTq/uKJkHoXlcRqzntSkH1MzpRYQJFOQuc/RRIF0syzcn6Zhan2paY5ULbVJn+7uvvn+3cf3H/703//JdtiM02i1sJTWciR2h/H0ONXStYhTtj5ai8yMZpb546QCEqQ8o5XaX9089757+93349SIFBeBmbbdnq2GfrXu3ftu3XXDypuVZLdo/1REhISQEIsF2TIp6mnLgyw+TqfD1IwmmohSSt+v59YacPPiC5gtcXktlcbT6XT/+dY3Ph/2mU0t25Q5R0agzZnIxdci4ZYZZvXy/LLW/uLs6ovXr2jlx4EmgeXs7Byksrk7yaGvMXUKGW0YuicDFMjEPKHvzJwEA0hJtJYBchZPuwd0lyvrG7NIY0wvX7w4vzo725xNKMpoLZjz5/3+YX+E1cOuzQkzb9FmNBFqGhE+T8tCH5FGsvDq+tmw3tgRrbh49fJwevvugxkWE77QYaK8wIta67tVW406Tl4MXhdyHRmpjJykteBArd5GtKaIli1itV6XjP3nz/XsnLYeM6JFXa03V5d3D58uNR+Op8+7I/SYuUDWdse92jxNY60dMpltVrVlHUsLKSOAdbfyfiU1827VO4gXL19/fng87E9mpJ5WAeW1FjcQMNZauto7i5uJDSLElFrEHBOwxIlwcwKGrLVvwTF8Vv30cDyeHlub2jiSgpf9/vT2h/u7/WnODDLFlhynlhmNmS1aa9M8N2mcppzbEkTwKcgW3No8z/Ns5krVrt+er1+9/gmW+QRZt90M644KqkmgLe6D90M1wERZGhMyiCl4EWkhyQjzFEMRrbnDrKbZ7vPh44fbzw/HUjpLzkBLIOR0yKx0gIlhkJpl5NhmE9HEbBGJDEajMwMEqMzMlokl6DGH+fWzq81mJVHIokiTtVqhua9lmtF1NUIU5ZA5VVoEFqXZGhf/I8JSjgzFeBijZd93ILvSCd3D/kHIF3KWUlKACHN4IFpGVl/YYmSbp6P33TS3FrOJCURKhDIgUO14anNqPfSlK5nZpmZm/TA8u3r2sNsLsq70YVYT1SqKSaKV0vWlc85orWW2zAXKMTVF5rKDnYAMZpxyHqfT3GyeY46MNsPK+dm5hkrQvRqLufFH4TrAFpEbYgvFPCUyoRls0SJDmSk0qGWbc5znky8rahmtweUpnJ1fuFOJ/wcq7FDHwP67cwAAAABJRU5ErkJggg==';
define('FAVICON', (function () {
    $f = ICON_FILE;
    if ($f !== '' && $f[0] !== '/' && !preg_match('#^[A-Za-z]:[\\/]#', $f)) $f = __DIR__ . '/' . $f; // relative to this folder
    if ($f === '' || !is_file($f) || filesize($f) > 300000) return BUILTIN_ICON;
    $mime = ['png' => 'image/png', 'jpg' => 'image/jpeg', 'jpeg' => 'image/jpeg', 'gif' => 'image/gif', 'ico' => 'image/x-icon', 'webp' => 'image/webp'][strtolower(pathinfo($f, PATHINFO_EXTENSION))] ?? 'image/png';
    return 'data:' . $mime . ';base64,' . base64_encode((string)file_get_contents($f));
})());

function not_found(): never
{
    http_response_code(404);
    echo '<!DOCTYPE html><title>404 Not Found</title><h1>Not Found</h1>';
    exit;
}

// ---------------------------------------------------------------- HTTPS
/** HTTPS as the visitor sees it (also behind Cloudflare, which may talk plain HTTP to this server). */
function is_https(): bool
{
    if (!empty($_SERVER['HTTPS']) && strtolower((string)$_SERVER['HTTPS']) !== 'off') return true;
    if ((string)($_SERVER['SERVER_PORT'] ?? '') === '443') return true;
    if (strtolower((string)($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '')) === 'https') return true;
    return strpos((string)($_SERVER['HTTP_CF_VISITOR'] ?? ''), '"https"') !== false;
}
/** Force HTTPS? 'auto': yes for real domain names, no for localhost, IP addresses and local names. */
function https_forced(): bool
{
    if (FORCE_HTTPS !== 'auto') return (bool)FORCE_HTTPS;
    $host = strtolower(preg_replace('/:\d+$/', '', trim((string)($_SERVER['HTTP_HOST'] ?? ''), '[]')));
    if ($host === '' || $host === 'localhost' || filter_var($host, FILTER_VALIDATE_IP) || strpos($host, '.') === false) return false;
    return !preg_match('/\.(local|lan|home|internal|localhost)$/', $host);
}
if (https_forced()) {
    if (!is_https()) {
        $host = preg_replace('/[^A-Za-z0-9.\-:\[\]]/', '', (string)($_SERVER['HTTP_HOST'] ?? ''));
        if ($host === '') not_found();
        header('Location: https://' . $host . ($_SERVER['REQUEST_URI'] ?? '/'), true, 301);
        exit;
    }
    header('Strict-Transport-Security: max-age=31536000'); // browsers then never use plain HTTP for this site
}

// ---------------------------------------------------------------- visitor address
// Behind Cloudflare every request comes from a Cloudflare server; the visitor's own address is in
// CF-Connecting-IP. That header is only trusted when the request really comes from Cloudflare.
// List as published at https://www.cloudflare.com/ips/ (checked 2026-11-25; it rarely changes).
const CLOUDFLARE_RANGES = [
    '173.245.48.0/20', '103.21.244.0/22', '103.22.200.0/22', '103.31.4.0/22', '141.101.64.0/18',
    '108.162.192.0/18', '190.93.240.0/20', '188.114.96.0/20', '197.234.240.0/22', '198.41.128.0/17',
    '162.158.0.0/15', '104.16.0.0/13', '104.24.0.0/14', '172.64.0.0/13', '131.0.72.0/22',
    '2400:cb00::/32', '2606:4700::/32', '2803:f800::/32', '2405:b500::/32', '2405:8100::/32',
    '2a06:98c0::/29', '2c0f:f248::/32',
];
function ip_in_range(string $ip, string $cidr): bool
{
    [$net, $bits] = explode('/', $cidr);
    $a = @inet_pton($ip);
    $n = @inet_pton($net);
    if ($a === false || $n === false || strlen($a) !== strlen($n)) return false;
    $bits = (int)$bits;
    $bytes = intdiv($bits, 8);
    if (strncmp($a, $n, $bytes) !== 0) return false;
    if ($bits % 8 === 0) return true;
    $mask = 0xFF << (8 - $bits % 8) & 0xFF;
    return (ord($a[$bytes]) & $mask) === (ord($n[$bytes]) & $mask);
}
function client_ip(): string
{
    $ip = (string)($_SERVER['REMOTE_ADDR'] ?? '?');
    $cf = trim((string)($_SERVER['HTTP_CF_CONNECTING_IP'] ?? ''));
    if ($cf !== '' && filter_var($cf, FILTER_VALIDATE_IP)) {
        foreach (CLOUDFLARE_RANGES as $r) if (ip_in_range($ip, $r)) return $cf;
    }
    return $ip;
}

// ---------------------------------------------------------------- access check
// The dashboard only needs the key's hash: once logged in you may delete dashboard_key.txt and stay logged in.
$hashFile = REC_DIR . '/secret/dashboard_key.hash';
$keyHash = trim((string)@file_get_contents($hashFile));
if ($keyHash === '') {
    $plain = trim((string)@file_get_contents(REC_DIR . '/secret/dashboard_key.txt'));
    $keyHash = $plain !== '' ? hash('sha256', $plain) : '';
}
if ($keyHash === '') {
    // Fresh install: no key yet (the first cron run makes it). Show what is needed to get there.
    http_response_code(503);
    first_setup_page();
    exit;
}
// Login cookie = issue time + session generation, signed with a key derived from the dashboard key's
// hash (it never contains the key). The server rejects it after COOKIE_DAYS, and "Log out everywhere"
// raises the generation, which ends every other login at once.
$cookieName = 'recdash2';
$basePath = rtrim(str_replace('\\', '/', dirname((string)($_SERVER['SCRIPT_NAME'] ?? '/'))), '/') . '/';
$sessFile = REC_DIR . '/secret/dashboard_session.json';
function session_gen(): int
{
    $s = json_decode((string)@file_get_contents($GLOBALS['sessFile']), true);
    return max(1, (int)($s['gen'] ?? 1));
}
function session_cookie_value(int $gen): string
{
    $payload = time() . '.' . $gen;
    return $payload . '.' . hash_hmac('sha256', "recorder-dashboard-session|$payload", $GLOBALS['keyHash']);
}
function session_valid($v): bool
{
    if (!is_string($v) || !preg_match('/^(\d{9,12})\.(\d{1,9})\.([a-f0-9]{64})$/', $v, $m)) return false;
    if (!hash_equals(hash_hmac('sha256', "recorder-dashboard-session|{$m[1]}.{$m[2]}", $GLOBALS['keyHash']), $m[3])) return false;
    if ((int)$m[1] > time() + 300 || time() - (int)$m[1] > COOKIE_DAYS * 86400) return false;
    return (int)$m[2] === session_gen();
}
function session_set(string $value, int $expires): void
{
    setcookie($GLOBALS['cookieName'], $value, [
        'expires' => $expires, 'path' => $GLOBALS['basePath'],
        'secure' => https_forced() || is_https(), 'httponly' => true, 'samesite' => 'Strict',
    ]);
}
if (isset($_COOKIE['recdash'])) setcookie('recdash', '', ['expires' => 1, 'path' => $basePath]); // the old (pre-1.5) cookie

$authed = session_valid($_COOKIE[$cookieName] ?? null);

/**
 * Wrong-key counter per visitor (locked, so parallel requests can't skip counts; old entries are
 * dropped, so the file can't grow without end). $add = true counts one more failure.
 * Returns [failures this hour, minutes until it resets].
 */
function login_failures(string $ip, bool $add): array
{
    $f = REC_DIR . '/secret/dashboard_fails.json';
    $h = @fopen($f, 'c+');
    if (!$h) return [0, 0];
    flock($h, LOCK_EX);
    $list = json_decode((string)stream_get_contents($h), true) ?: [];
    $now = time();
    foreach ($list as $k => $v) if (!is_array($v) || $now - (int)($v['first'] ?? 0) > 3600) unset($list[$k]);
    if ($add) {
        $list[$ip] = ['count' => ($list[$ip]['count'] ?? 0) + 1, 'first' => $list[$ip]['first'] ?? $now];
        if (count($list) > 5000) { uasort($list, function ($a, $b) { return $b['first'] <=> $a['first']; }); $list = array_slice($list, 0, 5000, true); }
    }
    ftruncate($h, 0);
    rewind($h);
    fwrite($h, json_encode($list));
    flock($h, LOCK_UN);
    fclose($h);
    $e = $list[$ip] ?? null;
    return $e ? [(int)$e['count'], max(1, (int)ceil((3600 - ($now - $e['first'])) / 60))] : [0, 0];
}

function login_page(string $error = '', int $code = 200): void
{
    http_response_code($code);
    header('Content-Type: text/html; charset=utf-8');
    $err = $error !== '' ? '<p class="err" role="alert">' . htmlspecialchars($error) . '</p>' : '';
    echo '<!DOCTYPE html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">'
        . '<meta name="robots" content="noindex, nofollow"><title>Stream Recorder™</title><link rel="icon" type="image/png" href="' . FAVICON . '">'
        . '<style>:root{--bg:#0f1115;--panel:#171a21;--line:#262a33;--text:#e6e8ec;--muted:#8b93a1;--accent:#8f7cff;--bad:#ff6b6b}'
        . '*{box-sizing:border-box}body{margin:0;min-height:100vh;display:flex;align-items:center;justify-content:center;background:var(--bg);color:var(--text);font:14px/1.45 system-ui,-apple-system,"Segoe UI",Roboto,sans-serif}'
        . 'form{background:var(--panel);border:1px solid var(--line);border-radius:14px;padding:28px;width:min(360px,92vw);display:grid;gap:14px}'
        . 'h1{margin:0;font-size:18px;display:flex;align-items:center;gap:10px}h1 img{width:28px;height:28px;border-radius:7px}'
        . 'label{color:var(--muted);font-size:13px;display:grid;gap:6px}input{background:var(--bg);border:1px solid var(--line);color:var(--text);border-radius:8px;padding:9px 11px;font:inherit}'
        . 'input:focus{outline:none;border-color:var(--accent)}button{background:var(--accent);color:#111;border:0;border-radius:8px;padding:9px;font:inherit;font-weight:650;cursor:pointer}'
        . '.err{color:var(--bad);margin:0;font-size:13px}.hint{color:var(--muted);font-size:12px;margin:0}.u{display:none}</style></head><body>'
        . '<form method="post" action="' . htmlspecialchars($GLOBALS['basePath']) . '">'
        . '<h1><img src="' . FAVICON . '" alt="">Stream Recorder™</h1>' . $err
        . '<input class="u" type="text" name="username" value="Stream Recorder" autocomplete="username" tabindex="-1" aria-hidden="true">'
        . '<label>Dashboard key<input type="password" name="key" autocomplete="current-password" required autofocus maxlength="200"></label>'
        . '<button type="submit">Log in</button>'
        . '<p class="hint">Your browser stays logged in for ' . COOKIE_DAYS . ' days.</p>'
        . '</form></body></html>';
    exit;
}

if (!$authed) {
    $isPage = !array_intersect_key($_GET, array_flip(['api', 'io', 'loadlog', 'file', 'play', 'delete', 'streamers', 'log', 'moments', 'upload', 'scan', 'scanapi', 'lib', 'logout', 'keyfile', 'aisummary', 'footage', 'platformtest', 'lookup', 'guide', 'chimg', 'facecam', 'search', 'bookmarks', 'aiextra']));
    if (isset($_GET['api']) || isset($_GET['io'])) { // the open dashboard noticed it's logged out: reload shows the login form
        http_response_code(401);
        header('Content-Type: application/json');
        echo '{"ok":false,"error":"logged out"}';
        exit;
    }
    if (!$isPage) not_found();
    if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') {
        $ip = client_ip();
        $origin = (string)($_SERVER['HTTP_ORIGIN'] ?? '');
        if ($origin !== '' && $origin !== 'null' && parse_url($origin, PHP_URL_HOST) !== parse_url('//' . ($_SERVER['HTTP_HOST'] ?? ''), PHP_URL_HOST)) {
            login_page('This form must be sent from this page.', 403);
        }
        [$n, $mins] = login_failures($ip, false);
        if ($n >= MAX_FAILS) login_page("Too many wrong keys. Try again in $mins min.", 429);
        $key = $_POST['key'] ?? '';
        if (is_string($key) && strlen($key) <= 200 && hash_equals($keyHash, hash('sha256', trim($key)))) {
            session_set(session_cookie_value(session_gen()), time() + COOKIE_DAYS * 86400);
            header('Location: ' . $basePath, true, 303);
            exit;
        }
        [$n, $mins] = login_failures($ip, true);
        login_page($n >= MAX_FAILS ? "Too many wrong keys. Try again in $mins min." : 'Wrong key.', 403);
    }
    login_page();
}

// ---------------------------------------------------------------- data
function read_json(string $f): array
{
    return json_decode((string)@file_get_contents($f), true) ?: [];
}

function tail_lines(string $f, int $n, bool $fold = true): array
{
    $h = @fopen($f, 'rb');
    if (!$h) return [];
    $size = filesize($f);
    fseek($h, max(0, $size - 65536));
    $data = (string)stream_get_contents($h);
    fclose($h);
    $lines = preg_split('/\r?\n/', trim($data));
    if ($size > 65536) array_shift($lines); // first line may be cut
    // Multi-line entries (the stream summary) are folded into their first line.
    $out = [];
    foreach ($lines as $l) {
        if (!$fold || ($l !== '' && $l[0] === '[')) $out[] = $l;
        elseif ($out) $out[count($out) - 1] .= ' | ' . preg_replace('/\s+/', ' ', trim($l));
    }
    return array_slice($out, -$n);
}

function collect(): array
{
    $rec = REC_DIR . '/recordings';
    if (is_file(REC_DIR . '/summary.php')) require_once REC_DIR . '/summary.php';
    if (is_file(REC_DIR . '/summary.php') && is_file(REC_DIR . '/ai.php')) require_once REC_DIR . '/ai.php';
    $aiSpent = 0.0;
    $convertQ = read_json("$rec/.convert_queue.json");
    $uploadQ  = read_json("$rec/.upload_queue.json");
    $now = time();
    $channels = [];
    $totalBytes = 0;

    // Streamers: everyone on the list (channels.json) plus every folder with recordings.
    $list = read_json(REC_DIR . '/channels.json');
    $names = array_keys($list);
    foreach (glob("$rec/*", GLOB_ONLYDIR) ?: [] as $d) $names[] = basename($d);
    $names = array_values(array_unique(array_filter($names, function ($n) { return is_string($n) && preg_match(STREAMER_KEY_RE, $n); })));
    foreach ($names as $name) {
        $chanDir = "$rec/$name";
        $st = read_json("$chanDir/state.json");
        $heartbeat = (int)($st['heartbeat'] ?? 0);
        $recording = !empty($st['stream_id']) && $now - $heartbeat < 90;
        $recordings = [];
        foreach (array_reverse(glob("$chanDir/*", GLOB_ONLYDIR) ?: []) as $d) {
            $meta = read_json("$d/meta.json");
            $files = [];
            $size = 0;
            foreach (['video.mp4', 'video.ts', 'chat.txt'] as $fn) {
                if (is_file("$d/$fn")) {
                    $s = filesize("$d/$fn");
                    $files[$fn] = $s;
                    $size += $s;
                }
            }
            $parts = glob("$d/parts/*.ts") ?: [];
            if ($parts) {
                $ps = array_sum(array_map('filesize', $parts));
                $files['video.ts (' . count($parts) . (count($parts) === 1 ? ' part)' : ' parts)')] = $ps;
                $size += $ps;
            }
            $totalBytes += $size;
            $status = 'done';
            $progress = null;
            if (!empty($st['stream_id']) && ($st['dir'] ?? '') === basename($d)) {
                $status = $recording ? 'recording' : 'interrupted';
            }
            $convert = null;
            if (isset($convertQ[$d])) {
                $cj = $convertQ[$d];
                $status = 'converting';
                $prog = @file_get_contents("$d/.convert_progress.txt", false, null, max(0, (int)@filesize("$d/.convert_progress.txt") - 4096));
                $done = 0;
                if ($prog && preg_match_all('/out_time=(\d+):(\d\d):(\d\d)/', $prog, $mm)) {
                    $i = count($mm[1]) - 1;
                    $done = $mm[1][$i] * 3600 + $mm[2][$i] * 60 + $mm[3][$i];
                }
                $total = (float)($cj['seconds'] ?? 0);
                $running = !empty($cj['started']) && $now - (int)@filemtime("$d/.convert_progress.txt") < 120;
                $elapsed = $running ? $now - (int)$cj['started'] : 0;
                $convert = [
                    'state'   => $running ? 'running' : (($cj['not_before'] ?? 0) > $now ? 'waiting for disk space' : 'queued'),
                    'pct'     => $total > 0 ? min(100, round(100 * $done / $total, 1)) : null,
                    'eta_min' => ($running && $done > 0 && $total > $done) ? round($elapsed * ($total - $done) / $done / 60) : null,
                    'attempt' => (int)($cj['tries'] ?? 0),
                    'youtube' => $cj['youtube'] ?? null,
                ];
                if (!$running) $status = 'convert queued';
            }
            if (isset($uploadQ[$d])) {
                $u = $uploadQ[$d];
                $status = $u['error'] ? 'upload waiting' : (!empty($u['session']) ? 'uploading' : 'upload queued');
                $progress = ['offset' => $u['offset'], 'size' => $u['size'], 'error' => $u['error'], 'account' => $u['account'],
                    'started' => !empty($u['session'])];
            }
            $recordings[] = [
                'quality' => $meta['quality'] ?? null, 'codec' => $meta['codec'] ?? null,
                'folder' => basename($d), 'title' => $meta['title'] ?? '', 'started' => recording_started($meta),
                'ended' => $meta['stream_ended'] ?? null, 'seconds' => $meta['recorded_seconds'] ?? null,
                'files' => $files, 'size' => $size, 'status' => $status, 'upload' => $progress,
                'youtube' => $meta['youtube'] ?? null,
                'convert' => $convert,
                'playable' => is_file("$d/video.mp4"),
                'busy' => recording_busy($d, $st, $convertQ),
                'scan' => scan_info($d),
                'ai' => ai_info($d, $aiSpent),
                // Footage deleted, text kept (chat, transcript, summary): still listed and searchable.
                'text_only' => !empty($meta['footage_deleted']) ? ['when' => $meta['footage_deleted'], 'why' => $meta['footage_deleted_why'] ?? '', 'freed' => $meta['footage_bytes'] ?? 0] : null,
                'keep_footage' => !empty($meta['keep_footage']),
                'extras' => ai_extras_info($d),
                'preview' => is_file("$d/preview.jpg") ? (int)filemtime("$d/preview.jpg") : null,
                'gaps' => is_file("$d/gaps.json") ? (function ($g) { return ['state' => $g['state'] ?? '', 'note' => $g['note'] ?? null, 'holes' => count($g['holes'] ?? []), 'missing' => $g['missing'] ?? 0, 'added' => $g['added'] ?? null]; })(read_json("$d/gaps.json")) : null,
            ];
        }
        $channels[] = [
            'name' => $name,
            'recording' => $recording,
            'stale' => !empty($st['stream_id']) && !$recording, // live state, but no sign of life
            'title' => $st['title'] ?? null, 'game' => $st['game'] ?? null,
            'started' => isset($st['started_at']) ? date('Y-m-d H:i:s', strtotime($st['started_at'])) : null,
            'seconds' => $st['seconds'] ?? 0, 'bytes' => $st['bytes'] ?? 0, 'gaps' => $st['gaps'] ?? 0,
            'ads' => $st['ads_skipped'] ?? 0, 'chat' => $st['chat_lines'] ?? 0, 'runs' => $st['runs'] ?? 0,
            'kills' => $st['kills'] ?? 0,
            'viewer' => (function ($f) {
                $d = json_decode((string)@file_get_contents($f), true);
                if (!is_array($d)) return null;
                if (!empty($d['ad_free'])) return 'Your account (ad-free)';
                if (array_key_exists('user_id', $d) && empty($d['user_id'])) return 'Anonymous (Twitch did not recognise your login)';
                if (!empty($d['subscribed'])) return 'Anonymous (subscribed, but Twitch still shows your account ads)';
                if (isset($d['subscribed']) && $d['subscribed'] === false) return 'Anonymous (not subscribed here)';
                return 'Anonymous (your account gets ads here)';
            })("$chanDir/.auth_decision.json"),
            'heartbeat' => max($heartbeat, (int)@filemtime("$chanDir/state.json")) ?: null,
            // Routine "offline" checks are left out so the interesting lines stay visible.
            'log' => array_slice(array_values(array_filter(tail_lines("$chanDir/recorder.log", 200),
                function ($l) { return strpos($l, 'channel is offline, nothing to record') === false && strpos($l, 'Run skipped') === false; })), -25),
            'log_size' => (int)@filesize("$chanDir/recorder.log"),
            'log_old_size' => (int)@filesize("$chanDir/recorder.log.1"),
            'recordings' => array_slice($recordings, 0, 30),
            'recording_count' => count($recordings),
            'listed' => isset($list[$name]),
            'enabled' => !empty($list[$name]['enabled']),
            'youtube' => (string)($list[$name]['youtube'] ?? ''),
            'twitch_auth' => (string)($list[$name]['twitch_auth'] ?? 'auto'),
            'pc_scan' => (string)($list[$name]['pc_scan'] ?? 'off'),
            'platform' => function_exists('platform_parse') ? (platform_parse($name) ?? ['platform' => 'twitch', 'label' => 'Twitch', 'name' => $name]) : ['platform' => 'twitch', 'label' => 'Twitch', 'name' => $name],
            'storage' => $list[$name]['storage'] ?? null,
            'quality' => (string)($list[$name]['quality'] ?? ''),
            'live_clips' => $list[$name]['live_clips'] ?? null, 'auto_shorts' => $list[$name]['auto_shorts'] ?? null,
            'live_off' => $recording && !empty($st['dir']) && is_file("$chanDir/{$st['dir']}/.live_clips_off") ? (string)file_get_contents("$chanDir/{$st['dir']}/.live_clips_off") : null,
            'now_quality' => $recording ? trim(($st['quality'] ?? '') . (!empty($st['codec']) && $st['codec'] !== 'h264' ? ' ' . strtoupper((string)$st['codec']) : '')) : null, 'folder' => $st['dir'] ?? null,
            'not_found' => !empty($st['not_found']),
            'wrapping_up' => !empty($st['stream_id']) && empty($list[$name]['enabled']),
            'facecam' => (function ($j, $img) { return $j || $img ? ['box' => $j['box'] ?? null, 'note' => $j['note'] ?? null, 'by' => $j['by'] ?? null, 'at' => $j['at'] ?? null, 'image' => $img] : null; })(read_json("$chanDir/.facecam.json"), is_file("$chanDir/.facecam.jpg") ? (int)filemtime("$chanDir/.facecam.jpg") : null),
            'images' => (function ($j) { return ['avatar' => !empty($j['avatar']), 'banner' => !empty($j['banner']), 'v' => (int)($j['at'] ?? 0)]; })(read_json("$chanDir/.images.json")),
            'checkin' => $recording && !empty($st['dir']) ? (function ($f) { $l = read_json($f); return $l ? end($l) : null; })("$chanDir/{$st['dir']}/checkins.json") : null,
        ];
    }
    // Switched-on streamers first (live ones on top), then the rest; alphabetical within.
    usort($channels, function ($a, $b) {
        return [$b['enabled'], $b['recording'], $a['name']] <=> [$a['enabled'], $a['recording'], $b['name']];
    });

    $token = read_json(REC_DIR . '/secret/token_status.json');
    $accounts = [];
    foreach (glob(REC_DIR . '/secret/youtube_*.enc') ?: [] as $f) {
        $a = substr(basename($f, '.enc'), 8);
        $s = read_json(REC_DIR . "/secret/youtube_{$a}_status.json");
        $accounts[] = ['name' => $a, 'error' => $s['error'] ?? null];
    }
    $lastRun = tail_lines(REC_DIR . '/last_run.txt', 1, false);
    $free = @disk_free_space(REC_DIR);
    // Account quota (cPanel) is usually the real limit, not the disk.
    $disabled = array_map('trim', explode(',', (string)ini_get('disable_functions')));
    if (function_exists('exec') && !in_array('exec', $disabled, true)) {
        $out = [];
        @exec('quota -w 2>/dev/null', $out);
        foreach ($out as $l) {
            if (preg_match('#^\s*\S+\s+(\d+)\*?\s+(\d+)\s+(\d+)#', $l, $m)) {
                $limit = (float)($m[3] > 0 ? $m[3] : $m[2]) * 1024;
                if ($limit > 0) $free = $free === false ? max(0, $limit - $m[1] * 1024) : min($free, max(0, $limit - $m[1] * 1024));
            }
        }
    }

    // What is running right now under this account (to spot leftover or doubled conversions).
    $procs = null;
    if (function_exists('exec') && !in_array('exec', $disabled, true)) {
        $out = [];
        @exec('ps -u ' . escapeshellarg((string)get_current_user()) . ' -o pid=,etimes=,pcpu=,rss=,args= 2>/dev/null', $out);
        if ($out) {
            $procs = ['convert' => [], 'other_ffmpeg' => 0, 'recorder' => 0];
            foreach ($out as $l) {
                if (!preg_match('/^\s*(\d+)\s+(\d+)\s+([\d.]+)\s+(\d+)\s+(.*)$/', $l, $m)) continue;
                $args = $m[5];
                if (preg_match('#^(/bin/|/usr/bin/)?(sh|bash|nohup|setsid)\b#', $args)) continue; // wrappers
                if (stripos($args, 'ffmpeg') !== false) {
                    if (preg_match("#'?([^' ]+)/video\.part\.mp4#", $args, $f)) {
                        $procs['convert'][] = ['folder' => basename($f[1]), 'channel' => basename(dirname($f[1])),
                            'minutes' => intdiv((int)$m[2], 60), 'cpu' => (float)$m[3], 'mem_mb' => round($m[4] / 1024)];
                    } else {
                        $procs['other_ffmpeg']++;
                    }
                } elseif (strpos($args, 'record.php') !== false) {
                    $procs['recorder']++;
                }
            }
        }
    }

    return [
        'now' => $now,
        'processes' => $procs,
        'ai_summary' => ai_status($aiSpent),
        'platform_test' => read_json(REC_DIR . '/recordings/.platform_test.json') ?: null,
        'platforms_ready' => function_exists('platform_parse'),
        'moments' => ['rules' => array_values(array_filter((array)read_json(REC_DIR . '/moments.json'), 'is_array')), 'available' => is_file(REC_DIR . '/moments.php')],
        'channels' => $channels,
        // 2.4: recording settings with the disk budget, the Twitch connection for clips, questions over all recordings
        'recording' => function_exists('recording_settings') ? recording_settings(REC_DIR) + ['limit' => load_limit(REC_DIR), 'config_limit' => (float)IO_LIMIT_MB, 'share' => LOAD_SHARE,
            'config_quality' => (string)(read_json(REC_DIR . '/recordings/.settings.json')['quality'] ?? 'best'), 'load' => read_json(REC_DIR . '/recordings/.load.json') ?: null] : null,
        'twitch_clips' => function_exists('twitch_clips_status') ? twitch_clips_status(REC_DIR) : null,
        'asks' => function_exists('asks_load') ? ['items' => array_slice(asks_load(REC_DIR), 0, 100), 'saved_max' => ASKS_SAVED_MAX] : null,
        'twitch_token' => $token ? ['status' => $token['status'] ?? '?', 'detail' => $token['detail'] ?? '', 'checked' => $token['checked'] ?? null] : null,
        'youtube_accounts' => $accounts,
        'queues' => ['convert' => count($convertQ), 'upload' => count($uploadQ)],
        'alerts' => array_slice(read_json("$rec/.notifications.json"), 0, 50),
        'disk' => ['recordings' => $totalBytes, 'free' => $free === false ? null : $free],
        'last_cron' => $lastRun[0] ?? null,
        'key_file' => is_file(REC_DIR . '/secret/dashboard_key.txt') && is_file(REC_DIR . '/secret/dashboard_key.hash'),
        'webroot_risk' => recorder_in_webroot(),
        'last_cron_age' => is_file(REC_DIR . '/last_run.txt') ? time() - filemtime(REC_DIR . '/last_run.txt') : null,
        'setup' => setup_checks(),
        'status' => status_info(),
        'version' => ['dashboard' => DASHBOARD_VERSION, 'recorder' => (string)(read_json(REC_DIR . '/recordings/.settings.json')['version'] ?? ''), 'update' => update_info()],
    ];
}

/** The status page: each part's state now, per-day counts (60 days) and recent incidents from the alerts. */
function status_info(): ?array
{
    if (!defined('STATUS_PARTS')) return null;
    $s = read_json(REC_DIR . '/recordings/.status.json');
    $incidents = [];
    foreach (read_json(REC_DIR . '/recordings/.notifications.json') as $n) {
        if (($n['level'] ?? '') !== 'warning' || time() - (int)strtotime((string)($n['time'] ?? '')) > 14 * 86400) continue;
        $part = status_part_of((string)($n['subject'] ?? ''));
        if (!$part) continue;
        $incidents[] = ['part' => $part, 'time' => $n['time'], 'subject' => $n['subject'], 'channel' => $n['channel'] ?? '',
            'resolved' => ($s['now'][$part][0] ?? 'ok') === 'ok'];
        if (count($incidents) >= 10) break;
    }
    return ['parts' => STATUS_PARTS, 'now' => $s['now'] ?? new stdClass(), 'days' => $s['days'] ?? new stdClass(), 'at' => $s['at'] ?? null, 'incidents' => $incidents];
}

/**
 * The setup check (also the first-time setup page): what works, what's missing and how to fix it.
 * Each: ['id', 'ok' => true|false|null (optional or unknown), 'title', 'detail'].
 */
function setup_checks(): array
{
    $st = read_json(REC_DIR . '/recordings/.settings.json');      // written by the cron job's PHP every minute
    $cronAge = is_file(REC_DIR . '/last_run.txt') ? time() - filemtime(REC_DIR . '/last_run.txt') : null;
    $fresh = $st && time() - (int)($st['updated'] ?? 0) < 600;
    $c = [];
    $c[] = ['id' => 'php', 'ok' => PHP_VERSION_ID >= 80300 && extension_loaded('curl') && extension_loaded('openssl'), 'title' => 'Web PHP ' . PHP_VERSION,
        'detail' => PHP_VERSION_ID < 80300 ? 'PHP 8.3 or newer is needed for the dashboard (choose it in cPanel under "Select PHP Version" or "MultiPHP Manager").' : (!extension_loaded('curl') ? 'The curl extension is missing.' : 'with curl and openssl')];
    $c[] = ['id' => 'folder', 'ok' => !recorder_in_webroot(), 'title' => 'Recorder folder', 'detail' => REC_DIR
        . (recorder_in_webroot() ? ' - this is inside the website folder, so it may be reachable from the internet. Move it next to (not inside) public_html.' : ' - outside the website folder, good.')];
    $c[] = ['id' => 'cron', 'ok' => $cronAge !== null && $cronAge < 180, 'title' => 'Cron job',
        'detail' => $cronAge === null ? 'The recorder has never run. Add the cron line below (in cPanel: Cron Jobs, "Once per minute").'
            : ($cronAge < 180 ? 'runs every minute (last run ' . $cronAge . ' s ago).' : 'last run ' . round($cronAge / 60) . ' minutes ago - is the cron line still there?')];
    if ($fresh) {
        $pv = (string)($st['php'] ?? '0');
        $c[] = ['id' => 'cronphp', 'ok' => version_compare($pv, '8.3', '>=') && !empty($st['ext']['curl']), 'title' => 'Cron PHP ' . ($st['php'] ?? '?'),
            'detail' => version_compare($pv, '8.3', '>=') ? (string)($st['php_binary'] ?? '') : 'The cron job uses PHP ' . $pv . '; Stream Recorder needs PHP 8.3 or newer. Put the path of a newer PHP in the cron line (cPanel hosts often have /opt/cpanel/ea-php83/root/usr/bin/php or /opt/alt/php83/usr/bin/php).'];
        $c[] = ['id' => 'exec', 'ok' => !empty($st['exec']), 'title' => 'Starting background jobs',
            'detail' => !empty($st['exec']) ? 'exec() works.' : 'PHP\'s exec() is disabled for the cron job: use one cron line per streamer (see the installation guide).'];
        $bad = (array)($st['secrets_unreadable'] ?? []);
        $c[] = ['id' => 'reckey', 'ok' => $bad ? false : (in_array($st['rec_key'] ?? '', ['ok', 'weak'], true) ? true : null), 'title' => 'REC_KEY in the cron line',
            'detail' => $bad ? 'This REC_KEY can\'t unlock: ' . implode(', ', $bad) . '. They were saved with another REC_KEY: put that one back in the cron line, or set them up again (Twitch: a new token_setup.txt; YouTube: export again from the PC uploader; Claude: paste the key on the AI card).'
                : (($st['rec_key'] ?? '') === 'ok' ? 'set - tokens and API keys are stored encrypted with it. Keep it: changing it means setting them up again.'
                : (($st['rec_key'] ?? '') === 'weak' ? 'set and working. It is short or has other characters than letters and digits; that is fine to keep - changing it means setting up the Twitch login, YouTube and Claude keys again.'
                : 'not set: needed for the Twitch login, YouTube uploads and the Claude API key. Use the cron line below.'))];
        $c[] = ['id' => 'ffmpeg', 'ok' => !empty($st['ffmpeg']), 'title' => 'ffmpeg',
            'detail' => !empty($st['ffmpeg']) ? 'found (' . $st['ffmpeg'] . '): MP4s, clips, thumbnails, gap repair.' : 'not found' . (!empty($st['ffmpeg_problem']) ? ' (' . $st['ffmpeg_problem'] . ')' : '') . ': recordings stay .ts files. See "ffmpeg" in the installation guide.'];
        $yk = $st['ytdlp_kind'] ?? null;
        if (!empty($st['ytdlp_off'])) $yd = [null, 'switched off (YTDLP = false in config.php): YouTube Live records the chat, and the video only when YouTube gives it without yt-dlp.'];
        elseif (empty($st['ytdlp'])) $yd = [null, 'not there. YouTube often refuses its live video to servers without it; see docs/platforms.md. Not needed for Twitch and Kick.'];
        elseif ($yk === 'onefile') $yd = [false, 'found (' . $st['ytdlp'] . '), but it is the yt-dlp_linux file: it unpacks itself every time it runs, which shared hosts\' security scanners can report as a suspicious process. Replace it with the file called "yt-dlp" (it runs with the server\'s Python); see docs/platforms.md.'];
        elseif ($yk === 'python' && empty($st['ytdlp_python'])) $yd = [false, 'found (' . $st['ytdlp'] . '), but it needs Python 3.11 or newer and none was found on the server. Ask your host which Python is available and set YTDLP_PYTHON in config.php, or see docs/platforms.md.'];
        else $yd = [true, 'found (' . $st['ytdlp'] . ($yk === 'python' ? ', runs with ' . $st['ytdlp_python'] : '') . '): YouTube video comes through yt-dlp.'];
        $c[] = ['id' => 'ytdlp', 'ok' => $yd[0], 'title' => 'yt-dlp (only for YouTube Live)', 'detail' => $yd[1]];
        $dv = $st['data_version'] ?? null; $dc = $st['data_version_code'] ?? null;
        if ($dv !== null && $dc !== null) $c[] = ['id' => 'data', 'ok' => $dv === $dc ? true : ($dv > $dc ? false : null), 'title' => 'Stored data format',
            'detail' => $dv === $dc ? "format $dv, current." : ($dv > $dc ? "format $dv comes from a newer version than this one (knows $dc): an older version was put back. Recording goes on; to go back fully, restore the backup in recordings/.backup-*/ (see docs/MAINTENANCE.md)." : "format $dv: updated to $dc on the next cron run (a backup is made first).")];
        $c[] = ['id' => 'font', 'ok' => !empty($st['ext']['gd']) && !empty($st['ext']['font']) ? true : null, 'title' => 'Thumbnail text',
            'detail' => empty($st['ext']['gd']) ? 'PHP\'s GD with FreeType is missing: AI thumbnails come without text.' : (empty($st['ext']['font']) ? 'no font found: AI thumbnails come without text (see THUMBNAIL_FONT in config.example.php).' : 'GD and a font are there.')];
    }
    if ($fresh && !in_array($st['quality'] ?? 'best', ['best', ''], true)) $c[] = ['id' => 'quality', 'ok' => null, 'title' => 'Recording quality', 'detail' => ($st['quality_default'] ?? '') !== ''
        ? 'chosen on the dashboard (Settings > Recording); QUALITY in config.php ("' . $st['quality'] . '") is no longer used and will be removed in version 3.'
        : 'QUALITY in config.php ("' . $st['quality'] . '"). You can choose it on the dashboard now (Settings > Recording); the line in config.php stops working in version 3.'];
    $https = is_https();
    $local = preg_match('/^(localhost|127\.|\[?::1)/', (string)($_SERVER['HTTP_HOST'] ?? ''));
    $c[] = ['id' => 'https', 'ok' => $https || $local ? true : false, 'title' => 'HTTPS', 'detail' => $https ? 'the dashboard is opened over HTTPS.' : ($local ? 'opened on this computer only.' : 'opened over plain HTTP: your key and recordings travel unencrypted. Use https://.')];
    $tok = read_json(REC_DIR . '/secret/token_status.json');
    $c[] = ['id' => 'twitch', 'ok' => ($tok['status'] ?? '') === 'valid' ? true : null, 'title' => 'Twitch login (optional)', 'detail' => ($tok['status'] ?? '') === 'valid' ? 'works (ad-free where you are subscribed).' : 'not set: recording anonymously, so ad breaks are holes (gap repair fills them from the VOD). See docs/twitch-token.md.'];
    $yt = glob(REC_DIR . '/secret/youtube_*.enc') ?: [];
    $c[] = ['id' => 'youtube', 'ok' => $yt ? true : null, 'title' => 'YouTube upload (optional)', 'detail' => $yt ? count($yt) . ' account(s) set up.' : 'not set up. See docs/youtube.md.'];
    $c[] = ['id' => 'claude', 'ok' => is_file(REC_DIR . '/secret/anthropic.enc') ? true : null, 'title' => 'Claude API key (optional)', 'detail' => is_file(REC_DIR . '/secret/anthropic.enc') ? 'stored: AI summaries, chapters, clips and questions.' : 'not set: summaries can still be made on your PC. Set it in the AI card.'];
    return ['checks' => $c, 'paths' => ['record' => REC_DIR . '/record.php', 'log' => REC_DIR . '/cron_output.txt', 'php' => (string)($st['php_binary'] ?? ''),
        'rec_key' => (string)($st['rec_key'] ?? ''), 'docker' => is_file('/.dockerenv')]];
}

/** The newest release on GitHub, asked at most once a day: ['latest', 'url', 'newer' => bool] or null. */
function update_info(): ?array
{
    if (!UPDATE_CHECK) return null;
    $f = REC_DIR . '/recordings/.update_check.json';
    $c = read_json($f);
    if (time() - (int)($c['checked'] ?? 0) > 86400 && preg_match('#^[A-Za-z0-9_.-]+/[A-Za-z0-9_.-]+$#', UPDATE_REPO)) {
        $c['checked'] = time(); // also when GitHub doesn't answer: try again tomorrow
        $ch = curl_init('https://api.github.com/repos/' . UPDATE_REPO . '/releases/latest');
        curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 5, CURLOPT_CONNECTTIMEOUT => 3, CURLOPT_PROTOCOLS => CURLPROTO_HTTPS,
            CURLOPT_HTTPHEADER => ['Accept: application/vnd.github+json', 'User-Agent: Stream-Recorder-update-check']]);
        $j = json_decode((string)curl_exec($ch), true);
        $code = (int)curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
        curl_close($ch);
        if ($code === 200 && preg_match('/^v?(\d+\.\d+\.\d+)$/', (string)($j['tag_name'] ?? ''), $m)) {
            $c['latest'] = $m[1];
            $c['url'] = preg_match('#^https://github\.com/#', (string)($j['html_url'] ?? '')) ? $j['html_url'] : 'https://github.com/' . UPDATE_REPO . '/releases';
        }
        @file_put_contents($f, json_encode($c));
    }
    if (empty($c['latest'])) return null;
    return ['latest' => $c['latest'], 'url' => $c['url'] ?? '', 'newer' => version_compare($c['latest'], DASHBOARD_VERSION, '>')];
}

/** "older than 30 days, newest 10" for the log. */
function storage_text($r): string
{
    $r = is_array($r) ? $r : [];
    $p = [];
    if ((int)($r['footage_days'] ?? 0) > 0) $p[] = 'footage older than ' . (int)$r['footage_days'] . ' days deleted';
    if ((int)($r['keep_last'] ?? 0) > 0) $p[] = 'footage of the newest ' . (int)$r['keep_last'] . ' kept';
    return $p ? implode(', ', $p) . ' (text always kept)' : 'keep everything';
}

/** Why this recording can't be deleted right now, or null. */
function recording_busy(string $d, array $st, array $convertQ): ?string
{
    foreach (is_file("$d/clips.json") ? read_json("$d/clips.json") : [] as $c) if (($c['state'] ?? '') === 'cutting') return 'a clip is being cut from it right now';
    if (!empty($st['stream_id']) && ($st['dir'] ?? '') === basename($d)) return 'this stream is still being recorded (or being wrapped up)';
    if (!empty($convertQ[$d]['started'])) return 'it is being converted right now';
    return null;
}

/** Full path of a recording folder from channel + folder name, or null if it isn't one. */
function recording_dir($chan, $folder): ?string
{
    if (!is_string($chan) || !is_string($folder)) return null;
    if (!preg_match(STREAMER_KEY_RE, $chan) || !preg_match('/^[A-Za-z0-9_-]{1,80}$/', $folder)) return null;
    $root = realpath(REC_DIR . '/recordings');
    $d = realpath("$root/$chan/$folder");
    if (!$root || !$d || !is_dir($d) || dirname($d, 2) !== $root) return null;
    return $d;
}

if (!function_exists('mb_substr')) { function mb_substr($s, $start, $len = null, $enc = null) { return substr($s, $start, $len); } }

/** Content type of a file the player/scan page may fetch from a recording folder, or null. */
function file_type(string $name): ?string
{
    $fixed = ['video.mp4' => 'video/mp4', 'chat.txt' => 'text/plain; charset=utf-8', 'meta.json' => 'application/json',
              'transcript.json' => 'application/json', 'transcript.txt' => 'text/plain; charset=utf-8',
              'ai_summary.md' => 'text/plain; charset=utf-8', 'emotes.json' => 'application/json',
              'viewers.txt' => 'text/plain; charset=utf-8', 'bookmarks.json' => 'application/json', 'thumbnail.jpg' => 'image/jpeg', 'preview.jpg' => 'image/jpeg',
              'checkins.json' => 'application/json', 'live_clips.json' => 'application/json'];
    if (isset($fixed[$name])) return $fixed[$name];
    if (preg_match('/^subtitles(\.[a-z]{2,3}(-[A-Za-z]{2,4})?)?\.vtt$/', $name)) return 'text/vtt; charset=utf-8';
    if (preg_match('/^chat_translation\.[a-z]{2,3}(-[A-Za-z]{2,4})?\.json$/', $name)) return 'application/json';
    if (preg_match('/^clips\/[a-f0-9]{8}\.(mp4|jpg)$/', $name, $m)) return $m[1] === 'jpg' ? 'image/jpeg' : 'video/mp4';
    if (preg_match('/^audio\/part\d{3}\.(ogg|m4a)$/', $name, $m)) return $m[1] === 'ogg' ? 'audio/ogg' : 'audio/mp4';
    return null;
}

/** AI summary of a recording for the dashboard, or null. Adds its cost to $spent. */
function ai_info(string $d, float &$spent): ?array
{
    if (!is_file("$d/ai_summary.json") || !function_exists('summary_load')) return null;
    $s = summary_load($d);
    $spent += (float)($s['cost_usd'] ?? 0);
    $model = (string)($s['model'] ?? '');
    return [
        'state' => (string)($s['state'] ?? ''), 'note' => $s['note'] ?? null, 'error' => $s['error'] ?? null,
        'source' => $s['source'] ?? null, 'model' => SUMMARY_MODELS[$model]['name'] ?? ($model !== '' ? $model : null),
        'cost' => isset($s['cost_usd']) ? (float)$s['cost_usd'] : null, 'finished' => (int)($s['finished'] ?? 0),
        'pictures' => $s['pictures'] ?? null, 'notes' => $s['notes'] ?? [], 'has_text' => is_file("$d/ai_summary.md"),
    ];
}

/** The newest digest for the Home card: headline, the first lines, which streamers. */
function digest_card(string $dir, string $week): ?array
{
    $md = (string)@file_get_contents("$dir/$week.md");
    if ($md === '') return null;
    $title = preg_match('/^#{1,3}\s+(.+)$/m', $md, $m) ? trim(preg_replace('/^(weekly digest|week \d+|\d{4}-W\d\d)\s*[:·-]\s*/i', '', trim($m[1], " *"))) : '';
    $intro = '';
    foreach (preg_split('/\n\s*\n/', $md) as $p) {
        $p = trim($p);
        if ($p === '' || $p[0] === '#' || $p[0] === '*' || $p[0] === '-' || $p[0] === '|') continue;
        $intro = trim(preg_replace('/[*_`]+/', '', preg_replace('/\s+/', ' ', $p)));
        break;
    }
    $j = read_json("$dir/$week.json");
    $who = is_array($j['streamers'] ?? null) ? $j['streamers'] : [];
    if (!$who && preg_match_all('/^##\s+(.+)$/m', $md, $mm)) {   // digests from before 2.3: the streamers' sections
        foreach ($mm[1] as $h) { $h = trim($h, " *"); if (!preg_match('/^(coming up|overview|highlights?|this week)/i', $h)) $who[$h] = null; }
    }
    return ['week' => $week, 'made' => (int)filemtime("$dir/$week.md"), 'partial' => is_file("$dir/$week.partial"),
        'title' => mb_substr(mb_strtoupper(mb_substr($title, 0, 1)) . mb_substr($title, 1), 0, 140), 'intro' => mb_substr($intro, 0, 420) . (mb_strlen($intro) > 420 ? '…' : ''),
        'streams' => isset($j['streams']) ? (int)$j['streams'] : null, 'streamers' => array_slice($who, 0, 8, true)];
}

/** AI summary settings and key status for the dashboard. */
function ai_status(float $spent): array
{
    if (!function_exists('summary_settings')) return ['available' => false];
    $models = [];
    foreach (SUMMARY_MODELS as $id => $m) if (empty($m['next'])) $models[] = ['id' => $id, 'name' => $m['name']];
    $digests = [];
    foreach (array_reverse(glob(REC_DIR . '/recordings/.digests/*.md') ?: []) as $f) $digests[] = ['week' => basename($f, '.md'), 'made' => filemtime($f)];
    return ['available' => true, 'digest_latest' => $digests ? digest_card(REC_DIR . '/recordings/.digests', $digests[0]['week']) : null, 'settings' => summary_settings(REC_DIR), 'key' => summary_key_status(REC_DIR),
        'models' => $models, 'spent' => round($spent, 4), 'extras' => function_exists('ai_extras_prompt'),
        'digests' => array_slice($digests, 0, 12), 'digest_pending' => is_file(REC_DIR . '/recordings/.digests/.again'),
        'digest_last' => read_json(REC_DIR . '/recordings/.digests/.last.json') ?: null,
        'last_week' => date('o-\WW', strtotime('-7 days')), 'this_week' => date('o-\WW')];
}

/** Chapters, clips, thumbnail and questions of a recording for the dashboard, or null. */
function ai_extras_info(string $d): ?array
{
    $x = is_file("$d/ai_extras.json") ? read_json("$d/ai_extras.json") : [];
    $clips = is_file("$d/clips.json") ? read_json("$d/clips.json") : [];
    $ask = is_file("$d/ai_ask.json") ? (read_json("$d/ai_ask.json")['items'] ?? []) : [];
    $live = [];
    foreach (is_file("$d/live_clips.json") ? read_json("$d/live_clips.json") : [] as $l) {
        if (!is_array($l)) continue;
        $url = (string)($l['url'] ?? '');
        $live[] = ['id' => (string)($l['id'] ?? ''), 'at' => (int)($l['at'] ?? 0), 't' => (int)($l['t'] ?? 0), 'len' => (int)($l['len'] ?? 0), 'kind' => (string)($l['kind'] ?? ''), 'why' => (string)($l['why'] ?? ''),
            'state' => (string)($l['state'] ?? ''), 'title' => (string)($l['title'] ?? ''), 'ai' => $l['ai'] ?? null, 'error' => $l['error'] ?? null,
            'url' => preg_match('#^https://([a-z]+\.)?twitch\.tv/#', $url) ? $url : null, 'verdict' => $l['verdict'] ?? null, 'verdict_why' => $l['verdict_why'] ?? null];
    }
    if (!$x && !$clips && !$ask && !$live) return null;
    $made = [];
    foreach ($clips as $c) {
        $made[] = ['id' => (string)($c['id'] ?? ''), 'i' => (int)($c['i'] ?? -1), 'kind' => (string)($c['kind'] ?? ''), 'state' => (string)($c['state'] ?? ''),
            'title' => (string)($c['title'] ?? ''), 'error' => $c['error'] ?? null, 'youtube' => $c['youtube'] ?? null, 'upload' => (string)($c['upload'] ?? ''), 'layout' => (string)($c['layout'] ?? ''),
            'live' => (string)($c['live'] ?? ''), 'start' => (int)($c['start'] ?? 0), 'len' => (int)($c['end'] ?? 0) - (int)($c['start'] ?? 0),
            'thumb' => is_file("$d/clips/" . ($c['id'] ?? 'x') . '.jpg') ? (int)filemtime("$d/clips/{$c['id']}.jpg") : null,
            'file' => is_file("$d/clips/" . ($c['id'] ?? 'x') . '.mp4')];
    }
    return ['chapters' => $x['chapters'] ?? [], 'clips' => $x['clips'] ?? [], 'made' => $made, 'live' => $live,
        'thumbnail' => is_file("$d/thumbnail.jpg") ? (int)filemtime("$d/thumbnail.jpg") : null, 'thumbnail_note' => $x['thumbnail_note'] ?? null,
        'thumbnail_text' => $x['thumbnail']['text'] ?? null, 'questions' => count($ask)];
}

/** When a recording began: the stream's start, or - when it was switched on later in the stream - its own start. */
function recording_started(array $meta): ?string
{
    $st = (string)($meta['stream_started'] ?? '');
    $vs = (string)($meta['video_start'] ?? '');
    if ($vs !== '' && $st !== '' && strtotime(substr($vs, 0, 19)) - strtotime($st) > 300) return substr($vs, 0, 19);
    return $st !== '' ? $st : null;
}

/** Subtitle and chat-translation files of a recording: [['name' => ..., 'lang' => ..., 'kind' => 'subs'|'chat'], ...] */
function scan_outputs(string $d): array
{
    $out = [];
    $orig = (string)(read_json("$d/scan.json")['language'] ?? '');
    if (is_file("$d/subtitles.vtt")) $out[] = ['name' => 'subtitles.vtt', 'lang' => $orig, 'kind' => 'subs', 'original' => true];
    foreach (glob("$d/subtitles.*.vtt") ?: [] as $f) {
        if (preg_match('/^subtitles\.([a-z]{2,3}(?:-[A-Za-z]{2,4})?)\.vtt$/', basename($f), $m)) $out[] = ['name' => basename($f), 'lang' => $m[1], 'kind' => 'subs'];
    }
    if (is_file("$d/transcript.txt")) $out[] = ['name' => 'transcript.txt', 'lang' => '', 'kind' => 'text'];
    foreach (glob("$d/chat_translation.*.json") ?: [] as $f) {
        if (preg_match('/^chat_translation\.([a-z]{2,3}(?:-[A-Za-z]{2,4})?)\.json$/', basename($f), $m)) $out[] = ['name' => basename($f), 'lang' => $m[1], 'kind' => 'chat'];
    }
    return $out;
}

/** PC-scan state of a recording for the dashboard, or null when it was never asked/started. */
function scan_info(string $d): ?array
{
    if (!is_file("$d/scan.json")) return null;
    if (!function_exists('scan_prep_progress') && is_file(REC_DIR . '/scan.php')) require_once REC_DIR . '/scan.php';
    $s = read_json("$d/scan.json");
    $tr = is_file("$d/transcript.json") ? read_json("$d/transcript.json") : [];
    return [
        'state' => (string)($s['state'] ?? ''), 'note' => $s['note'] ?? null, 'error' => $s['error'] ?? null,
        'pieces' => (int)($s['pieces'] ?? 0), 'done' => count($tr['parts'] ?? []),
        'prep' => function_exists('scan_prep_progress') ? scan_prep_progress($d, $s) : null,
        'language' => $s['language'] ?? null, 'target' => $s['target'] ?? null,
        'segments' => (int)($s['segments'] ?? 0), 'updated' => (int)($s['updated'] ?? 0),
        'outputs' => scan_outputs($d),
    ];
}

/** Same locked read-modify-write as record.php's queue_update(). */
function dash_queue_update(string $name, callable $fn): void
{
    $f = REC_DIR . "/recordings/.{$name}_queue.json";
    if (!file_exists($f)) return;
    $h = fopen($f, 'c+');
    if (!$h) return;
    flock($h, LOCK_EX);
    $q = json_decode((string)stream_get_contents($h), true) ?: [];
    $fn($q);
    ftruncate($h, 0);
    rewind($h);
    fwrite($h, json_encode($q));
    flock($h, LOCK_UN);
    fclose($h);
}

function rrmdir(string $dir): void
{
    foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($dir, FilesystemIterator::SKIP_DOTS),
                 RecursiveIteratorIterator::CHILD_FIRST) as $f) {
        $f->isDir() && !$f->isLink() ? @rmdir($f->getPathname()) : @unlink($f->getPathname());
    }
    @rmdir($dir);
}

// Token for actions that change something: only this page (not another site) can send it.
$csrf = hash_hmac('sha256', 'recorder-dashboard-actions', $keyHash);

// ---------------------------------------------------------------- recording files (player)
// Video is sent in pieces of at most 8 MB per request: the browser simply asks for the next piece.
// One long PHP request per viewing would risk being stopped by the host (like long cron runs).
if (isset($_GET['file'])) {
    $name = $_GET['name'] ?? '';
    $d = recording_dir($_GET['ch'] ?? null, $_GET['file']);
    $type = is_string($name) ? file_type($name) : null;
    if (!$d || !$type || !is_file("$d/$name")) not_found();
    $path = "$d/$name";
    @set_time_limit(isset($_SERVER['HTTP_RANGE']) ? 120 : 0);
    while (ob_get_level()) ob_end_clean();
    $size = filesize($path);
    $start = 0;
    $end = $size - 1;
    $partial = false;
    if (isset($_SERVER['HTTP_RANGE']) && preg_match('/^bytes=(\d*)-(\d*)$/', trim($_SERVER['HTTP_RANGE']), $m)) {
        if ($m[1] === '' && $m[2] !== '') { $start = max(0, $size - (int)$m[2]); }
        else { $start = (int)$m[1]; if ($m[2] !== '') $end = min($end, (int)$m[2]); }
        if ($start >= $size || $start > $end) {
            http_response_code(416);
            header("Content-Range: bytes */$size");
            exit;
        }
        $partial = true;
    }
    if ($name === 'video.mp4' && $partial && !isset($_GET['dl'])) { // players always ask with a Range; a plain download gets it all
        $end = min($end, $start + 8 * 1048576 - 1);
    }
    // "Download to this PC" is running: a YouTube upload waits meanwhile (they'd share the host's IO limit).
    if ($name === 'video.mp4' && isset($_GET['save'])) {
        $mark = REC_DIR . '/recordings/.pc_download';
        if (!is_file($mark) || time() - (int)filemtime($mark) > 15) @touch($mark);
    }
    header('Content-Type: ' . $type);
    header('Accept-Ranges: bytes');
    header('Last-Modified: ' . gmdate('D, d M Y H:i:s', filemtime($path)) . ' GMT');
    if (isset($_GET['dl'])) {
        $fn = preg_replace('/[^A-Za-z0-9_.-]/', '_', basename(dirname($d)) . '_' . basename($d) . '_' . basename($name));
        header('Content-Disposition: attachment; filename="' . $fn . '"');
    }
    // Video may stay in the browser's cache briefly for smooth seeking; text (chat, subtitles) never.
    header($name === 'video.mp4' || strpos($name, 'clips/') === 0 ? 'Cache-Control: private, max-age=600' : 'Cache-Control: no-store');
    if ($partial) {
        http_response_code(206);
        header("Content-Range: bytes $start-$end/$size");
    }
    header('Content-Length: ' . ($end - $start + 1));
    if ($_SERVER['REQUEST_METHOD'] === 'HEAD') exit;
    $h = fopen($path, 'rb');
    fseek($h, $start);
    $left = $end - $start + 1;
    while ($left > 0 && !feof($h) && !connection_aborted()) {
        $buf = fread($h, min(262144, $left));
        if ($buf === '' || $buf === false) break;
        echo $buf;
        flush();
        $left -= strlen($buf);
    }
    fclose($h);
    exit;
}

// ---------------------------------------------------------------- search the text of all recordings
if (isset($_GET['search'])) {
    header('Content-Type: application/json; charset=utf-8');
    if (!function_exists('search_recordings')) action_fail(409, 'streamdata.php is missing in the recorder folder: upload it next to record.php.');
    $q = trim((string)($_GET['q'] ?? ''));
    if (mb_strlen($q) < 2 || mb_strlen($q) > 100) action_fail(400, 'Search for 2 to 100 characters.');
    $ch = (string)($_GET['in'] ?? '');
    if ($ch !== '' && !preg_match(STREAMER_KEY_RE, $ch)) action_fail(400, 'Unknown streamer.');
    $kinds = array_values(array_intersect(explode(',', (string)($_GET['kinds'] ?? 'chat,speech,summary,title,bookmark')), ['chat', 'speech', 'summary', 'title', 'bookmark']));
    @set_time_limit(40);
    $r = search_recordings(REC_DIR . '/recordings', $q, ['channel' => $ch, 'kinds' => $kinds ?: ['chat'], 'field' => ($_GET['by'] ?? '') === 'name' ? 'name' : 'text',
        'limit' => 300, 'seconds' => 20]);
    echo json_encode(['ok' => true] + $r, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE);
    exit;
}

// ---------------------------------------------------------------- bookmarks (player)
if (isset($_GET['bookmarks'])) {
    $in = check_action_request();
    if (!function_exists('bookmarks_update')) action_fail(409, 'streamdata.php is missing in the recorder folder: upload it next to record.php.');
    $d = recording_dir($in['channel'] ?? null, $in['folder'] ?? null);
    if (!$d) action_fail(404, 'That recording no longer exists.');
    $op = (string)($in['op'] ?? '');
    $note = trim(preg_replace('/[\x00-\x1F\x7F]+/u', ' ', (string)($in['note'] ?? '')) ?? '');
    if (mb_strlen($note) > 200) action_fail(400, 'A bookmark note is at most 200 characters.');
    $err = bookmarks_update($d, function (array &$list) use ($op, $in, $note) {
        if ($op === 'add') {
            $t = $in['t'] ?? null;
            if (!is_numeric($t) || $t < 0 || $t > 360000) return 'Bad time.';
            if (count($list) >= 500) return 'At most 500 bookmarks per recording.';
            $list[] = ['id' => bin2hex(random_bytes(6)), 't' => round((float)$t, 1), 'note' => $note, 'added' => time()];
            return null;
        }
        $id = (string)($in['id'] ?? '');
        foreach ($list as $i => $b) {
            if (($b['id'] ?? '') !== $id) continue;
            if ($op === 'delete') { unset($list[$i]); return null; }
            if ($op === 'edit') { $list[$i]['note'] = $note; return null; }
            return 'Unknown action.';
        }
        return 'That bookmark no longer exists.';
    });
    if ($err !== null) action_fail(409, $err);
    echo json_encode(['ok' => true, 'list' => bookmarks_load($d)], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

// ---------------------------------------------------------------- text view: summary, spoken words and chat (also without video)
if (isset($_GET['text'])) {
    $d = recording_dir($_GET['ch'] ?? null, $_GET['text']);
    $page = @file_get_contents(__DIR__ . '/text.html');
    if (!$d) not_found();
    if ($page === false) {
        header('Content-Type: text/plain; charset=utf-8');
        echo 'text.html is missing: upload it next to this index.php.';
        exit;
    }
    $self = strtok($_SERVER['REQUEST_URI'], '?');
    $base = $self . '?ch=' . rawurlencode($_GET['ch']) . '&file=' . rawurlencode($_GET['text']) . '&name=';
    $meta = read_json("$d/meta.json");
    $f = function (string $n) use ($d, $base) { return is_file("$d/$n") ? $base . $n : null; };
    $src = [
        'channel' => (string)$_GET['ch'], 'folder' => basename($d),
        'platform' => function_exists('platform_parse') ? (platform_parse((string)$_GET['ch']) ?? null) : null,
        'meta' => $meta,
        'chat' => $f('chat.txt'), 'transcript' => $f('transcript.json'), 'summary' => $f('ai_summary.md'),
        'viewers' => $f('viewers.txt'), 'emotes' => $f('emotes.json'),
        'bookmarks' => function_exists('bookmarks_load') ? bookmarks_load($d) : [],
        'play' => is_file("$d/video.mp4") ? $self . '?ch=' . rawurlencode($_GET['ch']) . '&play=' . rawurlencode($_GET['text']) : null,
        'dashboard' => $self,
        'me' => (string)(read_json(REC_DIR . '/secret/token_status.json')['login'] ?? ''),
        'checkins' => $f('checkins.json'),
        // Questions to Claude about this recording (needs the API key; answered by the next cron run).
        'ask' => is_file(REC_DIR . '/ai.php') ? ['api' => $self . '?aiextra=1', 'token' => $csrf, 'key' => is_file(REC_DIR . '/secret/anthropic.enc'),
            'items' => read_json("$d/ai_ask.json")['items'] ?? []] : null,
    ];
    header(player_csp($GLOBALS['nonce']));
    header('Content-Type: text/html; charset=utf-8');
    $inject = '<script>window.TEXT_SOURCE = ' . json_encode($src, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE) . ';</script>';
    $page = preg_replace('#</head>#', '<link rel="icon" type="image/png" href="' . FAVICON . '">' . "\n</head>", $page, 1);
    $pos = strpos($page, '<script>');
    echo with_nonce($pos === false ? $page : substr($page, 0, $pos) . $inject . substr($page, $pos));
    exit;
}

// ---------------------------------------------------------------- player page
if (isset($_GET['play'])) {
    $d = recording_dir($_GET['ch'] ?? null, $_GET['play']);
    $player = @file_get_contents(__DIR__ . '/player.html');
    if (!$d || !is_file("$d/video.mp4")) not_found();
    if ($player === false) {
        header('Content-Type: text/plain; charset=utf-8');
        echo 'player.html is missing: upload it next to this index.php (same file as pc-tools/player/player.html).';
        exit;
    }
    $base = strtok($_SERVER['REQUEST_URI'], '?') . '?ch=' . rawurlencode($_GET['ch']) . '&file=' . rawurlencode($_GET['play']) . '&name=';
    $src = [
        'video' => $base . 'video.mp4',
        'chat'  => is_file("$d/chat.txt") ? $base . 'chat.txt' : null,
        'meta'  => is_file("$d/meta.json") ? $base . 'meta.json' : null,
        'name'  => basename($d),
        'size'  => filesize("$d/video.mp4"),
        'channel' => (string)$_GET['ch'],
        'title' => (string)(read_json("$d/meta.json")['title'] ?? ''),
        'me'    => (string)(read_json(REC_DIR . '/secret/token_status.json')['login'] ?? ''), // your Twitch name, highlighted in chat
        'dl_limit_mb' => DOWNLOAD_LIMIT_MB === 'auto' ? round(0.8 * (float)IO_LIMIT_MB, 1) : (float)DOWNLOAD_LIMIT_MB,
        // From the PC scan: subtitles (original + translations) and translated chat.
        'extras' => array_map(function ($o) use ($base) { return $o + ['url' => $base . rawurlencode($o['name'])]; }, scan_outputs($d)),
        'emotes' => is_file("$d/emotes.json") ? $base . 'emotes.json' : null,
        'viewers' => is_file("$d/viewers.txt") ? $base . 'viewers.txt' : null,
        // Bookmarks are kept on the server, next to the recording.
        'bookmarks' => function_exists('bookmarks_load') ? ['list' => bookmarks_load($d), 'api' => strtok($_SERVER['REQUEST_URI'], '?') . '?bookmarks=1', 'token' => $csrf] : null,
        'text_url' => strtok($_SERVER['REQUEST_URI'], '?') . '?ch=' . rawurlencode($_GET['ch']) . '&text=' . rawurlencode($_GET['play']),
    ];
    header(player_csp($GLOBALS['nonce']));
    $inject = '<script>window.PLAYER_SOURCE = ' . json_encode($src, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_SLASHES) . ';</script>';
    $pos = strpos($player, '<script>');
    header('Content-Type: text/html; charset=utf-8');
    $player = preg_replace('#</head>#', '<link rel="icon" type="image/png" href="' . FAVICON . '">' . "\n</head>", $player, 1);
    $pos = strpos($player, '<script>');
    echo with_nonce($pos === false ? $player : substr($player, 0, $pos) . $inject . substr($player, $pos));
    exit;
}

// ---------------------------------------------------------------- PC scan page
// Runs on your PC, in the browser: downloads the sound pieces, recognises speech, translates, and sends
// the text back via ?scanapi. Models come from Hugging Face (cached by the browser after the first time).
/** The scan page's own key: works only for that recording's scan steps, for 24 hours (not the dashboard's action token). */
function scan_key(string $ch, string $folder, ?int $exp = null): string
{
    $exp = $exp ?? time() + 86400;
    return $exp . '.' . hash_hmac('sha256', "scan|$ch|$folder|$exp", $GLOBALS['keyHash']);
}
function scan_key_valid($key, string $ch, string $folder): bool
{
    if (!is_string($key) || !preg_match('/^(\d{9,12})\.[a-f0-9]{64}$/', $key, $m) || (int)$m[1] < time()) return false;
    return hash_equals(scan_key($ch, $folder, (int)$m[1]), $key);
}

// ---------------------------------------------------------------- speech library files (pinned copy, see scan.php)
if (isset($_GET['lib'])) {
    if (!is_file(REC_DIR . '/scan.php')) not_found();
    require_once REC_DIR . '/scan.php';
    $m = speech_lib_manifest(REC_DIR);
    $name = (string)$_GET['lib'];
    if (!$m || !isset($m['files'][$name]) || !preg_match('/^[\w.-]+\.(js|mjs|wasm)$/', $name, $x)) not_found();
    $path = speech_lib_dir(REC_DIR) . "/$name";
    header('Content-Type: ' . ($x[1] === 'wasm' ? 'application/wasm' : 'text/javascript; charset=utf-8'));
    header('Cache-Control: private, max-age=604800, immutable');
    header('Content-Length: ' . filesize($path));
    @set_time_limit(120);
    while (ob_get_level()) ob_end_clean();
    readfile($path);
    exit;
}

// ---------------------------------------------------------------- PC scan page
// Runs on your PC, in the browser: downloads the sound pieces, recognises speech, translates, and sends
// the text back via ?scanapi. The speech library comes from this server (a pinned copy); only the
// speech models come from Hugging Face (data, cached by the browser after the first time).
if (isset($_GET['scan'])) {
    $d = recording_dir($_GET['ch'] ?? null, $_GET['scan']);
    if (!$d) not_found();
    $page = @file_get_contents(__DIR__ . '/scan.html');
    if ($page === false) {
        header('Content-Type: text/plain; charset=utf-8');
        echo 'scan.html is missing: upload it next to this index.php.';
        exit;
    }
    $lib = null;
    if (is_file(REC_DIR . '/scan.php')) {
        require_once REC_DIR . '/scan.php';
        $lib = speech_lib_manifest(REC_DIR);
        if (!$lib) speech_lib_request(REC_DIR); // the next cron run downloads it (once)
    }
    $meta = read_json("$d/meta.json");
    $self = strtok($_SERVER['REQUEST_URI'], '?');
    $ch = (string)$_GET['ch'];
    $src = [
        'channel' => $ch, 'folder' => basename($d),
        'title' => (string)($meta['title'] ?? ''), 'started' => (string)recording_started($meta),
        'seconds' => (float)($meta['recorded_seconds'] ?? 0),
        'api' => $self . '?scanapi=1',
        'files' => $self . '?ch=' . rawurlencode($ch) . '&file=' . rawurlencode(basename($d)) . '&name=',
        'player' => is_file("$d/video.mp4") ? $self . '?ch=' . rawurlencode($ch) . '&play=' . rawurlencode(basename($d)) : null,
        'key' => scan_key($ch, basename($d)),
        'has_chat' => is_file("$d/chat.txt"),
        'lib' => $lib ? $self . '?lib=' : null, // null = the server is still downloading it
        // AI summary: the page can write one with Chrome's built-in AI (free); "summary_only" = only that step.
        'summary' => is_file(REC_DIR . '/summary.php') ? [
            'server' => is_file(REC_DIR . '/secret/anthropic.enc') || is_file(REC_DIR . '/secret/anthropic_setup.txt'),
            'only' => isset($_GET['summary']),
            'has_transcript' => is_file("$d/transcript.json"),
        ] : null,
    ];
    // Import map: the browser refuses a library file whose checksum differs from the one recorded at download.
    $importMap = '';
    if ($lib) {
        $integrity = [];
        foreach ($lib['files'] as $name => $f) {
            if (preg_match('/\.(m?js)$/', $name)) $integrity[$self . '?lib=' . $name] = 'sha256-' . $f['sha256'];
        }
        $importMap = '<script type="importmap">' . json_encode(['imports' => (object)[], 'integrity' => $integrity], JSON_UNESCAPED_SLASHES | JSON_HEX_TAG) . '</script>';
    }
    header("Content-Security-Policy: default-src 'none'; script-src 'nonce-{$GLOBALS['nonce']}' 'strict-dynamic' 'wasm-unsafe-eval'; "
        . "style-src 'unsafe-inline'; connect-src 'self' https://huggingface.co https://*.huggingface.co https://*.hf.co; "
        . "media-src 'self' blob: data:; img-src data:; worker-src 'self' blob:; base-uri 'none'; form-action 'none'; frame-ancestors 'none'");
    header('Content-Type: text/html; charset=utf-8');
    $inject = $importMap . '<script>window.SCAN_SOURCE = ' . json_encode($src, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) . ';</script>';
    $page = preg_replace('#</head>#', '<link rel="icon" type="image/png" href="' . FAVICON . '">' . "\n</head>", $page, 1);
    $pos = strpos($page, '<script');
    echo with_nonce($pos === false ? $page : substr($page, 0, $pos) . $inject . substr($page, $pos));
    exit;
}

// ---------------------------------------------------------------- PC scan actions
if (isset($_GET['scanapi'])) {
    // From the dashboard: its action token. From the scan page: the scan-only key for that one recording.
    header('Content-Type: application/json; charset=utf-8');
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') action_fail(405, 'POST only');
    $origin = $_SERVER['HTTP_ORIGIN'] ?? '';
    if ($origin !== '' && parse_url($origin, PHP_URL_HOST) !== parse_url('//' . ($_SERVER['HTTP_HOST'] ?? ''), PHP_URL_HOST)) action_fail(403, 'Wrong origin');
    $in = json_decode((string)file_get_contents('php://input'), true) ?: [];
    $viaDash = hash_equals($csrf, (string)($_SERVER['HTTP_X_DASHBOARD_TOKEN'] ?? ''));
    if (!$viaDash && !scan_key_valid($_SERVER['HTTP_X_SCAN_KEY'] ?? null, (string)($in['channel'] ?? ''), (string)($in['folder'] ?? ''))) {
        action_fail(403, 'This scan page has expired - open it again from the dashboard.');
    }
    if (!is_file(REC_DIR . '/scan.php')) action_fail(409, 'scan.php is missing in the recorder folder: upload it next to record.php.');
    require_once REC_DIR . '/scan.php';
    $op = (string)($in['op'] ?? '');
    $d = recording_dir($in['channel'] ?? null, $in['folder'] ?? null);
    if (!$d) action_fail(404, 'That recording no longer exists.');
    $chanDir = dirname($d);
    $logLine = function (string $msg) use ($chanDir) {
        @file_put_contents("$chanDir/recorder.log", '[' . date('Y-m-d H:i:s') . "] $msg\n", FILE_APPEND | LOCK_EX);
    };
    $lang = function ($v) { $v = (string)$v; return preg_match('/^[a-z]{2,3}(-[A-Za-z]{2,4})?$/', $v) ? $v : ''; };
    $state = (string)(scan_load($d)['state'] ?? '');
    $active = in_array($state, ['requested', 'preparing', 'ready', 'scanning'], true);

    if ($op === 'status') {
        $s = scan_load($d);
        $tr = is_file("$d/transcript.json") ? read_json("$d/transcript.json") : [];
        $libOk = (bool)speech_lib_manifest(REC_DIR);
        if (!$libOk && !empty($in['want_lib'])) speech_lib_request(REC_DIR);
        echo json_encode(['ok' => true, 'scan' => $s, 'pieces' => scan_audio_parts($d), 'prep' => scan_prep_progress($d, $s), 'now' => time(), 'lib' => $libOk,
            'transcript' => ['parts' => $tr['parts'] ?? (object)[], 'language' => $tr['language'] ?? null,
                'target' => $tr['target'] ?? null, 'model' => $tr['model'] ?? null],
            'outputs' => scan_outputs($d)], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        exit;
    }
    if ($op === 'request') {
        $st = read_json("$chanDir/state.json");
        if (!empty($st['stream_id']) && ($st['dir'] ?? '') === basename($d)) action_fail(409, 'This stream is still being recorded.');
        if (!is_file("$d/video.mp4") && !is_file("$d/video.ts") && !glob("$d/parts/*.ts")) action_fail(409, 'This recording has no video.');
        if (!$active) {
            $ready = scan_audio_parts($d) && trim((string)@file_get_contents("$d/audio/.exit")) === '0';
            scan_update($d, function (array &$s) use ($ready) {
                $keep = array_intersect_key($s, array_flip(['asked']));
                $s = $keep + ['state' => $ready ? 'ready' : 'requested', 'requested' => time(), 'updated' => time()];
            });
            $logLine('PC scan requested via the dashboard: ' . basename($d) . ($ready ? ' (sound already prepared)' : ' (the server prepares the sound next run)'));
        }
        echo json_encode(['ok' => true]);
        exit;
    }
    if ($op === 'skip' || $op === 'cancel') {
        if ($op === 'skip' && $state !== 'ask') action_fail(409, 'Nothing to skip.');
        if ($op === 'cancel' && !$active) action_fail(409, 'No scan is running.');
        scan_update($d, function (array &$s) use ($op) { $s['state'] = $op === 'skip' ? 'skipped' : 'cancelled'; $s['updated'] = time(); });
        $logLine('PC scan ' . ($op === 'skip' ? 'skipped' : 'cancelled') . ' via the dashboard: ' . basename($d) . ' - a YouTube upload goes ahead without it');
        echo json_encode(['ok' => true]);
        exit;
    }
    if ($op === 'fail') {
        if ($active) {
            $why = mb_substr(trim((string)($in['error'] ?? 'unknown problem')), 0, 300);
            scan_update($d, function (array &$s) use ($why) { $s['state'] = 'failed'; $s['error'] = $why; $s['updated'] = time(); });
            $logLine('PC scan failed on the PC for ' . basename($d) . ": $why");
        }
        echo json_encode(['ok' => true]);
        exit;
    }
    if ($op === 'save') {
        // One sound piece done: its subtitle lines [[start, end, text, translation?], ...] (times in the video).
        if (!in_array($state, ['ready', 'scanning', 'done'], true)) action_fail(409, 'This scan was cancelled or not started.');
        $part = (int)($in['part'] ?? -1);
        $segs = $in['segments'] ?? null;
        if ($part < 0 || $part > 999 || !is_array($segs) || count($segs) > 5000) action_fail(400, 'Bad data.');
        $clean = [];
        foreach ($segs as $g) {
            if (!is_array($g) || !is_numeric($g[0] ?? null) || !is_numeric($g[1] ?? null)) continue;
            $t = mb_substr(trim((string)($g[2] ?? '')), 0, 500);
            if ($t === '') continue;
            $row = [round((float)$g[0], 2), round((float)$g[1], 2), $t];
            if (isset($g[3]) && trim((string)$g[3]) !== '') $row[] = mb_substr(trim((string)$g[3]), 0, 700);
            $clean[] = $row;
        }
        $f = "$d/transcript.json";
        $h = fopen($f, 'c+');
        flock($h, LOCK_EX);
        $tr = json_decode((string)stream_get_contents($h), true) ?: [];
        $tr['parts'] = $tr['parts'] ?? [];
        $tr['parts'][(string)$part] = $clean;
        foreach (['language', 'target', 'model'] as $k) if (isset($in[$k])) $tr[$k] = $k === 'model' ? preg_replace('/[^A-Za-z0-9_.\/-]/', '', (string)$in[$k]) : $lang($in[$k]);
        ksort($tr['parts'], SORT_NUMERIC);
        $tr['segments'] = array_merge(...array_values($tr['parts']) ?: [[]]);
        $tr['updated'] = time();
        ftruncate($h, 0); rewind($h);
        fwrite($h, json_encode($tr, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
        flock($h, LOCK_UN); fclose($h);
        if ($state !== 'done') scan_update($d, function (array &$s) { $s['state'] = 'scanning'; $s['updated'] = time(); });
        echo json_encode(['ok' => true, 'parts' => count($tr['parts'])]);
        exit;
    }
    if ($op === 'chat') {
        // Translated chat: {original message text: translation}, for the player's "Translated" switch.
        $target = $lang($in['target'] ?? '');
        $map = $in['map'] ?? null;
        if ($target === '' || !is_array($map) || count($map) > 200000) action_fail(400, 'Bad data.');
        $clean = [];
        foreach ($map as $k => $v) {
            if (!is_string($k) || !is_string($v) || $v === '' || $v === $k) continue;
            $clean[mb_substr($k, 0, 600)] = mb_substr($v, 0, 900);
        }
        $stats = [];
        foreach (['summary', 'failed', 'missing'] as $k) if (isset($in['stats'][$k]) && is_string($in['stats'][$k])) $stats[$k] = mb_substr($in['stats'][$k], 0, 600);
        if ($stats) $stats['at'] = time();
        $json = json_encode(['target' => $target, 'map' => (object)$clean] + ($stats ? ['stats' => $stats] : []), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        if (strlen($json) > 20 * 1048576) action_fail(413, 'Translated chat is too large.');
        file_put_contents("$d/chat_translation.$target.json", $json, LOCK_EX);
        echo json_encode(['ok' => true, 'count' => count($clean)]);
        exit;
    }
    if ($op === 'text') {
        // Readable version: what the streamer said and the chat, in order, with translations.
        $text = (string)($in['text'] ?? '');
        if ($text === '' || strlen($text) > 30 * 1048576) action_fail(400, 'Bad data.');
        file_put_contents("$d/transcript.txt", $text, LOCK_EX);
        echo json_encode(['ok' => true]);
        exit;
    }
    if ($op === 'summary') {
        // Summary written on the PC with Chrome's built-in AI (when no API key is set, or by choice).
        if (!is_file(REC_DIR . '/summary.php')) action_fail(409, 'summary.php is missing in the recorder folder.');
        require_once REC_DIR . '/summary.php';
        $text = str_replace("\r", '', (string)($in['text'] ?? ''));
        if (trim($text) === '' || strlen($text) > 300000) action_fail(400, 'Bad data.');
        if (in_array((string)(summary_load($d)['state'] ?? ''), SUMMARY_ACTIVE, true)) action_fail(409, 'Claude is making a summary of this stream right now.');
        file_put_contents("$d/ai_summary.md", rtrim($text) . "\n", LOCK_EX);
        summary_update($d, function (array &$s) {
            $s = ['state' => 'done', 'source' => 'chrome', 'model' => 'chrome-built-in', 'finished' => time(), 'updated' => time(), 'cost_usd' => 0];
        });
        $logLine('AI summary written on the PC (Chrome\'s built-in AI) for ' . basename($d));
        echo json_encode(['ok' => true]);
        exit;
    }
    if ($op === 'finish') {
        if (!in_array($state, ['ready', 'scanning', 'done'], true)) action_fail(409, 'This scan was cancelled or not started.');
        $tr = read_json("$d/transcript.json");
        $segs = $tr['segments'] ?? [];
        file_put_contents("$d/subtitles.vtt", scan_vtt($segs, 2));
        $target = (string)($tr['target'] ?? '');
        $translated = 0;
        foreach ($segs as $g) if (isset($g[3])) $translated++;
        if ($target !== '' && $translated) file_put_contents("$d/subtitles.$target.vtt", scan_vtt($segs, 3));
        scan_update($d, function (array &$s) use ($tr, $segs, $translated) {
            $s['state'] = 'done'; $s['updated'] = time(); $s['finished'] = time(); $s['moments_pending'] = true;
            $s['segments'] = count($segs); $s['language'] = $tr['language'] ?? null; $s['target'] = $translated ? ($tr['target'] ?? null) : null;
            unset($s['error'], $s['note']);
        });
        // The sound pieces were only needed for the scan.
        foreach (glob("$d/audio/{*,.*}", GLOB_BRACE) ?: [] as $f) if (is_file($f)) @unlink($f);
        @rmdir("$d/audio");
        $logLine(sprintf('PC scan finished for %s: %d subtitle lines%s', basename($d), count($segs),
            $translated ? ", translated to $target" : '') . ' - moments are updated at the next cron run');
        echo json_encode(['ok' => true]);
        exit;
    }
    action_fail(400, 'Unknown action.');
}

// ---------------------------------------------------------------- full log of a streamer (or the system log)
if (isset($_GET['log'])) {
    $ch = (string)$_GET['log'];
    if ($ch === '_system') $f = REC_DIR . '/recordings/.system.log';
    elseif (preg_match(STREAMER_KEY_RE, $ch)) $f = REC_DIR . "/recordings/$ch/recorder.log";
    else not_found();
    if (!empty($_GET['old'])) $f .= '.1'; // the part before the last rotation
    if (!is_file($f)) not_found();
    $quiet = !empty($_GET['quiet']); // leave out the routine "offline" / "run skipped" lines
    header('Content-Type: text/plain; charset=utf-8');
    if (isset($_GET['dl'])) header('Content-Disposition: attachment; filename="' . ($ch === '_system' ? 'system' : $ch) . '-recorder' . (!empty($_GET['old']) ? '-older' : '') . '.log"');
    @set_time_limit(60);
    while (ob_get_level()) ob_end_clean();
    $h = fopen($f, 'rb');
    while (($l = fgets($h)) !== false) {
        if ($quiet && (strpos($l, 'channel is offline, nothing to record') !== false || strpos($l, 'Run skipped') !== false)) continue;
        echo $l;
    }
    fclose($h);
    exit;
}

// ---------------------------------------------------------------- load log (one line a minute: average, highest, what ran)
if (isset($_GET['loadlog'])) {
    $f = REC_DIR . '/recordings/.load_log.csv';
    if (!is_file($f)) not_found();
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="load-log.csv"');
    while (ob_get_level()) ob_end_clean();
    readfile($f);
    exit;
}

// ---------------------------------------------------------------- IO history (graph)
if (isset($_GET['io'])) {
    header('Content-Type: application/json; charset=utf-8');
    $h = read_json(REC_DIR . '/recordings/.io_history.json');
    $rows = [];
    foreach ($h as $t => $v) $rows[] = [(int)$t, (int)$v[2], (int)$v[3], (int)$v[4]]; // minute, convert, record, other (bytes)
    usort($rows, function ($a, $b) { return $a[0] <=> $b[0]; });
    echo json_encode(['log' => function_exists('load_log_summary') ? load_log_summary(REC_DIR . '/recordings/.load_log.csv', time() - 86400) : null, 'now' => time(), 'limit_mb' => function_exists('load_limit') ? (load_limit(REC_DIR) ?: IO_LIMIT_MB) : IO_LIMIT_MB, 'rows' => $rows]);
    exit;
}

/** Locked read-modify-write of channels.json, written atomically (record.php does the same). */
function channels_update(callable $fn): void
{
    $f = REC_DIR . '/channels.json';
    $lk = fopen("$f.lock", 'c');
    if (!$lk) throw new RuntimeException('cannot open channels.json.lock');
    flock($lk, LOCK_EX);
    $list = json_decode((string)@file_get_contents($f), true);
    if (!is_array($list)) $list = [];
    $fn($list);
    if (file_put_contents("$f.tmp", json_encode($list, JSON_PRETTY_PRINT)) === false || !rename("$f.tmp", $f)) {
        flock($lk, LOCK_UN);
        throw new RuntimeException('could not save channels.json (file permissions?)');
    }
    flock($lk, LOCK_UN);
    fclose($lk);
}

/** Is the recorder folder inside this website's folder (where its files might be downloadable)? */
function recorder_in_webroot(): bool
{
    $root = realpath((string)($_SERVER['DOCUMENT_ROOT'] ?? ''));
    $rec = realpath(REC_DIR);
    if (!$root || !$rec) return false;
    return strpos(rtrim($rec, '/') . '/', rtrim($root, '/') . '/') === 0;
}

function check_action_request(): array
{
    header('Content-Type: application/json; charset=utf-8');
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') action_fail(405, 'POST only');
    if (!hash_equals($GLOBALS['csrf'], (string)($_SERVER['HTTP_X_DASHBOARD_TOKEN'] ?? ''))) action_fail(403, 'Reload the page and try again.');
    $origin = $_SERVER['HTTP_ORIGIN'] ?? '';
    if ($origin !== '' && parse_url($origin, PHP_URL_HOST) !== parse_url('//' . ($_SERVER['HTTP_HOST'] ?? ''), PHP_URL_HOST)) action_fail(403, 'Wrong origin');
    return json_decode((string)file_get_contents('php://input'), true) ?: [];
}
function action_fail(int $code, string $msg): void
{
    http_response_code($code);
    echo json_encode(['ok' => false, 'error' => $msg]);
    exit;
}

// ---------------------------------------------------------------- log out (this browser, or everywhere)
if (isset($_GET['logout'])) {
    $in = check_action_request();
    if (($in['op'] ?? '') === 'all') {
        $gen = session_gen() + 1;
        @file_put_contents($GLOBALS['sessFile'], json_encode(['gen' => $gen, 'changed' => time()]), LOCK_EX);
        @chmod($GLOBALS['sessFile'], 0600);
        @file_put_contents(REC_DIR . '/recordings/.system.log', '[' . date('Y-m-d H:i:s') . "] Dashboard: logged out everywhere (all logins ended)\n", FILE_APPEND | LOCK_EX);
    }
    session_set('', 1);
    echo json_encode(['ok' => true]);
    exit;
}

// ---------------------------------------------------------------- delete the plain-text key copy
if (isset($_GET['keyfile'])) {
    $in = check_action_request();
    $txt = REC_DIR . '/secret/dashboard_key.txt';
    if (!is_file(REC_DIR . '/secret/dashboard_key.hash')) action_fail(409, 'The key\'s hash file is missing - keep the plain copy for now.');
    if (is_file($txt)) {
        @file_put_contents($txt, str_repeat('x', (int)filesize($txt)));
        @unlink($txt);
    }
    if (is_file($txt)) action_fail(500, 'Could not delete secret/dashboard_key.txt - delete it by hand.');
    @file_put_contents(REC_DIR . '/recordings/.system.log', '[' . date('Y-m-d H:i:s') . "] Dashboard: plain-text key copy deleted (only its hash remains)\n", FILE_APPEND | LOCK_EX);
    echo json_encode(['ok' => true]);
    exit;
}

// ---------------------------------------------------------------- AI summary: settings, API key, make / delete
if (isset($_GET['aisummary'])) {
    $in = check_action_request();
    if (!is_file(REC_DIR . '/summary.php')) action_fail(409, 'summary.php is missing in the recorder folder: upload it next to record.php.');
    require_once REC_DIR . '/summary.php';
    $op = (string)($in['op'] ?? '');
    $sec = REC_DIR . '/secret';
    $sysLog = function (string $m) { @file_put_contents(REC_DIR . '/recordings/.system.log', '[' . date('Y-m-d H:i:s') . "] Dashboard: $m\n", FILE_APPEND | LOCK_EX); };
    if ($op === 'settings') {
        $cur = summary_settings(REC_DIR);
        foreach (['auto', 'pictures', 'chapters', 'thumbnail', 'digest'] as $k) if (array_key_exists($k, $in)) $cur[$k] = (bool)$in[$k];
        if (array_key_exists('checkins', $in)) {
            if (!in_array($in['checkins'], ['always', 'watching', 'off'], true)) action_fail(400, 'Unknown check-in setting.');
            $cur['checkins'] = $in['checkins'];
        }
        if (isset($in['model'])) {
            if (!isset(SUMMARY_MODELS[(string)$in['model']])) action_fail(400, 'Unknown model.');
            $cur['model'] = (string)$in['model'];
        }
        file_put_contents(REC_DIR . '/summary_settings.json', json_encode($cur), LOCK_EX);
        echo json_encode(['ok' => true]);
        exit;
    }
    if ($op === 'key') {
        // The dashboard can't encrypt (only the cron job has REC_KEY): it leaves the key for the next cron run,
        // which encrypts it into secret/anthropic.enc and deletes this file - like the Twitch token.
        $k = trim((string)($in['key'] ?? ''));
        if (!preg_match('/^sk-ant-[A-Za-z0-9_-]{20,300}$/', $k)) action_fail(400, 'That doesn\'t look like an Anthropic API key - it starts with sk-ant-.');
        if (!is_dir($sec)) action_fail(409, 'The secret/ folder is missing - has the recorder run yet?');
        $tmp = "$sec/anthropic_setup.txt.tmp";
        if (file_put_contents($tmp, $k) === false) action_fail(500, 'Could not save the key.');
        @chmod($tmp, 0600);
        rename($tmp, "$sec/anthropic_setup.txt");
        @unlink("$sec/anthropic_status.json");
        $sysLog('Anthropic API key entered - the next cron run stores it encrypted');
        echo json_encode(['ok' => true]);
        exit;
    }
    if ($op === 'key_remove') {
        foreach (['anthropic_setup.txt', 'anthropic.enc', 'anthropic_status.json'] as $f) {
            if (is_file("$sec/$f")) { @file_put_contents("$sec/$f", str_repeat('x', (int)filesize("$sec/$f"))); @unlink("$sec/$f"); }
        }
        $sysLog('Anthropic API key removed');
        echo json_encode(['ok' => true]);
        exit;
    }
    $d = recording_dir($in['channel'] ?? null, $in['folder'] ?? null);
    if (!$d) action_fail(404, 'That recording no longer exists.');
    $chanLog = function (string $m) use ($d) { @file_put_contents(dirname($d) . '/recorder.log', '[' . date('Y-m-d H:i:s') . "] $m\n", FILE_APPEND | LOCK_EX); };
    $state = (string)(summary_load($d)['state'] ?? '');
    if ($op === 'queue') {
        if (!is_file("$sec/anthropic.enc") && !is_file("$sec/anthropic_setup.txt")) action_fail(409, 'No API key yet - set one in the AI summary card, or use "Summarize on this PC".');
        if (in_array($state, SUMMARY_ACTIVE, true)) action_fail(409, 'A summary of this stream is already being made.');
        $st = read_json(dirname($d) . '/state.json');
        if (!empty($st['stream_id']) && ($st['dir'] ?? '') === basename($d)) action_fail(409, 'This stream is still being recorded - the summary can be made when it has ended.');
        summary_queue($d, 'from the dashboard');
        $chanLog('AI summary requested via the dashboard: ' . basename($d) . ' - made by the next cron runs');
        echo json_encode(['ok' => true]);
        exit;
    }
    if ($op === 'cancel') {
        if (!in_array($state, SUMMARY_ACTIVE, true)) action_fail(409, 'No summary is being made.');
        summary_update($d, function (array &$s) { $s['state'] = 'cancelled'; $s['updated'] = time(); unset($s['note']); });
        $chanLog('AI summary cancelled via the dashboard: ' . basename($d));
        echo json_encode(['ok' => true]);
        exit;
    }
    if ($op === 'delete') {
        if (in_array($state, SUMMARY_ACTIVE, true)) action_fail(409, 'Cancel the summary that is being made first.');
        @unlink("$d/ai_summary.md");
        @unlink("$d/ai_summary.json");
        echo json_encode(['ok' => true]);
        exit;
    }
    action_fail(400, 'Unknown action.');
}

// ---------------------------------------------------------------- more from Claude: clips, questions, digest
if (isset($_GET['aiextra'])) {
    $in = check_action_request();
    if (!is_file(REC_DIR . '/summary.php') || !is_file(REC_DIR . '/ai.php')) action_fail(409, 'ai.php or summary.php is missing in the recorder folder: upload them next to record.php.');
    require_once REC_DIR . '/summary.php';
    require_once REC_DIR . '/ai.php';
    $op = (string)($in['op'] ?? '');
    $rec = REC_DIR . '/recordings';
    if ($op === 'digest_read') {
        $w = (string)($in['week'] ?? '');
        if (!preg_match('/^\d{4}-W\d\d$/', $w) || !is_file("$rec/.digests/$w.md")) action_fail(404, 'No digest for that week.');
        echo json_encode(['ok' => true, 'text' => (string)file_get_contents("$rec/.digests/$w.md")], JSON_UNESCAPED_UNICODE);
        exit;
    }
    if ($op === 'digest_now') {
        if (!is_file(REC_DIR . '/secret/anthropic.enc')) action_fail(409, 'Needs an API key (AI summary card).');
        $w = (string)($in['week'] ?? date('o-\WW', strtotime('-7 days')));
        if (!preg_match('/^\d{4}-W\d\d$/', $w)) action_fail(400, 'Bad week.');
        @mkdir("$rec/.digests", 0755, true);
        @unlink("$rec/.digests/$w.none");
        file_put_contents("$rec/.digests/.again", $w);
        echo json_encode(['ok' => true]);
        exit;
    }
    $d = recording_dir($in['channel'] ?? null, $in['folder'] ?? null);
    if (!$d) action_fail(404, 'That recording no longer exists.');
    $chanLog = function (string $m) use ($d) { @file_put_contents(dirname($d) . '/recorder.log', '[' . date('Y-m-d H:i:s') . "] $m\n", FILE_APPEND | LOCK_EX); };
    if ($op === 'clip') {
        $kind = ($in['kind'] ?? '') === 'short' ? 'short' : 'clip';
        $acct = (string)($in['upload'] ?? '');
        $accounts = array_map(function ($f) { return substr(basename($f, '.enc'), 8); }, glob(REC_DIR . '/secret/youtube_*.enc') ?: []);
        if ($acct !== '' && !in_array($acct, $accounts, true)) action_fail(400, 'No YouTube account with that name is set up.');
        $live = (string)($in['live'] ?? '');
        if ($live !== '' && !preg_match('/^[a-f0-9]{8}$/', $live)) action_fail(400, 'Bad clip.');
        $err = clip_request($d, (int)($in['index'] ?? -1), $kind, $acct, ($in['layout'] ?? '') === 'facecam' ? 'facecam' : 'center', (string)($in['title'] ?? ''), $live);
        if ($err !== null) action_fail(409, $err);
        $chanLog(($kind === 'short' ? 'Short' : 'Clip') . ' requested via the dashboard: ' . basename($d) . ($acct !== '' ? " (then to YouTube: $acct)" : '') . ' - cut by the next cron runs when nothing is recording');
        echo json_encode(['ok' => true]);
        exit;
    }
    if ($op === 'clip_change') {   // another title, and/or "Upload" for a clip that is already made
        $id = (string)($in['id'] ?? '');
        if (!preg_match('/^[a-f0-9]{8}$/', $id)) action_fail(400, 'Bad clip.');
        $acct = array_key_exists('upload', $in) ? (string)$in['upload'] : null;
        if ($acct !== null && $acct !== '' && !is_file(REC_DIR . '/secret/youtube_' . basename($acct) . '.enc')) action_fail(400, 'No YouTube account with that name is set up.');
        $err = clip_change($d, $id, (string)($in['title'] ?? ''), $acct);
        if ($err !== null) action_fail(409, $err);
        echo json_encode(['ok' => true]);
        exit;
    }
    if ($op === 'clip_now') {
        $st = read_json(dirname($d) . '/state.json');
        if (empty($st['stream_id']) || ($st['dir'] ?? '') !== basename($d) || time() - (int)($st['heartbeat'] ?? 0) > 90) action_fail(409, 'This stream is not live anymore.');
        if (!is_file(REC_DIR . '/secret/twitch_clips.enc')) action_fail(409, 'Connect Twitch first: Settings > Twitch clips.');
        @touch("$d/.clip_now");
        echo json_encode(['ok' => true]);
        exit;
    }
    if ($op === 'live_delete') {   // only from this list: the clip itself stays on Twitch
        $id = (string)($in['id'] ?? '');
        ai_update("$d/live_clips.json", function (array &$l) use ($id) { $l = array_values(array_filter($l, function ($x) use ($id) { return ($x['id'] ?? '') !== $id; })); });
        echo json_encode(['ok' => true]);
        exit;
    }
    if ($op === 'clip_delete') {
        $id = (string)($in['id'] ?? '');
        if (!preg_match('/^[a-f0-9]{8}$/', $id)) action_fail(400, 'Bad clip.');
        $err = ai_update("$d/clips.json", function (array &$l) use ($id) {
            foreach ($l as $i => $c) if (($c['id'] ?? '') === $id) { if (($c['state'] ?? '') === 'cutting') return 'It is being cut right now - try again in a minute.'; unset($l[$i]); $l = array_values($l); return null; }
            return 'That clip no longer exists.';
        });
        if ($err !== null) action_fail(409, $err);
        foreach (['mp4', 'jpg', 'log', 'exit'] as $x) @unlink("$d/clips/$id.$x");
        dash_queue_update('upload', function (array &$q) use ($d, $id) { unset($q["$d/clips/$id.mp4"], $q[REC_DIR . '/recordings/' . basename(dirname($d)) . '/' . basename($d) . "/clips/$id.mp4"]); });
        echo json_encode(['ok' => true]);
        exit;
    }
    if ($op === 'ask') {
        if (!is_file(REC_DIR . '/secret/anthropic.enc')) action_fail(409, 'Asking needs an API key (AI summary card on the dashboard).');
        $q = trim(preg_replace('/[\x00-\x1F\x7F]+/u', ' ', (string)($in['q'] ?? '')) ?? '');
        if (mb_strlen($q) < 3 || mb_strlen($q) > 500) action_fail(400, 'Ask in 3 to 500 characters.');
        $err = ai_update("$d/ai_ask.json", function (array &$x) use ($q) {
            $x['items'] = $x['items'] ?? [];
            foreach ($x['items'] as $i) if (($i['state'] ?? '') === 'queued') return 'Wait for the answer to your last question first.';
            if (count($x['items']) >= 200) return 'At most 200 questions per recording - delete some first.';
            $x['items'][] = ['id' => bin2hex(random_bytes(5)), 'q' => $q, 'state' => 'queued', 'asked' => time()];
            return null;
        });
        if ($err !== null) action_fail(409, $err);
        ai_update("$rec/.ai_pending.json", function (array &$p) use ($d) { if (!in_array($d, $p, true)) $p[] = $d; });
        echo json_encode(['ok' => true, 'items' => read_json("$d/ai_ask.json")['items'] ?? []], JSON_UNESCAPED_UNICODE);
        exit;
    }
    if ($op === 'ask_list') {
        echo json_encode(['ok' => true, 'items' => read_json("$d/ai_ask.json")['items'] ?? []], JSON_UNESCAPED_UNICODE);
        exit;
    }
    if ($op === 'ask_delete') {
        $id = (string)($in['id'] ?? '');
        ai_update("$d/ai_ask.json", function (array &$x) use ($id) { $x['items'] = array_values(array_filter($x['items'] ?? [], function ($i) use ($id) { return ($i['id'] ?? '') !== $id || ($i['state'] ?? '') === 'queued'; })); });
        echo json_encode(['ok' => true, 'items' => read_json("$d/ai_ask.json")['items'] ?? []], JSON_UNESCAPED_UNICODE);
        exit;
    }
    action_fail(400, 'Unknown action.');
}

// ---------------------------------------------------------------- questions over all recordings
if (isset($_GET['asks'])) {
    $in = check_action_request();
    if (!function_exists('asks_change')) action_fail(409, 'asks.php is missing in the recorder folder: upload it next to record.php.');
    $op = (string)($in['op'] ?? '');
    $ch = (string)($in['channel'] ?? '');
    if ($ch !== '' && !preg_match(STREAMER_KEY_RE, $ch)) action_fail(400, 'Unknown streamer.');
    if (in_array($op, ['add', 'save'], true) && !is_file(REC_DIR . '/secret/anthropic.enc')) action_fail(409, 'Asking needs an API key (Settings > AI).');
    $err = asks_change(REC_DIR, $op, $in);
    if ($err !== null) action_fail($op === 'add' ? 400 : 409, $err);
    echo json_encode(['ok' => true]);
    exit;
}

// ---------------------------------------------------------------- recording settings: quality, disk budget, start alert
if (isset($_GET['recsettings'])) {
    $in = check_action_request();
    if (!function_exists('recording_settings')) action_fail(409, 'load.php is missing in the recorder folder: upload it next to record.php.');
    $f = REC_DIR . '/recording_settings.json';
    $cur = read_json($f);
    if (array_key_exists('quality', $in)) {
        if (!in_array($in['quality'], ['', 'max', 'best', '720', '480'], true)) action_fail(400, 'Unknown quality.');
        $cur['quality'] = $in['quality'];
    }
    if (array_key_exists('io_limit', $in)) {
        if ($in['io_limit'] === null || $in['io_limit'] === '') unset($cur['io_limit']);
        elseif (!is_numeric($in['io_limit']) || $in['io_limit'] < 0 || $in['io_limit'] > 10000) action_fail(400, 'The limit is a number of MB per second (0 = none).');
        else $cur['io_limit'] = round((float)$in['io_limit'], 2);
    }
    foreach (['budget', 'start_alert'] as $k) if (array_key_exists($k, $in)) $cur[$k] = (bool)$in[$k];
    if (file_put_contents("$f.tmp", json_encode($cur, JSON_PRETTY_PRINT)) === false || !rename("$f.tmp", $f)) action_fail(500, 'Could not save the settings (file permissions?).');
    echo json_encode(['ok' => true]);
    exit;
}

// ---------------------------------------------------------------- connecting Twitch for live clips
if (isset($_GET['twitchclips'])) {
    $in = check_action_request();
    if (!function_exists('twitch_clips_begin')) action_fail(409, 'clips.php is missing in the recorder folder: upload it next to record.php.');
    $op = (string)($in['op'] ?? '');
    if ($op === 'connect') {
        $err = twitch_clips_begin(REC_DIR, trim((string)($in['client_id'] ?? '')));
        if ($err !== null) action_fail(400, $err);
    } elseif ($op === 'disconnect') {
        foreach (['twitch_clips.enc', 'twitch_clips_setup.json', 'twitch_clips_status.json'] as $x) if (is_file(REC_DIR . "/secret/$x")) @unlink(REC_DIR . "/secret/$x");
    } else action_fail(400, 'Unknown action.');
    echo json_encode(['ok' => true, 'status' => twitch_clips_status(REC_DIR)]);
    exit;
}

// ---------------------------------------------------------------- face cam for Shorts: find with Claude, set by hand, or none
if (isset($_GET['facecam'])) {
    $in = check_action_request();
    $ch = (string)($in['channel'] ?? '');
    if (!preg_match(STREAMER_KEY_RE, $ch) || !is_dir(REC_DIR . "/recordings/$ch")) action_fail(404, 'Unknown streamer.');
    if (is_file(REC_DIR . '/ai.php')) require_once REC_DIR . '/ai.php';
    $dir = REC_DIR . "/recordings/$ch";
    $op = (string)($in['op'] ?? '');
    if ($op === 'find') {
        $recs = array_filter(glob("$dir/*/video.mp4") ?: [], 'is_file');
        if (!$recs) action_fail(409, 'This streamer has no recording with an MP4 yet.');
        usort($recs, function ($a, $b) { return filemtime($b) <=> filemtime($a); });
        file_put_contents("$dir/.facecam_find", basename(dirname($recs[0])));
        echo json_encode(['ok' => true, 'note' => 'Claude looks at a picture of ' . basename(dirname($recs[0])) . ' at the next cron run when nothing is recording.']);
        exit;
    }
    $j = read_json("$dir/.facecam.json");
    if ($op === 'set') {
        $box = function_exists('facecam_valid') ? facecam_valid($in['box'] ?? null) : null;
        if (!$box) action_fail(400, 'That box is too small or outside the picture.');
        $j = ['box' => $box, 'by' => 'you', 'at' => time(), 'note' => 'set by you'] + $j;
        $j['box'] = $box; $j['by'] = 'you'; $j['note'] = 'set by you';
    } elseif ($op === 'clear') {
        $j['box'] = null; $j['by'] = 'you'; $j['note'] = 'no face cam: Shorts use the middle of the picture';
    } else action_fail(400, 'Unknown action.');
    file_put_contents("$dir/.facecam.json", json_encode($j));
    echo json_encode(['ok' => true]);
    exit;
}

// ---------------------------------------------------------------- streamers: add / switch / settings / remove
if (isset($_GET['streamers'])) {
    $in = check_action_request();
    $op = (string)($in['op'] ?? '');
    $ch = trim((string)($in['channel'] ?? ''));
    if ($op === 'add' && function_exists('platform_from_input')) {
        // A Twitch name, or a Twitch / Kick / YouTube link, "kick:name" or "@youtubehandle".
        $ch = platform_from_input($ch) ?? '';
        if ($ch === '') action_fail(400, 'Type a Twitch name, or paste a link to the channel on Twitch, Kick or YouTube (for example kick.com/name or youtube.com/@name).');
    } elseif ($op === 'add') {
        $ch = strtolower($ch);
        if (!preg_match('/^[a-z0-9_]{3,25}$/', $ch)) action_fail(400, 'A Twitch name is 3-25 letters, digits or _ (the part after twitch.tv/).');
    }
    if (!preg_match(STREAMER_KEY_RE, $ch)) action_fail(400, 'Unknown streamer.');
    $accounts = array_map(function ($f) { return substr(basename($f, '.enc'), 8); }, glob(REC_DIR . '/secret/youtube_*.enc') ?: []);
    $st = read_json(REC_DIR . "/recordings/$ch/state.json");
    $err = null;
    try {
        channels_update(function (array &$list) use ($op, $ch, $in, $accounts, $st, &$err) {
            $have = isset($list[$ch]) || is_dir(REC_DIR . "/recordings/$ch");
            if ($op === 'add') {
                if (isset($list[$ch])) { $err = "$ch is already on the list."; return; }
                $list[$ch] = ['enabled' => !empty($in['enabled']), 'youtube' => '', 'twitch_auth' => 'auto', 'added' => time()];
            } elseif ($op === 'set') {
                if (!$have) { $err = "$ch is not on the list."; return; }
                $c = $list[$ch] ?? ['enabled' => false, 'youtube' => '', 'twitch_auth' => 'auto', 'added' => time()];
                if (array_key_exists('enabled', $in)) $c['enabled'] = (bool)$in['enabled'];
                if (array_key_exists('youtube', $in)) {
                    $y = (string)$in['youtube'];
                    if ($y !== '' && !in_array($y, $accounts, true)) { $err = "No YouTube account named '$y' is set up."; return; }
                    $c['youtube'] = $y;
                }
                if (array_key_exists('twitch_auth', $in)) {
                    if (!in_array($in['twitch_auth'], ['auto', 'on', 'off'], true)) { $err = 'Unknown setting.'; return; }
                    $c['twitch_auth'] = $in['twitch_auth'];
                }
                if (array_key_exists('pc_scan', $in)) {
                    if (!in_array($in['pc_scan'], ['ask', 'off'], true)) { $err = 'Unknown setting.'; return; }
                    $c['pc_scan'] = $in['pc_scan'];
                }
                if (array_key_exists('quality', $in)) {
                    if (!in_array($in['quality'], ['', 'max', 'best', '720', '480'], true)) { $err = 'Unknown quality.'; return; }
                    if ($in['quality'] === '') unset($c['quality']); else $c['quality'] = $in['quality'];
                }
                if (array_key_exists('live_clips', $in) && function_exists('live_clip_settings')) {
                    $l = live_clip_settings($in['live_clips']);
                    if ($l && strpos($ch, 'kick-') === 0 || $l && strpos($ch, 'youtube-') === 0) { $err = 'Live clips are for Twitch.'; return; }
                    // Switched off: the words and triggers are kept for next time.
                    $c['live_clips'] = $l ?? ['on' => false] + (array)(live_clip_settings(['on' => true] + (array)$in['live_clips']) ?? []);
                }
                if (array_key_exists('auto_shorts', $in) && function_exists('auto_shorts_settings')) {
                    $a = auto_shorts_settings($in['auto_shorts']);
                    if ($a && $a['upload'] !== '' && !in_array($a['upload'], $accounts, true)) { $err = 'No YouTube account with that name is set up.'; return; }
                    if ($a) $c['auto_shorts'] = $a; else unset($c['auto_shorts']);
                }
                if (array_key_exists('storage', $in)) {
                    $r = function_exists('storage_setting') ? storage_setting($in['storage']) : null;
                    if ($r === null) { $err = 'Storage rule: days 0-3650 and number of recordings 0-1000 (0 = no limit).'; return; }
                    if ($r['footage_days'] === 0 && $r['keep_last'] === 0) unset($c['storage']); else $c['storage'] = $r;
                }
                $c['changed'] = time();
                $list[$ch] = $c;
            } elseif ($op === 'remove') {
                if (!empty($list[$ch]['enabled'])) { $err = 'Switch recording off first.'; return; }
                if (!empty($st['stream_id'])) { $err = 'Its last recording is still being wrapped up - try again in a minute.'; return; }
                unset($list[$ch]);
            } else {
                $err = 'Unknown action.';
            }
        });
    } catch (Throwable $e) {
        action_fail(500, $e->getMessage());
    }
    if ($err) action_fail(409, $err);
    // Removed and no recordings left: drop its folder too (only the log and state are in it).
    $cd = REC_DIR . "/recordings/$ch";
    if ($op === 'remove' && is_dir($cd) && !glob("$cd/*", GLOB_ONLYDIR)) { rrmdir($cd); echo json_encode(['ok' => true]); exit; }
    $what = ['add' => !empty($in['enabled']) ? 'added and switched on' : 'added (switched off)', 'remove' => 'removed from the list',
        'set' => isset($in['enabled']) ? ($in['enabled'] ? 'recording switched ON' : 'recording switched OFF')
            : (isset($in['youtube']) ? 'YouTube upload set to ' . ($in['youtube'] ?: 'none')
            : (isset($in['pc_scan']) ? 'PC scan after each stream: ' . ($in['pc_scan'] === 'ask' ? 'ask' : 'off')
            : (isset($in['storage']) ? 'storage rule: ' . storage_text($in['storage'])
            : (isset($in['quality']) ? 'quality: ' . ($in['quality'] ?: 'the default') . ' (from the next stream on)'
            : (isset($in['live_clips']) ? 'live Twitch clips ' . (!empty($in['live_clips']['on']) ? 'on' : 'off')
            : (isset($in['auto_shorts']) ? 'automatic Shorts: ' . ((int)($in['auto_shorts']['count'] ?? 0) ?: 'off')
            : 'Twitch login set to ' . (string)($in['twitch_auth'] ?? '')))))))][$op];
    if (is_dir(REC_DIR . "/recordings/$ch")) {
        @file_put_contents(REC_DIR . "/recordings/$ch/recorder.log", '[' . date('Y-m-d H:i:s') . "] Dashboard: $what\n", FILE_APPEND | LOCK_EX);
    }
    echo json_encode(['ok' => true]);
    exit;
}

// ---------------------------------------------------------------- YouTube moments rules (+ test on a recording)
if (isset($_GET['moments'])) {
    $in = check_action_request();
    $file = REC_DIR . '/moments.json';
    if (!is_file(REC_DIR . '/moments.php')) action_fail(409, 'moments.php is missing in the recorder folder: upload it next to record.php.');
    require_once REC_DIR . '/moments.php';
    $op = (string)($in['op'] ?? '');
    $update = function (callable $fn) use ($file) {
        $lk = fopen("$file.lock", 'c');
        flock($lk, LOCK_EX);
        $rules = json_decode((string)@file_get_contents($file), true);
        if (!is_array($rules)) $rules = [];
        $err = $fn($rules);
        if ($err === null) {
            if (file_put_contents("$file.tmp", json_encode(array_values($rules), JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE)) === false || !rename("$file.tmp", $file)) $err = 'could not save moments.json';
        }
        flock($lk, LOCK_UN);
        fclose($lk);
        if ($err !== null) action_fail(409, $err);
    };
    $len = function ($s) { return function_exists('mb_strlen') ? mb_strlen($s) : strlen($s); };
    if ($op === 'add') {
        $r = [
            'id' => bin2hex(random_bytes(6)), 'enabled' => true,
            'channel' => strtolower(trim((string)($in['channel'] ?? ''))),
            'type' => (string)($in['type'] ?? ''), 'value' => trim((string)($in['value'] ?? '')),
            'count' => (int)($in['count'] ?? 10), 'window' => (int)($in['window'] ?? 30),
            'label' => trim((string)($in['label'] ?? '')), 'title' => !empty($in['title']),
        ] + (!empty($in['every']) && ($in['type'] ?? '') !== 'burst' ? ['every' => true] : []);
        if ($r['channel'] !== '' && !preg_match(STREAMER_KEY_RE, $r['channel'])) action_fail(400, 'Unknown streamer.');
        if (!in_array($r['type'], MOMENT_TYPES, true)) action_fail(400, 'Unknown rule type.');
        if ($r['type'] !== 'burst' && $r['value'] === '') action_fail(400, 'Fill in what to look for.');
        if ($len($r['value']) > 100) action_fail(400, 'What to look for: at most 100 characters.');
        if ($r['label'] === '' || $len($r['label']) > 40) action_fail(400, 'The label is 1-40 characters (it goes into the YouTube title/description).');
        if ($r['type'] === 'burst' && ($r['count'] < 2 || $r['count'] > 1000 || $r['window'] < 5 || $r['window'] > 3600)) action_fail(400, 'Burst: 2-1000 messages within 5-3600 seconds.');
        if ($r['type'] !== 'burst') unset($r['count'], $r['window']);
        $update(function (array &$rules) use ($r) { if (count($rules) >= 50) return 'At most 50 rules.'; $rules[] = $r; return null; });
    } elseif ($op === 'delete' || $op === 'toggle' || $op === 'every') {
        $id = (string)($in['id'] ?? '');
        $update(function (array &$rules) use ($op, $id, $in) {
            foreach ($rules as $i => $r) {
                if (($r['id'] ?? '') !== $id) continue;
                if ($op === 'delete') unset($rules[$i]);
                elseif ($op === 'every') { if (!empty($in['every'])) $rules[$i]['every'] = true; else unset($rules[$i]['every']); }
                else $rules[$i]['enabled'] = !empty($in['enabled']);
                return null;
            }
            return 'That rule no longer exists.';
        });
    } elseif ($op === 'test') {
        $d = recording_dir($in['channel'] ?? null, $in['folder'] ?? null);
        if (!$d) action_fail(404, 'That recording no longer exists.');
        $res = moments_scan($d, moments_rules($file), basename(dirname($d)));
        $meta = read_json("$d/meta.json");
        if (!empty($in['apply'])) {   // "Show these in the recording": the player and the text page then list them
            $meta['moments'] = $res['moments']; $meta['moment_labels'] = $res['labels']; $meta['moments_checked'] = $res['checked'];
            if (count($meta) > 3) file_put_contents("$d/meta.json", json_encode($meta, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES), LOCK_EX);
        }
        $base = ($meta['channel'] ?? basename(dirname($d))) . ' - ' . (($meta['title'] ?? '') !== '' ? $meta['title'] : 'stream')
            . ' (' . substr((string)($meta['stream_started'] ?? ''), 0, 10) . ')';
        echo json_encode(['ok' => true, 'count' => count($res['moments']),
            'moments' => array_map(function ($m) { return ['clock' => moments_clock($m[0]), 't' => $m[0], 'label' => $m[1], 'detail' => $m[2]]; }, array_slice($res['moments'], 0, 200)),
            'title' => moments_title(str_replace(['<', '>'], '', $base), $res['labels']),
            'description' => moments_description($res['moments'])], JSON_UNESCAPED_UNICODE);
        exit;
    } else {
        action_fail(400, 'Unknown action.');
    }
    echo json_encode(['ok' => true]);
    exit;
}

// ---------------------------------------------------------------- text archive: delete the footage only, or keep it
if (isset($_GET['footage'])) {
    $in = check_action_request();
    if (!function_exists('delete_footage')) action_fail(409, 'archive.php is missing in the recorder folder: upload it next to record.php.');
    $op = (string)($in['op'] ?? '');
    $d = recording_dir($in['channel'] ?? null, $in['folder'] ?? null);
    if (!$d) action_fail(404, 'That recording no longer exists.');
    $chanDir = dirname($d);
    if ($op === 'keep') {
        // Pinned: storage rules leave this recording's footage alone.
        $mf = "$d/meta.json";
        $m = read_json($mf);
        if (!empty($in['keep'])) $m['keep_footage'] = true; else unset($m['keep_footage']);
        file_put_contents("$mf.tmp", json_encode($m, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
        rename("$mf.tmp", $mf);
        echo json_encode(['ok' => true]);
        exit;
    }
    if ($op !== 'delete') action_fail(400, 'Unknown action.');
    $st = read_json("$chanDir/state.json");
    $convertQ = read_json(REC_DIR . '/recordings/.convert_queue.json');
    $uploadQ = read_json(REC_DIR . '/recordings/.upload_queue.json');
    $keys = array_unique([$d, REC_DIR . '/recordings/' . basename($chanDir) . '/' . basename($d)]);
    foreach ($keys as $k) {
        if ($busy = recording_busy($k, $st, $convertQ)) action_fail(409, "Can't delete the video now: $busy.");
        if (isset($convertQ[$k])) action_fail(409, "Can't delete the video now: it is waiting for its MP4 conversion (cancel that first).");
        if (isset($uploadQ[$k])) action_fail(409, "Can't delete the video now: it is waiting for its YouTube upload (cancel that first).");
    }
    if (is_file(REC_DIR . '/scan.php')) {
        require_once REC_DIR . '/scan.php';
        if (in_array(scan_load($d)['state'] ?? '', ['requested', 'preparing', 'ready', 'scanning'], true)) action_fail(409, "Can't delete the video now: a PC scan is running (cancel it first).");
    }
    $freed = delete_footage($d, 'deleted on the dashboard');
    if ($freed === null) action_fail(500, 'Could not delete all video files in ' . basename($d) . '.');
    @file_put_contents("$chanDir/recorder.log", sprintf("[%s] Video of %s deleted via the dashboard (%s freed) - chat, transcript and summary are kept\n",
        date('Y-m-d H:i:s'), basename($d), size_text($freed)), FILE_APPEND | LOCK_EX);
    echo json_encode(['ok' => true, 'freed' => $freed]);
    exit;
}

// ---------------------------------------------------------------- a streamer's profile picture / banner (fetched by the recorder)
if (isset($_GET['chimg'])) {
    $ch = (string)$_GET['chimg'];
    $kind = in_array($_GET['kind'] ?? '', ['banner', 'facecam'], true) ? $_GET['kind'] : 'avatar';
    if (!preg_match(STREAMER_KEY_RE, $ch)) not_found();
    $info = read_json(REC_DIR . "/recordings/$ch/.images.json");
    $f = REC_DIR . "/recordings/$ch/." . ($kind === 'facecam' ? 'facecam.jpg' : $kind);
    $type = $kind === 'facecam' ? 'image/jpeg' : (string)($info[$kind] ?? '');
    if (!in_array($type, ['image/jpeg', 'image/png', 'image/webp', 'image/gif'], true) || !is_file($f)) not_found();
    header('Content-Type: ' . $type);
    header('Cache-Control: private, max-age=86400');
    header('X-Content-Type-Options: nosniff');
    readfile($f);
    exit;
}

// ---------------------------------------------------------------- guides: the project's documentation, read in the dashboard
/** Guide name => [title, path in the repository]. Only these are ever fetched. */
const GUIDES = [
    'readme' => ['Overview', 'README.md'], 'dashboard' => ['Using the dashboard', 'docs/dashboard.md'],
    'platforms' => ['Kick and YouTube Live', 'docs/platforms.md'], 'install-webserver' => ['Install on a web server', 'docs/install-webserver.md'],
    'install-local' => ['Install on your computer', 'docs/install-local.md'], 'docker' => ['Docker', 'docker/README.md'],
    'configuration' => ['Configuration', 'docs/configuration.md'], 'twitch-token' => ['Twitch login (ad-free)', 'docs/twitch-token.md'],
    'youtube' => ['YouTube upload', 'docs/youtube.md'], 'ai-summary' => ['AI summaries and extras', 'docs/ai-summary.md'], 'clips' => ['Clips and Shorts', 'docs/clips.md'],
    'pc-scan' => ['PC scan: subtitles and translation', 'docs/pc-scan.md'], 'pc-tools' => ['PC tools', 'pc-tools/README.md'],
    'how-it-works' => ['How it works', 'docs/how-it-works.md'], 'security' => ['Security', 'docs/security.md'],
    'troubleshooting' => ['Troubleshooting', 'docs/troubleshooting.md'], 'changelog' => ['What changed', 'CHANGELOG.md'], 'story' => ['The story', 'docs/story.md'],
];
if (isset($_GET['guide'])) {
    header('Content-Type: application/json; charset=utf-8');
    $name = (string)$_GET['guide'];
    $repo = preg_match('#^[A-Za-z0-9_.-]+/[A-Za-z0-9_.-]+$#', UPDATE_REPO) ? UPDATE_REPO : 'LandonGam3r/stream-recorder';
    $list = array_map(function ($k, $g) { return ['name' => $k, 'title' => $g[0], 'path' => $g[1]]; }, array_keys(GUIDES), GUIDES);
    if ($name === 'list') { echo json_encode(['ok' => true, 'guides' => $list]); exit; }
    // Pictures of the guides (docs/images/...), passed through so the page's own rules (only pictures from here) hold.
    if ($name === 'img') {
        $path = (string)($_GET['path'] ?? '');
        if (!preg_match('#^docs/images/[A-Za-z0-9_-]{1,60}\.(png|jpg|gif|webp)$#', $path, $em)) not_found();
        $dir = REC_DIR . '/recordings/.guides/' . DASHBOARD_VERSION . '/img';
        $file = $dir . '/' . basename($path);
        if (!is_file($file) || time() - filemtime($file) > 86400) {
            @set_time_limit(30);
            foreach (['v' . DASHBOARD_VERSION, 'main', 'v2'] as $ref) {
                $ch = curl_init("https://raw.githubusercontent.com/$repo/$ref/$path");
                curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 15, CURLOPT_CONNECTTIMEOUT => 5, CURLOPT_PROTOCOLS => CURLPROTO_HTTPS,
                    CURLOPT_FOLLOWLOCATION => false, CURLOPT_HTTPHEADER => ['User-Agent: Stream-Recorder-guides']]);
                $body = curl_exec($ch);
                $code = (int)curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
                curl_close($ch);
                if ($code === 200 && is_string($body) && strlen($body) > 100 && strlen($body) < 5000000 && @getimagesizefromstring($body)) {
                    @mkdir($dir, 0755, true);
                    @file_put_contents($file, $body);
                    break;
                }
            }
        }
        if (!is_file($file)) not_found();
        header('Content-Type: image/' . ($em[1] === 'jpg' ? 'jpeg' : $em[1]));
        header('Cache-Control: private, max-age=86400');
        header('X-Content-Type-Options: nosniff');
        readfile($file);
        exit;
    }
    if (!isset(GUIDES[$name])) { http_response_code(404); echo json_encode(['error' => 'No such guide.']); exit; }
    // Errors are answered with 200: Cloudflare replaces 5xx answers with its own page.
    // The guides of this dashboard's version (its release tag), else the newest ones; kept a day on the server.
    $dir = REC_DIR . '/recordings/.guides/' . DASHBOARD_VERSION;
    $file = "$dir/$name.json";
    $c = read_json($file);
    if (!$c || time() - (int)($c['at'] ?? 0) > 86400) {
        @set_time_limit(30);
        // The release tag; before it exists (or for a guide that's new), main, then the v2 development branch.
        foreach (['v' . DASHBOARD_VERSION, 'main', 'v2'] as $ref) {
            $ch = curl_init("https://raw.githubusercontent.com/$repo/$ref/" . GUIDES[$name][1]);
            curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 10, CURLOPT_CONNECTTIMEOUT => 5, CURLOPT_PROTOCOLS => CURLPROTO_HTTPS,
                CURLOPT_FOLLOWLOCATION => false, CURLOPT_HTTPHEADER => ['User-Agent: Stream-Recorder-guides']]);
            $body = curl_exec($ch);
            $code = (int)curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
            curl_close($ch);
            if ($code === 200 && is_string($body) && $body !== '' && strlen($body) < 2000000) {
                $c = ['at' => time(), 'ref' => $ref, 'text' => $body];
                @mkdir($dir, 0755, true);
                @file_put_contents($file, json_encode($c));
                break;
            }
        }
    }
    if (empty($c['text'])) { echo json_encode(['error' => 'Could not fetch the guide from GitHub (no internet from the server?). The guides are also on github.com/' . $repo . '.']); exit; }
    echo json_encode(['ok' => true, 'name' => $name, 'title' => GUIDES[$name][0], 'path' => GUIDES[$name][1], 'text' => $c['text'],
        'raw' => "https://raw.githubusercontent.com/$repo/{$c['ref']}/", 'web' => "https://github.com/$repo/blob/{$c['ref']}/", 'guides' => $list], JSON_UNESCAPED_UNICODE);
    exit;
}

// ---------------------------------------------------------------- where does a bare name exist (Twitch / Kick / YouTube)?
if (isset($_GET['lookup'])) {
    $in = check_action_request();
    if (!function_exists('platform_lookup')) action_fail(409, 'platforms.php is missing or old in the recorder folder: upload the new one next to record.php.');
    $name = trim((string)($in['name'] ?? ''), " \t@");
    if (!preg_match('/^[A-Za-z0-9._-]{2,40}$/', $name)) action_fail(400, 'Type a channel name (letters, digits, _ . -), or paste a link.');
    @set_time_limit(40);
    echo json_encode(['ok' => true, 'name' => $name, 'found' => platform_lookup($name)], JSON_UNESCAPED_UNICODE);
    exit;
}

// ---------------------------------------------------------------- can this server reach Kick and YouTube Live?
if (isset($_GET['platformtest'])) {
    $in = check_action_request();
    if (!function_exists('platform_access_test')) action_fail(409, 'platforms.php is missing in the recorder folder: upload it next to record.php.');
    $f = REC_DIR . '/recordings/.platform_test.json';
    $old = read_json($f);
    if (($in['op'] ?? '') === 'run') {
        if (time() - (int)($old['checked'] ?? 0) < 20) action_fail(429, 'Tested a moment ago - wait a few seconds.');
        @set_time_limit(150);
        $old = ['checked' => time(), 'rows' => platform_access_test()];
        @file_put_contents($f, json_encode($old));
    }
    echo json_encode(['ok' => true, 'test' => $old ?: null]);
    exit;
}

// ---------------------------------------------------------------- delete a recording
if (isset($_GET['delete'])) {
    header('Content-Type: application/json; charset=utf-8');
    $fail = function (int $code, string $msg) { http_response_code($code); echo json_encode(['ok' => false, 'error' => $msg]); exit; };
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') $fail(405, 'POST only');
    if (!hash_equals($csrf, (string)($_SERVER['HTTP_X_DASHBOARD_TOKEN'] ?? ''))) $fail(403, 'Reload the page and try again.');
    $origin = $_SERVER['HTTP_ORIGIN'] ?? '';
    if ($origin !== '' && parse_url($origin, PHP_URL_HOST) !== parse_url('//' . ($_SERVER['HTTP_HOST'] ?? ''), PHP_URL_HOST)) $fail(403, 'Wrong origin');
    $in = json_decode((string)file_get_contents('php://input'), true) ?: [];
    $d = recording_dir($in['channel'] ?? null, $in['folder'] ?? null);
    if (!$d) $fail(404, 'That recording no longer exists.');
    $chanDir = dirname($d);
    $st = read_json("$chanDir/state.json");
    $convertQ = read_json(REC_DIR . '/recordings/.convert_queue.json');
    // The queues store the path as record.php built it; match on that and on the real path.
    $keys = array_unique([$d, REC_DIR . '/recordings/' . basename($chanDir) . '/' . basename($d)]);
    foreach ($keys as $k) {
        if ($busy = recording_busy($k, $st, $convertQ)) $fail(409, "Can't delete: $busy.");
    }
    $bytes = 0;
    foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($d, FilesystemIterator::SKIP_DOTS)) as $f) $bytes += $f->getSize();
    foreach (['convert', 'upload'] as $qn) {
        dash_queue_update($qn, function (array &$q) use ($keys) { foreach ($keys as $k) unset($q[$k]); });
    }
    rrmdir($d);
    if (is_dir($d)) $fail(500, 'Could not delete everything - some files are left in ' . basename($d));
    @file_put_contents("$chanDir/recorder.log", sprintf("[%s] Recording deleted via the dashboard: %s (%.1f GB)\n",
        date('Y-m-d H:i:s'), basename($d), $bytes / 1073741824), FILE_APPEND | LOCK_EX);
    echo json_encode(['ok' => true, 'freed' => $bytes]);
    exit;
}

// ---------------------------------------------------------------- manual YouTube upload
// Puts a finished recording in the same upload queue the automatic upload uses; the next cron run
// (when nothing is recording) uploads it. op 'cancel' takes it out again.
if (isset($_GET['upload'])) {
    $in = check_action_request();
    $op = (string)($in['op'] ?? 'queue');
    $d = recording_dir($in['channel'] ?? null, $in['folder'] ?? null);
    if (!$d) action_fail(404, 'That recording no longer exists.');
    $chanDir = dirname($d);
    // Same path form record.php uses for its queue keys; also match the real path.
    $key  = REC_DIR . '/recordings/' . basename($chanDir) . '/' . basename($d);
    $keys = array_unique([$key, $d]);
    $qFile = REC_DIR . '/recordings/.upload_queue.json';
    $logLine = function (string $msg) use ($chanDir) {
        @file_put_contents("$chanDir/recorder.log", '[' . date('Y-m-d H:i:s') . "] $msg\n", FILE_APPEND | LOCK_EX);
    };

    if ($op === 'cancel') {
        $found = false;
        dash_queue_update('upload', function (array &$q) use ($keys, &$found) {
            foreach ($keys as $k) if (isset($q[$k])) { unset($q[$k]); $found = true; }
        });
        dash_queue_update('convert', function (array &$q) use ($keys, &$found) {
            foreach ($keys as $k) if (!empty($q[$k]['youtube'])) { $q[$k]['youtube'] = null; $found = true; }
        });
        if (!$found) action_fail(409, 'This recording is not waiting for an upload.');
        $logLine('YouTube upload cancelled via the dashboard: ' . basename($d)
            . '');
        echo json_encode(['ok' => true]);
        exit;
    }
    if ($op !== 'queue') action_fail(400, 'Unknown action');

    $acct = strtolower(preg_replace('/[^a-zA-Z0-9_-]/', '', (string)($in['account'] ?? '')));
    if ($acct === '' || !is_file(REC_DIR . "/secret/youtube_$acct.enc")) {
        action_fail(409, $acct === '' ? 'Choose a YouTube account.' : "YouTube account '$acct' is not set up (see docs/youtube.md).");
    }
    $st = read_json("$chanDir/state.json");
    if (!empty($st['stream_id']) && ($st['dir'] ?? '') === basename($d)) {
        action_fail(409, 'This stream is still being recorded. Pick a YouTube account in the streamer\'s settings '
            . 'and it is uploaded automatically when the stream ends.');
    }
    $parts = glob("$d/parts/*.ts") ?: [];
    if (!is_file("$d/video.mp4") && !is_file("$d/video.ts") && !$parts) action_fail(409, 'This recording has no video.');
    $uploadQ = read_json($qFile);
    foreach ($keys as $k) if (isset($uploadQ[$k])) action_fail(409, 'This recording is already waiting for an upload.');

    // Still in the MP4 conversion queue: upload once that is done (as the automatic upload does).
    $convertQ = read_json(REC_DIR . '/recordings/.convert_queue.json');
    $inConvert = null;
    foreach ($keys as $k) if (isset($convertQ[$k])) $inConvert = $k;
    if ($inConvert !== null) {
        dash_queue_update('convert', function (array &$q) use ($inConvert, $acct) {
            if (isset($q[$inConvert])) $q[$inConvert]['youtube'] = $acct;
        });
        $logLine("YouTube upload to '$acct' requested via the dashboard: " . basename($d) . ' (after the MP4 conversion)');
        echo json_encode(['ok' => true, 'after_convert' => true]);
        exit;
    }
    if (!is_file("$d/video.mp4") && !is_file("$d/video.ts")) {
        action_fail(409, 'The video is still in parts and not queued for conversion. Put an empty convert-again.txt in the folder first.');
    }
    if (!is_file($qFile)) @file_put_contents($qFile, '{}');
    $added = false;
    dash_queue_update('upload', function (array &$q) use ($key, $acct, &$added) {
        if (isset($q[$key])) return;
        $q[$key] = ['account' => $acct, 'tries' => 0, 'session' => null, 'offset' => 0, 'size' => 0, 'file' => null,
            'queued' => time(), 'not_before' => 0, 'error' => null, 'manual' => true];
        $added = true;
    });
    if (!$added) action_fail(409, 'This recording is already waiting for an upload.');
    $logLine("YouTube upload to '$acct' requested via the dashboard: " . basename($d));
    echo json_encode(['ok' => true]);
    exit;
}

if (isset($_GET['api'])) {
    header('Content-Type: application/json; charset=utf-8');
    // The dashboard is open (it asks every 10 s): live check-ins set to "only while the dashboard is open" may run.
    $seen = REC_DIR . '/recordings/.dashboard_seen';
    if (time() - (int)@filemtime($seen) > 60) @touch($seen);
    // IO_LIMIT_MB from this dashboard's config.php, for the recorder's disk budget (it can't read that file).
    $lim = REC_DIR . '/recordings/.dashboard_limits.json';
    if ((float)(read_json($lim)['io_limit_mb'] ?? -1) !== (float)IO_LIMIT_MB) @file_put_contents($lim, json_encode(['io_limit_mb' => (float)IO_LIMIT_MB]));
    echo json_encode(collect(), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}
ob_start('with_nonce'); // every <script> of the page below gets this load's nonce
?><!DOCTYPE html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="noindex, nofollow">
<title>Stream Recorder™</title>
<link rel="icon" type="image/png" href="<?= FAVICON ?>">
<meta name="dash-token" content="<?= htmlspecialchars($csrf) ?>">
<style>
  :root {
    --bg: #0f1115; --panel: #171a21; --line: #262a33; --text: #e6e8ec; --muted: #8b93a1;
    --live: #ff4d5a; --ok: #3ccf91; --warn: #f2b84b; --bad: #ff6b6b; --accent: #8f7cff;
  }
  * { box-sizing: border-box; }
  body { margin: 0; background: var(--bg); color: var(--text); font: 14px/1.45 system-ui, -apple-system, "Segoe UI", Roboto, sans-serif; }
  header { display: flex; align-items: center; justify-content: space-between; gap: 16px; padding: 18px 24px; border-bottom: 1px solid var(--line);
           position: sticky; top: 0; z-index: 30; background: rgba(15,17,21,.94); backdrop-filter: blur(8px); }
  footer { max-width: 1200px; margin: 0 auto; padding: 0 24px 28px; display: flex; justify-content: flex-end; align-items: center; gap: 8px; }
  .foot-chip { font-size: 13px; color: var(--muted); background: var(--panel); border: 1px solid var(--line); border-radius: 8px; padding: 6px 12px; }
  .foot-chip a { color: var(--text); text-decoration: none; }
  .foot-chip a:hover { text-decoration: underline; }
  .act.totop { font-size: 15px; line-height: 1; padding: 0; width: 32px; height: 32px; display: inline-flex; align-items: center; justify-content: center; box-sizing: border-box; }
  .foot-chip { line-height: 18px; box-sizing: border-box; height: 32px; display: inline-flex; align-items: center; }
  /* AI summary */
  .aibody { padding: 12px 16px 16px; display: grid; grid-template-columns: minmax(0, 1fr); gap: 12px; font-size: 13px; }
  .aibody p { margin: 0; color: var(--muted); }
  .airow { display: flex; flex-wrap: wrap; gap: 8px 14px; align-items: center; }
  .airow select, .airow input { background: var(--bg); color: var(--text); border: 1px solid var(--line); border-radius: 7px; padding: 5px 8px; font: inherit; font-size: 13px; max-width: 100%; }
  .airow input[type=password] { width: 340px; }
  .airow .muted, .digests .muted { color: var(--muted); font-size: 12px; }
  .extras { display: flex; gap: 16px; flex-wrap: wrap; padding: 10px 4px 4px; border-top: 1px solid var(--line); margin-top: 8px; }
  .ex-thumb img { width: 256px; height: 144px; object-fit: cover; border-radius: 8px; border: 1px solid var(--line); display: block; }
  .ex-thumb .rec-sub { max-width: 256px; }
  .ex-side { flex: 1; min-width: 280px; display: flex; flex-direction: column; gap: 4px; font-size: 13px; }
  .ex-side details ul { margin: 4px 0; padding-left: 20px; color: var(--muted); }
  .ex-h { font-weight: 600; margin-top: 6px; }
  .ex-clip { display: flex; gap: 6px; align-items: center; flex-wrap: wrap; padding: 3px 0; }
  .ex-clip .act { padding: 2px 8px; font-size: 12px; }
  .ex-clip select { background: var(--bg); color: var(--text); border: 1px solid var(--line); border-radius: 6px; font: inherit; font-size: 12px; padding: 2px 4px; }
  .ex-t { color: var(--muted); font-variant-numeric: tabular-nums; font-size: 12px; min-width: 52px; text-decoration: none; }
  .ex-t[href]:hover { color: var(--accent); text-decoration: underline; }
  .ex-title { flex: 1; min-width: 160px; }
  .ex-made { font-size: 11px; padding: 1px 6px; border-radius: 4px; background: rgba(255,255,255,.06); color: var(--muted); }
  .ex-made.done { color: var(--ok); background: rgba(60,207,145,.12); } .ex-made.failed { color: var(--bad); background: rgba(255,107,107,.12); }
  .setup .srow { display: flex; gap: 10px; padding: 6px 0; border-bottom: 1px solid var(--line); }
  .setup .sicon { font-weight: 700; width: 18px; text-align: center; flex: none; }
  .setup .sicon.ok { color: var(--ok); } .setup .sicon.bad { color: var(--bad); } .setup .sicon.opt { color: var(--muted); }
  .setup .cronline { background: var(--bg); border: 1px solid var(--line); border-radius: 8px; padding: 10px; white-space: pre-wrap; word-break: break-all; font-size: 12px; }
  .checkin { grid-column: 1 / -1; font-size: 13px; color: var(--text); background: rgba(155,135,255,.08); border-left: 3px solid var(--accent); padding: 6px 10px; border-radius: 4px; margin-top: 6px; }
  .checkin b { color: #b3a8ff; font-weight: 600; }
  .aistatus { font-size: 13px; }
  .aistatus.ok { color: var(--ok); } .aistatus.warn { color: var(--warn); } .aistatus.bad { color: var(--bad); }
  .aibody details { border: 1px solid var(--line); border-radius: 8px; padding: 8px 12px; }
  .aibody summary { cursor: pointer; color: var(--text); }
  .aibody ol, .aibody ul { margin: 8px 0 2px; padding-left: 20px; color: var(--muted); }
  .aibody li { margin: 3px 0; }
  .aibody a { color: var(--accent); }
  .act.on { border-color: var(--accent); color: var(--text); }
  tr.sumrow td { background: rgba(143,124,255,.06); border-radius: 8px; padding: 12px 14px; }
  .md { font-size: 14px; line-height: 1.5; max-width: 860px; }
  .sumrow .md h3, .sumrow .md h4 { text-transform: none; letter-spacing: normal; color: var(--text); font-weight: 650; }
  .md h3 { font-size: 16px; margin: 2px 0 8px; } .md h4 { font-size: 14px; margin: 14px 0 4px; }
  .md p { margin: 6px 0; } .md ul { margin: 4px 0; padding-left: 20px; } .md li { margin: 3px 0; }
  .md .ts { font-variant-numeric: tabular-nums; color: var(--accent); margin-right: 4px; text-decoration: none; }
  .md a.ts:hover { text-decoration: underline; }
  .reader { position: fixed; inset: 0; z-index: 100; background: rgba(5,6,9,.72); display: flex; justify-content: center; padding: 24px; }
  .rbox { background: var(--panel); border: 1px solid var(--line); border-radius: 12px; width: min(920px, 100%); display: flex; flex-direction: column; min-height: 0; box-shadow: 0 20px 60px rgba(0,0,0,.5); }
  .rhead { display: flex; gap: 8px; align-items: center; padding: 12px 16px; border-bottom: 1px solid var(--line); }
  .rhead .rtitle { flex: 1; min-width: 0; color: var(--muted); font-size: 13px; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
  .rhead a.act { text-decoration: none; }
  .rbody { overflow: auto; padding: 18px 26px 26px; }
  .rbody .md { font-size: 15px; max-width: none; }
  .rbody .md h3 { font-size: 20px; } .rbody .md h4 { font-size: 16px; }
  .rbody .md h3, .rbody .md h4 { text-transform: none; letter-spacing: normal; color: var(--text); font-weight: 650; }
  @media (max-width: 640px) { .reader { padding: 0; } .rbox { border-radius: 0; } .rbody { padding: 14px 16px 22px; } }
  .sumfoot { margin-top: 10px; display: flex; flex-wrap: wrap; gap: 6px 10px; align-items: center; }
  header h1 { font-size: 17px; margin: 0; font-weight: 650; letter-spacing: .2px; }
  .updated { color: var(--muted); font-size: 12px; }
  main { padding: 20px 24px 40px; max-width: 1200px; margin: 0 auto; display: grid; grid-template-columns: minmax(0, 1fr); gap: 18px; }
  /* Long text without spaces (links, titles) wraps instead of widening the page on phones. */
  main { overflow-wrap: anywhere; }
  header h1 { overflow-wrap: normal; word-break: keep-all; }
  .logout { display: inline-flex; gap: 6px; }
  /* Phones: the header stays at the top while scrolling, so it is kept to about two short rows. */
  @media (max-width: 640px) {
    header { padding: 8px 12px; gap: 6px 10px; flex-wrap: wrap; }
    header h1 { font-size: 15px; white-space: nowrap; }
    header .hstat { gap: 6px; justify-content: flex-start; flex: 1 1 auto; }
    header .updated { display: none; }
    header .chip { font-size: 11px; padding: 2px 8px; gap: 4px; }
    header .act { font-size: 11px; padding: 2px 7px; }
  }
  #notices { display: grid; gap: 10px; } #notices:empty { display: none; }
  .notice { border-radius: 10px; padding: 12px 16px; font-size: 13px; display: flex; gap: 12px; align-items: center; justify-content: space-between; flex-wrap: wrap; }
  .notice.bad { background: rgba(255,107,107,.1); border: 1px solid rgba(255,107,107,.4); color: var(--text); }
  .notice.info { background: rgba(143,124,255,.08); border: 1px solid rgba(143,124,255,.35); }
  .notice b { color: var(--text); }
  /* One row of tiles that share the width, however many there are */
  .strip { display: flex; flex-wrap: nowrap; gap: 12px; overflow-x: auto; }
  .tile { flex: 1 1 0; min-width: 120px; background: var(--panel); border: 1px solid var(--line); border-radius: 10px; padding: 12px 14px; }
  .tile .label, .tile .value, .tile .sub { white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
  .tile .label { color: var(--muted); font-size: 12px; margin-bottom: 4px; }
  .tile .value { font-size: 15px; font-weight: 600; }
  .tile .sub { color: var(--muted); font-size: 12px; margin-top: 2px; }
  .hstat { display: flex; align-items: center; gap: 10px; flex-wrap: wrap; justify-content: flex-end; }
  .chip { display: inline-flex; align-items: center; gap: 6px; font-size: 12px; color: var(--text); background: var(--panel); border: 1px solid var(--line); border-radius: 99px; padding: 4px 10px; white-space: nowrap; }
  .chip:empty { display: none; }
  .chip .dot { width: 7px; height: 7px; border-radius: 50%; background: var(--muted); }
  .chip.ok .dot { background: var(--ok); } .chip.warn .dot { background: var(--warn); } .chip.bad .dot { background: var(--bad); }
  .chip.bad { border-color: rgba(255,107,107,.5); } .chip.warn { border-color: rgba(242,184,75,.45); }
  .chip .k { color: var(--muted); }
  .card { background: var(--panel); border: 1px solid var(--line); border-radius: 12px; overflow: hidden; }
  .card-head { display: flex; align-items: center; gap: 12px; padding: 14px 16px; border-bottom: 1px solid var(--line); flex-wrap: wrap; }
  .card-head h2 { margin: 0; font-size: 16px; }
  .acts { display: flex; gap: 6px; justify-content: flex-end; margin-top: 6px; }
  .loghead { display: flex; align-items: baseline; gap: 10px; }
  .io-log { padding: 0 16px 8px; }
  .card.moments { margin-top: 18px; }
  .mbody { padding: 12px 16px 16px; display: grid; grid-template-columns: minmax(0, 1fr); gap: 12px; }
  .mhelp { margin: 0; color: var(--muted); font-size: 13px; }
  .mrules { display: grid; gap: 6px; }
  .mrule { display: flex; align-items: center; gap: 10px; font-size: 13px; padding: 6px 8px; border: 1px solid var(--line); border-radius: 8px; }
  .mrule.off { opacity: .55; }
  .mrule .mtxt { flex: 1; min-width: 0; }
  .marrow { color: var(--muted); }
  .mform, .mtest { display: flex; gap: 8px; align-items: center; flex-wrap: wrap; font-size: 13px; color: var(--muted); }
  .mform select, .mform input, .mtest select { background: var(--bg); color: var(--text); border: 1px solid var(--line); border-radius: 7px; padding: 5px 8px; font: inherit; font-size: 13px; }
  .mform input[type=number] { width: 70px; }
  .mform input:not([type]) { width: 190px; max-width: 100%; }
  .mform select { max-width: 100%; }
  .mtest select { max-width: min(520px, 100%); }
  .mout { display: grid; gap: 6px; font-size: 13px; }
  .mout .k { color: var(--muted); }
  .mdesc { margin: 0; background: var(--bg); border: 1px solid var(--line); border-radius: 8px; padding: 8px 10px; font-size: 12px; white-space: pre-wrap; max-height: 240px; overflow: auto; }
  .loglinks { margin-left: auto; display: flex; gap: 10px; font-size: 11px; font-weight: 500; text-transform: none; letter-spacing: 0; }
  .loglinks a { color: var(--accent); text-decoration: none; }
  .loglinks a:hover { text-decoration: underline; }
  .loglinks .muted { color: var(--muted); }
  :root { --s1: #3987e5; --s2: #d95926; --s3: #199e70; }
  .card.io { margin-bottom: 18px; }
  .io-ctrl { margin-left: auto; display: flex; gap: 6px; }
  .act.sel { border-color: var(--accent); color: var(--text); background: rgba(143,124,255,.14); }
  .io-legend { display: flex; gap: 16px; flex-wrap: wrap; align-items: center; padding: 10px 16px 0; font-size: 12px; color: var(--muted); }
  .io-legend .lg { display: flex; align-items: center; gap: 6px; }
  .io-legend i { width: 10px; height: 10px; border-radius: 3px; display: inline-block; }
  .io-legend i.dash { width: 14px; height: 0; border-top: 2px dashed var(--warn); border-radius: 0; }
  .io-now { margin-left: auto; color: var(--text); font-variant-numeric: tabular-nums; }
  .io-plot { position: relative; padding: 6px 8px 8px; }
  .io-plot svg { display: block; width: 100%; height: auto; }
  .io-plot .grid { stroke: var(--line); stroke-width: 1; }
  .io-plot .axis { stroke: #3a3f4b; stroke-width: 1; }
  .io-plot .tick { fill: var(--muted); font-size: 11px; font-variant-numeric: tabular-nums; }
  .io-plot .area { opacity: .9; }
  .io-plot .edge { fill: none; stroke: var(--panel); stroke-width: 2; stroke-linejoin: round; }
  .io-plot .limit { stroke: var(--warn); stroke-width: 1.5; stroke-dasharray: 5 4; }
  .io-plot .cross { stroke: var(--muted); stroke-width: 1; }
  .io-tip { position: absolute; top: 8px; background: #20242d; border: 1px solid var(--line); border-radius: 8px; padding: 8px 10px; font-size: 12px; pointer-events: none; min-width: 170px; box-shadow: 0 4px 14px rgba(0,0,0,.35); }
  .io-tip .tt { color: var(--muted); margin-bottom: 4px; }
  .io-tip .row { display: flex; align-items: center; gap: 6px; }
  .io-tip .row i { width: 8px; height: 8px; border-radius: 2px; display: inline-block; }
  .io-tip .row b { margin-left: auto; font-variant-numeric: tabular-nums; font-weight: 600; }
  .io-tip .total { border-top: 1px solid var(--line); margin-top: 4px; padding-top: 4px; }
  .io-tip .muted { color: var(--muted); }
  .io-table { max-height: 260px; overflow: auto; padding: 8px 16px 12px; }
  .io-table table { width: 100%; font-size: 12px; font-variant-numeric: tabular-nums; }
  .io-table th { text-align: right; color: var(--muted); font-weight: 600; position: sticky; top: 0; background: var(--panel); }
  .io-table th:first-child { text-align: left; }
  .io-table td.r { width: auto; }
  .io-table td:first-child, .io-table th:first-child { white-space: nowrap; width: 70px; }
  .empty.pad { padding: 16px; }
  .streamers-head { display: flex; align-items: center; gap: 16px; flex-wrap: wrap; margin: 26px 0 12px; }
  .streamers-head h2 { margin: 0; font-size: 16px; }
  .rbox.guides { width: min(1000px, 100%); }
  .rbox.guides .rhead select { background: var(--panel); color: var(--text); border: 1px solid var(--line); border-radius: 8px; padding: 5px 8px; font: inherit; font-size: 13px; }
  .md.doc h2 { font-size: 22px; margin: 4px 0 10px; } .md.doc h3 { font-size: 18px; margin: 22px 0 8px; } .md.doc h4 { font-size: 15px; margin: 16px 0 6px; }
  .md.doc code { background: rgba(255,255,255,.07); padding: 1px 5px; border-radius: 4px; font-size: 13px; }
  .md.doc .docpre { background: #0b0c10; border: 1px solid var(--line); border-radius: 8px; padding: 10px 12px; overflow-x: auto; font-size: 13px; white-space: pre; }
  .md.doc .docscroll { overflow-x: auto; margin: 8px 0 14px; }
  .md.doc .doctable { border-collapse: collapse; font-size: 13.5px; }
  .md.doc .doctable th, .md.doc .doctable td { border: 1px solid var(--line); padding: 5px 8px; text-align: left; vertical-align: top; }
  .md.doc blockquote { border-left: 3px solid var(--accent, #8f7cff); margin: 8px 0; padding: 2px 12px; color: var(--muted); }
  .md.doc a { color: #b3a6ff; }
  .md.doc .docimg { display: block; max-width: 100%; border: 1px solid var(--line); border-radius: 8px; margin: 8px 0 14px; }
  .md.doc td .docimg { margin: 4px 0; }
  .md.doc .docicon { width: 72px; height: 72px; border-radius: 16px; display: block; margin: 0 auto 6px; }
  .rbox.pick { max-width: 520px; height: auto; align-self: flex-start; margin-top: 8vh; }
  .pick-row { display: flex; gap: 12px; align-items: center; padding: 8px 0; border-bottom: 1px solid var(--line); }
  .pick-row .act { min-width: 90px; }
  #addForm { display: flex; gap: 8px; align-items: center; flex-wrap: wrap; }
  #addForm input[type=text], #addName { background: var(--panel); border: 1px solid var(--line); color: var(--text); border-radius: 8px; padding: 6px 10px; font: inherit; font-size: 13px; width: 220px; }
  #addName:focus { outline: none; border-color: var(--accent); }
  .chk { color: var(--muted); font-size: 13px; display: flex; gap: 6px; align-items: center; }
  .act.add { color: var(--text); border-color: var(--accent); }
  .switch { width: 36px; height: 20px; border-radius: 10px; border: 1px solid var(--line); background: #262a33; position: relative; cursor: pointer; padding: 0; flex: none; }
  .switch i { position: absolute; top: 2px; left: 2px; width: 14px; height: 14px; border-radius: 50%; background: var(--muted); transition: left .15s; }
  .switch.on { background: rgba(60,207,145,.25); border-color: rgba(60,207,145,.6); }
  .switch.on i { left: 18px; background: var(--ok); }
  .switch:focus-visible { outline: 2px solid var(--accent); outline-offset: 2px; }
  .b-idle { color: var(--ok); background: rgba(60,207,145,.12); }
  .plat { font-size: 11px; font-weight: 700; padding: 2px 7px; border-radius: 6px; letter-spacing: .3px; }
  .plat-kick { color: #53fc18; background: rgba(83,252,24,.12); }
  .plat-youtube { color: #ff5c5c; background: rgba(255,60,60,.13); }
  .plat-test { display: flex; gap: 10px; align-items: center; flex-wrap: wrap; font-size: 12px; margin-top: 6px; }
  .plat-res { padding: 2px 8px; border-radius: 99px; font-weight: 600; cursor: help; }
  .plat-res.ok { color: var(--ok); background: rgba(60,207,145,.12); }
  .plat-res.bad { color: var(--bad, #ff6b6b); background: rgba(255,107,107,.12); }
  .plat-res.warn { color: var(--warn, #f5b942); background: rgba(245,185,66,.12); }
  .plat-detail { max-width: 760px; margin-top: 4px; }
  .text-only { color: var(--warn, #f5b942); }
  .search-card { padding: 14px 16px; margin-top: 18px; }
  .search-head { display: flex; gap: 14px; align-items: center; flex-wrap: wrap; }
  .search-head h2 { margin: 0; font-size: 16px; }
  .search-form { display: flex; gap: 8px; flex: 1; flex-wrap: wrap; align-items: center; }
  .search-form input { flex: 1; min-width: 200px; background: var(--panel); border: 1px solid var(--line); color: var(--text); border-radius: 8px; padding: 6px 10px; font: inherit; font-size: 13px; }
  .search-form input:focus { outline: none; border-color: var(--accent); }
  .search-form select { background: var(--panel); color: var(--text); border: 1px solid var(--line); border-radius: 8px; padding: 5px 8px; font: inherit; font-size: 13px; }
  .search-kinds { display: flex; gap: 14px; flex-wrap: wrap; align-items: center; margin-top: 10px; font-size: 13px; color: var(--muted); }
  .search-kinds .muted { margin-left: auto; font-size: 12px; }
  .search-res { margin-top: 12px; max-height: 560px; overflow-y: auto; border-top: 1px solid var(--line); padding-top: 8px; }
  .search-group { margin: 10px 0 14px; }
  .search-rec { font-size: 13px; margin-bottom: 4px; display: flex; gap: 4px; align-items: center; flex-wrap: wrap; }
  .search-rec .act { padding: 1px 8px; font-size: 12px; margin-left: 6px; }
  .search-hit { display: flex; gap: 10px; padding: 4px 6px; border-radius: 6px; font-size: 13px; }
  .search-hit:hover { background: rgba(255,255,255,.03); }
  .search-t { min-width: 56px; color: var(--muted); font-variant-numeric: tabular-nums; text-decoration: none; font-size: 12px; padding-top: 2px; }
  .search-t:hover { color: var(--accent); text-decoration: underline; }
  .search-body { flex: 1; color: var(--text); text-decoration: none; min-width: 0; word-wrap: break-word; }
  .search-body .ctx { color: var(--muted); font-size: 12px; }
  .search-body .hit { margin: 1px 0; }
  .search-body mark { background: rgba(255,215,94,.35); color: inherit; border-radius: 2px; }
  .search-body .kind { font-size: 10px; font-weight: 700; text-transform: uppercase; letter-spacing: .4px; padding: 1px 5px; border-radius: 4px; margin-right: 6px; background: rgba(155,135,255,.15); color: #b3a8ff; }
  .search-body .k-speech { background: rgba(60,207,145,.13); color: var(--ok); } .search-body .k-summary { background: rgba(108,182,255,.15); color: #6cb6ff; }
  .search-body .k-bookmark { background: rgba(255,215,94,.15); color: #ffd75e; } .search-body .k-title { background: rgba(255,159,67,.15); color: #ff9f43; }
  .settings { display: flex; gap: 18px; flex-wrap: wrap; align-items: center; padding: 10px 16px; border-bottom: 1px solid var(--line); font-size: 13px; color: var(--muted); }
  .settings select { background: var(--bg); color: var(--text); border: 1px solid var(--line); border-radius: 6px; padding: 3px 6px; font: inherit; font-size: 13px; margin-left: 4px; }
  .settings > .act, .settings > .rmconfirm { margin-left: auto; }
  .rmconfirm .act { margin-left: 6px; }
  .stopconfirm { display: flex; gap: 10px; align-items: center; flex-wrap: wrap; padding: 10px 16px; background: rgba(255,107,107,.08); border-bottom: 1px solid var(--line); font-size: 13px; }
  .del-err.pad { padding: 8px 16px; margin: 0; }
  .card.folded > .stopconfirm { display: flex; }
  .act { font: inherit; font-size: 12px; padding: 3px 9px; border-radius: 6px; border: 1px solid var(--line);
         background: transparent; color: var(--text); cursor: pointer; text-decoration: none; white-space: nowrap; }
  .act:hover:not(:disabled) { border-color: var(--muted); }
  .act:disabled { opacity: .35; cursor: not-allowed; }
  .act.play { color: var(--ok); border-color: rgba(60,207,145,.4); }
  .act.del { color: var(--muted); }
  .act.del:hover:not(:disabled) { color: var(--bad); border-color: var(--bad); }
  .act.del.sure { color: #fff; background: var(--bad); border-color: var(--bad); }
  tr.confirm td { background: rgba(255,107,107,.08); border-radius: 8px; padding: 10px 12px; font-size: 13px; }
  tr.confirm .act { margin-left: 6px; }
  .del-err { color: var(--bad); margin-top: 6px; }
  #channels .card-head { cursor: pointer; user-select: none; }
  #channels .card-head:hover { background: rgba(255,255,255,.03); }
  .chev { color: var(--muted); font-size: 14px; width: 12px; display: inline-block; transition: transform .15s; }
  .fold-sum { display: none; color: var(--muted); font-size: 13px; margin-left: auto; }
  .card.folded .chev { transform: rotate(-90deg); }
  .card.folded .fold-sum { display: inline; }
  .card.folded .card-head { border-bottom: 0; }
  .card.folded > :not(.card-head) { display: none; }
  .badge { font-size: 11px; font-weight: 700; letter-spacing: .5px; padding: 3px 8px; border-radius: 99px; text-transform: uppercase; }
  .b-live { background: rgba(255,77,90,.15); color: var(--live); }
  .b-live::before { content: ""; display: inline-block; width: 7px; height: 7px; border-radius: 50%; background: var(--live); margin-right: 6px; animation: pulse 1.4s infinite; vertical-align: 1px; }
  .b-off { background: #222630; color: var(--muted); }
  .b-warn { background: rgba(242,184,75,.15); color: var(--warn); }
  @keyframes pulse { 50% { opacity: .3; } }
  .now { padding: 14px 16px; display: grid; grid-template-columns: repeat(auto-fit, minmax(130px, 1fr)); gap: 10px 18px; border-bottom: 1px solid var(--line); }
  .now .title { grid-column: 1 / -1; font-size: 15px; }
  .now .title span { color: var(--muted); }
  .stat .k { color: var(--muted); font-size: 12px; }
  .stat .v { font-weight: 600; font-variant-numeric: tabular-nums; }
  .cols { display: grid; grid-template-columns: 1.1fr 1fr; }
  @media (max-width: 860px) { .cols { grid-template-columns: 1fr; } }
  .section { padding: 12px 16px; min-width: 0; }
  .section + .section { border-left: 1px solid var(--line); }
  @media (max-width: 860px) { .section + .section { border-left: 0; border-top: 1px solid var(--line); } }
  .section h3 { margin: 0 0 8px; font-size: 12px; color: var(--muted); font-weight: 600; text-transform: uppercase; letter-spacing: .6px; }
  table { width: 100%; border-collapse: collapse; }
  td { padding: 7px 0; border-top: 1px solid var(--line); vertical-align: top; }
  tr:first-child td { border-top: 0; }
  td.r { text-align: right; padding-left: 10px; width: 300px; }
  td.r .acts { flex-wrap: wrap; }
  /* Phones: a recording's status and buttons go under its title instead of squeezing it. */
  @media (max-width: 640px) {
    .rectable tr:not(.confirm) td { display: block; }
    .rectable tr:not(.confirm) td.r { text-align: left; white-space: normal; padding: 0 0 9px; border-top: 0; }
    .rectable td.r > .pill, .rectable td.r > .rec-sub { display: inline-block; margin-right: 8px; }
    .rectable .acts { justify-content: flex-start; flex-wrap: wrap; }
  }
  .rec-title { font-weight: 550; }
  .rec-sub { color: var(--muted); font-size: 12px; }
  .pill { font-size: 11px; padding: 2px 7px; border-radius: 6px; background: #222630; color: var(--muted); white-space: nowrap; }
  .p-recording { color: var(--live); background: rgba(255,77,90,.12); }
  .p-converting, .p-uploading { color: var(--accent); background: rgba(143,124,255,.14); }
  .p-upload-waiting { color: var(--warn); background: rgba(242,184,75,.13); }
  .card.scanask { border-color: rgba(143,124,255,.45); }
  .card.scanask .card-head { gap: 10px; }
  .askrow { display: grid; grid-template-columns: 1fr auto; align-items: center; gap: 16px; padding: 12px 16px; border-top: 1px solid var(--line); }
  .card-head + .askrow { border-top: 0; }
  .askrow .who { color: var(--accent); font-weight: 600; font-size: 12px; text-transform: none; }
  .askrow .subj { font-weight: 600; margin-top: 1px; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; }
  .askrow .meta { color: var(--muted); font-size: 12px; margin-top: 3px; }
  .askrow .meta .wait { color: var(--warn); }
  .askrow .acts { display: flex; gap: 8px; }
  .askrow .act { padding: 6px 14px; font-size: 13px; }
  .askrow .act.primary { background: var(--accent); border-color: var(--accent); color: #fff; font-weight: 600; }
  .askrow .act.primary:hover { filter: brightness(1.1); }
  @media (max-width: 640px) { .askrow { grid-template-columns: 1fr; } }
  .p-upload-queued { color: var(--accent); background: rgba(143,124,255,.08); }
  tr.confirm.yt td { background: rgba(143,124,255,.07); }
  tr.confirm select { margin: 0 6px; }
  .bar { height: 4px; background: #262a33; border-radius: 4px; margin-top: 5px; overflow: hidden; }
  .bar > i { display: block; height: 100%; background: var(--accent); }
  a { color: #b3a8ff; }
  .log { font: 12px/1.5 ui-monospace, SFMono-Regular, Consolas, monospace; color: #c3c8d1; max-height: 340px; overflow: auto; white-space: pre-wrap; word-break: break-word; }
  .log div { padding: 1px 0; }
  .log .t { color: var(--muted); }
  .log .warn { color: var(--warn); }
  .log .bad { color: var(--bad); }
  .log .good { color: var(--ok); }
  .ok { color: var(--ok); } .bad { color: var(--bad); } .warn { color: var(--warn); } .live { color: var(--live); }
  .empty { color: var(--muted); padding: 30px; text-align: center; }
  .alerts .card-head { justify-content: space-between; }
  .alert { display: grid; grid-template-columns: 10px 1fr auto; gap: 10px; padding: 10px 16px; border-top: 1px solid var(--line); }
  .alert:first-child { border-top: 0; }
  .alert .dot { width: 8px; height: 8px; border-radius: 50%; margin-top: 6px; background: var(--muted); }
  .alert.warning .dot { background: var(--warn); } .alert.success .dot { background: var(--ok); } .alert.info .dot { background: #6cb6ff; }
  .alert.new { background: rgba(143,124,255,.07); }
  .alert .subj { font-weight: 600; }
  .alert .meta { color: var(--muted); font-size: 12px; }
  .alert details { margin-top: 4px; } .alert summary { cursor: pointer; color: var(--muted); font-size: 12px; }
  .alert pre { white-space: pre-wrap; word-break: break-word; font: 12px/1.5 ui-monospace, Consolas, monospace; color: #c3c8d1; margin: 6px 0 0; }
  .alert .when { color: var(--muted); font-size: 12px; white-space: nowrap; }
  .badge-new { background: rgba(143,124,255,.18); color: #b3a8ff; }
  .linkbtn { background: none; border: 1px solid var(--line); color: var(--muted); border-radius: 8px; padding: 4px 10px; font: inherit; font-size: 12px; cursor: pointer; }
  .linkbtn:hover { color: var(--text); }
  #channels { display: grid; gap: 18px; }
  .bar.convert > i { background: #3ccf91; }
  .p-convert-queued { color: var(--muted); }
  .err { background: rgba(255,107,107,.1); color: var(--bad); border: 1px solid rgba(255,107,107,.3); padding: 10px 14px; border-radius: 10px; display: none; }

  /* ---- 2.1 layout: pages, navigation, cards */
  .u { position: absolute; left: -9999px; }
  [hidden] { display: none !important; }
  header { padding: 12px 24px; flex-wrap: wrap; }
  .brand { display: flex; align-items: center; gap: 10px; color: var(--text); text-decoration: none; font-weight: 700; font-size: 17px; }
  .brand img { width: 30px; height: 30px; border-radius: 8px; }
  .mainnav { display: flex; gap: 4px; flex-wrap: wrap; flex: 1 1 auto; justify-content: center; }
  .mainnav a { color: #c9cbd6; text-decoration: none; padding: 7px 12px; border-radius: 8px; }
  .mainnav a:hover { background: #1d1f28; }
  .mainnav a.on { background: #1d1f28; color: var(--text); box-shadow: inset 0 -2px 0 var(--accent); }
  footer { max-width: 1240px; justify-content: space-between; flex-wrap: wrap; gap: 12px; }
  .foot-left { display: flex; flex-wrap: wrap; gap: 14px; align-items: center; font-size: 13px; }
  .foot-left a { color: #b3a6ff; text-decoration: none; }
  .foot-right { display: flex; gap: 8px; align-items: center; }
  main { max-width: 1240px; }
  .pagehead { display: flex; flex-wrap: wrap; align-items: center; justify-content: space-between; gap: 10px; }
  .pagehead h1, .view > div > h1, #statusPage h1, .setnav h1 { margin: 0; font-size: 26px; font-weight: 700; }
  .view { display: grid; grid-template-columns: minmax(0, 1fr); gap: 18px; }
  .small { font-size: 12px; } .muted { color: var(--muted); }
  .panel { background: var(--panel); border: 1px solid var(--line); border-radius: 12px; padding: 16px 18px; }
  .panel h2 { margin: 0 0 8px; font-size: 18px; }
  .panelhead { display: flex; justify-content: space-between; align-items: center; margin-bottom: 10px; }
  .panelhead a, .panel a { color: #b3a6ff; text-decoration: none; font-size: 13px; }
  .bigtiles { display: grid; grid-template-columns: repeat(3, minmax(0, 1fr)); gap: 14px; }
  .bigtile { display: flex; flex-direction: column; gap: 8px; padding: 22px; border-radius: 14px; background: var(--panel); border: 1px solid var(--line); color: var(--text); text-decoration: none; min-height: 120px; transition: border-color .15s, transform .15s; }
  .bigtile:hover { border-color: #5b4fb0; transform: translateY(-1px); }
  .bigtile b { font-size: 18px; } .bigtile span { color: var(--muted); font-size: 13px; }
  .bigtile svg { color: #7ee0b4; } .bigtile.main { background: #1d1838; border-color: #3a3170; } .bigtile.main svg { color: #b3a6ff; } .bigtile.main span { color: #b6b1d6; }
  .homerow { display: grid; grid-template-columns: minmax(0, 1fr) minmax(0, 1fr); gap: 14px; align-items: stretch; }
  .homerow > div { min-width: 0; display: flex; flex-direction: column; } .homerow > div > *, #io > .card.io, #alertsMini > .panel { flex: 1 1 auto; margin: 0; }
  #liveNow:empty { display: none; }
  @media (max-width: 900px) { .homerow { grid-template-columns: minmax(0, 1fr); } }
  .liverow { display: flex; gap: 14px; align-items: center; padding: 10px 0; border-top: 1px solid var(--line); color: var(--text); text-decoration: none; }
  .panel a.liverow { color: var(--text); font-size: 14px; }
  .liverow:hover b { text-decoration: underline; }
  .liveinfo { display: flex; flex-direction: column; gap: 4px; min-width: 0; }
  .livename { display: flex; gap: 10px; align-items: center; }
  .livebadge, .slive { color: #fff; background: #e5484d; border-radius: 99px; padding: 2px 8px; font-size: 11px; font-weight: 700; }
  /* Alerts, 2.3: one row style on Home and the Alerts page; new ones tinted and bold, the rest dimmed while there are new ones. */
  .alertscard.hasnew { border-color: #5b4fb0; box-shadow: inset 3px 0 0 var(--accent); }
  .alertscard .panelhead b, .alertspage h1 { display: inline-flex; align-items: center; gap: 8px; }
  .newcount { background: var(--accent); color: #111; border-radius: 99px; padding: 1px 8px; font-size: 12px; font-weight: 650; }
  .alinks { display: flex; gap: 14px; align-items: center; }
  .linkish { background: none; border: 0; padding: 0; font: inherit; font-size: 13px; color: #b3a6ff; cursor: pointer; }
  .linkish:hover { color: #d2c9ff; text-decoration: underline; }
  .alist { list-style: none; margin: 0; padding: 0; display: flex; flex-direction: column; gap: 4px; }
  .arow { display: grid; grid-template-columns: 30px minmax(0, 1fr) auto; gap: 10px; align-items: center; padding: 7px 8px; border-radius: 8px; }
  .arow.new { background: #1f1b33; } .arow.new .adetail { color: var(--text); font-weight: 650; }
  .alist.dimold .arow:not(.new) { opacity: .62; }
  .arow .apic { width: 30px; height: 30px; border-radius: 50%; background: #2a2f3a; }
  .arow .atxt { min-width: 0; }
  .arow .atop { display: flex; gap: 7px; align-items: center; font-size: 13px; min-width: 0; }
  .arow .atop b { font-weight: 600; white-space: nowrap; } .arow.new .atop b { color: #b3a6ff; }
  .arow .atop .muted { font-size: 12.5px; white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
  .arow .alink { display: block; max-width: 100%; background: none; border: 0; padding: 0; font: inherit; font-size: 13.5px; text-align: left; cursor: pointer; }
  .arow .alink:hover { color: #d2c9ff; text-decoration: underline; }
  .arow .adetail { color: #c9cbd6; font-size: 13.5px; white-space: nowrap; overflow: hidden; text-overflow: ellipsis; margin-top: 2px; }
  .arow .awhen { color: var(--muted); font-size: 12px; white-space: nowrap; align-self: flex-start; padding-top: 2px; font-variant-numeric: tabular-nums; }
  .arow .dot { width: 8px; height: 8px; border-radius: 50%; background: var(--accent); flex: none; }
  .arow .dot.warning { background: var(--warn); } .arow .dot.success { background: var(--ok); } .arow .dot.info { background: #6cb6ff; }
  .alertspage .arow { align-items: start; padding: 10px 10px; } .alertspage .adetail { white-space: normal; }
  .alertspage details { margin-top: 4px; } .alertspage summary { cursor: pointer; color: var(--muted); font-size: 12px; }
  .alertspage pre { white-space: pre-wrap; word-break: break-word; font: 12px/1.5 ui-monospace, Consolas, monospace; color: #c3c8d1; margin: 6px 0 0; }
  .alertspage .atxt > .linkish { margin-top: 6px; }
  .alertspage h1 { margin: 0; font-size: 26px; }
  /* Weekly digest on Home */
  .digestcard { display: flex; gap: 24px; align-items: stretch; padding: 20px 22px; }
  .digestcard.unread { border-color: #3a3170; }
  .digestcard .dmain { flex: 1 1 0; min-width: 0; display: flex; flex-direction: column; gap: 8px; }
  .digestcard .dtitle { font-size: 20px; }
  .digestcard .dintro { margin: 0; color: #c9cbd6; line-height: 1.55; max-width: 780px; }
  .digestcard .drow { display: flex; gap: 10px; margin-top: 4px; flex-wrap: wrap; }
  .digestcard .drow .act { font-size: 13px; padding: 6px 12px; border-radius: 8px; text-decoration: none; }
  .act.primary { background: var(--accent); border-color: var(--accent); color: #111; font-weight: 650; }
  .digestcard .dside { flex: none; width: 250px; display: flex; flex-direction: column; gap: 8px; border-left: 1px solid var(--line); padding-left: 22px; }
  .digestcard .dwho { display: flex; align-items: center; gap: 8px; min-width: 0; }
  .digestcard .dwho span { white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
  @media (max-width: 760px) { .digestcard { flex-direction: column; } .digestcard .dside { width: auto; border-left: 0; padding-left: 0; border-top: 1px solid var(--line); padding-top: 12px; } }
  #digestHome:empty { display: none; }
  .minialerts { list-style: none; margin: 0; padding: 0; display: flex; flex-direction: column; gap: 9px; }
  .minialerts li { display: flex; gap: 10px; align-items: center; padding: 7px 0; border-top: 1px solid var(--line); }
  .minialerts li:first-child { border-top: 0; }
  .minialerts .mtxt { flex: 1 1 auto; min-width: 0; }
  .minialerts .mtop { display: flex; gap: 7px; align-items: center; font-size: 13.5px; }
  .minialerts .mtop b { font-weight: 600; } .minialerts .mtop .muted { font-size: 12.5px; white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
  .minialerts .mdetail { color: var(--muted); font-size: 12.5px; white-space: nowrap; overflow: hidden; text-overflow: ellipsis; margin-top: 2px; }
  .minialerts .mwhen { flex: none; color: var(--muted); font-size: 12px; white-space: nowrap; align-self: flex-start; padding-top: 2px; }
  .minialerts .dot { width: 8px; height: 8px; border-radius: 50%; background: var(--accent); flex: none; }
  .minialerts .dot.warning { background: var(--warn); } .minialerts .dot.success { background: var(--ok); }
  .avatar { display: inline-flex; align-items: center; justify-content: center; border-radius: 50%; overflow: hidden; flex: none; color: #0e0f13; font-weight: 700; background: #2c2f3d; }
  .avatar img { width: 100%; height: 100%; object-fit: cover; }
  .filters { display: flex; flex-wrap: wrap; gap: 8px; }
  .fchip { background: var(--panel); color: #c9cbd6; border: 1px solid #2c2f3d; border-radius: 99px; padding: 6px 14px; font: inherit; font-size: 13px; cursor: pointer; }
  .fchip.on { background: #2a2450; border-color: #5b4fb0; color: var(--text); }
  .sgrid { display: grid; grid-template-columns: repeat(auto-fill, minmax(280px, 1fr)); gap: 16px; }
  .scard { display: flex; flex-direction: column; background: var(--panel); border: 1px solid var(--line); border-radius: 14px; overflow: hidden; color: var(--text); text-decoration: none; transition: border-color .15s, transform .15s; }
  .scard:hover { border-color: #5b4fb0; transform: translateY(-1px); }
  .scard.off { opacity: .72; }
  .scard.add { align-items: center; justify-content: center; gap: 8px; min-height: 240px; border-style: dashed; background: none; color: var(--muted); font: inherit; cursor: pointer; }
  .sbanner, .pbanner { position: relative; height: 104px; background: #22242d; overflow: hidden; }
  .sbanner img, .pbanner img { width: 100%; height: 100%; object-fit: cover; display: block; }
  .plain-twitch { background: #2b2450; } .plain-kick { background: #173a2c; } .plain-youtube { background: #3d1d22; }
  .splat { position: absolute; top: 10px; left: 10px; padding: 3px 9px; border-radius: 99px; font-size: 11px; font-weight: 700; background: rgba(0,0,0,.6); color: #c4b5ff; }
  .splat.plat-kick { color: #7ee0b4; } .splat.plat-youtube { color: #ff9b9b; }
  .splat.inline { position: static; vertical-align: middle; font-size: 12px; background: #23252f; }
  .slive { position: absolute; top: 10px; right: 10px; }
  .swho { display: flex; gap: 12px; align-items: flex-end; padding: 0 16px; margin-top: -26px; position: relative; }
  .swho .avatar { border: 3px solid var(--panel); }
  .swho b { font-size: 16px; } .swho > div { padding-bottom: 4px; min-width: 0; }
  .swho .small { white-space: nowrap; overflow: hidden; text-overflow: ellipsis; max-width: 200px; }
  .sstats { display: grid; grid-template-columns: repeat(3, minmax(0, 1fr)); gap: 8px; padding: 14px 16px 16px; }
  .sstats div { display: flex; flex-direction: column; gap: 2px; }
  .pbanner { height: 150px; border-radius: 14px; }
  .phero { display: flex; flex-wrap: wrap; gap: 18px; align-items: flex-end; margin-top: -48px; padding: 0 18px; position: relative; }
  .phero .ptxt { margin-top: 56px; }
  .phero .avatar { border: 4px solid var(--bg); }
  .ptxt { flex: 1 1 300px; padding-bottom: 4px; } .ptxt a { color: #b3a6ff; text-decoration: none; }
  .ptxt h1 { margin: 4px 0; font-size: 28px; }
  .pswitch { display: flex; align-items: center; gap: 10px; padding-bottom: 8px; color: var(--muted); }
  .tabs { display: flex; gap: 4px; border-bottom: 1px solid var(--line); }
  .tabs a { padding: 10px 14px; color: var(--muted); text-decoration: none; }
  .tabs a.on { color: var(--text); box-shadow: inset 0 -2px 0 var(--accent); font-weight: 600; }
  .tabpane .settings { border: 0; padding: 0; }
  .rectable td.rthumb { width: 168px; padding-right: 14px; position: relative; }
  .rthumb img, .rthumb .nopic { display: flex; align-items: center; justify-content: center; width: 160px; height: 90px; border-radius: 8px; object-fit: cover; background: #22242d; color: var(--muted); font-size: 12px; }
  .rthumb .rlen { position: absolute; right: 20px; top: 74px; background: rgba(0,0,0,.75); border-radius: 4px; padding: 1px 5px; font-size: 11px; }
  details.more { position: relative; display: inline-block; }
  details.more > summary { list-style: none; cursor: pointer; }
  details.more > summary::-webkit-details-marker { display: none; }
  details.more .menu { position: absolute; right: 0; top: calc(100% + 6px); z-index: 20; display: flex; flex-direction: column; gap: 4px; min-width: 180px; padding: 8px; background: #1d1f28; border: 1px solid #2c2f3d; border-radius: 10px; box-shadow: 0 12px 30px rgba(0,0,0,.45); }
  details.more .menu .act { text-align: left; width: 100%; }
  .settings-layout { display: flex; flex-wrap: wrap; gap: 24px; align-items: flex-start; }
  .setnav { flex: 1 1 200px; display: flex; flex-direction: column; gap: 4px; }
  .setnav h1 { margin-bottom: 12px !important; }
  .setnav a { padding: 9px 12px; border-radius: 8px; color: #c9cbd6; text-decoration: none; }
  .setnav a.on { background: #1d1f28; color: var(--text); font-weight: 600; }
  .setpane { flex: 999 1 560px; min-width: 0; display: grid; gap: 16px; }
  .setpane > div { display: grid; gap: 16px; }
  .acts.left { justify-content: flex-start; }
  .sbanner-status { display: flex; align-items: center; gap: 12px; padding: 16px 20px; border-radius: 12px; border: 1px solid; }
  .sbanner-status b { flex: 1; font-size: 16px; }
  .sbanner-status.ok { background: rgba(60,207,145,.08); border-color: rgba(60,207,145,.35); } .sbanner-status.warn { background: rgba(242,184,75,.08); border-color: rgba(242,184,75,.35); } .sbanner-status.bad { background: rgba(255,107,107,.08); border-color: rgba(255,107,107,.35); }
  .sdot { width: 12px; height: 12px; border-radius: 50%; background: currentColor; }
  .sbanner-status.ok .sdot { color: var(--ok); } .sbanner-status.warn .sdot { color: var(--warn); } .sbanner-status.bad .sdot { color: var(--bad); }
  .statuslist { padding: 4px 18px; }
  .srow2 { padding: 14px 0; border-bottom: 1px solid var(--line); display: flex; flex-direction: column; gap: 8px; }
  .srow2:last-child { border-bottom: 0; }
  .srowtop, .srowfoot { display: flex; justify-content: space-between; gap: 8px; flex-wrap: wrap; }
  .sstate { font-weight: 600; font-size: 13px; } .sstate.ok { color: var(--ok); } .sstate.warn { color: var(--warn); } .sstate.bad { color: var(--bad); }
  .sbars { display: flex; gap: 2px; height: 26px; }
  .sbar { flex: 1; border-radius: 2px; background: #2c2f3d; } .sbar.ok { background: var(--ok); } .sbar.warn { background: var(--warn); } .sbar.bad { background: var(--bad); }
  .incident.resolved b::after { content: ' · resolved'; color: var(--ok); font-weight: 400; font-size: 13px; }
  #statusPage { display: grid; gap: 16px; } #statusPage h2 { margin: 8px 0 0; font-size: 18px; }
  @media (max-width: 760px) {
    .bigtiles { grid-template-columns: minmax(0, 1fr); }
    .mainnav { order: 3; flex-basis: 100%; justify-content: flex-start; }
    .rectable td.rthumb { display: none; }
    .sbars { gap: 1px; }
    .hstat .chip { display: none; }
    .mainnav a { padding: 6px 9px; }
    .bigtile { min-height: 0; padding: 16px; }
  }
.fcbox { margin-top: 22px; border-top: 1px solid var(--line, #2a2d36); padding-top: 14px; }
.fcstage { position: relative; max-width: 640px; margin: 10px 0; cursor: crosshair; touch-action: none; user-select: none; border-radius: 8px; overflow: hidden; }
.fcstage img { display: block; width: 100%; }
.fcrect { position: absolute; border: 2px solid #8b7cf6; box-shadow: 0 0 0 9999px rgba(0,0,0,.45); border-radius: 4px; pointer-events: none; }
.fcrect.draft { border-style: dashed; border-color: #f5c451; }
.fcrow { display: flex; gap: 8px; flex-wrap: wrap; }
.hleft { display: flex; align-items: center; gap: 14px; flex: 1 1 auto; min-width: 0; }
.syspill { display: inline-flex; align-items: center; gap: 7px; padding: 4px 11px; border-radius: 99px; font-size: 12.5px; text-decoration: none; white-space: nowrap;
  background: rgba(142,147,163,.12); color: #b8bcc8; border: 1px solid transparent; }
.syspill .sdot { width: 8px; height: 8px; border-radius: 50%; background: currentColor; }
.syspill.ok { background: rgba(60,207,145,.12); color: #7ee0b4; }
.syspill.warn { background: rgba(245,196,81,.13); color: #f5c451; border-color: rgba(245,196,81,.3); }
.syspill.bad { background: rgba(240,90,90,.14); color: #ff8a8a; border-color: rgba(240,90,90,.35); }
.syspill:hover { filter: brightness(1.15); }
/* Header, 2.3: the job that is running now (not on Home, which shows it itself) with a progress line along the header's bottom edge,
   and a new alert, once, as a second part of the status pill (on every page). */
/* (the header is position: sticky, which also anchors the progress line below) */
.hleft { flex: 0 1 auto; }
.hmid { flex: 1 1 0; display: flex; justify-content: center; min-width: 0; }
.jobpill { display: inline-flex; align-items: center; gap: 8px; max-width: 100%; padding: 4px 13px; border-radius: 99px; font-size: 12.5px; color: #cfc6ff; text-decoration: none;
  background: rgba(143,124,255,.12); border: 1px solid rgba(143,124,255,.35); white-space: nowrap; overflow: hidden; text-overflow: ellipsis; }
.jobpill:hover { background: rgba(143,124,255,.2); }
.jobpill .jdot { width: 8px; height: 8px; border-radius: 50%; background: currentColor; flex: none; }
.jobpill #jobText { overflow: hidden; text-overflow: ellipsis; } .jobpill .more { color: #9d93d9; }
.jobline { position: absolute; left: 0; bottom: -1px; height: 3px; background: var(--accent); transition: width 1s linear; border-radius: 0 2px 2px 0; }
.pillwrap { display: inline-flex; align-items: stretch; border-radius: 99px; overflow: hidden; min-width: 0; }
.pillwrap.joined .syspill { border-radius: 99px 0 0 99px; }
.alertseg { display: inline-flex; align-items: center; gap: 8px; padding: 4px 12px; font-size: 12.5px; color: #f5c451; background: rgba(245,196,81,.16); text-decoration: none;
  white-space: nowrap; border-radius: 0 99px 99px 0; max-width: 0; transition: max-width .45s ease; overflow: hidden; }
.alertseg.show { max-width: 140px; } .alertseg.wide { max-width: clamp(160px, calc(100vw - 1020px), 460px); }
header.alerting .hmid { display: none; }   /* the job pill steps aside while an alert scrolls */
.alertseg .tk { overflow: hidden; min-width: 0; width: 0; color: #f3dfa8; transition: width .45s ease; }
.alertseg.wide .tk { width: clamp(50px, calc(100vw - 1150px), 340px); }
.alertseg .tk > span { display: inline-block; padding-left: 100%; }
.alertseg.wide .tk > span { animation: tk var(--tkdur, 10s) linear 1 forwards; }
@keyframes tk { from { transform: translateX(0); } to { transform: translateX(-100%); } }
@media (max-width: 1000px) { .hmid { display: none; } .jobline { display: none; }
  .alertseg.wide { max-width: calc(100vw - 420px); } .alertseg.wide .tk { width: calc(100vw - 540px); } }
@media (max-width: 760px) {   /* phones: the brand name and status text make room for the alert */
  header.alerting .brand span, header.alerting #sysText { display: none; }
  .alertseg.wide { max-width: calc(100vw - 110px); } .alertseg.wide .tk { width: calc(100vw - 230px); } }
@media (prefers-reduced-motion: reduce) { .alertseg, .alertseg .tk, .jobline { transition: none; } .alertseg.wide .tk > span { animation: none; padding-left: 0; } }
header .mainnav { flex: 0 1 auto; justify-content: flex-end; align-items: center; }
.mainnav .logout { margin-left: 8px; background: transparent; color: #ff9b9b; border: 1px solid rgba(240,90,90,.45); border-radius: 8px; padding: 6px 12px; font: inherit; cursor: pointer; }
.mainnav .logout:hover { background: rgba(240,90,90,.12); }
.reader.confirmbox { align-items: center; padding: 24px; }
.confirmbox .rbox.small { width: min(420px, 100%); height: auto; padding: 22px; border-radius: 12px; display: block; }
.confirmbox h3 { margin: 0 0 8px; }
.confirmbox .crow { display: flex; gap: 8px; justify-content: flex-end; margin-top: 16px; }
.act.danger { color: #fff; background: #c24545; border-color: #c24545; }
@media (max-width: 760px) {
  .hleft { flex-basis: 100%; justify-content: space-between; }
  header .mainnav { justify-content: flex-start; }
}
/* ---- 2.4: clips, questions, recording settings */
.clipstab { display: grid; gap: 20px; margin-top: 18px; }
.clipset { display: grid; grid-template-columns: repeat(auto-fit, minmax(300px, 1fr)); gap: 14px; align-items: start; }
.clipset .panel p { margin: 0 0 10px; }
.cset { display: grid; gap: 12px; margin-bottom: 12px; }
.cfield { display: grid; gap: 5px; justify-items: start; } .cfield input[type=text] { width: 100%; }
.chks { display: flex; flex-wrap: wrap; gap: 6px 14px; }
.clipstab select, .clipstab input[type=text], .panes select, .panes input:not([type=checkbox]), .askform input, .askform select { background: var(--bg); color: var(--text); border: 1px solid var(--line); border-radius: 7px; padding: 5px 8px; font: inherit; font-size: 13px; max-width: 100%; }
.crechead { display: flex; flex-wrap: wrap; gap: 2px 12px; align-items: baseline; margin-bottom: 10px; font-size: 15px; }
.clipgrid { display: grid; grid-template-columns: repeat(auto-fill, minmax(min(430px, 100%), 1fr)); gap: 12px; align-items: start; }
.clip { background: var(--panel); border: 1px solid var(--line); border-radius: 12px; padding: 12px 14px; display: grid; gap: 8px; min-width: 0; }
.clip.weak { opacity: .75; }
.ctop { display: flex; gap: 8px; align-items: center; min-width: 0; } .ctop .ctitle { flex: 1; min-width: 0; font-size: 14.5px; }
.act.quiet { border-color: transparent; color: var(--muted); } .act.quiet:hover { color: var(--text); }
.cmeta { display: flex; flex-wrap: wrap; gap: 4px 10px; align-items: center; font-size: 12.5px; color: var(--muted); }
.ctag { padding: 2px 8px; border-radius: 6px; background: rgba(143,124,255,.14); color: #b3a8ff; } .ctag.live { background: rgba(255,77,90,.13); color: #ff8a93; }
.ctag.keep { background: rgba(60,207,145,.12); color: var(--ok); } .ctag.weak { background: rgba(255,255,255,.06); color: var(--muted); }
.cmade { display: flex; gap: 12px; padding: 10px; border-radius: 9px; background: var(--bg); } .cmade img { width: 68px; height: 121px; object-fit: cover; border-radius: 7px; flex: none; }
.cinfo { display: grid; gap: 6px; align-content: start; min-width: 0; }
.cacts { display: flex; flex-wrap: wrap; gap: 7px; align-items: center; } .cgroup { display: inline-flex; flex-wrap: wrap; gap: 6px; }
.looked { margin-top: 10px; color: var(--muted); font-size: 13px; } .looked summary { cursor: pointer; } .looked ul { margin: 6px 0; padding-left: 20px; }
.panel > .fcbox { margin-top: 0; border-top: 0; padding-top: 0; }
.settings .setnote { flex-basis: 100%; font-size: 12.5px; }
.panes { display: grid; gap: 16px; }
.setfield { padding: 12px 0; border-top: 1px solid var(--line); } .panel > h2 + .setfield { border-top: 0; padding-top: 4px; }
.setfield label { display: flex; justify-content: space-between; align-items: center; gap: 16px; flex-wrap: wrap; } .setfield b { font-weight: 550; } .setfield p { margin: 5px 0 0; max-width: 640px; }
.setfield input[type=number] { width: 110px; } .setfield input[type=checkbox] { width: 18px; height: 18px; accent-color: var(--accent); }
.loadbar { display: flex; height: 8px; border-radius: 6px; overflow: hidden; background: #262a33; margin-top: 12px; } .loadbar i { display: block; } .loadbar .lo { background: var(--s1); } .loadbar .lj { background: var(--s2); }
.steps { padding-left: 20px; line-height: 1.6; } .bigcode { font: 700 24px/1 ui-monospace, Consolas, monospace; letter-spacing: 3px; padding: 10px 14px; background: var(--bg); border: 1px solid var(--line); border-radius: 9px; }
.panes .act.primary, .clipstab .act.primary, .askall .act.primary { text-decoration: none; color: #111; }
.askform { display: flex; gap: 8px; flex-wrap: wrap; } .askform input { flex: 1 1 260px; padding: 8px 11px; font-size: 14px; }
.askall > p { margin: 8px 0 0; } .asklist:not(:empty) { margin-top: 14px; border-top: 1px solid var(--line); }
.askitem { border-bottom: 1px solid var(--line); } .askitem:last-child { border-bottom: 0; }
.askq { width: 100%; display: flex; justify-content: space-between; align-items: center; gap: 12px; padding: 11px 0; background: none; border: 0; color: var(--text); font: inherit; text-align: left; cursor: pointer; } .askq b { font-weight: 600; min-width: 0; }
.asktag { flex: none; font-size: 12px; padding: 2px 9px; border-radius: 99px; background: rgba(255,255,255,.07); color: var(--muted); } .asktag.ok { background: rgba(60,207,145,.12); color: var(--ok); } .asktag.watch, .asktag.wait { background: rgba(143,124,255,.15); color: #b3a8ff; } .asktag.bad { color: var(--bad); }
.askbody { padding: 0 0 14px; display: grid; gap: 10px; } .askhit { background: rgba(60,207,145,.08); border-radius: 9px; padding: 10px 12px; display: grid; gap: 4px; }
.askbody .ts { color: #b3a6ff; margin-right: 0; }
.arow.goes { cursor: pointer; } .arow.goes:hover .adetail { text-decoration: underline; }
#sysShort { display: none; }
/* ---- 2.4: phones. One header row; the pages in a floating bar that hides while scrolling down. */
.pillnav, .sheetback { display: none; }
@media (max-width: 760px) {
  body { font-size: 15px; } main { padding: 16px 14px 120px; } footer { padding-bottom: 110px; }
  header { padding: 8px 14px; flex-wrap: nowrap; min-height: 56px; } .hleft { flex: 1 1 auto; }
  header .mainnav, .jobline { display: none; } #sysText { display: none; } #sysShort { display: inline; }
  .syspill { padding: 8px 13px; font-size: 13px; } .brand { min-height: 44px; } .brand span { white-space: nowrap; }
  header.alerting .brand span { display: none; }
  .pillnav { display: flex; align-items: center; gap: 4px; position: fixed; z-index: 40; left: 50%; bottom: calc(16px + env(safe-area-inset-bottom)); transform: translateX(-50%); padding: 6px; border-radius: 99px;
    background: #20222c; border: 1px solid #33364a; box-shadow: 0 10px 30px rgba(0,0,0,.5); transition: transform .25s ease; }
  .pillnav.away { transform: translate(-50%, calc(100% + 40px)); }
  .pillnav > a, .pillnav > button { position: relative; width: 48px; height: 48px; border-radius: 99px; border: 0; background: none; color: var(--text); display: inline-flex; align-items: center; justify-content: center; padding: 0; cursor: pointer; }
  .pillnav svg { width: 22px; height: 22px; fill: none; stroke: currentColor; stroke-width: 2; stroke-linejoin: round; stroke-linecap: round; } .pillnav svg.fill { fill: currentColor; stroke: none; }
  .pillnav > a.on { background: var(--accent); color: #111; }
  .pillnav > a.psearch { width: auto; padding: 0 16px; gap: 8px; background: var(--panel); color: #b8bcc8; text-decoration: none; font-size: 14px; } .pillnav > a.psearch.on { background: var(--accent); color: #111; } .psearch svg { width: 18px; height: 18px; }
  .pdot { position: absolute; top: 9px; right: 9px; width: 9px; height: 9px; border-radius: 50%; background: #f5c451; }
  .pillline { position: absolute; left: 24px; right: 24px; top: -9px; height: 3px; border-radius: 2px; background: #2a2d38; overflow: hidden; } .pillline i { display: block; height: 100%; background: var(--accent); }
  .sheetback:not([hidden]) { display: flex; position: fixed; inset: 0; z-index: 50; background: rgba(0,0,0,.55); align-items: flex-end; }
  .sheet { width: 100%; background: var(--panel); border-top: 1px solid #2c2f3d; border-radius: 18px 18px 0 0; padding: 10px 14px calc(18px + env(safe-area-inset-bottom)); display: grid; gap: 2px; }
  .sheet a, .sheet button { display: flex; justify-content: space-between; align-items: center; min-height: 50px; padding: 0 14px; border-radius: 10px; color: var(--text); text-decoration: none; font: inherit; font-size: 16px; }
  .sheet a.on { background: #1f1b33; font-weight: 650; } .sheet .muted { font-size: 13px; } .sheet .sheetjob { color: #cfc6ff; background: rgba(143,124,255,.12); font-size: 14px; }
  .sheet .sheetout { margin-top: 8px; justify-content: center; background: none; border: 1px solid #5a3440; }
  /* touch: at least 44 px high, readable text */
  .act, .linkbtn, .fchip, .linkish, main select, main input:not([type=checkbox]) { min-height: 44px; font-size: 14px !important; } .act { display: inline-flex; align-items: center; justify-content: center; padding: 8px 14px; border-radius: 9px; }
  main select, main input:not([type=checkbox]) { font-size: 16px !important; padding: 8px 10px; } .chk { min-height: 40px; font-size: 14.5px; } .chk input { width: 20px; height: 20px; flex: none; }
  .switch { width: 52px; height: 30px; border-radius: 15px; } .switch i { width: 22px; height: 22px; top: 3px; left: 3px; } .switch.on i { left: 25px; }
  .badge, .pill, .splat, .livebadge, .slive, .plat, .ex-made { font-size: 12.5px; } .small, .rec-sub, .tile .label, .tile .sub, .stat .k, .muted.small { font-size: 13px; }
  .strip { display: grid; grid-template-columns: repeat(2, minmax(0, 1fr)); gap: 10px; overflow: visible; } .tile { min-width: 0; } .tile:last-child:nth-child(odd) { grid-column: 1 / -1; }
  .tabs, .setnav { overflow-x: auto; scrollbar-width: none; } .tabs::-webkit-scrollbar, .setnav::-webkit-scrollbar { display: none; } .tabs a { padding: 13px 12px; white-space: nowrap; }
  .settings-layout { display: block; } .setnav { flex-direction: row; margin: 0 -14px 14px; padding: 0 14px; } .setnav h1 { display: none; } .setnav a { white-space: nowrap; padding: 12px 14px; }
  .pbanner { height: 110px; } .phero .avatar { width: 72px !important; height: 72px !important; } .ptxt h1 { font-size: 24px; } .phero { margin-top: -40px; padding: 0 4px; gap: 10px 14px; } .phero .ptxt { margin-top: 0; flex-basis: 100%; } .ptxt > .small { display: inline-flex; align-items: center; min-height: 40px; }
  .settings { display: grid; gap: 14px; } .settings label { display: grid; gap: 5px; } .settings select { margin-left: 0; width: 100%; } .settings > .act, .settings > .rmconfirm { margin-left: 0; }
  #addForm, #addName { width: 100%; } .search-form input { flex-basis: 100%; }
  .cgroup { display: grid; grid-template-columns: minmax(0, 1fr); width: 100%; } .clip .cacts > .act { flex: 1 1 auto; }
  details.more .menu { right: auto; left: 0; } .foot-left { gap: 8px 16px; } .foot-left a { min-height: 44px; display: inline-flex; align-items: center; } .act.totop { width: 44px; height: 44px; }
  .io-ctrl { margin-left: 0; } .io-ctrl .act { padding: 6px 12px; } .askq { min-height: 48px; flex-wrap: wrap; gap: 6px 12px; } .askq b { flex: 1 1 100%; }
}
@media (max-width: 345px) { .pillnav > a.psearch { font-size: 0; gap: 0; padding: 0; width: 48px; } }
@media (prefers-reduced-motion: reduce) { .pillnav { transition: none; } }
</style>
</head>
<body>
<header>
  <div class="hleft">
    <a class="brand" href="#home"><img src="<?= htmlspecialchars(FAVICON) ?>" alt=""><span>Stream Recorder™</span></a>
    <span class="pillwrap" id="pillWrap"><a class="syspill" id="sysPill" href="#status" title="Open the status page"><span class="sdot"></span><span id="sysText">Checking…</span><span id="sysShort"></span></a><a class="alertseg" id="alertSeg" href="#alerts" hidden><b id="alertSegHead">New alert</b><span class="tk" id="alertSegTk"><span id="alertSegText"></span></span></a></span>
  </div>
  <div class="hmid"><a class="jobpill" id="jobPill" hidden><span class="jdot"></span><span id="jobText"></span></a></div>
  <div class="jobline" id="jobLine" hidden></div>
  <nav class="mainnav" aria-label="Pages">
    <a href="#home" data-nav="home">Home</a>
    <a href="#streamers" data-nav="streamers">Streamers</a>
    <a href="#search" data-nav="search">Search</a>
    <a href="#status" data-nav="status">Status</a>
    <a href="#settings" data-nav="settings">Settings</a>
    <a href="#" id="guideBtn" title="The guides: setting up, using the dashboard, Kick and YouTube, AI, troubleshooting">Guides</a>
    <button type="button" class="logout" id="logoutBtn" title="Log out in this browser (asks first)">Log out</button>
  </nav>
</header>
<nav class="pillnav" id="pillNav" aria-label="Pages">
  <span class="pillline" id="pillLine" hidden><i></i></span>
  <a href="#home" data-nav="home" aria-label="Home"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M4 11l8-7 8 7v9h-5v-6H9v6H4z"/></svg></a>
  <a href="#streamers" data-nav="streamers" aria-label="Streamers"><svg viewBox="0 0 24 24" aria-hidden="true"><rect x="3" y="5" width="18" height="14" rx="2"/><path d="M10 9l5 3-5 3z"/></svg></a>
  <a href="#alerts" data-nav="alerts" id="pillAlerts" aria-label="Alerts"><svg viewBox="0 0 24 24" aria-hidden="true"><path d="M6 16V11a6 6 0 0112 0v5l2 2H4z"/><path d="M10 20a2 2 0 004 0"/></svg><i class="pdot" hidden></i></a>
  <button type="button" id="pillMore" aria-label="More pages" aria-expanded="false" aria-controls="moreSheet"><svg viewBox="0 0 24 24" aria-hidden="true" class="fill"><circle cx="5" cy="12" r="2"/><circle cx="12" cy="12" r="2"/><circle cx="19" cy="12" r="2"/></svg></button>
  <a href="#search" data-nav="search" class="psearch"><svg viewBox="0 0 24 24" aria-hidden="true"><circle cx="11" cy="11" r="6"/><path d="M20 20l-4.5-4.5"/></svg>Search</a>
</nav>
<div class="sheetback" id="moreSheet" hidden><nav class="sheet" aria-label="More pages">
  <a href="#status" data-nav="status">Status<span class="muted" id="sheetStatus"></span></a>
  <a href="#settings" data-nav="settings">Settings</a>
  <a href="#settings/setup">Setup check</a>
  <a href="#" id="sheetGuides">Guides</a>
  <a class="sheetjob" id="sheetJob" hidden></a>
  <button type="button" class="sheetout" id="sheetLogout">Log out</button>
</nav></div>
<main>
  <div class="err" id="err"></div>
  <div id="notices"></div>

  <section class="view" data-view="home">
    <div class="pagehead"><h1 id="hello">Stream Recorder</h1><span class="muted" id="helloSub"></span></div>
    <div class="strip" id="strip"></div>
    <div class="bigtiles" id="bigTiles"></div>
    <div id="scanAsks"></div>
    <div id="liveNow"></div>
    <div id="digestHome"></div>
    <div class="homerow"><div id="alertsMini"></div><div id="io"></div></div>
  </section>

  <section class="view" data-view="streamers">
    <div class="pagehead">
      <h1>Streamers</h1>
      <form id="addForm" autocomplete="off">
        <label for="addName" class="u">Channel name or link</label>
        <input id="addName" placeholder="Channel name or link" maxlength="120" spellcheck="false" title="A channel name (you then pick Twitch, Kick or YouTube), or a link: twitch.tv/name, kick.com/name, youtube.com/@name">
        <label class="chk"><input type="checkbox" id="addOn" checked> record right away</label>
        <button class="act add primary" type="submit">Add streamer</button>
        <span id="addErr" class="del-err"></span>
      </form>
    </div>
    <div class="filters" id="filters"></div>
    <div class="sgrid" id="sgrid"></div>
  </section>

  <section class="view" data-view="streamer"><div id="streamerPage"></div></section>

  <section class="view" data-view="search"><div class="pagehead"><h1>Search</h1></div><div id="askBox"></div><div id="searchBox"></div></section>

  <section class="view" data-view="alerts"><div id="alerts"></div></section>

  <section class="view" data-view="status"><div id="statusPage"></div></section>

  <section class="view" data-view="settings">
    <div class="settings-layout">
      <nav class="setnav" id="setNav" aria-label="Settings sections"></nav>
      <div class="setpane">
        <div data-pane="recording"><div id="recPane" class="panes"></div></div>
        <div data-pane="ai"><div id="aiBox"></div></div>
        <div data-pane="clips"><div id="twPane" class="panes"></div></div>
        <div data-pane="youtube"><div id="momentsBox"></div><div id="ytAccounts"></div></div>
        <div data-pane="setup"><div id="setupPane"></div></div>
        <div data-pane="account"><div id="accountPane"></div></div>
      </div>
    </div>
  </section>
</main>
<footer>
  <div class="foot-left"><a href="#settings/setup">Setup check</a><a href="#" id="footGuides">Guides</a><a href="#status">Status</a><span class="muted" id="footVersion"></span><span class="muted" id="updated">Loading…</span></div>
  <div class="foot-right"><span class="foot-chip">&copy; <?= date('Y') ?> · <a href="https://github.com/LandonGam3r/stream-recorder" target="_blank" rel="noopener noreferrer">Stream Recorder™</a> · By Landon</span>
  <button class="act totop" id="toTop" type="button" title="Back to the top" aria-label="Back to the top">&uarr;</button></div>
</footer>
<script>
(function () {
  const $ = (s) => document.querySelector(s);
  const el = (tag, cls, text) => { const e = document.createElement(tag); if (cls) e.className = cls; if (text != null) e.textContent = text; return e; };
  const mb = (b) => b == null ? '–' : b >= 1073741824 ? (b / 1073741824).toFixed(2) + ' GB' : (b / 1048576).toFixed(0) + ' MB';
  const dur = (s) => { s = Math.round(s || 0); const h = Math.floor(s / 3600), m = Math.floor(s % 3600 / 60); return h ? h + 'h ' + String(m).padStart(2, '0') + 'm' : m + 'm ' + String(s % 60).padStart(2, '0') + 's'; };
  const ago = (t, now) => { if (!t) return 'never'; const d = now - t; return d < 60 ? d + 's ago' : d < 3600 ? Math.floor(d / 60) + ' min ago' : d < 86400 ? Math.floor(d / 3600) + ' h ago' : Math.floor(d / 86400) + ' d ago'; };

  function tile(label, value, sub, cls) {
    const t = el('div', 'tile');
    t.append(el('div', 'label', label));
    const v = el('div', 'value' + (cls ? ' ' + cls : ''), value);
    t.append(v);
    if (sub) t.append(el('div', 'sub', sub));
    t.title = label + ': ' + value + (sub ? '\n' + sub : ''); // full text when it's cut off
    return t;
  }

  function stat(k, v) { const s = el('div', 'stat'); s.append(el('div', 'k', k), el('div', 'v', v)); return s; }

  function logLine(line) {
    const d = el('div');
    const m = line.match(/^(\[[^\]]+\])\s?(.*)$/);
    const msg = m ? m[2] : line;
    if (m) d.append(el('span', 't', m[1] + ' '));
    let cls = '';
    if (/^ENDED/.test(msg)) cls = 'good';
    else if (/FAILED|PROBLEM|killed by the host|GAP:|[Ee]rror|failed/.test(msg)) cls = 'bad';
    else if (/WARNING|paused|Run skipped|rejected|not available|missing/.test(msg)) cls = 'warn';
    else if (/DONE|MP4 ready|LIVE|ENDED|works again|Token OK|stored encrypted/.test(msg)) cls = 'good';
    d.append(el('span', cls, msg));
    return d;
  }

  // "Read" state lives in this browser only (the dashboard never writes to the server).
  const SEEN_KEY = 'recdash-alerts-seen';
  const getSeen = () => { try { return parseFloat(localStorage.getItem(SEEN_KEY) || '0') || 0; } catch (e) { return 0; } };
  const setSeen = (v) => { try { localStorage.setItem(SEEN_KEY, String(v)); } catch (e) {} };
  let showAll = false;

  function renderAlerts(alerts, now) {
    const box = $('#alerts'); box.replaceChildren();
    if (!alerts || !alerts.length) return 0;
    const seen = getSeen();
    const fresh = alerts.filter(a => parseFloat(a.id) > seen).length;
    const card = el('div', 'panel alertscard alertspage' + (fresh ? ' hasnew' : ''));
    const head = el('div', 'panelhead');
    const h = el('h1', null, 'Alerts'); if (fresh) h.append(el('span', 'newcount', fresh + ' new'));
    const right = el('span', 'alinks');
    if (fresh) { const b = el('button', 'linkish', 'Mark all as read'); b.type = 'button'; b.onclick = () => { setSeen(parseFloat(alerts[0].id)); load(); }; right.append(b); }
    if (alerts.length > 12) { const b = el('button', 'linkish', showAll ? 'Show fewer' : 'Show all ' + alerts.length); b.type = 'button'; b.onclick = () => { showAll = !showAll; load(); }; right.append(b); }
    head.append(h, right); card.append(head);
    const ul = el('ul', 'alist' + (fresh ? ' dimold' : ''));
    (showAll ? alerts : alerts.slice(0, Math.max(12, fresh))).forEach(a => ul.append(alertRow(a, lastData, seen, true)));
    card.append(ul);
    box.append(card);
    return fresh;
  }

  function foldState() { try { return JSON.parse(localStorage.getItem('rec-folded') || '{}') || {}; } catch (e) { return {}; } }
  function saveFoldState(st) { try { localStorage.setItem('rec-folded', JSON.stringify(st)); } catch (e) {} }

  // ---- IO graph
  const IO_SERIES = [ // fixed order = stacking order (bottom first) = legend order
    { key: 1, name: 'Recording', color: 'var(--s1)' },
    { key: 0, name: 'Converting', color: 'var(--s2)' },
    { key: 2, name: 'Other (website, tools)', color: 'var(--s3)' },
  ];
  const IO_RANGES = { '1h': [3600, 60], '6h': [21600, 180], '24h': [86400, 600] }; // span, bin seconds
  let ioData = null, ioTable = false;
  let ioRange = (() => { try { return localStorage.getItem('rec-io-range') || '6h'; } catch (e) { return '6h'; } })();
  if (!IO_RANGES[ioRange]) ioRange = '6h';
  const svgEl = (tag, attrs) => { const e = document.createElementNS('http://www.w3.org/2000/svg', tag); for (const k in attrs) e.setAttribute(k, attrs[k]); return e; };
  const mbs = v => v >= 10 ? v.toFixed(0) : v >= 1 ? v.toFixed(1) : v.toFixed(2);
  const hm = t => new Date(t * 1000).toTimeString().slice(0, 5);

  async function loadIo() {
    try {
      const r = await fetch('?io=1', { credentials: 'same-origin', cache: 'no-store' });
      if (r.ok) { ioData = await r.json(); renderIo(); }
    } catch (e) {}
  }

  function ioBins() {
    const [span, bin] = IO_RANGES[ioRange];
    const end = Math.floor(ioData.now / 60) * 60;          // current (partial) minute excluded
    const start = Math.floor((end - span) / bin) * bin;
    const n = Math.ceil((end - start) / bin);
    const bins = Array.from({ length: n }, (_, i) => ({ t: start + i * bin, v: [0, 0, 0], have: 0 }));
    ioData.rows.forEach(([t, conv, rec, other]) => {
      if (t < start || t >= end) return;
      const b = bins[Math.floor((t - start) / bin)];
      b.v[0] += conv; b.v[1] += rec; b.v[2] += other; b.have++;
    });
    bins.forEach(b => { b.v = b.v.map(x => x / bin / 1048576); b.total = b.v[0] + b.v[1] + b.v[2]; }); // average MB/s
    return { bins, bin };
  }

  function renderIo() {
    const box = $('#io'); box.replaceChildren();
    if (!ioData) return;
    const card = el('div', 'card io');
    const head = el('div', 'card-head');
    head.append(el('h2', null, 'Disk IO'));
    head.append(el('span', 'updated', 'this account’s processes, MB/s averaged per ' + (IO_RANGES[ioRange][1] / 60) + ' min'));
    const right = el('div', 'io-ctrl');
    Object.keys(IO_RANGES).forEach(k => {
      const b = el('button', 'act' + (k === ioRange ? ' sel' : ''), k);
      b.onclick = () => { ioRange = k; try { localStorage.setItem('rec-io-range', k); } catch (e) {} renderIo(); };
      right.append(b);
    });
    const tb = el('button', 'act', ioTable ? 'Graph' : 'Table'); tb.onclick = () => { ioTable = !ioTable; renderIo(); }; right.append(tb);
    head.append(right); card.append(head);
    box.append(card);

    if (!ioData.rows.length) {
      card.append(el('div', 'empty pad', 'No IO data yet. It is measured by the new record.php (started from the single cron line) and appears within a minute or two.'));
      return;
    }
    const { bins } = ioBins();
    const legend = el('div', 'io-legend');
    IO_SERIES.forEach(sr => { const it = el('span', 'lg'); const sw = el('i'); sw.style.background = sr.color; it.append(sw, document.createTextNode(sr.name)); legend.append(it); });
    const lim = ioData.limit_mb;
    if (lim > 0) { const it = el('span', 'lg'); it.append(el('i', 'dash'), document.createTextNode('IO limit ' + lim + ' MB/s')); legend.append(it); }
    const last = bins.slice().reverse().find(b => b.have);
    const peak = bins.reduce((m, b) => Math.max(m, b.total), 0);
    legend.append(el('span', 'io-now', (last ? 'latest ' + mbs(last.total) + ' MB/s · ' : '') + 'peak ' + mbs(peak) + ' MB/s'));
    card.append(legend);
    const lg = ioData.log;
    if (lg && lg.minutes) {
      const p = el('div', 'rec-sub io-log', 'Highest in the last 24 h: ' + lg.peak.toFixed(1) + ' MB/s at ' + hm(lg.peak_at) + (lim > 0 ? ' · over the limit in ' + lg.over + ' of ' + lg.minutes + ' minutes' : '') + ' · ');
      const dl = el('a', null, 'Load log'); dl.href = '?loadlog=1'; dl.title = 'One line a minute for the last two weeks: average, highest 5 seconds, and what was running'; p.append(dl); card.append(p);
    }

    if (ioTable) {
      const wrap = el('div', 'io-table'); const t = el('table');
      const hr = el('tr'); ['Time'].concat(IO_SERIES.map(x => x.name), ['Total']).forEach(h => hr.append(el('th', null, h))); t.append(hr);
      bins.slice().reverse().filter(b => b.have).forEach(b => {
        const tr = el('tr'); tr.append(el('td', null, hm(b.t)));
        IO_SERIES.forEach(sr => tr.append(el('td', 'r', mbs(b.v[sr.key]))));
        tr.append(el('td', 'r', mbs(b.total))); t.append(tr);
      });
      wrap.append(t); card.append(wrap);
      return;
    }

    const plot = el('div', 'io-plot'); card.append(plot);
    const W = Math.max(320, plot.clientWidth || 900), H = 190, L = 44, R = 12, T = 10, B = 24;
    const pw = W - L - R, ph = H - T - B;
    let ymax = Math.max(peak, lim > 0 ? lim : 0) * 1.12 || 1;
    const step = [0.1, 0.2, 0.5, 1, 2, 5, 10, 20, 50, 100].find(s => ymax / s <= 5) || 200;
    ymax = Math.ceil(ymax / step) * step;
    const n = bins.length;
    const x = i => L + (n <= 1 ? 0 : i * pw / (n - 1));
    const y = v => T + ph - v / ymax * ph;
    const svg = svgEl('svg', { viewBox: `0 0 ${W} ${H}`, width: W, height: H, role: 'img', 'aria-label': 'Disk IO in MB/s over the last ' + ioRange });
    for (let v = 0; v <= ymax + 1e-9; v += step) {
      svg.append(svgEl('line', { x1: L, x2: W - R, y1: y(v), y2: y(v), class: v === 0 ? 'axis' : 'grid' }));
      const tx = svgEl('text', { x: L - 6, y: y(v) + 4, class: 'tick', 'text-anchor': 'end' }); tx.textContent = v === 0 ? '0' : v.toFixed(step < 1 ? 1 : 0); svg.append(tx);
    }
    const nT = 5;
    for (let k = 0; k <= nT; k++) {
      const i = Math.round(k * (n - 1) / nT);
      const tx = svgEl('text', { x: x(i), y: H - 6, class: 'tick', 'text-anchor': k === 0 ? 'start' : k === nT ? 'end' : 'middle' });
      tx.textContent = hm(bins[i].t); svg.append(tx);
    }
    // stacked areas, bottom first, with a surface-coloured edge between layers
    const base = new Array(n).fill(0);
    IO_SERIES.forEach(sr => {
      const top = bins.map((b, i) => base[i] + b.v[sr.key]);
      let d = 'M' + x(0) + ',' + y(top[0]);
      for (let i = 1; i < n; i++) d += 'L' + x(i) + ',' + y(top[i]);
      for (let i = n - 1; i >= 0; i--) d += 'L' + x(i) + ',' + y(base[i]);
      svg.append(svgEl('path', { d: d + 'Z', fill: sr.color, class: 'area' }));
      let e = 'M' + x(0) + ',' + y(top[0]); for (let i = 1; i < n; i++) e += 'L' + x(i) + ',' + y(top[i]);
      svg.append(svgEl('path', { d: e, class: 'edge' }));
      top.forEach((v, i) => base[i] = v);
    });
    if (lim > 0) {
      svg.append(svgEl('line', { x1: L, x2: W - R, y1: y(lim), y2: y(lim), class: 'limit' }));
      const lt = svgEl('text', { x: W - R - 4, y: y(lim) - 5, class: 'tick', 'text-anchor': 'end' }); lt.textContent = 'limit ' + lim; svg.append(lt);
    }
    // hover: crosshair + tooltip
    const cross = svgEl('line', { y1: T, y2: T + ph, class: 'cross', visibility: 'hidden' }); svg.append(cross);
    const hit = svgEl('rect', { x: L, y: T, width: pw, height: ph, fill: 'transparent' }); svg.append(hit);
    const tip = el('div', 'io-tip'); tip.style.display = 'none';
    plot.append(svg, tip);
    const move = ev => {
      const r = svg.getBoundingClientRect();
      const px = (ev.clientX - r.left) * W / r.width;
      const i = Math.max(0, Math.min(n - 1, Math.round((px - L) / pw * (n - 1))));
      const b = bins[i];
      cross.setAttribute('x1', x(i)); cross.setAttribute('x2', x(i)); cross.setAttribute('visibility', 'visible');
      tip.replaceChildren(el('div', 'tt', hm(b.t) + (IO_RANGES[ioRange][1] > 60 ? '–' + hm(b.t + IO_RANGES[ioRange][1]) : '')));
      if (!b.have) tip.append(el('div', 'muted', 'no measurement'));
      else {
        IO_SERIES.slice().reverse().forEach(sr => { const row = el('div', 'row'); const sw = el('i'); sw.style.background = sr.color; row.append(sw, el('span', null, sr.name), el('b', null, mbs(b.v[sr.key]))); tip.append(row); });
        const tr = el('div', 'row total'); tr.append(el('i'), el('span', null, 'Total'), el('b', null, mbs(b.total) + ' MB/s')); tip.append(tr);
      }
      tip.style.display = 'block';
      const left = (x(i) / W) * r.width;
      tip.style.left = Math.min(r.width - tip.offsetWidth - 4, Math.max(4, left + 12)) + 'px';
    };
    hit.addEventListener('mousemove', move);
    hit.addEventListener('mouseleave', () => { tip.style.display = 'none'; cross.setAttribute('visibility', 'hidden'); });
  }
  window.addEventListener('resize', () => { clearTimeout(window.__ioR); window.__ioR = setTimeout(renderIo, 150); });

  // ---- YouTube moments
  const MT = { text: 'Chat message contains', user: 'Message from user', burst: 'Chat burst', category: 'Category or title contains', speech: 'Streamer says (PC scan)' };
  let mUI = null;
  function buildMoments() {
    const card = el('div', 'card moments');
    const head = el('div', 'card-head'); head.append(el('h2', null, 'YouTube moments'));
    head.append(el('span', 'updated', 'scanned after each stream and right before a YouTube upload'));
    card.append(head);
    const body = el('div', 'mbody');
    body.append(el('p', 'mhelp', 'When a rule finds its moment in a recording, its label is added to the YouTube title (if ticked) and the description gets a "Moments" list with clickable timestamps (the first 60). The dashboard lists them all.'));
    const list = el('div', 'mrules'); body.append(list);
    // add form
    const f = el('form', 'mform'); f.autocomplete = 'off';
    const ch = el('select'); ch.title = 'Which streamer';
    const ty = el('select'); Object.entries(MT).forEach(([v, t]) => { const o = el('option', null, t); o.value = v; ty.append(o); });
    const val = el('input'); val.placeholder = 'e.g. raid'; val.maxLength = 100;
    const cnt = el('input'); cnt.type = 'number'; cnt.min = 2; cnt.max = 1000; cnt.value = 15; cnt.title = 'messages';
    const win = el('input'); win.type = 'number'; win.min = 5; win.max = 3600; win.value = 30; win.title = 'seconds';
    const burst = el('span', 'mburst'); burst.append('at least ', cnt, ' messages within ', win, ' s');
    const lab = el('input'); lab.placeholder = 'Label, e.g. RAID!'; lab.maxLength = 40;
    const inTitle = el('input'); inTitle.type = 'checkbox'; inTitle.checked = true;
    const tl = el('label', 'chk'); tl.append(inTitle, ' in title');
    const evr = el('input'); evr.type = 'checkbox'; const el1 = el('label', 'chk'); el1.append(evr, ' every hit'); el1.title = 'List every single hit. Otherwise at most one per minute.';
    const add = el('button', 'act add', 'Add rule'); add.type = 'submit';
    const err = el('span', 'del-err');
    const upd = () => {
      burst.style.display = ty.value === 'burst' ? '' : 'none'; el1.style.display = ty.value === 'burst' || ty.value === 'category' ? 'none' : '';
      val.placeholder = { text: 'word or phrase, e.g. raid', user: 'username', burst: 'word (optional), e.g. LUL', category: 'e.g. Just Chatting', speech: 'word or phrase, e.g. let\'s go' }[ty.value];
    };
    ty.onchange = upd; upd();
    f.append(ch, ty, val, burst, el('span', 'marrow', '→'), lab, tl, el1, add, err);
    f.onsubmit = async e => {
      e.preventDefault(); err.textContent = '';
      try {
        await post('?moments=1', { op: 'add', channel: ch.value, type: ty.value, value: val.value, count: +cnt.value, window: +win.value, label: lab.value, title: inTitle.checked, every: evr.checked });
        val.value = ''; lab.value = ''; await load();
      } catch (x) { err.textContent = x.message; }
    };
    body.append(f);
    // test
    const tr = el('div', 'mtest');
    const rec = el('select'); rec.title = 'Recording to test the rules on';
    const tb = el('button', 'act', 'Test on this recording'); tb.type = 'button';
    const out = el('div', 'mout');
    tb.onclick = async () => {
      out.replaceChildren(el('div', 'rec-sub', 'Scanning…'));
      const [c, folder] = rec.value.split('/');
      try {
        const j = await post('?moments=1', { op: 'test', channel: c, folder });
        out.replaceChildren();
        out.append(el('div', 'rec-sub', j.count ? j.count + ' moment' + (j.count === 1 ? '' : 's') + ' found' : 'No moments found with the current (switched-on) rules.'));
        const t = el('div', 'mprev'); t.append(el('span', 'k', 'YouTube title: '), el('b', null, j.title)); out.append(t);
        if (j.count) {
          const ap = el('button', 'act', 'Show these in the recording'); ap.type = 'button'; ap.title = 'The player and the text page of this recording then list these moments';
          ap.onclick = async () => { ap.disabled = true; try { await post('?moments=1', { op: 'test', apply: true, channel: c, folder }); ap.textContent = 'Done: ' + j.count + ' moments in the recording'; } catch (x) { ap.textContent = x.message; } };
          out.append(ap);
        }
        if (j.description) { const pre = el('pre', 'mdesc'); pre.textContent = j.description.trim(); out.append(el('div', 'k', 'Added to the description:'), pre); }
      } catch (x) { out.replaceChildren(el('div', 'del-err', x.message)); }
    };
    tr.append(rec, tb); body.append(tr, out);
    card.append(body);
    $('#momentsBox').append(card);
    mUI = { list, ch, rec, card };
  }
  function describeRule(r) {
    const who = r.channel ? r.channel : 'all streamers';
    const what = r.type === 'burst'
      ? 'at least ' + r.count + ' messages' + (r.value ? ' with "' + r.value + '"' : '') + ' within ' + r.window + ' s'
      : MT[r.type].toLowerCase() + ' "' + r.value + '"';
    return [who + ': ' + what, r.label + (r.title ? ' (title + description)' : ' (description)')];
  }
  function renderMoments(data) {
    if (!data.moments) return;
    if (!mUI) buildMoments();
    if (!data.moments.available) { mUI.card.style.display = 'none'; return; }
    mUI.card.style.display = '';
    const a = document.activeElement;
    // streamer + recording choices (kept as chosen)
    if (!(a && a.closest && a.closest('#momentsBox'))) {
      const keep1 = mUI.ch.value, keep2 = mUI.rec.value;
      mUI.ch.replaceChildren(Object.assign(el('option', null, 'All streamers'), { value: '' }), ...data.channels.map(c => Object.assign(el('option', null, c.name), { value: c.name })));
      mUI.ch.value = keep1;
      const recs = [];
      data.channels.forEach(c => c.recordings.forEach(r => { if (r.files['chat.txt'] || r.files['video.mp4']) recs.push([c.name + '/' + r.folder, c.name + ' · ' + (r.started ? r.started.slice(0, 10) : '') + ' · ' + (r.title || r.folder)]); }));
      mUI.rec.replaceChildren(...recs.map(([v, t]) => Object.assign(el('option', null, t.length > 70 ? t.slice(0, 69) + '…' : t), { value: v })));
      if (keep2) mUI.rec.value = keep2;
    }
    const sig = JSON.stringify(data.moments.rules);
    if (mUI.sig === sig) return;
    mUI.sig = sig;
    mUI.list.replaceChildren();
    if (!data.moments.rules.length) mUI.list.append(el('div', 'rec-sub', 'No rules yet - add one below.'));
    data.moments.rules.forEach(r => {
      const row = el('div', 'mrule' + (r.enabled ? '' : ' off'));
      const sw = el('button', 'switch' + (r.enabled ? ' on' : '')); sw.append(el('i')); sw.title = r.enabled ? 'On - click to switch off' : 'Off - click to switch on';
      sw.onclick = async () => { try { await post('?moments=1', { op: 'toggle', id: r.id, enabled: !r.enabled }); await load(); } catch (x) {} };
      const [w, l] = describeRule(r);
      const txt = el('div', 'mtxt'); txt.append(el('span', null, w), el('span', 'marrow', ' → '), el('b', null, l));
      if (r.type !== 'burst' && r.type !== 'category') {
        const ev = el('button', 'act' + (r.every ? ' on' : ''), r.every ? 'every hit' : 'one per minute'); ev.title = r.every ? 'Lists every hit - click for at most one per minute' : 'At most one per minute - click to list every hit';
        ev.onclick = async () => { try { await post('?moments=1', { op: 'every', id: r.id, every: !r.every }); await load(true); } catch (x) {} }; txt.append(' ', ev);
      }
      const del = el('button', 'act del', 'Delete');
      del.onclick = async () => { try { await post('?moments=1', { op: 'delete', id: r.id }); await load(); } catch (x) {} };
      row.append(sw, txt, del); mUI.list.append(row);
    });
  }

  let lastData = null, pendingDelete = null, deleteError = null, deleting = false;
  let pendingYt = null, ytError = null, ytBusy = false, ytCancelErr = null;
  const token = document.querySelector('meta[name="dash-token"]').content;

  async function post(url, body) {
    const r = await fetch(url, { method: 'POST', credentials: 'same-origin', cache: 'no-store',
      headers: { 'Content-Type': 'application/json', 'X-Dashboard-Token': token }, body: JSON.stringify(body) });
    const j = await r.json().catch(() => ({ ok: false, error: 'HTTP ' + r.status }));
    if (!j.ok) throw new Error(j.error || 'HTTP ' + r.status);
    return j;
  }

  // ---- streamers: add, switch on/off, settings, remove
  let pendingStop = null, pendingRemove = null, streamerError = {};
  async function streamerAction(channel, body) {
    delete streamerError[channel];
    try { await post('?streamers=1', Object.assign({ channel }, body)); }
    catch (e) { streamerError[channel] = e.message; }
    pendingStop = pendingRemove = null;
    await load(true);
  }
  $('#addForm').addEventListener('submit', async e => {
    e.preventDefault();
    const name = $('#addName').value.trim(); // the server reads names and Twitch / Kick / YouTube links
    $('#addErr').textContent = '';
    if (!name) return;
    // A bare name: look it up on all three, then ask which one. A link or "kick:name" goes straight in.
    if (/^@?[A-Za-z0-9._-]{2,40}$/.test(name) && lastData && lastData.platforms_ready) return choosePlatform(name);
    addStreamer(name);
  });
  async function addStreamer(key) {
    try {
      await post('?streamers=1', { op: 'add', channel: key, enabled: $('#addOn').checked });
      $('#addName').value = '';
      await load();
    } catch (err) { $('#addErr').textContent = err.message; }
  }
  /** The platform picker for a bare name: where it was found (and whether it's live), one click to add. */
  async function choosePlatform(name) {
    const ov = el('div', 'reader'); ov.setAttribute('role', 'dialog'); ov.setAttribute('aria-modal', 'true');
    const box = el('div', 'rbox pick'), head = el('div', 'rhead');
    head.append(el('span', 'rtitle', 'Add "' + name.replace(/^@/, '') + '" from…'));
    const x = el('button', 'act', '✕ Close'); head.append(x);
    const body = el('div', 'rbody'); body.append(el('p', 'muted', 'Looking for this name on Twitch, Kick and YouTube…'));
    box.append(head, body); ov.append(box);
    const close = () => { ov.remove(); document.body.style.overflow = ''; document.removeEventListener('keydown', esc); };
    const esc = e => { if (e.key === 'Escape') close(); };
    x.onclick = close; ov.addEventListener('click', e => { if (e.target === ov) close(); });
    document.addEventListener('keydown', esc); document.body.style.overflow = 'hidden'; document.body.append(ov);
    let j;
    try { j = await post('?lookup=1', { name }); }
    catch (e) { body.replaceChildren(el('p', 'del-err', e.message)); return; }
    body.replaceChildren();
    const have = new Set((lastData.channels || []).map(c => c.name));
    const labels = { twitch: 'Twitch', kick: 'Kick', youtube: 'YouTube' };
    let any = false;
    Object.entries(j.found).forEach(([p, r]) => {
      const row = el('div', 'pick-row');
      const b = el('button', 'act' + (r.found ? ' add' : ''), labels[p]);
      const info = el('span', r.found ? null : 'muted');
      if (!r.key) { b.disabled = true; info.textContent = 'not a valid ' + labels[p] + ' name'; }
      else if (have.has(r.key)) { b.disabled = true; info.textContent = 'already in your list'; }
      else if (r.found === true) { any = true; info.textContent = 'found: ' + r.display + (r.live ? ' · live now' : ''); }
      else if (r.found === null) info.textContent = 'could not check (' + labels[p] + ' didn\'t answer) - add anyway?';
      else info.textContent = 'no channel with this name';
      if (r.found === false && r.key) b.disabled = true;
      b.onclick = () => { close(); addStreamer(r.key); };
      row.append(b, info);
      body.append(row);
    });
    const unsure = Object.values(j.found).some(r => r.found === null && r.key && !have.has(r.key));
    body.append(el('p', 'muted', any ? 'Pick one; add the name again to record it on another platform too.'
      : unsure ? 'Not found where it could be checked. If you know it exists on a platform that didn\'t answer, add it anyway, or paste a link.'
      : 'Not found anywhere. Check the spelling, or paste a link to the channel.'));
  }

  // ---- Kick / YouTube Live: can this server reach them?
  let platBusy = false, platErr = null, platBox = null;   // lives in the Setup check window
  function renderPlatTest(data) {
    const box = platBox; if (!box) return; box.replaceChildren();
    if (!data.platforms_ready) return;
    const t = data.platform_test;
    const usesOther = data.channels.some(c => c.platform && c.platform.platform !== 'twitch');
    const b = el('button', 'act', platBusy ? 'Testing…' : 'Test Kick / YouTube access');
    b.disabled = platBusy;
    b.title = 'Checks whether this server can reach Kick, YouTube Live, Twitch viewer counts and the emote services';
    b.onclick = async () => {
      platBusy = true; platErr = null; renderPlatTest(lastData);
      try { const j = await post('?platformtest=1', { op: 'run' }); lastData.platform_test = j.test; }
      catch (e) { platErr = e.message; }
      platBusy = false; renderPlatTest(lastData);
    };
    const row = el('div', 'plat-test');
    row.append(b);
    if (t && t.rows) {
      Object.entries(t.rows).forEach(([k, r]) => {
        const name = { kick: 'Kick', youtube: 'YouTube Live', viewers: 'Viewer counts', emotes: 'Emote pictures' }[k] || k;
        const it = el('span', 'plat-res ' + (r.ok === true ? 'ok' : r.ok === false ? 'bad' : 'warn'), name + ': ' + (r.ok === true ? 'works' : r.ok === false ? (k === 'kick' || k === 'youtube' ? 'blocked' : 'not working') : 'not sure'));
        it.title = r.detail; row.append(it);
      });
      row.append(el('span', 'muted', 'tested ' + ago(t.checked, Math.max(data.now, t.checked))));
    } else if (usesOther) row.append(el('span', 'muted', 'not tested yet'));
    if (platErr) row.append(el('span', 'del-err', platErr));
    box.append(row);
    if (t && t.rows) {
      const bad = Object.entries(t.rows).filter(([, r]) => r.ok !== true);
      if (bad.length) { const d = el('div', 'rec-sub plat-detail'); bad.forEach(([, r]) => d.append(el('div', null, r.detail))); box.append(d); }
    }
  }
  const STORAGE_PRESETS = [['0/0', 'Keep video forever'], ['7/0', 'Video: delete after 7 days'], ['30/0', 'Video: delete after 30 days'],
    ['90/0', 'Video: delete after 90 days'], ['365/0', 'Video: delete after a year'], ['0/5', 'Video: keep the newest 5'],
    ['0/10', 'Video: keep the newest 10'], ['0/25', 'Video: keep the newest 25']];
  async function footageAction(c, r, body) {
    const key = c.name + '/' + r.folder;
    deleting = true; deleteError = null; render(lastData);
    try { await post('?footage=1', Object.assign({ channel: c.name, folder: r.folder }, body)); if (body.op === 'delete') pendingDelete = null; }
    catch (e) { deleteError = e.message; pendingDelete = key; }
    deleting = false;
    await load();
  }

  // ---- search the text of all recordings
  const SEARCH_KINDS = [['chat', 'Chat'], ['speech', 'Spoken words'], ['summary', 'Summaries'], ['title', 'Titles'], ['bookmark', 'Bookmarks']];
  let searchState = { q: '', busy: false, res: null, err: null, by: 'text', in: '', kinds: SEARCH_KINDS.map(k => k[0]) };
  function buildSearch() {
    const box = $('#searchBox'); box.replaceChildren();
    const card = el('div', 'card search-card');
    const head = el('div', 'search-head');
    head.append(el('h2', null, 'Search all recordings'));
    const form = el('form', 'search-form'); form.autocomplete = 'off';
    const inp = el('input'); inp.type = 'search'; inp.placeholder = searchState.by === 'name' ? 'A username…' : 'A word or phrase…'; inp.value = searchState.q; inp.maxLength = 100; inp.spellcheck = false; inp.id = 'searchQ';
    const by = el('select'); [['text', 'in the text'], ['name', 'by username']].forEach(([v, t]) => { const o = el('option', null, t); o.value = v; by.append(o); }); by.value = searchState.by;
    by.title = 'Search the words, or everything a chatter wrote';
    by.onchange = () => { searchState.by = by.value; inp.placeholder = by.value === 'name' ? 'A username…' : 'A word or phrase…'; };
    const where = el('select'); where.id = 'searchIn'; const o0 = el('option', null, 'All streamers'); o0.value = ''; where.append(o0);
    (lastData ? lastData.channels : []).forEach(c => { const o = el('option', null, c.platform && c.platform.platform !== 'twitch' ? c.platform.label + ' ' + c.platform.name : c.name); o.value = c.name; where.append(o); });
    where.value = searchState.in; where.onchange = () => { searchState.in = where.value; };
    const go = el('button', 'act add', searchState.busy ? 'Searching…' : 'Search'); go.type = 'submit'; go.disabled = searchState.busy;
    form.append(inp, by, where, go);
    form.onsubmit = e => { e.preventDefault(); runSearch(inp.value.trim()); };
    head.append(form);
    card.append(head);
    const kinds = el('div', 'search-kinds');
    SEARCH_KINDS.forEach(([k, label]) => {
      const l = el('label', 'chk'); const cb = el('input'); cb.type = 'checkbox'; cb.checked = searchState.kinds.includes(k);
      cb.onchange = () => { searchState.kinds = SEARCH_KINDS.map(x => x[0]).filter(x => x === k ? cb.checked : searchState.kinds.includes(x)); };
      l.append(cb, ' ' + label); kinds.append(l);
    });
    kinds.append(el('span', 'muted', 'Text stays searchable after a video is deleted.'));
    card.append(kinds);
    if (searchState.err) card.append(el('div', 'del-err pad', searchState.err));
    if (searchState.res) card.append(searchResults(searchState.res));
    box.append(card);
  }
  async function runSearch(q) {
    if (q.length < 2) { searchState.err = 'Type at least 2 characters.'; buildSearch(); return; }
    searchState.q = q; searchState.busy = true; searchState.err = null; buildSearch();
    try {
      const u = '?search=1&q=' + encodeURIComponent(q) + '&by=' + searchState.by + '&in=' + encodeURIComponent(searchState.in) + '&kinds=' + searchState.kinds.join(',');
      const r = await fetch(u, { credentials: 'same-origin' });
      const j = await r.json().catch(() => ({ ok: false, error: 'HTTP ' + r.status }));
      if (!j.ok) throw new Error(j.error || 'HTTP ' + r.status);
      searchState.res = j;
    } catch (e) { searchState.err = e.message; searchState.res = null; }
    searchState.busy = false; buildSearch();
  }
  function searchResults(j) {
    const wrap = el('div', 'search-res');
    const kindName = { chat: 'chat', speech: 'spoken', summary: 'summary', title: 'title', bookmark: 'bookmark' };
    wrap.append(el('div', 'rec-sub', j.hits.length ? j.hits.length + (j.more ? '+' : '') + ' found in ' + new Set(j.hits.map(h => h.channel + '/' + h.folder)).size + ' recording(s)'
      + (j.more ? ' - showing the first ones (newest recordings first); narrow the search for more' : '') : 'Nothing found in ' + j.total + ' recording(s).'));
    const q = searchState.q.toLowerCase();
    const mark = (parent, text) => {
      if (searchState.by === 'name') { parent.append(text); return; }
      const lo = text.toLowerCase(); let i = 0, k;
      while ((k = lo.indexOf(q, i)) !== -1) { if (k > i) parent.append(text.slice(i, k)); parent.append(el('mark', null, text.slice(k, k + q.length))); i = k + q.length; }
      if (i < text.length) parent.append(text.slice(i));
    };
    let group = null, gkey = '';
    j.hits.forEach(h => {
      const key = h.channel + '/' + h.folder;
      if (key !== gkey) {
        gkey = key; group = el('div', 'search-group');
        const t = el('div', 'search-rec');
        const chan = (lastData && lastData.channels.find(c => c.name === h.channel)) || null;
        const who = chan && chan.platform && chan.platform.platform !== 'twitch' ? chan.platform.label + ' ' + chan.platform.name : h.channel;
        t.append(el('b', null, h.title || h.folder), el('span', 'muted', ' · ' + who + (h.started ? ' · ' + h.started.slice(0, 16) : '') + (h.text_only ? ' · text only' : '')));
        const tl = el('a', 'act', 'Text'); tl.href = '?ch=' + encodeURIComponent(h.channel) + '&text=' + encodeURIComponent(h.folder); tl.target = '_blank'; tl.rel = 'noopener';
        t.append(' ', tl);
        group.append(t); wrap.append(group);
      }
      const row = el('div', 'search-hit');
      const tab = h.kind === 'speech' ? 'speech' : h.kind === 'chat' ? 'chat' : h.kind === 'bookmark' ? 'moments' : 'summary';
      const textUrl = '?ch=' + encodeURIComponent(h.channel) + '&text=' + encodeURIComponent(h.folder) + '#tab=' + tab + (h.t != null ? '&t=' + Math.floor(h.t) : '') + '&q=' + encodeURIComponent(searchState.by === 'name' ? '' : searchState.q);
      const time = el('a', 'search-t', h.t != null ? hms(h.t) : '—');
      if (h.t != null && h.video) { time.href = '?ch=' + encodeURIComponent(h.channel) + '&play=' + encodeURIComponent(h.folder) + '#t=' + Math.max(0, Math.floor(h.t) - 5); time.title = 'Play from here'; }
      else { time.href = textUrl; time.title = 'Show it in the text view'; }
      time.target = '_blank'; time.rel = 'noopener';
      const body = el('a', 'search-body'); body.href = textUrl; body.target = '_blank'; body.rel = 'noopener'; body.title = 'Show it with what was around it';
      (h.before || []).forEach(x => body.append(el('div', 'ctx', x)));
      const main = el('div', 'hit');
      main.append(el('span', 'kind k-' + h.kind, kindName[h.kind]));
      if (h.name) { main.append(el('b', null, h.name + ': ')); }
      mark(main, h.text);
      body.append(main);
      (h.after || []).forEach(x => body.append(el('div', 'ctx', x)));
      row.append(time, body);
      group.append(row);
    });
    return wrap;
  }
  function hms(s) { s = Math.max(0, Math.floor(s)); const h = Math.floor(s / 3600), m = Math.floor(s % 3600 / 60), x = s % 60; return (h ? h + ':' + String(m).padStart(2, '0') : m) + ':' + String(x).padStart(2, '0'); }

  // ---- PC scan
  const SCAN_ACTIVE = ['requested', 'preparing', 'ready', 'scanning'];
  const SCAN_TEXT = { ask: 'waiting for your choice', requested: 'starting - the server prepares the sound at the next cron run',
    preparing: 'the server is preparing the sound', ready: 'sound ready - continue on the scan page', scanning: 'scanning on your PC',
    done: 'done', skipped: 'skipped', cancelled: 'cancelled', failed: 'failed' };
  let scanErr = {};
  function langName(code) {
    if (!code) return '';
    try { return new Intl.DisplayNames(['en'], { type: 'language' }).of(code) || code; } catch (e) { return code; }
  }
  function scanLine(c, r) {
    const sc = r.scan, d = el('div', 'rec-sub');
    let t = 'PC scan: ' + (SCAN_TEXT[sc.state] || sc.state);
    if (sc.state === 'scanning' && sc.pieces) t += ' (' + sc.done + ' of ' + sc.pieces + ' pieces)';
    if (sc.state === 'preparing' && sc.prep && sc.prep.total) t += ' (' + Math.min(100, Math.floor(100 * sc.prep.done / sc.prep.total)) + '%' + (sc.prep.speed ? ', max ' + sc.prep.speed + '× real time' : '') + ')';
    if (sc.note && SCAN_ACTIVE.includes(sc.state)) t += ' · ' + sc.note;
    if (sc.state === 'failed' && sc.error) t += ' · ' + sc.error;
    d.textContent = t;
    const subs = sc.outputs.filter(o => o.kind === 'subs').map(o => o.original ? 'spoken' + (o.lang ? ' (' + langName(o.lang) + ')' : '') : langName(o.lang));
    const chat = sc.outputs.filter(o => o.kind === 'chat').map(o => langName(o.lang));
    if (subs.length) d.append(' · subtitles: ' + subs.join(', '));
    if (chat.length) d.append(' · chat in ' + chat.join(', '));
    const txt = sc.outputs.find(o => o.kind === 'text');
    if (txt) {
      const l = el('a', null, 'text version'); l.href = '?ch=' + encodeURIComponent(c.name) + '&file=' + encodeURIComponent(r.folder) + '&name=transcript.txt';
      l.target = '_blank'; l.rel = 'noopener'; l.title = 'What the streamer said and the chat, in order, with translations';
      d.append(' · ', l);
    }
    if (SCAN_ACTIVE.includes(sc.state)) {
      const x = el('button', 'linkbtn', 'cancel'); x.title = 'Stop this scan; a waiting YouTube upload goes ahead without it';
      x.onclick = () => scanAction('cancel', c.name, r.folder);
      d.append(' · ', x);
    }
    const key = c.name + '/' + r.folder;
    if (scanErr[key]) d.append(el('div', 'del-err', scanErr[key]));
    return d;
  }
  // ---- AI summary: per recording
  const AI_ACTIVE = ['queued', 'pictures', 'submitted'];
  const AI_TEXT = { queued: 'waiting', pictures: 'taking pictures from the video', submitted: 'Claude is writing it', done: 'ready',
                    failed: 'failed', cancelled: 'cancelled' };
  let openSummary = null;
  const aiErr = {}, aiCache = {};
  const aiSource = ai => ai.source === 'chrome' ? 'Chrome\'s built-in AI (on your PC)' : (ai.model || 'Claude');
  function aiLine(c, r) {
    const ai = r.ai, d = el('div', 'rec-sub');
    let t = 'AI summary: ' + (AI_TEXT[ai.state] || ai.state);
    if (ai.note && AI_ACTIVE.includes(ai.state) && ai.note !== AI_TEXT[ai.state]) t += ' · ' + ai.note;
    if (ai.state === 'failed' && ai.error) t += ' · ' + ai.error;
    d.textContent = t;
    if (AI_ACTIVE.includes(ai.state)) {
      const x = el('button', 'linkbtn', 'cancel'); x.title = 'Stop making this summary';
      x.onclick = () => aiAction('cancel', c.name, r.folder);
      d.append(' · ', x);
    } else if (ai.state === 'failed' || ai.state === 'cancelled') {
      const x = el('button', 'linkbtn', 'try again'); x.onclick = () => summarize(c, r);
      d.append(' · ', x);
    }
    const key = c.name + '/' + r.folder;
    if (aiErr[key]) d.append(el('div', 'del-err', aiErr[key]));
    return d;
  }
  async function aiAction(op, channel, folder, extra) {
    const key = channel + '/' + folder;
    delete aiErr[key];
    try { await post('?aisummary=1', Object.assign({ op, channel, folder }, extra || {})); } catch (e) { aiErr[key] = e.message; }
    await load();
  }
  function summarize(c, r, forcePc) {
    const k = lastData.ai_summary.key;
    if (!forcePc && (k.set || k.pending)) { openSummary = null; aiAction('queue', c.name, r.folder); return; }
    window.open('?ch=' + encodeURIComponent(c.name) + '&scan=' + encodeURIComponent(r.folder) + '&summary=1', '_blank', 'noopener');
  }
  // Markdown from the summary, built as elements (never as HTML): headings, bullets, **bold**, *italic*,
  // and [h:mm:ss] times that open the player at that point. Links stay plain text.
  function mdRender(md, playUrl) {
    const box = el('div', 'md');
    let ul = null;
    const inline = (parent, s) => {
      const re = /(\*\*[^*]+\*\*|\*[^*\s][^*]*\*|\[\d{1,2}:\d{2}:\d{2}\])/g;
      let last = 0, m;
      while ((m = re.exec(s))) {
        if (m.index > last) parent.append(s.slice(last, m.index));
        const tok = m[0];
        if (tok.startsWith('**')) parent.append(el('b', null, tok.slice(2, -2)));
        else if (tok.startsWith('[')) {
          const p = tok.slice(1, -1).split(':').map(Number), secs = p[0] * 3600 + p[1] * 60 + p[2];
          if (playUrl) { const a = el('a', 'ts', tok.slice(1, -1)); a.href = playUrl + '#t=' + secs; a.target = '_blank'; a.rel = 'noopener'; a.title = 'Play from here'; parent.append(a); }
          else parent.append(el('span', 'ts', tok.slice(1, -1)));
        } else parent.append(el('i', null, tok.slice(1, -1)));
        last = re.lastIndex;
      }
      if (last < s.length) parent.append(s.slice(last));
    };
    for (const raw of String(md).split('\n')) {
      const line = raw.replace(/\s+$/, '');
      let m;
      if (!line.trim()) { ul = null; continue; }
      if ((m = /^(#{1,4})\s+(.*)$/.exec(line))) { ul = null; const h = el(m[1].length === 1 ? 'h3' : 'h4'); inline(h, m[2]); box.append(h); continue; }
      if ((m = /^\s*[-*•]\s+(.*)$/.exec(line))) { if (!ul) { ul = el('ul'); box.append(ul); } const li = el('li'); inline(li, m[1]); ul.append(li); continue; }
      ul = null; const p = el('p'); inline(p, line); box.append(p);
    }
    return box;
  }
  /** Chapters and thumbnail from the summary; the clips have their own tab. */
  function extrasBox(c, r) {
    const x = r.extras, box = el('div', 'extras');
    const fileUrl = n => '?ch=' + encodeURIComponent(c.name) + '&file=' + encodeURIComponent(r.folder) + '&name=' + encodeURIComponent(n);
    if (x.thumbnail) {
      const th = el('div', 'ex-thumb');
      const img = el('img'); img.src = fileUrl('thumbnail.jpg') + '&v=' + x.thumbnail; img.alt = 'Thumbnail'; img.loading = 'lazy';
      const a = el('a'); a.href = fileUrl('thumbnail.jpg') + '&dl=1'; a.title = 'Download the thumbnail'; a.append(img);
      th.append(a, el('div', 'rec-sub', 'Thumbnail' + (x.thumbnail_text ? ': "' + x.thumbnail_text + '"' : '') + (r.youtube && r.youtube.thumbnail ? ' · YouTube: ' + r.youtube.thumbnail : '') + (x.thumbnail_note ? ' · ' + x.thumbnail_note : '')));
      box.append(th);
    }
    const side = el('div', 'ex-side');
    if (x.chapters && x.chapters.length) {
      const d = el('details'); d.append(el('summary', null, 'YouTube chapters (' + x.chapters.length + ')' + (r.youtube ? '' : ' - added when it is uploaded')));
      const ul = el('ul'); x.chapters.forEach(([t, title]) => ul.append(el('li', null, hms(t) + ' ' + title))); d.append(ul); side.append(d);
    }
    const nc = (x.clips || []).length + (x.live || []).filter(l => l.state === 'made').length;
    if (nc) { const a = el('a', 'act', nc + ' clip' + (nc === 1 ? '' : 's') + ' \u203a'); a.href = '#s/' + encodeURIComponent(c.name) + '/clips'; a.title = 'Watch, rename, cut and upload them on the Clips tab'; const d = el('div'); d.append(a); side.append(d); }
    box.append(side);
    return box;
  }
  // ---- clips: one tab per streamer (Claude's picks, live Twitch clips, what was cut and uploaded)
  const clipUi = {};           // choices per clip, kept while the page refreshes: { title, layout, upload, edit }
  let clipErr = {}, clipBusy = {}, clipSetMsg = {};
  const option = (v, t) => { const o = el('option', null, t); o.value = v; return o; };
  const pickList = (list, val, on, title) => { const s = el('select'); list.forEach(([v, t]) => s.append(option(v, t))); s.value = val; if (s.selectedIndex < 0) s.selectedIndex = 0; if (title) { s.title = title; s.setAttribute('aria-label', title); } s.onchange = () => on(s.value); return s; };
  async function clipAction(c, r, body, key) {
    delete clipErr[key]; clipBusy[key] = true; render(lastData);
    try { await post('?aiextra=1', Object.assign({ channel: c.name, folder: r.folder }, body)); if (clipUi[key]) delete clipUi[key].edit; } catch (e) { clipErr[key] = e.message; }
    delete clipBusy[key];
    await load(true);
  }
  function clipCard(c, r, s) {   // s: { key, t, len, title, from, tag, live, index, url, verdict, note, state }
    const ui = clipUi[s.key] = clipUi[s.key] || {};
    const fileUrl = n => '?ch=' + encodeURIComponent(c.name) + '&file=' + encodeURIComponent(r.folder) + '&name=' + encodeURIComponent(n);
    const accts = lastData.youtube_accounts || [];
    const made = ((r.extras || {}).made || []).filter(m => s.live ? m.live === s.live : !m.live && m.i === s.index);
    const card = el('div', 'clip' + (s.verdict === 'weak' ? ' weak' : ''));
    const top = el('div', 'ctop');
    const time = el('a', 'ex-t', hms(s.t));
    if (r.playable) { time.href = '?ch=' + encodeURIComponent(c.name) + '&play=' + encodeURIComponent(r.folder) + '#t=' + Math.max(0, s.t - 3); time.target = '_blank'; time.rel = 'noopener'; time.title = 'Watch this moment in the recording'; }
    top.append(time);
    const title = ui.title != null ? ui.title : s.title;
    if (ui.edit) {
      const inp = el('input', 'ctitle'); inp.type = 'text'; inp.maxLength = 80; inp.value = title; inp.setAttribute('aria-label', 'Title'); inp.oninput = () => { ui.title = inp.value; };
      const ok = el('button', 'act', 'OK'); ok.onclick = () => { ui.edit = false; render(lastData); };
      inp.onkeydown = e => { if (e.key === 'Enter') { inp.blur(); ok.onclick(); } };
      top.append(inp, ok);
      setTimeout(() => { if (document.activeElement === document.body) inp.focus(); }, 0);
    } else {
      top.append(el('b', 'ctitle', title || '(no title)'));
      if (r.playable && s.state !== 'checking') { const ed = el('button', 'act quiet', 'Rename'); ed.title = 'Change the title for the clip, the Short and its thumbnail'; ed.onclick = () => { ui.edit = true; if (ui.title == null) ui.title = s.title; render(lastData); }; top.append(ed); }
    }
    card.append(top);
    const meta = el('div', 'cmeta');
    meta.append(el('span', 'ctag ' + (s.live ? 'live' : 'pick'), s.tag), el('span', null, s.len ? s.len + ' s' : ''));
    if (s.verdict) meta.append(el('span', 'ctag ' + s.verdict, s.verdict === 'keep' ? 'Claude: worth keeping' : 'Claude: weak'));
    if (s.note) meta.append(el('span', 'cnote', s.note));
    card.append(meta);
    // What exists already
    made.forEach(m => {
      const row = el('div', 'cmade');
      if (m.thumb) { const im = el('img'); im.src = fileUrl('clips/' + m.id + '.jpg') + '&v=' + m.thumb; im.alt = 'Thumbnail of the Short'; im.loading = 'lazy'; row.append(im); }
      const info = el('div', 'cinfo');
      const kind = m.kind === 'short' ? 'Short' + (m.layout === 'facecam' ? ' (face cam + game)' : '') : 'Clip';
      const st = m.state === 'done' ? (m.youtube && m.youtube.url ? 'on YouTube (' + (m.youtube.privacy || 'private') + ')' : m.upload ? 'uploading to ' + m.upload : 'ready') : ({ queued: 'waiting: cut when nothing is recording', cutting: 'being cut…', failed: 'failed' }[m.state] || m.state);
      const line = el('div'); line.append(el('b', null, kind), ' ', el('span', 'ex-made ' + m.state, st)); info.append(line);
      if (m.title !== title && m.title) info.append(el('div', 'rec-sub', m.title));
      if (m.error) info.append(el('div', 'rec-sub', m.error));
      if (m.youtube && m.youtube.thumbnail && m.youtube.thumbnail !== 'set') info.append(el('div', 'rec-sub', 'Thumbnail ' + m.youtube.thumbnail));
      const acts = el('div', 'cacts');
      if (m.file) {
        const w = el('a', 'act', 'Watch'); w.href = fileUrl('clips/' + m.id + '.mp4'); w.target = '_blank'; w.rel = 'noopener';
        const dl = el('a', 'act', 'Download'); dl.href = fileUrl('clips/' + m.id + '.mp4') + '&dl=1'; acts.append(w, dl);
      }
      if (m.youtube && m.youtube.url) { const y = el('a', 'act', 'YouTube'); y.href = m.youtube.url; y.target = '_blank'; y.rel = 'noopener noreferrer'; acts.append(y); }
      else {
        if (ui.title != null && ui.title.trim() && ui.title.trim() !== m.title && m.state !== 'failed' && !ui.edit) { const rn = el('button', 'act', 'Use the new title'); rn.title = 'The thumbnail is made again with it'; rn.onclick = () => clipAction(c, r, { op: 'clip_change', id: m.id, title: ui.title }, s.key); acts.append(rn); }
        if (m.state === 'done' && !m.upload && accts.length) {
          const up = ui.upload && accts.some(a => a.name === ui.upload) ? ui.upload : accts[0].name;
          const b = el('button', 'act', 'Upload to YouTube'); b.onclick = () => clipAction(c, r, { op: 'clip_change', id: m.id, title: ui.title || '', upload: accts.length > 1 ? (ui.upload || up) : up }, s.key); acts.append(b);
          if (accts.length > 1) acts.append(pickList(accts.map(a => [a.name, a.name]), up, v => { ui.upload = v; }, 'YouTube account'));
        }
      }
      if (m.state !== 'cutting') { const del = el('button', 'act del', 'Delete'); del.title = 'Delete this ' + (m.kind === 'short' ? 'Short' : 'clip') + ' from the server' + (m.youtube ? ' (it stays on YouTube)' : ''); del.onclick = () => clipAction(c, r, { op: 'clip_delete', id: m.id }, s.key); acts.append(del); }
      info.append(acts); row.append(info); card.append(row);
    });
    // What can be made
    const acts = el('div', 'cacts');
    if (s.url) { const a = el('a', 'act play', 'Open on Twitch'); a.href = s.url; a.target = '_blank'; a.rel = 'noopener noreferrer'; acts.append(a); }
    const has = k => made.some(m => m.kind === k && m.state !== 'failed');
    const src = s.live ? { live: s.live } : { index: s.index };
    if (r.playable && s.state !== 'checking' && s.state !== 'making') {
      if (!has('short')) {
        const fc = c.facecam, noCam = fc && fc.at && !fc.box;
        const lay = ui.layout || (noCam ? 'center' : 'facecam');
        const b = el('button', 'act primary', 'Make Short'); b.title = 'Vertical 9:16 for YouTube Shorts, with its own thumbnail'; b.disabled = !!clipBusy[s.key];
        b.onclick = () => clipAction(c, r, Object.assign({ op: 'clip', kind: 'short', layout: lay2.value, upload: up2 ? up2.value : '', title: ui.title || '' }, src), s.key);
        const lay2 = pickList([['facecam', 'face cam + game'], ['center', 'middle of the picture']], lay, v => { ui.layout = v; }, 'Face cam on top and the game below, or just the middle of the picture');
        const up2 = accts.length ? pickList([['', 'keep here'], ...accts.map(a => [a.name, 'upload to ' + a.name])], ui.upload || '', v => { ui.upload = v; }, 'Upload the Short to YouTube?') : null;
        const grp = el('span', 'cgroup'); grp.append(b, lay2); if (up2) grp.append(up2); acts.append(grp);
      }
      if (!has('clip')) { const b = el('button', 'act', 'Cut clip'); b.title = 'Cut this moment as it was recorded (wide, no quality loss)'; b.disabled = !!clipBusy[s.key]; b.onclick = () => clipAction(c, r, Object.assign({ op: 'clip', kind: 'clip', title: ui.title || '' }, src), s.key); acts.append(b); }
    }
    if (s.live && s.state !== 'checking' && s.state !== 'making') { const x = el('button', 'act del', 'Remove'); x.title = 'Remove it from this list' + (s.url ? ' (the clip stays on Twitch)' : ''); x.onclick = () => clipAction(c, r, { op: 'live_delete', id: s.live }, s.key); acts.append(x); }
    if (acts.children.length) card.append(acts);
    if (clipErr[s.key]) card.append(el('div', 'del-err', clipErr[s.key]));
    return card;
  }
  const TRIGGER_NAMES = { burst: 'Chat burst', words: 'Words in chat', raid: 'Raid', gifts: 'Gift subs', cheer: 'Big cheer', viewers: 'Viewer jump', button: 'Clip now' };
  function clipSettings(c, data) {
    const wrap = el('div', 'clipset');
    const twitch = ((c.platform || {}).platform || 'twitch') === 'twitch';
    const save = async body => { delete clipSetMsg[c.name]; try { await post('?streamers=1', Object.assign({ op: 'set', channel: c.name }, body)); } catch (e) { clipSetMsg[c.name] = e.message; } await load(true); };
    if (twitch) {
      const tc = data.twitch_clips || {}, l = Object.assign({ on: false, max: 5, words: ['clip it', 'no way'], triggers: Object.keys(TRIGGER_NAMES).filter(k => k !== 'button'), check: true }, c.live_clips || {});
      const p = el('div', 'panel');
      const h = el('div', 'panelhead'); h.append(el('b', null, 'Live Twitch clips'));
      const sw = el('button', 'switch' + (l.on ? ' on' : '')); sw.type = 'button'; sw.setAttribute('role', 'switch'); sw.setAttribute('aria-checked', String(!!l.on)); sw.setAttribute('aria-label', 'Live Twitch clips'); sw.append(el('i'));
      sw.disabled = !tc.connected && !l.on; sw.onclick = () => save({ live_clips: Object.assign({}, l, { on: !l.on }) }); h.append(sw); p.append(h);
      p.append(el('p', 'muted small', 'During the stream, a moment that stands out becomes a clip on Twitch. Clips are public, on ' + shortName(c) + '\u2019s channel' + (tc.login ? ', made by ' + tc.login : ', made by your account') + '.'));
      if (!tc.connected) { const a = el('a', 'act', 'Connect your Twitch account first'); a.href = '#settings/clips'; p.append(a); }
      if (l.on) {
        const g = el('div', 'cset');
        const tr = el('div', 'chks');
        Object.entries(TRIGGER_NAMES).forEach(([k, t]) => { if (k === 'button') return; const lb = el('label', 'chk'), cb = el('input'); cb.type = 'checkbox'; cb.checked = l.triggers.includes(k); cb.onchange = () => save({ live_clips: Object.assign({}, l, { triggers: Object.keys(TRIGGER_NAMES).filter(x => x === k ? cb.checked : l.triggers.includes(x)) }) }); lb.append(cb, ' ' + t); tr.append(lb); });
        const f = (label, node) => { const d = el('div', 'cfield'); d.append(el('span', 'muted small', label), node); return d; };
        g.append(f('Makes a clip on', tr));
        const wi = el('input'); wi.type = 'text'; wi.value = l.words.join(', '); wi.placeholder = 'clip it, no way'; wi.maxLength = 400; wi.setAttribute('aria-label', 'Words in chat');
        wi.onchange = () => save({ live_clips: Object.assign({}, l, { words: wi.value.split(',').map(x => x.trim()).filter(Boolean) }) });
        g.append(f('Words or emotes (3 different chatters within 20 seconds)', wi));
        g.append(f('At most per stream', pickList([1, 2, 3, 5, 8, 10, 15, 20].map(n => [String(n), n + (n === 1 ? ' clip' : ' clips')]), String(l.max), v => save({ live_clips: Object.assign({}, l, { max: +v }) }), 'At most per stream')));
        const ck = el('label', 'chk'), cb = el('input'); cb.type = 'checkbox'; cb.checked = !!l.check; cb.onchange = () => save({ live_clips: Object.assign({}, l, { check: cb.checked }) }); ck.append(cb, ' Claude looks first (the last two minutes of chat and a picture) and gives it a title');
        g.append(ck); p.append(g);
      }
      if (c.live_off) p.append(el('p', 'rec-sub warn', 'Stopped for this stream: ' + c.live_off));
      if (c.recording && tc.connected && c.folder) {
        const key = c.name + '/now', b = el('button', 'act primary', clipBusy[key] ? 'Asked…' : 'Clip now'); b.disabled = !!clipBusy[key]; b.title = 'Clips the last 45 seconds or so of the live stream';
        b.onclick = async () => { await clipAction(c, { folder: c.folder }, { op: 'clip_now' }, key); if (!clipErr[key]) { clipBusy[key] = true; setTimeout(() => { delete clipBusy[key]; }, 15000); render(lastData); } };
        p.append(b); if (clipErr[key]) p.append(el('div', 'del-err', clipErr[key]));
      }
      wrap.append(p);
    }
    const a = Object.assign({ count: 0, upload: '', layout: 'facecam' }, c.auto_shorts || {}), p2 = el('div', 'panel');
    const h2 = el('div', 'panelhead'); h2.append(el('b', null, 'Automatic Shorts')); p2.append(h2);
    p2.append(el('p', 'muted small', 'After each stream, Claude\u2019s best clips are cut as Shorts. Uploads are private until you change that on YouTube.'));
    const row = el('div', 'cacts');
    row.append(pickList([['0', 'Off'], ['1', 'the best one'], ['2', 'the best 2'], ['3', 'the best 3'], ['5', 'the best 5']], String(a.count), v => save({ auto_shorts: Object.assign({}, a, { count: +v }) }), 'How many Shorts'));
    if (a.count) {
      row.append(pickList([['facecam', 'face cam + game'], ['center', 'middle of the picture']], a.layout, v => save({ auto_shorts: Object.assign({}, a, { layout: v }) }), 'Layout'));
      if (data.youtube_accounts.length) row.append(pickList([['', 'keep here'], ...data.youtube_accounts.map(x => [x.name, 'upload to ' + x.name])], a.upload, v => save({ auto_shorts: Object.assign({}, a, { upload: v }) }), 'Upload to YouTube?'));
    }
    p2.append(row); wrap.append(p2);
    if (clipSetMsg[c.name]) wrap.append(el('div', 'del-err', clipSetMsg[c.name]));
    return wrap;
  }
  function clipsOf(c, r) {
    const x = r.extras || {}, out = [], base = c.name + '/' + r.folder + '/';
    (x.live || []).forEach(l => {
      const why = l.state === 'made' ? (l.verdict_why || l.why) : l.state === 'checking' ? 'Claude is looking…' : l.state === 'making' ? 'Twitch is making it…' : l.state === 'skipped' ? 'not clipped: ' + (l.ai || 'nothing special') : (l.error || l.state);
      if (l.state === 'skipped') return;
      out.push({ key: base + 'l' + l.id, t: l.t, len: l.len, title: l.title || (l.state === 'made' ? 'Clip' : TRIGGER_NAMES[l.kind] || 'Clip'), tag: 'Live · ' + (TRIGGER_NAMES[l.kind] || l.kind), live: l.id, url: l.url, verdict: l.verdict, note: why, state: l.state });
    });
    (x.clips || []).forEach(([a, b, title], i) => out.push({ key: base + i, t: a, len: b - a, title, tag: 'Claude\u2019s pick', index: i }));
    return out;
  }
  function renderClips(c, data) {
    const box = el('div', 'clipstab');
    box.append(clipSettings(c, data));
    let n = 0;
    c.recordings.forEach(r => {
      const list = clipsOf(c, r), looked = ((r.extras || {}).live || []).filter(l => l.state === 'skipped');
      if (!list.length && !looked.length) return;
      n++;
      const sec = el('section', 'cliprec');
      const h = el('div', 'crechead'); h.append(el('b', null, r.title || r.folder), el('span', 'muted small', [r.started ? r.started.slice(0, 16) : '', r.seconds ? dur(r.seconds) : (r.status === 'recording' ? 'live now' : '')].filter(Boolean).join(' · ')));
      sec.append(h);
      if (!r.playable && r.status !== 'recording') sec.append(el('p', 'rec-sub', r.text_only ? 'The video was deleted, so nothing more can be cut from it.' : 'Clips can be cut once the MP4 is ready.'));
      const g = el('div', 'clipgrid'); list.forEach(s => g.append(clipCard(c, r, s))); sec.append(g);
      if (looked.length) { const d = el('details', 'looked'); d.dataset.key = 'looked:' + r.folder; d.append(el('summary', null, looked.length + ' more moment' + (looked.length === 1 ? '' : 's') + ' looked at, not clipped')); const ul = el('ul'); looked.forEach(l => ul.append(el('li', null, hms(l.t) + ' ' + (TRIGGER_NAMES[l.kind] || l.kind) + ' (' + l.why + ')' + (l.ai ? ': ' + l.ai : '')))); d.append(ul); sec.append(d); }
      box.append(sec);
    });
    if (!n) box.append(el('p', 'muted', 'No clips yet. Claude picks them when it writes the summary of a stream' + ((data.ai_summary || {}).key && data.ai_summary.key.set ? '.' : ' (needs an API key: Settings > AI).')));
    else box.append(el('p', 'muted small', 'Clips are cut on the server when nothing is recording. A Short is re-encoded, which takes a minute or two.'));
    const fc = el('div', 'panel'); fc.append(faceCamBox(c)); box.append(fc);
    return box;
  }

  function summaryRow(c, r) {
    const key = c.name + '/' + r.folder, ai = r.ai;
    const tr = el('tr', 'sumrow'), td = el('td'); td.colSpan = 3; tr.append(td);
    const body = el('div', 'md'); td.append(body);
    const cached = aiCache[key];
    const playUrl = r.playable ? '?ch=' + encodeURIComponent(c.name) + '&play=' + encodeURIComponent(r.folder) : null;
    const show = text => body.replaceWith(mdRender(text, playUrl));
    if (cached && cached.finished === ai.finished) show(cached.text);
    else {
      body.textContent = 'Loading…';
      fetch('?ch=' + encodeURIComponent(c.name) + '&file=' + encodeURIComponent(r.folder) + '&name=ai_summary.md', { credentials: 'same-origin', cache: 'no-store' })
        .then(x => x.ok ? x.text() : Promise.reject(new Error('HTTP ' + x.status)))
        .then(text => { aiCache[key] = { finished: ai.finished, text }; if (body.isConnected) show(text); })
        .catch(e => { body.textContent = 'Could not load the summary (' + e.message + ').'; });
    }
    const f = el('div', 'sumfoot rec-sub');
    const when = ai.finished ? new Date(ai.finished * 1000).toLocaleString() : '';
    f.append(el('span', null, 'Written by ' + aiSource(ai) + (when ? ' · ' + when : '') + (ai.cost ? ' · about $' + ai.cost.toFixed(4) : '')
      + (ai.pictures ? ' · ' + ai.pictures + ' pictures' : '') + (ai.notes && ai.notes.length ? ' · ' + ai.notes.join('; ') : '')
      + '. AI can get details wrong - the times link to the player so you can check.'));
    const read = el('button', 'act play', 'Read in a window'); read.title = 'Open the summary large, to read it comfortably';
    read.onclick = () => { const x = aiCache[key]; if (x) openReader(c, r, x.text); };
    const again = el('button', 'act', 'Summarize again'); again.onclick = () => summarize(c, r);
    const k = lastData.ai_summary.key;
    const pc = el('button', 'act', 'Summarize on this PC'); pc.title = 'Free, with Chrome\'s built-in AI (shorter, no pictures)'; pc.onclick = () => summarize(c, r, true);
    const del = el('button', 'act del', 'Delete summary'); del.onclick = () => { if (confirm('Delete this summary?')) { openSummary = null; aiAction('delete', c.name, r.folder); } };
    const close = el('button', 'act', 'Close'); close.onclick = () => { openSummary = null; render(lastData); };
    const ask = el('a', 'act', 'Ask about it'); ask.href = '?ch=' + encodeURIComponent(c.name) + '&text=' + encodeURIComponent(r.folder) + '#tab=ask';
    ask.target = '_blank'; ask.rel = 'noopener'; ask.title = 'Ask Claude questions about this stream (answers with times you can click)';
    f.append(read, ask, again);
    if (r.extras) td.append(extrasBox(c, r));
    if (k.set || k.pending) f.append(pc);
    f.append(del, close);
    td.append(f);
    if (aiErr[key]) td.append(el('div', 'del-err', aiErr[key]));
    return tr;
  }

  /** The summary large, over the page; Esc, the ✕ or a click beside it closes it. */
  /** A Markdown text in the large reading window (weekly digest). */
  function openTextReader(title, text) {
    const ov = el('div', 'reader'); ov.setAttribute('role', 'dialog'); ov.setAttribute('aria-modal', 'true');
    const box = el('div', 'rbox'), head = el('div', 'rhead');
    head.append(el('span', 'rtitle', title));
    const x = el('button', 'act', '✕ Close'); head.append(x);
    const body = el('div', 'rbody'); body.append(mdRender(text, null));
    box.append(head, body); ov.append(box);
    const close = () => { ov.remove(); document.body.style.overflow = ''; document.removeEventListener('keydown', esc); };
    const esc = e => { if (e.key === 'Escape') close(); };
    x.onclick = close; ov.addEventListener('click', e => { if (e.target === ov) close(); });
    document.addEventListener('keydown', esc); document.body.style.overflow = 'hidden'; document.body.append(ov); x.focus();
  }

  function openReader(c, r, text) {
    const ov = el('div', 'reader'); ov.setAttribute('role', 'dialog'); ov.setAttribute('aria-modal', 'true');
    const box = el('div', 'rbox');
    const head = el('div', 'rhead');
    head.append(el('span', 'rtitle', (c.name + ' · ' + (r.started ? r.started.slice(0, 10) : '') + ' · ' + (r.title || r.folder))));
    const dl = el('a', 'act', 'Download'); dl.title = 'Save the summary as a text file (Markdown)';
    dl.href = '?ch=' + encodeURIComponent(c.name) + '&file=' + encodeURIComponent(r.folder) + '&name=ai_summary.md&dl=1';
    const x = el('button', 'act', '✕ Close');
    head.append(dl, x);
    const body = el('div', 'rbody');
    body.append(mdRender(text, r.playable ? '?ch=' + encodeURIComponent(c.name) + '&play=' + encodeURIComponent(r.folder) : null));
    box.append(head, body); ov.append(box);
    const close = () => { ov.remove(); document.body.style.overflow = ''; document.removeEventListener('keydown', esc); };
    const esc = e => { if (e.key === 'Escape') close(); };
    x.onclick = close;
    ov.addEventListener('click', e => { if (e.target === ov) close(); });
    document.addEventListener('keydown', esc);
    document.body.style.overflow = 'hidden';
    document.body.append(ov);
    x.focus();
  }

  // ---- AI summary: settings card (built once; only its status is refreshed)
  let aiUI = null;
  function buildAi() {
    const card = el('div', 'card ai');
    const head = el('div', 'card-head'); head.append(el('h2', null, 'AI summaries'), el('span', 'updated', 'a written overview of each stream, shown at its recording'));
    card.append(head);
    const body = el('div', 'aibody');
    const status = el('div', 'aistatus');
    const sw = (label, title) => { const l = el('label', 'chk'); const i = el('input'); i.type = 'checkbox'; l.append(i, ' ' + label); l.title = title; return [l, i]; };
    const [autoL, auto] = sw('Summarize each stream automatically', 'After a stream (and after your PC-scan choice), Claude writes the summary');
    const [picL, pics] = sw('Include pictures from the video', 'A picture every few minutes, so Claude also sees what was on screen (a few tenths of a cent extra)');
    const model = el('select'); model.title = 'Which Claude model writes the summaries';
    const r1 = el('div', 'airow'); r1.append(autoL, picL, model);
    const [chapL, chap] = sw('YouTube chapters', 'The YouTube upload waits for the summary (at most 2 hours), so the video gets chapters in its description');
    const [thL, th] = sw('Thumbnail on YouTube', 'Claude picks the most eye-catching picture and a few words; it is set on the YouTube video (needs a verified YouTube channel)');
    const ci = el('select'); ci.title = 'While a stream is live: every 30 minutes a few sentences on what is happening, going by the chat (about $0.001-0.01 each), on Home and kept with the recording';
    [['watching', 'only while the dashboard is open'], ['always', 'always'], ['off', 'off']].forEach(([v, t]) => ci.append(Object.assign(el('option', null, t), { value: v })));
    const ciL = el('label', 'chk'); ciL.append('Live check-ins: ', ci); ciL.title = ci.title;
    const [dgL, dg] = sw('Weekly digest', 'Every Monday: the past week\'s streams in one overview, from their summaries (about a cent)');
    const r2 = el('div', 'airow'); r2.append(el('span', 'muted', 'Also:'), chapL, thL, ciL, dgL);
    chap.onchange = () => save({ chapters: chap.checked });
    th.onchange = () => save({ thumbnail: th.checked });
    ci.onchange = () => save({ checkins: ci.value });
    dg.onchange = () => save({ digest: dg.checked });
    const digests = el('div', 'airow digests');
    const save = async (body) => { try { await post('?aisummary=1', Object.assign({ op: 'settings' }, body)); } catch (e) { status.textContent = e.message; } await load(); };
    auto.onchange = () => save({ auto: auto.checked });
    pics.onchange = () => save({ pictures: pics.checked });
    model.onchange = () => save({ model: model.value });
    const kf = el('form', 'airow'); kf.autocomplete = 'off';
    const ki = el('input'); ki.type = 'password'; ki.placeholder = 'Paste your API key (sk-ant-…)'; ki.spellcheck = false; ki.autocomplete = 'off';
    const kb = el('button', 'act add', 'Save key'); kb.type = 'submit';
    const kr = el('button', 'act del', 'Remove key'); kr.type = 'button';
    const kerr = el('span', 'del-err');
    kf.append(ki, kb, kr, kerr);
    kf.onsubmit = async e => {
      e.preventDefault(); kerr.textContent = '';
      try { await post('?aisummary=1', { op: 'key', key: ki.value.trim() }); ki.value = ''; await load(); } catch (x) { kerr.textContent = x.message; }
    };
    kr.onclick = async () => { if (!confirm('Remove the API key from the server? Summaries can then only be made on your PC.')) return; try { await post('?aisummary=1', { op: 'key_remove' }); } catch (x) { kerr.textContent = x.message; } await load(); };
    const how = el('details');
    how.append(el('summary', null, 'How to set up Claude (once, about 5 minutes)'));
    const ol = el('ol');
    const li = (...parts) => { const x = el('li'); parts.forEach(p => x.append(p)); ol.append(x); };
    const link = (text, href) => { const a = el('a', null, text); a.href = href; a.target = '_blank'; a.rel = 'noopener noreferrer'; return a; };
    li('Go to ', link('platform.claude.com', 'https://platform.claude.com'), ' (the Claude Console) and sign in or create an account. This is separate from a claude.ai subscription.');
    li('Under ', link('Settings → Billing', 'https://platform.claude.com/settings/billing'), ', buy a little credit - $5 covers hundreds of summaries with Haiku. (Max and Team plans include monthly API credits you can claim there.) Optional: set a monthly spend limit.');
    li('Under ', link('Settings → API keys', 'https://platform.claude.com/settings/keys'), ', click Create key, name it "Stream Recorder" and copy it.');
    li('Paste it above and click Save key. Within a minute the recorder stores it encrypted (like the Twitch token, so REC_KEY must be in your cron line) and checks that it works; the dashboard never shows it again.');
    how.append(ol);
    const cost = el('p', null, 'What it costs: one summary is sent as a batch job (half price; the result comes back within minutes, at most a day). A 2–4 hour stream with pictures is about 60,000–80,000 tokens: well under 1 cent with Claude Haiku 5.5, roughly 10–20 cents with Claude Sonnet 5.5 (better writing). The exact cost appears under each summary.');
    const priv = el('p', null, 'What is sent: the stream\'s title and categories, what the streamer said (from the PC scan, when done), the chat and the pictures. Under Anthropic\'s commercial terms for the API, it may not use this to train its models. Without a PC scan the summary is based on chat, categories and pictures only.');
    how.append(cost, priv);
    const pc = el('details');
    pc.append(el('summary', null, 'No API key? Summarize on your PC for free'));
    const ul = el('ul');
    ['Click "Summarize" at a recording: the scan page opens and Chrome\'s built-in AI (Gemini Nano, or Phi in Edge) writes the summary on your PC. Nothing is sent anywhere.',
     'Needs Chrome or Edge 138 or newer on Windows, macOS or Linux, a graphics card with more than 4 GB memory (or 16 GB RAM), and about 22 GB free disk space for the model, which Chrome downloads once.',
     'It\'s a smaller model with a short memory: it summarises the stream in 10-minute pieces and then combines those, without pictures. Good for an overview, less detailed than Claude.',
     'It reads English, German, Spanish, French and Japanese; for other languages it uses the English translation from the PC scan.'].forEach(t => ul.append(el('li', null, t)));
    pc.append(ul);
    body.append(status, r1, r2, digests, kf, how, pc);
    card.append(body);
    $('#aiBox').append(card);
    aiUI = { card, status, auto, pics, model, ki, kr, kb, chap, th, ci, dg, r2, digests, digestKey: '' };
  }
  function renderAi(data) {
    const ai = data.ai_summary;
    if (!ai || !ai.available) { if (aiUI) aiUI.card.style.display = 'none'; return; }
    if (!aiUI) buildAi();
    aiUI.card.style.display = '';
    const u = aiUI, k = ai.key, a = document.activeElement;
    if (a !== u.model) u.model.replaceChildren(...ai.models.map(m => Object.assign(el('option', null, m.name + (m.id === 'claude-haiku-5-5' ? ' - cheapest (recommended)' : ' - better writing, costs more')), { value: m.id })));
    u.model.value = ai.settings.model;
    u.auto.checked = ai.settings.auto && (k.set || k.pending);
    u.pics.checked = ai.settings.pictures;
    let cls = 'warn', t;
    if (k.pending) t = 'API key received - the next cron run (within a minute) stores it encrypted and checks it.';
    else if (k.set && k.ok === true) { cls = 'ok'; t = '✓ Claude writes the summaries (key ' + (k.hint || '') + ' works' + (ai.spent ? ', spent so far about $' + ai.spent.toFixed(4) : '') + ').'; }
    else if (k.set && k.ok === false) { cls = 'bad'; t = '✗ ' + (k.error || 'The API key does not work.'); }
    else if (k.set) t = 'API key stored' + (k.hint ? ' (' + k.hint + ')' : '') + (k.error ? ' - ' + k.error : ' - not checked yet.');
    else t = 'No API key yet: summaries are made on your PC with Chrome\'s built-in AI. For better summaries with pictures, set up Claude below.';
    u.status.className = 'aistatus ' + cls; u.status.textContent = t;
    u.kr.style.display = k.set || k.pending ? '' : 'none';
    u.kb.textContent = k.set ? 'Replace key' : 'Save key';
    u.auto.disabled = !(k.set || k.pending);
    u.r2.style.display = ai.extras ? '' : 'none';
    u.chap.checked = !!ai.settings.chapters; u.th.checked = !!ai.settings.thumbnail; if (document.activeElement !== u.ci) u.ci.value = ai.settings.checkins === true ? 'watching' : ai.settings.checkins === false ? 'off' : (ai.settings.checkins || 'watching'); u.dg.checked = !!ai.settings.digest;
    [u.chap, u.th, u.ci, u.dg].forEach(x => { x.disabled = !(k.set || k.pending); });
    const dkey = JSON.stringify([ai.digests, ai.digest_pending, ai.digest_last, k.set]);
    if (ai.extras && dkey !== u.digestKey) {
      u.digestKey = dkey;
      u.digests.replaceChildren();
      if (ai.digests.length || k.set) u.digests.append(el('span', 'muted', 'Weekly digests:'));
      ai.digests.slice(0, 6).forEach(d => {
        const b = el('button', 'act', d.week.replace('-W', ' week ')); b.title = 'Read the digest of ' + d.week;
        b.onclick = async () => {
          try { const j = await post('?aiextra=1', { op: 'digest_read', week: d.week }); openTextReader('Weekly digest · ' + d.week, j.text); }
          catch (e) { alert(e.message); }
        };
        u.digests.append(b);
      });
      if (k.set) {
        const dl = ai.digest_last || {}, busy = ai.digest_pending || (dl.state === 'writing' && ai.digest_last.at > Date.now() / 1000 - 300);
        const ask = (week, label, title) => {
          const b = el('button', 'act', busy ? 'Writing…' : label); b.disabled = busy; b.title = title;
          b.onclick = async () => { try { await post('?aiextra=1', { op: 'digest_now', week }); } catch (e) { alert(e.message); } await load(); };
          u.digests.append(b);
        };
        ask(ai.last_week, ai.digests.some(d => d.week === ai.last_week) ? 'Write last week\'s again' : 'Write last week\'s now', 'Claude writes the digest of last week (' + ai.last_week + ') at the next cron run, in about a minute');
        ask(ai.this_week, 'This week so far', 'A digest of this week until now (' + ai.this_week + '); the real one is still written when the week is over');
        if (busy) u.digests.append(el('span', 'muted', 'Claude is writing the digest of ' + (dl.week || ai.last_week) + ' - it appears here in a minute or two.'));
        else if (dl.state && dl.at > Date.now() / 1000 - 86400) {
          const msg = { written: 'Done', none: 'Nothing written', failed: 'Failed' }[dl.state] || dl.state;
          u.digests.append(el('span', dl.state === 'failed' ? 'del-err' : 'muted', msg + ' (' + dl.week + ', ' + ago(dl.at, Date.now() / 1000) + '): ' + dl.note + '.'));
        }
      }
    }
    u.auto.parentNode.title = u.auto.disabled ? 'Needs an API key (automatic summaries are made by Claude on the server)' : 'After a stream (and after your PC-scan choice), Claude writes the summary';
  }

  async function scanAction(op, channel, folder) {
    const key = channel + '/' + folder;
    delete scanErr[key];
    try { await post('?scanapi=1', { op, channel, folder }); } catch (e) { scanErr[key] = e.message; }
    await load();
  }
  function openScan(channel, folder, request) {
    // Open the tab first (a pop-up blocker allows it right after the click), then tell the server.
    window.open('?ch=' + encodeURIComponent(channel) + '&scan=' + encodeURIComponent(folder), '_blank', 'noopener');
    if (request) scanAction('request', channel, folder);
  }
  $('#toTop').onclick = () => window.scrollTo({ top: 0, behavior: 'smooth' });
  // ---- log out, and one-time notices
  // Log out asks first, so a stray click doesn't end the login.
  $('#logoutBtn').onclick = () => {
    if (document.querySelector('.confirmbox')) return;
    const ov = el('div', 'reader confirmbox'); ov.setAttribute('role', 'dialog'); ov.setAttribute('aria-modal', 'true');
    const box = el('div', 'rbox small');
    box.append(el('h3', null, 'Log out?'), el('p', 'muted', 'You will need the dashboard key to log in again in this browser. Other browsers stay logged in (Settings → Account has "log out everywhere").'));
    const row = el('div', 'crow'), yes = el('button', 'act danger', 'Log out'), no = el('button', 'act', 'Cancel');
    row.append(no, yes); box.append(row); ov.append(box);
    const close = () => { ov.remove(); document.removeEventListener('keydown', esc); };
    const esc = e => { if (e.key === 'Escape') close(); };
    no.onclick = close; ov.addEventListener('click', e => { if (e.target === ov) close(); }); document.addEventListener('keydown', esc);
    yes.onclick = async () => { yes.disabled = true; try { await post('?logout=1', { op: 'this' }); } catch (e) {} location.reload(); };
    document.body.append(ov); no.focus();
  };
  function renderNotices(data) {
    const box = $('#notices'); box.replaceChildren();
    // A newer version on GitHub (once a day), and the two halves of this installation at different versions.
    const v = data.version || {};
    if (v.update && v.update.newer) {
      let hidden = ''; try { hidden = localStorage.getItem('stream-dash-update-hidden') || ''; } catch (e) {}
      if (hidden !== v.update.latest) {
        const n = el('div', 'notice info');
        n.append(el('span', null, 'Stream Recorder ' + v.update.latest + ' is available (you have ' + v.dashboard + '). '));
        const a = el('a', null, 'What\'s new and how to update'); a.href = v.update.url; a.target = '_blank'; a.rel = 'noopener noreferrer';
        const x = el('button', 'act', 'Hide'); x.onclick = () => { try { localStorage.setItem('stream-dash-update-hidden', v.update.latest); } catch (e) {} render(lastData); };
        n.append(a, ' ', x); box.append(n);
      }
    }
    if (v.recorder && v.dashboard && v.recorder !== v.dashboard) {
      const n = el('div', 'notice bad');
      n.append(el('span', null, 'The recorder (record.php ' + v.recorder + ') and this dashboard (' + v.dashboard + ') are different versions: upload all files of the new version, both folders.'));
      box.append(n);
    }
    const bad = ((data.setup || {}).checks || []).filter(c => c.ok === false);
    if (bad.length) {
      const n = el('div', 'notice bad');
      n.append(el('span', null, 'Setup: ' + bad.map(c => c.title).join(', ') + (bad.length === 1 ? ' needs' : ' need') + ' attention. '));
      const b = el('button', 'act', 'Open the setup check'); b.onclick = () => openSetup(lastData); n.append(b);
      box.append(n);
    }
    if (data.webroot_risk) {
      const n = el('div', 'notice bad');
      n.append(el('span', null, 'The recorder folder is inside your website\'s folder. Recordings and the secret/ folder could be downloadable on servers that ignore .htaccess (e.g. nginx). Move it next to public_html (docs/install-webserver.md).'));
      box.append(n);
    }
    if (data.key_file) {
      const n = el('div', 'notice info');
      n.append(el('span', null, 'A plain-text copy of your dashboard key is still on the server (secret/dashboard_key.txt). Once you have saved the key somewhere safe, delete that copy; logging in keeps working.'));
      const b = el('button', 'act', 'I saved my key, delete the copy');
      b.onclick = async () => { try { await post('?keyfile=1', {}); load(); } catch (e) { alert(e.message); } };
      n.append(b);
      box.append(n);
    }
  }

  /** The setup check (Settings › Setup check): every item with how to fix it, the access test and the cron line. */
  let newRecKey = null;
  function renderSetupPane(data) {
    const s = data.setup || { checks: [], paths: {} };
    const body = el('div', 'panel setup');
    body.append(el('h2', null, 'Setup check'), el('p', 'rec-sub', 'Dashboard ' + ((data.version || {}).dashboard || '') + ', recorder ' + ((data.version || {}).recorder || '?') + '. What works, what is missing, and what to do about it.'));
    s.checks.forEach(c => {
      const row = el('div', 'srow');
      row.append(el('span', 'sicon ' + (c.ok === true ? 'ok' : c.ok === false ? 'bad' : 'opt'), c.ok === true ? '✓' : c.ok === false ? '✗' : '–'));
      const t = el('div'); t.append(el('b', null, c.title), el('div', 'rec-sub', c.detail)); row.append(t);
      body.append(row);
    });
    if (data.platforms_ready) {
      body.append(el('h3', null, 'Kick and YouTube Live'));
      body.append(el('p', 'rec-sub', 'Whether this server can reach Kick, YouTube Live (down to the video itself), Twitch viewer counts and the emote services.'));
      const pt = el('div'); body.append(pt);
      platBox = pt; renderPlatTest(data);
    }
    body.append(el('h3', null, 'The cron line'));
    body.append(el('p', 'rec-sub', 'One line, every minute (cPanel: Cron Jobs). Only needed when you set it up or move the recorder. ' + (s.paths.rec_key === 'ok' || s.paths.rec_key === 'weak'
      ? 'Your REC_KEY is set: keep using the same one, or stored tokens can\'t be read.' : 'The REC_KEY below is new and random, made in this browser: save it somewhere safe.')));
    if (!newRecKey) { const chars = 'ABCDEFGHIJKLMNOPQRSTUVWXYZabcdefghijkmnopqrstuvwxyz23456789', a = new Uint8Array(24); crypto.getRandomValues(a); newRecKey = [...a].map(n => chars[n % chars.length]).join(''); }
    const keep = s.paths.rec_key === 'ok' || s.paths.rec_key === 'weak';   // already set: never suggest a new one (stored keys would be lost)
    if (s.paths.docker) body.append(el('p', 'rec-sub', 'This runs in Docker: there is no cron line - the container runs the recorder every minute. REC_KEY goes in docker/.env (see docker/README.md).'));
    const line = '* * * * * REC_KEY=' + (keep ? '<your current REC_KEY>' : newRecKey) + ' ' + (s.paths.php || '/usr/local/bin/php') + ' -q ' + s.paths.record + ' >> ' + s.paths.log + ' 2>&1';
    body.append(el('pre', 'cronline', line));
    const cp = el('button', 'act', 'Copy'); cp.onclick = () => navigator.clipboard.writeText(line).then(() => { cp.textContent = 'Copied'; });
    body.append(cp);
    $('#setupPane').replaceChildren(body);
  }
  function openSetup() { location.hash = '#settings/setup'; }

  /** Settings › Account: log out here or everywhere, the dashboard key. */
  function renderAccountPane(data) {
    const p = el('div', 'panel');
    p.append(el('h2', null, 'Account and login'));
    p.append(el('p', 'rec-sub', 'This browser stays logged in for the number of days set in the dashboard\'s config (COOKIE_DAYS). To change the key itself, delete secret/dashboard_key.txt and dashboard_key.hash; the next cron run makes a new one.'));
    const row = el('div', 'acts left');
    const lo = el('button', 'act', 'Log out in this browser'); lo.onclick = async () => { try { await post('?logout=1', { op: 'this' }); } catch (e) {} location.reload(); };
    const la = el('button', 'act del', 'Log out everywhere');
    la.onclick = async () => { if (!confirm('End every login to this dashboard, on all devices and browsers (including this one)?')) return; try { await post('?logout=1', { op: 'all' }); } catch (e) {} location.reload(); };
    row.append(lo, la); p.append(row);
    $('#accountPane').replaceChildren(p);
  }

  // ---- Guides: the project's docs, read here (fetched from GitHub for this version, kept a day)
  /** Markdown of the docs as page elements (never as HTML): headings, lists, tables, code, links. */
  function docRender(md, ctx) {
    const box = el('div', 'md doc');
    const slug = t => t.toLowerCase().replace(/[^\w\- ]/g, '').replace(/ /g, '-');
    const inline = (parent, s) => {
      const re = /(`[^`]+`|!\[[^\]]*\]\([^)\s]+\)|\[[^\]]+\]\([^)\s]+\)|\*\*[^*]+\*\*|\*[^*\s][^*]*\*|<b>[^<]*<\/b>)/g;
      let last = 0, m;
      while ((m = re.exec(s))) {
        if (m.index > last) parent.append(s.slice(last, m.index));
        const t = m[0];
        if (t[0] === '`') parent.append(el('code', null, t.slice(1, -1)));
        else if (t.startsWith('**')) parent.append(el('b', null, t.slice(2, -2)));
        else if (t.startsWith('<b>')) parent.append(el('b', null, t.slice(3, -4)));
        else if (t[0] === '*') parent.append(el('i', null, t.slice(1, -1)));
        else {
          const img = t[0] === '!', mm = /^!?\[([^\]]*)\]\(([^)\s]+)\)$/.exec(t);
          const pic = img ? ctx.picture(mm[2]) : null;
          if (pic) { const im = el('img', 'docimg'); im.src = pic; im.alt = mm[1]; im.loading = 'lazy'; const a = el('a'); a.href = pic; a.target = '_blank'; a.rel = 'noopener'; a.append(im); parent.append(a); }
          else {
            const a = el('a', null, img ? '🖼 ' + (mm[1] || 'picture') : null);
            if (!img) inline(a, mm[1]);
            ctx.link(a, mm[2], img);
            parent.append(a);
          }
        }
        last = re.lastIndex;
      }
      if (last < s.length) parent.append(s.slice(last));
    };
    const lines = String(md).replace(/<!--[\s\S]*?-->/g, '').split('\n');
    let i = 0, lists = [];
    const endLists = () => { lists = []; };
    while (i < lines.length) {
      const line = lines[i].replace(/\s+$/, '');
      let m;
      if (/^```/.test(line)) {
        endLists();
        const code = []; i++;
        while (i < lines.length && !/^```/.test(lines[i])) code.push(lines[i++]);
        i++;
        box.append(el('pre', 'docpre', code.join('\n')));
        continue;
      }
      if (!line.trim()) { endLists(); i++; continue; }
      if (/^\s*<\/?(p|h1|img|a|div|br)\b/i.test(line)) {   // the README's centred HTML header: keep only its text (and the icon)
        const src = /<img[^>]+src="([^"]+)"/i.exec(line), pic = src ? ctx.picture(src[1]) : null;
        if (pic && /icon/.test(src[1])) { const im = el('img', 'docicon'); im.src = pic; im.alt = ''; box.append(im); i++; continue; }
        const t = line.replace(/<[^>]*>/g, '').trim(); if (t) { const p = el('p'); inline(p, t); box.append(p); }
        i++; continue;
      }
      if ((m = /^(#{1,4})\s+(.*)$/.exec(line))) {
        endLists();
        const h = el(['h2', 'h3', 'h4', 'h4'][m[1].length - 1]); h.id = 'g-' + slug(m[2]); inline(h, m[2]); box.append(h); i++; continue;
      }
      if (/^\|/.test(line)) {
        endLists();
        const rows = [];
        while (i < lines.length && /^\|/.test(lines[i])) rows.push(lines[i++]);
        const t = el('table', 'doctable');
        rows.filter(r => !/^\|[\s:|-]+\|?\s*$/.test(r)).forEach((r, n) => {
          const tr = el('tr');
          r.replace(/^\||\|\s*$/g, '').split(/(?<!\\)\|/).forEach(cell => { const c = el(n === 0 ? 'th' : 'td'); inline(c, cell.trim().replace(/\\\|/g, '|')); tr.append(c); });
          t.append(tr);
        });
        const wrap = el('div', 'docscroll'); wrap.append(t); box.append(wrap); continue;
      }
      if ((m = /^(\s*)([-*]|\d+\.)\s+(.*)$/.exec(line))) {
        const depth = Math.floor(m[1].length / 2), ordered = /\d/.test(m[2]);
        while (lists.length > depth + 1) lists.pop();
        if (lists.length < depth + 1) {
          const l = el(ordered ? 'ol' : 'ul');
          if (lists.length) { const lis = lists[lists.length - 1].children; (lis[lis.length - 1] || lists[lists.length - 1]).append(l); } else box.append(l);
          lists.push(l);
        }
        const li = el('li'); inline(li, m[3]); lists[lists.length - 1].append(li); i++; continue;
      }
      if ((m = /^>\s?(.*)$/.exec(line))) { endLists(); const q = el('blockquote'); inline(q, m[1]); box.append(q); i++; continue; }
      if (lists.length && /^\s{2,}\S/.test(lines[i])) {   // continuation of a list item
        const l = lists[lists.length - 1], li = l.lastElementChild; if (li) { li.append(' '); inline(li, line.trim()); } i++; continue;
      }
      endLists();
      const p = el('p'); inline(p, line.trim()); box.append(p); i++;
    }
    return box;
  }
  async function openGuides(start) {
    const ov = el('div', 'reader'); ov.setAttribute('role', 'dialog'); ov.setAttribute('aria-modal', 'true');
    const box = el('div', 'rbox guides'), head = el('div', 'rhead');
    const sel = el('select'); sel.title = 'Choose a guide';
    const gh = el('a', 'act', 'On GitHub'); gh.target = '_blank'; gh.rel = 'noopener';
    const x = el('button', 'act', '✕ Close');
    const title = el('span', 'rtitle', 'Guides');
    head.append(title, sel, gh, x);
    const body = el('div', 'rbody');
    box.append(head, body); ov.append(box);
    const close = () => { ov.remove(); document.body.style.overflow = ''; document.removeEventListener('keydown', esc); };
    const esc = e => { if (e.key === 'Escape') close(); };
    x.onclick = close; ov.addEventListener('click', e => { if (e.target === ov) close(); });
    document.addEventListener('keydown', esc); document.body.style.overflow = 'hidden'; document.body.append(ov);
    let guides = [];
    const byPath = p => guides.find(g => g.path === p);
    const show = async (name, anchor) => {
      body.replaceChildren(el('p', 'muted', 'Loading…'));
      try {
        const r = await fetch('?guide=' + encodeURIComponent(name), { credentials: 'same-origin' });
        const j = await r.json().catch(() => ({ error: 'The server answered with something else than a guide (HTTP ' + r.status + ').' }));
        if (!r.ok || j.error) throw new Error(j.error || 'HTTP ' + r.status);
        guides = j.guides;
        if (!sel.options.length) guides.forEach(g => sel.append(Object.assign(el('option', null, g.title), { value: g.name })));
        sel.value = name;
        gh.href = j.web + j.path;
        const dir = j.path.includes('/') ? j.path.slice(0, j.path.lastIndexOf('/') + 1) : '';
        const resolve = rel => { const parts = (dir + rel).split('/'), out = []; parts.forEach(p => { if (p === '..') out.pop(); else if (p !== '.') out.push(p); }); return out.join('/'); };
        const ctx = { picture(href) {
          if (/^https?:/.test(href)) return null;
          const p = resolve(href.split('#')[0]);
          return /^docs\/images\/[A-Za-z0-9_-]+\.(png|jpg|gif|webp)$/.test(p) ? '?guide=img&path=' + encodeURIComponent(p) + '&v=' + encodeURIComponent(((lastData || {}).version || {}).dashboard || '') : null;
        }, link(a, href, img) {
          if (/^https?:\/\//.test(href)) { a.href = href; a.target = '_blank'; a.rel = 'noopener'; return; }
          if (href[0] === '#') { a.href = '#'; a.onclick = e => { e.preventDefault(); const t = body.querySelector('#g-' + CSS.escape(href.slice(1))); if (t) t.scrollIntoView({ behavior: 'smooth' }); }; return; }
          const [p, hash] = href.split('#'), full = resolve(p), g = byPath(full);
          if (g && !img) { a.href = '#'; a.onclick = e => { e.preventDefault(); show(g.name, hash); }; return; }
          a.href = (img ? j.raw : j.web) + full + (hash ? '#' + hash : ''); a.target = '_blank'; a.rel = 'noopener';
        } };
        body.replaceChildren(docRender(j.text, ctx));
        body.scrollTop = 0;
        if (anchor) { const t = body.querySelector('#g-' + CSS.escape(anchor)); if (t) t.scrollIntoView(); }
      } catch (e) { body.replaceChildren(el('p', 'del-err', e.message)); }
    };
    sel.onchange = () => show(sel.value);
    show(start || 'readme');
    x.focus();
  }
  $('#guideBtn').onclick = e => { e.preventDefault(); openGuides(); };

  function renderScanAsks(data) {
    const box = $('#scanAsks'); box.replaceChildren();
    const asks = [];
    data.channels.forEach(c => c.recordings.forEach(r => { if (r.scan && r.scan.state === 'ask') asks.push([c, r]); }));
    if (!asks.length) return;
    const card = el('div', 'card scanask');
    const head = el('div', 'card-head');
    head.append(el('h2', null, 'Scan on your PC?'), el('span', 'updated', 'subtitles, translation and spoken-word moments'));
    if (asks.length > 1) head.append(el('span', 'badge badge-new', asks.length + ' streams'));
    card.append(head);
    asks.forEach(([c, r]) => {
      const row = el('div', 'askrow');
      const mid = el('div');
      mid.style.minWidth = '0';
      mid.append(el('div', 'who', c.name));
      const subj = el('div', 'subj', r.title || r.folder); subj.title = r.title || r.folder;
      mid.append(subj);
      const meta = el('div', 'meta', (r.started ? r.started.slice(0, 16).replace('-', '/').replace('-', '/') : r.folder) + (r.seconds ? ' · ' + dur(r.seconds) : ''));
      if (c.youtube) { meta.append(' · '); meta.append(el('span', 'wait', 'YouTube upload (' + c.youtube + ') waits for your choice')); }
      mid.append(meta);
      const key = c.name + '/' + r.folder;
      if (scanErr[key]) mid.append(el('div', 'del-err', scanErr[key]));
      const btns = el('div', 'acts');
      const go = el('button', 'act primary', 'Scan on this PC'); go.onclick = () => openScan(c.name, r.folder, true);
      const no = el('button', 'act', 'Skip'); no.title = 'No scan; a YouTube upload goes ahead with the chat-based moments';
      no.onclick = () => scanAction('skip', c.name, r.folder);
      btns.append(go, no);
      row.append(mid, btns);
      card.append(row);
    });
    box.append(card);
  }

  async function ytAction(body, key) {
    ytBusy = true; ytError = null; ytCancelErr = null; pendingYt = body.op === 'queue' ? key : null; render(lastData);
    try {
      await post('?upload=1', body);
      pendingYt = null;
    } catch (e) {
      ytError = e.message;
      if (body.op === 'cancel') { ytCancelErr = { key, msg: e.message }; pendingYt = null; }
    }
    ytBusy = false;
    await load();
  }

  async function doDelete(channel, folder) {
    deleting = true; deleteError = null; render(lastData);
    try {
      await post('?delete=1', { channel, folder });
      pendingDelete = null;
      deleting = false;
      await load();
    } catch (e) {
      deleting = false;
      deleteError = e.message;
      render(lastData);
    }
  }

  // Re-drawing every 10 s must not move the page or close what's open: keep the height, the scroll position and open details.
  let keepHeightTimer = null;
  function render(data) {
    const m = document.querySelector('main'), y = window.scrollY;
    const open = new Set();
    const keyed = () => { const seen = {}; return [...m.querySelectorAll('details:not(.more)')].map(d => { const k0 = (d.dataset.key || ((d.querySelector('summary') || {}).textContent || '')); seen[k0] = (seen[k0] || 0) + 1; return [d, d.dataset.key || k0 + '#' + seen[k0]]; }); };
    keyed().forEach(([d, k]) => { if (d.open) open.add(k); });
    m.style.minHeight = m.offsetHeight + 'px';
    renderPage(data);
    keyed().forEach(([d, k]) => { if (open.has(k)) d.open = true; });
    if (Math.abs(window.scrollY - y) > 1) window.scrollTo(0, y);
    clearTimeout(keepHeightTimer); keepHeightTimer = setTimeout(() => { m.style.minHeight = ''; }, 1500);
  }
  function renderPage(data) {
    lastData = data;
    renderMoments(data);
    renderAi(data);
    renderPlatTest(data);
    if (!$('#searchBox').firstChild) buildSearch();
    else { const w = $('#searchIn'); if (w && w.options.length !== data.channels.length + 1 && document.activeElement !== w) buildSearch(); }
    renderAsk(data);
    renderNotices(data);
    renderScanAsks(data);
    const now = data.now;
    const freshAlerts = renderAlerts(data.alerts, now);
    $('#updated').textContent = 'Updated ' + new Date(now * 1000).toLocaleTimeString() + ' · every 10 s';
    const [sc, stext, stitle] = overallStatus(data);
    $('#sysPill').className = 'syspill ' + sc; $('#sysText').textContent = stext; $('#sysShort').textContent = { ok: 'OK', warn: 'Hiccup', bad: 'Problem' }[sc] || '…'; $('#sysPill').title = stitle + ' - open the status page';

    const strip = $('#strip'); strip.replaceChildren();
    const live = data.channels.filter(c => c.recording).length;
    strip.append(tile('Recording now', live + ' of ' + data.channels.length, live ? data.channels.filter(c => c.recording).map(c => (c.platform && c.platform.platform !== 'twitch' ? c.platform.label + ' ' + c.platform.name : c.name)).join(', ') : 'all channels offline', live ? 'live' : ''));
    if (freshAlerts) strip.append(tile('Alerts', freshAlerts + ' new', (data.alerts[0] || {}).subject ? data.alerts[0].subject.replace(/^\[Recorder\]\s*/, '') : '', 'warn'));
    const ya = data.youtube_accounts;
    strip.append(tile('YouTube', ya.length ? ya.map(a => a.name).join(', ') : 'No accounts',
      ya.some(a => a.error) ? ya.filter(a => a.error).map(a => a.name + ': ' + a.error).join(' · ') : (data.queues.upload ? data.queues.upload + ' upload(s) queued' : 'nothing queued'),
      ya.some(a => a.error) ? 'warn' : ''));
    const active = [];
    data.channels.forEach(c => c.recordings.forEach(r => {
      if (r.convert && r.convert.state === 'running') active.push(['Converting', (r.convert.pct != null ? r.convert.pct.toFixed(0) + '%' : '…'), c.name + ' · ' + (r.title || r.folder)]);
      if (r.upload && !r.upload.error && r.upload.size) active.push(['Uploading to YouTube', Math.floor(100 * r.upload.offset / r.upload.size) + '%', c.name + ' · ' + (r.title || r.folder)]);
    }));
    active.forEach(([label, val, sub]) => strip.append(tile(label, val, sub, 'ok')));
    const pr = data.processes;
    if (pr) {
      const nc = pr.convert.length;
      const runs = pr.recorder + ' recorder run' + (pr.recorder === 1 ? '' : 's');
      strip.append(tile('Server processes', nc + (nc === 1 ? ' conversion' : ' conversions'),
        nc > 1 ? 'more than one conversion! ' + pr.convert.map(p => p.channel + ' ' + p.minutes + ' min').join(', ')
          : nc ? pr.convert[0].channel + ' · ' + pr.convert[0].minutes + ' min · ' + runs
          : runs + (pr.other_ffmpeg ? ' · ' + pr.other_ffmpeg + ' other ffmpeg' : ''),
        nc > 1 ? 'bad' : ''));
    }
    strip.append(tile('Storage', mb(data.disk.recordings), data.disk.free != null ? mb(data.disk.free) + ' free on server' : (data.queues.convert ? data.queues.convert + ' conversion(s) queued' : '')));

    renderViews(data, freshAlerts);
  }

  /** One streamer's parts (the switch, settings, live box, recordings, log), placed by the streamer page. */
  function channelParts(c, data, now) {
      const folded = false;
      const card = el('div', 'card' + (folded ? ' folded' : ''));
      const head = el('div', 'card-head');
      head.title = folded ? 'Click to unfold' : 'Click to fold';
      head.addEventListener('click', e => {
        if (e.target.closest('a')) return;
        const st = foldState(); st[c.name] = !card.classList.contains('folded');
        if (!st[c.name]) delete st[c.name];
        saveFoldState(st);
        card.classList.toggle('folded', !!st[c.name]);
        head.title = st[c.name] ? 'Click to unfold' : 'Click to fold';
      });
      head.append(el('span', 'chev', '\u25BE'));
      const sw = el('button', 'switch' + (c.enabled ? ' on' : ''));
      sw.setAttribute('role', 'switch'); sw.setAttribute('aria-checked', String(c.enabled));
      sw.title = c.enabled ? 'Recording is ON - click to switch off' : 'Recording is OFF - click to switch on';
      sw.append(el('i'));
      sw.addEventListener('click', e => {
        e.stopPropagation();
        if (c.enabled && c.recording) { pendingStop = c.name; render(lastData); return; } // ask first
        streamerAction(c.name, { op: 'set', enabled: !c.enabled });
      });
      head.append(sw);
      const plat = c.platform || { platform: 'twitch', label: 'Twitch', name: c.name };
      if (plat.platform !== 'twitch') head.append(el('span', 'plat plat-' + plat.platform, plat.label));
      head.append(el('h2', null, plat.name));
      head.append(!c.enabled ? (c.wrapping_up ? el('span', 'badge b-warn', 'Stopping…') : el('span', 'badge b-off', 'Off'))
        : c.recording ? el('span', 'badge b-live', 'Recording')
        : c.not_found ? el('span', 'badge b-warn', 'Not found on ' + plat.label)
        : c.stale ? el('span', 'badge b-warn', 'No sign of life')
        : el('span', 'badge b-idle', 'Waiting for stream'));
      if (c.enabled || c.recording) head.append(el('span', 'updated', (c.recording ? 'last activity ' : 'last checked ') + ago(c.heartbeat, now)));
      // Shown only while folded: the gist in one line.
      const busy = c.recordings.filter(r => r.convert || r.upload).map(r =>
        r.convert ? (r.convert.state === 'running' ? 'converting' + (r.convert.pct != null ? ' ' + r.convert.pct.toFixed(0) + '%' : '') : 'conversion ' + r.convert.state)
                  : 'uploading ' + (r.upload.size ? Math.floor(100 * r.upload.offset / r.upload.size) + '%' : ''));
      head.append(el('span', 'fold-sum', [c.recording ? 'recording ' + dur(c.seconds) : null,
        c.recording_count + (c.recording_count === 1 ? ' recording' : ' recordings')].concat(busy).filter(Boolean).join(' · ')));
      card.append(head);
      if (pendingStop === c.name) {
        const cf = el('div', 'stopconfirm');
        cf.append(el('span', null, 'Stop recording ' + c.name + ' now? What has been recorded so far is kept and converted like a normal recording.'));
        const yes = el('button', 'act del sure', 'Stop recording'); yes.onclick = () => streamerAction(c.name, { op: 'set', enabled: false });
        const no = el('button', 'act', 'Cancel'); no.onclick = () => { pendingStop = null; render(lastData); };
        cf.append(yes, no); card.append(cf);
      }
      if (streamerError[c.name]) card.append(el('div', 'del-err pad', streamerError[c.name]));

      // Settings for this streamer
      const set = el('div', 'settings');
      const yl = el('label', null, 'Upload to YouTube ');
      const ys = el('select');
      [['', 'No upload']].concat(data.youtube_accounts.map(a => [a.name, a.name])).forEach(([v, t]) => { const o = el('option', null, t); o.value = v; ys.append(o); });
      if (c.youtube && !data.youtube_accounts.some(a => a.name === c.youtube)) { const o = el('option', null, c.youtube + ' (not set up)'); o.value = c.youtube; ys.append(o); }
      ys.value = c.youtube || '';
      ys.onchange = () => streamerAction(c.name, { op: 'set', youtube: ys.value });
      yl.append(ys);
      const tl = el('label', null, 'Your Twitch login ');
      const ts = el('select');
      [['auto', 'Auto (where you are ad-free)'], ['on', 'Always'], ['off', 'Never (anonymous)']].forEach(([v, t]) => { const o = el('option', null, t); o.value = v; ts.append(o); });
      ts.value = c.twitch_auth || 'auto';
      ts.onchange = () => streamerAction(c.name, { op: 'set', twitch_auth: ts.value });
      tl.append(ts);
      const pl = el('label', null, 'PC scan after each stream ');
      const ps = el('select');
      [['off', 'Off'], ['ask', 'Ask me']].forEach(([v, t]) => { const o = el('option', null, t); o.value = v; ps.append(o); });
      ps.value = c.pc_scan || 'off';
      ps.title = 'Subtitles, translation and spoken-word moments, made on your PC. With "Ask me" a YouTube upload waits for your choice.';
      ps.onchange = () => streamerAction(c.name, { op: 'set', pc_scan: ps.value });
      pl.append(ps);
      const sl = el('label', null, '');
      const ss = el('select');
      STORAGE_PRESETS.forEach(([v, t]) => { const o = el('option', null, t); o.value = v; ss.append(o); });
      const cur = c.storage ? (c.storage.footage_days || 0) + '/' + (c.storage.keep_last || 0) : '0/0';
      if (!STORAGE_PRESETS.some(([v]) => v === cur)) { const o = el('option', null, 'Video: ' + (c.storage.footage_days ? c.storage.footage_days + ' days' : '') + (c.storage.footage_days && c.storage.keep_last ? ', ' : '') + (c.storage.keep_last ? 'newest ' + c.storage.keep_last : '')); o.value = cur; ss.append(o); }
      ss.value = cur;
      ss.title = 'Old video is deleted by itself; chat, transcript and summary always stay (and stay searchable). Recordings you mark "Keep video" are left alone.';
      ss.onchange = () => { const [d, n] = ss.value.split('/').map(Number); streamerAction(c.name, { op: 'set', storage: { footage_days: d, keep_last: n } }); };
      sl.append(ss);
      const ql = el('label', null, 'Quality ');
      const rs = data.recording || {}, dq = QUALITIES.find(q => q[0] === (rs.quality || rs.config_quality)), tw = plat.platform === 'twitch';
      const qs = el('select');
      [['', 'Default (' + (dq ? dq[1].toLowerCase() : rs.config_quality || 'best') + ')']].concat(QUALITIES.filter(q => tw || q[0] !== 'max')).forEach(([v, t]) => { const o = el('option', null, t); o.value = v; qs.append(o); });
      qs.value = c.quality || ''; qs.title = QUALITY_NOTE[c.quality] || 'The default is chosen in Settings > Recording';
      qs.onchange = () => streamerAction(c.name, { op: 'set', quality: qs.value });
      ql.append(qs);
      if (tw) set.append(ql, yl, tl, pl, sl); else set.append(ql, yl, pl, sl);
      if (c.quality === 'max' && tw) set.append(el('div', 'setnote', QUALITY_NOTE.max));
      if (c.listed) {
        if (pendingRemove === c.name) {
          const w = el('span', 'rmconfirm', 'Remove ' + c.name + ' from the list?' + (c.recording_count ? ' Its ' + c.recording_count + ' recording' + (c.recording_count === 1 ? '' : 's') + ' stay on the server; delete them on the Recordings tab if you want them gone.' : ''));
          const y = el('button', 'act del sure', 'Remove'); y.onclick = () => streamerAction(c.name, { op: 'remove' });
          const n = el('button', 'act', 'Cancel'); n.onclick = () => { pendingRemove = null; render(lastData); };
          w.append(y, n); set.append(w);
        } else {
          const rm = el('button', 'act del', 'Remove streamer');
          if (c.enabled) { rm.disabled = true; rm.title = 'Switch recording off first'; }
          else rm.onclick = () => { pendingRemove = c.name; render(lastData); };
          set.append(rm);
        }
      }
      card.append(set);

      if (c.recording || c.stale) {
        const n = el('div', 'now');
        const t = el('div', 'title'); t.textContent = c.title || '(no title)'; if (c.game) { const g = el('span', null, ' · ' + c.game); t.append(g); }
        n.append(t, stat('Recorded', dur(c.seconds)), stat('Size', mb(c.bytes)), stat('Chat lines', String(c.chat)),
          stat('Gaps', String(c.gaps)), stat('Ads skipped', String(c.ads)), stat('Cron runs', c.runs + (c.kills ? ' (' + c.kills + ' killed)' : '')));
        if (c.now_quality) n.append(stat('Quality', c.now_quality));
        if (c.viewer) n.append(stat('Watching as', c.viewer));
        if (c.checkin && c.checkin.text) {
          const ck = el('div', 'checkin');
          ck.append(el('b', null, 'AI check-in ' + ago(c.checkin.at, now) + ': '), document.createTextNode(c.checkin.text));
          n.append(ck);
        }
        card.append(n);
        var nowEl = n;
      }

      const cols = el('div', 'cols');
      const recs = el('div', 'section'); recs.append(el('h3', null, 'Recordings (' + c.recording_count + ')'));
      const table = el('table', 'rectable');
      if (!c.recordings.length) recs.append(el('div', 'rec-sub', 'None yet.'));
      c.recordings.forEach(r => {
        const tr = el('tr'); const a = el('td'); const b = el('td', 'r');
        // A small picture of the recording: the AI thumbnail, else a frame the recorder took, else a plain tile.
        const th = el('td', 'rthumb');
        const pic = r.extras && r.extras.thumbnail ? ['thumbnail.jpg', r.extras.thumbnail] : r.preview ? ['preview.jpg', r.preview] : null;
        if (pic) { const im = el('img'); im.src = '?ch=' + encodeURIComponent(c.name) + '&file=' + encodeURIComponent(r.folder) + '&name=' + pic[0] + '&v=' + pic[1]; im.alt = ''; im.loading = 'lazy'; th.append(im); }
        else th.append(el('span', 'nopic', r.text_only ? 'text' : r.status === 'recording' ? '● REC' : ''));
        if (r.seconds) th.append(el('span', 'rlen', hms(r.seconds)));
        a.append(el('div', 'rec-title', r.title || r.folder));
        const sub = [r.started ? r.started.slice(0, 16) : r.folder, r.seconds ? dur(r.seconds) : null, r.codec && r.codec !== 'h264' ? (r.quality || '').replace(/ \(.*$/, '') + ' ' + r.codec.toUpperCase() : null, Object.keys(r.files).filter(f => f !== 'chat.txt').join(', ') || 'no video', r.files['chat.txt'] ? 'chat' : null].filter(Boolean).join(' · ');
        a.append(el('div', 'rec-sub', sub));
        if (r.convert) {
          const c = r.convert;
          if (c.state === 'running' && c.pct != null) {
            const bar = el('div', 'bar convert'); const i = el('i'); i.style.width = c.pct + '%'; bar.append(i); a.append(bar);
          }
          a.append(el('div', 'rec-sub', 'MP4 conversion: ' + (c.state === 'running'
            ? (c.pct != null ? c.pct.toFixed(0) + '%' : 'running') + (c.eta_min != null ? ' · ~' + c.eta_min + ' min left' : '') + (c.attempt > 1 ? ' · attempt ' + c.attempt : '')
            : c.state)));
          if (c.youtube) a.append(el('div', 'rec-sub', 'Then uploaded to YouTube (' + c.youtube + ')'));
        }
        if (r.upload) {
          const pct = r.upload.size ? Math.floor(100 * r.upload.offset / r.upload.size) : 0;
          if (r.upload.started || r.upload.error) { const bar = el('div', 'bar'); const i = el('i'); i.style.width = pct + '%'; bar.append(i); a.append(bar); }
          const scanWait = r.scan && (r.scan.state === 'ask' || SCAN_ACTIVE.includes(r.scan.state)) && !r.upload.started;
          a.append(el('div', 'rec-sub', 'YouTube (' + r.upload.account + '): ' + (r.upload.started || r.upload.error ? pct + '%' : scanWait ? 'waits for the PC scan' : 'queued, starts at the next cron run when nothing is recording') + (r.upload.error ? ' · ' + r.upload.error : '')));
        }
        if (r.gaps) a.append(el('div', 'rec-sub', 'Gap repair: ' + (r.gaps.state === 'pending' || r.gaps.state === 'working'
          ? r.gaps.holes + ' hole(s), ' + hms(r.gaps.missing) + ' missing (ad breaks, drops) - filling them from the Twitch VOD' + (r.gaps.note ? ' · ' + r.gaps.note : '') + '; the MP4 conversion waits for it'
          : (r.gaps.note || r.gaps.state))));
        if (r.text_only) a.append(el('div', 'rec-sub text-only', 'Text only: video deleted ' + (r.text_only.when || '').slice(0, 10) + (r.text_only.why && r.text_only.why.startsWith('storage rule') ? ' by the storage rule' : '') + ' · chat, transcript and summary kept'));
        if (r.scan) a.append(scanLine(c, r));
        if (r.ai && (r.ai.state !== 'done' || !r.ai.has_text)) a.append(aiLine(c, r));
        if (r.youtube) { const l = el('a', null, 'YouTube (' + r.youtube.privacy + ')'); l.href = r.youtube.url; l.target = '_blank'; l.rel = 'noopener noreferrer'; const d = el('div', 'rec-sub'); d.append(l); a.append(d); }
        b.append(el('span', 'pill p-' + r.status.replace(' ', '-'), r.status)); b.append(el('div', 'rec-sub', mb(r.size)));
        const key = c.name + '/' + r.folder;
        const acts = el('div', 'acts');
        if (r.playable) {
          const pl = el('a', 'act play', '\u25B6 Play');
          pl.href = '?ch=' + encodeURIComponent(c.name) + '&play=' + encodeURIComponent(r.folder);
          pl.target = '_blank'; pl.rel = 'noopener';
          pl.title = 'Watch with chat in a new tab';
          acts.append(pl);
        }
        if (r.status !== 'recording' && r.status !== 'interrupted') {
          const tx = el('a', 'act', 'Text');
          tx.href = '?ch=' + encodeURIComponent(c.name) + '&text=' + encodeURIComponent(r.folder);
          tx.target = '_blank'; tx.rel = 'noopener';
          tx.title = 'Read the summary, spoken words and chat, with chat activity and viewers' + (r.text_only ? ' (the video was deleted, the text is kept)' : '');
          acts.append(tx);
        }
        const queuedYt = r.upload || (r.convert && r.convert.youtube);
        if (queuedYt) {
          const cu = el('button', 'act', 'Cancel upload');
          cu.title = 'Take this recording out of the YouTube upload queue';
          cu.onclick = () => ytAction({ op: 'cancel', channel: c.name, folder: r.folder }, key);
          acts.append(cu);
          if (ytCancelErr && ytCancelErr.key === key) a.append(el('div', 'del-err', ytCancelErr.msg));
        } else if (!queuedYt && data.youtube_accounts.length && r.status !== 'recording' && r.status !== 'interrupted' && Object.keys(r.files).some(f => f.startsWith('video'))) {
          const yb = el('button', 'act', r.youtube ? 'Upload again' : 'YouTube');
          yb.title = r.youtube ? 'Already on YouTube - upload it once more' : 'Upload this recording to YouTube';
          yb.onclick = () => { pendingYt = key; ytError = null; pendingDelete = null; render(lastData); };
          acts.append(yb);
        }
        if (r.scan && SCAN_ACTIVE.includes(r.scan.state)) {
          const so = el('button', 'act', 'Open scan'); so.title = 'Open the scan page (it continues where it stopped)';
          so.onclick = () => openScan(c.name, r.folder, false);
          acts.append(so);
        } else if (r.status !== 'recording' && r.status !== 'interrupted' && Object.keys(r.files).some(f => f.startsWith('video'))) {
          const sb = el('button', 'act', r.scan && r.scan.state === 'done' ? 'Scan again' : 'Scan');
          sb.title = 'Subtitles, translation and spoken-word moments, made on this PC (Chrome or Edge)';
          sb.onclick = () => openScan(c.name, r.folder, true);
          acts.append(sb);
        }
        if (data.ai_summary && data.ai_summary.available) {
          if (r.ai && r.ai.has_text) {
            const sb = el('button', 'act' + (openSummary === key ? ' on' : ''), 'Summary');
            sb.title = 'Read the AI summary of this stream';
            sb.onclick = () => { openSummary = openSummary === key ? null : key; render(lastData); };
            acts.append(sb);
          } else if (!(r.ai && AI_ACTIVE.includes(r.ai.state)) && r.status !== 'recording' && r.status !== 'interrupted' && (r.files['chat.txt'] || r.playable)) {
            const sb = el('button', 'act', 'Summarize');
            sb.title = data.ai_summary.key.set || data.ai_summary.key.pending ? 'Let Claude write a summary of this stream' : 'Write a summary on this PC with Chrome\'s built-in AI (no API key set)';
            sb.onclick = () => summarize(c, r);
            acts.append(sb);
          }
        }
        if (c.storage && !r.text_only && r.status === 'done') {
          const kb = el('button', 'act' + (r.keep_footage ? ' on' : ''), r.keep_footage ? 'Video kept' : 'Keep video');
          kb.title = r.keep_footage ? 'The storage rule leaves this video alone - click to let it go like the others' : 'Keep this video, whatever the storage rule says';
          kb.onclick = () => footageAction(c, r, { op: 'keep', keep: !r.keep_footage });
          acts.append(kb);
        }
        const del = el('button', 'act del', 'Delete');
        if (r.busy) { del.disabled = true; del.title = "Can't delete now: " + r.busy; }
        else del.onclick = () => { pendingDelete = key; deleteError = null; pendingYt = null; render(lastData); };
        acts.append(del);
        // Play and Text stay in sight; everything else goes in the ⋯ menu.
        const rest = [...acts.children].filter(x => !(x.classList.contains('play') || x.textContent === 'Text'));
        if (rest.length > 1) {
          const dd = el('details', 'more'); const sm = el('summary', 'act', '⋯'); sm.title = 'More: ' + rest.map(x => x.textContent).join(', '); sm.setAttribute('aria-label', 'More actions');
          const menu = el('div', 'menu'); rest.forEach(x => menu.append(x)); dd.append(sm, menu);
          dd.open = openMenu === key; dd.addEventListener('toggle', () => { if (dd.open) openMenu = key; else if (openMenu === key) openMenu = null; });
          acts.append(dd);
        }
        b.append(acts);
        tr.append(th, a, b); table.append(tr);
        if (openSummary === key && r.ai && r.ai.has_text) table.append(summaryRow(c, r));
        if (pendingYt === key) {
          const ctr = el('tr', 'confirm yt'); const td = el('td'); td.colSpan = 3;
          td.append(el('span', null, (r.youtube ? 'Already on YouTube (' + r.youtube.account + '). Upload "' : 'Upload "') + (r.title || r.folder) + '" to'));
          const sel = el('select');
          data.youtube_accounts.forEach(acc => { const o = el('option', null, acc.name + (acc.error ? ' (problem)' : '')); o.value = acc.name; sel.append(o); });
          sel.value = data.youtube_accounts.some(acc => acc.name === c.youtube) ? c.youtube : data.youtube_accounts[0].name;
          const go = el('button', 'act play', ytBusy ? 'Queuing…' : 'Upload');
          go.disabled = ytBusy;
          go.onclick = () => ytAction({ op: 'queue', channel: c.name, folder: r.folder, account: sel.value }, key);
          const no = el('button', 'act', 'Cancel');
          no.onclick = () => { pendingYt = null; ytError = null; render(lastData); };
          td.append(sel, go, no);
          td.append(el('div', 'rec-sub', 'Same title, description and moments as the automatic upload. It starts at the next cron run when nothing is recording' + (r.convert ? ', after the MP4 conversion' : '') + '.'));
          if (ytError) td.append(el('div', 'del-err', ytError));
          ctr.append(td); table.append(ctr);
        }
        if (pendingDelete === key) {
          const ctr = el('tr', 'confirm'); const td = el('td'); td.colSpan = 3;
          const hasVideo = !r.text_only && Object.keys(r.files).some(f => f.startsWith('video'));
          td.append(el('span', null, hasVideo
            ? 'Delete "' + (r.title || r.folder) + '"? "Video only" frees the space and keeps chat, transcript and summary (still searchable). "Everything" removes the whole folder for good. '
            : 'Delete "' + (r.title || r.folder) + '" (' + mb(r.size) + ')? Chat, transcript, summary and everything else in this folder will be gone for good. '));
          if (hasVideo) {
            const vo = el('button', 'act del', deleting ? 'Deleting…' : 'Video only');
            vo.disabled = deleting;
            vo.onclick = () => footageAction(c, r, { op: 'delete' });
            td.append(vo);
          }
          const yes = el('button', 'act del sure', deleting ? 'Deleting…' : hasVideo ? 'Everything' : 'Yes, delete');
          yes.disabled = deleting;
          yes.onclick = () => doDelete(c.name, r.folder);
          const no = el('button', 'act', 'Cancel');
          no.onclick = () => { pendingDelete = null; deleteError = null; render(lastData); };
          td.append(yes, no);
          if (deleteError) td.append(el('div', 'del-err', deleteError));
          ctr.append(td); table.append(ctr);
        }
      });
      recs.append(table);

      const log = el('div', 'section');
      const lh = el('h3', 'loghead', 'Recent log');
      if (c.log_size) {
        const links = el('span', 'loglinks');
        [['Full log', '&quiet=1', 'The whole log without the routine "offline" lines'], ['everything', '', 'The whole log, every line'], ['download', '&dl=1', 'Save the whole log as a file']]
          .forEach(([t, q, tip]) => { const a = el('a', null, t); a.href = '?log=' + encodeURIComponent(c.name) + q; a.target = '_blank'; a.rel = 'noopener'; a.title = tip; links.append(a); });
        links.append(el('span', 'muted', c.log_size < 1048576 ? Math.max(1, Math.round(c.log_size / 1024)) + ' KB' : mb(c.log_size)));
        if (c.log_old_size) {
          const o = el('a', null, 'older part'); o.href = '?log=' + encodeURIComponent(c.name) + '&old=1&quiet=1'; o.target = '_blank'; o.rel = 'noopener';
          o.title = 'The log before its last rotation (' + mb(c.log_old_size) + ')';
          links.append(o);
        }
        lh.append(links);
      }
      log.append(lh);
      const lg = el('div', 'log'); c.log.slice().reverse().forEach(l => lg.append(logLine(l))); log.append(lg);
      cols.append(recs, log); card.append(cols);
      return { card, head, sw, set, nowEl: typeof nowEl !== 'undefined' ? nowEl : null, recs, log };
  }

  // ================================================================ pages (#home, #streamers, #s/<name>, #search, #alerts, #status, #settings/<pane>)
  let route = { view: 'home', name: null, tab: 'recordings', pane: 'recording' }, openMenu = null, sFilter = 'all';
  function parseRoute() {
    const h = decodeURIComponent(location.hash.replace(/^#\/?/, '')), [a, b, c] = h.split('/');
    if (a === 's' && b) route = { view: 'streamer', name: b, tab: ['recordings', 'clips', 'settings', 'log'].includes(c) ? c : 'recordings', pane: route.pane };
    else if (a === 'settings') route = { view: 'settings', name: null, tab: route.tab, pane: ['recording', 'ai', 'youtube', 'clips', 'setup', 'account'].includes(b) ? b : 'recording' };
    else route = { view: ['home', 'streamers', 'search', 'alerts', 'status'].includes(a) ? a : 'home', name: null, tab: 'recordings', pane: route.pane };
  }
  window.addEventListener('hashchange', () => { parseRoute(); openMenu = null; if (lastData) render(lastData); document.querySelector('main').style.minHeight = ''; window.scrollTo(0, 0); });
  parseRoute();
  const PLAT_COLOR = { twitch: '#b3a6ff', kick: '#53fc18', youtube: '#ff6b6b' };
  const shortName = c => (c.platform || {}).name || c.name;
  /** A streamer's picture: the platform's profile picture when the recorder fetched it, else a coloured initial. */
  function avatar(c, size) {
    const a = el('span', 'avatar'); a.style.width = a.style.height = size + 'px'; a.style.fontSize = Math.round(size * 0.4) + 'px';
    if (c.images && c.images.avatar) { const im = el('img'); im.src = '?chimg=' + encodeURIComponent(c.name) + '&v=' + c.images.v; im.alt = ''; a.append(im); }
    else { a.textContent = shortName(c).slice(0, 1).toUpperCase(); a.style.background = PLAT_COLOR[(c.platform || {}).platform || 'twitch']; }
    return a;
  }
  function banner(c, cls) {
    const b = el('div', cls);
    if (c.images && c.images.banner) { const im = el('img'); im.src = '?chimg=' + encodeURIComponent(c.name) + '&kind=banner&v=' + c.images.v; im.alt = ''; im.loading = 'lazy'; b.append(im); }
    else b.classList.add('plain-' + ((c.platform || {}).platform || 'twitch'));
    return b;
  }
  const badgeFor = c => !c.enabled ? (c.wrapping_up ? ['b-warn', 'Stopping…'] : ['b-off', 'Off']) : c.recording ? ['b-live', 'Recording'] : c.not_found ? ['b-warn', 'Not found'] : c.stale ? ['b-warn', 'No sign of life'] : ['b-idle', 'Waiting for stream'];

  // ---- header: the running job (not on Home), and a new alert once (every page)
  function renderHeaderJob(data) {
    const jobs = [], waiting = [];
    data.channels.forEach(c => c.recordings.forEach(r => {
      const who = shortName(c), href = '#s/' + encodeURIComponent(c.name), what = r.title || r.folder;
      if (r.convert && r.convert.state === 'running') jobs.push({ text: 'Converting ' + who, pct: r.convert.pct, eta: r.convert.eta_min, href, title: 'Converting to MP4: ' + who + ' · ' + what });
      else if (r.convert) waiting.push('conversion of ' + who + ' (' + r.convert.state + ')');
      if (r.upload && r.upload.started && !r.upload.error && r.upload.size) jobs.push({ text: 'Uploading ' + who + ' to YouTube', pct: 100 * r.upload.offset / r.upload.size, eta: null, href, title: 'Uploading to YouTube: ' + who + ' · ' + what });
      else if (r.upload) waiting.push('upload of ' + who + (r.upload.error ? ' (waiting: ' + r.upload.error + ')' : ' (queued)'));
    }));
    const pill = $('#jobPill'), line = $('#jobLine');
    // Phones: the line on top of the floating bar (every page), the job itself in the "More" sheet
    const pl = $('#pillLine'), p0 = jobs.length && jobs[0].pct != null ? Math.max(0, Math.min(100, jobs[0].pct)) : null, sj = $('#sheetJob');
    pl.hidden = p0 == null; if (p0 != null) pl.firstElementChild.style.width = p0 + '%';
    sj.hidden = !jobs.length; if (jobs.length) { sj.textContent = jobs[0].text + (p0 != null ? ' · ' + p0.toFixed(0) + '%' : ''); sj.href = jobs[0].href; }
    if (!jobs.length || route.view === 'home') { pill.hidden = true; line.hidden = true; return; }
    const j = jobs[0], pct = j.pct != null ? Math.max(0, Math.min(100, j.pct)) : null, more = jobs.length - 1 + waiting.length;
    const t = $('#jobText'); t.replaceChildren(j.text + (pct != null ? ' · ' + pct.toFixed(0) + '%' : '') + (j.eta ? ' · about ' + j.eta + ' min left' : ''));
    if (more) t.append(el('span', 'more', ' · +' + more + ' more'));
    pill.href = j.href;
    pill.title = [j.title].concat(jobs.slice(1).map(x => x.title + (x.pct != null ? ' · ' + x.pct.toFixed(0) + '%' : '')), waiting.map(w => 'Next: ' + w)).join('\n');
    pill.hidden = false;
    line.hidden = pct == null; if (pct != null) line.style.width = pct + '%';
  }
  const ANNOUNCED_KEY = 'recdash-alerts-announced';
  let segBusy = false;
  function announceAlerts(data) {
    const top = data.alerts[0]; if (!top || segBusy) return;
    const topId = parseFloat(top.id);
    let ann = NaN; try { ann = parseFloat(localStorage.getItem(ANNOUNCED_KEY)); } catch (e) {}
    const remember = () => { try { localStorage.setItem(ANNOUNCED_KEY, String(topId)); } catch (e) {} };
    if (isNaN(ann)) { remember(); return; }            // first visit in this browser: nothing old is announced
    if (topId <= ann) return;
    const fresh = data.alerts.filter(a => parseFloat(a.id) > Math.max(ann, getSeen()));
    remember();
    if (!fresh.length) return;
    const a = fresh[0], wrap = $('#pillWrap'), seg = $('#alertSeg'), span = $('#alertSegText');
    const ch = data.channels.find(c => c.name === a.channel);
    const d = new Date((a.time || '').replace(' ', 'T'));
    const text = a.subject.replace(/^\[Recorder\]\s*/, '') + (ch ? ' · ' + shortName(ch) : '') + (isNaN(d) ? '' : ' · ' + d.toLocaleTimeString([], { hour: '2-digit', minute: '2-digit' }));
    $('#alertSegHead').textContent = fresh.length > 1 ? fresh.length + ' new alerts' : 'New alert';
    span.textContent = text; seg.title = text + ' - open the alerts';
    seg.style.setProperty('--tkdur', Math.max(6, Math.min(20, text.length * 0.13)) + 's');
    const hdr = document.querySelector('header');
    segBusy = true; seg.hidden = false; wrap.classList.add('joined');
    const end = () => { seg.classList.remove('wide'); setTimeout(() => { hdr.classList.remove('alerting'); seg.classList.remove('show'); setTimeout(() => { seg.hidden = true; wrap.classList.remove('joined'); segBusy = false; }, 500); }, 400); };
    requestAnimationFrame(() => requestAnimationFrame(() => seg.classList.add('show')));
    setTimeout(() => {
      hdr.classList.add('alerting');
      if (matchMedia('(prefers-reduced-motion: reduce)').matches) { seg.classList.add('wide'); setTimeout(end, 6000); return; }
      seg.classList.add('wide');
      span.addEventListener('animationend', () => setTimeout(end, 300), { once: true });
    }, 1400);
  }

  function renderViews(data, freshAlerts) {
    renderHeaderJob(data);
    announceAlerts(data);
    document.querySelectorAll('.view').forEach(v => { v.hidden = v.dataset.view !== route.view; });
    document.querySelectorAll('.mainnav a, .pillnav a, .sheet a[data-nav]').forEach(a => a.classList.toggle('on', a.dataset.nav === (route.view === 'streamer' ? 'streamers' : route.view)));
    const v = data.version || {};
    $('#footVersion').textContent = 'Stream Recorder ' + (v.dashboard || '') + (v.update && v.update.newer ? ' · ' + v.update.latest + ' is out' : v.update ? ' · up to date' : '');
    $('#pillAlerts .pdot').hidden = !freshAlerts; $('#pillAlerts').setAttribute('aria-label', 'Alerts' + (freshAlerts ? ', ' + freshAlerts + ' new' : ''));
    $('#sheetStatus').textContent = $('#sysText').textContent;
    renderHome(data, freshAlerts);
    if (route.view === 'streamers') renderStreamers(data);
    if (route.view === 'streamer') renderStreamer(data);
    if (route.view === 'status') renderStatus(data);
    if (route.view === 'settings') renderSettings(data);
  }

  function renderHome(data, freshAlerts) {
    const live = data.channels.filter(c => c.recording);
    const hr = new Date().getHours();
    $('#hello').textContent = hr < 6 ? 'Good night' : hr < 12 ? 'Good morning' : hr < 18 ? 'Good afternoon' : 'Good evening';
    $('#helloSub').textContent = [live.length ? live.length + ' recording' : 'nothing live right now', freshAlerts ? freshAlerts + ' new alert' + (freshAlerts === 1 ? '' : 's') : null,
      data.last_cron_age != null ? 'last cron run ' + ago(data.now - data.last_cron_age, data.now) : null].filter(Boolean).join(' · ');
    const recCount = data.channels.reduce((n, c) => n + c.recording_count, 0);
    const big = $('#bigTiles'); big.replaceChildren();
    const tileLink = (href, cls, title, sub, icon) => { const a = el('a', 'bigtile ' + cls); a.href = href; a.append(svgIcon(icon), el('b', null, title), el('span', null, sub)); return a; };
    big.append(tileLink('#streamers', 'main', 'Streamers & recordings', data.channels.length + ' streamer' + (data.channels.length === 1 ? '' : 's') + ' · ' + recCount + ' recording' + (recCount === 1 ? '' : 's') + ' · play, read, clip', 'play'),
      tileLink('#streamers', '', 'Add a streamer', 'Type a name – Twitch, Kick or YouTube', 'plus'),
      tileLink('#search', '', 'Search everything', 'Chat, spoken words, summaries, bookmarks', 'search'));
    big.lastChild.addEventListener('click', () => setTimeout(() => { const q = $('#searchQ'); if (q) q.focus(); }, 50));
    big.children[1].addEventListener('click', () => setTimeout(() => $('#addName').focus(), 50));
    // Live now
    const ln = $('#liveNow'); ln.replaceChildren();
    if (!live.length) { /* the card only shows while someone is live */ }
    else {
    const lb = el('div', 'panel'); const lh = el('div', 'panelhead'); lh.append(el('b', null, 'Live now')); const all = el('a', null, 'All streamers'); all.href = '#streamers'; lh.append(all); lb.append(lh);
    live.forEach(c => {
      const row = el('a', 'liverow'); row.href = '#s/' + encodeURIComponent(c.name);
      const info = el('div', 'liveinfo');
      const t = el('div', 'livename'); t.append(el('b', null, shortName(c)), el('span', 'livebadge', '● REC ' + dur(c.seconds)));
      info.append(t, el('div', null, (c.title || '(no title)') + (c.game ? ' · ' + c.game : '')));
      if (c.checkin && c.checkin.text) info.append(el('div', 'muted small', 'AI check-in ' + ago(c.checkin.at, data.now) + ': ' + c.checkin.text));
      row.append(avatar(c, 52), info); lb.append(row);
    });
    ln.append(lb);
    }
    // Weekly digest (from Monday, for a week)
    renderDigestHome(data);
    // A few recent alerts: new ones stand out, like on the Alerts page
    const am = $('#alertsMini'); am.replaceChildren();
    const seen = getSeen();
    const ab = el('div', 'panel alertscard' + (freshAlerts ? ' hasnew' : '')); const ah = el('div', 'panelhead');
    const at = el('b', null, 'Alerts'); if (freshAlerts) at.append(el('span', 'newcount', freshAlerts + ' new'));
    const links = el('span', 'alinks');
    if (freshAlerts) { const mr = el('button', 'linkish', 'Mark as read'); mr.type = 'button'; mr.onclick = () => { setSeen(parseFloat(data.alerts[0].id)); render(lastData); }; links.append(mr); }
    const al = el('a', null, 'All ' + data.alerts.length); al.href = '#alerts'; links.append(al);
    ah.append(at, links); ab.append(ah);
    const ul = el('ul', 'alist' + (freshAlerts ? ' dimold' : ''));
    data.alerts.slice(0, Math.max(5, Math.min(freshAlerts, 8))).forEach(a => ul.append(alertRow(a, data, seen, false)));
    if (!data.alerts.length) ab.append(el('p', 'muted', 'No alerts.')); else ab.append(ul);
    am.append(ab);
  }

  /** One alert, the same on Home and on the Alerts page: picture, what happened and whose, the title, when; new ones tinted. */
  function alertRow(a, data, seen, withDetails) {
    const subj = a.subject.replace(/^\[Recorder\]\s*/, '');
    const ch = data.channels.find(c => c.name === a.channel);
    const dg = /^Weekly digest ready \((\d{4}-W\d\d)\)(?::\s*(.*))?$/.exec(subj);
    const m = /^(.*?): (.+)$/.exec(subj);
    let what = dg ? 'Weekly digest' : m ? m[1] : subj, detail = dg ? (dg[2] || 'Week ' + dg[1].slice(-2)) : m ? m[2] : '';
    if (/ streamed$/.test(what)) what = 'Stream recorded';
    if (/ is live$/.test(what)) what = 'Recording started';
    const isNew = parseFloat(a.id) > seen;
    const li = el('li', 'arow ' + a.level + (isNew ? ' new' : '')); li.title = subj;
    const pic = ch ? avatar(ch, 30) : el('span', 'apic ' + a.level);
    const txt = el('div', 'atxt');
    const top = el('div', 'atop'); top.append(el('span', 'dot ' + a.level), el('b', null, what));
    const sub = ch ? shortName(ch) : dg ? dg[1].replace('-W', ' week ') : '';
    if (sub) top.append(el('span', 'muted', sub));
    txt.append(top);
    if (detail && dg && !withDetails) {   // Home: the digest's headline opens it
      const b = el('button', 'adetail alink', detail + ' ›'); b.type = 'button'; b.title = 'Read the digest of ' + dg[1];
      b.onclick = () => openDigest(dg[1]); txt.append(b);
    } else if (detail) txt.append(el('div', 'adetail', detail));
    if (withDetails) {
      const d = el('details'); d.dataset.key = 'alert:' + a.id; d.append(el('summary', null, 'Details'), el('pre', null, a.body)); txt.append(d);
    }
    if (dg && withDetails) {
      const rb = el('button', 'linkish', 'Read the digest'); rb.type = 'button';
      rb.onclick = () => openDigest(dg[1]); txt.append(rb);
    }
    const go = alertLink(a);
    if (go && !dg) { const l = el('a', 'linkish', go[1]); l.href = go[0]; if (go[0][0] === '?') { l.target = '_blank'; l.rel = 'noopener'; } if (withDetails) txt.append(l); else { li.classList.add('goes'); li.onclick = e => { if (!e.target.closest('a,button')) l.click(); }; } }
    const t = (a.time || '').replace(' ', 'T'), d = new Date(t);
    const when = el('span', 'awhen', isNaN(d) ? (a.time || '').slice(5, 16)
      : (d.toDateString() === new Date().toDateString() ? '' : d.toLocaleDateString([], { day: 'numeric', month: 'short' }) + ' ') + d.toLocaleTimeString([], { hour: '2-digit', minute: '2-digit' }));
    li.append(pic, txt, when);
    return li;
  }
  /** Where an alert leads: [address, words], or null. "play:streamer/folder@seconds" or a page of the dashboard. */
  function alertLink(a) {
    const m = /^play:([a-z0-9_.-]+)\/([A-Za-z0-9_-]+)@(\d+)$/i.exec(a.link || '');
    if (m) {
      const c = lastData.channels.find(x => x.name === m[1]), r = c && c.recordings.find(x => x.folder === m[2]), text = r && !r.playable;   // no video (yet, or anymore): its text
      return ['?ch=' + encodeURIComponent(m[1]) + (text ? '&text=' : '&play=') + encodeURIComponent(m[2]) + (text ? '#tab=summary&t=' : '#t=') + Math.max(0, +m[3] - 3), text ? 'Read the moment' : 'Watch the moment'];
    }
    return /^#s\/[a-z0-9_.-]+(\/clips)?$/i.test(a.link || '') ? [a.link, /clips$/.test(a.link) ? 'Open the clips' : 'Open the streamer'] : null;
  }
  async function openDigest(week) {
    try { const j = await post('?aiextra=1', { op: 'digest_read', week }); openTextReader('Weekly digest · ' + week.replace('-W', ' week '), j.text); }
    catch (e) { alert(e.message); }
    try { localStorage.setItem('recdash-digest-read', week); } catch (e) {}
    if (lastData) render(lastData);
  }
  function renderDigestHome(data) {
    const box = $('#digestHome'); box.replaceChildren();
    const ai = data.ai_summary || {}, d = ai.digest_latest;
    if (!d || !d.title && !d.intro || data.now - d.made > 7 * 86400) return;
    let read = ''; try { read = localStorage.getItem('recdash-digest-read') || ''; } catch (e) {}
    const card = el('div', 'panel digestcard' + (read === d.week ? '' : ' unread'));
    const main = el('div', 'dmain');
    const n = d.streams, who = Object.keys(d.streamers || {});
    main.append(el('div', 'muted small', (d.partial ? 'This week so far' : 'This week\u2019s digest') + ' · ' + d.week.replace('-W', ' week ') + (n ? ' · ' + n + ' stream' + (n === 1 ? '' : 's') : '') + (who.length ? ' from ' + who.length + ' streamer' + (who.length === 1 ? '' : 's') : '')));
    if (d.title) main.append(el('b', 'dtitle', d.title));
    if (d.intro) main.append(el('p', 'dintro', d.intro));
    const row = el('div', 'drow');
    const rb = el('button', 'act primary', 'Read the digest'); rb.type = 'button'; rb.onclick = () => openDigest(d.week);
    const eb = el('a', 'act', 'Earlier weeks'); eb.href = '#settings/ai';
    row.append(rb, eb); main.append(row);
    card.append(main);
    if (who.length) {
      const side = el('div', 'dside'); side.append(el('div', 'muted small', 'In this digest'));
      who.forEach(name => {
        const ch = data.channels.find(c => c.name === name || shortName(c).toLowerCase() === String(name).toLowerCase());
        const r = el('div', 'dwho'); if (ch) r.append(avatar(ch, 22));
        const k = (d.streamers || {})[name];
        r.append(el('span', null, (ch ? shortName(ch) : name) + (k ? ' · ' + k + ' stream' + (k === 1 ? '' : 's') : '')));
        side.append(r);
      });
      card.append(side);
    }
    box.append(card);
  }
  function svgIcon(kind) {
    const ns = 'http://www.w3.org/2000/svg', s = document.createElementNS(ns, 'svg');
    s.setAttribute('viewBox', '0 0 24 24'); s.setAttribute('width', '26'); s.setAttribute('height', '26'); s.setAttribute('fill', 'none'); s.setAttribute('stroke', 'currentColor'); s.setAttribute('stroke-width', '1.8'); s.setAttribute('aria-hidden', 'true');
    const paths = { play: ['M3 6a2 2 0 0 1 2-2h14a2 2 0 0 1 2 2v12a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2z', 'M10 9l5 3-5 3z'], plus: ['M12 3a9 9 0 1 1 0 18a9 9 0 1 1 0-18', 'M12 8v8M8 12h8'], search: ['M11 4a7 7 0 1 1 0 14a7 7 0 1 1 0-14', 'M20 20l-4-4'] }[kind] || [];
    paths.forEach(d => { const p = document.createElementNS(ns, 'path'); p.setAttribute('d', d); s.append(p); });
    return s;
  }

  function renderStreamers(data) {
    const counts = { all: data.channels.length, live: data.channels.filter(c => c.recording).length, off: data.channels.filter(c => !c.enabled).length };
    ['twitch', 'kick', 'youtube'].forEach(p => { counts[p] = data.channels.filter(c => ((c.platform || {}).platform || 'twitch') === p).length; });
    const f = $('#filters'); f.replaceChildren();
    [['all', 'All'], ['live', 'Live'], ['twitch', 'Twitch'], ['kick', 'Kick'], ['youtube', 'YouTube'], ['off', 'Off']].forEach(([k, t]) => {
      if (k !== 'all' && !counts[k]) return;
      const b = el('button', 'fchip' + (sFilter === k ? ' on' : ''), t + ' ' + counts[k]); b.type = 'button';
      b.onclick = () => { sFilter = k; renderStreamers(lastData); }; f.append(b);
    });
    const g = $('#sgrid'); g.replaceChildren();
    data.channels.filter(c => sFilter === 'all' || (sFilter === 'live' ? c.recording : sFilter === 'off' ? !c.enabled : ((c.platform || {}).platform || 'twitch') === sFilter)).forEach(c => {
      const card = el('a', 'scard'); card.href = '#s/' + encodeURIComponent(c.name);
      const bn = banner(c, 'sbanner'); const plat = c.platform || { platform: 'twitch', label: 'Twitch' };
      bn.append(el('span', 'splat plat-' + plat.platform, plat.label));
      if (c.recording) bn.append(el('span', 'slive', '● REC ' + dur(c.seconds)));
      card.append(bn);
      const who = el('div', 'swho'); const nm = el('div'); const [bc, bt] = badgeFor(c);
      nm.append(el('b', null, shortName(c)), el('div', 'muted small', c.recording ? (c.title || '') : bt));
      who.append(avatar(c, 56), nm); card.append(who);
      const last = c.recordings[0];
      const st = el('div', 'sstats');
      [['Recordings', String(c.recording_count)], ['Last stream', c.recording ? 'now' : last && last.started ? last.started.slice(0, 10) : '–'], ['Storage', mb(c.recordings.reduce((n, r) => n + (r.size || 0), 0))]]
        .forEach(([k, v]) => { const d = el('div'); d.append(el('span', 'muted small', k), el('b', null, v)); st.append(d); });
      card.append(st);
      if (!c.enabled) card.classList.add('off');
      g.append(card);
    });
    const add = el('button', 'scard add'); add.type = 'button'; add.append(svgIcon('plus'), el('span', null, 'Add a streamer'));
    add.onclick = () => { $('#addName').focus(); window.scrollTo({ top: 0, behavior: 'smooth' }); };
    g.append(add);
  }

  function renderStreamer(data) {
    const box = $('#streamerPage'); box.replaceChildren();
    const c = data.channels.find(x => x.name === route.name);
    if (!c) { box.append(el('p', 'muted', 'No streamer "' + route.name + '". '), Object.assign(el('a', null, 'All streamers'), { href: '#streamers' })); return; }
    const parts = channelParts(c, data, data.now);
    box.append(banner(c, 'pbanner'));
    const hero = el('div', 'phero');
    const txt = el('div', 'ptxt');
    const back = el('a', 'small', '← All streamers'); back.href = '#streamers';
    const plat = c.platform || { platform: 'twitch', label: 'Twitch' };
    const h = el('h1'); h.append(el('span', null, shortName(c) + ' '), el('span', 'splat inline plat-' + plat.platform, plat.label));
    const [bc, bt] = badgeFor(c);
    const sub = el('div', 'muted'); sub.append(el('span', 'badge ' + bc, bt), ' ' + c.recording_count + ' recording' + (c.recording_count === 1 ? '' : 's') + ' · ' + mb(c.recordings.reduce((n, r) => n + (r.size || 0), 0)) + (c.youtube ? ' · uploads to YouTube "' + c.youtube + '"' : ''));
    txt.append(back, h, sub);
    const sw = el('div', 'pswitch'); sw.append(parts.sw, el('span', null, c.enabled ? 'Recording on' : 'Recording off'));
    hero.append(avatar(c, 96), txt, sw); box.append(hero);
    parts.card.querySelectorAll(':scope > .stopconfirm, :scope > .del-err').forEach(x => box.append(x));
    if (parts.nowEl) box.append(parts.nowEl);
    const tabs = el('nav', 'tabs'); tabs.setAttribute('aria-label', 'Streamer');
    const nClips = c.recordings.reduce((n, r) => n + clipsOf(c, r).length, 0);
    [['recordings', 'Recordings (' + c.recording_count + ')'], ['clips', 'Clips' + (nClips ? ' (' + nClips + ')' : '')], ['settings', 'Settings'], ['log', 'Log']].forEach(([k, t]) => {
      const a = el('a', route.tab === k ? 'on' : null, t); a.href = '#s/' + encodeURIComponent(c.name) + '/' + k; tabs.append(a);
    });
    box.append(tabs);
    const pane = el('div', 'tabpane');
    if (route.tab === 'settings') { pane.append(parts.set); pane.classList.add('panel'); }
    else if (route.tab === 'clips') pane.append(renderClips(c, data));
    else if (route.tab === 'log') pane.append(parts.log);
    else { const h3 = parts.recs.querySelector('h3'); if (h3) h3.remove(); pane.append(parts.recs); }
    box.append(pane);
  }

  // Face cam for Shorts: Claude finds it once; here you can check it, draw it yourself, or say there is none.
  const fcDraft = {}; let fcBusy = false; const fcMsg = {};
  function faceCamBox(c) {
    const fc = c.facecam || {}, wrap = el('div', 'fcbox');
    wrap.append(el('h3', null, 'Face cam for Shorts'));
    wrap.append(el('p', 'muted', 'A "face cam + game" Short puts this part of the picture on top and the game below it. Drag on the picture to draw the box yourself.'));
    const box = fcDraft[c.name] || fc.box;
    if (fc.image) {
      const stage = el('div', 'fcstage');
      const im = el('img'); im.src = '?chimg=' + encodeURIComponent(c.name) + '&kind=facecam&v=' + fc.image; im.alt = 'A picture from the stream'; im.draggable = false;
      const r = el('div', 'fcrect' + (fcDraft[c.name] ? ' draft' : ''));
      const place = b => { r.style.display = b ? '' : 'none'; if (b) Object.assign(r.style, { left: b.x * 100 + '%', top: b.y * 100 + '%', width: b.w * 100 + '%', height: b.h * 100 + '%' }); };
      place(box);
      stage.append(im, r);
      let p0 = null;
      const at = e => { const q = stage.getBoundingClientRect(); return [Math.max(0, Math.min(1, (e.clientX - q.left) / q.width)), Math.max(0, Math.min(1, (e.clientY - q.top) / q.height))]; };
      stage.onpointerdown = e => { e.preventDefault(); p0 = at(e); fcBusy = true; stage.setPointerCapture(e.pointerId); r.classList.add('draft'); };
      stage.onpointermove = e => { if (!p0) return; const [x, y] = at(e); place({ x: Math.min(p0[0], x), y: Math.min(p0[1], y), w: Math.abs(x - p0[0]), h: Math.abs(y - p0[1]) }); };
      stage.onpointerup = e => {
        if (!p0) return; const [x, y] = at(e);
        const b = { x: Math.min(p0[0], x), y: Math.min(p0[1], y), w: Math.abs(x - p0[0]), h: Math.abs(y - p0[1]) }; p0 = null; fcBusy = false;
        if (b.w > 0.04 && b.h > 0.04) { fcDraft[c.name] = b; fcMsg[c.name] = 'Not saved yet.'; } render(lastData);
      };
      wrap.append(stage);
    }
    const st = el('p', 'rec-sub', fcMsg[c.name] || (fc.box ? 'Face cam ' + (fc.by === 'you' ? 'set by you' : 'found by Claude') + '.' : fc.note ? fc.note[0].toUpperCase() + fc.note.slice(1) + '.' : 'Not looked for yet: Claude looks the first time you make a face-cam Short, or press Find.'));
    const row = el('div', 'fcrow');
    const act = async (body, msg) => { try { const j = await post('?facecam=1', Object.assign({ channel: c.name }, body)); fcMsg[c.name] = (j && j.note) || msg; delete fcDraft[c.name]; } catch (e) { fcMsg[c.name] = e.message; } await load(); };
    if (fcDraft[c.name]) {
      const sv = el('button', 'act', 'Save this box'); sv.onclick = () => act({ op: 'set', box: fcDraft[c.name] }, 'Saved: the next Shorts use this box.');
      const un = el('button', 'act', 'Undo'); un.onclick = () => { delete fcDraft[c.name]; delete fcMsg[c.name]; render(lastData); };
      row.append(sv, un);
    }
    const fd = el('button', 'act', fc.image ? 'Find again with Claude' : 'Find with Claude'); fd.title = 'Takes a picture of the newest recording and asks Claude where the face cam is (a fraction of a cent)';
    fd.onclick = () => act({ op: 'find' }, 'Asked.');
    row.append(fd);
    if (fc.box) { const no = el('button', 'act', 'No face cam'); no.title = 'Shorts of this streamer then use the middle of the picture'; no.onclick = () => act({ op: 'clear' }, 'Shorts now use the middle of the picture.'); row.append(no); }
    wrap.append(st, row);
    return wrap;
  }

  // One line for the whole recorder, in the header and on the status page.
  function overallStatus(data) {
    const st = data.status, age = data.last_cron_age;
    if (age != null && age > 180) return ['bad', 'Recorder Not Running', 'No cron run for ' + Math.round(age / 60) + ' min: check the cron job or start script'];
    if (!st || !st.now) return ['', 'Status Not Known Yet', 'The recorder notes the status every minute (needs home.php)'];
    const ids = Object.keys(st.parts).filter(id => st.now[id]);
    const bad = ids.filter(id => st.now[id][0] === 'bad'), warn = ids.filter(id => st.now[id][0] === 'warn');
    const names = l => l.map(id => st.parts[id]).join(', ');
    if (bad.length) return ['bad', bad.length === 1 ? titleCase(st.parts[bad[0]]) + ' Needs Attention' : bad.length + ' Systems Need Attention', names(bad) + (warn.length ? '; also ' + names(warn) : '')];
    if (warn.length) return ['warn', warn.length === 1 ? titleCase(st.parts[warn[0]]) + ' Degraded' : 'Partially Degraded Service', names(warn)];
    return ids.length ? ['ok', 'All Systems Operational', 'Everything works'] : ['', 'Collecting the First Minutes…', ''];
  }
  function titleCase(t) { return String(t).replace(/(^|[\s(])([a-z])/g, (m, a, b) => a + b.toUpperCase()); }

  function renderStatus(data) {
    const box = $('#statusPage'); box.replaceChildren();
    const st = data.status;
    box.append(el('h1', null, 'Status'));
    if (!st) { box.append(el('p', 'muted', 'Upload home.php (2.1) next to record.php: the recorder then keeps the status every minute.')); return; }
    const now = st.now || {}, ids = Object.keys(st.parts).filter(id => now[id]);
    const bad = ids.filter(id => now[id][0] === 'bad'), warn = ids.filter(id => now[id][0] === 'warn');
    const sum = el('div', 'sbanner-status ' + (bad.length ? 'bad' : warn.length ? 'warn' : 'ok'));
    sum.append(el('span', 'sdot'), el('b', null, bad.length ? (bad.length === 1 ? st.parts[bad[0]] + ' needs attention' : bad.length + ' parts need attention')
      : warn.length ? 'Mostly Working · ' + warn.map(id => st.parts[id]).join(', ') + ' had a hiccup' : ids.length ? 'All Systems Operational' : 'Collecting the First Minutes…'),
      el('span', 'muted small', st.at ? 'checked ' + ago(st.at, data.now) : ''));
    box.append(sum);
    const days = Object.keys(st.days || {}).sort();
    const list = el('div', 'panel statuslist');
    const N = 60, today = new Date();
    ids.forEach(id => {
      const row = el('div', 'srow2');
      const top = el('div', 'srowtop'); const nm = el('span'); nm.append(el('b', null, st.parts[id]), el('span', 'muted small', ' · ' + now[id][1]));
      top.append(nm, el('span', 'sstate ' + now[id][0], now[id][0] === 'ok' ? 'Working' : now[id][0] === 'warn' ? 'Hiccup' : 'Not working'));
      const bars = el('div', 'sbars'); let ok = 0, tot = 0;
      for (let i = N - 1; i >= 0; i--) {
        const d = new Date(today); d.setDate(d.getDate() - i);
        const key = d.getFullYear() + '-' + String(d.getMonth() + 1).padStart(2, '0') + '-' + String(d.getDate()).padStart(2, '0');
        const c = (st.days[key] || {})[id];
        const b = el('span', 'sbar');
        if (c) {
          const t = c[0] + c[1] + c[2]; ok += c[0]; tot += t;
          b.classList.add(c[2] > 5 ? 'bad' : c[1] + c[2] > 5 ? 'warn' : 'ok');
          b.title = key + ': ' + (t ? (100 * c[0] / t).toFixed(1) : '0') + '% working' + (c[2] ? ' · ' + c[2] + ' min not working' : '') + (c[1] ? ' · ' + c[1] + ' min hiccups' : '');
        } else b.title = key + ': no data';
        bars.append(b);
      }
      const foot = el('div', 'srowfoot muted small'); foot.append(el('span', null, N + ' days ago'), el('span', null, tot ? (100 * ok / tot).toFixed(2) + '% working' : ''), el('span', null, 'today'));
      row.append(top, bars, foot); list.append(row);
    });
    if (ids.length) box.append(list);
    box.append(el('h2', null, 'Recent incidents'));
    if (!st.incidents.length) box.append(el('p', 'muted', 'Nothing in the last 14 days.'));
    st.incidents.forEach(i => {
      const a = el('div', 'panel incident');
      const t = el('b', null, i.subject.replace(/^\[Recorder\]\s*/, ''));
      a.append(t, el('div', 'muted small', i.time.slice(0, 16) + ' · ' + (st.parts[i.part] || i.part) + (i.resolved ? ' · resolved' : ' · ongoing')));
      if (i.resolved) a.classList.add('resolved');
      box.append(a);
    });
    box.append(el('p', 'muted small', 'Made from what the recorder notes every minute, kept 60 days. Only you see this page.'));
  }

  // ---- questions over all recordings (Search page)
  let askUI = null, askErr = '';
  const askOpen = {};
  function buildAsk() {
    const card = el('div', 'panel askall');
    card.append(el('h2', null, 'Ask Claude about every stream'));
    const f = el('form', 'askform'); f.autocomplete = 'off';
    const q = el('input'); q.type = 'text'; q.maxLength = 500; q.placeholder = 'When did she first beat the last boss?'; q.setAttribute('aria-label', 'Your question');
    const wh = el('select'); wh.setAttribute('aria-label', 'Which streamer');
    const go = el('button', 'act primary', 'Ask'); go.type = 'submit';
    f.append(q, wh, go); card.append(f);
    const msg = el('div', 'del-err'), hint = el('p', 'muted small', 'Claude looks in the summaries, chat and spoken words of all your recordings. The answer comes within a minute or two.'), list = el('div', 'asklist');
    f.onsubmit = async e => { e.preventDefault(); askErr = ''; try { await post('?asks=1', { op: 'add', q: q.value, channel: wh.value }); q.value = ''; await load(true); } catch (x) { askErr = x.message; msg.textContent = askErr; } };
    card.append(msg, hint, list); $('#askBox').append(card);
    askUI = { card, q, wh, go, msg, list };
  }
  function renderAsk(data) {
    if (!data.asks) return;
    if (!askUI) buildAsk();
    const u = askUI, set = (data.ai_summary || {}).key || {};
    u.go.disabled = !set.set; u.msg.textContent = !set.set ? 'Needs a Claude API key: Settings > AI.' : askErr;
    if (document.activeElement !== u.wh && u.wh.options.length !== data.channels.length + 1) { const k = u.wh.value; u.wh.replaceChildren(option('', 'All streamers'), ...data.channels.map(c => option(c.name, shortName(c)))); u.wh.value = k; }
    const sig = JSON.stringify([data.asks.items, askOpen, data.channels.map(c => c.name)]);
    if (u.sig === sig) return; u.sig = sig;
    u.list.replaceChildren();
    const act = async body => { askErr = ''; try { await post('?asks=1', body); } catch (e) { askErr = e.message; } await load(true); u.msg.textContent = askErr; };
    const recInfo = k => { const [ch, folder] = k.split('/'), c = data.channels.find(x => x.name === ch), r = c && c.recordings.find(x => x.folder === folder); return { ch, folder, who: c ? shortName(c) : ch, day: folder.slice(0, 10), play: r ? r.playable : true }; };
    const momentLink = (k, t, text) => { const i = recInfo(k), a = el('a', 'ts', text || (i.who + ' ' + i.day + (t != null ? ' at ' + hms(t) : ''))); a.href = '?ch=' + encodeURIComponent(i.ch) + (i.play ? '&play=' : '&text=') + encodeURIComponent(i.folder) + (t != null ? (i.play ? '#t=' : '#tab=summary&t=') + Math.max(0, Math.floor(t) - 3) : ''); a.target = '_blank'; a.rel = 'noopener'; a.title = 'Open this moment'; return a; };
    const linkRefs = (node, refs) => {   // [#3 1:02:03] in the answer becomes a link to that stream at that time
      const w = document.createTreeWalker(node, NodeFilter.SHOW_TEXT), texts = []; while (w.nextNode()) texts.push(w.currentNode);
      texts.forEach(n => {
        const s = n.nodeValue, re = /\[#(\d+)(?:[ ,]+(\d{1,2}):(\d{2})(?::(\d{2}))?)?\]/g; let m, last = 0; const out = document.createDocumentFragment();
        while ((m = re.exec(s))) {
          if (!refs[m[1]]) continue;
          out.append(s.slice(last, m.index)); last = re.lastIndex;
          const t = m[2] == null ? null : m[4] != null ? +m[2] * 3600 + +m[3] * 60 + +m[4] : +m[2] * 60 + +m[3];
          out.append(momentLink(refs[m[1]], t));
        }
        if (last) { out.append(s.slice(last)); n.replaceWith(out); }
      });
    };
    data.asks.items.forEach(x => {
      const it = el('div', 'askitem'), sv = x.saved || {}, open = askOpen[x.id] != null ? askOpen[x.id] : (x === data.asks.items[0] || x.state === 'queued');
      const h = el('button', 'askq'); h.type = 'button'; h.setAttribute('aria-expanded', String(open)); h.append(el('b', null, x.q));
      const tag = x.state === 'queued' ? ['wait', 'Claude is looking…'] : x.state === 'failed' ? ['bad', 'No answer'] : sv.on ? ['watch', 'Watching new streams'] : (sv.hits || []).length ? ['ok', 'Answered by a new stream'] : x.found ? ['ok', 'Found'] : ['', 'Not found'];
      h.append(el('span', 'asktag ' + tag[0], tag[1])); h.onclick = () => { askOpen[x.id] = !open; render(lastData); };
      it.append(h);
      if (open) {
        const b = el('div', 'askbody');
        (sv.hits || []).forEach(k => { const d = el('div', 'askhit'); d.append(el('div', null, k.a), momentLink(k.rec, k.t)); b.append(d); });
        if (x.a) { const md = mdRender(x.a, null); linkRefs(md, x.refs || {}); b.append(md); }
        if (x.error) b.append(el('div', 'del-err', x.error));
        const row = el('div', 'cacts');
        if (x.state !== 'queued') {
          const sb = el('button', 'act' + (!x.found && !sv.on ? ' primary' : ''), sv.on ? 'Stop watching' : (sv.hits || []).length ? 'Keep looking' : 'Look in every new stream'); sb.type = 'button';
          sb.title = sv.on ? 'New streams are no longer checked for this question' : 'After each new stream Claude checks whether it answers this question, and an alert tells you';
          sb.onclick = () => act({ op: 'save', id: x.id, on: !sv.on });
          const del = el('button', 'act del', 'Delete'); del.type = 'button'; del.onclick = () => act({ op: 'delete', id: x.id });
          row.append(sb, del);
        }
        const c = x.channel ? data.channels.find(y => y.name === x.channel) : null;
        const n = (sv.seen || []).length;
        row.append(el('span', 'muted small', [x.channel ? 'only ' + (c ? shortName(c) : x.channel) : 'all streamers', x.streams ? x.streams + ' streams read' : null, x.cost ? 'about $' + x.cost.toFixed(4) : null, n ? n + ' new stream' + (n === 1 ? '' : 's') + ' checked' : null].filter(Boolean).join(' · ')));
        b.append(row); it.append(b);
      }
      u.list.append(it);
    });
  }

  // ---- Settings > Recording and Settings > Twitch clips
  const QUALITIES = [['max', 'Best, including 1440p and 4K'], ['best', 'Best that plays everywhere'], ['720', 'Up to 720p'], ['480', 'Up to 480p']];
  const QUALITY_NOTE = { max: 'Twitch streams in 1440p or 4K come in a newer format (HEVC). Not every browser and player can show that, and the files are larger.', best: 'On Twitch up to 1080p, in the format every browser and player knows.', '720': 'Smaller files, about 1.6 GB per hour.', '480': 'Small files, about 0.6 GB per hour.' };
  let paneMsg = '';
  async function paneSave(url, body) { paneMsg = ''; try { await post(url, body); } catch (e) { paneMsg = e.message; } await load(true); }
  const field = (label, node, note) => { const d = el('div', 'setfield'), l = el('label'); l.append(el('b', null, label), node); d.append(l); if (note) d.append(el('p', 'muted small', note)); return d; };
  function renderRecordingPane(data) {
    const box = $('#recPane'), s = data.recording; box.replaceChildren();
    if (!s) { box.append(el('div', 'panel', 'load.php is missing in the recorder folder: upload it next to record.php.')); return; }
    const p = el('div', 'panel'); p.append(el('h2', null, 'Recording'));
    const eff = s.quality || (s.config_quality === 'best' ? 'best' : '');
    const list = QUALITIES.slice(); if (!s.quality && s.config_quality !== 'best') list.unshift(['', s.config_quality + ' (from config.php)']);
    p.append(field('Quality for every streamer', pickList(list, eff, v => paneSave('?recsettings=1', { quality: v })), (QUALITY_NOTE[eff] || '') + ' A streamer can have its own on its Settings tab. Counts from the next stream on.'));
    const al = el('input'); al.type = 'checkbox'; al.checked = s.start_alert; al.onchange = () => paneSave('?recsettings=1', { start_alert: al.checked });
    p.append(field('Alert when a recording starts', al)); box.append(p);
    const q = el('div', 'panel'); q.append(el('h2', null, 'Disk budget'));
    q.append(el('p', 'muted', 'Shared hosts limit how much an account may read and write per second. With your host\u2019s limit filled in, conversions, clips, uploads and scans share ' + Math.round(s.share * 100) + '% of it, one at a time. Recordings and the website always go first.'));
    const li = el('input'); li.type = 'number'; li.min = 0; li.step = 0.1; li.value = s.io_limit != null ? s.io_limit : (s.limit || ''); li.placeholder = 'none'; li.onchange = () => paneSave('?recsettings=1', { io_limit: li.value === '' ? 0 : +li.value });
    q.append(field('Your host\u2019s limit, MB per second', li, 'cPanel shows it under Resource Usage as "I/O Usage". Empty or 0 = no limit.' + (s.io_limit == null && s.config_limit ? ' Now taken from IO_LIMIT_MB in the dashboard\u2019s config.php.' : '')));
    if (s.limit > 0) {
      const bu = el('input'); bu.type = 'checkbox'; bu.checked = s.budget; bu.onchange = () => paneSave('?recsettings=1', { budget: bu.checked });
      q.append(field('Keep everything together under it', bu));
      const l = s.load;
      if (s.budget && l && data.now - l.at < 90) {
        const tot = l.budget || 1, m = el('div', 'loadbar'); m.setAttribute('role', 'img'); m.setAttribute('aria-label', 'Disk use now: ' + mbs(l.others + l.jobs) + ' of ' + mbs(tot) + ' MB per second');
        const a = el('i', 'lo'), b = el('i', 'lj'); a.style.width = Math.min(100, 100 * l.others / tot) + '%'; b.style.width = Math.min(100 - Math.min(100, 100 * l.others / tot), 100 * l.jobs / tot) + '%'; m.append(a, b);
        q.append(m, el('p', 'muted small', 'Now: recordings and website ' + mbs(l.others) + ' MB/s' + (l.kinds.length ? ', ' + l.kinds.join(', ') + ' ' + mbs(l.jobs) + ' MB/s' : ', no heavy job') + ' of ' + mbs(tot) + ' MB/s.' + (l.held ? ' The job was held back for ' + l.held + ' s in the last minute.' : '')));
      }
    }
    if (paneMsg) q.append(el('div', 'del-err', paneMsg));
    box.append(q);
  }
  let twId = '';
  function renderTwitchPane(data) {
    const box = $('#twPane'), t = data.twitch_clips; box.replaceChildren();
    const p = el('div', 'panel'); p.append(el('h2', null, 'Twitch clips')); box.append(p);
    if (!t) { p.append(el('p', 'muted', 'clips.php is missing in the recorder folder: upload it next to record.php.')); return; }
    p.append(el('p', 'muted', 'With your Twitch account connected, the recorder can make clips on Twitch while a stream is live. You switch it on per streamer, on the streamer\u2019s Clips tab.'));
    if (t.connected && !t.code) {
      p.append(el('p', 'ok', 'Connected' + (t.login ? ' as ' + t.login : '') + '.'));
      const d = el('button', 'act del', 'Disconnect'); d.onclick = () => paneSave('?twitchclips=1', { op: 'disconnect' }); p.append(d);
      p.append(el('p', 'muted small', 'The approval only allows making clips. To withdraw it on Twitch too: Twitch > Settings > Connections.'));
    } else if (t.code) {
      p.append(el('p', null, 'Open the link, check that the code is the same, and approve it:'));
      const a = el('a', 'act primary', 'Approve on Twitch'); a.href = t.code.url; a.target = '_blank'; a.rel = 'noopener noreferrer';
      const row = el('div', 'cacts'); row.append(el('code', 'bigcode', t.code.user_code), a); p.append(row, el('p', 'muted small', 'This page notices it within a minute. The code works for ' + Math.max(1, Math.round((t.code.expires - data.now) / 60)) + ' more minutes.'));
      const c = el('button', 'act', 'Cancel'); c.onclick = () => paneSave('?twitchclips=1', { op: 'disconnect' }); p.append(c);
    } else {
      const ol = el('ol', 'steps');
      const l1 = el('li'); const a = el('a', null, 'dev.twitch.tv/console/apps/create'); a.href = 'https://dev.twitch.tv/console/apps/create'; a.target = '_blank'; a.rel = 'noopener noreferrer';
      l1.append('Make a free app at ', a, ' (Twitch asks for two-factor login first). Name: anything unique, such as "my recorder clips". OAuth Redirect URL: http://localhost. Category: Other. Client Type: Public.');
      ol.append(l1, el('li', null, 'Open the app with "Manage" and copy its Client ID here. No secret is needed.'), el('li', null, 'Press Connect and approve the code on Twitch.')); p.append(ol);
      const i = el('input'); i.type = 'text'; i.value = twId; i.placeholder = 'Client ID'; i.maxLength = 60; i.spellcheck = false; i.setAttribute('aria-label', 'Client ID'); i.oninput = () => { twId = i.value; };
      const b = el('button', 'act primary', 'Connect'); b.onclick = () => paneSave('?twitchclips=1', { op: 'connect', client_id: twId.trim() });
      const row = el('div', 'cacts'); row.append(i, b); p.append(row);
    }
    if (t.error && !t.code) p.append(el('div', 'del-err', t.error));
    if (paneMsg) p.append(el('div', 'del-err', paneMsg));
  }

  function renderSettings(data) {
    const nav = $('#setNav'); nav.replaceChildren(el('h1', null, 'Settings'));
    [['recording', 'Recording'], ['ai', 'AI (Claude)'], ['youtube', 'YouTube moments'], ['clips', 'Twitch clips'], ['setup', 'Setup check'], ['account', 'Account & login']].forEach(([k, t]) => {
      const a = el('a', route.pane === k ? 'on' : null, t); a.href = '#settings/' + k; nav.append(a);
    });
    document.querySelectorAll('.setpane > [data-pane]').forEach(p => { p.hidden = p.dataset.pane !== route.pane; });
    if (route.pane === 'setup') renderSetupPane(data); else platBox = null;
    if (route.pane === 'account') renderAccountPane(data);
    if (route.pane === 'recording') renderRecordingPane(data);
    if (route.pane === 'clips') renderTwitchPane(data);
    if (route.pane === 'youtube') {
      const y = $('#ytAccounts'); y.replaceChildren();
      const p = el('div', 'panel'); p.append(el('h2', null, 'YouTube accounts'));
      if (!data.youtube_accounts.length) p.append(el('p', 'muted', 'None set up. Export an account from the PC uploader into secret/ (Guides › YouTube upload).'));
      data.youtube_accounts.forEach(a => p.append(el('div', null, a.name + (a.error ? ' · ' + a.error : ' · works'))));
      p.append(el('p', 'muted small', 'Which streamer uploads where: on each streamer\'s Settings tab.'));
      y.append(p);
    }
  }
  // ---- phones: the floating bar hides while scrolling down and comes back when scrolling up (or at the end of the page)
  (() => {
    const bar = $('#pillNav'), sheet = $('#moreSheet'), more = $('#pillMore'); let last = 0, back = null;
    const near = () => innerHeight + scrollY > document.documentElement.scrollHeight - 60;
    addEventListener('scroll', () => { const y = Math.max(0, scrollY); if (Math.abs(y - last) < 8) return; bar.classList.toggle('away', y > last && y > 80 && !near()); last = y; }, { passive: true });
    bar.addEventListener('focusin', () => bar.classList.remove('away'));
    const open = on => { sheet.hidden = !on; more.setAttribute('aria-expanded', String(on)); if (on) { back = document.activeElement; sheet.querySelector('a').focus(); } else if (back && back.isConnected) { back.focus({ preventScroll: true }); back = null; } };
    more.onclick = () => open(sheet.hidden);
    sheet.onclick = e => { if (e.target === sheet || e.target.closest('a,button')) open(false); };
    addEventListener('keydown', e => { if (e.key === 'Escape' && !sheet.hidden) open(false); });
    addEventListener('hashchange', () => { bar.classList.remove('away'); if (!sheet.hidden) open(false); });
    $('#sheetGuides').onclick = e => { e.preventDefault(); openGuides(); };
    $('#sheetLogout').onclick = () => $('#logoutBtn').click();
    bar.querySelector('.psearch').addEventListener('click', () => setTimeout(() => { const q = $('#searchQ'); if (q && route.view === 'search') q.scrollIntoView({ block: 'center' }); }, 80));
  })();
  $('#footGuides').onclick = e => { e.preventDefault(); openGuides(); };

  // A refresh rebuilds parts of the page. It waits while a list is open, while someone types in a part that is rebuilt, and
  // while a button is being pressed: rebuilt halfway a click, a button would be gone before the click reached it.
  let pressing = false, renderDue = false;
  const typing = a => a && a.tagName === 'INPUT' && ['text', 'number'].includes(a.type) && a.closest('#streamerPage, .panes');
  function softRender() {
    const a = document.activeElement;
    if (pressing || fcBusy || (a && a.tagName === 'SELECT' && a.closest('main')) || typing(a)) { renderDue = true; return; }
    renderDue = false; render(lastData);
  }
  addEventListener('pointerdown', () => { pressing = true; }, true);
  ['pointerup', 'pointercancel'].forEach(t => addEventListener(t, () => setTimeout(() => { pressing = false; if (renderDue && lastData) softRender(); }, 60), true));
  async function load(now) {
    try {
      const r = await fetch('?api=1', { credentials: 'same-origin', cache: 'no-store' });
      if (r.status === 401) { location.reload(); return; } // logged out: show the login form
      if (!r.ok) throw new Error('HTTP ' + r.status);
      const d = await r.json();
      lastData = d;
      if (now === true && !typing(document.activeElement)) render(d); else softRender();   // true: after an action, show its result right away
      $('#err').style.display = 'none';
    } catch (e) {
      $('#err').textContent = 'Could not refresh (' + e.message + '). Retrying…';
      $('#err').style.display = 'block';
    }
  }
  document.addEventListener('focusout', e => { if ((e.target.tagName === 'SELECT' || typing(e.target)) && lastData && renderDue) setTimeout(softRender, 0); });
  load();
  setInterval(load, 10000);
  loadIo();
  setInterval(loadIo, 60000);
})();
</script>
</body>
</html>
