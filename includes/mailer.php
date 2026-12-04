<?php
/**
 * E-mail through Gmail: the café's own Gmail account sends with a Google app password
 * (Google Account → Security → 2-Step Verification → App passwords). No library needed: PHP talks to
 * smtp.gmail.com itself over SSL (port 465).
 *
 * Set it in connection/config_staging.php (never config.php, which goes to GitHub):
 *   $MAIL_CONFIG['gmail_address'] = 'yourname@gmail.com';
 *   $MAIL_CONFIG['app_password']  = 'abcd efgh ijkl mnop';
 *
 * What it sends: the receipt (with the PDF attached) when an order is completed, to the customer's account e-mail.
 * Admins can switch that off in Settings → Payment and receipts, and send themselves a test e-mail there.
 */

function mail_ready(): bool
{
    global $MAIL_CONFIG;
    return trim((string) ($MAIL_CONFIG['gmail_address'] ?? '')) !== '' && trim((string) ($MAIL_CONFIG['app_password'] ?? '')) !== '';
}

function mail_from(): string
{
    global $MAIL_CONFIG;
    return trim((string) ($MAIL_CONFIG['gmail_address'] ?? ''));
}

/**
 * Send one e-mail. $attachments: [['name' => 'x.pdf', 'type' => 'application/pdf', 'data' => bytes], ...]
 * Throws RuntimeException with Gmail's answer when it fails.
 */
function send_mail(string $to, string $subject, string $html, string $text, array $attachments = []): void
{
    global $MAIL_CONFIG;
    if (!mail_ready()) {
        throw new RuntimeException('Gmail is not set up: add $MAIL_CONFIG to connection/config_staging.php.');
    }
    $to = trim($to);
    if (!filter_var($to, FILTER_VALIDATE_EMAIL)) {
        throw new RuntimeException('Not an e-mail address: ' . $to);
    }
    $from = mail_from();
    $fromName = (string) ($MAIL_CONFIG['from_name'] ?? '') ?: setting('cafe_name', APP_NAME);
    $pass = str_replace(' ', '', (string) $MAIL_CONFIG['app_password']);   // Google shows it in groups of four

    $s = mail_connect((string) ($MAIL_CONFIG['host'] ?? 'smtp.gmail.com'), (int) ($MAIL_CONFIG['port'] ?? 465));
    try {
        mail_expect($s, 220);
        mail_cmd($s, 'EHLO ' . mail_hostname(), 250);
        mail_cmd($s, 'AUTH LOGIN', 334);
        mail_cmd($s, base64_encode($from), 334);
        try {
            mail_cmd($s, base64_encode($pass), 235);
        } catch (RuntimeException $e) {
            throw new RuntimeException('Gmail did not accept the address and app password. Check both in config_staging.php (the app password is 16 letters from myaccount.google.com/apppasswords). ' . $e->getMessage());
        }
        mail_cmd($s, 'MAIL FROM:<' . $from . '>', 250);
        mail_cmd($s, 'RCPT TO:<' . $to . '>', [250, 251]);
        mail_cmd($s, 'DATA', 354);
        $msg = mail_build($from, $fromName, $to, $subject, $html, $text, $attachments);
        // lines starting with a dot get a second one (the SMTP rule), then the lone dot ends the message
        $msg = preg_replace('/^\./m', '..', $msg);
        fwrite($s, $msg . "\r\n.\r\n");
        mail_expect($s, 250);
        @fwrite($s, "QUIT\r\n");
    } finally {
        fclose($s);
    }
}

/** @return resource */
function mail_connect(string $host, int $port)
{
    $opts = ['ssl' => ['verify_peer' => true, 'verify_peer_name' => true, 'peer_name' => $host, 'SNI_enabled' => true]];
    // PHP on XAMPP often has no certificate list: use the one this project ships (connection/cacert.pem)
    global $MAIL_CONFIG;
    if (!empty($MAIL_CONFIG['cafile'])) {
        $opts['ssl']['cafile'] = $MAIL_CONFIG['cafile'];   // only for testing against a stand-in server
    } elseif (function_exists('assistant_ca_file') && ($ca = assistant_ca_file())) {
        $opts['ssl']['cafile'] = $ca;
    } elseif (is_file(ROOT_PATH . '/connection/cacert.pem')) {
        $opts['ssl']['cafile'] = ROOT_PATH . '/connection/cacert.pem';
    }
    $s = @stream_socket_client('ssl://' . $host . ':' . $port, $errno, $errstr, 15, STREAM_CLIENT_CONNECT, stream_context_create($opts));
    if (!$s) {
        throw new RuntimeException("Could not reach {$host}:{$port} ({$errstr}). Check the internet connection, or whether the network blocks port {$port}.");
    }
    stream_set_timeout($s, 20);
    return $s;
}

