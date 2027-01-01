<?php
date_default_timezone_set('Asia/Dhaka');

function loadSiteSettings($f = "settings.json") {
    $default = [
        'admin_pass'           => 'Tarbo123',
        'open_pass'            => '1950',
        'redirect_pass'        => '1234',
        'redirect_url'         => 'https://www.google.com/',
        'logout_timeout'       => 120,
        'maintenance_mode'     => false,
        'maintenance_msg'      => 'চ্যাটরুমটি সাময়িকভাবে রক্ষণাবেক্ষণের জন্য বন্ধ রাখা হয়েছে। আমরা অতি শীঘ্রই ফিরছি!',
        'email_notify_enabled' => false,
        'admin_email'          => '',
        'sender_title'         => 'Simple Chat Admin Alert',
        'mail_mode'            => 'formsubmit',
        'web3forms_key'        => '',
        'smtp_enabled'         => false,
        'smtp_host'            => 'smtp.gmail.com',
        'smtp_port'            => 587,
        'smtp_crypto'          => 'tls',
        'smtp_user'            => '',
        'smtp_pass'            => '',
        'telegram_enabled'     => false,
        'telegram_bot_token'   => '',
        'telegram_chat_id'     => '',
        'last_notified_at'     => null,
        'last_mail_status'     => null,
        'announcement_enabled' => false,
        'announcement_text'    => '',
        'announcement_type'    => 'info',
        'bad_words'            => '',
        'verified_users'       => [],
        'audit_log'            => []
    ];
    if (!file_exists($f)) return $default;
    $d = json_decode(file_get_contents($f), true);
    return is_array($d) ? array_merge($default, $d) : $default;
}

function getInstagramVerifiedBadgeSvg() {
    return '<svg class="ig-verified-badge" width="15" height="15" viewBox="0 0 24 24" style="vertical-align:-2.5px;margin-left:4px;display:inline-block;flex-shrink:0;filter:drop-shadow(0 1px 2px rgba(0,149,246,0.4))" title="ব্লু ভেরিফাইড প্রোফাইল">
      <path d="M22.5 12.5c0-1.58-.875-2.95-2.148-3.6.154-.435.238-.905.238-1.4 0-2.34-1.91-4.25-4.25-4.25-.495 0-.965.084-1.4.238C14.3 2.225 12.93 1.35 11.35 1.35c-1.58 0-2.95.875-3.6 2.148-.435-.154-.905-.238-1.4-.238-2.34 0-4.25 1.91-4.25 4.25 0 .495.084.965.238 1.4C1.075 9.55.2 10.92.2 12.5c0 1.58.875 2.95 2.148 3.6-.154.435-.238.905-.238 1.4 0 2.34 1.91 4.25 4.25 4.25.495 0 .965-.084 1.4-.238.65 1.273 2.02 2.148 3.6 2.148 1.58 0 2.95-.875 3.6-2.148.435.154.905.238 1.4.238 2.34 0 4.25-1.91 4.25-4.25 0-.495-.084-.965-.238-1.4 1.273-.65 2.148-2.02 2.148-3.6zm-12.28 4.674l-4.2-4.2 1.414-1.414 2.786 2.786 6.386-6.386 1.414 1.414-7.8 7.8z" fill="#0095F6"/>
      <path d="M10.22 17.174l-4.2-4.2 1.414-1.414 2.786 2.786 6.386-6.386 1.414 1.414-7.8 7.8z" fill="#FFFFFF"/>
    </svg>';
}

function saveSiteSettings($f, $s) {
    file_put_contents($f, json_encode($s, JSON_PRETTY_PRINT|JSON_UNESCAPED_UNICODE));
}

function logAuditAction($actionName, $details = '', $settingsFile = "settings.json") {
    $settings = loadSiteSettings($settingsFile);
    $ip = $_SERVER['REMOTE_ADDR'] ?? 'UNKNOWN';
    if (!empty($_SERVER['HTTP_X_FORWARDED_FOR'])) {
        $parts = explode(',', $_SERVER['HTTP_X_FORWARDED_FOR']);
        $ip = trim($parts[0]);
    }
    $log = is_array($settings['audit_log'] ?? null) ? $settings['audit_log'] : [];
    $log[] = [
        'action'    => $actionName,
        'details'   => $details,
        'ip'        => $ip,
        'timestamp' => date('Y-m-d H:i:s'),
        'time'      => time()
    ];
    if (count($log) > 100) {
        $log = array_slice($log, -100);
    }
    $settings['audit_log'] = array_values($log);
    saveSiteSettings($settingsFile, $settings);
}

