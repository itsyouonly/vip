<?php
// Instagram Login (OAuth) callback: exchanges the code for a long-lived token and saves it.
require __DIR__ . '/lib.php';
session_start();
function http_post($url, $data) { $ch = curl_init($url); curl_setopt_array($ch, [CURLOPT_POST => true, CURLOPT_POSTFIELDS => http_build_query($data), CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 30]); $r = curl_exec($ch); curl_close($ch); return json_decode($r, true); }
function http_get($url) { $ch = curl_init($url); curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 30]); $r = curl_exec($ch); curl_close($ch); return json_decode($r, true); }
$s = settings();
if (empty($_SESSION['ok'])) { http_response_code(403); exit('Please log in to the dashboard first.'); }
if (empty($_GET['state']) || empty($_SESSION['oauth_state']) || !hash_equals($_SESSION['oauth_state'], $_GET['state'])) { $_SESSION['flash'] = 'Instagram connection failed: invalid state. Please try again.'; header('Location: ./'); exit; }
unset($_SESSION['oauth_state']);
if (!empty($_GET['error'])) { $_SESSION['flash'] = 'Instagram connection cancelled: ' . htmlspecialchars($_GET['error_description'] ?? $_GET['error']); header('Location: ./'); exit; }
$code = preg_replace('/#_$/', '', $_GET['code'] ?? '');
$short = http_post('https://api.instagram.com/oauth/access_token', ['client_id' => $s['app_id'] ?? '', 'client_secret' => $s['app_secret'] ?? '', 'grant_type' => 'authorization_code', 'redirect_uri' => PUBLIC_URL . '/callback.php', 'code' => $code]);
if (empty($short['access_token'])) { $_SESSION['flash'] = 'Instagram connection failed: ' . htmlspecialchars(json_encode($short)); logline('oauth: code exchange failed'); header('Location: ./'); exit; }
$long = http_get('https://graph.instagram.com/access_token?' . http_build_query(['grant_type' => 'ig_exchange_token', 'client_secret' => $s['app_secret'], 'access_token' => $short['access_token']]));
$s['token'] = $long['access_token'] ?? $short['access_token'];
$s['api_host'] = 'graph.instagram.com'; $s['refreshed_at'] = time(); unset($s['ig_user_id'], $s['username']);
save_settings($s);
try { ig_user_id(); $s = settings(); $_SESSION['flash'] = 'Connected to Instagram @' . htmlspecialchars($s['username'] ?? '') . '. Auto posting is on.'; logline('oauth: connected @' . ($s['username'] ?? '')); }
catch (Exception $e) { $_SESSION['flash'] = 'Token saved, but the account check failed: ' . htmlspecialchars($e->getMessage()); }
header('Location: ./'); exit;
