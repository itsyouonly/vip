<?php
date_default_timezone_set('Asia/Kolkata');
define('BASE', __DIR__);
define('DATA', __DIR__ . '/data');
define('PUBLIC_URL', 'https://autopost.vippromedia.com');
define('POST_HOUR', 19);

function settings() { $f = DATA . '/settings.json'; return is_file($f) ? json_decode(file_get_contents($f), true) : []; }
function save_settings($s) { file_put_contents(DATA . '/settings.json', json_encode($s, JSON_PRETTY_PRINT), LOCK_EX); }
function schedule() { return json_decode(file_get_contents(BASE . '/schedule.json'), true); }
function state() { $f = DATA . '/state.json'; return is_file($f) ? json_decode(file_get_contents($f), true) : ['posted' => []]; }
function save_state($s) { file_put_contents(DATA . '/state.json', json_encode($s, JSON_PRETTY_PRINT), LOCK_EX); }
function logline($m) { file_put_contents(DATA . '/log.txt', date('Y-m-d H:i:s') . '  ' . $m . "\n", FILE_APPEND | LOCK_EX); }

function api($method, $path, $params = []) {
    $s = settings();
    $host = $s['api_host'] ?? 'graph.instagram.com';
    $params['access_token'] = $s['token'] ?? '';
    $url = "https://$host/v21.0/" . ltrim($path, '/');
    $ch = curl_init();
    if ($method === 'GET') { $url .= '?' . http_build_query($params); }
    else { curl_setopt($ch, CURLOPT_POST, true); curl_setopt($ch, CURLOPT_POSTFIELDS, http_build_query($params)); }
    curl_setopt_array($ch, [CURLOPT_URL => $url, CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 60]);
    $res = curl_exec($ch); $err = curl_error($ch); curl_close($ch);
    if ($res === false) throw new Exception("Network error: $err");
    $j = json_decode($res, true);
    if (isset($j['error'])) throw new Exception('API: ' . ($j['error']['message'] ?? $res));
    return $j;
}

function ig_user_id() {
    $s = settings();
    if (!empty($s['ig_user_id'])) return $s['ig_user_id'];
    $me = api('GET', 'me', ['fields' => 'user_id,username']);
    $s['ig_user_id'] = $me['user_id'] ?? $me['id']; $s['username'] = $me['username'] ?? '';
    save_settings($s); return $s['ig_user_id'];
}

function wait_ready($id, $max = 60) {
    for ($i = 0; $i < $max; $i++) {
        $st = api('GET', $id, ['fields' => 'status_code']);
        $c = $st['status_code'] ?? 'FINISHED';
        if ($c === 'FINISHED') return;
        if ($c === 'ERROR' || $c === 'EXPIRED') throw new Exception("Media processing failed ($c)");
        sleep(10);
    }
    throw new Exception('Media processing timed out');
}

function media_url($f) { return PUBLIC_URL . '/media/' . rawurlencode($f); }

function publish_entry($e) {
    $uid = ig_user_id();
    $caption = $e['caption'];
    if ($e['type'] === 'reel') {
        $c = api('POST', "$uid/media", ['media_type' => 'REELS', 'video_url' => media_url($e['files'][0]), 'cover_url' => media_url($e['cover']), 'caption' => $caption, 'share_to_feed' => 'true']);
        wait_ready($c['id'], 90);
    } elseif ($e['type'] === 'carousel') {
        $kids = [];
        foreach ($e['files'] as $f) { $k = api('POST', "$uid/media", ['image_url' => media_url($f), 'is_carousel_item' => 'true']); wait_ready($k['id'], 20); $kids[] = $k['id']; }
        $c = api('POST', "$uid/media", ['media_type' => 'CAROUSEL', 'children' => implode(',', $kids), 'caption' => $caption]);
        wait_ready($c['id'], 30);
    } else {
        $c = api('POST', "$uid/media", ['image_url' => media_url($e['files'][0]), 'caption' => $caption]);
        wait_ready($c['id'], 20);
    }
    $p = api('POST', "$uid/media_publish", ['creation_id' => $c['id']]);
    return $p['id'];
}

function run_for_date($date, $force = false) {
    $sch = schedule(); $st = state();
    if (!isset($sch[$date])) { logline("$date: nothing scheduled"); return 'nothing scheduled'; }
    if (!empty($st['posted'][$date]) && !$force) return 'already posted';
    if (empty(settings()['token'])) { logline("$date: no access token saved"); return 'no token'; }
    try {
        $id = publish_entry($sch[$date]);
        $st['posted'][$date] = ['media_id' => $id, 'at' => date('c')]; unset($st['failed'][$date]); save_state($st);
        logline("$date: posted ({$sch[$date]['type']}) media id $id"); return "posted $id";
    } catch (Exception $ex) {
        $st['failed'][$date] = ($st['failed'][$date] ?? 0) + 1; save_state($st);
        logline("$date: FAILED - " . $ex->getMessage()); return 'failed: ' . $ex->getMessage();
    }
}

function refresh_token_if_needed() {
    $s = settings();
    if (empty($s['token']) || ($s['api_host'] ?? 'graph.instagram.com') !== 'graph.instagram.com') return;
    if (!empty($s['refreshed_at']) && time() - $s['refreshed_at'] < 7 * 86400) return;
    $ch = curl_init('https://graph.instagram.com/refresh_access_token?' . http_build_query(['grant_type' => 'ig_refresh_token', 'access_token' => $s['token']]));
    curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 30]);
    $j = json_decode(curl_exec($ch), true); curl_close($ch);
    if (!empty($j['access_token'])) { $s['token'] = $j['access_token']; $s['refreshed_at'] = time(); save_settings($s); logline('token refreshed'); }
    else logline('token refresh failed: ' . json_encode($j));
}
