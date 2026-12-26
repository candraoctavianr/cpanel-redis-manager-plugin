<?php

/** One private Redis for the cPanel account this page belongs to. Everything here runs as that user. */
class RedisService
{
    private const SETTINGS = '/etc/redis-manager-plugin.conf';
    public const MEMORY = [32, 64, 128, 256, 512, 1024, 2048];

    private object $cpanel;
    private string $dir;
    private string $conf;
    private string $pid;
    private string $socket;
    private string $lock;
    /** @var array{max_memory: int, default_memory: int, databases: int} */
    private array $server;

    public function __construct(object $cpanel, string $home)
    {
        if ($home === '' || !is_dir($home)) throw new RuntimeException('The home folder of this account was not found.');
        $this->cpanel = $cpanel;
        $this->dir = $home . '/.cpanel/redis';
        if (!is_dir($this->dir) && is_file($home . '/redis/redis.conf')) @rename($home . '/redis', $this->dir);
        $this->conf = $this->dir . '/redis.conf';
        $this->pid = $this->dir . '/redis.pid';
        $this->socket = $this->dir . '/redis.sock';
        $this->lock = $this->dir . '/redis.lock';
        $ini = @parse_ini_file(self::SETTINGS) ?: [];
        $max = max(32, (int)($ini['max_memory'] ?? 512));
        $this->server = ['max_memory' => $max, 'default_memory' => min($max, max(32, (int)($ini['default_memory'] ?? 128))), 'databases' => max(1, (int)($ini['databases'] ?? 16))];
        // Version 1 left the password readable for others on the server.
        if (is_file($this->conf) && fileperms($this->conf) & 0077) @chmod($this->conf, 0600);
        if (is_dir($this->dir) && fileperms($this->dir) & 0077) @chmod($this->dir, 0700);
    }

    /** Where redis-server is, or null when the server has none. */
    public static function binary(): ?string
    {
        $places = ['/usr/bin/redis-server', '/usr/local/bin/redis-server', '/usr/bin/valkey-server', '/usr/local/bin/valkey-server', ...(glob('/opt/cpanel/ea-redis*/root/usr/bin/redis-server') ?: [])];
        foreach ($places as $p) if (is_executable($p)) return $p;
        return null;
    }

    /** @return array<string, mixed> */
    public function status(): array
    {
        $c = $this->settings();
        $running = $this->runningPid() !== null;
        $info = $running ? $this->info($c) : [];
        return [
            'installed' => self::binary() !== null,
            'created' => $c !== [],
            'running' => $running,
            'access' => $c === [] || $this->usesSocket($c) ? 'socket' : 'port',
            'socket' => $c['unixsocket'] ?? $this->socket,
            'port' => (int)($c['port'] ?? 0),
            'password' => $c['requirepass'] ?? '',
            'memory' => $this->megabytes($c['maxmemory'] ?? '') ?: $this->server['default_memory'],
            'max_memory' => $this->server['max_memory'],
            'databases' => (int)($c['databases'] ?? $this->server['databases']),
            'policy' => $c['maxmemory-policy'] ?? '',
            'used' => $info['used_memory_human'] ?? null,
            'keys' => $info === [] ? null : $this->countKeys($info),
            'version' => $info['redis_version'] ?? null,
        ];
    }

    public function start(): void
    {
        $bin = self::binary() ?? throw new RuntimeException('Redis is not installed on this server. Ask your hosting provider.');
        if (!is_file($this->conf)) $this->writeNew('socket', $this->server['default_memory']);
        if ($this->runningPid() === null) {
            if (is_file($this->pid)) @unlink($this->pid);
            exec($this->command($bin) . ' 2>&1', $out, $code);
            for ($i = 0; $i < 50 && !$this->answers(); $i++) usleep(100_000);
            if (!$this->answers()) throw new RuntimeException('Redis did not start. ' . trim(implode(' ', array_slice($out, -2))) . ' The log is in .cpanel/redis/redis.log.');
        }
        $this->keepRunning($bin);
    }

