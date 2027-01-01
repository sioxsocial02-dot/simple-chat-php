<?php
session_start();
date_default_timezone_set('Asia/Dhaka');

require_once __DIR__ . '/mail_helper.php';

$messages_file = "messages.json";
$settings_file = "settings.json";
$banned_file   = "banned_users.json";
$settings = loadSiteSettings($settings_file);
$admin_pass = $settings['admin_pass'] ?? "Tarbo123";

/* ============ HELPERS ============ */
function loadMessages($f) {
    $d = file_exists($f) ? json_decode(file_get_contents($f), true) : [];
    return is_array($d) ? $d : [];
}
function saveMessages($f, $msgs) {
    file_put_contents($f, json_encode(array_values($msgs), JSON_PRETTY_PRINT|JSON_UNESCAPED_UNICODE));
}
function loadBannedData($f) {
    $d = file_exists($f) ? json_decode(file_get_contents($f), true) : [];
    return [
        'ips'   => is_array($d['ips'] ?? null) ? $d['ips'] : [],
        'names' => is_array($d['names'] ?? null) ? $d['names'] : []
    ];
}
function saveBannedData($f, $data) {
    file_put_contents($f, json_encode($data, JSON_PRETTY_PRINT|JSON_UNESCAPED_UNICODE));
}

/* ============ ADMIN LOGIN ============ */
if (isset($_POST['admin_pw'])) {
    if ($_POST['admin_pw'] === $admin_pass) {
        $_SESSION['admin_ok'] = true;
        if (!empty($_POST['admin_remember'])) {
            setcookie('schat_admin_remember', md5($admin_pass), time() + (86400 * 30), "/");
        } else {
            setcookie('schat_admin_remember', '', time() - 3600, "/");
        }
        logAuditAction("Admin Login", "এডমিন প্যানেলে সফলভাবে প্রবেশ করা হয়েছে", $settings_file);
        header('Location: admin.php');
        exit;
    } else {
        $_SESSION['admin_err'] = 'পাসওয়ার্ড ভুল!';
        logAuditAction("Admin Login Failed", "ভুল পাসওয়ার্ড দিয়ে প্রবেশ করার চেষ্টা করা হয়েছিল", $settings_file);
        header('Location: admin.php');
        exit;
    }
}
if (empty($_SESSION['admin_ok']) && !empty($_COOKIE['schat_admin_remember'])) {
    if ($_COOKIE['schat_admin_remember'] === md5($admin_pass)) {
        $_SESSION['admin_ok'] = true;
    }
}
if (isset($_GET['admin_logout'])) {
    unset($_SESSION['admin_ok']);
    setcookie('schat_admin_remember', '', time() - 3600, "/");
    header('Location: admin.php');
    exit;
}

/* ============ ADMIN ACTIONS (only if logged in) ============ */
if (!empty($_SESSION['admin_ok']) && $_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';
    $id     = isset($_POST['msg_id']) ? (int)$_POST['msg_id'] : -1;
    $msgs   = loadMessages($messages_file);

    if ($action === 'toggle_hidden') {
        foreach ($msgs as &$m) {
            if ($m['id'] === $id) { $m['hidden'] = !($m['hidden'] ?? false); break; }
        }
        saveMessages($messages_file, $msgs);
    } elseif ($action === 'toggle_pin') {
        foreach ($msgs as &$m) {
            if ($m['id'] === $id) { $m['pinned'] = !($m['pinned'] ?? false); break; }
        }
        saveMessages($messages_file, $msgs);
    } elseif ($action === 'toggle_archive') {
        foreach ($msgs as &$m) {
            if ($m['id'] === $id) { $m['archived'] = !($m['archived'] ?? false); break; }
        }
        saveMessages($messages_file, $msgs);
    } elseif ($action === 'add_tag') {
        $tag = trim($_POST['tag'] ?? '');
        if ($tag) {
            foreach ($msgs as &$m) {
                if ($m['id'] === $id) {
                    $m['tags'] = $m['tags'] ?? [];
                    if (!in_array($tag, $m['tags'])) $m['tags'][] = $tag;
                    break;
                }
            }
            saveMessages($messages_file, $msgs);
        }
    } elseif ($action === 'remove_tag') {
        $tag = trim($_POST['tag'] ?? '');
        foreach ($msgs as &$m) {
            if ($m['id'] === $id) {
                $m['tags'] = array_values(array_filter($m['tags'] ?? [], fn($t)=>$t!==$tag));
                break;
            }
        }
        saveMessages($messages_file, $msgs);
    } elseif ($action === 'soft_delete') {
        foreach ($msgs as &$m) {
            if ($m['id'] === $id) { $m['hidden'] = true; $m['archived'] = true; break; }
        }
        saveMessages($messages_file, $msgs);
    } elseif ($action === 'hard_delete') {
        $msgs = array_values(array_filter($msgs, fn($m) => $m['id'] !== $id));
        saveMessages($messages_file, $msgs);
    } elseif ($action === 'restore') {
        foreach ($msgs as &$m) {
            if ($m['id'] === $id) { $m['hidden'] = false; $m['archived'] = false; break; }
        }
        saveMessages($messages_file, $msgs);
    } elseif ($action === 'edit_message') {
        $newName     = trim($_POST['name'] ?? '');
        $newContent  = trim($_POST['content'] ?? '');
        $newDatetime = trim($_POST['datetime'] ?? '');
        
        if ($id >= 0 && $newContent !== '') {
            foreach ($msgs as &$m) {
                if ($m['id'] === $id) {
                    if ($newName !== '') $m['name'] = $newName;
                    $m['content'] = $newContent;
                    if ($newDatetime !== '') {
                        $ts = strtotime($newDatetime);
                        if ($ts !== false && $ts > 0) {
                            $m['time'] = $ts;
                        }
                    }
                    $m['edited_by_admin'] = true;
                    break;
                }
            }
            saveMessages($messages_file, $msgs);
            logAuditAction("Message Edited", "বার্তা #{$id} এর লেখা/তারিখ/সময় এডমিন থেকে এডিট করা হয়েছে", $settings_file);
            $_SESSION['admin_msg'] = "বার্তা #{$id} এর তথ্য ও সময় সফলভাবে সম্পাদন (Edit) করা হয়েছে!";
        }
        header('Location: admin.php' . (!empty($_POST['redirect_tab']) ? '#tab-' . $_POST['redirect_tab'] : ''));
        exit;
    } elseif ($action === 'ban_user') {
        $nameToBan = trim($_POST['name_to_ban'] ?? '');
        if ($nameToBan) {
            $banData = loadBannedData($banned_file);
            if (!in_array($nameToBan, $banData['names'], true)) {
                $banData['names'][] = $nameToBan;
                saveBannedData($banned_file, $banData);
                $_SESSION['admin_msg'] = "'{$nameToBan}' কে চ্যাট থেকে সফলভাবে ব্যান করা হয়েছে!";
            }
        }
        header('Location: admin.php#tab-ban-manager');
        exit;
    } elseif ($action === 'unban_user') {
        $target = trim($_POST['target'] ?? '');
        $type   = $_POST['type'] ?? 'name';
        $banData = loadBannedData($banned_file);
        if ($type === 'ip') {
            $banData['ips'] = array_values(array_filter($banData['ips'], fn($i)=>$i!==$target));
        } else {
            $banData['names'] = array_values(array_filter($banData['names'], fn($n)=>$n!==$target));
        }
        saveBannedData($banned_file, $banData);
        $_SESSION['admin_msg'] = "ব্যান তুলে নেওয়া হয়েছে!";
        header('Location: admin.php#tab-ban-manager');
        exit;
    } elseif ($action === 'add_ban_manual') {
        $ip = trim($_POST['ip_address'] ?? '');
        $name = trim($_POST['username'] ?? '');
        $banData = loadBannedData($banned_file);
        if ($ip && filter_var($ip, FILTER_VALIDATE_IP)) {
            if (!in_array($ip, $banData['ips'], true)) $banData['ips'][] = $ip;
        }
        if ($name) {
            if (!in_array($name, $banData['names'], true)) $banData['names'][] = $name;
        }
        saveBannedData($banned_file, $banData);
        $_SESSION['admin_msg'] = "ব্যান তালিকা আপডেট হয়েছে!";
        header('Location: admin.php#tab-ban-manager');
        exit;
    } elseif ($action === 'toggle_verified') {
        $nameToVerify = trim($_POST['target_user'] ?? '');
        if ($nameToVerify !== '') {
            $settings = loadSiteSettings($settings_file);
            $verified = $settings['verified_users'] ?? [];
            if (!is_array($verified)) $verified = [];
            
            $foundIndex = -1;
            foreach ($verified as $idx => $vName) {
                if (mb_strtolower($vName) === mb_strtolower($nameToVerify)) {
                    $foundIndex = $idx;
                    break;
                }
            }
            if ($foundIndex >= 0) {
                array_splice($verified, $foundIndex, 1);
                $_SESSION['admin_msg'] = "'{$nameToVerify}' এর ব্লু ভেরিফাইড ব্যাজ সরিয়ে ফেলা হয়েছে!";
                logAuditAction("Verified Badge Removed", "'{$nameToVerify}' এর ব্লু ভেরিফাইড সরিয়ে নেওয়া হয়েছে", $settings_file);
            } else {
                $verified[] = $nameToVerify;
                $_SESSION['admin_msg'] = "'{$nameToVerify}' কে সফলভাবে ব্লু ভেরিফাইড ব্যাজ সেট করা হয়েছে! ✔️";
                logAuditAction("Verified Badge Granted", "'{$nameToVerify}' কে ব্লু ভেরিফাইড ব্যাজ দেওয়া হয়েছে", $settings_file);
            }
            $settings['verified_users'] = array_values(array_unique($verified));
            saveSiteSettings($settings_file, $settings);
        }
        $tabRef = $_POST['redirect_tab'] ?? 'users';
        header('Location: admin.php#tab-' . $tabRef);
        exit;
    } elseif ($action === 'add_verified_user') {
        $nameToVerify = trim($_POST['username'] ?? '');
        if ($nameToVerify !== '') {
            $settings = loadSiteSettings($settings_file);
            $verified = $settings['verified_users'] ?? [];
            if (!is_array($verified)) $verified = [];
            $already = false;
            foreach ($verified as $vName) {
                if (mb_strtolower($vName) === mb_strtolower($nameToVerify)) {
                    $already = true;
                    break;
                }
            }
            if (!$already) {
                $verified[] = $nameToVerify;
                $settings['verified_users'] = array_values(array_unique($verified));
                saveSiteSettings($settings_file, $settings);
                logAuditAction("Verified Badge Added", "'{$nameToVerify}' কে ব্লু ভেরিফাইড দেওয়া হয়েছে", $settings_file);
                $_SESSION['admin_msg'] = "'{$nameToVerify}' কে ব্লু ভেরিফাইড ইউজার হিসেবে যোগ করা হয়েছে! ✔️";
            }
        }
        header('Location: admin.php#tab-users');
        exit;
    } elseif ($action === 'save_announcement') {
        $settings = loadSiteSettings($settings_file);
        $settings['announcement_enabled'] = !empty($_POST['announcement_enabled']);
        $settings['announcement_text']    = trim($_POST['announcement_text'] ?? '');
        $settings['announcement_type']    = trim($_POST['announcement_type'] ?? 'info');
        saveSiteSettings($settings_file, $settings);
        $_SESSION['admin_msg'] = 'ব্রডকাস্ট নোটিশ আপডেট করা হয়েছে!';
        header('Location: admin.php#tab-broadcast');
        exit;
    } elseif ($action === 'download_backup') {
        header('Content-Type: application/json');
        header('Content-Disposition: attachment; filename="chat_backup_' . date('Y-m-d_H-i-s') . '.json"');
        echo file_get_contents($messages_file);
        exit;
    } elseif ($action === 'bulk_action') {
        $subAction = $_POST['sub_action'] ?? '';
        $ids = isset($_POST['ids']) ? array_map('intval', (array)$_POST['ids']) : [];
        if ($ids) {
            foreach ($msgs as &$m) {
                if (in_array($m['id'], $ids, true)) {
                    switch ($subAction) {
                        case 'pin':         $m['pinned']   = true;  break;
                        case 'unpin':       $m['pinned']   = false; break;
                        case 'hide':        $m['hidden']   = true;  break;
                        case 'unhide':      $m['hidden']   = false; break;
                        case 'archive':     $m['archived'] = true;  break;
                        case 'unarchive':   $m['archived'] = false; break;
                        case 'soft_delete': $m['hidden'] = true; $m['archived'] = true; break;
                        case 'restore':     $m['hidden'] = false; $m['archived'] = false; break;
                    }
                }
            }
            if ($subAction === 'hard_delete') {
                $msgs = array_values(array_filter($msgs, fn($m) => !in_array($m['id'], $ids, true)));
            }
            saveMessages($messages_file, $msgs);
        }
    } elseif ($action === 'save_settings') {
        $settings = loadSiteSettings($settings_file);
        $settings['email_notify_enabled'] = !empty($_POST['email_notify_enabled']);
        $settings['admin_email']          = trim($_POST['admin_email'] ?? '');
        $settings['sender_title']         = trim($_POST['sender_title'] ?? 'Simple Chat Admin Alert');
        $settings['mail_mode']            = trim($_POST['mail_mode'] ?? 'formsubmit');
        $settings['web3forms_key']        = trim($_POST['web3forms_key'] ?? '');
        $settings['bad_words']            = trim($_POST['bad_words'] ?? '');
        
        $settings['smtp_enabled']         = ($settings['mail_mode'] === 'smtp');
        $settings['smtp_host']            = trim($_POST['smtp_host'] ?? 'smtp.gmail.com');
        $settings['smtp_port']            = (int)($_POST['smtp_port'] ?? 587);
        $settings['smtp_crypto']          = strtolower(trim($_POST['smtp_crypto'] ?? 'tls'));
        $settings['smtp_user']            = trim($_POST['smtp_user'] ?? '');
        if (isset($_POST['smtp_pass']) && $_POST['smtp_pass'] !== '') {
            $settings['smtp_pass']        = $_POST['smtp_pass'];
        }

        $settings['telegram_enabled']     = !empty($_POST['telegram_enabled']);
        $settings['telegram_bot_token']   = trim($_POST['telegram_bot_token'] ?? '');
        $settings['telegram_chat_id']     = trim($_POST['telegram_chat_id'] ?? '');
        
        saveSiteSettings($settings_file, $settings);
        $_SESSION['admin_msg'] = 'ইমেইল, টেলিগ্রাম নোটিফিকেশন ও অটো-মডারেশন সেটিংস সংরক্ষণ করা হয়েছে।';
        header('Location: admin.php#tab-settings');
        exit;
    } elseif ($action === 'send_test_email') {
        $settings = loadSiteSettings($settings_file);
        $to = filter_var(trim($settings['admin_email'] ?? ''), FILTER_VALIDATE_EMAIL);
        if ($to) {
            $title = !empty($settings['sender_title']) ? $settings['sender_title'] : 'Simple Chat';
            $subject = "🧪 টেস্ট ইমেইল নোটিফিকেশন - " . $title;
            $modeNames = [
                'formsubmit' => 'FormSubmit.co API (১০০% ফ্রী)',
                'web3forms'  => 'Web3Forms API',
                'smtp'       => 'Direct Socket SMTP',
                'native'     => 'Local PHP mail()'
            ];
            $modeName = $modeNames[$settings['mail_mode'] ?? 'formsubmit'] ?? 'FormSubmit.co API';
            
            $body = "এটি অ্যাডমিন প্যানেল থেকে পাঠানো একটি টেস্ট ইমেইল নোটিফিকেশন।\n\n";
            $body .= "স্ট্যাটাস: ইমেইল নোটিফিকেশন সক্রিয় রয়েছে!\n";
            $body .= "প্রেরণের সময়: " . date('d M Y, H:i:s') . "\n";
            $body .= "মেইল সার্ভিস মাধ্যম: " . $modeName . "\n\n";
            $body .= "—\nSimple Chat Admin System";
            
            try {
                $sent = dispatchMail($to, $subject, $body, $settings);
                $settings['last_notified_at'] = date('Y-m-d H:i:s');
                $settings['last_mail_status'] = 'টেস্ট ইমেইল সফলভাবে প্রেরিত (' . $modeName . ')';
                saveSiteSettings($settings_file, $settings);
                $_SESSION['admin_msg'] = 'টেস্ট ইমেইল সফলভাবে পাঠানো হয়েছে (' . $modeName . ')! আপনার ইনবক্স/স্প্যাম ফোল্ডার চেক করুন। (FormSubmit এর ক্ষেত্রে প্রথমবার ইমেইলে পাওয়া Active লিংক এ ক্লিক করুন)';
            } catch (Exception $e) {
                $settings['last_notified_at'] = date('Y-m-d H:i:s');
                $settings['last_mail_status'] = 'ব্যর্থ: ' . $e->getMessage();
                saveSiteSettings($settings_file, $settings);
                $_SESSION['admin_err_msg'] = 'ইমেইল প্রেরণে ব্যর্থ: ' . $e->getMessage();
            }
        } else {
            $_SESSION['admin_err_msg'] = 'অনুরোধ ব্যর্থ: অনুগ্রহ করে একটি বৈধ এডমিন ইমেইল ঠিকানা প্রদান করুন।';
        }
        header('Location: admin.php#tab-settings');
        exit;
    } elseif ($action === 'send_test_telegram') {
        $settings = loadSiteSettings($settings_file);
        $token  = trim($settings['telegram_bot_token'] ?? '');
        $chatId = trim($settings['telegram_chat_id'] ?? '');
        if ($token && $chatId) {
            try {
                sendTelegramNotification($token, $chatId, "Admin Tester", "🧪 এটি টেলিগ্রাম বট নোটিফিকেশন টেস্ট বার্তা। আপনার সার্ভিস সঠিকভাবে সক্রিয় রয়েছে!");
                $_SESSION['admin_msg'] = 'টেলিগ্রাম ইনস্ট্যান্ট টেস্ট বার্তা সফলভাবে পাঠানো হয়েছে!';
            } catch (Exception $e) {
                $_SESSION['admin_err_msg'] = 'টেলিগ্রাম বার্তা প্রেরণে ব্যর্থ: ' . $e->getMessage();
            }
        } else {
            $_SESSION['admin_err_msg'] = 'অনুরোধ ব্যর্থ: অনুগ্রহ করে টেলিগ্রাম বট টোকেন এবং চ্যাট আইডি প্রদান করুন।';
        }
        header('Location: admin.php#tab-settings');
        exit;
    } elseif ($action === 'save_security_settings') {
        $settings = loadSiteSettings($settings_file);
        $newAdminPw  = trim($_POST['new_admin_pass'] ?? '');
        $newOpenPw   = trim($_POST['new_open_pass'] ?? '');
        $newRedirPw  = trim($_POST['new_redirect_pass'] ?? '');
        $newRedirUrl = trim($_POST['new_redirect_url'] ?? '');
        $newTimeout  = (int)($_POST['logout_timeout'] ?? 120);
        $maintMode   = !empty($_POST['maintenance_mode']);
        $maintMsg    = trim($_POST['maintenance_msg'] ?? '');

        if ($newAdminPw !== '') {
            $settings['admin_pass'] = $newAdminPw;
        }
        if ($newOpenPw !== '') {
            $settings['open_pass'] = $newOpenPw;
        }
        if ($newRedirPw !== '') {
            $settings['redirect_pass'] = $newRedirPw;
        }
        if ($newRedirUrl !== '') {
            $settings['redirect_url'] = $newRedirUrl;
        }
        $settings['logout_timeout']   = max(30, $newTimeout);
        $settings['maintenance_mode'] = $maintMode;
        $settings['maintenance_msg']  = $maintMsg;

        saveSiteSettings($settings_file, $settings);
        logAuditAction("সিকিউরিটি ও পাসওয়ার্ড আপডেট", "পাসওয়ার্ড ও অ্যাক্সেস কন্ট্রোল সেটিংস হালনাগাদ করা হয়েছে", $settings_file);
        $_SESSION['admin_msg'] = 'পাসওয়ার্ড, অ্যাক্সেস কন্ট্রোল ও মেইনটেন্যান্স সেটিংস সফলভাবে আপডেট হয়েছে!';
        header('Location: admin.php#tab-security');
        exit;
    } elseif ($action === 'purge_all_messages') {
        saveMessages($messages_file, []);
        logAuditAction("বার্তা মুছুন (Clear All Messages)", "সকল চ্যাট বার্তা স্থায়ীভাবে মুছে ফেলা হয়েছে", $settings_file);
        $_SESSION['admin_msg'] = 'সকল চ্যাট বার্তা সফলভাবে মুছে ফেলা হয়েছে!';
        header('Location: admin.php#tab-all-msgs');
        exit;
    }

    if ($action === 'bulk_action' || $action === 'hard_delete') {
        header('Location: admin.php#tab-all-msgs');
    } else {
        header('Location: admin.php#msg-'.$id);
    }
    exit;
}

