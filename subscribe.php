<?php
// Newsletter subscription.
//   POST (from the footer form): saves the subscriber to the "WAAI Subscribers" Google Sheet and sends a welcome email.
//   GET ?unsubscribe=<email>&t=<token>&lang=uk|en (link in every email): marks the subscriber as unsubscribed.
// If the sheet is not set up or does not answer, the WAAI team gets the details by email so nobody is lost.

require __DIR__ . '/inc/mail.php';
require __DIR__ . '/inc/assess.php'; // config, json_out, clip, rate_limit
require __DIR__ . '/inc/report_email.php'; // h()

const SITE = 'https://wisely-applied-ai.com';
const CONSENT_VERSION = 'footer form v1 (2026-12)';

function sub_token(string $email): string {
  $cfg = assess_config();
  $key = ($cfg['subscribe_sheet_url'] ?? '') . '|' . ($cfg['anthropic_key'] ?? '') . '|' . __DIR__;
  return substr(hash_hmac('sha256', strtolower($email), $key), 0, 32);
}

function unsub_url(string $email, string $lang): string {
  return SITE . '/subscribe.php?unsubscribe=' . rawurlencode($email) . '&t=' . sub_token($email) . '&lang=' . $lang;
}

// Sends one action to the Apps Script web app; true only when the sheet confirms.
function to_sheet(array $data): bool {
  $url = assess_config()['subscribe_sheet_url'] ?? '';
  if ($url === '') return false;
  $ch = curl_init($url);
  curl_setopt_array($ch, [
    CURLOPT_POST => true, CURLOPT_RETURNTRANSFER => true, CURLOPT_FOLLOWLOCATION => true, CURLOPT_TIMEOUT => 15,
    CURLOPT_HTTPHEADER => ['content-type: application/json'],
    CURLOPT_POSTFIELDS => json_encode($data, JSON_UNESCAPED_UNICODE),
  ]);
  $res = curl_exec($ch);
  $info = curl_getinfo($ch, CURLINFO_HTTP_CODE) . ' ' . curl_error($ch);
  curl_close($ch);
  $j = json_decode((string)$res, true);
  if (is_array($j) && !empty($j['ok'])) return true;
  $GLOBALS['sheet_err'] = trim($info . ' ' . mb_substr((string)$res, 0, 300));
  error_log('WAAI subscribe: sheet did not confirm: ' . $GLOBALS['sheet_err']);
  return false;
}

function tell_team(string $subject, string $body, string $replyTo) {
  $subject = '=?UTF-8?B?' . base64_encode($subject) . '?=';
  if (!mx_send(ASSESS_TEAM, $subject, $body, $replyTo)) {
    @local_send(FROM, $subject, '[Not delivered to ' . ASSESS_TEAM . ': ' . $GLOBALS['smtp_err'] . "]\n\n" . $body, '', $replyTo);
  }
}

// ---------- Health check: /subscribe.php?check=1 shows whether the site can reach the sheet ----------
if ($_SERVER['REQUEST_METHOD'] === 'GET' && isset($_GET['check'])) {
  rate_limit('sub_check', 20);
  $url = assess_config()['subscribe_sheet_url'] ?? '';
  $out = ['sheet_url_set' => $url !== '', 'config_keys' => array_keys(assess_config())];
  if ($url !== '') {
    $ch = curl_init($url);
    curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_FOLLOWLOCATION => true, CURLOPT_TIMEOUT => 15]);
    $res = curl_exec($ch);
    $out['http'] = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $out['curl_error'] = curl_error($ch);
    $out['reply'] = mb_substr((string)$res, 0, 200);
    curl_close($ch);
  }
  json_out(200, $out);
}

