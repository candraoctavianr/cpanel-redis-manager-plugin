<?php

require_once '/usr/local/cpanel/php/cpanel.php';
require_once __DIR__ . '/RedisService.php';

$cpanel = new CPANEL();

try {
    $redisService = new RedisService($cpanel);
    $action = trim((string) (filter_input(INPUT_GET, 'action', FILTER_UNSAFE_RAW, FILTER_FLAG_STRIP_LOW | FILTER_FLAG_STRIP_HIGH) ?? ''));
    if ($action === '') {
        $action = 'status';
    }

    if ($action === 'start') {
        $redisService->startRedis();
        header('Location: index.live.php');
        exit;
    } elseif ($action === 'stop') {
        $redisService->stopRedis();
        header('Location: index.live.php');
        exit;
    }

    ob_start();
    $redisService->checkRedisStatus();
    $statusOutput = ob_get_clean();
    $statusInfo = parseRedisStatus($statusOutput);

    $header = injectStyles($cpanel->header('Redis'));
    echo $header;
    echo renderRedisPage($statusInfo);
    echo $cpanel->footer();
    $cpanel->end();
} catch (Throwable $e) {
    echo $cpanel->header('Redis');
    echo renderErrorMessage($e->getMessage());
    echo $cpanel->footer();
    $cpanel->end();
}

function renderRedisPage(array $statusInfo): string
{
    $isRunning = ($statusInfo['status'] === 'Running');
    $actionValue = $isRunning ? 'stop' : 'start';
    $buttonClass = $isRunning ? 'btn-danger' : 'btn-success';
    $buttonLabel = $isRunning ? 'Stop Redis' : 'Start Redis';

    ob_start();
    ?>
    <div class="container-fluid redis-page-wrapper">
        <p class="redis-description">
            Operate Redis for this cPanel account. Launch or stop the in-memory data store and follow the connection guide to integrate it with your applications.
        </p>
        <?= renderStatusAlert($statusInfo) ?>
        <div class="row">
            <div class="col-md-6">
                <div class="panel panel-default redis-panel">
                    <div class="panel-heading">
                        <h3 class="panel-title">Redis Service</h3>
                    </div>
                    <div class="panel-body">
                        <?= renderStatusTable($statusInfo) ?>
                    </div>
                    <div class="panel-footer text-right">
                        <form method="get" class="form-inline" role="form" id="redis-action-form" data-loading-text="Working…">
                            <input type="hidden" name="action" value="<?= htmlspecialchars($actionValue, ENT_QUOTES, 'UTF-8') ?>">
                            <button class="btn <?= htmlspecialchars($buttonClass, ENT_QUOTES, 'UTF-8') ?>" type="submit" id="redis-action-button">
                                <?= htmlspecialchars($buttonLabel, ENT_QUOTES, 'UTF-8') ?>
                            </button>
                        </form>
                    </div>
                </div>
            </div>
            <div class="col-md-6">
                <div class="panel panel-default redis-panel">
                    <div class="panel-heading">
                        <h3 class="panel-title">Connection Guide</h3>
                    </div>
                    <div class="panel-body">
                        <?= renderConnectionGuide($statusInfo) ?>
                    </div>
                </div>
            </div>
        </div>
    </div>
    <script>
        (function () {
            var form = document.getElementById('redis-action-form');
            if (!form) {
                return;
            }

            form.addEventListener('submit', function () {
                var button = document.getElementById('redis-action-button');

                if (button) {
                    button.disabled = true;
                    button.classList.add('disabled');
                    button.innerHTML = '<span class="glyphicon glyphicon-refresh python-spinner" aria-hidden="true"></span>Working…';
                }
            });
        })();
    </script>
    <?php

    return ob_get_clean();
}

function renderStatusAlert(array $statusInfo): string
{
    $status = $statusInfo['status'];

    if ($status === 'Not Running (Never Started)') {
        return '<div class="alert alert-info" role="alert"><span class="glyphicon glyphicon-info-sign" aria-hidden="true" style="margin-right: 8px;"></span>Redis has not been initialized for this account. Click <strong>Start Redis</strong> to create the configuration and launch the service.</div>';
    }

    if ($status === 'Not Running (Stopped)') {
        return '<div class="alert alert-warning" role="alert"><span class="glyphicon glyphicon-pause" aria-hidden="true" style="margin-right: 8px;"></span>Redis is currently stopped. Start the service to make the connection details available.</div>';
    }

    if ($status === 'Running') {
        return '<div class="alert alert-success" role="alert"><span class="glyphicon glyphicon-ok-sign" aria-hidden="true" style="margin-right: 8px;"></span>Redis is running. Use the details below to connect from your applications.</div>';
    }

    return '';
}

