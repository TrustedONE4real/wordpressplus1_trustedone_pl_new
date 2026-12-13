<?php
/**
 * TrustedONE LABS - Authentication System v2
 * Users stored in labs-users.json
 */

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

// Users JSON file path
define('LABS_USERS_FILE', __DIR__ . '/labs-users.json');

/**
 * Load users from JSON file
 */
function labs_load_users() {
    if (!file_exists(LABS_USERS_FILE)) {
        return [];
    }
    $data = json_decode(file_get_contents(LABS_USERS_FILE), true);
    return $data['users'] ?? [];
}

/**
 * Save users to JSON file
 */
function labs_save_users($users) {
    $data = ['users' => $users];
    return file_put_contents(LABS_USERS_FILE, json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE));
}

/**
 * Get single user by login
 */
function labs_get_user($login) {
    $users = labs_load_users();
    return $users[$login] ?? null;
}

/**
 * Update single user
 */
function labs_update_user($login, $data) {
    $users = labs_load_users();
    if (isset($users[$login])) {
        $users[$login] = array_merge($users[$login], $data);
        return labs_save_users($users);
    }
    return false;
}

/**
 * Check if user is logged in
 */
function labs_is_logged_in() {
    return isset($_SESSION['labs_user']) && !empty($_SESSION['labs_user']);
}

/**
 * Get current logged in user data
 */
function labs_get_current_user() {
    if (!labs_is_logged_in()) {
        return null;
    }
    $login = $_SESSION['labs_user'];
    $user = labs_get_user($login);
    if ($user) {
        $user['login'] = $login;
        // Backward compatibility
        $user['name'] = ($user['first_name'] ?? '') . ' ' . ($user['last_name'] ?? '');
        $user['username'] = $login;
    }
    return $user;
}

/**
 * Check if current user is GOD
 */
function labs_is_god() {
    $user = labs_get_current_user();
    return $user && ($user['limit_type'] ?? '') === 'god';
}

/**
 * Check if user can use the service
 */
function labs_can_use() {
    $user = labs_get_current_user();
    if (!$user) return false;
    if (!empty($user['suspended'])) return false;
    if (($user['limit_type'] ?? '') === 'god') return true;

    $remaining = ($user['limit_value'] ?? 0) - ($user['used_value'] ?? 0);
    return $remaining > 0;
}

/**
 * Get remaining limit
 */
function labs_get_remaining() {
    $user = labs_get_current_user();
    if (!$user) return 0;
    if (($user['limit_type'] ?? '') === 'god') return PHP_INT_MAX;
    return max(0, ($user['limit_value'] ?? 0) - ($user['used_value'] ?? 0));
}

/**
 * Format remaining limit (dla użytkownika - tylko %)
 * Tokeny przeliczane na PLN tylko w panelu admina.
 */
function labs_format_remaining() {
    $user = labs_get_current_user();
    if (!$user) return '';
    if (!empty($user['suspended'])) return 'Zawieszony';
    if (($user['limit_type'] ?? '') === 'god') return '∞';

    $remaining = labs_get_remaining();
    $total = $user['limit_value'] ?? 0;

    if (($user['limit_type'] ?? '') === 'tokens') {
        // Użytkownik widzi tylko procent pozostałego budżetu
        $percent = $total > 0 ? round(($remaining / $total) * 100) : 0;
        return $percent . '% pozostało';
    }
    return $remaining . ' / ' . $total . ' akcji';
}

/**
 * Format remaining limit for admin (tokeny + PLN)
 * Przelicznik: ~50 000 tokenów ≈ 1 PLN (gpt-4.1 średnio)
 */
function labs_format_remaining_admin($user) {
    if (!$user) return '-';
    if (!empty($user['suspended'])) return 'Zawieszony';
    if (($user['limit_type'] ?? '') === 'god') return '∞ (GOD)';

    $total = $user['limit_value'] ?? 0;
    $used = $user['used_value'] ?? 0;
    $remaining = max(0, $total - $used);

    if (($user['limit_type'] ?? '') === 'tokens') {
        $percent = $total > 0 ? round(($remaining / $total) * 100) : 0;
        // Przelicznik: ~50 000 tokenów ≈ 1 PLN
        $pln_remaining = round($remaining / 50000, 2);
        $pln_used = round($used / 50000, 2);
        return $percent . '% (~' . $pln_remaining . ' PLN zostało, ~' . $pln_used . ' PLN zużyte)';
    }
    return $remaining . ' / ' . $total . ' akcji';
}

