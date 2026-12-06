<?php
declare(strict_types=1);

function nm_mail_config(): array
{
 $cfg = app_config();
 return is_array($cfg['mail'] ?? null) ? $cfg['mail'] : [];
}

function nm_mail_send(string $to, string $subject, string $htmlBody, string $textBody = ''): array
{
 $mail = nm_mail_config();
 $fromEmail = (string)($mail['from_email'] ?? 'noreply@nullmarket.pro');
 $fromName = (string)($mail['from_name'] ?? 'NULLMARKET');
 $host = (string)($mail['host'] ?? '');
 $port = (int)($mail['port'] ?? 587);
 $user = (string)($mail['username'] ?? '');
 $pass = (string)($mail['password'] ?? '');
 $enc = strtolower((string)($mail['encryption'] ?? 'tls'));

 if ($textBody === '') {
 $textBody = trim(strip_tags(str_replace(['<br>', '<br/>', '<br />', '</p>'], "\n", $htmlBody)));
 $textBody = html_entity_decode(preg_replace('/\s+/', ' ', $textBody) ?? $textBody, ENT_QUOTES, 'UTF-8');
 }

 if ($host === '') {
 $headers = [
 'MIME-Version: 1.0',
 'Content-Type: text/html; charset=UTF-8',
 'From: ' . sprintf('%s <%s>', nm_mail_encode_header($fromName), $fromEmail),
 'Reply-To: ' . $fromEmail,
 ];
 $ok = @mail($to, nm_mail_encode_header($subject), $htmlBody, implode("\r\n", $headers));
 return ['ok' => (bool)$ok, 'via' => 'mail', 'error' => $ok ? null : 'mail() failed'];
 }

 try {
 nm_smtp_send([
 'host' => $host,
 'port' => $port,
 'encryption' => $enc,
 'username' => $user,
 'password' => $pass,
 'from_email' => $fromEmail,
 'from_name' => $fromName,
 'to' => $to,
 'subject' => $subject,
 'html' => $htmlBody,
 'text' => $textBody,
 ]);
 return ['ok' => true, 'via' => 'smtp', 'error' => null];
 } catch (Throwable $e) {
 return ['ok' => false, 'via' => 'smtp', 'error' => $e->getMessage()];
 }
}

function nm_mail_encode_header(string $s): string
{
 return '=?UTF-8?B?' . base64_encode($s) . '?=';
}

function nm_smtp_send(array $o): void
{
 $host = $o['host'];
 $port = (int)$o['port'];
 $enc = $o['encryption'];
 $timeout = 25;

 $remote = ($enc === 'ssl' ? 'ssl://' : '') . $host;
 $fp = @stream_socket_client($remote . ':' . $port, $errno, $errstr, $timeout, STREAM_CLIENT_CONNECT);
 if (!$fp) {
 throw new RuntimeException("SMTP connect failed: {$errstr} ({$errno})");
 }
 stream_set_timeout($fp, $timeout);

 $read = function () use ($fp): string {
 $data = '';
 while (!feof($fp)) {
 $line = fgets($fp, 515);
 if ($line === false) {
 break;
 }
 $data .= $line;
 if (isset($line[3]) && $line[3] === ' ') {
 break;
 }
 }
 return $data;
 };
 $cmd = function (string $c, string $expectPrefix = '') use ($fp, $read): string {
 if ($c !== '') {
 fwrite($fp, $c . "\r\n");
 }
 $resp = $read();
 if ($expectPrefix !== '' && !str_starts_with($resp, $expectPrefix)) {
 throw new RuntimeException('SMTP unexpected: ' . trim($resp) . ' (cmd ' . $c . ')');
 }
 return $resp;
 };

 $cmd('', '220');
 $ehloHost = 'nullmarket.pro';
 $cmd('EHLO ' . $ehloHost, '250');

 if ($enc === 'tls') {
 $cmd('STARTTLS', '220');
 if (!stream_socket_enable_crypto($fp, true, STREAM_CRYPTO_METHOD_TLS_CLIENT)) {
 throw new RuntimeException('STARTTLS failed');
 }
 $cmd('EHLO ' . $ehloHost, '250');
 }

 if ($o['username'] !== '') {
 $cmd('AUTH LOGIN', '334');
 $cmd(base64_encode($o['username']), '334');
 $cmd(base64_encode($o['password']), '235');
 }

 $cmd('MAIL FROM:<' . $o['from_email'] . '>', '250');
 $rcpt = $cmd('RCPT TO:<' . $o['to'] . '>');
 if (!str_starts_with($rcpt, '250') && !str_starts_with($rcpt, '251')) {
 throw new RuntimeException('RCPT rejected: ' . trim($rcpt));
 }
 $cmd('DATA', '354');

 $boundary = 'nm_' . bin2hex(random_bytes(8));
 $headers = [
 'Date: ' . date('r'),
 'From: ' . sprintf('%s <%s>', nm_mail_encode_header($o['from_name']), $o['from_email']),
 'To: <' . $o['to'] . '>',
 'Subject: ' . nm_mail_encode_header($o['subject']),
 'MIME-Version: 1.0',
 'Content-Type: multipart/alternative; boundary="' . $boundary . '"',
 ];

 $body = implode("\r\n", $headers) . "\r\n\r\n";
 $body .= '--' . $boundary . "\r\nContent-Type: text/plain; charset=UTF-8\r\n\r\n" . $o['text'] . "\r\n\r\n";
 $body .= '--' . $boundary . "\r\nContent-Type: text/html; charset=UTF-8\r\n\r\n" . $o['html'] . "\r\n\r\n";
 $body .= '--' . $boundary . "--\r\n.";
 $body = preg_replace('/^\./m', '..', $body) ?? $body;

 $cmd($body, '250');
 $cmd('QUIT', '221');
 fclose($fp);
}