function renderStatusTable(array $statusInfo): string
{
    $status = $statusInfo['status'];
    $statusLabelClass = 'label label-default';
    $statusDisplay = htmlspecialchars($status, ENT_QUOTES, 'UTF-8');

    if ($status === 'Running') {
        $statusLabelClass = 'label label-success';
    } elseif ($status === 'Not Running (Never Started)') {
        $statusLabelClass = 'label label-warning';
        $statusDisplay = htmlspecialchars('Not Running', ENT_QUOTES, 'UTF-8');
    }

    $statusLabelClassEscaped = htmlspecialchars($statusLabelClass, ENT_QUOTES, 'UTF-8');

    $rows = [
        [
            'label' => 'Status',
            'value' => '<span class="' . $statusLabelClassEscaped . '">' . $statusDisplay . '</span>',
            'raw' => true,
        ],
    ];

    if ($status === 'Running') {
        $rows[] = ['label' => 'IP', 'value' => $statusInfo['ip']];
        $rows[] = ['label' => 'Port', 'value' => $statusInfo['port']];
        $rows[] = ['label' => 'Password', 'value' => $statusInfo['password']];
        $rows[] = ['label' => 'Maximum Memory', 'value' => $statusInfo['max_memory']];
        $rows[] = ['label' => 'Maximum Databases', 'value' => $statusInfo['max_databases']];
        $rows[] = ['label' => 'Eviction Policy', 'value' => $statusInfo['eviction_policy']];
    }

    $output = '<div class="table-responsive"><table class="table table-striped table-bordered redis-status-table"><tbody>';

    foreach ($rows as $row) {
        $label = htmlspecialchars($row['label'], ENT_QUOTES, 'UTF-8');
        $rawValue = !empty($row['raw']);
        $value = $row['value'];
        $displayValue = $rawValue ? $value : htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
        $output .= '<tr><th scope="row">' . $label . '</th><td>' . $displayValue . '</td></tr>';
    }

    $output .= '</tbody></table></div>';

    return $output;
}

function renderConnectionGuide(array $statusInfo): string
{
    if ($statusInfo['status'] !== 'Running') {
        return '<p>Start Redis to reveal the connection URI, password, and example snippets.</p>';
    }

    $port = htmlspecialchars($statusInfo['port'], ENT_QUOTES, 'UTF-8');
    $password = htmlspecialchars($statusInfo['password'], ENT_QUOTES, 'UTF-8');

    ob_start();
    ?>
    <p><strong>Command line:</strong></p>
<pre><code>redis-cli -h 127.0.0.1 -p <?= $port ?> -a <?= $password ?></code></pre>
    <p><strong>PHP example:</strong></p>
<pre><code>$redis = new Redis();
$redis-&gt;connect('127.0.0.1', <?= $port ?>);
$redis-&gt;auth('<?= $password ?>');</code></pre>
    <p><strong>.env snippet:</strong></p>
<pre><code>REDIS_HOST=127.0.0.1
REDIS_PORT=<?= $port ?>
REDIS_PASSWORD=<?= $password ?></code></pre>
    <?php
    return ob_get_clean();
}

function renderErrorMessage(string $message): string
{
    $safeMessage = htmlspecialchars($message, ENT_QUOTES, 'UTF-8');

    return '<div class="container-fluid"><div class="alert alert-danger" role="alert"><strong>Redis failed to initialise:</strong> ' . $safeMessage . '</div></div>';
}

function parseRedisStatus($statusOutput): array
{
    $statusInfo = explode(' ', trim($statusOutput));
    $host = '127.0.0.1';
    $user = 'root';

    if (count($statusInfo) >= 6 && strtolower($statusInfo[0]) === 'running') {
        return [
            'status' => 'Running',
            'port' => $statusInfo[1],
            'password' => $statusInfo[2],
            'ip' => $host,
            'user' => $user,
            'max_memory' => $statusInfo[3],
            'max_databases' => $statusInfo[4],
            'eviction_policy' => $statusInfo[5],
        ];
    }

    if (!empty($statusInfo) && strtolower($statusInfo[0]) === 'uninitiated') {
        return [
            'status' => 'Not Running (Never Started)',
            'port' => 'N/A',
            'password' => 'N/A',
            'ip' => $host,
            'user' => $user,
            'max_memory' => 'N/A',
            'max_databases' => 'N/A',
            'eviction_policy' => 'N/A',
        ];
    }

    return [
        'status' => 'Not Running (Stopped)',
        'port' => 'N/A',
        'password' => 'N/A',
        'ip' => $host,
        'user' => $user,
        'max_memory' => 'N/A',
        'max_databases' => 'N/A',
        'eviction_policy' => 'N/A',
    ];
}

function injectStyles(string $headerHtml): string
{
    $styles = <<<'HTML'
<style>
    .redis-page-wrapper { margin: -5px -15px 0 -15px; }
    .redis-description { margin: 10px 0 30px 0; }
    .redis-panel + .redis-panel { margin-top: 20px; }
    .redis-panel .panel-body pre { margin-top: 10px; }
    .redis-status-table th { width: 35%; }
    .python-spinner { margin-right: 6px; animation: python-spin 1s linear infinite; display: inline-block; }
    @keyframes python-spin { from { transform: rotate(0deg); } to { transform: rotate(360deg); } }
</style>
HTML;

    return str_replace('</head>', $styles . '</head>', $headerHtml);
}