/**
 * Login user
 */
function labs_login($login, $password) {
    $login = strtolower(trim($login));
    $user = labs_get_user($login);

    if (!$user) {
        return ['success' => false, 'error' => 'Nieprawidlowy login lub haslo'];
    }

    if (($user['password'] ?? '') !== $password) {
        return ['success' => false, 'error' => 'Nieprawidlowy login lub haslo'];
    }

    if (!empty($user['suspended'])) {
        return ['success' => false, 'error' => 'Konto zostalo zawieszone'];
    }

    $_SESSION['labs_user'] = $login;
    $_SESSION['labs_login_time'] = time();

    // Update last login
    labs_update_user($login, ['last_login' => date('c')]);

    // Send login notification email
    labs_notify_login($login);

    return ['success' => true];
}

/**
 * Logout user
 */
function labs_logout() {
    unset($_SESSION['labs_user']);
    unset($_SESSION['labs_login_time']);
    session_destroy();
}

/**
 * Register usage for an app
 */
function labs_register_usage($app_id = null, $cost = 1) {
    $user = labs_get_current_user();
    if (!$user) return false;

    $login = $user['login'];
    $users = labs_load_users();

    if (!isset($users[$login])) return false;

    $now = date('c');
    $is_first_usage = empty($users[$login]['first_usage']);

    // Track first and last usage dates
    if ($is_first_usage) {
        $users[$login]['first_usage'] = $now;
    }
    $users[$login]['last_usage'] = $now;

    // GOD mode - track dates but don't count usage
    if (($user['limit_type'] ?? '') === 'god') {
        $result = labs_save_users($users);
        // Notify first activity even for GOD (for tracking)
        if ($is_first_usage && $app_id) {
            labs_notify_first_activity($login, $app_id);
        }
        return $result;
    }

    // Get limit info before update
    $limit_value = $users[$login]['limit_value'] ?? 0;
    $used_before = $users[$login]['used_value'] ?? 0;
    $percent_before = $limit_value > 0 ? ($used_before / $limit_value) * 100 : 0;

    // Update used value
    // UWAGA: $cost to LICZBA TOKENÓW (prompt + completion z OpenAI API).
    // Budżet ustawiany w tokenach, wyświetlany procentowo (ile % zostało).
    // NIE ZMIENIAĆ NA PLN - decyzja właściciela.
    if (($user['limit_type'] ?? '') === 'tokens') {
        $users[$login]['used_value'] = ($users[$login]['used_value'] ?? 0) + $cost;
    } else {
        $users[$login]['used_value'] = ($users[$login]['used_value'] ?? 0) + 1;
    }

    // Update app usage if app_id provided
    if ($app_id) {
        if (!isset($users[$login]['apps_usage'])) {
            $users[$login]['apps_usage'] = [];
        }
        if (!isset($users[$login]['apps_usage'][$app_id])) {
            $users[$login]['apps_usage'][$app_id] = 0;
        }
        $users[$login]['apps_usage'][$app_id] += 1;
    }

    $result = labs_save_users($users);

    // Send notifications after saving
    if ($result) {
        // First activity notification
        if ($is_first_usage && $app_id) {
            labs_notify_first_activity($login, $app_id);
        }

        // Limit warning notifications
        $used_after = $users[$login]['used_value'];
        $percent_after = $limit_value > 0 ? ($used_after / $limit_value) * 100 : 0;

        // Check if crossed 90% threshold
        $notifications = labs_get_notification_state($login);
        if ($percent_after >= 90 && $percent_before < 90 && empty($notifications['limit_90'])) {
            labs_notify_limit_warning($login, $percent_after);
            labs_set_notification_sent($login, 'limit_90');
        }

        // Check if crossed 100% threshold
        if ($percent_after >= 100 && $percent_before < 100 && empty($notifications['limit_100'])) {
            labs_notify_limit_warning($login, $percent_after);
            labs_set_notification_sent($login, 'limit_100');
        }
    }

    return $result;
}

/**
 * Create new user
 */
