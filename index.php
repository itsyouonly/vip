<?php
require __DIR__ . '/lib.php';
session_start();
$s = settings();
$msg = $_SESSION['flash'] ?? ''; unset($_SESSION['flash']);
if (empty($_SESSION['csrf'])) $_SESSION['csrf'] = bin2hex(random_bytes(16));
$csrf_ok = isset($_POST['csrf']) && hash_equals($_SESSION['csrf'], $_POST['csrf']);

// First run: set the dashboard password
if (empty($s['pass_hash'])) {
    if ($_SERVER['REQUEST_METHOD'] === 'POST' && $csrf_ok && strlen($_POST['new_pass'] ?? '') >= 8) {
        $s['pass_hash'] = password_hash($_POST['new_pass'], PASSWORD_DEFAULT); save_settings($s);
        $_SESSION['ok'] = true; header('Location: ./'); exit;
    }
    $page = 'setup';
} elseif (empty($_SESSION['ok'])) {
    if ($_SERVER['REQUEST_METHOD'] === 'POST' && $csrf_ok && password_verify($_POST['pass'] ?? '', $s['pass_hash'])) {
        session_regenerate_id(true); $_SESSION['ok'] = true; header('Location: ./'); exit;
    }
    if ($_SERVER['REQUEST_METHOD'] === 'POST') { sleep(2); $msg = 'Wrong password.'; }
    $page = 'login';
} else {
    $page = 'dash';
    if ($_SERVER['REQUEST_METHOD'] === 'POST' && $csrf_ok) {
        $a = $_POST['action'] ?? '';
        if ($a === 'connect') {
            if (empty($s['app_id']) || empty($s['app_secret'])) { $msg = 'First save your Instagram App ID and App Secret below.'; }
            else { $_SESSION['oauth_state'] = bin2hex(random_bytes(16));
              header('Location: https://www.instagram.com/oauth/authorize?' . http_build_query(['client_id' => $s['app_id'], 'redirect_uri' => PUBLIC_URL . '/callback.php', 'response_type' => 'code', 'scope' => 'instagram_business_basic,instagram_business_content_publish', 'state' => $_SESSION['oauth_state']])); exit; }
        } elseif ($a === 'app') {
            if (trim($_POST['app_id'] ?? '') !== '') $s['app_id'] = trim($_POST['app_id']);
            if (trim($_POST['app_secret'] ?? '') !== '') $s['app_secret'] = trim($_POST['app_secret']);
            save_settings($s); $msg = 'App details saved. Now press Connect with Instagram.';
        } elseif ($a === 'save') {
            if (trim($_POST['token'] ?? '') !== '') { $s['token'] = trim($_POST['token']); $s['refreshed_at'] = time(); unset($s['ig_user_id'], $s['username']); }
            $s['api_host'] = in_array($_POST['api_host'] ?? '', ['graph.instagram.com', 'graph.facebook.com']) ? $_POST['api_host'] : 'graph.instagram.com';
            if (trim($_POST['ig_user_id'] ?? '') !== '') $s['ig_user_id'] = trim($_POST['ig_user_id']);
            $s['paused'] = !empty($_POST['paused']);
            save_settings($s); $msg = 'Settings saved.';
        } elseif ($a === 'test') {
            try { $id = ig_user_id(); $s = settings(); $msg = 'Connected to Instagram account @' . htmlspecialchars($s['username'] ?? $id) . '.'; }
            catch (Exception $e) { $msg = 'Connection failed: ' . htmlspecialchars($e->getMessage()); }
        } elseif ($a === 'post_today') {
            $msg = 'Result: ' . htmlspecialchars(run_for_date(date('Y-m-d')));
        } elseif ($a === 'logout') { session_destroy(); header('Location: ./'); exit; }
        $s = settings();
    }
}
$sch = $page === 'dash' ? schedule() : [];
$st = $page === 'dash' ? state() : [];
$h = fn($x) => htmlspecialchars((string)$x, ENT_QUOTES);
?><!DOCTYPE html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<title>vippromedia Auto Post</title>
<style>
body{margin:0;font-family:Inter,system-ui,-apple-system,Segoe UI,Arial,sans-serif;background:#f7f6f2;color:#111}
header{background:#111;color:#fff;padding:18px 24px;display:flex;justify-content:space-between;align-items:center}
header b{font-size:20px} header span{color:#FF6A00}
main{max-width:1000px;margin:0 auto;padding:24px}
.card{background:#fff;border:1px solid #e6e4de;padding:20px;margin-bottom:20px}
h2{margin:0 0 14px;font-size:18px}
label{display:block;font-size:13px;color:#74736d;margin:12px 0 4px}
input[type=text],input[type=password],select{width:100%;box-sizing:border-box;padding:10px;border:1px solid #ccc;font-size:14px}
button{background:#FF6A00;color:#fff;border:0;padding:10px 18px;font-weight:600;cursor:pointer;margin-top:14px;margin-right:8px}
button.sec{background:#111}
.msg{background:#fff3ea;border-left:4px solid #FF6A00;padding:12px 16px;margin-bottom:20px}
table{width:100%;border-collapse:collapse;font-size:14px} td,th{padding:8px;border-bottom:1px solid #eee;text-align:left;vertical-align:top}
.ok{color:#17713f;font-weight:600} .bad{color:#b3261e;font-weight:600}
img.th{width:60px;height:75px;object-fit:cover;border:1px solid #ddd}
pre{background:#111;color:#ddd;padding:12px;max-height:260px;overflow:auto;font-size:12px}
.grid{display:grid;grid-template-columns:repeat(4,1fr);gap:12px} .stat{background:#fff;border:1px solid #e6e4de;padding:14px} .stat b{font-size:26px;display:block}
</style></head><body>
<header><b>vippro<span>media</span> · Auto Post</b><?php if ($page === 'dash'): ?><form method="post" style="margin:0"><input type="hidden" name="csrf" value="<?= $h($_SESSION['csrf']) ?>"><button class="sec" name="action" value="logout" style="margin:0">Log out</button></form><?php endif ?></header>
<main>
<?php if ($msg): ?><div class="msg"><?= $msg ?></div><?php endif ?>
<?php if ($page === 'setup'): ?>
<div class="card"><h2>Set a dashboard password</h2><p>Choose a password (at least 8 characters) to protect this page.</p>
<form method="post"><input type="hidden" name="csrf" value="<?= $h($_SESSION['csrf']) ?>"><label>New password</label><input type="password" name="new_pass" minlength="8" required><button>Save password</button></form></div>
<?php elseif ($page === 'login'): ?>
<div class="card"><h2>Log in</h2><form method="post"><input type="hidden" name="csrf" value="<?= $h($_SESSION['csrf']) ?>"><label>Password</label><input type="password" name="pass" required><button>Log in</button></form></div>
<?php else:
$today = date('Y-m-d'); $posted = count($st['posted'] ?? []); $left = count(array_filter(array_keys($sch), fn($d) => $d >= $today && empty($st['posted'][$d])));
?>
<div class="grid">
<div class="stat"><b><?= count($sch) ?></b>posts scheduled</div>
<div class="stat"><b><?= $posted ?></b>posted</div>
<div class="stat"><b><?= $left ?></b>still to post</div>
<div class="stat"><b><?= empty($s['token']) ? '<span class="bad">No</span>' : (!empty($s['paused']) ? '<span class="bad">Paused</span>' : '<span class="ok">On</span>') ?></b>auto posting (daily 7 PM IST)</div>
</div><br>
<div class="card"><h2>Connect Instagram</h2>
<p>Account: <?= !empty($s['username']) ? '<span class="ok">@' . $h($s['username']) . '</span>' : '<span class="bad">not connected</span>' ?></p>
<form method="post" style="display:inline"><input type="hidden" name="csrf" value="<?= $h($_SESSION['csrf']) ?>"><button name="action" value="connect" style="font-size:16px;padding:14px 22px">Connect with Instagram</button></form>
<details style="margin-top:16px"<?= empty($s['app_id']) ? ' open' : '' ?>><summary>Instagram app settings (one time)</summary>
<p style="font-size:13px;color:#74736d">From developers.facebook.com → your app → Instagram → API setup with Instagram login. Add this redirect URL there: <b><?= $h(PUBLIC_URL) ?>/callback.php</b></p>
<form method="post"><input type="hidden" name="csrf" value="<?= $h($_SESSION['csrf']) ?>">
<label>Instagram App ID</label><input type="text" name="app_id" value="<?= $h($s['app_id'] ?? '') ?>">
<label>Instagram App Secret <?= !empty($s['app_secret']) ? '(saved — leave empty to keep it)' : '' ?></label><input type="password" name="app_secret" autocomplete="off">
<button name="action" value="app">Save app details</button></form></details></div>
<div class="card"><h2>Advanced: paste a token manually</h2>
<p>Account: <?= !empty($s['username']) ? '@' . $h($s['username']) : (!empty($s['token']) ? 'token saved, press Test connection' : '<span class="bad">not connected</span>') ?></p>
<form method="post"><input type="hidden" name="csrf" value="<?= $h($_SESSION['csrf']) ?>">
<label>Access token <?= !empty($s['token']) ? '(saved — leave empty to keep it)' : '' ?></label><input type="password" name="token" autocomplete="off" placeholder="Paste your Instagram access token">
<label>API type</label><select name="api_host">
<option value="graph.instagram.com" <?= ($s['api_host'] ?? '') !== 'graph.facebook.com' ? 'selected' : '' ?>>Instagram API with Instagram Login (graph.instagram.com)</option>
<option value="graph.facebook.com" <?= ($s['api_host'] ?? '') === 'graph.facebook.com' ? 'selected' : '' ?>>Instagram API with Facebook Login (graph.facebook.com)</option></select>
<label>Instagram account ID (only needed for Facebook Login)</label><input type="text" name="ig_user_id" value="<?= $h($s['ig_user_id'] ?? '') ?>">
<label><input type="checkbox" name="paused" <?= !empty($s['paused']) ? 'checked' : '' ?>> Pause auto posting</label>
<button name="action" value="save">Save</button><button class="sec" name="action" value="test">Test connection</button>
<button class="sec" name="action" value="post_today" onclick="return confirm('Post today\'s item to Instagram now?')">Post today's item now</button>
</form></div>
<div class="card"><h2>Next 14 days</h2><table><tr><th></th><th>Date</th><th>Type</th><th>Caption</th><th>Status</th></tr>
<?php foreach ($sch as $d => $e): if ($d < $today) continue; if (($i = ($i ?? 0) + 1) > 14) break;
$thumb = $e['type'] === 'reel' ? $e['cover'] : $e['files'][0]; ?>
<tr><td><img class="th" src="media/<?= $h(rawurlencode($thumb)) ?>"></td><td><?= $h(date('D, d M Y', strtotime($d))) ?></td><td><?= $h($e['type']) ?></td><td><?= $h(mb_strimwidth(strtok($e['caption'], "\n"), 0, 70, '…')) ?></td>
<td><?= !empty($st['posted'][$d]) ? '<span class="ok">Posted</span>' : (!empty($st['failed'][$d]) ? '<span class="bad">Failed ×' . (int)$st['failed'][$d] . '</span>' : 'Waiting') ?></td></tr>
<?php endforeach ?></table></div>
<div class="card"><h2>Log</h2><pre><?= $h(implode('', array_slice(@file(DATA . '/log.txt') ?: ['No activity yet.'], -40))) ?></pre></div>
<?php endif ?>
</main></body></html>
