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
echo $cpanel->header('Redis Manager');
?>
<style>
.rm { --ink: #1d2730; --soft: #5f6b76; --line: #dfe4e8; --blue: #1f6fb8; --tint: #eef5fb; max-width: 1040px; color: var(--ink); }
.rm-top { display: grid; grid-template-columns: minmax(0, 1fr) 260px; gap: 32px; align-items: center; margin-bottom: 20px; padding: 20px 28px; border-radius: 12px; background: var(--tint); }
.rm-top h2 { display: flex; align-items: center; gap: 10px; margin: 0 0 6px; font-size: 21px; }
.rm-top h2::before { content: ""; flex: none; width: 10px; height: 10px; border-radius: 50%; background: #93a1ad; }
.rm-top h2[data-on]::before { background: #2e8540; }
.rm-top p { margin: 0; max-width: 56ch; font-size: 16px; line-height: 1.55; }
.rm-top svg { display: block; width: 100%; height: auto; }
.rm-act { display: flex; flex-wrap: wrap; gap: 8px; margin-top: 16px; }
.rm-act form { margin: 0; }
.rm-btn { display: inline-flex; align-items: center; justify-content: center; min-height: 38px; padding: 0 16px; border: 1px solid #c5d0d9; border-radius: 8px; background: #fff; color: var(--ink); font-size: 15px; font-weight: 600; line-height: 1.2; cursor: pointer; transition: background-color .15s, border-color .15s, color .15s; }
.rm-btn:hover { border-color: var(--blue); color: var(--blue); }
.rm-btn.rm-main { border-color: var(--blue); background: var(--blue); color: #fff; }
.rm-btn.rm-main:hover { background: #185a96; color: #fff; }
.rm-btn:disabled { opacity: .6; cursor: default; }
.rm :is(button, select, input):focus-visible { outline: 3px solid #9cc6ea; outline-offset: 1px; }
.rm-note { margin-bottom: 16px; padding: 12px 16px; border-radius: 8px; background: #e8f4ea; color: #1e5a2b; font-size: 15px; }
.rm-note[role=alert] { background: #fcebea; color: #8f2622; }
.rm-cols { display: grid; grid-template-columns: minmax(0, 1.35fr) minmax(0, 1fr); gap: 20px; align-items: start; }
.rm-cols > :only-child { grid-column: 1 / -1; max-width: 560px; }
.rm-card { padding: 20px 24px 24px; border: 1px solid var(--line); border-radius: 12px; background: #fff; }
.rm-card h2 { margin: 0 0 14px; font-size: 19px; }
.rm-row { display: grid; grid-template-columns: 84px minmax(0, 1fr) auto; gap: 12px; align-items: center; padding: 9px 0; border-top: 1px solid var(--line); font-size: 15px; }
.rm-row span { color: var(--soft); }
.rm-row code, .rm pre { background: none; border: 0; padding: 0; color: var(--ink); font-size: 14px; overflow-wrap: anywhere; white-space: pre-wrap; }
.rm-copy { min-height: 32px; padding: 0 12px; font-size: 14px; }
.rm-tabs { display: flex; flex-wrap: wrap; gap: 4px; margin: 18px 0 10px; }
.rm-tabs button { min-height: 34px; padding: 0 12px; border: 0; border-radius: 8px; background: none; color: var(--soft); font-size: 15px; font-weight: 600; cursor: pointer; transition: background-color .15s, color .15s; }
.rm-tabs button:hover { color: var(--ink); }
.rm-tabs [aria-selected=true] { background: var(--tint); color: var(--blue); }
.rm-code { display: flex; align-items: flex-start; gap: 12px; padding: 14px 16px; border-radius: 8px; background: #f5f8fa; }
.rm-code pre { flex: 1; min-width: 0; margin: 0; line-height: 1.6; }
.rm-small { margin: 12px 0 0; font-size: 14px; color: var(--soft); }
.rm-pick { display: grid; grid-template-columns: auto minmax(0, 1fr); gap: 2px 10px; margin: 0 0 8px; padding: 12px 14px; border: 1px solid var(--line); border-radius: 8px; font-weight: 400; cursor: pointer; transition: border-color .15s, background-color .15s; }
.rm-pick:has(:checked) { border-color: var(--blue); background: var(--tint); }
.rm-pick input { margin: 4px 0 0; }
.rm-pick small { grid-column: 2; font-size: 14px; line-height: 1.45; color: var(--soft); }
.rm-card label[for] { display: block; margin: 16px 0 6px; font-size: 15px; font-weight: 600; }
.rm-card select { display: block; width: 100%; height: 42px; padding: 0 12px; border: 1px solid #c5d0d9; border-radius: 8px; background: #fff; font-size: 15px; }
.rm [hidden] { display: none !important; }
@media (prefers-reduced-motion: no-preference) {
    .rm-top[data-on] .rm-dot { animation: rm-go 2.4s ease-in-out 3; }
    .rm-code { animation: rm-up .2s ease-out; }
    .rm-note { animation: rm-up .25s ease-out; }
}
@keyframes rm-go { from { transform: translateX(0); opacity: 0; } 20%, 80% { opacity: 1; } to { transform: translateX(44px); opacity: 0; } }
@keyframes rm-up { from { opacity: 0; transform: translateY(5px); } }
@media (max-width: 860px) { .rm-cols { grid-template-columns: minmax(0, 1fr); } }
@media (max-width: 760px) { .rm-top { grid-template-columns: minmax(0, 1fr); padding: 20px; } .rm-top svg { display: none; } .rm-card { padding: 18px 16px; } .rm-row { grid-template-columns: 68px minmax(0, 1fr) auto; } }
</style>
<div class="rm">
<?php if ($error): ?><div class="rm-note" role="alert"><?= $e($error) ?></div><?php endif; ?>
<?php if ($done): ?><div class="rm-note" role="status"><?= $e($done) ?></div><?php endif; ?>
<?php if ($s): $on = $s['running']; ?>
    <div class="rm-top" <?= $on ? 'data-on' : '' ?>>
        <div>
            <h2 <?= $on ? 'data-on' : '' ?>><?= !$s['installed'] ? 'Redis is not installed yet' : ($on ? 'Redis is running' : 'Redis is off') ?></h2>
            <?php if (!$s['installed']): ?><p>Ask your hosting provider to install Redis on this server. After that you can start your own here.</p>
            <?php elseif ($on): ?><p><?php if ($s['used'] !== null): ?>It uses <?= $e(preg_replace('/([KMG])$/', ' $1B', $s['used'])) ?> of <?= $e($s['memory']) ?> MB and holds <?= number_format((int)$s['keys']) ?> saved <?= (int)$s['keys'] === 1 ? 'item' : 'items' ?>.<?php else: ?>It is still starting. Load this page again in a moment.<?php endif; ?></p>
            <?php else: ?><p>Redis keeps results in memory, so websites do not have to ask the database each time. Yours is private to this account.</p><?php endif; ?>
            <?php if ($s['installed']): ?>
            <div class="rm-act">
                <?php if ($on): ?>
                <form method="post" data-ask="Empty the cache? Websites fill it again by themselves."><input type="hidden" name="do" value="flush"><button class="rm-btn">Empty the cache</button></form>
                <form method="post" data-ask="Stop Redis? Websites that use it may become slow or show an error."><input type="hidden" name="do" value="stop"><button class="rm-btn">Stop</button></form>
                <?php else: ?><form method="post"><input type="hidden" name="do" value="start"><button class="rm-btn rm-main">Start Redis</button></form><?php endif; ?>
            </div>
            <?php endif; ?>
        </div>
        <svg viewBox="0 0 260 116" fill="none" aria-hidden="true">
            <rect x="1" y="18" width="104" height="80" rx="8" fill="#fff" stroke="#8fa3b5" stroke-width="1.5"/><path d="M1 38h104" stroke="#8fa3b5" stroke-width="1.5"/><circle cx="12" cy="28" r="2.5" fill="#c3cfd9"/><circle cx="21" cy="28" r="2.5" fill="#c3cfd9"/>
            <rect x="13" y="50" width="34" height="34" rx="4" fill="#dcebf7"/><path d="M58 53h34M58 66h34M58 79h20" stroke="#d5dfe8" stroke-width="5" stroke-linecap="round"/>
            <path d="M113 58h46" stroke="#1f6fb8" stroke-width="2" stroke-linecap="round" stroke-dasharray="1 6"/><circle class="rm-dot" cx="114" cy="58" r="4" fill="#1f6fb8"/>
            <rect x="168" y="14" width="90" height="88" rx="8" fill="#fff" stroke="#8fa3b5" stroke-width="1.5"/>
            <g fill="#dcebf7"><rect x="178" y="24" width="32" height="18" rx="4"/><rect x="216" y="24" width="32" height="18" rx="4"/><rect x="178" y="49" width="32" height="18" rx="4"/><rect x="216" y="74" width="32" height="18" rx="4"/></g><rect x="216" y="49" width="32" height="18" rx="4" fill="#1f6fb8"/><rect x="178.75" y="74.75" width="30.5" height="16.5" rx="3.5" stroke="#c3cfd9" stroke-width="1.5" stroke-dasharray="3 3"/>
        </svg>
    </div>
    <?php if ($s['installed']): ?>
    <div class="rm-cols">
        <?php if ($on && $rows): ?>
        <div class="rm-card">
            <h2>Connect a website</h2>
            <?php foreach ($rows as $k => $v): ?><div class="rm-row"><span><?= $e($k) ?></span><code><?= $e($v) ?></code><button type="button" class="rm-btn rm-copy" data-copy="<?= $e($v) ?>" aria-label="Copy <?= $e(strtolower($k)) ?>">Copy</button></div><?php endforeach; ?>
            <div class="rm-tabs" role="tablist" aria-label="Example for"><?php foreach (array_keys($examples) as $i => $k): ?><button type="button" role="tab" id="rmTab<?= $i ?>" aria-controls="rmEx<?= $i ?>" aria-selected="<?= $i ? 'false' : 'true' ?>" <?= $i ? 'tabindex="-1"' : '' ?>><?= $e($k) ?></button><?php endforeach; ?></div>
            <?php foreach (array_values($examples) as $i => [$where, $code]): ?><div role="tabpanel" id="rmEx<?= $i ?>" aria-labelledby="rmTab<?= $i ?>" <?= $i ? 'hidden' : '' ?>><div class="rm-code"><pre><?= $e($code) ?></pre><button type="button" class="rm-btn rm-copy" data-copy="<?= $e($code) ?>" aria-label="Copy the example">Copy</button></div><p class="rm-small"><?= $e($where) ?></p></div><?php endforeach; ?>
        </div>
        <?php endif; ?>
        <form method="post" class="rm-card" data-ask="<?= $on ? 'Redis restarts and the cache is emptied. If you change how websites connect, they need the new details.' : '' ?>">
            <h2>Settings</h2>
            <input type="hidden" name="do" value="change">
            <label class="rm-pick"><input type="radio" name="access" value="socket" <?= $socket ? 'checked' : '' ?>><strong>Socket, recommended</strong><small>A file only your account can open. Nothing listens on the network.</small></label>
            <label class="rm-pick"><input type="radio" name="access" value="port" <?= $socket ? '' : 'checked' ?>><strong>Port with a password</strong><small>For apps that cannot use a socket. Only reachable on this server.</small></label>
            <label for="rmMemory">Memory limit</label>
            <select id="rmMemory" name="memory">
                <?php $sizes = array_filter(RedisService::MEMORY, fn($m) => $m <= $s['max_memory']); if (!in_array($s['memory'], $sizes, true)): ?><option value="" selected disabled><?= $e($s['memory']) ?> MB now</option><?php endif; ?>
                <?php foreach ($sizes as $m): ?><option value="<?= $m ?>" <?= $m === $s['memory'] ? 'selected' : '' ?>><?= $m ?> MB</option><?php endforeach; ?>
            </select>
            <div class="rm-act"><button class="rm-btn">Save settings</button></div>
        </form>
    </div>
    <?php endif; ?>
<?php endif; ?>
</div>
<script>
(() => {
    document.addEventListener('submit', (ev) => {
        const ask = ev.target.dataset.ask;
        if (ask && !confirm(ask)) return ev.preventDefault();
        const b = ev.target.querySelector('button');
        if (b) { b.disabled = true; b.textContent = 'Please wait'; }
    });
    document.addEventListener('click', async (ev) => {
        const b = ev.target.closest('[data-copy]');
        if (!b) return;
        try { await navigator.clipboard.writeText(b.dataset.copy); b.textContent = 'Copied'; }
        catch { getSelection().selectAllChildren(b.previousElementSibling); b.textContent = 'Selected'; }
        setTimeout(() => { b.textContent = 'Copy'; }, 1800);
    });
    const tabs = [...document.querySelectorAll('.rm-tabs [role=tab]')];
    const pick = (t) => tabs.forEach((x) => { const on = x === t; x.setAttribute('aria-selected', on); x.tabIndex = on ? 0 : -1; document.getElementById(x.getAttribute('aria-controls')).hidden = !on; });
    tabs.forEach((t, i) => {
        t.addEventListener('click', () => pick(t));
        t.addEventListener('keydown', (ev) => { const d = { ArrowRight: 1, ArrowLeft: -1 }[ev.key]; if (d) { const n = tabs[(i + d + tabs.length) % tabs.length]; pick(n); n.focus(); } });
    });
})();
</script>
<?php
echo $cpanel->footer();
$cpanel->end();
