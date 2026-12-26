<?php
require_once '/usr/local/cpanel/php/cpanel.php';
require_once __DIR__ . '/RedisService.php';

$cpanel = new CPANEL();
$e = fn(mixed $s): string => htmlspecialchars((string)$s, ENT_QUOTES);
$error = '';
$redis = null;
$s = [];
try {
    $main = $cpanel->uapi('DomainInfo', 'domains_data', ['format' => 'hash'])['cpanelresult']['result']['data']['main_domain'] ?? [];
    $redis = new RedisService($cpanel, $main['homedir'] ?? '');
    if ($_SERVER['REQUEST_METHOD'] === 'POST') {
        $do = (string)($_POST['do'] ?? '');
        match ($do) {
            'start' => $redis->start(),
            'stop' => $redis->stop(),
            'flush' => $redis->flush(),
            'change' => $redis->change((string)($_POST['access'] ?? ''), (int)($_POST['memory'] ?? 0)),
            default => throw new RuntimeException('Unknown action.'),
        };
        // So that a reload does not do it again.
        header('Location: index.live.php?done=' . $do, true, 303);
        $cpanel->end();
        exit;
    }
} catch (Throwable $t) {
    $error = $t->getMessage();
}
try { $s = $redis?->status() ?? []; } catch (Throwable $t) { $error = $error ?: $t->getMessage(); }

$done = $error ? '' : (['start' => 'Redis is running.', 'stop' => 'Redis was stopped.', 'flush' => 'The cache is empty.', 'change' => 'The settings are saved.'][$_GET['done'] ?? ''] ?? '');
$socket = ($s['access'] ?? 'socket') === 'socket';
$pass = $s['password'] ?? '';
$rows = !$s || !$s['created'] ? [] : array_filter($socket
    ? ['Socket' => $s['socket'], 'Password' => $pass]
    : ['Host' => '127.0.0.1', 'Port' => $s['port'], 'Password' => $pass], fn($v) => $v !== '');