function mail_hostname(): string
{
    $h = preg_replace('/[^A-Za-z0-9.-]/', '', (string) ($_SERVER['SERVER_NAME'] ?? gethostname() ?: 'localhost'));
    return $h ?: 'localhost';
}

/** Read one reply (it can run over several lines) and check its code. */
function mail_expect($s, $codes): string
{
    $codes = (array) $codes;
    $reply = '';
    while (($line = fgets($s, 1024)) !== false) {
        $reply .= $line;
        if (strlen($line) < 4 || $line[3] === ' ') {
            break;
        }
    }
    if (!in_array((int) substr($reply, 0, 3), $codes, true)) {
        throw new RuntimeException('Gmail said: ' . trim(preg_replace('/\s+/', ' ', $reply ?: 'nothing (the connection closed)')));
    }
    return $reply;
}

function mail_cmd($s, string $cmd, $codes): string
{
    fwrite($s, $cmd . "\r\n");
    return mail_expect($s, $codes);
}

/** A header value that may hold any characters (=?UTF-8?B?…?=). */
function mail_header(string $v): string
{
    return preg_match('/[^\x20-\x7E]/', $v) ? '=?UTF-8?B?' . base64_encode($v) . '?=' : $v;
}

function mail_build(string $from, string $fromName, string $to, string $subject, string $html, string $text, array $attachments): string
{
    $mixed = 'mix_' . bin2hex(random_bytes(8));
    $alt = 'alt_' . bin2hex(random_bytes(8));
    $domain = substr(strrchr($from, '@'), 1) ?: 'localhost';
    $h = [
        'From: ' . mail_header(str_replace(['"', "\r", "\n"], '', $fromName)) . ' <' . $from . '>',
        'To: <' . $to . '>',
        'Subject: ' . mail_header(str_replace(["\r", "\n"], ' ', $subject)),
        'Date: ' . date('r'),
        'Message-ID: <' . bin2hex(random_bytes(12)) . '@' . $domain . '>',
        'MIME-Version: 1.0',
        'Content-Type: multipart/mixed; boundary="' . $mixed . '"',
    ];
    $b64 = fn (string $data) => rtrim(chunk_split(base64_encode($data), 76, "\r\n"));
    // pictures the HTML shows (src="cid:…") go with it in a multipart/related part; the rest are attachments
    $inline = array_values(array_filter($attachments, fn ($a) => !empty($a['cid'])));
    $attachments = array_values(array_filter($attachments, fn ($a) => empty($a['cid'])));
    $htmlPart = "Content-Type: text/html; charset=UTF-8\r\nContent-Transfer-Encoding: base64\r\n\r\n" . $b64($html) . "\r\n";
    if ($inline) {
        $rel = 'rel_' . bin2hex(random_bytes(8));
        $part = "Content-Type: multipart/related; boundary=\"{$rel}\"\r\n\r\n--{$rel}\r\n" . $htmlPart;
        foreach ($inline as $a) {
            $name = str_replace(['"', "\r", "\n"], '', (string) $a['name']);
            $part .= "--{$rel}\r\nContent-Type: " . ($a['type'] ?? 'image/png') . "; name=\"{$name}\"\r\nContent-Transfer-Encoding: base64\r\n"
                . "Content-ID: <{$a['cid']}>\r\nContent-Disposition: inline; filename=\"{$name}\"\r\n\r\n" . $b64((string) $a['data']) . "\r\n";
        }
        $htmlPart = $part . "--{$rel}--\r\n";
    }
    $body = "--{$mixed}\r\nContent-Type: multipart/alternative; boundary=\"{$alt}\"\r\n\r\n"
        . "--{$alt}\r\nContent-Type: text/plain; charset=UTF-8\r\nContent-Transfer-Encoding: base64\r\n\r\n" . $b64($text) . "\r\n"
        . "--{$alt}\r\n" . $htmlPart
        . "--{$alt}--\r\n";
    foreach ($attachments as $a) {
        $name = str_replace(['"', "\r", "\n"], '', (string) $a['name']);
        $body .= "--{$mixed}\r\nContent-Type: " . ($a['type'] ?? 'application/octet-stream') . "; name=\"{$name}\"\r\n"
            . "Content-Transfer-Encoding: base64\r\nContent-Disposition: attachment; filename=\"{$name}\"\r\n\r\n" . $b64((string) $a['data']) . "\r\n";
    }
    $body .= "--{$mixed}--";
    return implode("\r\n", $h) . "\r\n\r\n" . $body;
}

