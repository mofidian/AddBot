<?php
ini_set('log_errors', '1');
ini_set('display_errors', '0');
ini_set('error_log', __DIR__ . '/error_log');

define('API_KEY', '8889681563:AAHoCjJfC7HCWM_MDf_YTHzapbcENP4v3ig');
define('SECRET', '6c69ae41325f7ba897628264da3dbe56f98ad3fc36a2c2c0');   // همین مقدار در setWebhook هم داده می‌شود
define('DEV', 208549102);         // آیدی عددی مدیر ربات
define('BOT_USER', 'addtochatbot');
define('CHANNEL', 'FoxTeam01');   // ربات باید ادمین کانال باشد
define('DATA', __DIR__ . '/data');

if (!hash_equals(SECRET, $_SERVER['HTTP_X_TELEGRAM_BOT_API_SECRET_TOKEN'] ?? '')) {
    http_response_code(403);
    exit;
}

/* ---------- توابع ---------- */

function bot($method, $params = []) {
    $ch = curl_init('https://api.telegram.org/bot' . API_KEY . '/' . $method);
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_POSTFIELDS => $params,
        CURLOPT_CONNECTTIMEOUT => 10,
        CURLOPT_TIMEOUT => 20,
    ]);
    $res = curl_exec($ch);
    if ($res === false) {
        error_log("$method: " . curl_error($ch));
        return null;
    }
    $json = json_decode($res, true);
    if (empty($json['ok'])) error_log("$method: $res");
    return $json;
}

function get($file, $default = '') {
    $path = DATA . "/$file";
    return is_file($path) ? trim(file_get_contents($path)) : $default;
}

function put($file, $value) {
    $path = DATA . "/$file";
    if (!is_dir(dirname($path))) mkdir(dirname($path), 0755, true);
    file_put_contents($path, $value, LOCK_EX);
}

function increment($file) {
    put($file, (int) get($file, '0') + 1);
}

function lines($file) {
    $path = DATA . "/$file";
    return is_file($path) ? file($path, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) : [];
}

/* اگر تکراری نبود اضافه می‌کند و true برمی‌گرداند */
function addLine($file, $value) {
    if (in_array((string) $value, lines($file), true)) return false;
    $path = DATA . "/$file";
    if (!is_dir(dirname($path))) mkdir(dirname($path), 0755, true);
    file_put_contents($path, "$value\n", FILE_APPEND | LOCK_EX);
    return true;
}

function send($chat, $text, $keyboard = null, $reply = null) {
    $p = ['chat_id' => $chat, 'text' => $text, 'parse_mode' => 'HTML'];
    if ($keyboard) $p['reply_markup'] = json_encode(['inline_keyboard' => $keyboard]);
    if ($reply) $p['reply_to_message_id'] = $reply;
    return bot('sendMessage', $p);
}

function edit($chat, $msg, $text, $keyboard) {
    bot('editMessageText', [
        'chat_id' => $chat, 'message_id' => $msg, 'text' => $text, 'parse_mode' => 'HTML',
        'reply_markup' => json_encode(['inline_keyboard' => $keyboard]),
    ]);
}

function btn($text, $data) {
    return ['text' => (string) $text, 'callback_data' => $data];
}

function isAdmin($chat, $user) {
    $r = bot('getChatMember', ['chat_id' => $chat, 'user_id' => $user]);
    return in_array($r['result']['status'] ?? '', ['creator', 'administrator'], true);
}

function groupPanel($chat) {
    return [
        [btn(get("gp/$chat/adding.txt", 'on'), 'bot'), btn('🤖 وضعیت ربات', 'bot')],
        [btn(get("gp/$chat/stats.txt", '0'), 'noop'), btn('🕶 آمار کل', 'noop')],
        [btn('👾 حداقل عضو کردن 👾', 'noop')],
        [btn('➕', 'plus'), btn(get("gp/$chat/setadd.txt", '5'), 'noop'), btn('➖', 'minus')],
        [btn('🔖 راهنما', 'help')],
    ];
}

function devPanel() {
    return [
        [btn('🤖 آمار کلی ربات', 'stats_all')],
        [btn('📍 ارسال پیام', 'broadcast')],
    ];
}

const HELP = "🔻 راهنمای ربات 🔻

▪️ /panel تنظیمات
▪️ /stats تعداد اعضای اضافه‌شده
▪️ /setadd عدد — حداقل اد برای هر نفر (۱ تا ۲۰)
▪️ /bot on یا /bot off فعال و غیرفعال کردن";

const WELCOME = "😼👾 به ربات اد کن طلائی خوش آمدید

⭐️ این ربات اعضای گروه را ملزم می‌کند قبل از چت کردن چند نفر را به گروه اضافه کنند.