/* ============ LOAD DATA ============ */
$isAdmin = !empty($_SESSION['admin_ok']);
$adminErr = $_SESSION['admin_err'] ?? '';
unset($_SESSION['admin_err']);

$adminNotice = $_SESSION['admin_msg'] ?? '';
$adminErrNotice = $_SESSION['admin_err_msg'] ?? '';
unset($_SESSION['admin_msg'], $_SESSION['admin_err_msg']);

$messages = $isAdmin ? loadMessages($messages_file) : [];
$allMsgsRev = array_reverse(array_values($messages));
$settings = $isAdmin ? loadSiteSettings($settings_file) : [];
$bannedData = $isAdmin ? loadBannedData($banned_file) : ['ips'=>[],'names'=>[]];

// Stats
$totalMessages = count($messages);
$todayStr = date('Y-m-d');
$todayMessages = 0;
$uniqueNames = [];
foreach ($messages as $m) {
    if (date('Y-m-d', $m['time']) === $todayStr) $todayMessages++;
    $nm = $m['name'] ?? '';
    if ($nm) $uniqueNames[$nm] = ($uniqueNames[$nm] ?? 0) + 1;
}
arsort($uniqueNames);
$hiddenCount   = count(array_filter($messages, fn($m)=>($m['hidden']??false)===true));
$pinnedCount   = count(array_filter($messages, fn($m)=>($m['pinned']??false)===true));
$archivedCount = count(array_filter($messages, fn($m)=>($m['archived']??false)===true));

/* Helper function to render uniform message card */
function renderAdminMsgCard($m) {
    $mid      = $m['id'];
    $hidden   = $m['hidden']   ?? false;
    $pinned   = $m['pinned']   ?? false;
    $archived = $m['archived'] ?? false;
    $tags     = $m['tags']     ?? [];
    $name     = $m['name']     ?? '—';
    $content  = $m['content']  ?? '';
    $timeStr  = date('d M Y, H:i', $m['time']);
    $classes  = 'msg-card'.($pinned?' pinned-card':'').($hidden?' hidden-card':'').($archived?' archived-card':'');
    $initial  = (mb_strlen($name) > 0 && $name !== '—') ? mb_strtoupper(mb_substr($name, 0, 1)) : '?';
    global $settings;
    $vListLower = array_map('mb_strtolower', $settings['verified_users'] ?? []);
    $isVerifiedSender = in_array(mb_strtolower($name), $vListLower, true);
    ?>
    <div class="<?= $classes ?>" id="msg-<?= $mid ?>"
         data-id="<?= $mid ?>"
         data-name="<?= htmlspecialchars(mb_strtolower($name)) ?>"
         data-text="<?= htmlspecialchars(mb_strtolower($content)) ?>"
         data-time="<?= $m['time'] ?>"
         data-hidden="<?= $hidden?'1':'0' ?>"
         data-pinned="<?= $pinned?'1':'0' ?>"
         data-archived="<?= $archived?'1':'0' ?>">
      <div class="msg-card-header">
        <label class="msg-check-wrap" title="সিলেক্ট করুন">
          <input type="checkbox" class="msg-check" form="bulkActionForm" name="ids[]" value="<?= $mid ?>">
          <span class="custom-check"></span>
        </label>
        <span class="msg-avatar"><?= htmlspecialchars($initial) ?></span>
        <span class="msg-sender"><?= htmlspecialchars($name) ?><?= $isVerifiedSender ? getInstagramVerifiedBadgeSvg() : '' ?></span>
        <span class="msg-time"><i class="fi fi-rr-clock"></i> <?= $timeStr ?></span>
        <span class="msg-id">#<?= $mid ?></span>
        
        <div class="header-badges">
          <?php if($pinned): ?><span class="badge badge-yellow"><i class="fi fi-rr-bookmark"></i> Pinned</span><?php endif; ?>
          <?php if($hidden): ?><span class="badge badge-red"><i class="fi fi-rr-eye-crossed"></i> Hidden</span><?php endif; ?>
          <?php if($archived): ?><span class="badge badge-orange"><i class="fi fi-rr-box"></i> Archived</span><?php endif; ?>
        </div>

        <div class="header-tools">
          <button type="button" class="tool-btn copy-btn" onclick="adminCopyText('<?= htmlspecialchars(addslashes($content)) ?>')" title="বার্তা কপি করুন">
            <i class="fi fi-rr-copy"></i>
          </button>
          <form method="POST" style="display:inline" onsubmit="return confirm('<?= htmlspecialchars(addslashes($name)) ?> কে চ্যাটে বার্তা পাঠানো থেকে ব্যান করবেন?')">
            <input type="hidden" name="action" value="ban_user">
            <input type="hidden" name="name_to_ban" value="<?= htmlspecialchars($name) ?>">
            <button class="tool-btn ban-btn" type="submit" title="প্রেরককে ব্যান করুন" style="color:var(--red)">
              <i class="fi fi-rr-ban"></i>
            </button>
          </form>
          <form method="POST" class="quick-del-form" onsubmit="return confirm('বার্তাটি স্থায়ীভাবে মুছে ফেলবেন? এই কাজটি আর ফেরানো যাবে না!')">
            <input type="hidden" name="action" value="hard_delete">
            <input type="hidden" name="msg_id" value="<?= $mid ?>">
            <button class="tool-btn quick-del-btn" type="submit" title="সরাসরি মুছে ফেলুন">
              <i class="fi fi-rr-trash"></i>
            </button>
          </form>
        </div>
      </div>

      <div class="msg-body"><?= htmlspecialchars($content) ?></div>

      <?php if(!empty($tags)): ?>
      <div class="msg-tags">
        <?php foreach($tags as $tag): ?>
        <form method="POST" style="display:inline">
          <input type="hidden" name="action" value="remove_tag">
          <input type="hidden" name="msg_id" value="<?= $mid ?>">
          <input type="hidden" name="tag" value="<?= htmlspecialchars($tag) ?>">
          <button type="submit" class="badge badge-teal badge-rm" title="ট্যাগ সরান">
            <i class="fi fi-rr-label"></i> <?= htmlspecialchars($tag) ?> <i class="fi fi-rr-cross-small"></i>
          </button>
        </form>
        <?php endforeach; ?>
      </div>
      <?php endif; ?>

      <div class="msg-actions-bar">
        <form method="POST" style="display:inline">
          <input type="hidden" name="action" value="toggle_pin">
          <input type="hidden" name="msg_id" value="<?= $mid ?>">
          <button class="action-btn" type="submit">
            <?= $pinned ? '<i class="fi fi-rr-bookmark"></i> Unpin' : '<i class="fi fi-rr-bookmark"></i> Pin' ?>
          </button>
        </form>
        <form method="POST" style="display:inline">
          <input type="hidden" name="action" value="toggle_hidden">
          <input type="hidden" name="msg_id" value="<?= $mid ?>">
          <button class="action-btn" type="submit">
            <?= $hidden ? '<i class="fi fi-rr-eye"></i> Unhide' : '<i class="fi fi-rr-eye-crossed"></i> Hide' ?>
          </button>
        </form>
        <form method="POST" style="display:inline">
          <input type="hidden" name="action" value="toggle_archive">
          <input type="hidden" name="msg_id" value="<?= $mid ?>">
          <button class="action-btn" type="submit">
            <?= $archived ? '<i class="fi fi-rr-upload"></i> Unarchive' : '<i class="fi fi-rr-box"></i> Archive' ?>
          </button>
        </form>
        <button class="action-btn" type="button" onclick="toggleTagInput(<?= $mid ?>)">
          <i class="fi fi-rr-label"></i> Tag
        </button>
        <button class="action-btn warning" type="button" onclick="toggleEditCard(<?= $mid ?>)" style="background:rgba(240,136,62,.15);color:#f0883e;border:1px solid rgba(240,136,62,.4)">
          <i class="fi fi-rr-edit"></i> সম্পাদনা (Edit)
        </button>
        <form method="POST" style="display:inline" onsubmit="return confirm('বার্তাটি লুকাবেন এবং আর্কাইভ করবেন?')">
          <input type="hidden" name="action" value="soft_delete">
          <input type="hidden" name="msg_id" value="<?= $mid ?>">
          <button class="action-btn danger" type="submit"><i class="fi fi-rr-trash"></i> Soft Delete</button>
        </form>
        <form method="POST" style="display:inline" onsubmit="return confirm('বার্তাটি স্থায়ীভাবে মুছে ফেলবেন?')">
          <input type="hidden" name="action" value="hard_delete">
          <input type="hidden" name="msg_id" value="<?= $mid ?>">
          <button class="action-btn danger-solid" type="submit"><i class="fi fi-rr-cross-circle"></i> স্থায়ী মুছুন</button>
        </form>
        <?php if($hidden||$archived): ?>
        <form method="POST" style="display:inline">
          <input type="hidden" name="action" value="restore">
          <input type="hidden" name="msg_id" value="<?= $mid ?>">
          <button class="action-btn success" type="submit"><i class="fi fi-rr-undo"></i> Restore</button>
        </form>
        <?php endif; ?>
      </div>

      <form method="POST" class="tag-input-wrap" id="tag-input-<?= $mid ?>">
        <input type="hidden" name="action" value="add_tag">
        <input type="hidden" name="msg_id" value="<?= $mid ?>">
        <input type="text" name="tag" class="tag-in" placeholder="ট্যাগ লিখুন..." maxlength="20" required>
        <button class="action-btn success" type="submit"><i class="fi fi-rr-check"></i> যোগ করুন</button>
      </form>

      <!-- Edit Form Card -->
      <form method="POST" class="edit-card-wrap" id="edit-card-<?= $mid ?>" style="display:none;margin-top:12px;padding:14px;background:var(--bg2);border:1px solid var(--border);border-radius:10px;box-shadow:var(--shadow)">
        <input type="hidden" name="action" value="edit_message">
        <input type="hidden" name="msg_id" value="<?= $mid ?>">
        <div style="font-weight:600;font-size:.9rem;color:var(--text);margin-bottom:10px;display:flex;align-items:center;gap:6px">
          <i class="fi fi-rr-edit" style="color:#f0883e"></i> বার্তা ও সময় সম্পাদনা করুন (Edit Message & Timestamp)
        </div>
        <div style="display:flex;gap:12px;flex-wrap:wrap;margin-bottom:10px">
          <div style="flex:1;min-width:140px">
            <label style="font-size:.78rem;color:var(--muted);display:block;margin-bottom:4px;font-weight:600">প্রেরকের নাম (Sender Name)</label>
            <input type="text" name="name" class="setting-input" value="<?= htmlspecialchars($name) ?>" style="width:100%" required>
          </div>
          <div style="flex:1;min-width:200px">
            <label style="font-size:.78rem;color:var(--muted);display:block;margin-bottom:4px;font-weight:600">তারিখ ও সময় (Date & Time)</label>
            <input type="datetime-local" name="datetime" class="setting-input" value="<?= date('Y-m-d\TH:i', $m['time']) ?>" style="width:100%" required>
          </div>
        </div>
        <div style="margin-bottom:12px">
          <label style="font-size:.78rem;color:var(--muted);display:block;margin-bottom:4px;font-weight:600">বার্তা (Message Content)</label>
          <textarea name="content" class="setting-input" rows="2" style="width:100%;resize:vertical;line-height:1.5" required><?= htmlspecialchars($content) ?></textarea>
        </div>
        <div style="display:flex;gap:8px;justify-content:flex-end">
          <button class="action-btn" type="button" onclick="toggleEditCard(<?= $mid ?>)">বাতিল</button>
          <button class="action-btn success" type="submit" style="padding:8px 16px;font-weight:600"><i class="fi fi-rr-check"></i> সেভ করুন (Save Changes)</button>
        </div>
      </form>
    </div>
    <?php
}
?>
<!DOCTYPE html>
<html lang="bn">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width,initial-scale=1">
<title>Admin Panel · Simple Chat</title>
<link href="https://fonts.googleapis.com/css2?family=Tiro+Bangla:ital@0;1&display=swap" rel="stylesheet">
<link rel="stylesheet" href="https://cdn-uicons.flaticon.com/2.6.0/uicons-regular-rounded/css/uicons-regular-rounded.css">
<style>
/* Base Reset & Variables */
*, *::before, *::after { box-sizing: border-box; margin: 0; padding: 0; }
:root {
  --bg: #0d1117;
  --bg2: #161b22;
  --bg3: #1c2433;
  --border: #2a3444;
  --border-focus: #f0883e;
  --text: #e6edf3;
  --muted: #8b949e;
  --teal: #00b89c;
  --teal-d: #007a68;
  --teal-g: rgba(0,184,156,.2);
  --blue: #58a6ff;
  --purple: #bc8cff;
  --orange: #f0883e;
  --green: #3fb950;
  --red: #f85149;
  --yellow: #e3b341;
  --shadow: 0 8px 32px rgba(0,0,0,.45);
  --radius-sm: 8px;
  --radius-md: 14px;
  --radius-lg: 20px;
}
html, body { height: 100%; }
body {
  font-family: 'Tiro Bangla', serif;
  background: var(--bg);
  color: var(--text);
  min-height: 100vh;
  line-height: 1.5;
}