$php = $socket ? "\$redis = new Redis();\n\$redis->connect('{$s['socket']}');" : ($s ? "\$redis = new Redis();\n\$redis->connect('127.0.0.1', {$s['port']});" : '');
if ($pass !== '') $php .= "\n\$redis->auth('$pass');";
$examples = !$rows ? [] : [
    'WordPress' => ['Put this in wp-config.php. It works with the Redis Object Cache plugin.', ($socket ? "define('WP_REDIS_SCHEME', 'unix');\ndefine('WP_REDIS_PATH', '{$s['socket']}');" : "define('WP_REDIS_HOST', '127.0.0.1');\ndefine('WP_REDIS_PORT', {$s['port']});") . ($pass !== '' ? "\ndefine('WP_REDIS_PASSWORD', '$pass');" : '')],
    'Laravel' => ['Put this in the .env file of your app.', ($socket ? "REDIS_CLIENT=phpredis\nREDIS_HOST={$s['socket']}\nREDIS_PORT=0" : "REDIS_HOST=127.0.0.1\nREDIS_PORT={$s['port']}") . "\nREDIS_PASSWORD=" . ($pass !== '' ? $pass : 'null')],
    'PHP' => ['Your PHP version needs the redis extension.', $php],
    'Terminal' => ['For SSH or the cPanel terminal.' . ($pass !== '' ? ' It asks for the password.' : ''), ($socket ? "redis-cli -s {$s['socket']}" : "redis-cli -h 127.0.0.1 -p {$s['port']}") . ($pass !== '' ? ' --askpass' : '')],
];
// How full the memory is, for the bar.
$mb = preg_match('/^([\d.]+)([BKMG])/', (string)($s['used'] ?? ''), $u) ? (float)$u[1] * ['B' => 1 / 1048576, 'K' => 1 / 1024, 'M' => 1, 'G' => 1024][$u[2]] : null;
$full = $mb === null ? 0 : min(100, $mb / max(1, $s['memory']) * 100);
$size = $mb === null ? '' : ($mb < 1 ? round($mb * 1024) . ' KB' : round($mb, $mb < 10 ? 1 : 0) . ' MB');
echo $cpanel->header('Redis Manager');
?>
<style>
@font-face { font-family: 'Instrument Sans'; font-weight: 400 700; font-display: swap; src: url(instrument-sans.woff2) format('woff2'); }
.rm, .rm-box { --ink: #17171a; --soft: #53535c; --line: #dadadf; --strong: #8a8a94; --hover: #efeff1; --brand: #ffc21a; --cat: #1d5fa8; --tint: #e7eff7; --deep: #cfdff0; --spring: linear(0, .18 6%, .62 16%, .95 25%, 1.09 33%, 1.1 38%, 1.04 50%, .99 62%, .995 75%, 1); --glide: linear(0, .15 7%, .62 22%, .9 35%, 1.01 48%, 1.02 60%, 1.005 80%, 1); color: var(--ink); font-family: 'Instrument Sans', 'Open Sans', sans-serif; font-size: 15px; line-height: 1.5; }
h1.page-header { font: 600 30px/1.2 'Instrument Sans', 'Open Sans', sans-serif; letter-spacing: -.02em; color: #17171a; border: 0; }
.rm *, .rm-box * { box-sizing: border-box; }
.rm [hidden], .rm-box [hidden] { display: none !important; }
.rm :is(h2, p, form), .rm-box :is(h2, p) { margin: 0; font-family: inherit; }
.rm :is(button, select, input):focus-visible, .rm-box button:focus-visible { outline: 2px solid var(--cat); outline-offset: 2px; box-shadow: none; }

.rm-hero { display: grid; grid-template-columns: minmax(0, 1fr) minmax(300px, 400px); gap: 24px 56px; align-items: center; padding: 28px 36px; border-radius: 20px; background: var(--tint); }
.rm-hero h2 { display: flex; align-items: center; gap: 12px; font-size: 26px; font-weight: 600; line-height: 1.25; letter-spacing: -.02em; }
.rm-dot { flex: none; width: 12px; height: 12px; border-radius: 50%; background: var(--strong); }
.on .rm-dot { background: #1a7a49; }
.rm-hero p { max-width: 68ch; margin-top: 8px; font-size: 16px; color: var(--soft); text-wrap: pretty; }
.rm-use { margin-top: 18px; }
.rm-use > div:first-child { display: flex; flex-wrap: wrap; justify-content: space-between; gap: 2px 16px; }
.rm-use b { font-weight: 600; }
.rm-use span { color: var(--soft); }
.rm-bar { height: 10px; margin-top: 8px; border-radius: 5px; background: #fff; overflow: hidden; }
.rm-bar i { display: block; width: var(--full); min-width: 10px; height: 100%; border-radius: 5px; background: var(--cat); transform-origin: left; }
.rm-act { display: flex; flex-wrap: wrap; gap: 8px; margin-top: 20px; }
.rm-btn { display: inline-flex; flex: none; align-items: center; justify-content: center; gap: 8px; min-height: 44px; padding: 0 18px; border: 1px solid var(--line); border-radius: 12px; background: #fff; color: var(--ink); font: 500 15px/1.2 'Instrument Sans', 'Open Sans', sans-serif; white-space: nowrap; cursor: pointer; transition: background-color .2s, border-color .2s, color .2s, opacity .2s, scale .4s var(--spring); }
.rm-btn:hover:not(:disabled) { border-color: var(--strong); }
.rm-btn:active:not(:disabled) { scale: .95; }
.rm-btn:disabled { opacity: .5; cursor: default; }
.rm-btn.rm-main { border-color: var(--brand); background: var(--brand); }
.rm-btn.rm-main:hover:not(:disabled) { border-color: #f2b200; background: #f2b200; }
.rm-copy { min-height: 36px; min-width: 78px; padding: 0 13px; font-size: 14px; }

.rm-art { display: block; width: 100%; height: auto; }
.rm-art .k { fill: #fff; stroke: var(--strong); stroke-width: 1.25; }
.rm-art .l { fill: none; stroke: var(--line); stroke-width: 1.25; }
.rm-art .w { fill: none; stroke: var(--strong); stroke-width: 1.25; stroke-dasharray: 3 4; }
.rm-art .h { fill: none; stroke: var(--line); stroke-width: 5; stroke-linecap: round; }
.rm-art .m { fill: var(--line); }
.rm-art .c { fill: var(--cat); }
.rm-art .cl { fill: none; stroke: var(--cat); stroke-width: 2.5; stroke-linecap: round; opacity: 0; }
.rm-art .b { fill: var(--hover); }
.rm-art text { fill: var(--soft); font-size: 11.5px; }
.on .rm-art .cl { opacity: 1; }
.on .rm-art .b { fill: var(--deep); }
.on .rm-art .b.x { fill: var(--cat); }
.on .rm-art .r { stroke: var(--cat); }
.on .rm-art .ct { fill: var(--cat); font-weight: 600; }
.rm-art .run { opacity: 0; }

.rm-note { margin-bottom: 16px; padding: 12px 18px; border-radius: 12px; background: #e2f3e9; color: #14603a; font-weight: 500; }
.rm-note[role=alert] { background: #fbe8e6; color: #96201a; }
.rm-cols { display: grid; grid-template-columns: minmax(0, 1.5fr) minmax(0, 1fr); gap: 20px; align-items: start; margin-top: 20px; }
.rm-cols > :only-child { grid-column: 1 / -1; }
.rm-card { min-width: 0; padding: 24px; border: 1px solid var(--line); border-radius: 20px; background: #fff; }
.rm-card h2 { font-size: 21px; font-weight: 600; letter-spacing: -.015em; }
.rm-card label, .rm-label { display: block; margin: 0 0 6px; font-size: 15px; font-weight: 550; }
.rm-rows { margin-top: 12px; }
.rm-row { display: grid; grid-template-columns: 84px minmax(0, 1fr) auto; gap: 12px; align-items: center; padding: 10px 0; }
.rm-row + .rm-row { border-top: 1px solid var(--line); }
.rm-row span { color: var(--soft); }
.rm :is(code, pre) { margin: 0; padding: 0; border: 0; background: none; color: var(--ink); font: 14px/1.6 ui-monospace, 'SF Mono', Menlo, Consolas, monospace; white-space: pre-wrap; overflow-wrap: anywhere; }
.rm-seg { position: relative; display: inline-flex; flex-wrap: wrap; max-width: 100%; padding: 4px; border-radius: 14px; background: var(--hover); }
.rm-seg :is(button, label) { position: relative; z-index: 1; min-height: 36px; margin: 0; padding: 7px 14px; border: 0; border-radius: 10px; background: none; color: var(--soft); font: 500 15px/22px 'Instrument Sans', 'Open Sans', sans-serif; cursor: pointer; transition: color .2s; }
.rm-seg :is(button:hover, label:hover, [aria-selected=true], label:has(:checked)) { color: var(--ink); }
.rm-seg label:has(:focus-visible) { outline: 2px solid var(--cat); outline-offset: 2px; }
.rm-seg input { position: absolute; opacity: 0; pointer-events: none; }
.rm-seg i { position: absolute; left: 0; top: 0; border-radius: 10px; background: #fff; box-shadow: 0 1px 2px rgb(23 23 26 / .14); }
.rm-tabs { margin-top: 14px; }
.rm-panels { margin-top: 12px; border-radius: 14px; background: #f6f6f7; overflow: clip; }
.rm-code { display: flex; align-items: flex-start; gap: 12px; padding: 16px 16px 16px 18px; }
.rm-code pre { flex: 1; min-width: 0; padding-top: 6px; }
.rm-hint { margin-top: 8px !important; font-size: 14px; color: var(--soft); }
.rm-set { display: grid; gap: 20px; margin-top: 16px; }
.rm-card select { display: block; width: 100%; height: 44px; padding: 0 14px; border: 1px solid var(--strong); border-radius: 12px; background: #fff; color: var(--ink); font: inherit; }
.rm-cols > :only-child .rm-set { grid-template-columns: minmax(0, 1.4fr) minmax(0, 1fr) auto; gap: 20px 32px; }
.rm-cols > :only-child .rm-save { padding-top: 28px; }

.rm-box { width: min(420px, calc(100vw - 32px)); padding: 24px; border: 0; border-radius: 20px; background: #fff; box-shadow: 0 1px 2px rgb(23 23 26 / .08), 0 12px 32px rgb(23 23 26 / .16); }
.rm-box:focus { outline: 0; }
.rm-box::backdrop { background: rgb(23 23 26 / .45); }
.rm-box h2 { font-size: 21px; font-weight: 600; letter-spacing: -.015em; }
.rm-box p { margin-top: 6px; color: var(--soft); text-wrap: pretty; }
.rm-box .rm-btn { flex: 1 1 140px; }

@media (prefers-reduced-motion: no-preference) {
    .rm-hero .up { animation: rm-item .6s var(--d, 0s) var(--spring) backwards; }
    .rm-cols > * { animation: rm-item .6s .12s var(--spring) backwards; }
    .rm-cols > * + * { animation-delay: .2s; }
    .on .rm-dot { animation: rm-pop .6s .15s var(--spring) backwards; }
    .rm-bar i { animation: rm-grow .9s .25s var(--glide) backwards; }
    .rm-art :is(.b, .cl) { transform-box: fill-box; }
    .on .rm-art .cl { stroke-dasharray: 1; animation: rm-draw .5s .3s ease-out backwards; }
    .on .rm-art .b { transform-origin: center; animation: rm-pop .6s calc(.5s + var(--i, 0) * 70ms) var(--spring) backwards; }
    .on .rm-art .run { animation: rm-run 1.5s 1.2s cubic-bezier(.5, 0, .3, 1) infinite both; }
    .rm.busy .rm-art .slow { animation: rm-slow 1.1s linear infinite both; }
    .rm.busy .rm-dot { animation: rm-blink .55s ease-in-out infinite alternate; }
    .rm-seg i { transition: translate .4s var(--glide), width .4s var(--glide), height .4s var(--glide); }
    .rm-code { animation: rm-item .45s var(--spring) backwards; }
    .rm-hint.new { animation: rm-item .45s var(--spring) backwards; }
    .rm-note { animation: rm-note .5s var(--spring) backwards; }
    .rm-tick path { stroke-dasharray: 1; animation: rm-draw .3s ease-out; }
    .rm-box[open] { animation: rm-open .45s var(--spring); }
    .rm-box[open]::backdrop { animation: rm-fade .25s; }
    .rm-box.bye { animation: rm-close .2s cubic-bezier(.5, 0, .9, .5) forwards; }
    .rm-box.bye::backdrop { animation: rm-fade .2s reverse forwards; }
}
@keyframes rm-item { from { translate: 0 14px; opacity: 0; } 35% { opacity: 1; } }
@keyframes rm-note { from { translate: 0 -20px; opacity: 0; } 35% { opacity: 1; } }
@keyframes rm-pop { from { transform: scale(0); } }
@keyframes rm-grow { from { transform: scaleX(0); } }
@keyframes rm-draw { from { stroke-dashoffset: 1; } to { stroke-dashoffset: 0; } }
@keyframes rm-run { 0% { transform: translateX(0); opacity: 0; } 15%, 80% { opacity: 1; } 100% { transform: translateX(82px); opacity: 0; } }
@keyframes rm-slow { 0% { transform: translate(0, 0); opacity: 0; } 15%, 80% { opacity: 1; } 100% { transform: translate(82px, 0); opacity: 0; } }
@keyframes rm-blink { from { opacity: .25; } }
@keyframes rm-open { from { translate: var(--ox, 0) var(--oy, 60px); scale: .35; opacity: 0; } 30% { opacity: 1; } }
@keyframes rm-close { 40% { opacity: 1; } to { translate: var(--ox, 0) var(--oy, 60px); scale: .35; opacity: 0; } }
@keyframes rm-fade { from { opacity: 0; } }
@media (max-width: 1000px) { .rm-cols, .rm-cols > :only-child .rm-set { grid-template-columns: minmax(0, 1fr); } .rm-cols > :only-child .rm-save { padding-top: 0; } }
@media (max-width: 900px) { .rm-hero { grid-template-columns: minmax(0, 1fr); padding: 22px 20px; } .rm-hero .rm-art { max-width: 340px; margin: 0 auto; } .rm-hero h2 { font-size: 22px; } .rm-card { padding: 20px 16px; } .rm-row { grid-template-columns: 70px minmax(0, 1fr) auto; } }
@media (max-width: 480px) { .rm-seg :is(button, label) { padding: 7px 9px; font-size: 14px; } .rm-code { flex-direction: column; } .rm-code pre { width: 100%; padding: 0; } }
.rm .rm-card select { appearance: none; padding-right: 44px; background: #fff url("data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' width='16' height='16' fill='none' stroke='%2353535c' stroke-width='1.75' stroke-linecap='round' stroke-linejoin='round'%3E%3Cpath d='m3.5 6 4.5 4.5L12.5 6'/%3E%3C/svg%3E") right 16px center / 16px no-repeat; cursor: pointer; text-overflow: ellipsis; }
</style>

<div class="rm">
<?php if ($error): ?><div class="rm-note" role="alert"><?= $e($error) ?></div><?php elseif ($done): ?><div class="rm-note" role="status"><?= $e($done) ?></div><?php endif; ?>
<?php if ($s): $on = $s['running']; ?>
    <div class="rm-hero <?= $on ? 'on' : '' ?>">
        <div>
            <h2 class="up"><span class="rm-dot"></span><?= !$s['installed'] ? 'Redis is not installed yet' : ($on ? 'Redis is running' : 'Redis is off') ?></h2>
            <?php if (!$s['installed']): ?><p class="up">Ask your hosting provider to install Redis on this server. After that you can start your own here.</p>
            <?php else: ?><p class="up" style="--d: .06s">Redis keeps results in memory, so your websites do not have to ask the database each time. This one is private to your account.</p><?php endif; ?>
            <?php if ($on && $mb !== null): ?>
            <div class="rm-use up" style="--d: .12s"><div><b><?= $e($size) ?> of <?= $e($s['memory']) ?> MB in use</b><span><?= number_format((int)$s['keys']) ?> saved <?= (int)$s['keys'] === 1 ? 'item' : 'items' ?></span></div><div class="rm-bar"><i style="--full: <?= round($full, 1) ?>%"></i></div></div>
            <?php endif; ?>
            <?php if ($s['installed']): ?>
            <div class="rm-act up" style="--d: .18s">
                <?php if ($on): ?>
                <form method="post" data-ask="Empty the cache?" data-why="Your websites fill it again by themselves. They can be a little slower until then." data-yes="Empty the cache"><input type="hidden" name="do" value="flush"><button class="rm-btn">Empty the cache</button></form>
                <form method="post" data-ask="Stop Redis?" data-why="Websites that use it may become slow or show an error." data-yes="Stop Redis"><input type="hidden" name="do" value="stop"><button class="rm-btn">Stop</button></form>
                <?php else: ?><form method="post"><input type="hidden" name="do" value="start"><button class="rm-btn rm-main">Start Redis</button></form><?php endif; ?>
            </div>
            <?php endif; ?>
        </div>
        <svg class="rm-art" viewBox="0 0 360 186" aria-hidden="true">
            <path class="w" d="M142 134h120"/><path class="cl" pathLength="1" d="M142 55h96"/><circle class="c slow" cx="146" cy="134" r="4" opacity="0"/><circle class="c run" cx="146" cy="55" r="4"/>
            <rect class="k" x="14" y="24" width="128" height="140" rx="8"/><path class="l" d="M14 46h128"/><circle class="m" cx="25" cy="35" r="2.5"/><circle class="m" cx="34" cy="35" r="2.5"/><text x="44" y="39">Your website</text>
            <rect class="b" x="26" y="58" width="104" height="38" rx="5" style="--i: 0"/><path class="h" d="M29 112h98M29 128h98M29 144h58"/>
            <rect class="k r" x="238" y="14" width="108" height="66" rx="8"/><g><rect class="b" x="248" y="24" width="26" height="19" rx="4" style="--i: 1"/><rect class="b x" x="279" y="24" width="26" height="19" rx="4" style="--i: 2"/><rect class="b" x="310" y="24" width="26" height="19" rx="4" style="--i: 3"/><rect class="b" x="248" y="50" width="26" height="19" rx="4" style="--i: 4"/><rect class="b" x="279" y="50" width="26" height="19" rx="4" style="--i: 5"/><rect class="b x" x="310" y="50" width="26" height="19" rx="4" style="--i: 6"/></g>
            <text class="ct" x="292" y="97" text-anchor="middle">Redis</text>
            <path class="k" d="M262 119v32c0 5 13 9 30 9s30-4 30-9v-32"/><ellipse class="k" cx="292" cy="119" rx="30" ry="9"/><path class="l" d="M262 135c0 5 13 9 30 9s30-4 30-9"/><text x="292" y="178" text-anchor="middle">Database</text>
        </svg>
    </div>

    <?php if ($s['installed']): ?>
    <div class="rm-cols">
        <?php if ($on && $rows): ?>
        <div class="rm-card">
            <h2>Connect a website</h2>
            <div class="rm-rows"><?php foreach ($rows as $k => $v): ?><div class="rm-row"><span><?= $e($k) ?></span><code><?= $e($v) ?></code><button type="button" class="rm-btn rm-copy" data-copy="<?= $e($v) ?>" aria-label="Copy <?= $e(strtolower($k)) ?>">Copy</button></div><?php endforeach; ?></div>
            <div class="rm-seg rm-tabs" role="tablist" aria-label="Example for"><i></i><?php foreach (array_keys($examples) as $i => $k): ?><button type="button" role="tab" id="rmTab<?= $i ?>" aria-controls="rmEx<?= $i ?>" aria-selected="<?= $i ? 'false' : 'true' ?>" <?= $i ? 'tabindex="-1"' : '' ?>><?= $e($k) ?></button><?php endforeach; ?></div>
            <div class="rm-panels"><?php foreach (array_values($examples) as $i => [$where, $code]): ?><div role="tabpanel" id="rmEx<?= $i ?>" aria-labelledby="rmTab<?= $i ?>" data-hint="<?= $e($where) ?>" <?= $i ? 'hidden' : '' ?>><div class="rm-code"><pre><?= $e($code) ?></pre><button type="button" class="rm-btn rm-copy" data-copy="<?= $e($code) ?>" aria-label="Copy the example">Copy</button></div></div><?php endforeach; ?></div>
            <p class="rm-hint" id="rmWhere"><?= $e(array_values($examples)[0][0]) ?></p>
        </div>
        <?php endif; ?>
        <form method="post" class="rm-card" id="rmSet" <?= $on ? 'data-ask="Save and restart?" data-why="Redis restarts and the cache is emptied. If you change how websites connect, they need the new details." data-yes="Save and restart"' : '' ?>>
            <h2>Settings</h2>
            <input type="hidden" name="do" value="change">
            <div class="rm-set">
                <div>
                    <span class="rm-label" id="rmHow">How websites connect</span>
                    <div class="rm-seg" role="radiogroup" aria-labelledby="rmHow"><i></i>
                        <label data-hint="Best choice. A file that only your account can open."><input type="radio" name="access" value="socket" <?= $socket ? 'checked' : '' ?>>Socket</label>
                        <label data-hint="For apps that cannot use a socket. Works on this server only."><input type="radio" name="access" value="port" <?= $socket ? '' : 'checked' ?>>Port and password</label>
                    </div>
                    <p class="rm-hint" id="rmHint" aria-live="polite"><?= $socket ? 'Best choice. A file that only your account can open.' : 'For apps that cannot use a socket. Works on this server only.' ?></p>
                </div>
                <div>
                    <label for="rmMemory">Memory limit</label>
                    <select id="rmMemory" name="memory">
                        <?php $sizes = array_filter(RedisService::MEMORY, fn($m) => $m <= $s['max_memory']); if (!in_array($s['memory'], $sizes, true)): ?><option value="" selected disabled><?= $e($s['memory']) ?> MB now</option><?php endif; ?>
                        <?php foreach ($sizes as $m): ?><option value="<?= $m ?>" <?= $m === $s['memory'] ? 'selected' : '' ?>><?= $m ?> MB</option><?php endforeach; ?>
                    </select>
                </div>
                <div class="rm-save"><button class="rm-btn" disabled>Save settings</button></div>
            </div>
        </form>
    </div>
    <?php endif; ?>
<?php endif; ?>
</div>

<dialog class="rm-box" id="rmBox" tabindex="-1" autofocus aria-labelledby="rmAsk">
    <h2 id="rmAsk"></h2><p id="rmWhy"></p>
    <div class="rm-act"><button type="button" class="rm-btn" id="rmNo">Cancel</button><button type="button" class="rm-btn rm-main" id="rmYes"></button></div>
</dialog>

<script>
(() => {
    const $ = (id) => document.getElementById(id), box = $('rmBox'), calm = matchMedia('(prefers-reduced-motion: reduce)'), spring = getComputedStyle(box).getPropertyValue('--spring');
    let form = null, from = null, busy = false;

    // The white mark behind the chosen one of a few.
    const place = (seg) => {
        const t = seg.querySelector('[aria-selected=true], label:has(:checked)'), m = seg.querySelector('i');
        if (!t) return;
        m.style.translate = `${t.offsetLeft}px ${t.offsetTop}px`; m.style.width = t.offsetWidth + 'px'; m.style.height = t.offsetHeight + 'px';
    };
    const settle = () => document.querySelectorAll('.rm-seg').forEach((seg) => { const m = seg.querySelector('i'); m.style.transition = 'none'; place(seg); m.offsetWidth; m.style.transition = ''; });
    const hint = (el, text) => { if (el.textContent === text) return; el.textContent = text; el.classList.remove('new'); el.offsetWidth; el.classList.add('new'); };

    const pick = (tab) => {
        const area = document.querySelector('.rm-panels'), before = area.offsetHeight;
        document.querySelectorAll('.rm-tabs [role=tab]').forEach((x) => { const on = x === tab; x.setAttribute('aria-selected', on); x.tabIndex = on ? 0 : -1; $(x.getAttribute('aria-controls')).hidden = !on; });
        place(tab.parentElement);
        hint($('rmWhere'), $(tab.getAttribute('aria-controls')).dataset.hint);
        if (!calm.matches && before !== area.offsetHeight) area.animate([{ height: before + 'px' }, { height: area.offsetHeight + 'px' }], { duration: 450, easing: spring || 'ease-out' });
    };

    // Does what the button says and shows the new state, without loading the whole page again.
    const send = async (f) => {
        if (busy) return;
        busy = true;
        const data = new FormData(f), b = f.querySelector('.rm-btn'), old = document.querySelector('.rm');
        old.classList.add('busy');
        old.querySelectorAll('.rm-btn').forEach((x) => { x.disabled = true; });
        b.textContent = { start: 'Starting', stop: 'Stopping', flush: 'Emptying', change: 'Saving' }[data.get('do')] || 'Please wait';
        try {
            const page = new DOMParser().parseFromString(await (await fetch(location.pathname, { method: 'POST', body: data })).text(), 'text/html').querySelector('.rm');
            if (!page) throw 0;
            old.replaceWith(document.adoptNode(page));
            settle();
            page.querySelector('.rm-note')?.scrollIntoView({ block: 'nearest', behavior: calm.matches ? 'auto' : 'smooth' });
        } catch { location.href = location.pathname; }
        busy = false;
    };

    const aim = () => {
        const b = from.getBoundingClientRect();
        box.style.setProperty('--ox', b.left + b.width / 2 - innerWidth / 2 + 'px');
        box.style.setProperty('--oy', Math.max(-innerHeight, Math.min(innerHeight, b.top + b.height / 2 - innerHeight / 2)) + 'px');
    };
    const shut = () => {
        if (!box.open || box.classList.contains('bye')) return;
        if (calm.matches) return box.close();
        aim();
        box.classList.add('bye');
        setTimeout(() => { box.classList.remove('bye'); box.close(); }, 190);
    };

    document.addEventListener('submit', (ev) => {
        const f = ev.target;
        if (!f.closest('.rm')) return;
        ev.preventDefault();
        if (!f.dataset.ask) return send(f);
        form = f; from = f.querySelector('.rm-btn');
        $('rmAsk').textContent = f.dataset.ask; $('rmWhy').textContent = f.dataset.why; $('rmYes').textContent = f.dataset.yes;
        aim();
        box.showModal();
        box.focus();
    });
    $('rmNo').addEventListener('click', shut);
    $('rmYes').addEventListener('click', () => { shut(); send(form); });
    box.addEventListener('cancel', (ev) => { ev.preventDefault(); shut(); });
    box.addEventListener('click', (ev) => { if (ev.target === box) shut(); });

    document.addEventListener('change', (ev) => {
        const f = ev.target.closest('#rmSet');
        if (!f) return;
        const seg = f.querySelector('.rm-seg'), l = seg.querySelector('label:has(:checked)');
        place(seg);
        hint($('rmHint'), l.dataset.hint);
        const memory = $('rmMemory');
        f.querySelector('.rm-btn').disabled = !memory.value || (seg.querySelector(':checked').defaultChecked && [...memory.options].find((o) => o.selected).defaultSelected);
    });
    document.addEventListener('keydown', (ev) => {
        const t = ev.target.closest?.('.rm-tabs [role=tab]'), d = { ArrowRight: 1, ArrowLeft: -1 }[ev.key];
        if (!t || !d) return;
        const all = [...t.parentElement.querySelectorAll('[role=tab]')], n = all[(all.indexOf(t) + d + all.length) % all.length];
        pick(n); n.focus();
    });
    document.addEventListener('click', async (ev) => {
        const t = ev.target.closest('.rm-tabs [role=tab]');
        if (t) return pick(t);
        const b = ev.target.closest('.rm [data-copy]');
        if (!b) return;
        try {
            await navigator.clipboard.writeText(b.dataset.copy);
            b.innerHTML = '<svg class="rm-tick" width="15" height="15" viewBox="0 0 16 16" fill="none" stroke="#1a7a49" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path pathLength="1" d="m3 8.5 3.5 3.5L13 4.5"/></svg>Copied';
        } catch { getSelection().selectAllChildren(b.previousElementSibling); b.textContent = 'Selected'; }
        setTimeout(() => { b.textContent = 'Copy'; }, 1800);
    });
    addEventListener('resize', settle);
    settle();
    document.fonts?.ready.then(settle);
})();
</script>
<?php
echo $cpanel->footer();
$cpanel->end();