function labs_create_user($login, $data) {
    $login = strtolower(trim($login));
    $users = labs_load_users();

    if (isset($users[$login])) {
        return ['success' => false, 'error' => 'Login juz istnieje'];
    }

    $users[$login] = [
        'password' => $data['password'] ?? 'TempPass123!',
        'first_name' => trim($data['first_name'] ?? ''),
        'last_name' => trim($data['last_name'] ?? ''),
        'company' => trim($data['company'] ?? ''),
        'email' => trim($data['email'] ?? ''),
        'phone' => trim($data['phone'] ?? ''),
        'limit_type' => $data['limit_type'] ?? 'actions',
        'limit_value' => floatval($data['limit_value'] ?? 10),
        'used_value' => 0,
        'suspended' => false,
        'created_at' => date('c'),
        'last_login' => null,
        'first_usage' => null,
        'last_usage' => null,
        'apps_usage' => [
            'konwerter' => 0,
            'language' => 0,
            'weryfikator' => 0,
            'parafrezarka' => 0,
            'search' => 0,
            'writer' => 0,
            'accuracy' => 0,
            'green' => 0
        ]
    ];

    if (labs_save_users($users)) {
        return ['success' => true];
    }
    return ['success' => false, 'error' => 'Blad zapisu'];
}

/**
 * Toggle user suspension
 */
function labs_toggle_suspend($login) {
    $users = labs_load_users();
    if (!isset($users[$login])) return false;

    $users[$login]['suspended'] = !($users[$login]['suspended'] ?? false);
    return labs_save_users($users);
}

/**
 * Delete user
 */
function labs_delete_user($login) {
    $users = labs_load_users();
    if (!isset($users[$login])) return false;
    if (($users[$login]['limit_type'] ?? '') === 'god') return false;

    unset($users[$login]);
    return labs_save_users($users);
}

/**
 * Get all users (for admin panel)
 */
function labs_get_all_users() {
    $users = labs_load_users();
    $result = [];
    foreach ($users as $login => $user) {
        $user['login'] = $login;
        $result[] = $user;
    }
    return $result;
}

/**
 * Reset user usage
 */
function labs_reset_usage($login) {
    $users = labs_load_users();
    if (!isset($users[$login])) return false;

    $users[$login]['used_value'] = 0;
    $users[$login]['first_usage'] = null;
    $users[$login]['last_usage'] = null;
    $users[$login]['apps_usage'] = [
        'language' => 0,
        'parafrezarka' => 0,
        'search' => 0,
        'writer' => 0,
        'accuracy' => 0,
        'green' => 0
    ];
    return labs_save_users($users);
}

/**
 * Register vote for an app
 */
function labs_register_vote($app_id) {
    $user = labs_get_current_user();
    if (!$user) return false;

    $login = $user['login'];
    $users = labs_load_users();

    if (!isset($users[$login])) return false;

    // Initialize votes array if not exists
    if (!isset($users[$login]['votes'])) {
        $users[$login]['votes'] = [];
    }

    // Increment vote for this app
    if (!isset($users[$login]['votes'][$app_id])) {
        $users[$login]['votes'][$app_id] = 0;
    }
    $users[$login]['votes'][$app_id] += 1;

    return labs_save_users($users);
}

/**
 * Get total votes for all apps (for admin panel)
 * Includes all 10 applications from labs-apps.json
 */
function labs_get_votes_summary() {
    $users = labs_load_users();

    // All 10 apps - dynamically loaded or fallback to hardcoded list
    $apps_config = labs_load_apps_config();
    $votes = [];

    // Initialize all apps with 0 votes
    if (!empty($apps_config['apps'])) {
        foreach ($apps_config['apps'] as $app_id => $app_info) {
            $votes[$app_id] = 0;
        }
    } else {
        // Fallback if config not available
        $votes = [
            'konwerter' => 0,
            'language' => 0,
            'weryfikator' => 0,
            'parafrezarka' => 0,
            'search' => 0,
            'writer' => 0,
            'translate' => 0,
            'blog' => 0,
            'accuracy' => 0,
            'green' => 0
        ];
    }

    // Count votes from all users
    foreach ($users as $login => $user) {
        if (isset($user['votes']) && is_array($user['votes'])) {
            foreach ($user['votes'] as $app_id => $count) {
                if (isset($votes[$app_id])) {
                    $votes[$app_id] += $count;
                } else {
                    // Handle votes for apps not in config (shouldn't happen, but safe)
                    $votes[$app_id] = $count;
                }
            }
        }
    }

    return $votes;
}

// ====================================
// APP CONFIGURATION MANAGEMENT
// ====================================

define('LABS_APPS_FILE', __DIR__ . '/labs-apps.json');

/**
 * Load apps configuration from JSON file
 */
function labs_load_apps_config() {
    if (!file_exists(LABS_APPS_FILE)) {
        return ['apps' => []];
    }
    $data = json_decode(file_get_contents(LABS_APPS_FILE), true);
    return $data ?: ['apps' => []];
}