/** A full link for an e-mail (pages use paths only, an e-mail needs the address too). */
function mail_link(string $path): string
{
    $host = $_SERVER['HTTP_HOST'] ?? '';
    if ($host === '') {
        return '';
    }
    $https = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') || ($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https';
    return ($https ? 'https' : 'http') . '://' . $host . url($path);
}

// ───────────────────────────── the receipt e-mail ─────────────────────────────

/**
 * E-mail the receipt of a completed order to its customer. Never throws: an order is still completed when the
 * e-mail can't be sent (no account e-mail, Gmail not set up, no internet); the reason is returned and logged.
 * @return array{sent: bool, to?: string, why?: string}
 */
function email_receipt(int $orderId): array
{
    $o = order_full($orderId);
    if (!$o || empty($o['customer_id'])) {
        return ['sent' => false, 'why' => 'walk-in order with no customer account'];
    }
    if (!(int) setting('email_receipts_enabled', 1)) {
        return ['sent' => false, 'why' => 'receipt e-mails are switched off in Settings'];
    }
    if (!mail_ready()) {
        return ['sent' => false, 'why' => 'Gmail is not set up'];
    }
    $user = row_by('users', 'user_id', (int) $o['customer_id']);
    $to = trim((string) ($user['email'] ?? ''));
    if (!$user || !filter_var($to, FILTER_VALIDATE_EMAIL)) {
        return ['sent' => false, 'why' => 'the customer has no e-mail address'];
    }
    try {
        require_once ROOT_PATH . '/includes/receipt.php';
        [$subject, $html, $text] = receipt_email_body($o, $user);
        $files = [['name' => receipt_filename($o), 'type' => 'application/pdf', 'data' => receipt_pdf($o, $user)]];
        if (is_file(ROOT_PATH . '/assets/images/logo-mail.png')) {
            $files[] = ['name' => 'passion-logo.png', 'type' => 'image/png', 'cid' => 'passion-logo', 'data' => file_get_contents(ROOT_PATH . '/assets/images/logo-mail.png')];
        }
        send_mail($to, $subject, $html, $text, $files);
        return ['sent' => true, 'to' => $to];
    } catch (Throwable $e) {
        error_log('Receipt e-mail for order ' . $orderId . ': ' . $e->getMessage());
        return ['sent' => false, 'to' => $to, 'failed' => true, 'why' => $e->getMessage()];
    }
}

/**
 * The receipt e-mail: the same receipt as the PDF (the same rows, from receipt_parts()), laid out as an e-mail,
 * so it reads the same before the attachment is opened. E-mail programs ignore most CSS, so it is tables with
 * inline styles, and the café's fonts fall back to Georgia and Arial.
 * @return array{0: string, 1: string, 2: string} subject, HTML, plain text
 */