.fi { line-height: 1; vertical-align: middle; display: inline-flex; align-items: center; justify-content: center; }

/* ======= LOGIN PAGE ======= */
.admin-login {
  display: flex; align-items: center; justify-content: center; min-height: 100vh;
  background: radial-gradient(ellipse 70% 50% at 50% 0%, #1a0d2e 0%, var(--bg) 70%); padding: 16px;
}
.login-card {
  width: min(420px, 100%); background: rgba(22, 27, 34, 0.92); border: 1px solid var(--border);
  border-radius: 24px; padding: 40px 32px; backdrop-filter: blur(20px); box-shadow: var(--shadow);
  animation: slideUp .5s cubic-bezier(.16,1,.3,1) both;
}
@keyframes slideUp { from { transform: translateY(24px); opacity: 0; } to { transform: translateY(0); opacity: 1; } }
.login-badge {
  width: 64px; height: 64px; background: linear-gradient(135deg, var(--orange), #c0392b); border-radius: 18px;
  display: flex; align-items: center; justify-content: center; font-size: 1.8rem; margin: 0 auto 20px;
  color: #fff; box-shadow: 0 0 28px rgba(240,136,62,.4);
}
.login-title {
  text-align: center; font-size: 1.4rem; font-weight: 700; margin-bottom: 4px;
  background: linear-gradient(135deg, #fff, var(--orange)); -webkit-background-clip: text; -webkit-text-fill-color: transparent; background-clip: text;
}
.login-sub { text-align: center; font-size: .88rem; color: var(--muted); margin-bottom: 28px; }
.err-box {
  display: flex; align-items: center; gap: 10px; padding: 11px 14px; background: rgba(248,81,73,.15);
  border: 1px solid rgba(248,81,73,.35); border-radius: 10px; color: #ffb4b4; font-size: .86rem; margin-bottom: 20px; animation: shake .35s;
}
.success-box {
  display: flex; align-items: center; gap: 10px; padding: 11px 14px; background: rgba(63,185,80,.15);
  border: 1px solid rgba(63,185,80,.35); border-radius: 10px; color: #7ee787; font-size: .88rem; margin-bottom: 20px; animation: slideUp .3s ease;
}
@keyframes shake { 0%, 100% { transform: translateX(0); } 25% { transform: translateX(-6px); } 75% { transform: translateX(6px); } }

.field-wrap { position: relative; margin-bottom: 20px; }
.field-wrap > .fi { position: absolute; left: 14px; top: 50%; transform: translateY(-50%); font-size: 1.1rem; color: var(--muted); pointer-events: none; }
.field-in {
  width: 100%; padding: 13px 44px 13px 44px; background: var(--bg2); border: 1px solid var(--border);
  border-radius: 12px; color: var(--text); font-size: .95rem; font-family: inherit; transition: border-color .2s, box-shadow .2s;
}
.field-in:focus { outline: none; border-color: var(--orange); box-shadow: 0 0 0 3px rgba(240,136,62,.15); }
.eye-btn { position: absolute; right: 12px; top: 50%; transform: translateY(-50%); background: none; border: none; color: var(--muted); font-size: 1.1rem; cursor: pointer; padding: 6px; display: flex; align-items: center; justify-content: center; transition: color .2s; }
.eye-btn:hover { color: var(--text); }
.btn-admin-login {
  width: 100%; padding: 13px; background: linear-gradient(135deg, var(--orange), #c0392b); border: none; border-radius: 12px;
  color: #fff; font-size: 1rem; font-weight: 600; font-family: inherit; cursor: pointer; display: inline-flex; align-items: center; justify-content: center; gap: 8px; transition: transform .2s, opacity .2s, box-shadow .2s; box-shadow: 0 4px 18px rgba(240,136,62,.3);
}
.btn-admin-login:hover { transform: translateY(-2px); box-shadow: 0 6px 24px rgba(240,136,62,.4); }

/* ======= ADMIN ROOT ======= */
.admin-root { display: flex; flex-direction: column; min-height: 100vh; }
.topnav {
  display: flex; align-items: center; gap: 12px; padding: 10px 24px; background: rgba(22, 27, 34, 0.95);
  backdrop-filter: blur(12px); border-bottom: 1px solid var(--border); position: sticky; top: 0; z-index: 100;
}
.nav-logo {
  width: 32px; height: 32px; background: linear-gradient(135deg, var(--orange), #c0392b); border-radius: 10px;
  display: flex; align-items: center; justify-content: center; font-size: 1rem; color: #fff; flex-shrink: 0; box-shadow: 0 2px 10px rgba(240,136,62,.3);
}
.nav-title { font-weight: 700; font-size: .95rem; flex: 1; display: flex; align-items: center; gap: 8px; }
.nav-badge { font-size: .7rem; padding: 2px 10px; background: rgba(240,136,62,.15); border: 1px solid rgba(240,136,62,.4); color: var(--orange); border-radius: 20px; display: inline-flex; align-items: center; gap: 4px; font-weight: 600; }
.nav-time { font-size: .78rem; color: var(--muted); display: flex; align-items: center; gap: 5px; }
.nav-links { display: flex; align-items: center; gap: 8px; }
.nav-link {
  text-decoration: none; color: var(--muted); font-size: .82rem; padding: 6px 12px; border: 1px solid var(--border);
  border-radius: 8px; transition: all .2s; display: inline-flex; align-items: center; gap: 6px; background: var(--bg2);
}
.nav-link:hover { color: var(--teal); border-color: var(--teal); background: var(--bg3); }
.nav-link.danger { color: var(--red); border-color: rgba(248,81,73,.3); }
.nav-link.danger:hover { border-color: var(--red); background: rgba(248,81,73,.12); }

.admin-main { padding: 24px; max-width: 1240px; width: 100%; margin: 0 auto; flex: 1; }

.stat-grid { display: grid; grid-template-columns: repeat(auto-fit, minmax(160px, 1fr)); gap: 14px; margin-bottom: 28px; }
.stat-card { background: var(--bg2); border: 1px solid var(--border); border-radius: var(--radius-md); padding: 18px; display: flex; flex-direction: column; gap: 6px; transition: border-color .2s, transform .2s; position: relative; overflow: hidden; }
.stat-card:hover { border-color: var(--orange); transform: translateY(-2px); }
.stat-icon { font-size: 1.4rem; margin-bottom: 2px; display: inline-flex; }
.stat-label { font-size: .75rem; color: var(--muted); text-transform: uppercase; letter-spacing: .5px; font-weight: 600; }
.stat-value { font-size: 1.85rem; font-weight: 700; line-height: 1.1; }
.stat-sub { font-size: .75rem; color: var(--muted); }
.c-teal { color: var(--teal); }
.c-blue { color: var(--blue); }
.c-green { color: var(--green); }
.c-orange { color: var(--orange); }
.c-red { color: var(--red); }
.c-yellow { color: var(--yellow); }

.tab-bar { display: flex; gap: 8px; margin-bottom: 22px; flex-wrap: wrap; border-bottom: 1px solid var(--border); padding-bottom: 12px; }
.tab-btn {
  padding: 8px 18px; background: var(--bg2); border: 1px solid var(--border); border-radius: var(--radius-lg);
  color: var(--muted); font-size: .86rem; font-family: inherit; font-weight: 600; cursor: pointer; transition: all .2s; display: inline-flex; align-items: center; gap: 7px;
}
.tab-btn:hover { background: rgba(240,136,62,.1); border-color: var(--orange); color: var(--orange); }
.tab-btn.active { background: linear-gradient(135deg, rgba(240,136,62,.2), rgba(192,57,43,.15)); border-color: var(--orange); color: var(--orange); box-shadow: 0 2px 10px rgba(240,136,62,.2); }
.tab-panel { display: none; }
.tab-panel.active { display: block; animation: fadeIn .3s ease; }
@keyframes fadeIn { from { opacity: 0; transform: translateY(6px); } to { opacity: 1; transform: translateY(0); } }

.section-header { display: flex; align-items: center; gap: 10px; margin-bottom: 16px; }
.section-title { font-size: 1rem; font-weight: 700; display: flex; align-items: center; gap: 8px; }
.section-count { font-size: .75rem; color: var(--orange); background: rgba(240,136,62,.12); border: 1px solid rgba(240,136,62,.3); padding: 2px 10px; border-radius: 20px; font-weight: 600; }
.section-line { flex: 1; height: 1px; background: var(--border); }

.search-bar { display: flex; gap: 10px; margin-bottom: 16px; flex-wrap: wrap; background: var(--bg2); padding: 12px; border: 1px solid var(--border); border-radius: var(--radius-md); }
.search-bar input, .search-bar select { padding: 9px 14px; background: var(--bg3); border: 1px solid var(--border); border-radius: var(--radius-sm); color: var(--text); font-size: .88rem; font-family: inherit; flex: 1; min-width: 140px; }
.search-bar input:focus, .search-bar select:focus { outline: none; border-color: var(--orange); }

.bulk-bar { display: none; align-items: center; gap: 12px; flex-wrap: wrap; background: var(--bg3); border: 1px solid var(--orange); border-radius: var(--radius-md); padding: 12px 16px; margin-bottom: 18px; position: sticky; top: 60px; z-index: 90; box-shadow: 0 8px 24px rgba(0,0,0,.4); }
.bulk-bar.show { display: flex; }
.bulk-select-all { display: inline-flex; align-items: center; gap: 8px; font-size: .85rem; color: var(--text); cursor: pointer; white-space: nowrap; font-weight: 600; }
.bulk-count { font-size: .82rem; color: var(--orange); font-weight: 700; white-space: nowrap; background: rgba(240,136,62,.15); padding: 3px 10px; border-radius: 12px; }
.bulk-actions { display: flex; gap: 6px; flex-wrap: wrap; margin-left: auto; }

.msg-card { background: var(--bg2); border: 1px solid var(--border); border-radius: var(--radius-md); padding: 16px 18px; margin-bottom: 12px; transition: border-color .2s, box-shadow .2s; scroll-margin-top: 80px; position: relative; }
.msg-card:hover { border-color: #3d4a5e; box-shadow: 0 6px 20px rgba(0,0,0,.3); }
.msg-card.pinned-card { border-color: rgba(227,179,65,.5); background: linear-gradient(180deg, rgba(227,179,65,.06) 0%, var(--bg2) 100%); }
.msg-card.hidden-card { opacity: .7; border-color: rgba(248,81,73,.35); background: linear-gradient(180deg, rgba(248,81,73,.05) 0%, var(--bg2) 100%); }
.msg-card.archived-card { border-style: dashed; border-color: rgba(240,136,62,.4); }

.msg-card-header { display: flex; align-items: center; gap: 10px; margin-bottom: 10px; flex-wrap: wrap; }
.msg-check { width: 18px; height: 18px; accent-color: var(--orange); cursor: pointer; }
.msg-avatar { width: 30px; height: 30px; border-radius: 50%; background: linear-gradient(135deg, var(--teal), var(--teal-d)); display: flex; align-items: center; justify-content: center; font-size: .82rem; font-weight: 700; color: #04231d; flex-shrink: 0; }
.msg-sender { font-weight: 700; color: var(--teal); font-size: .92rem; display: inline-flex; align-items: center; gap: 6px; }
.msg-time { font-size: .76rem; color: var(--muted); display: inline-flex; align-items: center; gap: 4px; }
.msg-id { font-size: .72rem; color: var(--muted); font-family: monospace; background: var(--bg3); padding: 1px 6px; border-radius: 4px; border: 1px solid var(--border); }

.header-badges { display: flex; align-items: center; gap: 6px; }
.header-tools { display: flex; align-items: center; gap: 4px; margin-left: auto; }
.tool-btn { width: 30px; height: 30px; border-radius: 8px; background: var(--bg3); border: 1px solid var(--border); color: var(--muted); cursor: pointer; display: inline-flex; align-items: center; justify-content: center; font-size: .85rem; transition: all .15s; }
.tool-btn:hover { color: var(--text); border-color: var(--muted); background: var(--border); }
.tool-btn.quick-del-btn:hover { background: rgba(248,81,73,.15); border-color: rgba(248,81,73,.4); color: var(--red); }
.tool-btn.ban-btn:hover { background: rgba(248,81,73,.2); border-color: var(--red); }

.msg-body { color: var(--text); font-size: .95rem; line-height: 1.6; word-break: break-word; margin-bottom: 12px; background: var(--bg); border-radius: 10px; padding: 12px 14px; border: 1px solid var(--border); }
.msg-tags { display: flex; gap: 6px; flex-wrap: wrap; margin-bottom: 12px; }
.msg-actions-bar { display: flex; gap: 6px; flex-wrap: wrap; align-items: center; }

.action-btn { padding: 7px 14px; background: var(--bg3); border: 1px solid var(--border); border-radius: var(--radius-sm); color: var(--text); font-size: .8rem; font-weight: 600; cursor: pointer; font-family: inherit; transition: all .15s; display: inline-flex; align-items: center; gap: 6px; }
.action-btn:hover { background: var(--border); border-color: var(--muted); }
.action-btn.danger:hover { background: rgba(248,81,73,.18); border-color: var(--red); color: var(--red); }
.action-btn.success { color: var(--green); border-color: rgba(63,185,80,.4); }
.action-btn.success:hover { background: rgba(63,185,80,.2); border-color: var(--green); }
.action-btn.danger-solid { background: rgba(248,81,73,.12); border-color: rgba(248,81,73,.4); color: var(--red); }
.action-btn.danger-solid:hover { background: var(--red); color: #fff; border-color: var(--red); }

.tag-input-wrap { display: none; gap: 8px; margin-top: 10px; padding-top: 10px; border-top: 1px dashed var(--border); }
.tag-input-wrap.show { display: flex; }
.tag-in { padding: 7px 12px; background: var(--bg); border: 1px solid var(--border); border-radius: 8px; color: var(--text); font-size: .82rem; font-family: inherit; width: 160px; }

.settings-grid { display: grid; grid-template-columns: repeat(auto-fit, minmax(320px, 1fr)); gap: 20px; }
.settings-card { background: var(--bg2); border: 1px solid var(--border); border-radius: var(--radius-md); padding: 24px; }
.settings-card-title { font-size: 1.1rem; font-weight: 700; margin-bottom: 6px; display: flex; align-items: center; gap: 10px; color: var(--orange); }
.settings-card-sub { font-size: .85rem; color: var(--muted); margin-bottom: 20px; }
.setting-row { margin-bottom: 18px; }
.setting-label { display: block; font-size: .88rem; font-weight: 600; margin-bottom: 6px; }
.setting-input, .setting-select { width: 100%; padding: 11px 14px; background: var(--bg3); border: 1px solid var(--border); border-radius: var(--radius-sm); color: var(--text); font-size: .9rem; font-family: inherit; }
.setting-input:focus, .setting-select:focus { outline: none; border-color: var(--orange); }
.toggle-switch-wrap { display: flex; align-items: center; justify-content: space-between; background: var(--bg3); padding: 12px 16px; border-radius: var(--radius-sm); border: 1px solid var(--border); }
.toggle-switch-label { font-size: .9rem; font-weight: 600; cursor: pointer; }
.switch { position: relative; display: inline-block; width: 46px; height: 24px; }
.switch input { opacity: 0; width: 0; height: 0; }
.slider { position: absolute; cursor: pointer; inset: 0; background-color: var(--border); transition: .3s; border-radius: 24px; }
.slider:before { position: absolute; content: ""; height: 18px; width: 18px; left: 3px; bottom: 3px; background-color: white; transition: .3s; border-radius: 50%; }
input:checked + .slider { background-color: var(--orange); }
input:checked + .slider:before { transform: translateX(22px); }

.status-badge-box { background: var(--bg3); border: 1px solid var(--border); border-radius: 12px; padding: 16px; display: flex; flex-direction: column; gap: 10px; }
.status-item { display: flex; align-items: center; justify-content: space-between; font-size: .88rem; }
.status-item .label { color: var(--muted); }
.status-item .val { font-weight: 600; word-break: break-all; text-align: right; }
.mode-config-box { background: rgba(0,0,0,.2); border: 1px dashed var(--border); border-radius: 12px; padding: 16px; margin-top: 14px; margin-bottom: 20px; }

.badge { display: inline-flex; align-items: center; gap: 4px; padding: 3px 9px; border-radius: 20px; font-size: .75rem; font-weight: 600; line-height: 1.2; }
.badge-green  { background: rgba(63,185,80,.15); color: var(--green); border: 1px solid rgba(63,185,80,.35); }
.badge-orange { background: rgba(240,136,62,.15); color: var(--orange); border: 1px solid rgba(240,136,62,.35); }
.badge-blue   { background: rgba(88,166,255,.15); color: var(--blue); border: 1px solid rgba(88,166,255,.35); }
.badge-red    { background: rgba(248,81,73,.15); color: var(--red); border: 1px solid rgba(248,81,73,.35); }
.badge-yellow { background: rgba(227,179,65,.15); color: var(--yellow); border: 1px solid rgba(227,179,65,.35); }
.badge-teal   { background: var(--teal-g); color: var(--teal); border: 1px solid rgba(0,184,156,.35); }
.badge-rm { cursor: pointer; transition: opacity .15s; background: none; font-family: inherit; }

.table-wrap { background: var(--bg2); border: 1px solid var(--border); border-radius: var(--radius-md); overflow: hidden; overflow-x: auto; }
table { width: 100%; border-collapse: collapse; min-width: 400px; }
thead tr { background: var(--bg3); }
th { padding: 12px 16px; text-align: left; font-size: .78rem; font-weight: 600; color: var(--muted); text-transform: uppercase; letter-spacing: .5px; border-bottom: 1px solid var(--border); white-space: nowrap; }
td { padding: 12px 16px; font-size: .88rem; border-bottom: 1px solid var(--border); }
tr:last-child td { border-bottom: none; }
tbody tr:hover { background: var(--bg3); }
.no-data { padding: 40px 20px; text-align: center; color: var(--muted); font-size: .9rem; background: var(--bg2); border: 1px solid var(--border); border-radius: var(--radius-md); }

.admin-footer { text-align: center; padding: 16px; color: var(--muted); font-size: .8rem; border-top: 1px solid var(--border); display: flex; align-items: center; justify-content: center; gap: 6px; }
.toast-notice { position: fixed; bottom: 24px; right: 24px; background: var(--bg3); border: 1px solid var(--orange); color: var(--text); padding: 12px 20px; border-radius: 12px; font-size: .88rem; box-shadow: var(--shadow); z-index: 1000; display: flex; align-items: center; gap: 8px; animation: slideUp .3s ease; }

@media (max-width: 768px) {
  .topnav { padding: 10px 14px; flex-wrap: wrap; }
  .admin-main { padding: 14px; }
  .bulk-bar { position: static; flex-direction: column; align-items: stretch; }
  .bulk-actions { margin-left: 0; }
  .bulk-actions .action-btn { flex: 1 1 calc(50% - 6px); justify-content: center; }
  .msg-actions-bar .action-btn { flex: 1 1 auto; justify-content: center; min-width: 90px; }
  .nav-links { width: 100%; justify-content: space-between; margin-top: 4px; }
  .search-bar { flex-direction: column; }
  .search-bar input, .search-bar select, .search-bar button { width: 100%; }
}
@media (max-width: 480px) {
  .stat-grid { grid-template-columns: repeat(2, 1fr); }
}
</style>
</head>
<body>

<?php if(!$isAdmin): ?>
<!-- ======= ADMIN LOGIN ======= -->
<div class="admin-login">
  <div class="login-card">
    <div class="login-badge"><i class="fi fi-rr-lock"></i></div>
    <h1 class="login-title">Admin Panel</h1>
    <p class="login-sub">শুধুমাত্র অ্যাডমিনের জন্য ব্যবস্থা</p>
    <?php if($adminErr): ?>
    <div class="err-box">
      <i class="fi fi-rr-exclamation"></i>
      <span><?= htmlspecialchars($adminErr) ?></span>
    </div>
    <?php endif; ?>
    <form method="POST" id="adminLoginForm">
      <input type="text" name="username" value="Admin" autocomplete="username" style="display:none">
      <div class="field-wrap">
        <i class="fi fi-rr-key"></i>
        <input type="password" name="admin_pw" id="adminPw" class="field-in" placeholder="Admin পাসওয়ার্ড লিখুন" required autocomplete="current-password">
        <button type="button" class="eye-btn" id="eyeBtn" title="পাসওয়ার্ড দেখুন"><i class="fi fi-rr-eye"></i></button>
      </div>
      <div style="margin-bottom:18px;display:flex;align-items:center;gap:8px;font-size:.85rem;color:var(--muted)">
        <input type="checkbox" name="admin_remember" id="adminRemember" value="1" checked style="accent-color:var(--orange);width:16px;height:16px;cursor:pointer">
        <label for="adminRemember" style="cursor:pointer">পাসওয়ার্ড ও সেশন মনে রাখুন (Remember Password)</label>
      </div>
      <button class="btn-admin-login" type="submit"><i class="fi fi-rr-unlock"></i> প্রবেশ করুন</button>
    </form>
    <div style="text-align:center;margin-top:24px">
      <a href="index.php" style="color:var(--muted);font-size:.85rem;text-decoration:none"><i class="fi fi-rr-arrow-left"></i> চ্যাটে ফিরুন</a>
      &nbsp;·&nbsp;
      <a href="dashboard.php" style="color:var(--muted);font-size:.85rem;text-decoration:none"><i class="fi fi-rr-stats"></i> Dashboard</a>
    </div>
  </div>
</div>
<script>
const eye=document.getElementById('eyeBtn'),pw=document.getElementById('adminPw');
if(eye && pw){
  eye.addEventListener('click',()=>{
    pw.type=pw.type==='password'?'text':'password';
    eye.innerHTML=pw.type==='password'?'<i class="fi fi-rr-eye"></i>':'<i class="fi fi-rr-eye-crossed"></i>';
  });
}
</script>

<?php else: ?>
<!-- ======= ADMIN PANEL ROOT ======= -->
<div class="admin-root">
<nav class="topnav">
  <div class="nav-logo"><i class="fi fi-rr-lock"></i></div>
  <div class="nav-title">Admin Panel</div>
  <div class="nav-badge"><i class="fi fi-rr-circle-small" style="color:var(--orange)"></i> Admin Active</div>
  <div class="nav-time" id="navTime"></div>
  <div class="nav-links">
    <a class="nav-link" href="dashboard.php"><i class="fi fi-rr-stats"></i> Dashboard</a>
    <a class="nav-link" href="index.php"><i class="fi fi-rr-comment"></i> Chat Room</a>
    <a class="nav-link danger" href="?admin_logout=1"><i class="fi fi-rr-sign-out"></i> লগআউট</a>
  </div>
</nav>

<div class="admin-main">

  <?php if($adminNotice): ?>
  <div class="success-box">
    <i class="fi fi-rr-check-circle"></i>
    <span><?= htmlspecialchars($adminNotice) ?></span>
  </div>
  <?php endif; ?>

  <?php if($adminErrNotice): ?>
  <div class="err-box">
    <i class="fi fi-rr-exclamation"></i>
    <span><?= htmlspecialchars($adminErrNotice) ?></span>
  </div>
  <?php endif; ?>

  <!-- STAT CARDS -->
  <div class="stat-grid">
    <div class="stat-card">
      <div class="stat-icon c-teal"><i class="fi fi-rr-comment"></i></div>
      <div class="stat-label">মোট বার্তা</div>
      <div class="stat-value c-teal"><?= number_format($totalMessages) ?></div>
      <div class="stat-sub">সকল সময়ের</div>
    </div>
    <div class="stat-card">
      <div class="stat-icon c-green"><i class="fi fi-rr-calendar"></i></div>
      <div class="stat-label">আজকের বার্তা</div>
      <div class="stat-value c-green"><?= number_format($todayMessages) ?></div>
      <div class="stat-sub"><?= date('d M Y') ?></div>
    </div>
    <div class="stat-card">
      <div class="stat-icon c-blue"><i class="fi fi-rr-users"></i></div>
      <div class="stat-label">প্রেরক সংখ্যা</div>
      <div class="stat-value c-blue"><?= count($uniqueNames) ?></div>
      <div class="stat-sub">অনন্য নাম</div>
    </div>
    <div class="stat-card">
      <div class="stat-icon c-red"><i class="fi fi-rr-ban"></i></div>
      <div class="stat-label">ব্যান তালিকা</div>
      <div class="stat-value c-red"><?= count($bannedData['ips']) + count($bannedData['names']) ?></div>
      <div class="stat-sub">IP ও ইউজারনেম</div>
    </div>
    <div class="stat-card">
      <div class="stat-icon c-yellow"><i class="fi fi-rr-bookmark"></i></div>
      <div class="stat-label">পিন বার্তা</div>
      <div class="stat-value c-yellow"><?= $pinnedCount ?></div>
      <div class="stat-sub">Pinned Messages</div>
    </div>
    <div class="stat-card">
      <div class="stat-icon c-orange"><i class="fi fi-rr-box"></i></div>
      <div class="stat-label">আর্কাইভ বার্তা</div>
      <div class="stat-value c-orange"><?= $archivedCount ?></div>
      <div class="stat-sub">Archived Messages</div>
    </div>
  </div>

  <!-- TABS BAR -->
  <div class="tab-bar">
    <button class="tab-btn active" data-tab="all-msgs"><i class="fi fi-rr-comment"></i> সব বার্তা (<?= $totalMessages ?>)</button>
    <button class="tab-btn" data-tab="hidden-msgs"><i class="fi fi-rr-eye-crossed"></i> Hidden (<?= $hiddenCount ?>)</button>
    <button class="tab-btn" data-tab="pinned-msgs"><i class="fi fi-rr-bookmark"></i> Pinned (<?= $pinnedCount ?>)</button>
    <button class="tab-btn" data-tab="archived-msgs"><i class="fi fi-rr-box"></i> Archived (<?= $archivedCount ?>)</button>
    <button class="tab-btn" data-tab="users"><i class="fi fi-rr-users"></i> ব্যবহারকারী (<?= count($uniqueNames) ?>)</button>
    <button class="tab-btn" data-tab="broadcast"><i class="fi fi-rr-bullhorn"></i> 📢 ব্রডকাস্ট নোটিশ</button>
    <button class="tab-btn" data-tab="ban-manager"><i class="fi fi-rr-ban"></i> 🚫 ব্যান ম্যানেজার</button>
    <button class="tab-btn" data-tab="settings"><i class="fi fi-rr-envelope"></i> ইমেইল ও মডারেশন সেটিংস</button>
    <button class="tab-btn" data-tab="security"><i class="fi fi-rr-key"></i> 🔒 পাসওয়ার্ড ও অ্যাক্সেস সেটিংস</button>
    <button class="tab-btn" data-tab="audit"><i class="fi fi-rr-shield-check"></i> 🛡️ অডিট লগ (<?= count($settings['audit_log']??[]) ?>)</button>
  </div>

  <!-- Shared Bulk Action Form -->
  <form id="bulkActionForm" method="POST" style="display:none">
    <input type="hidden" name="action" value="bulk_action">
    <input type="hidden" name="sub_action" id="bulkSubAction" value="">
  </form>

  <!-- Floating Bulk Action Bar -->
  <div class="bulk-bar" id="bulkBar">
    <label class="bulk-select-all">
      <input type="checkbox" id="selectAllMsgs" class="msg-check"> সব সিলেক্ট করুন
    </label>
    <span class="bulk-count" id="bulkCount">0টি সিলেক্ট করা হয়েছে</span>
    <div class="bulk-actions">
      <button type="button" class="action-btn" onclick="bulkSubmit('pin')"><i class="fi fi-rr-bookmark"></i> Pin</button>
      <button type="button" class="action-btn" onclick="bulkSubmit('unpin')"><i class="fi fi-rr-bookmark"></i> Unpin</button>
      <button type="button" class="action-btn" onclick="bulkSubmit('hide')"><i class="fi fi-rr-eye-crossed"></i> Hide</button>
      <button type="button" class="action-btn" onclick="bulkSubmit('unhide')"><i class="fi fi-rr-eye"></i> Unhide</button>
      <button type="button" class="action-btn" onclick="bulkSubmit('archive')"><i class="fi fi-rr-box"></i> Archive</button>
      <button type="button" class="action-btn" onclick="bulkSubmit('unarchive')"><i class="fi fi-rr-upload"></i> Unarchive</button>
      <button type="button" class="action-btn danger" onclick="if(confirm('নির্বাচিত বার্তাগুলো লুকাবেন এবং আর্কাইভ করবেন?'))bulkSubmit('soft_delete')"><i class="fi fi-rr-trash"></i> Soft Delete</button>
      <button type="button" class="action-btn success" onclick="bulkSubmit('restore')"><i class="fi fi-rr-undo"></i> Restore</button>
      <button type="button" class="action-btn danger-solid" onclick="if(confirm('নির্বাচিত সব বার্তা স্থায়ীভাবে মুছে ফেলবেন?'))bulkSubmit('hard_delete')"><i class="fi fi-rr-cross-circle"></i> স্থায়ী মুছুন</button>
    </div>
  </div>

  <!-- ========= ALL MESSAGES TAB ========= -->
  <div class="tab-panel active" id="tab-all-msgs">
    <div class="section-header">
      <div class="section-title"><i class="fi fi-rr-comment"></i> সব বার্তা ফিল্টারিং</div>
      <div class="section-count" id="allMsgsCount"><?= $totalMessages ?>টি বার্তা</div>
      <div class="section-line"></div>
    </div>
    
    <div class="search-bar">
      <input type="text" id="adminMsgSearch" placeholder="বার্তা বা প্রেরকের নাম খুঁজুন...">
      <select id="adminFilterName">
        <option value="">সব প্রেরক</option>
        <?php foreach(array_keys($uniqueNames) as $n): ?>
        <option value="<?= htmlspecialchars($n) ?>"><?= htmlspecialchars($n) ?></option>
        <?php endforeach; ?>
      </select>
      <select id="adminSort">
        <option value="newest">নতুন বার্তা আগে</option>
        <option value="oldest">পুরনো বার্তা আগে</option>
      </select>
      <select id="adminFilterStatus">
        <option value="">সব অবস্থা</option>
        <option value="visible">সক্রিয় (Visible)</option>
        <option value="hidden">Hidden</option>
        <option value="pinned">Pinned</option>
        <option value="archived">Archived</option>
      </select>
      <button type="button" class="action-btn" onclick="exportMsgsCsv()"><i class="fi fi-rr-upload"></i> CSV এক্সপোর্ট</button>
      <form method="POST" style="display:inline">
        <input type="hidden" name="action" value="download_backup">
        <button type="submit" class="action-btn success"><i class="fi fi-rr-disk"></i> JSON ব্যাকআপ নামান</button>
      </form>
    </div>

    <div id="adminMsgList">
    <?php foreach($allMsgsRev as $m): ?>
      <?php renderAdminMsgCard($m); ?>
    <?php endforeach; ?>
    <?php if(empty($messages)): ?>
      <div class="no-data">কোনো বার্তা পাওয়া যায়নি।</div>
    <?php endif; ?>
    </div>
    <div id="adminMsgEmpty" style="display:none" class="no-data">খোঁজার মানদণ্ডের সাথে কোনো বার্তা মেলেনি।</div>
  </div>

  <!-- ========= HIDDEN MESSAGES TAB ========= -->
  <div class="tab-panel" id="tab-hidden-msgs">
    <div class="section-header">
      <div class="section-title"><i class="fi fi-rr-eye-crossed"></i> Hidden বার্তা তালিকা</div>
      <div class="section-count"><?= $hiddenCount ?>টি</div>
      <div class="section-line"></div>
    </div>
    <?php $hiddenMsgs = array_filter($allMsgsRev, fn($m) => ($m['hidden'] ?? false) === true); ?>
    <?php if(empty($hiddenMsgs)): ?>
      <div class="no-data">কোনো hidden বার্তা নেই।</div>
    <?php else: ?>
      <div class="msg-list-panel">
        <?php foreach($hiddenMsgs as $m): ?>
          <?php renderAdminMsgCard($m); ?>
        <?php endforeach; ?>
      </div>
    <?php endif; ?>
  </div>

  <!-- ========= PINNED MESSAGES TAB ========= -->
  <div class="tab-panel" id="tab-pinned-msgs">
    <div class="section-header">
      <div class="section-title"><i class="fi fi-rr-bookmark"></i> Pinned বার্তা তালিকা</div>
      <div class="section-count"><?= $pinnedCount ?>টি</div>
      <div class="section-line"></div>
    </div>
    <?php $pinnedMsgs = array_filter($allMsgsRev, fn($m) => ($m['pinned'] ?? false) === true); ?>
    <?php if(empty($pinnedMsgs)): ?>
      <div class="no-data">কোনো pinned বার্তা নেই।</div>
    <?php else: ?>
      <div class="msg-list-panel">
        <?php foreach($pinnedMsgs as $m): ?>
          <?php renderAdminMsgCard($m); ?>
        <?php endforeach; ?>
      </div>
    <?php endif; ?>
  </div>

  <!-- ========= ARCHIVED MESSAGES TAB ========= -->
  <div class="tab-panel" id="tab-archived-msgs">
    <div class="section-header">
      <div class="section-title"><i class="fi fi-rr-box"></i> Archived বার্তা তালিকা</div>
      <div class="section-count"><?= $archivedCount ?>টি</div>
      <div class="section-line"></div>
    </div>
    <?php $archivedMsgs = array_filter($allMsgsRev, fn($m) => ($m['archived'] ?? false) === true); ?>
    <?php if(empty($archivedMsgs)): ?>
      <div class="no-data">কোনো archived বার্তা নেই।</div>
    <?php else: ?>
      <div class="msg-list-panel">
        <?php foreach($archivedMsgs as $m): ?>
          <?php renderAdminMsgCard($m); ?>
        <?php endforeach; ?>
      </div>
    <?php endif; ?>
  </div>

  <!-- ========= USERS TAB ========= -->
  <div class="tab-panel" id="tab-users">
    <div class="section-header">
      <div class="section-title"><i class="fi fi-rr-users"></i> ব্যবহারকারী ও ভেরিফাইড ইউজার ম্যানেজমেন্ট</div>
      <div class="section-count"><?= count($uniqueNames) ?> জন</div>
      <div class="section-line"></div>
    </div>

    <!-- Verified User Management Card -->
    <div class="settings-card" style="margin-bottom:20px">
      <h3 class="settings-card-title" style="color:#1d9bf0"><i class="fi fi-ss-check-circle"></i> 🔵 ব্লু ভেরিফাইড (Blue Verified Badge) সেট করুন</h3>
      <p class="settings-card-sub">যেকোনো ইউজারের নামের পাশে ব্লু ভেরিফাইড ব্যাজ সেট বা রিমুভ করুন। ঐ নাম দিয়ে চ্যাট শুরু করলে নামের পাশে ভেরিফাইড আইকন দেখাবে।</p>
      <form method="POST" style="display:flex;gap:10px;align-items:center;flex-wrap:wrap">
        <input type="hidden" name="action" value="add_verified_user">
        <input type="text" name="username" class="setting-input" placeholder="ইউজারনেম টাইপ করুন (যেমন: Redoan)" style="flex:1;min-width:200px" required>
        <button class="action-btn" type="submit" style="padding:11px 20px;background:#1d9bf0;border-color:#1d9bf0;color:#fff;font-weight:600"><i class="fi fi-ss-check-circle"></i> ব্লু ভেরিফাইড সেট করুন</button>
      </form>

      <?php $vList = $settings['verified_users'] ?? []; ?>
      <?php if(!empty($vList)): ?>
      <div style="margin-top:16px;padding-top:14px;border-top:1px dashed var(--border)">
        <span style="font-size:.85rem;color:var(--muted);margin-right:8px;font-weight:600">বর্তমান ভেরিফাইড ইউজারগণ (<?= count($vList) ?>):</span>
        <div style="display:inline-flex;gap:8px;flex-wrap:wrap;margin-top:6px">
          <?php foreach($vList as $vName): ?>
          <form method="POST" style="display:inline">
            <input type="hidden" name="action" value="toggle_verified">
            <input type="hidden" name="target_user" value="<?= htmlspecialchars($vName) ?>">
            <input type="hidden" name="redirect_tab" value="users">
            <button type="submit" class="badge badge-blue badge-rm" style="background:rgba(29,155,240,.15);color:#1d9bf0;border:1px solid rgba(29,155,240,.4);padding:5px 12px;font-size:.82rem" title="ভেরিফাইড বাতিল করুন">
              <i class="fi fi-ss-check-circle"></i> <?= htmlspecialchars($vName) ?> <i class="fi fi-rr-cross-small"></i>
            </button>
          </form>
          <?php endforeach; ?>
        </div>
      </div>
      <?php endif; ?>
    </div>

    <?php if(empty($uniqueNames)): ?>
    <div class="no-data">কোনো বার্তা প্রেরক নেই।</div>
    <?php else: ?>
    <div class="table-wrap">
      <table>
        <thead>
          <tr><th>#</th><th>প্রেরকের নাম</th><th>স্ট্যাটাস</th><th>মোট বার্তা</th><th>মোট চ্যাট শেয়ার</th><th>কার্যক্রম</th></tr>
        </thead>
        <tbody>
        <?php $ri=1; $vListLower = array_map('mb_strtolower', $settings['verified_users'] ?? []); foreach($uniqueNames as $nm=>$cnt): 
          $isVerifiedUser = in_array(mb_strtolower($nm), $vListLower, true);
        ?>
        <tr>
          <td style="color:var(--muted)"><?= $ri++ ?></td>
          <td>
            <strong><?= htmlspecialchars($nm) ?></strong>
            <?php if($isVerifiedUser): ?>
              <?= getInstagramVerifiedBadgeSvg() ?>
            <?php endif; ?>
          </td>
          <td>
            <?php if($isVerifiedUser): ?>
              <span class="badge" style="background:rgba(0,149,246,.15);color:#0095F6;border:1px solid rgba(0,149,246,.4)">✔️ Verified</span>
            <?php else: ?>
              <span class="badge" style="background:var(--bg3);color:var(--muted);border:1px solid var(--border)">সাধারণ</span>
            <?php endif; ?>
          </td>
          <td><strong style="color:var(--teal)"><?= $cnt ?></strong>টি</td>
          <td style="color:var(--muted)"><?= $totalMessages ? round($cnt/$totalMessages*100, 1) : 0 ?>%</td>
          <td style="display:flex;gap:6px">
            <button class="action-btn success" type="button"
                    onclick="adminFilterByUser('<?= htmlspecialchars(addslashes($nm)) ?>')">
              <i class="fi fi-rr-comment"></i> বার্তা
            </button>
            <form method="POST" style="display:inline">
              <input type="hidden" name="action" value="toggle_verified">
              <input type="hidden" name="target_user" value="<?= htmlspecialchars($nm) ?>">
              <input type="hidden" name="redirect_tab" value="users">
              <?php if($isVerifiedUser): ?>
                <button class="action-btn danger" type="submit" title="ভেরিফাইড সরান"><i class="fi fi-rr-cross-circle"></i> ভেরিফাইড সরান</button>
              <?php else: ?>
                <button class="action-btn" type="submit" style="border-color:#1d9bf0;color:#1d9bf0" title="ব্লু ভেরিফাইড দিন"><i class="fi fi-ss-check-circle"></i> ভেরিফাইড দিন</button>
              <?php endif; ?>
            </form>
            <form method="POST" style="display:inline" onsubmit="return confirm('<?= htmlspecialchars(addslashes($nm)) ?> কে ব্যান করতে চান?')">
              <input type="hidden" name="action" value="ban_user">
              <input type="hidden" name="name_to_ban" value="<?= htmlspecialchars($nm) ?>">
              <button class="action-btn danger" type="submit"><i class="fi fi-rr-ban"></i> ব্যান</button>
            </form>
          </td>
        </tr>
        <?php endforeach; ?>
        </tbody>
      </table>
    </div>
    <?php endif; ?>
  </div>

  <!-- ========= BROADCAST ANNOUNCEMENT TAB ========= -->
  <div class="tab-panel" id="tab-broadcast">
    <div class="section-header">
      <div class="section-title"><i class="fi fi-rr-bullhorn"></i> 📢 ব্রডকাস্ট এনাউন্সমেন্ট নোটিশ</div>
      <div class="section-line"></div>
    </div>

    <div class="settings-card" style="max-width:720px">
      <h3 class="settings-card-title"><i class="fi fi-rr-megaphone"></i> সাইট-ওয়াইড নোটিশ ব্যানার</h3>
      <p class="settings-card-sub">এখানে নোটিশ যোগ করলে তা চ্যাটরুমের উপরে সব ব্যবহারকারীর জন্য রিয়েল-টাইমে প্রদর্শিত হবে।</p>

      <form method="POST">
        <input type="hidden" name="action" value="save_announcement">
        
        <div class="setting-row">
          <div class="toggle-switch-wrap">
            <span class="toggle-switch-label">ব্রডকাস্ট নোটিশ চালু রাখুন</span>
            <label class="switch">
              <input type="checkbox" name="announcement_enabled" value="1" <?= !empty($settings['announcement_enabled']) ? 'checked' : '' ?>>
              <span class="slider"></span>
            </label>
          </div>
        </div>

        <div class="setting-row">
          <label class="setting-label">🚀 দ্রুত টেমপ্লেট নির্বাচন করুন</label>
          <div style="display:flex;gap:6px;flex-wrap:wrap">
            <button type="button" class="action-btn" onclick="applyNoticePreset('📢 আজ রাত ১০টায় সাইট মেইনটেন্যান্সের কাজ চলবে।', 'warning')">🟠 মেইনটেন্যান্স</button>
            <button type="button" class="action-btn" onclick="applyNoticePreset('⚠️ চ্যাটরুমে যেকোনো প্রকার আপত্তিকর বার্তা পাঠানো নিষেধ। নিয়ম মেনে চলুন।', 'danger')">🔴 নিয়মানুবর্তিতা</button>
            <button type="button" class="action-btn" onclick="applyNoticePreset('🎉 আমাদের চ্যাট ফর্মে আপনাকে স্বাগতম! যেকোনো প্রয়োজনে বার্তা পোস্ট করুন।', 'info')">🟢 স্বাগত বার্তা</button>
          </div>
        </div>

        <div class="setting-row">
          <label class="setting-label">নোটিশের বিবরণ (Announcement Text)</label>
          <input type="text" name="announcement_text" class="setting-input" placeholder="📢 উদাহরণ: আজ রাত ১০টায় চ্যাটরুম মেইনটেন্যান্সের জন্য বন্ধ থাকবে।" value="<?= htmlspecialchars($settings['announcement_text'] ?? '') ?>">
        </div>

        <div class="setting-row">
          <label class="setting-label">নোটিশের ধরন (Alert Style)</label>
          <select name="announcement_type" class="setting-select">
            <option value="info" <?= ($settings['announcement_type']??'info')==='info'?'selected':'' ?>>🟢 Info (সবুজ / তথ্যমূলক)</option>
            <option value="warning" <?= ($settings['announcement_type']??'')==='warning'?'selected':'' ?>>🟠 Warning (কমলা / সতর্কতা)</option>
            <option value="danger" <?= ($settings['announcement_type']??'')==='danger'?'selected':'' ?>>🔴 Emergency (লাল / জরুরী নোটিশ)</option>
          </select>
        </div>

        <button class="action-btn success" type="submit" style="width:100%;padding:12px;justify-content:center">
          <i class="fi fi-rr-disk"></i> ব্রডকাস্ট নোটিশ প্রকাশ করুন
        </button>
      </form>
    </div>
  </div>

  <!-- ========= BAN MANAGER TAB ========= -->
  <div class="tab-panel" id="tab-ban-manager">
    <div class="section-header">
      <div class="section-title"><i class="fi fi-rr-ban"></i> 🚫 ব্যান ও ব্লক আইপি ম্যানেজমেন্ট</div>
      <div class="section-count"><?= count($bannedData['ips']) + count($bannedData['names']) ?>টি ব্যান রেকর্ড</div>
      <div class="section-line"></div>
    </div>

    <div class="settings-grid">
      <!-- Add Ban Form -->
      <div class="settings-card">
        <h3 class="settings-card-title"><i class="fi fi-rr-user-cross"></i> নতুন ব্যান যোগ করুন</h3>
        <p class="settings-card-sub">নির্দিষ্ট IP এড্রেস বা ইউজারনেম ব্যান করলে তারা আর নতুন বার্তা পোস্ট করতে পারবে না।</p>

        <form method="POST">
          <input type="hidden" name="action" value="add_ban_manual">
          
          <div class="setting-row">
            <label class="setting-label">IP এড্রেস ব্যান করুন</label>
            <input type="text" name="ip_address" class="setting-input" placeholder="192.168.1.1">
          </div>

          <div class="setting-row">
            <label class="setting-label">ইউজারনেম / প্রেরকের নাম ব্যান করুন</label>
            <input type="text" name="username" class="setting-input" placeholder="ব্যানকৃত নাম">
          </div>

          <button class="action-btn danger-solid" type="submit" style="width:100%;padding:11px;justify-content:center">
            <i class="fi fi-rr-ban"></i> তালিকায় ব্যান যোগ করুন
          </button>
        </form>
      </div>

      <!-- Ban List -->
      <div class="settings-card">
        <h3 class="settings-card-title"><i class="fi fi-rr-list-check"></i> বর্তমান ব্যান তালিকা</h3>
        <p class="settings-card-sub">ব্যানকৃত নাম ও আইপি সমূহের তালিকা।</p>

        <h4 style="font-size:.88rem;color:var(--orange);margin-bottom:8px">ব্যানকৃত ইউজারনেম (<?= count($bannedData['names']) ?>)</h4>
        <?php if(empty($bannedData['names'])): ?>
          <p style="color:var(--muted);font-size:.82rem;margin-bottom:16px">কোনো ইউজারনেম ব্যান করা নেই।</p>
        <?php else: ?>
          <div style="display:flex;gap:6px;flex-wrap:wrap;margin-bottom:16px">
            <?php foreach($bannedData['names'] as $bn): ?>
              <form method="POST" style="display:inline">
                <input type="hidden" name="action" value="unban_user">
                <input type="hidden" name="type" value="name">
                <input type="hidden" name="target" value="<?= htmlspecialchars($bn) ?>">
                <button type="submit" class="badge badge-red badge-rm" title="ব্যান তুলুন">
                  <i class="fi fi-rr-user"></i> <?= htmlspecialchars($bn) ?> <i class="fi fi-rr-cross-small"></i>
                </button>
              </form>
            <?php endforeach; ?>
          </div>
        <?php endif; ?>

        <h4 style="font-size:.88rem;color:var(--orange);margin-bottom:8px">ব্যানকৃত IP এড্রেস (<?= count($bannedData['ips']) ?>)</h4>
        <?php if(empty($bannedData['ips'])): ?>
          <p style="color:var(--muted);font-size:.82rem">কোনো IP এড্রেস ব্যান করা নেই।</p>
        <?php else: ?>
          <div style="display:flex;gap:6px;flex-wrap:wrap">
            <?php foreach($bannedData['ips'] as $bip): ?>
              <form method="POST" style="display:inline">
                <input type="hidden" name="action" value="unban_user">
                <input type="hidden" name="type" value="ip">
                <input type="hidden" name="target" value="<?= htmlspecialchars($bip) ?>">
                <button type="submit" class="badge badge-red badge-rm" title="ব্যান তুলুন">
                  <i class="fi fi-rr-globe"></i> <?= htmlspecialchars($bip) ?> <i class="fi fi-rr-cross-small"></i>
                </button>
              </form>
            <?php endforeach; ?>
          </div>
        <?php endif; ?>
      </div>
    </div>
  </div>

  <!-- ========= EMAIL & MODERATION SETTINGS TAB ========= -->
  <div class="tab-panel" id="tab-settings">
    <div class="section-header">
      <div class="section-title"><i class="fi fi-rr-envelope"></i> ইমেইল সার্ভিস ও অটো-মডারেশন সেটিংস</div>
      <div class="section-line"></div>
    </div>

    <div class="settings-grid">
      <!-- Form Card -->
      <div class="settings-card">
        <h3 class="settings-card-title"><i class="fi fi-rr-settings"></i> নোটিফিকেশন ও ফিল্টার সেটিংস</h3>
        <p class="settings-card-sub">ইমেইল সার্ভিস, টেলিগ্রাম এলার্ট এবং আপত্তিকর শব্দ ফিল্টারিং কনফিগার করুন।</p>

        <form method="POST">
          <input type="hidden" name="action" value="save_settings">
          
          <div class="setting-row">
            <div class="toggle-switch-wrap">
              <span class="toggle-switch-label">অটোমেটিক ইমেইল নোটিফিকেশন</span>
              <label class="switch">
                <input type="checkbox" name="email_notify_enabled" value="1" <?= !empty($settings['email_notify_enabled']) ? 'checked' : '' ?>>
                <span class="slider"></span>
              </label>
            </div>
          </div>

          <div class="setting-row">
            <label class="setting-label">এডমিন ইমেইল ঠিকানা (প্রাপক)</label>
            <input type="email" name="admin_email" class="setting-input" placeholder="admin@example.com" value="<?= htmlspecialchars($settings['admin_email'] ?? '') ?>" required>
          </div>

          <div class="setting-row">
            <label class="setting-label">নোটিফিকেশন প্রেরকের নাম</label>
            <input type="text" name="sender_title" class="setting-input" placeholder="Simple Chat Bot" value="<?= htmlspecialchars($settings['sender_title'] ?? 'Simple Chat Admin Alert') ?>" required>
          </div>

          <div class="setting-row">
            <label class="setting-label">অটো-মডারেশন খারাপ শব্দের ফিল্টার (Bad Words Filter)</label>
            <input type="text" name="bad_words" class="setting-input" placeholder="শব্দ১, শব্দ২, শব্দ৩ (কমা দিয়ে আলাদা করুন)" value="<?= htmlspecialchars($settings['bad_words'] ?? '') ?>">
            <small style="color:var(--muted);font-size:.78rem;display:block;margin-top:4px">যেসব শব্দ কমা দিয়ে লিখবেন সেগুলো চ্যাটে স্বয়ংক্রিয়ভাবে *** দিয়ে সেন্সর করা হবে।</small>
          </div>

          <div class="setting-row">
            <label class="setting-label">ইমেইল পাঠানোর মাধ্যম (Mail Transport Engine)</label>
            <select name="mail_mode" id="mailModeSelect" class="setting-select" style="font-weight:600;color:var(--orange)">
              <option value="formsubmit" <?= ($settings['mail_mode']??'formsubmit')==='formsubmit'?'selected':'' ?>>🌟 FormSubmit.co API (১০০% ফ্রী & কোনো Key লাগে না - সেরা ফ্রী বিকল্প)</option>
              <option value="web3forms" <?= ($settings['mail_mode']??'')==='web3forms'?'selected':'' ?>>⚡ Web3Forms (ফ্রি Client-Side AJAX / Access Key)</option>
              <option value="smtp" <?= ($settings['mail_mode']??'')==='smtp'?'selected':'' ?>>🔌 Direct Socket SMTP (Gmail App Password / Custom Server)</option>
              <option value="native" <?= ($settings['mail_mode']??'')==='native'?'selected':'' ?>>🖥️ Local PHP mail()</option>
            </select>
          </div>

          <div class="mode-config-box" id="formsubmitBox" style="display:<?= ($settings['mail_mode']??'formsubmit')==='formsubmit'?'block':'none' ?>">
            <div style="font-size:.85rem;color:var(--teal);line-height:1.6">
              💡 <strong>FormSubmit.co ব্যবহারের নির্দেশিকা:</strong><br>
              এটি সম্পূর্ণ বিনামূল্যে ইমেইল নোটিফিকেশন পাঠায়। কোনো API Key ছাড়াই কাজ করে!<br>
              📌 <u>নোট:</u> প্রথমবার ইমেইল পাঠানোর পর আপনার এডমিন ইমেইলে FormSubmit থেকে একটি <strong>Activate Link</strong> আসবে। ১ ক্লিকে লিংকটি নিশ্চিত করলেই চ্যাটের প্রতিটি বার্তার ইমেইল নোটিফিকেশন শুরু হয়ে যাবে।
            </div>
          </div>

          <div class="mode-config-box" id="web3formsBox" style="display:<?= ($settings['mail_mode']??'')==='web3forms'?'block':'none' ?>">
            <div class="setting-row">
              <label class="setting-label" style="color:var(--teal)"><i class="fi fi-rr-key"></i> Web3Forms Access Key</label>
              <input type="text" name="web3forms_key" class="setting-input" placeholder="xxxxxxxx-xxxx-xxxx-xxxx-xxxxxxxxxxxx" value="<?= htmlspecialchars($settings['web3forms_key'] ?? '') ?>">
              <small style="color:var(--muted);font-size:.8rem;display:block;margin-top:6px">
                💡 <a href="https://web3forms.com" target="_blank" style="color:var(--blue);text-decoration:underline">web3forms.com</a> থেকে ১ ক্লিকে আপনার Free Access Key পেতে পারেন।
              </small>
            </div>
          </div>

          <div class="mode-config-box" id="smtpBox" style="display:<?= ($settings['mail_mode']??'')==='smtp'?'block':'none' ?>">
            <div class="setting-row">
              <label class="setting-label">SMTP Host / Server</label>
              <input type="text" name="smtp_host" class="setting-input" placeholder="smtp.gmail.com" value="<?= htmlspecialchars($settings['smtp_host'] ?? 'smtp.gmail.com') ?>">
            </div>

            <div style="display:flex;gap:10px" class="setting-row">
              <div style="flex:1">
                <label class="setting-label">Port</label>
                <input type="number" name="smtp_port" class="setting-input" placeholder="587" value="<?= htmlspecialchars($settings['smtp_port'] ?? '587') ?>">
              </div>
              <div style="flex:1">
                <label class="setting-label">এনক্রিপশন</label>
                <select name="smtp_crypto" class="setting-select">
                  <option value="tls" <?= ($settings['smtp_crypto']??'tls')==='tls'?'selected':'' ?>>TLS (Port 587)</option>
                  <option value="ssl" <?= ($settings['smtp_crypto']??'')==='ssl'?'selected':'' ?>>SSL (Port 465)</option>
                  <option value="none" <?= ($settings['smtp_crypto']??'')==='none'?'selected':'' ?>>None / Plain (Port 25)</option>
                </select>
              </div>
            </div>

            <div class="setting-row">
              <label class="setting-label">SMTP Username</label>
              <input type="text" name="smtp_user" class="setting-input" placeholder="your-email@gmail.com" value="<?= htmlspecialchars($settings['smtp_user'] ?? '') ?>">
            </div>

            <div class="setting-row" style="margin-bottom:0">
              <label class="setting-label">SMTP Password / App Password</label>
              <input type="password" name="smtp_pass" class="setting-input" placeholder="পাসওয়ার্ড বা Gmail App Password" value="<?= htmlspecialchars($settings['smtp_pass'] ?? '') ?>">
            </div>
          </div>

          <hr style="border:none;border-top:1px dashed var(--border);margin:20px 0">

          <h4 style="font-size:.95rem;color:var(--purple);margin-bottom:12px"><i class="fi fi-rr-paper-plane"></i> 📱 টেলিগ্রাম বট ইনস্ট্যান্ট নোটিফিকেশন (Telegram Bot Option)</h4>

          <div class="setting-row">
            <div class="toggle-switch-wrap">
              <span class="toggle-switch-label">টেলিগ্রাম ইনস্ট্যান্ট নোটিফিকেশন চালু রাখুন</span>
              <label class="switch">
                <input type="checkbox" name="telegram_enabled" value="1" <?= !empty($settings['telegram_enabled']) ? 'checked' : '' ?>>
                <span class="slider"></span>
              </label>
            </div>
          </div>

          <div class="setting-row">
            <label class="setting-label">Telegram Bot Token</label>
            <input type="text" name="telegram_bot_token" class="setting-input" placeholder="123456789:ABCdefGHIjklMNOpqrsTUVwxyZ" value="<?= htmlspecialchars($settings['telegram_bot_token'] ?? '') ?>">
            <small style="color:var(--muted);font-size:.78rem;display:block;margin-top:4px">Telegram-এ BotFather এর মাধ্যমে ১ মিনিটে ফ্রী বট তৈরি করতে পারেন।</small>
          </div>

          <div class="setting-row">
            <label class="setting-label">Telegram Chat ID / Channel ID</label>
            <input type="text" name="telegram_chat_id" class="setting-input" placeholder="123456789" value="<?= htmlspecialchars($settings['telegram_chat_id'] ?? '') ?>">
          </div>

          <button class="action-btn success" type="submit" style="width:100%;padding:12px;justify-content:center">
            <i class="fi fi-rr-disk"></i> সেটিংস সংরক্ষণ করুন
          </button>
        </form>
      </div>

      <!-- Status Card -->
      <div class="settings-card">
        <h3 class="settings-card-title"><i class="fi fi-rr-info"></i> বর্তমান সার্ভিস ডায়াগনস্টিকস</h3>
        <p class="settings-card-sub">ইমেইল নোটিফিকেশন সার্ভিসের বর্তমান অবস্থা ও টেস্ট বিকল্প।</p>

        <div class="status-badge-box">
          <div class="status-item">
            <span class="label">ইমেইল নোটিফিকেশন:</span>
            <span class="val">
              <?php if(!empty($settings['email_notify_enabled'])): ?>
                <span class="badge badge-green"><i class="fi fi-rr-check"></i> চালূ (Enabled)</span>
              <?php else: ?>
                <span class="badge badge-red"><i class="fi fi-rr-cross-small"></i> বন্ধ (Disabled)</span>
              <?php endif; ?>
            </span>
          </div>
          <div class="status-item">
            <span class="label">ইমেইল মাধ্যম:</span>
            <span class="val">
              <?php
                $mMode = $settings['mail_mode'] ?? 'formsubmit';
                if($mMode === 'formsubmit'): ?>
                <span class="badge badge-green"><i class="fi fi-rr-star"></i> FormSubmit.co</span>
              <?php elseif($mMode === 'web3forms'): ?>
                <span class="badge badge-teal"><i class="fi fi-rr-bolt"></i> Web3Forms</span>
              <?php elseif($mMode === 'smtp'): ?>
                <span class="badge badge-yellow"><i class="fi fi-rr-link"></i> Socket SMTP</span>
              <?php else: ?>
                <span class="badge badge-blue"><i class="fi fi-rr-globe"></i> Local PHP mail()</span>
              <?php endif; ?>
            </span>
          </div>
          <div class="status-item">
            <span class="label">টেলিগ্রাম বট:</span>
            <span class="val">
              <?php if(!empty($settings['telegram_enabled'])): ?>
                <span class="badge badge-green"><i class="fi fi-rr-check"></i> চালূ (Enabled)</span>
              <?php else: ?>
                <span class="badge badge-red"><i class="fi fi-rr-cross-small"></i> বন্ধ (Disabled)</span>
              <?php endif; ?>
            </span>
          </div>
          <div class="status-item">
            <span class="label">প্রাপক ইমেইল:</span>
            <span class="val" style="color:var(--teal)"><?= htmlspecialchars($settings['admin_email'] ?: 'নির্ধারিত হয়নি') ?></span>
          </div>
          <div class="status-item">
            <span class="label">সর্বশেষ চেষ্টা:</span>
            <span class="val"><?= htmlspecialchars($settings['last_notified_at'] ?: 'এখনো পাঠানো হয়নি') ?></span>
          </div>
          <div class="status-item" style="flex-direction:column;align-items:flex-start;gap:4px">
            <span class="label">সর্বশেষ ডায়াগনস্টিক বার্তা:</span>
            <span class="val" style="font-size:.8rem;color:var(--orange);text-align:left"><?= htmlspecialchars($settings['last_mail_status'] ?: 'কোনো ত্রুটি নেই') ?></span>
          </div>
        </div>

        <div style="margin-top:20px;display:flex;flex-direction:column;gap:10px">
          <form method="POST">
            <input type="hidden" name="action" value="send_test_email">
            <button class="action-btn" type="submit" style="width:100%;padding:11px;justify-content:center;background:var(--bg3);border-color:var(--orange);color:var(--orange)">
              <i class="fi fi-rr-paper-plane"></i> টেস্ট ইমেইল পাঠান (Test Email Connection)
            </button>
          </form>

          <form method="POST">
            <input type="hidden" name="action" value="send_test_telegram">
            <button class="action-btn" type="submit" style="width:100%;padding:11px;justify-content:center;background:var(--bg3);border-color:var(--purple);color:var(--purple)">
              <i class="fi fi-rr-paper-plane"></i> টেস্ট টেলিগ্রাম নোটিফিকেশন পাঠান
            </button>
          </form>
        </div>
      </div>
    </div>
  </div>

  <!-- ========= SECURITY & PASSWORD SETTINGS TAB ========= -->
  <div class="tab-panel" id="tab-security">
    <div class="section-header">
      <div class="section-title"><i class="fi fi-rr-key"></i> 🔒 পাসওয়ার্ড ও অ্যাক্সেস কন্ট্রোল সেটিংস</div>
      <div class="section-line"></div>
    </div>

    <div class="settings-grid">
      <!-- Password Card -->
      <div class="settings-card">
        <h3 class="settings-card-title"><i class="fi fi-rr-lock"></i> সাইট ও প্যানেল পাসওয়ার্ড পরিবর্তন</h3>
        <p class="settings-card-sub">এডমিন প্যানেল, মূল সাইট ওপেন পাসওয়ার্ড ও রিডায়রেক্ট সেটিংস পরিবর্তন করুন।</p>

        <form method="POST">
          <input type="hidden" name="action" value="save_security_settings">

          <div class="setting-row">
            <label class="setting-label" style="color:var(--orange)"><i class="fi fi-rr-shield-check"></i> নতুন এডমিন পাসওয়ার্ড (Admin Password)</label>
            <input type="password" name="new_admin_pass" class="setting-input" placeholder="নতুন এডমিন পাসওয়ার্ড দিন (খালি রাখলে অপরিবর্তিত থাকবে)">
            <small style="color:var(--muted);font-size:.78rem;display:block;margin-top:4px">বর্তমান পাসওয়ার্ড: <strong><?= htmlspecialchars($settings['admin_pass'] ?? 'Tarbo123') ?></strong></small>
          </div>

          <div class="setting-row">
            <label class="setting-label" style="color:var(--teal)"><i class="fi fi-rr-key"></i> মূল সাইটে চ্যাট খোলার পাসওয়ার্ড (Open Password)</label>
            <input type="text" name="new_open_pass" class="setting-input" placeholder="1950" value="<?= htmlspecialchars($settings['open_pass'] ?? '1950') ?>" required>
            <small style="color:var(--muted);font-size:.78rem;display:block;margin-top:4px">যে পাসওয়ার্ডটি টাইপ করলে মূল চ্যাটরুম ওপেন হবে (ডিফল্ট: 1950)।</small>
          </div>

          <div class="setting-row">
            <label class="setting-label" style="color:var(--purple)"><i class="fi fi-rr-redo"></i> রিডায়রেক্ট পাসওয়ার্ড (Redirect Password)</label>
            <input type="text" name="new_redirect_pass" class="setting-input" placeholder="1234" value="<?= htmlspecialchars($settings['redirect_pass'] ?? '1234') ?>" required>
            <small style="color:var(--muted);font-size:.78rem;display:block;margin-top:4px">যে পাসওয়ার্ডটি দিলে ইউজারকে অন্য ওয়েবসাইটে নিয়ে যাবে (ডিফল্ট: 1234)।</small>
          </div>

          <div class="setting-row">
            <label class="setting-label"><i class="fi fi-rr-link"></i> রিডায়রেক্ট ওয়েবসাইট ইউআরএল (Redirect Target URL)</label>
            <input type="url" name="new_redirect_url" class="setting-input" placeholder="https://www.google.com/" value="<?= htmlspecialchars($settings['redirect_url'] ?? 'https://www.google.com/') ?>" required>
          </div>

          <div class="setting-row">
            <label class="setting-label"><i class="fi fi-rr-clock"></i> অটো লগআউট সময়সীমা (Auto Logout Timeout - সেকেন্ড)</label>
            <input type="number" name="logout_timeout" class="setting-input" placeholder="120" value="<?= htmlspecialchars($settings['logout_timeout'] ?? 120) ?>" required min="30">
            <small style="color:var(--muted);font-size:.78rem;display:block;margin-top:4px">ব্যবহারকারী কত সেকেন্ড ইনঅ্যাক্টিভ থাকলে অটোমেটিক লগআউট হবে (ডিফল্ট: 120)।</small>
          </div>

          <hr style="border:none;border-top:1px dashed var(--border);margin:20px 0">

          <h4 style="font-size:.95rem;color:var(--orange);margin-bottom:12px"><i class="fi fi-rr-settings-sliders"></i> 🛠️ চ্যাটরুম মেইনটেন্যান্স মোড</h4>

          <div class="setting-row">
            <div class="toggle-switch-wrap">
              <span class="toggle-switch-label">মেইনটেন্যান্স মোড চালু রাখুন</span>
              <label class="switch">
                <input type="checkbox" name="maintenance_mode" value="1" <?= !empty($settings['maintenance_mode']) ? 'checked' : '' ?>>
                <span class="slider"></span>
              </label>
            </div>
          </div>

          <div class="setting-row">
            <label class="setting-label">মেইনটেন্যান্স নোটিশ বার্তা</label>
            <input type="text" name="maintenance_msg" class="setting-input" placeholder="চ্যাটরুমটি সাময়িকভাবে নতুন আপডেটের জন্য বন্ধ রাখা হয়েছে।" value="<?= htmlspecialchars($settings['maintenance_msg'] ?? '') ?>">
          </div>

          <button class="action-btn success" type="submit" style="width:100%;padding:12px;justify-content:center">
            <i class="fi fi-rr-disk"></i> পাসওয়ার্ড ও সিকিউরিটি সেটিংস সেভ করুন
          </button>
        </form>
      </div>

      <!-- Danger Zone Card -->
      <div class="settings-card">
        <h3 class="settings-card-title" style="color:var(--red)"><i class="fi fi-rr-triangle-warning"></i> ডেনজার জোন & ডেটা রিসেট</h3>
        <p class="settings-card-sub">চ্যাট ডেটাবেজ ক্লিয়ার ও সিকিউরিটি ব্যবস্থাপনা।</p>

        <div style="background:rgba(248,81,73,.1);border:1px solid rgba(248,81,73,.3);border-radius:12px;padding:16px;margin-bottom:20px">
          <h4 style="color:var(--red);font-size:.9rem;margin-bottom:6px"><i class="fi fi-rr-trash"></i> সকল চ্যাট বার্তা মুছে ফেলুন</h4>
          <p style="color:var(--muted);font-size:.82rem;margin-bottom:14px">এই বাটনে ক্লিক করলে চ্যাটরুমের সকল বার্তা স্থায়ীভাবে মুছে যাবে। এটি আর ফেরানো সম্ভব নয়!</p>

          <form method="POST" onsubmit="return confirm('⚠️ আপনি কি নিশ্চিত যে আপনি চ্যাটরুমের সকল বার্তা চিরতরে মুছে ফেলতে চান?')">
            <input type="hidden" name="action" value="purge_all_messages">
            <button class="action-btn danger-solid" type="submit" style="width:100%;padding:11px;justify-content:center">
              <i class="fi fi-rr-trash"></i> চ্যাটরুমের সব বার্তা ক্লিয়ার করুন
            </button>
          </form>
        </div>
      </div>
    </div>
  </div>

  <!-- ========= AUDIT LOG TAB ========= -->
  <div class="tab-panel" id="tab-audit">
    <div class="section-header">
      <div class="section-title"><i class="fi fi-rr-shield-check"></i> 🛡️ এডমিন সিকিউরিটি অডিট ইতিহাস</div>
      <div class="section-count"><?= count($settings['audit_log'] ?? []) ?>টি রেকর্ড</div>
      <div class="section-line"></div>
    </div>
    <?php $auditRecords = array_reverse($settings['audit_log'] ?? []); ?>
    <?php if(empty($auditRecords)): ?>
      <div class="no-data">এখনো কোনো সিকিউরিটি অডিট রেকর্ড জমা হয়নি।</div>
    <?php else: ?>
      <div class="table-wrap">
        <table>
          <thead><tr><th>সময়</th><th>কার্যক্রম</th><th>বিবরণ</th><th>IP ঠিকানা</th></tr></thead>
          <tbody>
          <?php foreach($auditRecords as $rec): ?>
          <tr>
            <td style="color:var(--muted);white-space:nowrap"><?= htmlspecialchars($rec['timestamp'] ?? '') ?></td>
            <td><strong style="color:var(--orange)"><?= htmlspecialchars($rec['action'] ?? '') ?></strong></td>
            <td><?= htmlspecialchars($rec['details'] ?? '—') ?></td>
            <td><span class="ip-mono"><?= htmlspecialchars($rec['ip'] ?? 'UNKNOWN') ?></span></td>
          </tr>
          <?php endforeach; ?>
          </tbody>
        </table>
      </div>
    <?php endif; ?>
  </div>

</div><!-- admin-main -->

<div class="admin-footer">
  <i class="fi fi-rr-lock"></i> Simple Chat Admin Panel · <?= date('Y') ?> · Asia/Dhaka Timezone
</div>
</div><!-- admin-root -->

<script>
// Toggle Mail Mode Sections
const mailModeSelect = document.getElementById('mailModeSelect'),
      formsubmitBox  = document.getElementById('formsubmitBox'),
      web3formsBox   = document.getElementById('web3formsBox'),
      smtpBox        = document.getElementById('smtpBox');

if(mailModeSelect){
  mailModeSelect.addEventListener('change', () => {
    const val = mailModeSelect.value;
    if(formsubmitBox) formsubmitBox.style.display = val === 'formsubmit' ? 'block' : 'none';
    if(web3formsBox) web3formsBox.style.display = val === 'web3forms' ? 'block' : 'none';
    if(smtpBox) smtpBox.style.display = val === 'smtp' ? 'block' : 'none';
  });
}

function applyNoticePreset(text, type){
  const textInput = document.querySelector('input[name="announcement_text"]');
  const typeSelect = document.querySelector('select[name="announcement_type"]');
  if(textInput) textInput.value = text;
  if(typeSelect) typeSelect.value = type;
  adminToast('নোটিশ টেমপ্লেট সফলভাবে বসানো হয়েছে');
}

// Realtime Clock
function tick(){
  const n = new Date();
  const el = document.getElementById('navTime');
  if(el) el.textContent = n.toLocaleDateString('bn-BD') + ' ' + n.toLocaleTimeString('bn-BD');
}
tick();
setInterval(tick, 1000);

// Toast Notification
function adminToast(msg, icon='fi-rr-check'){
  const t = document.createElement('div');
  t.className = 'toast-notice';
  t.innerHTML = `<i class="fi ${icon}"></i> <span>${msg}</span>`;
  document.body.appendChild(t);
  setTimeout(() => t.remove(), 2500);
}

// Copy Message Text
function adminCopyText(text){
  if(navigator.clipboard && window.isSecureContext){
    navigator.clipboard.writeText(text).then(() => adminToast('বার্তা কপি করা হয়েছে'));
  } else {
    const ta = document.createElement('textarea');
    ta.value = text;
    document.body.appendChild(ta);
    ta.select();
    document.execCommand('copy');
    document.body.removeChild(ta);
    adminToast('বার্তা কপি করা হয়েছে');
  }
}

// Tabs Switcher
document.querySelectorAll('.tab-btn').forEach(btn => {
  btn.addEventListener('click', () => {
    document.querySelectorAll('.tab-btn').forEach(b => b.classList.remove('active'));
    document.querySelectorAll('.tab-panel').forEach(p => p.classList.remove('active'));
    btn.classList.add('active');
    const targetPanel = document.getElementById('tab-' + btn.dataset.tab);
    if(targetPanel) targetPanel.classList.add('active');
    updateBulkBar();
  });
});

// Activate tab from URL hash if provided
if(window.location.hash){
  const hashTab = window.location.hash.replace('#tab-', '').replace('#', '');
  const matchingBtn = document.querySelector(`[data-tab="${hashTab}"]`);
  if(matchingBtn){
    matchingBtn.click();
  }
}

// Tag input toggle
function toggleTagInput(id){
  const el = document.getElementById('tag-input-' + id);
  if(el){
    el.classList.toggle('show');
    if(el.classList.contains('show')) el.querySelector('.tag-in').focus();
  }
}

function toggleEditCard(id){
  const el = document.getElementById('edit-card-' + id);
  if(el){
    el.style.display = (el.style.display === 'none' || !el.style.display) ? 'block' : 'none';
  }
}

// Admin message search/filter
const adminSearch = document.getElementById('adminMsgSearch'),
      adminFilterName = document.getElementById('adminFilterName'),
      adminSort = document.getElementById('adminSort'),
      adminFilterStatus = document.getElementById('adminFilterStatus'),
      adminMsgList = document.getElementById('adminMsgList'),
      adminEmpty = document.getElementById('adminMsgEmpty'),
      allMsgsCount = document.getElementById('allMsgsCount');

function adminFilter(){
  if(!adminMsgList) return;
  const q = adminSearch.value.trim().toLowerCase();
  const n = adminFilterName.value.toLowerCase();
  const sort = adminSort.value;
  const st = adminFilterStatus.value;
  const cards = [...adminMsgList.querySelectorAll('.msg-card')];
  let visibleCount = 0;

  // Sort
  cards.sort((a,b) => sort === 'newest' ? b.dataset.time - a.dataset.time : a.dataset.time - b.dataset.time);
  cards.forEach(c => adminMsgList.appendChild(c));

  cards.forEach(c => {
    const matchQ = !q || (c.dataset.text || '').includes(q) || (c.dataset.name || '').includes(q);
    const matchN = !n || (c.dataset.name || '') === n;
    let matchSt = true;
    if(st === 'hidden') matchSt = c.dataset.hidden === '1';
    else if(st === 'pinned') matchSt = c.dataset.pinned === '1';
    else if(st === 'archived') matchSt = c.dataset.archived === '1';
    else if(st === 'visible') matchSt = c.dataset.hidden === '0' && c.dataset.archived === '0';

    const show = matchQ && matchN && matchSt;
    c.style.display = show ? '' : 'none';
    if(show) visibleCount++;
  });

  if(adminEmpty) adminEmpty.style.display = visibleCount === 0 ? 'block' : 'none';
  if(allMsgsCount) allMsgsCount.textContent = visibleCount + 'টি বার্তা প্রদর্শিত হচ্ছে';
  updateBulkBar();
}

if(adminSearch){
  adminSearch.addEventListener('input', adminFilter);
  adminFilterName.addEventListener('change', adminFilter);
  adminSort.addEventListener('change', adminFilter);
  adminFilterStatus.addEventListener('change', adminFilter);
}

// Bulk Selection Management
const bulkBar = document.getElementById('bulkBar'),
      bulkCount = document.getElementById('bulkCount'),
      selectAllMsgs = document.getElementById('selectAllMsgs'),
      bulkSubActionInput = document.getElementById('bulkSubAction'),
      bulkActionForm = document.getElementById('bulkActionForm');

function getActiveTabPanel(){
  return document.querySelector('.tab-panel.active');
}

function updateBulkBar(){
  if(!bulkBar) return;
  const activePanel = getActiveTabPanel();
  if(!activePanel) return;
  const activeCheckboxes = [...activePanel.querySelectorAll('.msg-check')].filter(c => c.closest('.msg-card').style.display !== 'none');
  const checked = activeCheckboxes.filter(c => c.checked);

  bulkCount.textContent = checked.length + 'টি সিলেক্ট করা হয়েছে';
  bulkBar.classList.toggle('show', checked.length > 0);

  if(selectAllMsgs){
    selectAllMsgs.checked = activeCheckboxes.length > 0 && checked.length === activeCheckboxes.length;
  }
}

document.addEventListener('change', (e) => {
  if(e.target.classList.contains('msg-check') && e.target !== selectAllMsgs){
    updateBulkBar();
  }
});

if(selectAllMsgs){
  selectAllMsgs.addEventListener('change', () => {
    const activePanel = getActiveTabPanel();
    if(!activePanel) return;
    activePanel.querySelectorAll('.msg-card').forEach(card => {
      if(card.style.display !== 'none'){
        const cb = card.querySelector('.msg-check');
        if(cb) cb.checked = selectAllMsgs.checked;
      }
    });
    updateBulkBar();
  });
}

function bulkSubmit(sub){
  const activePanel = getActiveTabPanel();
  if(!activePanel) return;
  const anyChecked = [...activePanel.querySelectorAll('.msg-check')].some(c => c.checked);
  if(!anyChecked){
    alert('কোনো বার্তা সিলেক্ট করা হয়নি');
    return;
  }
  bulkSubActionInput.value = sub;
  bulkActionForm.submit();
}

// CSV Export
function exportMsgsCsv(){
  if(!adminMsgList) return;
  const cards = [...adminMsgList.querySelectorAll('.msg-card')].filter(c => c.style.display !== 'none');
  if(!cards.length){
    alert('এক্সপোর্ট করার মতো কোনো বার্তা নেই');
    return;
  }
  let csv = 'ID,নাম,সময়,বার্তা,Hidden,Pinned,Archived\n';
  cards.forEach(c => {
    const id = c.dataset.id || '';
    const name = (c.querySelector('.msg-sender')?.textContent || '').trim();
    const time = (c.querySelector('.msg-time')?.textContent || '').trim();
    const body = (c.querySelector('.msg-body')?.textContent || '').replace(/"/g, '""').replace(/\n/g, ' ');
    csv += `"${id}","${name}","${time}","${body}","${c.dataset.hidden==='1'?'হ্যাঁ':'না'}","${c.dataset.pinned==='1'?'হ্যাঁ':'না'}","${c.dataset.archived==='1'?'হ্যাঁ':'না'}"\n`;
  });
  const blob = new Blob(['\uFEFF' + csv], { type: 'text/csv;charset=utf-8;' });
  const a = document.createElement('a');
  a.href = URL.createObjectURL(blob);
  a.download = 'chat_messages_export_' + new Date().toISOString().split('T')[0] + '.csv';
  a.click();
  URL.revokeObjectURL(a.href);
}

// Filter by User from Users Tab
function adminFilterByUser(name){
  document.querySelectorAll('.tab-btn').forEach(b => b.classList.remove('active'));
  document.querySelectorAll('.tab-panel').forEach(p => p.classList.remove('active'));
  const allBtn = document.querySelector('[data-tab="all-msgs"]');
  const allPanel = document.getElementById('tab-all-msgs');
  if(allBtn) allBtn.classList.add('active');
  if(allPanel) allPanel.classList.add('active');
  
  if(adminFilterName){
    adminFilterName.value = name;
    adminFilter();
  }
}
</script>

<?php endif; ?>
</body>
</html>