/**
 * Save apps configuration to JSON file
 */
function labs_save_apps_config($config) {
    $config['updated_at'] = date('c');
    return file_put_contents(LABS_APPS_FILE, json_encode($config, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE));
}

/**
 * Get single app configuration
 */
function labs_get_app($app_id) {
    $config = labs_load_apps_config();
    return $config['apps'][$app_id] ?? null;
}

/**
 * Check if app is enabled
 */
function labs_is_app_enabled($app_id) {
    $app = labs_get_app($app_id);
    return $app && ($app['enabled'] ?? false);
}

/**
 * Toggle app enabled/disabled status
 */
function labs_toggle_app($app_id) {
    $config = labs_load_apps_config();
    if (!isset($config['apps'][$app_id])) {
        return false;
    }
    $config['apps'][$app_id]['enabled'] = !($config['apps'][$app_id]['enabled'] ?? false);
    return labs_save_apps_config($config);
}

/**
 * Update app configuration
 */
function labs_update_app($app_id, $data) {
    $config = labs_load_apps_config();
    if (!isset($config['apps'][$app_id])) {
        return false;
    }
    $config['apps'][$app_id] = array_merge($config['apps'][$app_id], $data);
    return labs_save_apps_config($config);
}

/**
 * Get all apps as array (for front-page.php compatibility)
 */
function labs_get_all_apps() {
    $config = labs_load_apps_config();
    $apps = [];
    foreach ($config['apps'] as $id => $app) {
        $app['id'] = $id;
        // Map JSON fields to front-page.php expected format
        $app['active'] = ($app['status'] ?? '') === 'active' || ($app['status'] ?? '') === 'beta' || ($app['status'] ?? '') === 'free';
        $app['free'] = ($app['status'] ?? '') === 'free';
        $apps[] = $app;
    }
    return $apps;
}

/**
 * Get enabled apps only (for front-page.php)
 */
function labs_get_enabled_apps() {
    $all_apps = labs_get_all_apps();
    return array_filter($all_apps, function($app) {
        return $app['enabled'] ?? false;
    });
}

// ====================================
// FEEDBACK SYSTEM
// ====================================

define('LABS_FEEDBACK_FILE', __DIR__ . '/labs-feedback.json');
define('LABS_FEEDBACK_EMAIL_TO', 'blewicki@gmail.com');
define('LABS_FEEDBACK_EMAIL_FROM', 'kontakt@trustedpr.pl');

// SMTP Configuration for home.pl
define('LABS_SMTP_HOST', 'wordpress2574581.home.pl');
define('LABS_SMTP_PORT', 587);
define('LABS_SMTP_USER', 'kontakt@trustedpr.pl');
// Haslo SMTP trzymane poza repozytorium: zmienna srodowiskowa albo trustedone-secrets.php w katalogu glownym strony.
$labs_secrets_loader = dirname(__DIR__, 3) . '/trustedone-secrets-loader.php';
if (is_file($labs_secrets_loader)) {
    require_once $labs_secrets_loader;
}
define('LABS_SMTP_PASS', function_exists('trustedone_secret') ? (trustedone_secret('LABS_SMTP_PASS') ?? '') : (getenv('LABS_SMTP_PASS') ?: ''));

// ====================================
// EMAIL NOTIFICATIONS SYSTEM (SMTP)
// ====================================

/**
 * Send email via SMTP (home.pl compatible)
 */
