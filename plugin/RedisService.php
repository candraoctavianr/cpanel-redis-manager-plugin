<?php

class RedisService
{
    private $cpanel;
    private $configDir;
    private $configFile;
    private $logDir;
    private $logFile;
    private $redisServer;
    private $userRedisDir;
    private $pidFile;
    public $homeDir;
    public $username;
    public $userdetails;

    public function __construct($cpanel)
    {
        $this->cpanel = $cpanel;
        $userData = $this->getAllUserData($cpanel);
        $this->userdetails = $userData;
        $this->username = $userData['main_domain']['user'];
        $this->homeDir = $userData['main_domain']['homedir'];
        $this->configDir = $this->homeDir . '/.cpanel/redis';
        $legacyDir = $this->homeDir . '/redis';

        if (!is_dir($this->configDir) && is_dir($legacyDir)) {
            $this->migrateLegacyDirectory($legacyDir, $this->configDir);
        }

        $this->configFile = $this->configDir . '/redis.conf';
        $this->logDir = $this->configDir . '/log';
        $this->logFile = $this->logDir . '/' . $this->username . '.log';
        $this->userRedisDir = $this->configDir;
        $this->pidFile = $this->configDir . '/redis.pid';
        $this->redisServer = $this->locateRedisBinary();
    }

    /**
     * @throws Exception
     */
    private function getAllUserData($cpanel)
    {
        $userData = $cpanel->uapi('DomainInfo', 'domains_data', array('format' => 'hash'));

        if ($userData['cpanelresult']['result']['status'] === 1) {
            return $userData['cpanelresult']['result']['data'];
        } else {
            throw new Exception('FAILED TO RETRIEVE USER DATA: ' . json_encode($userData['cpanelresult']['result']['errors']));
        }
    }

    private function log($message)
    {
        if (!file_exists($this->logDir)) {
            mkdir($this->logDir, 0755, true);
        }
        file_put_contents($this->logFile, date('[Y-m-d H:i:s] ') . strtoupper($message) . PHP_EOL, FILE_APPEND);
    }

    /**
     * @throws Exception
     */
    private function findAvailablePort()
    {
        $sock = socket_create(AF_INET, SOCK_STREAM, SOL_TCP);
        if ($sock === false) {
            throw new Exception('Unable to create socket: ' . socket_strerror(socket_last_error()));
        }

        if (!socket_bind($sock, '127.0.0.1', 0)) {
            throw new Exception('Unable to bind socket: ' . socket_strerror(socket_last_error($sock)));
        }

        if (!socket_listen($sock, 1)) {
            throw new Exception('Unable to listen on socket: ' . socket_strerror(socket_last_error($sock)));
        }

        socket_getsockname($sock, $addr, $port);
        socket_close($sock);

        if ($port) {
            return $port;
        } else {
            throw new Exception('Unable to find an available port');
        }
    }

    private function createRedisConfig()
    {
        $this->ensureDirectories();

        if (!file_exists($this->configFile)) {
            $this->log("CREATING NEW REDIS CONFIG FOR {$this->username}");
            $password = bin2hex(random_bytes(8));
            $port = $this->findAvailablePort();
            $dirPath = rtrim($this->userRedisDir, '/') . '/';

            $config = [
                'bind 127.0.0.1',
                'protected-mode yes',
                'tcp-backlog 511',
                'timeout 0',
                'tcp-keepalive 300',
                'daemonize yes',
                'supervised no',
                'loglevel warning',
                'logfile ""',
                'databases 16',
                'always-show-logo no',
                'save ""',
                'stop-writes-on-bgsave-error no',
                'rdbcompression yes',
                'rdbchecksum yes',
                'dbfilename dump.rdb',
                'slave-serve-stale-data yes',
                'slave-read-only yes',
                'repl-diskless-sync no',
                'repl-diskless-sync-delay 5',
                'repl-disable-tcp-nodelay no',
                'slave-priority 100',
                'lazyfree-lazy-eviction no',
                'lazyfree-lazy-expire no',
                'lazyfree-lazy-server-del no',
                'slave-lazy-flush no',
                'appendonly no',
                'appendfilename "appendonly.aof"',
                'appendfsync everysec',
                'no-appendfsync-on-rewrite no',
                'auto-aof-rewrite-percentage 100',
                'auto-aof-rewrite-min-size 64mb',
                'aof-load-truncated yes',
                'aof-use-rdb-preamble no',
                'lua-time-limit 5000',
                'slowlog-log-slower-than 10000',
                'slowlog-max-len 128',
                'latency-monitor-threshold 0',
                'notify-keyspace-events ""',
                'hash-max-ziplist-entries 512',
                'hash-max-ziplist-value 64',
                'list-max-ziplist-size -2',
                'list-compress-depth 0',
                'set-max-intset-entries 512',
                'zset-max-ziplist-entries 128',
                'zset-max-ziplist-value 64',
                'hll-sparse-max-bytes 3000',
                'activerehashing yes',
                'client-output-buffer-limit normal 0 0 0',
                'client-output-buffer-limit slave 256mb 64mb 60',
                'client-output-buffer-limit pubsub 32mb 8mb 60',
                'hz 5',
                'aof-rewrite-incremental-fsync yes',
                'maxmemory 128mb',
                'maxmemory-policy allkeys-lfu',
                '',
                "pidfile {$this->pidFile}",
                "requirepass {$password}",
                "dir {$dirPath}",
                "port {$port}",
            ];

            file_put_contents($this->configFile, implode(PHP_EOL, $config) . PHP_EOL);
            chmod($this->configFile, 0644);
            @chown($this->configDir, $this->username);
            @chown($this->configFile, $this->username);
            @chown($this->userRedisDir, $this->username);
        } else {
            $this->updateConfigPaths();
        }
    }