function sendAdminNotificationEmail($senderName, $msgContent, $settingsFile = "settings.json") {
    $settings = loadSiteSettings($settingsFile);
    $statusMsgs = [];
    $sentAny = false;

    // 1. Email Notification
    if (!empty($settings['email_notify_enabled']) && !empty($settings['admin_email'])) {
        $to = filter_var(trim($settings['admin_email']), FILTER_VALIDATE_EMAIL);
        if ($to) {
            $title = !empty($settings['sender_title']) ? $settings['sender_title'] : 'Simple Chat';
            $subject = "🔔 নতুন বার্তা - " . $title . ": " . mb_substr($senderName, 0, 20);
            $timeStr = date('d M Y, H:i');

            $body = "অনলাইন চ্যাটে একটি নতুন বার্তা এসেছে:\n\n";
            $body .= "প্রেরক: " . $senderName . "\n";
            $body .= "সময়: " . $timeStr . "\n";
            $body .= "বার্তা: " . $msgContent . "\n\n";
            $body .= "—\nঅ্যাডমিন প্যানেল থেকে এই স্বয়ংক্রিয় নোটিফিকেশন পাঠানো হয়েছে।";

            try {
                $sent = dispatchMail($to, $subject, $body, $settings);
                if ($sent) {
                    $sentAny = true;
                    $statusMsgs[] = 'ইমেইল সফল';
                }
            } catch (Exception $e) {
                $statusMsgs[] = 'ইমেইল ব্যর্থ: ' . $e->getMessage();
            }
        }
    }

    // 2. Telegram Bot Notification
    if (!empty($settings['telegram_enabled']) && !empty($settings['telegram_bot_token']) && !empty($settings['telegram_chat_id'])) {
        try {
            $tSent = sendTelegramNotification($settings['telegram_bot_token'], $settings['telegram_chat_id'], $senderName, $msgContent);
            if ($tSent) {
                $sentAny = true;
                $statusMsgs[] = 'টেলিগ্রাম বার্তা সফল';
            }
        } catch (Exception $e) {
            $statusMsgs[] = 'টেলিগ্রাম ব্যর্থ: ' . $e->getMessage();
        }
    }

    if (!empty($statusMsgs)) {
        $settings['last_notified_at'] = date('Y-m-d H:i:s');
        $settings['last_mail_status'] = implode(' | ', $statusMsgs);
        saveSiteSettings($settingsFile, $settings);
    }

    return $sentAny;
}

function dispatchMail($to, $subject, $body, $settings) {
    $mailMode    = $settings['mail_mode'] ?? 'formsubmit';
    $senderTitle = !empty($settings['sender_title']) ? $settings['sender_title'] : 'Simple Chat';
    $web3Key     = trim($settings['web3forms_key'] ?? '');

    if ($mailMode === 'formsubmit') {
        return sendFormSubmitEmail($to, $subject, $body, $senderTitle);
    } elseif ($mailMode === 'web3forms') {
        return sendWeb3FormsEmail($web3Key, $to, $subject, $body, $senderTitle);
    } elseif ($mailMode === 'smtp' || (!empty($settings['smtp_enabled']) && $mailMode !== 'native')) {
        $host   = trim($settings['smtp_host'] ?? '');
        $port   = (int)($settings['smtp_port'] ?? 587);
        $crypto = strtolower(trim($settings['smtp_crypto'] ?? 'tls'));
        $user   = trim($settings['smtp_user'] ?? '');
        $pass   = trim($settings['smtp_pass'] ?? '');
        return sendSocketSmtp($to, $subject, $body, $host, $port, $crypto, $user, $pass, $senderTitle);
    } else {
        // Standard PHP mail() fallback
        $mimeSubject = "=?UTF-8?B?" . base64_encode($subject) . "?=";
        $httpHost = $_SERVER['HTTP_HOST'] ?? 'localhost';
        $httpHost = preg_replace('/:[0-9]+$/', '', $httpHost);
        $headers = [
            "MIME-Version: 1.0",
            "Content-Type: text/plain; charset=UTF-8",
            "From: " . $senderTitle . " <no-reply@" . $httpHost . ">",
            "X-Mailer: PHP/" . phpversion()
        ];

        $res = @mail($to, $mimeSubject, $body, implode("\r\n", $headers));
        if (!$res) {
            throw new Exception("স্থানীয় PHP mail() কাজ করছে না। FormSubmit.co বা Socket SMTP বিকল্প নির্বাচন করুন।");
        }
        return true;
    }
}

