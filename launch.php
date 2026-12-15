<?php
declare(strict_types=1);

// Starts only this demo's two loopback servers; Enter or Ctrl+C stops them.
if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}
$children = [];
register_shutdown_function(function () use (&$children): void {
    foreach ($children as $child) {
        if (!is_resource($child)) continue;
        if (proc_get_status($child)['running']) {
            proc_terminate($child);
            $deadline = microtime(true) + 1;
            while (proc_get_status($child)['running'] && microtime(true) < $deadline) usleep(50000);
            if (proc_get_status($child)['running']) proc_terminate($child, 9);
        }
        proc_close($child);
    }
});
if (function_exists('pcntl_async_signals')) {
    pcntl_async_signals(true);
    pcntl_signal(SIGINT, fn() => exit(130));
    pcntl_signal(SIGTERM, fn() => exit(143));
} elseif (function_exists('sapi_windows_set_ctrl_handler')) {
    sapi_windows_set_ctrl_handler(fn() => exit(130));
}

try {
    if (PHP_VERSION_ID < 80100 || !extension_loaded('pdo_sqlite')) {
        throw new RuntimeException('Use PHP 8.1 or later with PDO SQLite enabled.');
    }
    if (!function_exists('proc_open')) throw new RuntimeException('PHP must allow proc_open to start the websites.');
    $mode = $argv[1] ?? '';
    if ($mode === '') {
        echo "COMM047 CSRF demonstration\nChoose Website A's security mode:\n1. Vulnerable\n2. Protected\nChoose 1 or 2: ";
        $mode = trim(fgets(STDIN) ?: '');
    }
    $mode = match (strtolower($mode)) {
        '1', 'vulnerable' => 'vulnerable',
        '2', 'protected' => 'protected',
        default => throw new RuntimeException('Choose 1 (vulnerable) or 2 (protected).'),
    };
    echo "\nWebsite A mode: " . ucfirst($mode) . ". Website B stays unchanged.\n";
    echo "Both local servers always start. The next choice selects which pages open in your default browser.\n";
    $pages = $argv[2] ?? '';
    if ($pages === '') {
        echo "1. Website A - sign-in/settings (start here)\n2. Website B - revision-notes lure\n3. Both websites (recommended)\nChoose 1, 2 or 3: ";
        $pages = trim(fgets(STDIN) ?: '');
    }
    $pages = match (strtolower($pages)) {
        '1', 'a' => 'a',
        '2', 'b' => 'b',
        '3', 'both' => 'both',
        default => throw new RuntimeException('Choose 1 (Website A), 2 (Website B) or 3 (both websites).'),
    };
    foreach ([8000, 8001] as $port) {
        $probe = @stream_socket_server("tcp://127.0.0.1:$port", $number, $message);
        if ($probe === false) {
            throw new RuntimeException("Port $port is unavailable. Stop its existing server before relaunching. No existing server was stopped.");
        }
        fclose($probe);
    }

    $sessions = __DIR__ . '/data/sessions';
    if (!is_dir($sessions) && !mkdir($sessions, 0700, true)) {
        throw new RuntimeException('Could not create data/sessions. Check folder permissions.');
    }
    require __DIR__ . '/init.php'; // Existing accounts and saved values are preserved.
    unset($db, $seed);
    $php = [PHP_BINARY];
    if ($ini = php_ini_loaded_file()) array_push($php, '-c', $ini);
    $environment = array_merge(getenv(), ['DEMO_MODE' => $mode]);
    unset($environment['PHP_CLI_SERVER_WORKERS']); // Keep exactly one child per site.
    foreach ([8000 => 'site-a', 8001 => 'site-b'] as $port => $site) {
        echo $site === 'site-a'
            ? "Starting Website A - sign-in/settings (" . ucfirst($mode) . ") on http://127.0.0.1:$port/account/ ...\n"
            : "Starting Website B - revision-notes lure (unchanged) on http://127.0.0.1:$port/ ...\n";
        $log = __DIR__ . "/data/$site.log";
        if (file_put_contents($log, '') === false) throw new RuntimeException("Cannot write $log");
        $command = array_merge($php, ['-S', "127.0.0.1:$port", '-t', __DIR__ . "/$site"]);
        $child = proc_open($command, [0 => ['pipe', 'r'], 1 => ['file', $log, 'a'],
            2 => ['file', $log, 'a']], $pipes, __DIR__, $environment, ['bypass_shell' => true]);
        if (!is_resource($child)) throw new RuntimeException("Could not start $site. See $log");
        $children[] = $child;
        fclose($pipes[0]);
        $deadline = microtime(true) + 5;
        do {
            $output = file_get_contents($log);
            if (!proc_get_status($child)['running']) throw new RuntimeException("$site exited. See $log\n$output");
            if (preg_match('/Development Server .* started/', $output)) break;
            if (microtime(true) > $deadline) throw new RuntimeException("$site did not start. See $log");
            usleep(50000);
        } while (true);
    }

    $urls = ['http://127.0.0.1:8000/account/', 'http://127.0.0.1:8001/'];
    $selectedUrls = match ($pages) { 'a' => [$urls[0]], 'b' => [$urls[1]], 'both' => $urls };
    $pageLabel = match ($pages) { 'a' => 'Website A - sign-in/settings', 'b' => 'Website B - revision-notes lure', 'both' => 'Both websites' };
    echo "\nBoth websites are running. Website A mode: " . ucfirst($mode) . ".\n";
    echo "Website A: {$urls[0]}\nWebsite B: {$urls[1]}\nSelected pages: $pageLabel\n";
    echo "Username: alice\nPassword: LabOnly-47!\nUse both pages in the same browser profile.\n";
    echo "Logs: data/site-a.log and data/site-b.log\n";
    if (getenv('COMM047_NO_BROWSER') !== '1') {
        echo "Requesting the selected pages in your default browser.\n";
        foreach ($selectedUrls as $url) {
            echo "Opening: $url\n";
            // URLs are fixed constants; Windows start needs an empty window title.
            $open = match (PHP_OS_FAMILY) {
                'Windows' => 'start "" "' . $url . '"',
                'Darwin' => ['open', $url],
                default => ['xdg-open', $url],
            };
            $null = PHP_OS_FAMILY === 'Windows' ? 'NUL' : '/dev/null';
            $opener = @proc_open($open, [0 => ['pipe', 'r'], 1 => ['file', $null, 'a'],
                2 => ['file', $null, 'a']], $openPipes);
            if (is_resource($opener)) {
                fclose($openPipes[0]);
                $deadline = microtime(true) + 1;
                do {
                    $status = proc_get_status($opener);
                    if (!$status['running']) break;
                    usleep(50000);
                } while (microtime(true) < $deadline);
                // Some desktop openers remain attached to the browser: do not wait for it.
                if (!$status['running']) proc_close($opener);
                unset($opener);
            } else echo "Open this link in your browser: $url\n";
        }
        echo "If a tab did not open, use the links above.\n";
    } else echo "Automatic browser opening is disabled for this launch. Open the selected pages manually using the links above.\n";
    echo "\nKeep this window open. Press Enter to stop both websites.\n";
    echo "To change mode, stop and launch again.\n";
    if (PHP_OS_FAMILY === 'Windows') {
        fgets(STDIN);
    } else {
        // A bounded wait lets Unix signal callbacks run while awaiting Enter.
        do {
            $read = [STDIN]; $write = $except = null;
            $ready = @stream_select($read, $write, $except, 1);
        } while ($ready !== 1);
        fgets(STDIN);
    }
    echo "Stopping websites.\n";
} catch (Throwable $error) {
    fwrite(STDERR, "\nCannot launch: {$error->getMessage()}\n");
    exit(1);
}