    public function startRedis()
    {
        $this->createRedisConfig();
        $output = shell_exec("/bin/redis-server {$this->configFile} --daemonize yes 2>&1");
        $this->log("REDIS START COMMAND OUTPUT: $output");

        // Wait for the PID file to be created
        $timeout = 10; // seconds
        $start_time = time();
        while (!file_exists($this->pidFile) && (time() - $start_time) < $timeout) {
            sleep(1); // sleep for 1 second
        }

        // Check if the PID file was created
        if (file_exists($this->pidFile)) {
            $this->log("STARTED REDIS FOR {$this->username}");
            $this->addCronJob();
        } else {
            $this->log("FAILED TO START REDIS FOR {$this->username}: PID FILE NOT FOUND");
        }
    }

    public function stopRedis()
    {
        if (file_exists($this->pidFile)) {
            $pid = trim(file_get_contents($this->pidFile));
            $stopped = false;
            if (function_exists('posix_kill')) {
                $stopped = posix_kill($pid, 15);
            } else {
                $output = [];
                $exitCode = 1;
                exec("kill $pid", $output, $exitCode);
                $stopped = ($exitCode === 0);
            }

            if ($stopped) {
                unlink($this->pidFile);
                $this->log("STOPPED REDIS FOR {$this->username}");
                $this->removeCronJob();
            } else {
                $this->log("FAILED TO STOP REDIS FOR {$this->username}: UNABLE TO KILL PROCESS WITH PID $pid");
            }
        } else {
            $this->log("FAILED TO STOP REDIS FOR {$this->username}: PID FILE NOT FOUND");
        }
    }

    public function checkRedisStatus()
    {
        if (!file_exists($this->configFile)) {
            echo "UNINITIATED PLEASE CLICK ON THE BUTTON BELOW TO \"<STRONG>START REDIS<STRONG>\". FOR THE FIRST TIME, IT MAY TAKE UPTO A FEW MINUTES TO START REDIS FOR YOU.";
            $this->log("REDIS CONFIG FILE NOT FOUND FOR {$this->username}");
            return;
        }

        $port = trim(shell_exec("grep '^port ' {$this->configFile} | awk '{print $2}'"));
        $password = trim(shell_exec("grep '^requirepass' {$this->configFile} | awk '{print $2}'"));
        $maxmemory = trim(shell_exec("grep '^maxmemory ' {$this->configFile} | awk '{print $2}'"));
        $databases = trim(shell_exec("grep '^databases' {$this->configFile} | awk '{print $2}'"));
        $evictionPolicy = trim(shell_exec("grep '^maxmemory-policy' {$this->configFile} | awk '{print $2}'"));

        if (file_exists($this->pidFile) && file_exists("/proc/" . trim(file_get_contents($this->pidFile)))) {
            echo "RUNNING $port $password $maxmemory $databases $evictionPolicy";
            $this->log("REDIS IS RUNNING FOR {$this->username} ON PORT $port");
        } else {
            echo "INACTIVE";
            $this->log("REDIS IS INACTIVE FOR {$this->username}");
        }
    }

    private function cronBin()
    {
        return "/usr/bin/flock -n {$this->configDir}/redis.lock" . " " . $this->redisServer;
    }

