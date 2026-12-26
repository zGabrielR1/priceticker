<?php

namespace App\Services;

use App\Services\Scrapers\HostResolver;
use App\Services\Scrapers\PublicUrlGuard;
use Illuminate\Filesystem\Filesystem;
use RuntimeException;
use Symfony\Component\Process\Exception\ProcessSignaledException;
use Symfony\Component\Process\Process;

/** A single-use Chromium profile keeps retailer sessions isolated. */
class BrowserPageRenderer
{
    public function __construct(protected string $binary = '/usr/bin/chromium') {}

    public function render(string $url, int $timeout = 30, int $wait = 2000): string
    {
        $profile = sys_get_temp_dir().'/priceticker-browser-'.bin2hex(random_bytes(12));
        if (! mkdir($profile, 0700)) {
            throw new RuntimeException('Could not create a browser session.');
        }

        try {
            $process = $this->process([
                $this->binary,
                '--headless', '--no-sandbox', '--disable-dev-shm-usage', '--disable-gpu',
                '--disable-background-networking', '--disable-extensions', '--no-first-run',
                '--no-default-browser-check', '--renderer-process-limit=1',
                '--js-flags=--max-old-space-size=96', '--window-size=1365,768',
                '--user-data-dir='.$profile,
                // Every connection is then a TCP connection in the network log.
                '--disable-quic',
                '--log-net-log='.$profile.'/net.json',
                '--virtual-time-budget='.max(0, min($wait, 5000)),
                '--dump-dom', $url,
            ]);
            // Supervisor runs this as www-data. Chromium's crash reporter must
            // not inherit root's unwritable home/config directories.
            $process->setEnv([
                'HOME' => $profile,
                'XDG_CONFIG_HOME' => $profile.'/config',
                'XDG_CACHE_HOME' => $profile.'/cache',
            ]);
            $process->setTimeout(max(1, min($timeout, 45)));
            try {
                $process->run();
            } catch (ProcessSignaledException $error) {
                error_log('Chromium signal '.$error->getSignal().': '.substr($process->getErrorOutput(), -3000));
                throw new RuntimeException('The browser process stopped unexpectedly.', previous: $error);
            }

            if (! $process->isSuccessful() || trim($process->getOutput()) === '') {
                throw new RuntimeException('The browser could not load the product page.');
            }

            $this->assertOnlyPublicConnections($profile.'/net.json');

            return $process->getOutput();
        } finally {
            (new Filesystem)->deleteDirectory($profile);
        }
    }

    /**
     * Chromium follows redirects and does its own DNS lookups, so a public URL can
     * end on an internal page. --dump-dom does not report the final URL. The network
     * log does list every address the browser opened, so check those instead, and
     * refuse the page when one is internal or when the log is missing.
     */
    protected function assertOnlyPublicConnections(string $log): void
    {
        $handle = is_file($log) ? fopen($log, 'r') : false;
        if ($handle === false) {
            throw new RuntimeException('The browser did not report its connections.');
        }

        $guard = new PublicUrlGuard(new HostResolver);
        $event = null;
        $connections = 0;

        try {
            // One event per line; the first line holds the event type numbers.
            while (($line = fgets($handle)) !== false) {
                if ($event === null) {
                    $event = preg_match('/"TCP_CONNECT_ATTEMPT":(\d+)/', $line, $match) ? $match[1] : null;

                    continue;
                }
                if (! preg_match('/"type":'.$event.'\b/', $line) || ! preg_match('/"address":"([^"]+):\d+"/', $line, $match)) {
                    continue;
                }
                $connections++;
                if (! $guard->isPublicIp(trim($match[1], '[]'))) {
                    throw new RuntimeException('The browser opened an internal address.');
                }
            }
        } finally {
            fclose($handle);
        }

        if ($connections === 0) {
            throw new RuntimeException('The browser did not report its connections.');
        }
    }

    /** @param array<int, string> $command */
    protected function process(array $command): Process
    {
        return new Process($command);
    }
}