// ---------- Unsubscribe link ----------
if ($_SERVER['REQUEST_METHOD'] === 'GET') {
  $uk = ($_GET['lang'] ?? '') === 'uk';
  $email = clip($_GET['unsubscribe'] ?? '', 200);
  $ok = filter_var($email, FILTER_VALIDATE_EMAIL) && hash_equals(sub_token($email), (string)($_GET['t'] ?? ''));
  if ($ok && !to_sheet(['action' => 'unsubscribe', 'email' => $email])) {
    tell_team("WAAI: unsubscribe request — $email", "Please mark this subscriber as unsubscribed in the WAAI Subscribers sheet:\n$email\n\n(The sheet did not answer, so this came by email.)\n", $email);
  }
  header('Content-Type: text/html; charset=utf-8');
  $title = $ok ? ($uk ? 'Вас відписано' : 'You are unsubscribed') : ($uk ? 'Посилання не працює' : 'This link does not work');
  $text = $ok
    ? ($uk ? 'Ми більше не надсилатимемо листів на ' . h($email) . '. Якщо це помилка, підпишіться знову на сайті.' : 'We will not send any more emails to ' . h($email) . '. If this was a mistake, you can subscribe again on the site.')
    : ($uk ? 'Можливо, посилання скопійоване не повністю. Напишіть нам на info@wisely-applied-ai.com, і ми вас відпишемо.' : 'The link may be incomplete. Email us at info@wisely-applied-ai.com and we will unsubscribe you.');
  $home = $uk ? '/uk/' : '/';
  echo '<!doctype html><html lang="' . ($uk ? 'uk' : 'en') . '"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><meta name="robots" content="noindex">'
    . '<title>' . $title . ' · WAAI</title><link rel="stylesheet" href="/assets/css/site.css?v=20261202b"></head>'
    . '<body><main class="wrap" style="max-width:560px;padding-block:80px"><h1 style="font-size:1.8rem;margin-bottom:14px">' . $title . '</h1>'
    . '<p style="margin-bottom:24px">' . $text . '</p><a class="btn btn-primary" href="' . $home . '">' . ($uk ? 'На сайт WAAI' : 'Back to WAAI') . '</a></main></body></html>';
  exit;
}

// ---------- Subscribe (POST from the form) ----------
if ($_SERVER['REQUEST_METHOD'] !== 'POST') json_out(405, ['ok' => false, 'error' => 'method']);
$f = fn(string $k, int $n) => clip($_POST[$k] ?? '', $n);
// Honeypot: a hidden field people never see. Browsers' autofill can fill it too, so a hit is still saved,
// marked as a possible bot, but gets no welcome email.
$bot = $f('hp_check', 200) !== '' || $f('website', 200) !== '';

$email = $f('email', 200);
$name = $f('name', 120);
$lang = lang_of($f('lang', 5));
$uk = $lang === 'uk';
if (!filter_var($email, FILTER_VALIDATE_EMAIL)) json_out(422, ['ok' => false, 'error' => 'email']);
rate_limit('sub', 10);
if ($bot) {
  to_sheet(['action' => 'subscribe', 'email' => $email, 'name' => $name, 'lang' => $lang, 'consent' => 'POSSIBLE BOT (hidden field filled)', 'source' => $f('page', 100)]);
  json_out(200, ['ok' => true]);
}
if ($f('consent', 5) !== '1') json_out(422, ['ok' => false, 'error' => 'consent']);
rate_limit('sub_to', 3, 3600, strtolower($email));

$saved = to_sheet(['action' => 'subscribe', 'email' => $email, 'name' => $name, 'lang' => $lang,
                   'consent' => CONSENT_VERSION, 'source' => $f('page', 100)]);
if (!$saved) {
  tell_team("WAAI: new subscriber — $email",
    "New newsletter subscriber (the Google Sheet is not set up or did not answer, please add by hand):\n\nEmail: $email\nName: $name\nLanguage: $lang\nConsent: yes, " . CONSENT_VERSION . "\nDate: " . date('Y-m-d H:i') . "\n\nSheet answer: " . ($GLOBALS['sheet_err'] ?? 'not set up') . "\n", $email);
}