function labs_smtp_send($to, $subject, $body, $from, $priority = 'normal') {
    $smtp_host = LABS_SMTP_HOST;
    $smtp_port = LABS_SMTP_PORT;
    $smtp_user = LABS_SMTP_USER;
    $smtp_pass = LABS_SMTP_PASS;

    // Connect to SMTP server
    $socket = @fsockopen($smtp_host, $smtp_port, $errno, $errstr, 30);
    if (!$socket) {
        error_log("LABS SMTP: Connection failed - $errstr ($errno)");
        return false;
    }

    // Helper to send command and get response
    $send_cmd = function($cmd) use ($socket) {
        fwrite($socket, $cmd . "\r\n");
        return fgets($socket, 512);
    };

    $get_response = function() use ($socket) {
        return fgets($socket, 512);
    };

    // Read greeting
    $response = $get_response();
    if (substr($response, 0, 3) !== '220') {
        fclose($socket);
        error_log("LABS SMTP: Invalid greeting - $response");
        return false;
    }

    // EHLO
    $response = $send_cmd("EHLO " . gethostname());
    // Read all EHLO responses (multiline)
    while (substr($response, 3, 1) === '-') {
        $response = $get_response();
    }

    // STARTTLS
    $response = $send_cmd("STARTTLS");
    if (substr($response, 0, 3) !== '220') {
        fclose($socket);
        error_log("LABS SMTP: STARTTLS failed - $response");
        return false;
    }

    // Enable TLS
    if (!stream_socket_enable_crypto($socket, true, STREAM_CRYPTO_METHOD_TLS_CLIENT)) {
        fclose($socket);
        error_log("LABS SMTP: TLS encryption failed");
        return false;
    }

    // EHLO again after TLS
    $response = $send_cmd("EHLO " . gethostname());
    while (substr($response, 3, 1) === '-') {
        $response = $get_response();
    }

    // AUTH LOGIN
    $response = $send_cmd("AUTH LOGIN");
    if (substr($response, 0, 3) !== '334') {
        fclose($socket);
        error_log("LABS SMTP: AUTH LOGIN failed - $response");
        return false;
    }

    // Username (base64)
    $response = $send_cmd(base64_encode($smtp_user));
    if (substr($response, 0, 3) !== '334') {
        fclose($socket);
        error_log("LABS SMTP: Username rejected - $response");
        return false;
    }

    // Password (base64)
    $response = $send_cmd(base64_encode($smtp_pass));
    if (substr($response, 0, 3) !== '235') {
        fclose($socket);
        error_log("LABS SMTP: Authentication failed - $response");
        return false;
    }

    // MAIL FROM
    $response = $send_cmd("MAIL FROM:<$from>");
    if (substr($response, 0, 3) !== '250') {
        fclose($socket);
        error_log("LABS SMTP: MAIL FROM rejected - $response");
        return false;
    }

    // RCPT TO
    $response = $send_cmd("RCPT TO:<$to>");
    if (substr($response, 0, 3) !== '250') {
        fclose($socket);
        error_log("LABS SMTP: RCPT TO rejected - $response");
        return false;
    }

    // DATA
    $response = $send_cmd("DATA");
    if (substr($response, 0, 3) !== '354') {
        fclose($socket);
        error_log("LABS SMTP: DATA command failed - $response");
        return false;
    }

    // Build email headers
    $priority_header = '';
    if ($priority === 'high') {
        $priority_header = "X-Priority: 1\r\n";
    }

    $message = "From: $from\r\n";
    $message .= "To: $to\r\n";
    $message .= "Subject: =?UTF-8?B?" . base64_encode($subject) . "?=\r\n";
    $message .= "MIME-Version: 1.0\r\n";
    $message .= "Content-Type: text/plain; charset=UTF-8\r\n";
    $message .= $priority_header;
    $message .= "\r\n";
    $message .= $body;
    $message .= "\r\n.";

    $response = $send_cmd($message);
    if (substr($response, 0, 3) !== '250') {
        fclose($socket);
        error_log("LABS SMTP: Message rejected - $response");
        return false;
    }

    // QUIT
    $send_cmd("QUIT");
    fclose($socket);

    return true;
}

/**
 * Send admin notification email via SMTP
 */
function labs_send_notification($subject, $body, $priority = 'normal') {
    $prefix = '[LABS]';
    if ($priority === 'high') {
        $prefix = '[LABS ALERT]';
    } elseif ($priority === 'low') {
        $prefix = '[LABS Info]';
    }

    $full_subject = "$prefix $subject";
    $footer = "\n\n--\nTrustedONE LABS\nhttps://staging.trustedone.pl/labs/admin/";

    return labs_smtp_send(
        LABS_FEEDBACK_EMAIL_TO,
        $full_subject,
        $body . $footer,
        LABS_FEEDBACK_EMAIL_FROM,
        $priority
    );
}

/**
 * Notify: User logged in
 */
