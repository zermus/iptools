<?php
/*
 * IPTOOLS :: traceroute
 * MIT License (c) 2024 Cody Gee — full text in LICENSE.txt
 */
require __DIR__ . '/iptools_common.php';

/**
 * Configuration
 */
$enableLogging       = true;  // Log queries to logs/traceroute.log
$allowPrivateTargets = false; // Set true to permit tracing to RFC1918/reserved addresses
$maxRequests         = 100;   // Rate limit: max requests ...
$timeFrame           = 3600;  // ... per this many seconds, per client IP
$maxHops             = 20;    // Cap hop count so runs can't hang the request
$commandTimeout      = 60;    // Kill the traceroute after this many seconds

$maxConcurrent = 8; // Probe slots shared by whois, nslookup, ping and traceroute
$maxPerClient  = 3; // Most of those slots one client may hold at once (0 = no cap)
$burstRequests = 5;
$burstWindow = 60;

[$nonce, $csrf] = iptools_boot();

$error  = null;
$output = null;
$target = null;
$probe  = null;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $csrfValid = iptools_csrf_ok();
    session_write_close();
    if (!$csrfValid) {
        $error = 'Invalid or expired form token. Please resubmit.';
    } elseif (iptools_rate_limited('traceroute-burst', $burstRequests, $burstWindow)) {
        $error = 'Rate limit exceeded. Please try again later.';
    } elseif (iptools_rate_limited('traceroute', $maxRequests, $timeFrame)) {
        $error = 'Rate limit exceeded. Please try again later.';
    } elseif (($slot = iptools_probe_acquire($maxConcurrent, $maxPerClient)) === false) {
        $error = 'The server is busy. Please try again in a minute.';
    } else {
        try {
            $target = iptools_validate_host(iptools_post_string('domain'));
            if ($target === false) {
                $error = 'Invalid domain or IP address. Please enter a valid input.';
            } elseif (($probe = iptools_resolve_target($target, $allowPrivateTargets)) === false) {
                $error = 'Target does not resolve, or resolves to a private/reserved address. Probe refused.';
            } else {
                $escapedTarget = escapeshellarg($probe);
                $hops          = (int)$maxHops;
                $isWindows     = strtoupper(substr(PHP_OS, 0, 3)) === 'WIN';

                if ($isWindows) {
                    $cmd = "tracert -h $hops -w 2000 $escapedTarget";
                } else {
                    $tool = 'traceroute';
                    $family = '';
                    if (strpos($probe, ':') !== false) {
                        if (trim((string)shell_exec('command -v traceroute6 2>/dev/null')) !== '') {
                            $tool = 'traceroute6';
                        } else {
                            $family = ' -6';
                        }
                    }
                    $cmd = iptools_timeout_prefix($commandTimeout) . $tool . $family
                         . " -m $hops -w 2 $escapedTarget";
                }

                $output = iptools_capture($cmd . ' 2>&1');
                if ($output) {
                    if ($enableLogging) {
                        iptools_log('traceroute', $target);
                    }
                } else {
                    $error = 'Traceroute command returned no output.';
                }
            }
        } finally {
            iptools_probe_release($slot);
        }
    }
}

iptools_page_open('traceroute', $nonce, 'traceroute.php');
?>
    <p class="tagline">hop-by-hop path discovery — max <?php echo (int)$maxHops; ?> hops</p>
    <form method="post" action="">
        <input type="hidden" name="csrf" value="<?php echo iptools_e($csrf); ?>">
        <label for="domain">target host / ip</label>
        <input type="text" id="domain" name="domain" required maxlength="253" placeholder="e.g., example.com or 8.8.8.8">
        <div class="submit-container">
            <input type="submit" value="trace">
        </div>
    </form>
<?php
if ($error !== null) {
    echo "<p class='error-message'>" . iptools_e($error) . "</p>";
} elseif ($output !== null) {
    echo "<div class='output-item'>";
    echo "<span class='out-label'>traceroute " . iptools_e($target)
       . ($probe !== $target ? ' (' . iptools_e($probe) . ')' : '') . "</span>";
    echo "<pre>" . iptools_highlight($output, 'traceroute') . "</pre>";
    echo "</div>";
}
iptools_page_close();