/** Красивый HTML-каркас писем NULLMARKET */
function nm_mail_layout(string $title, string $leadHtml, string $buttonLabel, string $buttonUrl, string $footerNote = ''): string
{
 $safeTitle = htmlspecialchars($title, ENT_QUOTES, 'UTF-8');
 $safeBtn = htmlspecialchars($buttonLabel, ENT_QUOTES, 'UTF-8');
 $safeUrl = htmlspecialchars($buttonUrl, ENT_QUOTES, 'UTF-8');
 $footer = $footerNote !== ''
 ? htmlspecialchars($footerNote, ENT_QUOTES, 'UTF-8')
 : 'Если это были не вы - просто проигнорируйте письмо.';

 return '<!DOCTYPE html><html lang="ru"><head><meta charset="UTF-8"><meta name="viewport" content="width=device-width,initial-scale=1"></head>
<body style="margin:0;padding:0;background:#0b0d12;font-family:Inter,Segoe UI,Roboto,Arial,sans-serif;">
<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="background:#0b0d12;padding:40px 16px;">
<tr><td align="center">
<table role="presentation" width="560" cellpadding="0" cellspacing="0" style="width:560px;max-width:560px;background:#16181d;border-radius:18px;border:1px solid rgba(255,255,255,0.08);overflow:hidden;">
<tr><td style="height:6px;background:linear-gradient(90deg,#5865f2,#a78bfa,#5865f2);"></td></tr>
<tr><td style="padding:28px 32px 0;font-size:13px;font-weight:800;letter-spacing:0.12em;color:#f2f3f5;">NULL<span style="color:#5865f2;">MARKET</span></td></tr>
<tr><td style="padding:18px 32px 0;font-size:26px;line-height:1.2;font-weight:800;color:#ffffff;">' . $safeTitle . '</td></tr>
<tr><td style="padding:14px 32px 0;font-size:15px;line-height:1.6;color:#b5bac1;">' . $leadHtml . '</td></tr>
<tr><td style="padding:28px 32px;" align="center">
<a href="' . $safeUrl . '" style="display:inline-block;background:#5865f2;color:#ffffff;text-decoration:none;font-weight:700;font-size:15px;padding:14px 28px;border-radius:999px;">' . $safeBtn . '</a>
</td></tr>
<tr><td style="padding:0 32px 8px;font-size:12px;line-height:1.5;color:#8b919a;">Или скопируйте ссылку:<br>
<a href="' . $safeUrl . '" style="color:#a5b4fc;word-break:break-all;">' . $safeUrl . '</a></td></tr>
<tr><td style="padding:12px 32px 28px;font-size:12px;line-height:1.5;color:#6d7078;">' . $footer . '</td></tr>
</table>
<div style="padding:18px 8px 0;font-size:11px;color:#5c6370;">© ' . date('Y') . ' NULLMARKET</div>
</td></tr></table>
</body></html>';
}