    private function addCronJob()
    {
        $cronJobCommand = $this->cronBin() . " {$this->configFile} --daemonize yes >> /dev/null 2>&1";
        $this->cpanel->api2(
            'Cron',
            'add_line',
            array(
                'command'       => $cronJobCommand,
                'day'           => '*',
                'hour'          => '*',
                'minute'        => '*',
                'month'         => '*',
                'weekday'       => '*',
            )
        );
        $this->log("ADDED CRON JOB FOR REDIS");
    }

    private function removeCronJob()
    {
        $cronList = $this->cpanel->api2(
            'Cron',
            'fetchcron'
        );

        foreach ($cronList['cpanelresult']['data'] as $cronLine) {
            if (isset($cronLine['command']) && preg_match('/flock.*redis.*/', $cronLine['command'])) {
                $this->cpanel->api2(
                    'Cron',
                    'remove_line',
                    array(
                        'commandnumber' => $cronLine['commandnumber'],
                    )
                );
            }
        }
        $this->log("REMOVED CRON JOB FOR REDIS");
    }

    public function getConfigDirectory()
    {
        return $this->configDir;
    }

    public function getConfigFile()
    {
        return $this->configFile;
    }

    public function getLogDirectory()
    {
        return $this->logDir;
    }

    public function getLogFile()
    {
        return $this->logFile;
    }

    public function getPidFile()
    {
        return $this->pidFile;
    }

    public function getDataDirectory()
    {
        return $this->userRedisDir;
    }

    private function ensureDirectories()
    {
        foreach ([$this->configDir, $this->userRedisDir, $this->logDir] as $path) {
            if (!is_dir($path)) {
                mkdir($path, 0755, true);
                @chown($path, $this->username);
            }
        }

        if (!file_exists($this->logFile)) {
            touch($this->logFile);
            chmod($this->logFile, 0644);
            @chown($this->logFile, $this->username);
        }
    }

    private function updateConfigPaths()
    {
        $contents = @file_get_contents($this->configFile);
        if ($contents === false) {
            return;
        }

        $updated = $contents;
        $updated = $this->replaceDirective($updated, 'dir', rtrim($this->userRedisDir, '/') . '/');
        $updated = $this->replaceDirective($updated, 'pidfile', $this->pidFile);

        if ($updated !== $contents) {
            file_put_contents($this->configFile, $updated);
        }
    }

    private function replaceDirective($config, $directive, $value)
    {
        $pattern = '/^' . preg_quote($directive, '/') . '\s+.*$/m';
        $replacement = $directive . ' ' . $value;

        if (preg_match($pattern, $config)) {
            return preg_replace($pattern, $replacement, $config);
        }

        return rtrim($config, "\n") . "\n" . $replacement . "\n";
    }

    private function locateRedisBinary()
    {
        $paths = [
            trim((string) shell_exec('command -v redis-server 2>/dev/null')),
            '/usr/bin/redis-server',
            '/usr/local/bin/redis-server',
            '/bin/redis-server',
        ];

        foreach ($paths as $candidate) {
            if ($candidate !== '' && is_executable($candidate)) {
                return $candidate;
            }
        }

        return '/bin/redis-server';
    }

    private function migrateLegacyDirectory($legacyDir, $targetDir)
    {
        if (@rename($legacyDir, $targetDir)) {
            return;
        }

        $this->copyDirectory($legacyDir, $targetDir);
        $this->removeDirectory($legacyDir);
    }

    private function copyDirectory($source, $destination)
    {
        if (!is_dir($source)) {
            return;
        }

        if (!is_dir($destination)) {
            mkdir($destination, 0755, true);
        }

        $items = scandir($source);
        if ($items === false) {
            return;
        }

        foreach ($items as $item) {
            if ($item === '.' || $item === '..') {
                continue;
            }

            $from = $source . DIRECTORY_SEPARATOR . $item;
            $to = $destination . DIRECTORY_SEPARATOR . $item;

            if (is_dir($from)) {
                $this->copyDirectory($from, $to);
            } else {
                copy($from, $to);
            }
        }
    }

    private function removeDirectory($directory)
    {
        if (!is_dir($directory)) {
            return;
        }

        $items = scandir($directory);
        if ($items === false) {
            return;
        }

        foreach ($items as $item) {
            if ($item === '.' || $item === '..') {
                continue;
            }

            $path = $directory . DIRECTORY_SEPARATOR . $item;

            if (is_dir($path)) {
                $this->removeDirectory($path);
            } else {
                @unlink($path);
            }
        }

        @rmdir($directory);
    }
}