function sendFormSubmitEmail($toEmail, $subject, $body, $senderName) {
    if (empty($toEmail) || !filter_var($toEmail, FILTER_VALIDATE_EMAIL)) {
        throw new Exception("FormSubmit.co এর জন্য একটি বৈধ এডমিন ইমেইল এড্রেস আবশ্যক!");
    }

    $url = 'https://formsubmit.co/ajax/' . urlencode($toEmail);
    $postData = [
        '_subject'  => $subject,
        'from_name' => $senderName,
        'name'      => $senderName,
        'message'   => $body,
        '_template' => 'table',
        '_captcha'  => 'false'
    ];

    $payload = json_encode($postData);

    if (function_exists('curl_init')) {
        $ch = curl_init($url);
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($ch, CURLOPT_POST, true);
        curl_setopt($ch, CURLOPT_POSTFIELDS, $payload);
        curl_setopt($ch, CURLOPT_HTTPHEADER, [
            'Content-Type: application/json',
            'Accept: application/json'
        ]);
        curl_setopt($ch, CURLOPT_TIMEOUT, 15);
        curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, false);
        $response = curl_exec($ch);
        $curlErr  = curl_error($ch);
        curl_close($ch);

        if ($response === false) {
            throw new Exception("FormSubmit cURL কানেকশন ত্রুটি: " . $curlErr);
        }
    } else {
        $opts = [
            'http' => [
                'method'  => 'POST',
                'header'  => "Content-Type: application/json\r\nAccept: application/json\r\n",
                'content' => $payload,
                'timeout' => 15
            ],
            'ssl' => [
                'verify_peer' => false,
                'verify_peer_name' => false
            ]
        ];
        $context = stream_context_create($opts);
        $response = @file_get_contents($url, false, $context);
        if ($response === false) {
            throw new Exception("FormSubmit সার্ভারে কানেক্ট করতে ব্যর্থ হয়েছে। ইন্টারনেট কানেকশন চেক করুন।");
        }
    }

    $resData = json_decode($response, true);
    if (!is_array($resData) || (isset($resData['success']) && $resData['success'] !== 'true' && $resData['success'] !== true)) {
        $msg = $resData['message'] ?? 'FormSubmit ইমেইল ডেলিভারি ব্যর্থ হয়েছে';
        throw new Exception("FormSubmit.co API বার্তা: " . $msg);
    }

    return true;
}