function labs_notify_login($login) {
    $user = labs_get_user($login);
    if (!$user) return false;

    $user_name = trim(($user['first_name'] ?? '') . ' ' . ($user['last_name'] ?? ''));
    $company = $user['company'] ?? '-';
    $limit_type = $user['limit_type'] ?? 'actions';
    $limit_value = $user['limit_value'] ?? 0;
    $used_value = $user['used_value'] ?? 0;
    $remaining = max(0, $limit_value - $used_value);

    // Calculate percentage for token-based accounts
    if ($limit_type === 'tokens') {
        $percent = $limit_value > 0 ? round(($remaining / $limit_value) * 100) : 0;
        $remaining_display = "$percent% pozostalo";
    } else {
        $remaining_display = "$remaining / $limit_value akcji pozostalo";
    }

    $subject = "Logowanie: $user_name";
    $body = "Uzytkownik zalogowal sie do LABS\n\n";
    $body .= "Uzytkownik: $user_name (@$login)\n";
    $body .= "Firma: $company\n";
    $body .= "Email: " . ($user['email'] ?? '-') . "\n";
    $body .= "Typ konta: $limit_type\n";
    $body .= "Pozostalo: $remaining_display\n";
    $body .= "Data: " . date('d.m.Y H:i:s') . "\n";
    $body .= "IP: " . ($_SERVER['REMOTE_ADDR'] ?? 'unknown') . "\n";
    $body .= "User-Agent: " . ($_SERVER['HTTP_USER_AGENT'] ?? 'unknown');

    return labs_send_notification($subject, $body, 'low');
}

/**
 * Notify: First activity of a user
 */
function labs_notify_first_activity($login, $app_id) {
    $user = labs_get_user($login);
    if (!$user) return false;

    $app = labs_get_app($app_id);
    $app_name = $app ? $app['name'] : $app_id;
    $user_name = trim(($user['first_name'] ?? '') . ' ' . ($user['last_name'] ?? ''));

    $subject = "Nowy uzytkownik aktywny: $user_name";
    $body = "Uzytkownik rozpoczal korzystanie z LABS!\n\n";
    $body .= "Uzytkownik: $user_name (@$login)\n";
    $body .= "Firma: " . ($user['company'] ?? '-') . "\n";
    $body .= "Email: " . ($user['email'] ?? '-') . "\n";
    $body .= "Pierwsza aplikacja: $app_name\n";
    $body .= "Data: " . date('d.m.Y H:i') . "\n";
    $body .= "Typ konta: " . ($user['limit_type'] ?? 'actions') . "\n";
    $body .= "Limit: " . ($user['limit_value'] ?? 0);

    return labs_send_notification($subject, $body, 'normal');
}

/**
 * Notify: User approaching limit (90%) or exceeded (100%)
 */
function labs_notify_limit_warning($login, $percent) {
    $user = labs_get_user($login);
    if (!$user) return false;

    $user_name = trim(($user['first_name'] ?? '') . ' ' . ($user['last_name'] ?? ''));
    $limit_type = $user['limit_type'] ?? 'actions';
    $limit_value = $user['limit_value'] ?? 0;
    $used_value = $user['used_value'] ?? 0;

    if ($percent >= 100) {
        $subject = "LIMIT WYCZERPANY: $user_name";
        $priority = 'high';
    } else {
        $subject = "Limit 90%: $user_name";
        $priority = 'normal';
    }

    $body = "Uzytkownik zbliża sie do limitu!\n\n";
    $body .= "Uzytkownik: $user_name (@$login)\n";
    $body .= "Firma: " . ($user['company'] ?? '-') . "\n";
    $body .= "Typ limitu: $limit_type\n";
    $body .= "Zuzycie: " . round($used_value, 0) . " / $limit_value";
    if ($limit_type === 'tokens') {
        $body .= " tokenów";
    } else {
        $body .= " akcji";
    }
    $body .= " (" . round($percent) . "%)\n";
    $body .= "Data: " . date('d.m.Y H:i') . "\n";

    if ($percent >= 100) {
        $body .= "\nUWAGA: Uzytkownik nie moze juz korzystac z uslug!";
    }

    return labs_send_notification($subject, $body, $priority);
}

/**
 * Notify: Error or failure
 */
function labs_notify_error($error_type, $details, $user_login = null) {
    $subject = "BLAD: $error_type";

    $body = "Wystapil blad w systemie LABS!\n\n";
    $body .= "Typ: $error_type\n";
    $body .= "Data: " . date('d.m.Y H:i:s') . "\n";
    if ($user_login) {
        $body .= "Uzytkownik: @$user_login\n";
    }
    $body .= "\nSzczegoly:\n";
    $body .= "----------\n";
    $body .= $details . "\n";

    return labs_send_notification($subject, $body, 'high');
}

/**
 * Generate daily usage report
 */