function receipt_email_body(array $o, array $user): array
{
    $cafe = setting('cafe_name', APP_NAME);
    $parts = receipt_parts($o);
    $name = trim((string) ($user['first_name'] ?? '')) ?: trim((string) $o['customer_first_name']);
    $subject = "Your {$cafe} receipt · {$o['order_number']}";
    $link = mail_link('pages/customer/orders.php');

    // the receipt's colours
    $ink = '#24121a'; $ink2 = '#5d4851'; $muted = '#8b7780'; $rose = '#b02a5f'; $rule = '#e2d5d9'; $band = '#fbf6f8';
    $tone = ['ok' => '#1b8048', 'muted' => $muted, 'warn' => '#9a6a0e', 'bad' => '#c42f3f'][$parts['status_tone']];
    $serif = "Lora,Georgia,'Times New Roman',serif";
    $sans = "'DM Sans','Segoe UI',Arial,sans-serif";
    $esc = fn ($v) => htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8');
    $td = fn (string $style, string $html, string $extra = '') => '<td style="font-family:' . $sans . ';' . $style . '"' . $extra . '>' . $html . '</td>';

    // header: rose mark, name, foundation; status on the right
    $hasLogo = is_file(ROOT_PATH . '/assets/images/logo-mail.png');
    $head = '<table role="presentation" width="100%" cellpadding="0" cellspacing="0"><tr>'
        . ($hasLogo ? '<td width="58" style="vertical-align:middle"><img src="cid:passion-logo" width="48" height="48" alt="" style="display:block;border:0;border-radius:24px"></td>' : '')
        . '<td style="vertical-align:middle"><div style="font-family:' . $serif . ';font-size:26px;line-height:1.15;color:' . $ink . ';font-weight:600">' . $esc($cafe) . '</div>'
        . '<div style="font-family:' . $sans . ';font-size:12px;color:' . $muted . ';margin-top:2px">La Rose Noire Foundation</div></td>'
        . '<td align="right" style="vertical-align:top"><span style="display:inline-block;font-family:' . $sans . ';font-size:11px;font-weight:700;letter-spacing:.04em;color:' . $tone
        . ';border:1.5px solid ' . $tone . ';border-radius:999px;padding:4px 12px;white-space:nowrap">' . $esc($parts['status']) . '</span></td></tr></table>';

    $contact = array_filter([setting('cafe_address'), trim(setting('cafe_phone') . '  ·  ' . setting('cafe_email'), ' ·')]);
    $contactHtml = '<div style="font-family:' . $sans . ';font-size:13px;line-height:1.5;color:' . $ink2 . ';margin:18px 0 22px">' . implode('<br>', array_map($esc, $contact)) . '</div>';

    $title = '<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="border-bottom:1px solid ' . $rule . '"><tr>'
        . '<td style="font-family:' . $serif . ';font-size:24px;color:' . $ink . ';padding-bottom:10px;font-weight:600">' . $esc($parts['title']) . '</td>'
        . $td('font-size:15px;font-weight:700;color:' . $rose . ';padding-bottom:10px;text-align:right;white-space:nowrap', $esc($o['order_number']))
        . '</tr></table>';

    $details = '<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="margin:14px 0 18px">';
    foreach ($parts['rows'] as [$k, $v]) {
        $details .= '<tr>' . $td('font-size:13px;color:' . $muted . ';padding:3px 12px 3px 0;width:104px;vertical-align:top', $esc($k))
            . $td('font-size:14px;color:' . $ink . ';padding:3px 0;vertical-align:top', $esc($v)) . '</tr>';
    }
    $details .= '</table>';

    // items, with the same QTY / ITEM / AMOUNT band
    $items = '<table role="presentation" width="100%" cellpadding="0" cellspacing="0">'
        . '<tr style="background:' . $band . '">' . $td('font-size:11px;font-weight:700;letter-spacing:.06em;color:' . $muted . ';padding:9px 10px;width:44px', 'QTY')
        . $td('font-size:11px;font-weight:700;letter-spacing:.06em;color:' . $muted . ';padding:9px 0', 'ITEM')
        . $td('font-size:11px;font-weight:700;letter-spacing:.06em;color:' . $muted . ';padding:9px 10px;text-align:right', 'AMOUNT') . '</tr>';
    $lines = [];
    foreach ($o['items'] as $it) {
        $label = $it['product_name'] . ($it['size_name'] ? ' (' . $it['size_name'] . ')' : '');
        $extra = [];
        foreach ($it['addons'] as $a) {
            $extra[] = '+ ' . $a['addon_name'] . ((float) $a['addon_price'] ? ' (' . money($a['addon_price']) . ')' : '');
        }
        if ($it['special_instructions']) {
            $extra[] = '“' . $it['special_instructions'] . '”';
        }
        $extra[] = money($it['unit_price']) . ' each';
        $items .= '<tr>' . $td('font-size:14px;font-weight:700;color:' . $ink . ';padding:12px 10px 0;vertical-align:top', (int) $it['quantity'] . '×')
            . $td('padding:12px 0 0;vertical-align:top', '<div style="font-size:14px;font-weight:700;color:' . $ink . '">' . $esc($label) . '</div>'
                . '<div style="font-size:12px;color:' . $muted . ';margin-top:2px">' . $esc(implode('   ', $extra)) . '</div>')
            . $td('font-size:14px;font-weight:700;color:' . $ink . ';padding:12px 10px 0;text-align:right;vertical-align:top;white-space:nowrap', $esc(money($it['line_total']))) . '</tr>';
        $lines[] = (int) $it['quantity'] . '× ' . $label . '  ' . money($it['line_total']) . "\n   " . implode('   ', $extra);
    }
    $items .= '<tr><td colspan="3" style="padding-top:14px;border-bottom:1px dashed ' . $rule . '"></td></tr></table>';

    // totals on the right
    $sumRows = [['Subtotal', money($o['subtotal'])]];
    if ($o['order_type'] === 'DELIVERY') {
        $sumRows[] = ['Delivery', (float) $o['delivery_fee'] ? money($o['delivery_fee']) : 'Free'];
    }
    $totals = '<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="margin-top:12px"><tr><td width="42%"></td><td>'
        . '<table role="presentation" width="100%" cellpadding="0" cellspacing="0">';
    foreach ($sumRows as [$k, $v]) {
        $totals .= '<tr>' . $td('font-size:13px;color:' . $ink2 . ';padding:3px 0', $esc($k)) . $td('font-size:13px;color:' . $ink . ';padding:3px 10px;text-align:right', $esc($v)) . '</tr>';
    }
    $totals .= '<tr><td colspan="2" style="border-top:1px solid ' . $rule . ';padding-top:6px"></td></tr>'
        . '<tr>' . $td('font-size:16px;font-weight:700;color:' . $ink . ';padding:2px 0', 'Total')
        . $td('font-size:20px;font-weight:700;color:' . $ink . ';padding:2px 10px;text-align:right;white-space:nowrap', $esc(money($o['total_amount']))) . '</tr>'
        . '</table></td></tr></table>';

    // payment box
    $box = '<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="background:' . $band . ';border-radius:8px;margin-top:18px">'
        . '<tr><td colspan="2" style="height:8px"></td></tr>';
    foreach ($parts['payment'] as [$k, $v]) {
        $box .= '<tr>' . $td('font-size:13px;color:' . $muted . ';padding:4px 16px', $esc($k)) . $td('font-size:14px;color:' . $ink . ';padding:4px 16px;text-align:right', $esc($v)) . '</tr>';
    }
    $box .= '<tr><td colspan="2" style="height:8px"></td></tr></table>';

    $footer = '<div style="font-family:' . $sans . ';text-align:center;margin-top:24px">'
        . '<div style="font-size:13px;color:' . $ink2 . '">Thank you for supporting the scholars of the La Rose Noire Foundation.</div>'
        . '<div style="font-size:11px;color:' . $muted . ';margin-top:4px">This is not an official receipt.</div></div>';

    $html = '<!DOCTYPE html><html><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"></head>'
        . '<body style="margin:0;padding:0;background:#f4eff1">'
        . '<div style="display:none;max-height:0;overflow:hidden">' . $esc($parts['title'] . ' for ' . $o['order_number'] . ' · ' . money($o['total_amount'])) . '</div>'
        . '<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="background:#f4eff1"><tr><td align="center" style="padding:24px 12px">'
        . '<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="max-width:600px">'
        . '<tr><td style="font-family:' . $sans . ';font-size:15px;color:' . $ink2 . ';padding:0 4px 14px;line-height:1.5">Hi ' . $esc($name)
        . ', thank you for your order! Here is your receipt. A PDF copy is attached too.</td></tr>'
        . '<tr><td style="background:#ffffff;border:1px solid #ece2e6;border-radius:6px;padding:34px 32px 28px">'
        . $head . $contactHtml . $title . $details . $items . $totals . $box . $footer
        . '</td></tr>'
        . ($link ? '<tr><td align="center" style="padding:20px 0 4px"><a href="' . $esc($link) . '" style="display:inline-block;font-family:' . $sans . ';background:' . $rose
            . ';color:#ffffff;text-decoration:none;padding:11px 22px;border-radius:999px;font-size:14px;font-weight:600">See my orders and rate this one</a></td></tr>' : '')
        . '</table></td></tr></table></body></html>';

    $text = "Hi {$name}, thank you for your order! Here is your receipt. A PDF copy is attached too.\n\n"
        . "{$cafe}\nLa Rose Noire Foundation\n" . implode("\n", $contact) . "\n\n"
        . $parts['title'] . "  {$o['order_number']}  [{$parts['status']}]\n\n"
        . implode("\n", array_map(fn ($r) => str_pad($r[0], 12) . $r[1], $parts['rows'])) . "\n\n"
        . implode("\n", $lines) . "\n\n"
        . implode("\n", array_map(fn ($r) => str_pad($r[0], 12) . $r[1], $sumRows)) . "\n" . str_pad('Total', 12) . money($o['total_amount']) . "\n\n"
        . implode("\n", array_map(fn ($r) => str_pad($r[0], 14) . $r[1], $parts['payment'])) . "\n\n"
        . ($link ? "See your orders: {$link}\n\n" : '')
        . "Thank you for supporting the scholars of the La Rose Noire Foundation.\nThis is not an official receipt.\n";
    return [$subject, $html, $text];
}