    public function stop(): void
    {
        $this->forgetCron();
        $pid = $this->runningPid();
        if ($pid === null) return;
        posix_kill($pid, SIGTERM);
        for ($i = 0; $i < 80 && $this->runningPid() !== null; $i++) usleep(100_000);
        if ($this->runningPid() !== null) throw new RuntimeException('Redis is still shutting down. Look again in a moment.');
        @unlink($this->pid);
    }

    /** Changes how apps connect and how much memory Redis may use. The data in the cache is lost, as with any restart. */
    public function change(string $access, int $memory): void
    {
        if (!in_array($access, ['socket', 'port'], true)) throw new RuntimeException('Choose a socket or a port.');
        if (!in_array($memory, self::MEMORY, true) || $memory > $this->server['max_memory']) throw new RuntimeException('Choose one of the memory sizes.');
        $was = $this->runningPid() !== null;
        $c = $this->settings();
        if ($was) $this->stop();
        if ($c === []) $this->writeNew($access, $memory);
        else {
            $set = ['maxmemory' => $memory . 'mb'];
            $socket = $this->usesSocket($c);
            if ($access === 'socket' && !$socket) $set += ['port' => '0', 'unixsocket' => $this->socket, 'unixsocketperm' => '700'];
            if ($access === 'port' && $socket) $set += ['port' => (string)$this->freePort(), 'bind' => '127.0.0.1', 'unixsocket' => null, 'unixsocketperm' => null, 'requirepass' => $c['requirepass'] ?? bin2hex(random_bytes(24))];
            $this->writeChanges($set);
        }
        if ($was) $this->start();
    }

    public function flush(): void
    {
        if ($this->ask($this->settings(), ['FLUSHALL']) !== 'OK') throw new RuntimeException('Redis did not empty the cache.');
    }

    private function usesSocket(array $c): bool
    {
        return isset($c['unixsocket']) && ($c['port'] ?? '6379') === '0';
    }

    /** @return array<string, string> */
    private function settings(): array
    {
        $out = [];
        foreach (@file($this->conf, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) ?: [] as $line) {
            if (preg_match('/^\s*([a-z][a-z-]*)\s+(.*?)\s*$/i', $line, $m)) $out[strtolower($m[1])] = trim($m[2], '"');
        }
        return $out;
    }

    private function writeNew(string $access, int $memory): void
    {
        if (!is_dir($this->dir) && !mkdir($this->dir, 0700, true)) throw new RuntimeException('The folder .cpanel/redis could not be made. Is the disk quota full?');
        $lines = [
            '# Made by Redis Manager. Your own changes stay.',
            ...($access === 'socket'
                ? ['port 0', "unixsocket {$this->socket}", 'unixsocketperm 700']
                : ['bind 127.0.0.1', 'port ' . $this->freePort(), 'requirepass ' . bin2hex(random_bytes(24))]),
            'protected-mode yes',
            'timeout 0',
            'tcp-keepalive 300',
            "dir {$this->dir}",
            "pidfile {$this->pid}",
            "logfile {$this->dir}/redis.log",
            'loglevel warning',
            "databases {$this->server['databases']}",
            "maxmemory {$memory}mb",
            'maxmemory-policy allkeys-lfu',
            '# A cache: nothing is written to disk.',
            'save ""',
            'appendonly no',
        ];
        $this->write(implode("\n", $lines) . "\n");
    }

    /** @param array<string, string|null> $set null takes a setting out */
    private function writeChanges(array $set): void
    {
        $text = (string)file_get_contents($this->conf);
        foreach ($set as $name => $value) {
            $text = preg_replace('/^[ \t]*' . preg_quote($name, '/') . '[ \t].*\R?/mi', '', $text);
            if ($value !== null) $text = rtrim($text, "\n") . "\n$name $value\n";
        }
        $this->write($text);
    }

    private function write(string $text): void
    {
        $old = umask(0077);
        $ok = file_put_contents($this->conf . '.new', $text) === strlen($text) && rename($this->conf . '.new', $this->conf);
        umask($old);
        if (!$ok) throw new RuntimeException('The settings could not be saved. Is the disk quota full?');
    }