function labs_generate_daily_report() {
    $users = labs_load_users();
    $today = date('Y-m-d');
    $yesterday = date('Y-m-d', strtotime('-1 day'));

    $active_today = 0;
    $total_usage_today = 0;
    $new_users_today = 0;
    $users_near_limit = [];
    $app_usage = [];

    foreach ($users as $login => $user) {
        // Skip GOD users
        if (($user['limit_type'] ?? '') === 'god') continue;

        // Check if active today
        $last_usage = $user['last_usage'] ?? null;
        if ($last_usage && strpos($last_usage, $today) === 0) {
            $active_today++;
        }

        // Check if created today
        $created = $user['created_at'] ?? null;
        if ($created && strpos($created, $today) === 0) {
            $new_users_today++;
        }

        // Check limit status
        $limit = $user['limit_value'] ?? 0;
        $used = $user['used_value'] ?? 0;
        if ($limit > 0) {
            $percent = ($used / $limit) * 100;
            if ($percent >= 80) {
                $users_near_limit[] = [
                    'login' => $login,
                    'name' => trim(($user['first_name'] ?? '') . ' ' . ($user['last_name'] ?? '')),
                    'percent' => round($percent)
                ];
            }
        }

        // Sum app usage
        $apps = $user['apps_usage'] ?? [];
        foreach ($apps as $app_id => $count) {
            if (!isset($app_usage[$app_id])) {
                $app_usage[$app_id] = 0;
            }
            $app_usage[$app_id] += $count;
        }
    }

    // Get feedback stats
    $feedback_stats = labs_get_feedback_stats();

    $subject = "Dzienny raport LABS - $today";
    $body = "DZIENNY RAPORT TRUSTEDONE LABS\n";
    $body .= "==============================\n";
    $body .= "Data: $today\n\n";

    $body .= "UZYTKOWNICY\n";
    $body .= "-----------\n";
    $body .= "Aktywni dzisiaj: $active_today\n";
    $body .= "Nowi dzisiaj: $new_users_today\n";
    $body .= "Lacznie kont: " . count($users) . "\n\n";

    $body .= "UZYCIE APLIKACJI (lacznie)\n";
    $body .= "--------------------------\n";
    arsort($app_usage);
    foreach ($app_usage as $app_id => $count) {
        $app = labs_get_app($app_id);
        $app_name = $app ? $app['name'] : $app_id;
        $body .= "$app_name: $count\n";
    }

    if (!empty($users_near_limit)) {
        $body .= "\nUZYTKOWNICY BLISKO LIMITU (>80%)\n";
        $body .= "--------------------------------\n";
        foreach ($users_near_limit as $u) {
            $body .= "{$u['name']} (@{$u['login']}): {$u['percent']}%\n";
        }
    }

    if ($feedback_stats['new'] > 0) {
        $body .= "\nFEEDBACK\n";
        $body .= "--------\n";
        $body .= "Nowe zgloszenia: {$feedback_stats['new']}\n";
        $body .= "Lacznie: {$feedback_stats['total']}\n";
        $body .= "Srednia ocena: {$feedback_stats['avg_rating']}/5\n";
    }

    return labs_send_notification($subject, $body, 'low');
}

/**
 * Track notification state to avoid duplicates
 */
function labs_get_notification_state($login) {
    $users = labs_load_users();
    return $users[$login]['_notifications'] ?? [];
}

function labs_set_notification_sent($login, $type) {
    $users = labs_load_users();
    if (!isset($users[$login])) return false;

    if (!isset($users[$login]['_notifications'])) {
        $users[$login]['_notifications'] = [];
    }
    $users[$login]['_notifications'][$type] = date('c');

    return labs_save_users($users);
}

/**
 * Load feedback from JSON file
 */
function labs_load_feedback() {
    if (!file_exists(LABS_FEEDBACK_FILE)) {
        return ['feedback' => []];
    }
    $data = json_decode(file_get_contents(LABS_FEEDBACK_FILE), true);
    return $data ?: ['feedback' => []];
}

/**
 * Save feedback to JSON file
 */
function labs_save_feedback_data($data) {
    return file_put_contents(LABS_FEEDBACK_FILE, json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE));
}

/**
 * Add new feedback entry
 */
function labs_add_feedback($app_id, $rating, $comment, $category = 'general') {
    $user = labs_get_current_user();
    $data = labs_load_feedback();

    $entry = [
        'id' => uniqid('fb_'),
        'app_id' => $app_id,
        'rating' => intval($rating),
        'category' => $category,
        'comment' => trim($comment),
        'user_login' => $user ? $user['login'] : 'anonymous',
        'user_name' => $user ? trim(($user['first_name'] ?? '') . ' ' . ($user['last_name'] ?? '')) : 'Anonim',
        'created_at' => date('c'),
        'status' => 'new'
    ];

    $data['feedback'][] = $entry;
    $saved = labs_save_feedback_data($data);

    // Send email fallback
    if ($saved) {
        labs_send_feedback_email($entry);
    }

    return $saved ? $entry : false;
}