// ───────────────────────────── confirming a new customer's e-mail ─────────────────────────────

/*
 * Sign-up asks for a 6-digit code sent to the e-mail before the account is made. Everything waits in the session
 * (the details with the password already hashed, and a hash of the code), so nothing is saved until the code is right.
 * Without Gmail set up (the demo), sign-up skips the code.
 */
const SIGNUP_CODE_MINUTES = 10;   // a code works this long
const SIGNUP_CODE_TRIES = 5;      // wrong codes before a new one is needed
const SIGNUP_RESEND_SECONDS = 60; // wait between sends
const SIGNUP_MAX_SENDS = 5;       // codes per sign-up

function signup_pending(): ?array
{
    $p = $_SESSION['signup_pending'] ?? null;
    return is_array($p) && !empty($p['details']['email']) ? $p : null;
}

function signup_cancel(): void
{
    unset($_SESSION['signup_pending']);
}

/** Seconds until another code may be sent (0 = now). */
function signup_resend_wait(): int
{
    $p = signup_pending();
    return $p ? max(0, SIGNUP_RESEND_SECONDS - (time() - (int) $p['sent_at'])) : 0;
}

/** Start (or restart) the code step for checked sign-up details and e-mail the first code. */
function signup_start(array $details): void
{
    $_SESSION['signup_pending'] = ['details' => $details, 'sends' => 0, 'sent_at' => 0, 'code_hash' => '', 'expires' => 0, 'tries' => 0];
    signup_send_code();
}

