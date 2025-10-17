<?php

require_once "/usr/local/cpanel/php/cpanel.php";
require_once __DIR__ . "/RedisManager.php";

$cpanel = new CPANEL();
$redisManager = new RedisManager($cpanel);

try {
    $action = filter_input(INPUT_GET, 'action', FILTER_SANITIZE_STRING) ?? 'status';
    $username = $redisManager->username;
    $userdetails = $redisManager->userdetails;

    if ($action === 'start') {
        $redisManager->startRedis();
        header("Location: index.live.php");
        exit;
    } elseif ($action === 'stop') {
        $redisManager->stopRedis();
        header("Location: index.live.php");
        exit;
    }

    // Generate Redis status details
    ob_start();
    $redisManager->checkRedisStatus();
    $status_output = ob_get_clean();

    $status_info = parseRedisStatus($status_output);

    echo generateHeader($cpanel);
    echo generateBodyContent($status_info);
    echo $cpanel->footer();
    $cpanel->end();
} catch (Exception $e) {
    echo 'Error: ' . htmlspecialchars($e->getMessage());
}

/**
 * Parses the output of the Redis status into an array of details.
 */
function parseRedisStatus($status_output)
{
    $status_info = explode(' ', $status_output);
    $host = "127.0.0.1";
    $user = "root";

    if (count($status_info) >= 6 && strtolower($status_info[0]) === 'running') {
        return [
            'status' => 'Running',
            'port' => $status_info[1],
            'password' => $status_info[2],
            'ip' => $host,
            'user' => $user,
            'max_memory' => $status_info[3],
            'max_databases' => $status_info[4],
            'eviction_policy' => $status_info[5],
            'uninitiated' => 'N/A',
        ];
    } elseif (!empty($status_info) && strtolower($status_info[0]) === 'uninitiated') {
        return [
            'status' => 'Not Running (Never Started)',
            'port' => 'N/A',
            'password' => 'N/A',
            'ip' => $host,
            'user' => $user,
            'max_memory' => 'N/A',
            'max_databases' => 'N/A',
            'eviction_policy' => 'N/A',
            'uninitiated' => $status_info[0],
        ];
    } else {
        return [
            'status' => 'Not Running (Stopped)',
            'port' => 'N/A',
            'password' => 'N/A',
            'ip' => $host,
            'user' => $user,
            'max_memory' => 'N/A',
            'max_databases' => 'N/A',
            'eviction_policy' => 'N/A',
            'uninitiated' => 'N/A',
        ];
    }
}

/**
 * Generates the header section with necessary styles.
 */
function generateHeader($cpanel)
{
    return $cpanel->header("Redis Manager");
}

/**
 * Generates the main body content of the page.
 */
function generateBodyContent($status_info)
{
    $isRunning = $status_info['status'] === 'Running';
    $actionValue = $isRunning ? 'stop' : 'start';
    $buttonClass = $isRunning ? 'btn-danger' : 'btn-success';
    $buttonLabel = $isRunning ? 'Stop Redis' : 'Start Redis';

    ob_start();
    ?>
    <style>
        .description-text {
            margin: 10px 0 30px 0;
        }
        .redis-container {
            margin: -5px -15px 0 -15px; /* align left/right with header while keeping some breathing room on top */
        }
        .redis-container .panel {
            margin-bottom: 0;
        }
        .status-alert {
            margin-bottom: 25px;
        }
    </style>
    <div class="container-fluid redis-container">
        <p class="description-text">
            Control the Redis daemon for this account. Start or stop the service and review the connection parameters when it is running.
        </p>
        <div class="row">
            <div class="col-sm-12">
                <div class="status-alert">
                    <?= renderStatusAlert($status_info) ?>
                </div>
            </div>
        </div>
        <div class="row">
            <div class="col-sm-12">
                <div class="panel panel-default">
                    <div class="panel-heading">
                        <h3 class="panel-title">Redis Service</h3>
                    </div>
                    <div class="panel-body">
                        <?= generateStatusDetails($status_info) ?>
                    </div>
                    <div class="panel-footer text-right">
                        <form method="get" class="form-inline" role="form" id="redis-action-form">
                            <input type="hidden" name="action" value="<?php echo htmlspecialchars($actionValue, ENT_QUOTES, 'UTF-8'); ?>">
                            <button class="btn <?php echo htmlspecialchars($buttonClass, ENT_QUOTES, 'UTF-8'); ?>" type="submit" id="redis-action-button">
                                <?php echo htmlspecialchars($buttonLabel, ENT_QUOTES, 'UTF-8'); ?>
                            </button>
                        </form>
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
                    button.innerHTML = 'Processing...';
                }
            });
        
        })();
    </script>
    <?php
    return ob_get_clean();
}

/**
 * Generates the HTML for redis status based on current status.
 */
function generateStatusDetails($status_info)
{
    $status = $status_info['status'];
    $statusLabelClass = 'label label-default';
    $statusDisplay = htmlspecialchars($status, ENT_QUOTES, 'UTF-8');
    $statusLabelClassEscaped = '';

    if ($status === 'Running') {
        $statusLabelClass = 'label label-success';
    } elseif ($status === 'Not Running (Never Started)') {
        $statusLabelClass = 'label label-warning';
        $statusDisplay = htmlspecialchars('Not Running', ENT_QUOTES, 'UTF-8');
    }

    $statusLabelClassEscaped = htmlspecialchars($statusLabelClass, ENT_QUOTES, 'UTF-8');

    if ($status === 'Running') {
        return renderStatusTable([
            [
                'label' => 'Status',
                'value' => '<span class="' . $statusLabelClassEscaped . '">' . $statusDisplay . '</span>',
                'raw' => true,
            ],
            [
                'label' => 'IP',
                'value' => $status_info['ip'],
            ],
            [
                'label' => 'Port',
                'value' => $status_info['port'],
            ],
            [
                'label' => 'Password',
                'value' => $status_info['password'],
            ],
            [
                'label' => 'Maximum Memory',
                'value' => $status_info['max_memory'],
            ],
            [
                'label' => 'Maximum Databases',
                'value' => $status_info['max_databases'],
            ],
            [
                'label' => 'Eviction Policy',
                'value' => $status_info['eviction_policy'],
            ],
        ]);
    }

    return renderStatusTable([
        [
            'label' => 'Status',
            'value' => '<span class="' . $statusLabelClassEscaped . '">' . $statusDisplay . '</span>',
            'raw' => true,
        ],
    ]);
}

function renderStatusAlert($status_info)
{
    $status = $status_info['status'];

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

function renderStatusTable(array $rows)
{
    $output = '<div class="table-responsive"><table class="table table-striped table-bordered"><tbody>';

    foreach ($rows as $row) {
        $label = htmlspecialchars($row['label'], ENT_QUOTES, 'UTF-8');
        $rawValue = $row['raw'] ?? false;
        $value = $row['value'];
        $displayValue = $rawValue ? $value : htmlspecialchars($value, ENT_QUOTES, 'UTF-8');
        $output .= '<tr><th scope="row">' . $label . '</th><td>' . $displayValue . '</td></tr>';
    }

    $output .= '</tbody></table></div>';

    return $output;
}

?>