🎃 ربات را در گروه اد و ادمین کنید، سپس /add را در گروه بفرستید.";

/* ---------- محافظت از پوشه داده ---------- */

if (!is_file(DATA . '/.htaccess')) put('.htaccess', "Require all denied\n");

$update = json_decode(file_get_contents('php://input'), true);
if (!$update) exit;

/* ---------- دکمه‌ها ---------- */

if (isset($update['callback_query'])) {
    $cb   = $update['callback_query'];
    $data = $cb['data'] ?? '';
    $user = $cb['from']['id'];
    $chat = $cb['message']['chat']['id'];
    $msg  = $cb['message']['message_id'];
    $private = $cb['message']['chat']['type'] === 'private';

    if ($private) {
        if ($user != DEV) exit;
        bot('answerCallbackQuery', ['callback_query_id' => $cb['id']]);
        $back = [btn('🔙 بازگشت', 'home')];
        if ($data === 'home') {
            put('step.txt', '');
            edit($chat, $msg, 'پنل مدیریت ربات', devPanel());
        } elseif ($data === 'stats_all') {
            edit($chat, $msg, "👤 کاربران: " . count(lines('user/userstart.txt'))
                . "\n👥 گروه‌ها: " . count(lines('gp/gpadding.txt'))
                . "\n🗑 پیام‌های حذف‌شده: " . get('gp/alldelmesage.txt', '0')
                . "\n➕ اعضای اضافه‌شده: " . get('gp/alladding.txt', '0'), [$back]);
        } elseif ($data === 'broadcast') {
            edit($chat, $msg, 'نوع ارسال را انتخاب کنید', [
                [btn('ارسال به کاربران', 'send_users'), btn('فوروارد به کاربران', 'fwd_users')],
                [btn('ارسال به گروه‌ها', 'send_groups'), btn('فوروارد به گروه‌ها', 'fwd_groups')],
                [btn('ارسال به همه', 'send_all'), btn('فوروارد به همه', 'fwd_all')],
                $back,
            ]);
        } elseif (preg_match('/^(send|fwd)_(users|groups|all)$/', $data)) {
            put('step.txt', $data);
            edit($chat, $msg, 'پیام خود را بفرستید', [$back]);
        }
        exit;
    }

    if (!isAdmin($chat, $user)) {
        bot('answerCallbackQuery', ['callback_query_id' => $cb['id'], 'text' => 'فقط ادمین‌ها', 'show_alert' => 'true']);
        exit;
    }
    bot('answerCallbackQuery', ['callback_query_id' => $cb['id']]);

    if ($data === 'help') {
        edit($chat, $msg, HELP, [[btn('🔙 بازگشت', 'panel')]]);
        exit;
    }
    if ($data === 'bot') {
        put("gp/$chat/adding.txt", get("gp/$chat/adding.txt", 'on') === 'on' ? 'off' : 'on');
    } elseif ($data === 'plus' || $data === 'minus') {
        $n = (int) get("gp/$chat/setadd.txt", '5') + ($data === 'plus' ? 1 : -1);
        put("gp/$chat/setadd.txt", max(1, min(20, $n)));
    } elseif ($data !== 'panel') {
        exit;
    }
    edit($chat, $msg, 'پنل تنظیمات', groupPanel($chat));
    exit;
}

/* ---------- پیام‌ها ---------- */

$message = $update['message'] ?? $update['edited_message'] ?? null;
if (!$message || !isset($message['from'])) exit;

$chat = $message['chat']['id'];
$type = $message['chat']['type'];
$user = $message['from']['id'];
$mid  = $message['message_id'];
$text = trim($message['text'] ?? '');
$command = str_ireplace('@' . BOT_USER, '', $text);

/* ---------- چت خصوصی ---------- */

if ($type === 'private') {
    $r = bot('getChatMember', ['chat_id' => '@' . CHANNEL, 'user_id' => $user]);
    if (in_array($r['result']['status'] ?? '', ['left', 'kicked'], true)) {
        send($chat, "برای استفاده از ربات عضو کانال @" . CHANNEL . " شوید و دوباره /start بزنید.", null, $mid);
        exit;
    }

    if ($command === '/start') {
        addLine('user/userstart.txt', $user);
        send($chat, WELCOME, null, $mid);
    } elseif ($user == DEV && $command === '/panel') {
        put('step.txt', '');
        send($chat, 'پنل مدیریت ربات', devPanel(), $mid);
    } elseif ($user == DEV && get('step.txt') !== '') {
        [$mode, $target] = explode('_', get('step.txt'));
        put('step.txt', '');

        $list = [];
        if ($target !== 'groups') $list = lines('user/userstart.txt');
        if ($target !== 'users') $list = array_merge($list, lines('gp/gpadding.txt'));
        $list = array_unique($list);

        // اول به تلگرام جواب می‌دهیم تا آپدیت را دوباره نفرستد
        ignore_user_abort(true);
        set_time_limit(0);
        if (function_exists('fastcgi_finish_request')) fastcgi_finish_request();

        $method = $mode === 'fwd' ? 'forwardMessage' : 'copyMessage';
        $ok = 0;
        foreach ($list as $id) {
            $res = bot($method, ['chat_id' => $id, 'from_chat_id' => $chat, 'message_id' => $mid]);
            if (!empty($res['ok'])) $ok++;
            usleep(60000);
        }
        send($chat, "ارسال شد: $ok از " . count($list), devPanel());
    }
    exit;
}