/** E-mail a new code (the old one stops working). UserError when it can't be sent. */
function signup_send_code(): void
{
    $p = signup_pending();
    if (!$p) {
        fail('Your sign-up timed out. Fill in the form again.');
    }
    if ($p['sends'] >= SIGNUP_MAX_SENDS) {
        fail('That\'s a lot of codes. Check the e-mail address, or try again later.');
    }
    if (($wait = signup_resend_wait()) > 0) {
        fail("Wait {$wait} seconds before asking for another code.");
    }
    $code = str_pad((string) random_int(0, 999999), 6, '0', STR_PAD_LEFT);
    $d = $p['details'];
    [$subject, $html, $text] = signup_code_email($d['first_name'], $code);
    try {
        $files = is_file(ROOT_PATH . '/assets/images/logo-mail.png')
            ? [['name' => 'passion-logo.png', 'type' => 'image/png', 'cid' => 'passion-logo', 'data' => file_get_contents(ROOT_PATH . '/assets/images/logo-mail.png')]] : [];
        send_mail($d['email'], $subject, $html, $text, $files);
    } catch (Throwable $e) {
        error_log('Sign-up code to ' . $d['email'] . ': ' . $e->getMessage());
        fail('We couldn\'t send the code to ' . $d['email'] . ' right now. Check the address and try again.');
    }
    $_SESSION['signup_pending'] = ['details' => $d, 'sends' => $p['sends'] + 1, 'sent_at' => time(),
        'code_hash' => password_hash($code, PASSWORD_DEFAULT), 'expires' => time() + SIGNUP_CODE_MINUTES * 60, 'tries' => 0];
}