/**
 * Send feedback email (fallback)
 */
function labs_send_feedback_email($entry) {
    $app = labs_get_app($entry['app_id']);
    $app_name = $app ? $app['name'] : $entry['app_id'];

    $subject = "[LABS Feedback] {$app_name} - Ocena: {$entry['rating']}/5";

    $categories = [
        'general' => 'Ogolna opinia',
        'bug' => 'Blad / Problem',
        'feature' => 'Propozycja funkcji',
        'ux' => 'UX / Interfejs'
    ];
    $category_label = $categories[$entry['category']] ?? $entry['category'];

    $body = "Nowy feedback z TrustedONE LABS\n";
    $body .= "================================\n\n";
    $body .= "Aplikacja: {$app_name}\n";
    $body .= "Kategoria: {$category_label}\n";
    $body .= "Ocena: {$entry['rating']}/5\n";
    $body .= "Uzytkownik: {$entry['user_name']} ({$entry['user_login']})\n";
    $body .= "Data: " . date('d.m.Y H:i', strtotime($entry['created_at'])) . "\n\n";
    $body .= "Komentarz:\n";
    $body .= "----------\n";
    $body .= $entry['comment'] . "\n\n";
    $body .= "================================\n";
    $body .= "Panel admina: https://staging.trustedone.pl/labs/admin/\n";

    return labs_smtp_send(LABS_FEEDBACK_EMAIL_TO, $subject, $body, LABS_FEEDBACK_EMAIL_FROM);
}

/**
 * Get all feedback entries
 */
function labs_get_all_feedback() {
    $data = labs_load_feedback();
    $feedback = $data['feedback'] ?? [];
    // Sort by date descending (newest first)
    usort($feedback, function($a, $b) {
        return strtotime($b['created_at']) - strtotime($a['created_at']);
    });
    return $feedback;
}

/**
 * Get feedback for specific app
 */
function labs_get_app_feedback($app_id) {
    $all = labs_get_all_feedback();
    return array_filter($all, function($f) use ($app_id) {
        return $f['app_id'] === $app_id;
    });
}

/**
 * Update feedback status (new/read/resolved)
 */
function labs_update_feedback_status($feedback_id, $status) {
    $data = labs_load_feedback();
    foreach ($data['feedback'] as &$entry) {
        if ($entry['id'] === $feedback_id) {
            $entry['status'] = $status;
            return labs_save_feedback_data($data);
        }
    }
    return false;
}

/**
 * Delete feedback entry
 */
function labs_delete_feedback($feedback_id) {
    $data = labs_load_feedback();
    $data['feedback'] = array_filter($data['feedback'], function($f) use ($feedback_id) {
        return $f['id'] !== $feedback_id;
    });
    $data['feedback'] = array_values($data['feedback']); // Reindex
    return labs_save_feedback_data($data);
}

/**
 * Get feedback statistics
 */
function labs_get_feedback_stats() {
    $feedback = labs_get_all_feedback();
    $stats = [
        'total' => count($feedback),
        'new' => 0,
        'by_app' => [],
        'avg_rating' => 0
    ];

    $total_rating = 0;
    foreach ($feedback as $f) {
        if (($f['status'] ?? 'new') === 'new') {
            $stats['new']++;
        }
        $app_id = $f['app_id'];
        if (!isset($stats['by_app'][$app_id])) {
            $stats['by_app'][$app_id] = 0;
        }
        $stats['by_app'][$app_id]++;
        $total_rating += $f['rating'] ?? 0;
    }

    if ($stats['total'] > 0) {
        $stats['avg_rating'] = round($total_rating / $stats['total'], 1);
    }

    return $stats;
}

// Handle logout
if (isset($_GET['logout'])) {
    labs_logout();
    header('Location: /');
    exit;
}

// Handle login POST
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['labs_login'])) {
    $result = labs_login($_POST['username'] ?? '', $_POST['password'] ?? '');
    if ($result['success']) {
        $redirect = isset($_POST['redirect']) ? $_POST['redirect'] : '/';
        header('Location: ' . $redirect);
        exit;
    } else {
        $login_error = $result['error'];
    }
}
