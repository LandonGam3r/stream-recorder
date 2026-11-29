<?php
// Shared by tests/http_test.php and tests/upgrade_test.php: start the dashboard with PHP's own web server, send requests.

function serve(string $recDir, string $docroot, int &$port)
{
    for ($i = 0; $i < 20; $i++) {
        $port = random_int(20000, 40000);
        $env = array_merge(getenv(), ['RECORDER_DIR' => $recDir]);
        $p = proc_open([PHP_BINARY, '-S', "127.0.0.1:$port", '-t', $docroot], [0 => ['pipe', 'r'], 1 => ['file', '/dev/null', 'w'], 2 => ['file', '/dev/null', 'w']], $pipes, null, $env);
        for ($t = 0; $t < 30; $t++) { usleep(100000); if (@fsockopen('127.0.0.1', $port)) return $p; }
        proc_terminate($p);
    }
    fwrite(STDERR, "could not start the test web server\n");
    exit(1);
}

/** [status, headers (lower-case name => [values]), body] */
function req(int $port, string $method, string $path, array $headers = [], ?string $body = null, string $cookie = ''): array
{
    $ch = curl_init("http://127.0.0.1:$port$path");
    $h = [];
    curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_CUSTOMREQUEST => $method, CURLOPT_TIMEOUT => 20,
        CURLOPT_HTTPHEADER => $headers, CURLOPT_COOKIE => $cookie,
        CURLOPT_HEADERFUNCTION => function ($ch, $line) use (&$h) {
            if (strpos($line, ':') !== false) { [$n, $v] = explode(':', $line, 2); $h[strtolower(trim($n))][] = trim($v); }
            return strlen($line);
        }]);
    if ($body !== null) curl_setopt($ch, CURLOPT_POSTFIELDS, $body);
    $out = (string)curl_exec($ch);
    $code = (int)curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
    curl_close($ch);
    return [$code, $h, $out];
}

function copy_tree(string $src, string $dst): void
{
    @mkdir($dst, 0755, true);
    foreach (scandir($src) ?: [] as $e) {
        if ($e === '.' || $e === '..') continue;
        is_dir("$src/$e") ? copy_tree("$src/$e", "$dst/$e") : copy("$src/$e", "$dst/$e");
    }
}

function rm_tree(string $d): void
{
    exec('rm -rf ' . escapeshellarg($d));
}