/** Check the code. Returns the sign-up details when it is right; UserError otherwise. */
function signup_check_code(string $code): array
{
    $p = signup_pending();
    if (!$p) {
        fail('Your sign-up timed out. Fill in the form again.');
    }
    $code = preg_replace('/\D/', '', $code);
    if (strlen($code) !== 6) {
        fail('Enter the 6-digit code from the e-mail.');
    }
    if (time() > (int) $p['expires']) {
        fail('That code has expired. Press "Send a new code".');
    }
    if ($p['tries'] >= SIGNUP_CODE_TRIES) {
        fail('Too many wrong tries. Press "Send a new code".');
    }
    if (!password_verify($code, (string) $p['code_hash'])) {
        $_SESSION['signup_pending']['tries'] = $p['tries'] + 1;
        $left = SIGNUP_CODE_TRIES - $p['tries'] - 1;
        fail($left > 0 ? "That code isn't right. {$left} " . ($left === 1 ? 'try' : 'tries') . ' left.' : 'Too many wrong tries. Press "Send a new code".');
    }
    return $p['details'] + ['verified' => true];
}

/** "a•••e@gmail.com", to show where the code went without spelling out the whole address. */
function mask_email(string $email): string
{
    [$user, $domain] = array_pad(explode('@', $email, 2), 2, '');
    $shown = mb_strlen($user) <= 2 ? mb_substr($user, 0, 1) . '•' : mb_substr($user, 0, 1) . str_repeat('•', min(5, mb_strlen($user) - 2)) . mb_substr($user, -1);
    return $shown . '@' . $domain;
}

/** @return array{0: string, 1: string, 2: string} */
function signup_code_email(string $first, string $code): array
{
    $cafe = setting('cafe_name', APP_NAME);
    $esc = fn ($v) => htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8');
    $sans = "'DM Sans','Segoe UI',Arial,sans-serif";
    $serif = "Lora,Georgia,'Times New Roman',serif";
    $logo = is_file(ROOT_PATH . '/assets/images/logo-mail.png')
        ? '<img src="cid:passion-logo" width="48" height="48" alt="" style="display:block;border:0;border-radius:24px;margin:0 auto 14px">' : '';
    $html = '<!DOCTYPE html><html><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"></head>'
        . '<body style="margin:0;padding:0;background:#f4eff1">'
        . '<div style="display:none;max-height:0;overflow:hidden">Your code is ' . $code . '</div>'
        . '<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="background:#f4eff1"><tr><td align="center" style="padding:28px 12px">'
        . '<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="max-width:480px;background:#ffffff;border:1px solid #ece2e6;border-radius:6px">'
        . '<tr><td align="center" style="padding:34px 30px 30px;font-family:' . $sans . ';color:#24121a">' . $logo
        . '<div style="font-family:' . $serif . ';font-size:24px;font-weight:600">Confirm your e-mail</div>'
        . '<p style="font-size:15px;line-height:1.5;color:#5d4851;margin:12px 0 22px">Hi ' . $esc($first) . ', enter this code on the ' . $esc($cafe) . ' sign-up page to finish making your account.</p>'
        . '<div style="display:inline-block;background:#fbf6f8;border:1px solid #ecdbe2;border-radius:10px;padding:14px 22px;font-size:32px;font-weight:700;letter-spacing:10px;color:#b02a5f;font-family:Consolas,Menlo,monospace">' . $code . '</div>'
        . '<p style="font-size:13px;color:#8b7780;margin:22px 0 0;line-height:1.5">The code works for ' . SIGNUP_CODE_MINUTES . ' minutes. If you didn\'t sign up at ' . $esc($cafe) . ', you can ignore this e-mail.</p>'
        . '</td></tr></table></td></tr></table></body></html>';
    $text = "Hi {$first},\n\nYour {$cafe} sign-up code is: {$code}\n\nEnter it on the sign-up page to finish making your account. It works for " . SIGNUP_CODE_MINUTES
        . " minutes.\nIf you didn't sign up, you can ignore this e-mail.\n";
    return ["{$code} is your {$cafe} code", $html, $text];
}