/* ---------- گروه ---------- */

if ($type !== 'group' && $type !== 'supergroup') exit;

// اعضای جدید
if (!empty($message['new_chat_members'])) {
    foreach ($message['new_chat_members'] as $new) {
        $id = $new['id'];
        if (!empty($new['is_bot'])) {
            if (strcasecmp($new['username'] ?? '', BOT_USER) !== 0 && !isAdmin($chat, $user)) {
                bot('banChatMember', ['chat_id' => $chat, 'user_id' => $id]);
                send($chat, 'اضافه کردن ربات مجاز نیست');
            }
            continue;
        }
        // ورود با لینک یا عضو تکراری شمرده نمی‌شود
        if ($id == $user || !addLine("gp/$chat/added.txt", $id)) continue;
        increment("gp/$chat/$user/youadding.txt");
        increment("gp/$chat/stats.txt");
        increment('gp/alladding.txt');
    }
    exit;
}
if (isset($message['left_chat_member'])) exit;
if (isset($message['sender_chat']) && $message['sender_chat']['id'] != $chat) exit;

// دستورها (فقط ادمین)
if (preg_match('~^/(add|stats|panel|help|setadd|bot)(\s+\S+)?$~u', $command, $m)) {
    $admin = isset($message['sender_chat']) || isAdmin($chat, $user);
    if ($admin) {
        $cmd = $m[1];
        $arg = trim($m[2] ?? '');
        if ($cmd === 'add') {
            if (addLine('gp/gpadding.txt', $chat)) increment('gp/numbergp.txt');
            if (get("gp/$chat/setadd.txt") === '') put("gp/$chat/setadd.txt", '5');
            put("gp/$chat/adding.txt", 'on');
            put("gp/$chat/chatadding.txt", $chat);
            send($chat, 'گروه ثبت شد', [[btn('پنل مدیریتی', 'panel'), btn('راهنما', 'help')]], $mid);
        } elseif ($cmd === 'stats') {
            send($chat, 'تا الان <b>' . get("gp/$chat/stats.txt", '0') . '</b> نفر اضافه شده‌اند', null, $mid);
        } elseif ($cmd === 'panel') {
            send($chat, 'پنل تنظیمات', groupPanel($chat), $mid);
        } elseif ($cmd === 'help') {
            send($chat, HELP, null, $mid);
        } elseif ($cmd === 'setadd') {
            if (ctype_digit($arg) && $arg >= 1 && $arg <= 20) {
                put("gp/$chat/setadd.txt", $arg);
                send($chat, "حداقل اد برای هر نفر: <b>$arg</b>", null, $mid);
            } else {
                send($chat, 'عدد باید بین ۱ تا ۲۰ باشد', null, $mid);
            }
        } elseif ($cmd === 'bot' && ($arg === 'on' || $arg === 'off')) {
            put("gp/$chat/adding.txt", $arg);
            send($chat, $arg === 'on' ? 'ربات روشن شد' : 'ربات خاموش شد', null, $mid);
        }
        exit;
    }
}

// اجبار به اد کردن
if (get("gp/$chat/chatadding.txt") === '' || get("gp/$chat/adding.txt") !== 'on') exit;
if (isset($message['sender_chat'])) exit;

$need = (int) get("gp/$chat/setadd.txt", '5');
$have = (int) get("gp/$chat/$user/youadding.txt", '0');
if ($have >= $need || isAdmin($chat, $user)) exit;

bot('deleteMessage', ['chat_id' => $chat, 'message_id' => $mid]);
increment('gp/alldelmesage.txt');

// برای هر تعداد فقط یک بار اخطار داده می‌شود
if (get("gp/$chat/$user/warned.txt") !== (string) $have) {
    put("gp/$chat/$user/warned.txt", $have);
    $name = htmlspecialchars($message['from']['first_name'] ?? 'کاربر');
    send($chat, "کاربر $name\nهنوز <b>$need</b> نفر به گروه اضافه نکرده‌اید.\nتعداد اضافه‌شده توسط شما: <b>$have</b>");
}