function sendTelegramNotification($botToken, $chatId, $senderName, $msgContent) {
    $botToken = trim($botToken);
    $chatId   = trim($chatId);

    if (empty($botToken) || empty($chatId)) {
        throw new Exception("টেলিগ্রাম বট টোকেন এবং চ্যাট আইডি আবশ্যক!");
    }

    $text  = "🔔 *নতুন চ্যাট বার্তা - Simple Chat*\n\n";
    $text .= "👤 *প্রেরক:* " . $senderName . "\n";
    $text .= "⏰ *সময়:* " . date('d M Y, H:i') . "\n";
    $text .= "💬 *বার্তা:* " . $msgContent;

    $url = "https://api.telegram.org/bot{$botToken}/sendMessage";
    $postData = [
        'chat_id'    => $chatId,
        'text'       => $text,
        'parse_mode' => 'Markdown'
    ];

    if (function_exists('curl_init')) {
        $ch = curl_init($url);
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($ch, CURLOPT_POST, true);
        curl_setopt($ch, CURLOPT_POSTFIELDS, http_build_query($postData));
        curl_setopt($ch, CURLOPT_TIMEOUT, 10);
        curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, false);
        $response = curl_exec($ch);
        $curlErr  = curl_error($ch);
        curl_close($ch);

        if ($response === false) {
            throw new Exception("Telegram API cURL ত্রুটি: " . $curlErr);
        }
    } else {
        $opts = [
            'http' => [
                'method'  => 'POST',
                'header'  => "Content-Type: application/x-www-form-urlencoded\r\n",
                'content' => http_build_query($postData),
                'timeout' => 10
            ],
            'ssl' => ['verify_peer' => false, 'verify_peer_name' => false]
        ];
        $context = stream_context_create($opts);
        $response = @file_get_contents($url, false, $context);
        if ($response === false) {
            throw new Exception("Telegram API সার্ভারে কানেক্ট করা যায়নি।");
        }
    }

    $res = json_decode($response, true);
    if (!is_array($res) || empty($res['ok'])) {
        $err = $res['description'] ?? 'টেলিগ্রাম বার্তা প্রেরণে ব্যর্থ';
        throw new Exception("Telegram API: " . $err);
    }

    return true;
}

function sendWeb3FormsEmail($accessKey, $toEmail, $subject, $body, $senderName) {
    if (empty($accessKey)) {
        throw new Exception("Web3Forms Access Key প্রদান করা হয়নি! (FormSubmit.co অথবা Client-side AJAX মোড ব্যবহার করার পরামর্শ দেওয়া হচ্ছে)।");
    }

    $url = 'https://api.web3forms.com/submit';
    $postData = [
        'access_key' => $accessKey,
        'subject'    => $subject,
        'from_name'  => $senderName,
        'name'       => $senderName,
        'email'      => $toEmail,
        'message'    => $body
    ];

    $payload = json_encode($postData);

    if (function_exists('curl_init')) {
        $ch = curl_init($url);
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($ch, CURLOPT_POST, true);
        curl_setopt($ch, CURLOPT_POSTFIELDS, $payload);
        curl_setopt($ch, CURLOPT_HTTPHEADER, [
            'Content-Type: application/json',
            'Accept: application/json'
        ]);
        curl_setopt($ch, CURLOPT_TIMEOUT, 15);
        curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, false);
        $response = curl_exec($ch);
        $curlErr  = curl_error($ch);
        curl_close($ch);

        if ($response === false) {
            throw new Exception("Web3Forms API cURL কানেকশন ত্রুটি: " . $curlErr);
        }
    } else {
        $opts = [
            'http' => [
                'method'  => 'POST',
                'header'  => "Content-Type: application/json\r\nAccept: application/json\r\n",
                'content' => $payload,
                'timeout' => 15
            ],
            'ssl' => [
                'verify_peer' => false,
                'verify_peer_name' => false
            ]
        ];
        $context = stream_context_create($opts);
        $response = @file_get_contents($url, false, $context);
        if ($response === false) {
            throw new Exception("Web3Forms API সার্ভারে কানেক্ট করতে ব্যর্থ হয়েছে। ইন্টারনেট কানেকশন চেক করুন।");
        }
    }

    $resData = json_decode($response, true);
    if (!is_array($resData) || empty($resData['success'])) {
        $msg = $resData['message'] ?? 'Web3Forms ইমেইল ডেলিভারি ব্যর্থ হয়েছে';
        if (strpos($msg, 'Pro plan is required') !== false || strpos($msg, 'not allowed') !== false) {
            $msg .= ' -> পরামর্শ: Web3Forms এর বদলে FormSubmit.co (১০০% ফ্রী) অথবা Socket SMTP নির্বাচন করুন।';
        }
        throw new Exception("Web3Forms API বার্তা: " . $msg);
    }

    return true;
}