    private function freePort(): int
    {
        $s = @stream_socket_server('tcp://127.0.0.1:0') ?: throw new RuntimeException('No free port was found.');
        $port = (int)substr(strrchr(stream_socket_get_name($s, false), ':'), 1);
        fclose($s);
        return $port;
    }

    /** The lock stays with Redis while it runs, so the cron job never starts a second one on the same socket. */
    private function command(string $bin): string
    {
        return '/usr/bin/flock -n ' . escapeshellarg($this->lock) . ' ' . escapeshellarg($bin) . ' ' . escapeshellarg($this->conf) . ' --daemonize yes';
    }

    private function runningPid(): ?int
    {
        $pid = (int)trim((string)@file_get_contents($this->pid));
        if ($pid < 2 || !is_dir("/proc/$pid")) return null;
        // The number may belong to another program by now.
        return @fileowner("/proc/$pid") === posix_geteuid() && preg_match('/redis|valkey/', (string)@file_get_contents("/proc/$pid/comm")) ? $pid : null;
    }

    private function answers(): bool
    {
        return $this->ask($this->settings(), ['PING']) === 'PONG';
    }

    /** @return array<string, string> */
    private function info(array $c): array
    {
        $out = [];
        foreach (explode("\n", (string)$this->ask($c, ['INFO'])) as $line) {
            if (str_contains($line, ':')) { [$k, $v] = explode(':', trim($line), 2); $out[$k] = $v; }
        }
        return $out;
    }

    private function countKeys(array $info): int
    {
        $n = 0;
        foreach ($info as $k => $v) if (preg_match('/^db\d+$/', $k) && preg_match('/keys=(\d+)/', $v, $m)) $n += (int)$m[1];
        return $n;
    }

    /** One command in the Redis protocol, so no extra PHP module is needed. */
    private function ask(array $c, array $command): ?string
    {
        if ($c === []) return null;
        $s = @stream_socket_client($this->usesSocket($c) ? 'unix://' . $c['unixsocket'] : 'tcp://127.0.0.1:' . (int)($c['port'] ?? 0), $no, $err, 1);
        if (!$s) return null;
        stream_set_timeout($s, 3);
        $say = function (array $parts) use ($s): ?string {
            fwrite($s, '*' . count($parts) . "\r\n" . implode('', array_map(fn($p) => '$' . strlen($p) . "\r\n$p\r\n", $parts)));
            $line = fgets($s);
            if ($line === false || $line[0] === '-') return null;
            if ($line[0] !== '$') return trim(substr($line, 1));
            return (string)stream_get_contents($s, max(0, (int)substr($line, 1)));
        };
        if (!empty($c['requirepass'])) $say(['AUTH', $c['requirepass']]);
        $answer = $say($command);
        fclose($s);
        return $answer;
    }

    private function megabytes(string $v): int
    {
        if (!preg_match('/^(\d+)\s*(k|m|g)?b?$/i', $v, $m)) return 0;
        return (int)round((int)$m[1] * ['' => 1 / 1048576, 'k' => 1 / 1024, 'm' => 1, 'g' => 1024][strtolower($m[2] ?? '')]);
    }

    /** @return array<string, string> cron lines of this plugin, by the key cPanel gives them */
    private function cronLines(): array
    {
        $out = [];
        foreach ($this->cpanel->api2('Cron', 'fetchcron')['cpanelresult']['data'] ?? [] as $line) {
            if (str_contains($line['command'] ?? '', '/.cpanel/redis/redis.lock')) $out[(string)$line['linekey']] = $line['command'];
        }
        return $out;
    }

    /** Starts Redis again within a minute after a crash or a reboot. */
    private function keepRunning(string $bin): void
    {
        $want = $this->command($bin) . ' >/dev/null 2>&1';
        $have = $this->cronLines();
        if (count($have) === 1 && reset($have) === $want) return;
        $this->forgetCron();
        $this->cpanel->api2('Cron', 'add_line', ['command' => $want, 'minute' => '*', 'hour' => '*', 'day' => '*', 'month' => '*', 'weekday' => '*']);
    }

    private function forgetCron(): void
    {
        foreach (array_keys($this->cronLines()) as $key) $this->cpanel->api2('Cron', 'remove_line', ['linekey' => $key]);
    }
}
