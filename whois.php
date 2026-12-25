<?php
/*
 * IPTOOLS :: whois
 * MIT License (c) 2024 Cody Gee — full text in LICENSE.txt
 */
require __DIR__ . '/iptools_common.php';

/**
 * Configuration
 */
$enableLogging = true; // Log queries to logs/whois.log
$maxRequests   = 100;  // Rate limit: max requests ...
$timeFrame     = 3600; // ... per this many seconds, per client IP
$commandTimeout = 30;  // Kill the whois lookup after this many seconds

$maxConcurrent = 8; // Probe slots shared by whois, nslookup, ping and traceroute
$maxPerClient  = 3; // Most of those slots one client may hold at once (0 = no cap)
$burstRequests = 5;
$burstWindow = 60;

[$nonce, $csrf] = iptools_boot();

$error  = null;
$output = null;
$target = null;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $csrfValid = iptools_csrf_ok();
    session_write_close();
    if (!$csrfValid) {
        $error = 'Invalid or expired form token. Please resubmit.';
    } elseif (iptools_rate_limited('whois-burst', $burstRequests, $burstWindow)) {
        $error = 'Rate limit exceeded. Please try again later.';
    } elseif (iptools_rate_limited('whois', $maxRequests, $timeFrame)) {
        $error = 'Rate limit exceeded. Please try again later.';
    } elseif (($slot = iptools_probe_acquire($maxConcurrent, $maxPerClient)) === false) {
        $error = 'The server is busy. Please try again in a minute.';
    } else {
        try {
            $target = iptools_validate_host(iptools_post_string('domain'));
            if ($target === false) {
                $error = 'Invalid domain name or IP address. Please enter a valid input.';
            } else {
                $escapedTarget = escapeshellarg($target);
                $output = iptools_capture(iptools_timeout_prefix($commandTimeout) . "whois $escapedTarget 2>&1");

                if ($output) {
                    if ($enableLogging) {
                        iptools_log('whois', $target);
                    }
                } else {
                    $error = 'No WHOIS information found for ' . $target . '.';
                }
            }
        } finally {
            iptools_probe_release($slot);
        }
    }
}

iptools_page_open('whois', $nonce, 'whois.php');
?>
    <p class="tagline">registry recon — domains and IP allocations</p>
    <form method="post" action="">
        <input type="hidden" name="csrf" value="<?php echo iptools_e($csrf); ?>">
        <label for="domain">domain / ip address</label>
        <input type="text" name="domain" id="domain" required maxlength="253" placeholder="e.g., example.com or 8.8.8.8">
        <div class="submit-container">
            <input type="submit" value="lookup">
        </div>
    </form>
<?php
if ($error !== null) {
    echo "<p class='error-message'>" . iptools_e($error) . "</p>";
} elseif ($output !== null) {
    echo "<div class='output-item'>";
    echo "<span class='out-label'>whois " . iptools_e($target) . "</span>";
    echo "<pre>" . iptools_highlight($output, 'whois') . "</pre>";
    echo "</div>";
}
iptools_page_close();