// Welcome email with the unsubscribe link (best effort: the subscription stands even if it is not delivered)
$hi = $name !== '' ? ($uk ? "Вітаємо, $name!" : "Hello $name,") : ($uk ? 'Вітаємо!' : 'Hello,');
$assess = SITE . '/assessment/' . ($uk ? '?lang=uk' : '');
$unsub = unsub_url($email, $lang);
$p = $uk
  ? ['Дякуємо, що підписалися на новини WAAI (Wisely Applied AI). Ми надсилатимемо нові статті, анонси вебінарів і оновлення фреймворку. Без спаму.',
     'Поки чекаєте на перший лист, можете пройти швидку оцінку зрілості ШІ вашої організації (5 хвилин):']
  : ['Thank you for subscribing to WAAI (Wisely Applied AI) updates. We will send you new articles, webinar dates and framework updates. No spam.',
     'While you wait for the first issue, you can take the quick AI maturity assessment for your organisation (5 minutes):'];
$outro = $uk ? 'Якщо ви не підписувалися або передумали, відпишіться одним кліком:' : "If you didn't subscribe or changed your mind, unsubscribe in one click:";
$unsubLabel = $uk ? 'Відписатися' : 'Unsubscribe';
$sign = $uk ? 'Команда WAAI' : 'The WAAI team';
$subject = '=?UTF-8?B?' . base64_encode($uk ? 'Ви підписалися на новини WAAI' : 'You are subscribed to WAAI updates') . '?=';
$text = "$hi\n\n{$p[0]}\n\n{$p[1]}\n$assess\n\nLinkedIn: https://www.linkedin.com/company/waai-framework/\n\n$sign\n" . SITE . "\n\n$outro\n$unsub\n";
$font = "font-family:'Segoe UI',Helvetica,Arial,sans-serif;";
$html = '<!doctype html><html lang="' . $lang . '"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"></head>'
  . '<body style="margin:0;background:#F6F7F4;"><table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="background:#F6F7F4;"><tr><td align="center" style="padding:24px 12px;">'
  . '<table role="presentation" width="560" cellpadding="0" cellspacing="0" style="width:100%;max-width:560px;background:#FFFFFF;border:1px solid #E3E6EA;border-radius:16px;">'
  . '<tr><td style="padding:24px 24px 8px;' . $font . 'font-weight:700;font-size:18px;letter-spacing:2px;color:#0F1B2B;">'
  . '<span style="display:inline-block;width:12px;height:12px;border-radius:6px;background:#2F8A64;"></span><span style="display:inline-block;width:12px;height:12px;border-radius:6px;background:#3C69CF;margin-left:-4px;"></span><span style="display:inline-block;width:12px;height:12px;border-radius:6px;background:#D98E1F;margin-left:-4px;margin-right:8px;"></span>WAAI</td></tr>'
  . '<tr><td style="padding:8px 24px 0;' . $font . 'font-size:15px;line-height:1.6;color:#0F1B2B;">'
  . '<p style="margin:0 0 12px;">' . h($hi) . '</p><p style="margin:0 0 12px;">' . h($p[0]) . '</p><p style="margin:0 0 16px;">' . h($p[1]) . '</p>'
  . '<p style="margin:0 0 22px;"><a href="' . h($assess) . '" style="display:inline-block;background:#0F1B2B;color:#FFFFFF;text-decoration:none;padding:11px 20px;border-radius:999px;font-weight:600;">' . ($uk ? 'Пройти оцінку' : 'Take the assessment') . '</a></p>'
  . '<p style="margin:0 0 4px;">' . h($sign) . '</p><p style="margin:0 0 22px;"><a href="' . SITE . '" style="color:#3C69CF;">wisely-applied-ai.com</a> · <a href="https://www.linkedin.com/company/waai-framework/" style="color:#3C69CF;">LinkedIn</a></p>'
  . '</td></tr><tr><td style="padding:14px 24px 20px;border-top:1px solid #E3E6EA;' . $font . 'font-size:12px;line-height:1.5;color:#56616F;">'
  . h($outro) . ' <a href="' . h($unsub) . '" style="color:#56616F;">' . h($unsubLabel) . '</a></td></tr></table></td></tr></table></body></html>';
$GLOBALS['mail_from_name'] = 'WAAI';
if (!mx_send($email, $subject, $text, ASSESS_TEAM, $html)) {
  if (!local_send($email, $subject, $text, $html, ASSESS_TEAM)) error_log('WAAI welcome email to subscriber failed: ' . $GLOBALS['smtp_err']);
}

json_out(200, ['ok' => true]);