function sendSocketSmtp($to, $subject, $body, $host, $port, $crypto, $user, $pass, $senderTitle) {
    $remote = $host;
    if ($crypto === 'ssl') {
        $remote = 'ssl://' . $host;
    }

    $socket = @fsockopen($remote, $port, $errno, $errstr, 12);
    if (!$socket) {
        throw new Exception("SMTP সার্ভারে কানেক্ট করা যায়নি ($host:$port): $errstr ($errno)");
    }

    $read = function() use ($socket) {
        $resp = '';
        while ($str = fgets($socket, 515)) {
            $resp .= $str;
            if (substr($str, 3, 1) == ' ') break;
        }
        return $resp;
    };

    $write = function($cmd) use ($socket) {
        fputs($socket, $cmd . "\r\n");
    };

    $greeting = $read();
    if (substr($greeting, 0, 3) != '220') {
        fclose($socket);
        throw new Exception("SMTP Greeting ত্রুটি: " . trim($greeting));
    }

    $write("EHLO " . gethostname());
    $ehlo = $read();

    if ($crypto === 'tls' && strpos($ehlo, 'STARTTLS') !== false) {
        $write("STARTTLS");
        $starttls = $read();
        if (substr($starttls, 0, 3) == '220') {
            $cryptoMethod = STREAM_CRYPTO_METHOD_TLSv1_2_CLIENT;
            if (defined('STREAM_CRYPTO_METHOD_TLSv1_3_CLIENT')) {
                $cryptoMethod |= STREAM_CRYPTO_METHOD_TLSv1_3_CLIENT;
            }
            if (!stream_socket_enable_crypto($socket, true, $cryptoMethod)) {
                fclose($socket);
                throw new Exception("TLS সিকিউর কানেকশন এনক্রিপশন করতে ব্যর্থ।");
            }
            $write("EHLO " . gethostname());
            $read();
        }
    }

    if (!empty($user) && !empty($pass)) {
        $write("AUTH LOGIN");
        $authResp = $read();
        if (substr($authResp, 0, 3) != '334') {
            fclose($socket);
            throw new Exception("SMTP AUTH LOGIN সমর্থন করছে না: " . trim($authResp));
        }

        $write(base64_encode($user));
        $uResp = $read();
        if (substr($uResp, 0, 3) != '334') {
            fclose($socket);
            throw new Exception("SMTP ইউজারনেম প্রত্যাখ্যাত: " . trim($uResp));
        }

        $write(base64_encode($pass));
        $pResp = $read();
        if (substr($pResp, 0, 3) != '235') {
            fclose($socket);
            throw new Exception("SMTP অথেন্টিকেশন ব্যর্থ! (ইউজারনেম, পাসওয়ার্ড বা App Password ভুল)");
        }
    }

    $fromEmail = !empty($user) ? $user : ('no-reply@' . ($_SERVER['HTTP_HOST'] ?? 'localhost'));
    $write("MAIL FROM: <$fromEmail>");
    $mResp = $read();
    if (substr($mResp, 0, 3) != '250') {
        fclose($socket);
        throw new Exception("MAIL FROM প্রত্যাখ্যাত: " . trim($mResp));
    }

    $write("RCPT TO: <$to>");
    $rResp = $read();
    if (substr($rResp, 0, 3) != '250') {
        fclose($socket);
        throw new Exception("RCPT TO প্রত্যাখ্যাত: " . trim($rResp));
    }

    $write("DATA");
    $dResp = $read();
    if (substr($dResp, 0, 3) != '354') {
        fclose($socket);
        throw new Exception("DATA কমান্ড প্রত্যাখ্যাত: " . trim($dResp));
    }

    $mimeSubject = "=?UTF-8?B?" . base64_encode($subject) . "?=";
    $msgData  = "From: $senderTitle <$fromEmail>\r\n";
    $msgData .= "To: <$to>\r\n";
    $msgData .= "Subject: $mimeSubject\r\n";
    $msgData .= "MIME-Version: 1.0\r\n";
    $msgData .= "Content-Type: text/plain; charset=UTF-8\r\n";
    $msgData .= "X-Mailer: SimpleChat-Socket-SMTP\r\n\r\n";
    $msgData .= $body . "\r\n.";

    $write($msgData);
    $sendResp = $read();
    if (substr($sendResp, 0, 3) != '250') {
        fclose($socket);
        throw new Exception("ইমেইল বার্তা ডেলিভারি ব্যর্থ: " . trim($sendResp));
    }

    $write("QUIT");
    fclose($socket);
    return true;
}

