<?php

namespace Tests\Unit\Services;

use App\Services\BrowserPageRenderer;
use Mockery;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use RuntimeException;
use Symfony\Component\Process\Process;

class BrowserPageRendererTest extends TestCase
{
    protected function tearDown(): void
    {
        Mockery::close();
        parent::tearDown();
    }

    public function test_rendering_bounds_runtime_and_cleans_session_directory(): void
    {
        $process = Mockery::mock(Process::class);
        $process->shouldReceive('setEnv')->once()->with(Mockery::on(fn (array $env): bool => is_dir($env['HOME']) && str_starts_with($env['XDG_CONFIG_HOME'], $env['HOME'])));
        $process->shouldReceive('setTimeout')->once()->with(45);
        $process->shouldReceive('run')->once()->andReturnUsing(function () use (&$renderer): int {
            $renderer->writeNetworkLog(['93.184.216.34:443', '[2606:2800:220:1:248:1893:25c8:1946]:443']);

            return 0;
        });
        $process->shouldReceive('isSuccessful')->andReturn(true);
        $process->shouldReceive('getOutput')->andReturn('<html>Rendered product</html>');
        $renderer = new TestBrowserRenderer($process);

        $this->assertSame('<html>Rendered product</html>', $renderer->render('https://example.com/product', 600, 10000));
        $this->assertContains('--virtual-time-budget=5000', $renderer->command);
        $this->assertSame('https://example.com/product', end($renderer->command));
        $this->assertDirectoryDoesNotExist($renderer->profile());
    }

    public function test_failed_browser_process_does_not_leave_a_session(): void
    {
        $process = Mockery::mock(Process::class);
        $process->shouldReceive('setEnv')->once()->with(Mockery::on(fn (array $env): bool => is_dir($env['HOME']) && str_starts_with($env['XDG_CONFIG_HOME'], $env['HOME'])));
        $process->shouldReceive('setTimeout')->once()->with(30);
        $process->shouldReceive('run')->once();
        $process->shouldReceive('isSuccessful')->andReturn(false);
        $renderer = new TestBrowserRenderer($process);

        try {
            $renderer->render('https://example.com/product');
            $this->fail('Expected a browser error.');
        } catch (RuntimeException $error) {
            $this->assertSame('The browser could not load the product page.', $error->getMessage());
            $this->assertDirectoryDoesNotExist($renderer->profile());
        }
    }

    #[DataProvider('refusedConnections')]
    public function test_page_is_refused_unless_every_connection_was_public(?array $addresses): void
    {
        $process = Mockery::mock(Process::class);
        $process->shouldReceive('setEnv', 'setTimeout');
        $process->shouldReceive('run')->once()->andReturnUsing(function () use (&$renderer, $addresses): int {
            if ($addresses !== null) {
                $renderer->writeNetworkLog($addresses);
            }

            return 0;
        });
        $process->shouldReceive('isSuccessful')->andReturn(true);
        $process->shouldReceive('getOutput')->andReturn('<html>internal secret</html>');
        $renderer = new TestBrowserRenderer($process);

        $this->expectException(RuntimeException::class);
        $renderer->render('https://example.com/product');
    }

    public static function refusedConnections(): array
    {
        return [
            'redirect to cloud metadata' => [['93.184.216.34:443', '169.254.169.254:80']],
            'loopback' => [['127.0.0.1:3000']],
            'IPv6 loopback' => [['[::1]:80']],
            'no connections reported' => [[]],
            'no log' => [null],
        ];
    }
}

class TestBrowserRenderer extends BrowserPageRenderer
{
    public array $command = [];

    public function __construct(private Process $fake)
    {
        parent::__construct('/usr/bin/chromium');
    }

    protected function process(array $command): Process
    {
        $this->command = $command;

        return $this->fake;
    }

    /** @param array<int, string> $addresses */
    public function writeNetworkLog(array $addresses): void
    {
        $lines = ['{"constants":{"logEventTypes":{"TCP_CONNECT_ATTEMPT":41,"UDP_CONNECT":80}},'];
        $lines[] = '"events": [';
        // A DNS lookup through a private resolver is not a page connection.
        $lines[] = '{"params":{"address":"10.0.0.2:53"},"phase":1,"time":"1","type":80},';
        foreach ($addresses as $address) {
            $lines[] = '{"params":{"address":"'.$address.'"},"phase":1,"time":"1","type":41},';
        }
        file_put_contents($this->profile().'/net.json', implode("\n", $lines));
    }

    public function profile(): string
    {
        foreach ($this->command as $argument) {
            if (str_starts_with($argument, '--user-data-dir=')) {
                return substr($argument, strlen('--user-data-dir='));
            }
        }

        throw new RuntimeException('No profile directory supplied.');
    }
}
