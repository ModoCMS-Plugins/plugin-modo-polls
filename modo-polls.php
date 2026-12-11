<?php
/**
 * Plugin Name: Modo Polls
 * Description: Ankiety i sondy z wieloma pytaniami, wynikami na żywo, blokadą wielokrotnego głosowania i eksportem CSV.
 * Version: 1.0.0
 * Author: multicolor-rgb
 * Author URI: https://ko-fi.com/multicolorplugins
 * Plugin URI: https://github.com/ModoCMS-Plugins/plugin-modo-polls
 * Text Domain: modo-polls
 * Credits: Polling & Questionnaire Surveys by risingisland (functional inspiration).
 *
 * @package ModoPolls
 */

declare(strict_types=1);

if (!defined('MODO_POLLS_VERSION')) {
    define('MODO_POLLS_VERSION', '1.0.0');
    define('MODO_POLLS_ID', 'modo-polls');
    define('MODO_POLLS_DIR', __DIR__);
}

/**
 * Translation layer.
 */
if (!class_exists('ModoPolls_I18n')) {
    final class ModoPolls_I18n
    {
        /** @var array<string,array<string,string>> */
        private static array $dictionaries = [];

        /** @var array<string,bool> */
        private static array $loaded = [];

        public static function locale(): string
        {
            if (defined('IN_ADMIN') && IN_ADMIN === true && class_exists('\Core\I18n')) {
                return (string) \Core\I18n::getAdminLocale();
            }
            if (class_exists('\Core\I18n')) {
                return (string) \Core\I18n::getLocale();
            }
            return 'en';
        }

        /** @return array<string,string> */
        private static function dictionary(string $locale): array
        {
            $locale = strtolower((string) preg_replace('/[^a-z0-9_-]/i', '', $locale));
            if ($locale === '') {
                $locale = 'en';
            }
            if (isset(self::$loaded[$locale])) {
                return self::$dictionaries[$locale] ?? [];
            }

            $data = [];
            $directories = [MODO_POLLS_DIR . '/assets/lang/', MODO_POLLS_DIR . '/lang/'];
            $candidates = [$locale];
            if (strlen($locale) > 2) {
                $candidates[] = substr($locale, 0, 2);
            }
            $candidates[] = 'en';

            foreach ($candidates as $candidate) {
                foreach ($directories as $directory) {
                    $file = $directory . $candidate . '.php';
                    if (!is_file($file)) {
                        continue;
                    }
                    $tmp = include $file;
                    if (is_array($tmp)) {
                        $data += $tmp;
                    }
                    break;
                }
            }

            self::$loaded[$locale] = true;
            self::$dictionaries[$locale] = $data;
            return $data;
        }

        /** @param array<int,string|int|float> $args */
        public static function t(string $key, array $args = []): string
        {
            $dictionary = self::dictionary(self::locale());
            $value = isset($dictionary[$key]) && is_string($dictionary[$key]) && $dictionary[$key] !== ''
                ? $dictionary[$key]
                : $key;
            if ($args !== []) {
                try {
                    $value = vsprintf($value, $args);
                } catch (\Throwable $e) {
                    $value = $key;
                }
            }
            return $value;
        }

        /** @param array<int,string|int|float> $args */
        public static function e(string $key, array $args = []): void
        {
            echo htmlspecialchars(self::t($key, $args), ENT_QUOTES, 'UTF-8');
        }
    }
}

/**
 * Main controller: settings, secrets, URLs and shared helpers.
 */
if (!class_exists('ModoPolls')) {
    final class ModoPolls
    {
        public const ID             = MODO_POLLS_ID;
        public const VERSION        = MODO_POLLS_VERSION;
        public const PREFIX         = 'mpl_';
        public const SCHEMA_VERSION = '1';
        public const SETS           = 'modo_poll_sets';
        public const QUESTIONS      = 'modo_poll_questions';
        public const OPTIONS        = 'modo_poll_options';
        public const SUBMISSIONS    = 'modo_poll_submissions';
        public const VOTES          = 'modo_poll_votes';
        public const REPO_URL       = 'https://github.com/ModoCMS-Plugins/plugin-modo-polls';
        public const DONATE_URL     = 'https://ko-fi.com/multicolorplugins';

        private static bool $booted = false;

        /** @var array<string,string>|null */
        private static ?array $settingsCache = null;

        /** @var array<string,string> */
        private static array $defaults = [
            'default_results' => 'after',
            'allow_guests'    => '1',
            'rate_limit'      => '20',
            'secret'          => '',
            'schema_version'  => '0',
            'asset_version'   => '',
        ];

        public static function init(): void
        {
            if (self::$booted) {
                return;
            }
            self::$booted = true;

            self::register();

            if (defined('IN_ADMIN') && IN_ADMIN === true) {
                ModoPolls_Admin::init();
            } elseif (class_exists('\Core\Hooks')) {
                \Core\Hooks::addAction('plugins_loaded', [ModoPolls_Frontend::class, 'init']);
            } else {
                ModoPolls_Frontend::init();
            }

            self::maybeUpgrade();
        }

        private static function register(): void
        {
            if (function_exists('register_plugin')) {
                register_plugin(
                    self::ID,
                    'Modo Polls',
                    self::VERSION,
                    'multicolor-rgb',
                    self::DONATE_URL,
                    self::t('Polls and surveys with multiple questions, results, duplicate protection and CSV export.'),
                    'settings',
                    'ModoPolls_Admin::render'
                );
            }

            if (defined('IN_ADMIN') && IN_ADMIN === true
                && function_exists('createSideMenu')
                && class_exists('\Core\Auth')
                && \Core\Auth::can('manage_settings')) {
                createSideMenu(
                    self::ID,
                    self::t('Modo Polls'),
                    self::ID,
                    '<svg class="nav-icon" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M9 5H7a2 2 0 00-2 2v12a2 2 0 002 2h10a2 2 0 002-2V7a2 2 0 00-2-2h-2M9 5a2 2 0 002 2h2a2 2 0 002-2M9 5a2 2 0 012-2h2a2 2 0 012 2m-6 9l2 2 4-4"/></svg>'
                );
            }
        }

        private static function maybeUpgrade(): void
        {
            if (self::opt('asset_version') === self::VERSION) {
                return;
            }
            self::setOption('asset_version', self::VERSION);
            self::purgeCache();
        }

        /** @return array<string,string> */
        public static function settings(): array
        {
            if (self::$settingsCache !== null) {
                return self::$settingsCache;
            }
            $settings = self::$defaults;
            try {
                if (class_exists('\Core\Database')) {
                    $db = \Core\Database::getConnection();
                    $rows = $db->query("SELECT key, value FROM settings WHERE key GLOB 'mpl_*'")->fetchAll() ?: [];
                    foreach ($rows as $row) {
                        $key = (string) ($row['key'] ?? '');
                        if (str_starts_with($key, self::PREFIX)) {
                            $name = substr($key, strlen(self::PREFIX));
                            if ($name !== '') {
                                $settings[$name] = (string) ($row['value'] ?? '');
                            }
                        }
                    }
                }
            } catch (\Throwable $e) {
                self::log($e, 'Modo Polls: settings read failed');
            }
            self::$settingsCache = $settings;
            return $settings;
        }

        public static function opt(string $key, ?string $default = null): string
        {
            $settings = self::settings();
            if (array_key_exists($key, $settings)) {
                return (string) $settings[$key];
            }
            return (string) ($default ?? self::$defaults[$key] ?? '');
        }

        public static function bool(string $key, ?bool $default = null): bool
        {
            $fallback = $default !== null ? ($default ? '1' : '0') : (self::$defaults[$key] ?? '0');
            return self::opt($key, $fallback) === '1';
        }

        public static function int(string $key, ?int $default = null): int
        {
            $fallback = $default !== null ? (string) $default : (self::$defaults[$key] ?? '0');
            return (int) self::opt($key, $fallback);
        }

        public static function setOption(string $key, string $value): void
        {
            try {
                $db = \Core\Database::getConnection();
                $stmt = $db->prepare(
                    'INSERT INTO settings (key, value) VALUES (:key, :value)
                     ON CONFLICT(key) DO UPDATE SET value = :value2'
                );
                $stmt->execute([
                    ':key'    => self::PREFIX . $key,
                    ':value'  => $value,
                    ':value2' => $value,
                ]);
                if (self::$settingsCache !== null) {
                    self::$settingsCache[$key] = $value;
                }
            } catch (\Throwable $e) {
                self::log($e, 'Modo Polls: settings write failed');
            }
        }

        public static function secret(): string
        {
            $secret = self::opt('secret');
            if ($secret !== '') {
                return $secret;
            }
            try {
                $secret = bin2hex(random_bytes(32));
            } catch (\Throwable $e) {
                $secret = hash('sha256', microtime(true) . (string) mt_rand());
            }
            self::setOption('secret', $secret);
            return $secret;
        }

        public static function resetSecret(): void
        {
            try {
                self::setOption('secret', bin2hex(random_bytes(32)));
            } catch (\Throwable $e) {
                self::setOption('secret', hash('sha256', microtime(true) . (string) mt_rand()));
            }
        }

        public static function clientToken(): string
        {
            $cookie = isset($_COOKIE['mpl_client']) ? (string) $_COOKIE['mpl_client'] : '';
            if (preg_match('/^[a-f0-9]{32,64}$/', $cookie) === 1) {
                return $cookie;
            }
            try {
                $cookie = bin2hex(random_bytes(16));
            } catch (\Throwable $e) {
                $cookie = hash('sha256', microtime(true) . (string) mt_rand() . (string) ($_SERVER['REMOTE_ADDR'] ?? ''));
            }
            $cookie = substr($cookie, 0, 32);
            $_COOKIE['mpl_client'] = $cookie;
            if (!headers_sent()) {
                $path = class_exists('\Core\Router') ? (string) \Core\Router::getBaseSubdirectory() : '';
                $path = $path !== '' ? $path : '/';
                $secure = !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off';
                setcookie('mpl_client', $cookie, [
                    'expires'  => time() + 31536000,
                    'path'     => $path,
                    'secure'   => $secure,
                    'httponly' => true,
                    'samesite' => 'Lax',
                ]);
            }
            return $cookie;
        }

        public static function voterHash(int $setId): string
        {
            if (class_exists('\Core\Auth') && \Core\Auth::check()) {
                $identity = 'user:' . \Core\Auth::id();
            } else {
                $ip = class_exists('\Core\Security') ? \Core\Security::clientIp() : (string) ($_SERVER['REMOTE_ADDR'] ?? '');
                $identity = 'client:' . self::clientToken() . '|' . $ip;
            }
            return hash_hmac('sha256', 'set:' . $setId . '|' . $identity, self::secret());
        }

        public static function token(int $setId): string
        {
            $expires = time() + 86400;
            $signature = hash_hmac('sha256', 'poll:' . $setId . '|' . $expires, self::secret());
            return $expires . '.' . $signature;
        }

        public static function verifyToken(int $setId, string $token): bool
        {
            $parts = explode('.', $token, 2);
            if (count($parts) !== 2) {
                return false;
            }
            $expires = (int) $parts[0];
            if ($expires < time()) {
                return false;
            }
            return hash_equals(hash_hmac('sha256', 'poll:' . $setId . '|' . $expires, self::secret()), $parts[1]);
        }

        public static function normalizeResults(string $mode): string
        {
            return in_array($mode, ['after', 'always', 'never'], true) ? $mode : 'after';
        }

        public static function normalizeType(string $type): string
        {
            return in_array($type, ['poll', 'survey'], true) ? $type : 'poll';
        }

        public static function normalizeStatus(string $status): string
        {
            return in_array($status, ['draft', 'published', 'closed'], true) ? $status : 'draft';
        }

        public static function canVote(array $set): bool
        {
            if (!empty($set['require_login'])) {
                return class_exists('\Core\Auth') && \Core\Auth::check();
            }
            if (class_exists('\Core\Auth') && \Core\Auth::check()) {
                return true;
            }
            return self::bool('allow_guests', true);
        }

        public static function isOpen(array $set): bool
        {
            $status = (string) ($set['status'] ?? 'draft');
            if ($status !== 'published') {
                return false;
            }
            $now = date('Y-m-d H:i:s');
            $start = trim((string) ($set['start_at'] ?? ''));
            $end = trim((string) ($set['end_at'] ?? ''));
            if ($start !== '' && $start > $now) {
                return false;
            }
            if ($end !== '' && $end < $now) {
                return false;
            }
            return true;
        }

        public static function assetUrl(string $file): string
        {
            $base = class_exists('\Core\Router') ? rtrim(\Core\Router::getBaseSubdirectory(), '/') : '';
            return $base . '/plugins/' . self::ID . '/assets/' . ltrim($file, '/')
                . '?v=' . rawurlencode(self::VERSION);
        }

        public static function adminUrl(string $query = ''): string
        {
            $base = class_exists('\Core\Router') ? rtrim(\Core\Router::getBaseSubdirectory(), '/') : '';
            $url = $base . '/admin/plugins.php?id=' . urlencode(self::ID);
            if ($query !== '') {
                $url .= '&' . ltrim($query, '&');
            }
            return $url;
        }

        public static function purgeCache(): void
        {
            if (class_exists('\Core\PageCache')) {
                try {
                    \Core\PageCache::purge();
                } catch (\Throwable $e) {
                    // Best effort.
                }
            }
        }

        public static function t(string $key, array $args = []): string
        {
            return ModoPolls_I18n::t($key, $args);
        }

        public static function e(string $key, array $args = []): void
        {
            ModoPolls_I18n::e($key, $args);
        }

        public static function log(\Throwable $e, string $context = ''): void
        {
            if (class_exists('\Core\Logger')) {
                try {
                    \Core\Logger::exception($e, $context !== '' ? $context : 'Modo Polls error');
                    return;
                } catch (\Throwable $ignored) {
                    // Fall through.
                }
            }
            $message = trim($context . ' ' . $e->getMessage());
            if ($message !== '') {
                error_log('[Modo Polls] ' . $message);
            }
        }
    }
}

/**
 * Database access.
 */
if (!class_exists('ModoPolls_Repo')) {
    final class ModoPolls_Repo
    {
        private static bool $schemaChecked = false;

        public static function db(): ?\PDO
        {
            try {
                return \Core\Database::getConnection();
            } catch (\Throwable $e) {
                ModoPolls::log($e, 'Modo Polls: database connection failed');
                return null;
            }
        }

        public static function ensureTables(): void
        {
            if (self::$schemaChecked) {
                return;
            }
            self::$schemaChecked = true;
            $db = self::db();
            if (!$db) {
                return;
            }

            try {
                $db->exec("CREATE TABLE IF NOT EXISTS " . ModoPolls::SETS . " (
                    id INTEGER PRIMARY KEY AUTOINCREMENT,
                    slug TEXT NOT NULL UNIQUE,
                    title TEXT NOT NULL,
                    description TEXT,
                    type TEXT NOT NULL DEFAULT 'poll',
                    status TEXT NOT NULL DEFAULT 'draft',
                    show_results TEXT NOT NULL DEFAULT 'after',
                    require_login INTEGER NOT NULL DEFAULT 0,
                    start_at DATETIME,
                    end_at DATETIME,
                    created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
                    updated_at DATETIME DEFAULT CURRENT_TIMESTAMP
                )");
                $db->exec("CREATE INDEX IF NOT EXISTS idx_mpl_sets_status ON " . ModoPolls::SETS . "(status)");

                $db->exec("CREATE TABLE IF NOT EXISTS " . ModoPolls::QUESTIONS . " (
                    id INTEGER PRIMARY KEY AUTOINCREMENT,
                    set_id INTEGER NOT NULL REFERENCES " . ModoPolls::SETS . "(id) ON DELETE CASCADE,
                    question TEXT NOT NULL,
                    description TEXT,
                    required INTEGER NOT NULL DEFAULT 1,
                    multiple INTEGER NOT NULL DEFAULT 0,
                    sort_order INTEGER NOT NULL DEFAULT 0
                )");
                $db->exec("CREATE INDEX IF NOT EXISTS idx_mpl_questions_set ON " . ModoPolls::QUESTIONS . "(set_id, sort_order)");

                $db->exec("CREATE TABLE IF NOT EXISTS " . ModoPolls::OPTIONS . " (
                    id INTEGER PRIMARY KEY AUTOINCREMENT,
                    question_id INTEGER NOT NULL REFERENCES " . ModoPolls::QUESTIONS . "(id) ON DELETE CASCADE,
                    label TEXT NOT NULL,
                    sort_order INTEGER NOT NULL DEFAULT 0
                )");
                $db->exec("CREATE INDEX IF NOT EXISTS idx_mpl_options_question ON " . ModoPolls::OPTIONS . "(question_id, sort_order)");

                $db->exec("CREATE TABLE IF NOT EXISTS " . ModoPolls::SUBMISSIONS . " (
                    id INTEGER PRIMARY KEY AUTOINCREMENT,
                    set_id INTEGER NOT NULL REFERENCES " . ModoPolls::SETS . "(id) ON DELETE CASCADE,
                    voter_hash TEXT NOT NULL,
                    user_id INTEGER,
                    created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
                    UNIQUE(set_id, voter_hash)
                )");
                $db->exec("CREATE INDEX IF NOT EXISTS idx_mpl_submissions_set ON " . ModoPolls::SUBMISSIONS . "(set_id)");

                $db->exec("CREATE TABLE IF NOT EXISTS " . ModoPolls::VOTES . " (
                    id INTEGER PRIMARY KEY AUTOINCREMENT,
                    set_id INTEGER NOT NULL,
                    question_id INTEGER NOT NULL REFERENCES " . ModoPolls::QUESTIONS . "(id) ON DELETE CASCADE,
                    option_id INTEGER NOT NULL REFERENCES " . ModoPolls::OPTIONS . "(id) ON DELETE CASCADE,
                    voter_hash TEXT NOT NULL,
                    user_id INTEGER,
                    created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
                    UNIQUE(question_id, option_id, voter_hash)
                )");
                $db->exec("CREATE INDEX IF NOT EXISTS idx_mpl_votes_set ON " . ModoPolls::VOTES . "(set_id)");
                $db->exec("CREATE INDEX IF NOT EXISTS idx_mpl_votes_question ON " . ModoPolls::VOTES . "(question_id)");

                if (ModoPolls::opt('schema_version') !== ModoPolls::SCHEMA_VERSION) {
                    ModoPolls::setOption('schema_version', ModoPolls::SCHEMA_VERSION);
                }
            } catch (\Throwable $e) {
                ModoPolls::log($e, 'Modo Polls: schema creation failed');
            }
        }

        /** @return array<string,mixed>|null */
        public static function findSetBySlug(string $slug): ?array
        {
            $db = self::db();
            if (!$db || $slug === '') {
                return null;
            }
            try {
                $stmt = $db->prepare("SELECT * FROM " . ModoPolls::SETS . " WHERE slug = :s LIMIT 1");
                $stmt->execute([':s' => $slug]);
                $row = $stmt->fetch();
                return $row ?: null;
            } catch (\Throwable $e) {
                return null;
            }
        }

        /** @return array<string,mixed>|null */
        public static function findSetById(int $id): ?array
        {
            $db = self::db();
            if (!$db || $id <= 0) {
                return null;
            }
            try {
                $stmt = $db->prepare("SELECT * FROM " . ModoPolls::SETS . " WHERE id = :id LIMIT 1");
                $stmt->execute([':id' => $id]);
                $row = $stmt->fetch();
                return $row ?: null;
            } catch (\Throwable $e) {
                return null;
            }
        }

        /** @return array<int,array<string,mixed>> */
        public static function questions(int $setId): array
        {
            $db = self::db();
            if (!$db || $setId <= 0) {
                return [];
            }
            try {
                $stmt = $db->prepare("SELECT * FROM " . ModoPolls::QUESTIONS . " WHERE set_id = :id ORDER BY sort_order ASC, id ASC");
                $stmt->execute([':id' => $setId]);
                $questions = $stmt->fetchAll() ?: [];
                foreach ($questions as &$question) {
                    $stmt2 = $db->prepare("SELECT * FROM " . ModoPolls::OPTIONS . " WHERE question_id = :id ORDER BY sort_order ASC, id ASC");
                    $stmt2->execute([':id' => (int) $question['id']]);
                    $question['options'] = $stmt2->fetchAll() ?: [];
                }
                unset($question);
                return $questions;
            } catch (\Throwable $e) {
                return [];
            }
        }

        public static function hasSubmission(int $setId, string $voterHash): bool
        {
            $db = self::db();
            if (!$db) {
                return false;
            }
            try {
                $stmt = $db->prepare("SELECT 1 FROM " . ModoPolls::SUBMISSIONS . " WHERE set_id = :s AND voter_hash = :h LIMIT 1");
                $stmt->execute([':s' => $setId, ':h' => $voterHash]);
                return (bool) $stmt->fetchColumn();
            } catch (\Throwable $e) {
                return false;
            }
        }

        public static function submissionCount(int $setId): int
        {
            $db = self::db();
            if (!$db) {
                return 0;
            }
            try {
                $stmt = $db->prepare("SELECT COUNT(*) FROM " . ModoPolls::SUBMISSIONS . " WHERE set_id = :s");
                $stmt->execute([':s' => $setId]);
                return (int) $stmt->fetchColumn();
            } catch (\Throwable $e) {
                return 0;
            }
        }

        /**
         * @param array<int,array<int,int>> $answers question_id => option ids
         * @return string ok|already|required|invalid|error
         */
        public static function submit(array $set, array $answers, string $voterHash, int $userId): string
        {
            $db = self::db();
            if (!$db) {
                return 'error';
            }
            $setId = (int) $set['id'];
            if (self::hasSubmission($setId, $voterHash)) {
                return 'already';
            }

            $questions = self::questions($setId);
            if ($questions === []) {
                return 'invalid';
            }

            $valid = [];
            foreach ($questions as $question) {
                $qid = (int) $question['id'];
                $selected = $answers[$qid] ?? [];
                $selected = is_array($selected) ? $selected : [$selected];
                $selected = array_values(array_unique(array_map('intval', $selected)));
                $allowed = array_map(static fn(array $o): int => (int) $o['id'], $question['options']);
                $selected = array_values(array_intersect($selected, $allowed));
                if (!empty($question['required']) && $selected === []) {
                    return 'required';
                }
                if (empty($question['multiple']) && count($selected) > 1) {
                    $selected = [$selected[0]];
                }
                if ($selected !== []) {
                    $valid[$qid] = $selected;
                }
            }

            try {
                $db->beginTransaction();
                $stmt = $db->prepare("INSERT INTO " . ModoPolls::SUBMISSIONS . " (set_id, voter_hash, user_id) VALUES (:s, :h, :u)");
                $stmt->execute([':s' => $setId, ':h' => $voterHash, ':u' => $userId > 0 ? $userId : null]);

                $insert = $db->prepare("INSERT OR IGNORE INTO " . ModoPolls::VOTES . " (set_id, question_id, option_id, voter_hash, user_id) VALUES (:s, :q, :o, :h, :u)");
                foreach ($valid as $qid => $optionIds) {
                    foreach ($optionIds as $optionId) {
                        $insert->execute([
                            ':s' => $setId,
                            ':q' => $qid,
                            ':o' => $optionId,
                            ':h' => $voterHash,
                            ':u' => $userId > 0 ? $userId : null,
                        ]);
                    }
                }
                $db->commit();
                return 'ok';
            } catch (\Throwable $e) {
                if ($db->inTransaction()) {
                    $db->rollBack();
                }
                ModoPolls::log($e, 'Modo Polls: submission failed');
                return 'error';
            }
        }

        /** @return array<int,array<string,mixed>> */
        public static function results(int $setId): array
        {
            $db = self::db();
            if (!$db || $setId <= 0) {
                return [];
            }
            $out = [];
            try {
                $questions = self::questions($setId);
                foreach ($questions as $question) {
                    $qid = (int) $question['id'];
                    $total = 0;
                    $options = [];
                    foreach ($question['options'] as $option) {
                        $stmt = $db->prepare("SELECT COUNT(*) FROM " . ModoPolls::VOTES . " WHERE question_id = :q AND option_id = :o");
                        $stmt->execute([':q' => $qid, ':o' => (int) $option['id']]);
                        $count = (int) $stmt->fetchColumn();
                        $total += $count;
                        $options[] = [
                            'id'    => (int) $option['id'],
                            'label' => (string) $option['label'],
                            'votes' => $count,
                        ];
                    }
                    foreach ($options as &$option) {
                        $option['percent'] = $total > 0 ? round(($option['votes'] / $total) * 100, 1) : 0.0;
                    }
                    unset($option);
                    $question['options'] = $options;
                    $question['total'] = $total;
                    $out[] = $question;
                }
            } catch (\Throwable $e) {
                return [];
            }
            return $out;
        }

        public static function resetResponses(int $setId): int
        {
            $db = self::db();
            if (!$db || $setId <= 0) {
                return 0;
            }
            try {
                $db->beginTransaction();
                $db->prepare("DELETE FROM " . ModoPolls::VOTES . " WHERE set_id = :s")->execute([':s' => $setId]);
                $stmt = $db->prepare("DELETE FROM " . ModoPolls::SUBMISSIONS . " WHERE set_id = :s");
                $stmt->execute([':s' => $setId]);
                $count = $stmt->rowCount();
                $db->commit();
                return $count;
            } catch (\Throwable $e) {
                if ($db->inTransaction()) {
                    $db->rollBack();
                }
                return 0;
            }
        }

        public static function deleteSet(int $setId): bool
        {
            $db = self::db();
            if (!$db || $setId <= 0) {
                return false;
            }
            try {
                $db->prepare("DELETE FROM " . ModoPolls::SETS . " WHERE id = :id")->execute([':id' => $setId]);
                return true;
            } catch (\Throwable $e) {
                return false;
            }
        }

        /** @return array<int,array<string,mixed>> */
        public static function listSets(): array
        {
            $db = self::db();
            if (!$db) {
                return [];
            }
            try {
                $sql = "SELECT s.*,
                               (SELECT COUNT(*) FROM " . ModoPolls::SUBMISSIONS . " sub WHERE sub.set_id = s.id) AS submissions,
                               (SELECT COUNT(*) FROM " . ModoPolls::QUESTIONS . " q WHERE q.set_id = s.id) AS questions
                        FROM " . ModoPolls::SETS . " s
                        ORDER BY s.id DESC";
                return $db->query($sql)->fetchAll() ?: [];
            } catch (\Throwable $e) {
                return [];
            }
        }

        /** @return array{sets:int,submissions:int} */
        public static function summary(): array
        {
            $db = self::db();
            $out = ['sets' => 0, 'submissions' => 0];
            if (!$db) {
                return $out;
            }
            try {
                $out['sets'] = (int) $db->query("SELECT COUNT(*) FROM " . ModoPolls::SETS)->fetchColumn();
                $out['submissions'] = (int) $db->query("SELECT COUNT(*) FROM " . ModoPolls::SUBMISSIONS)->fetchColumn();
            } catch (\Throwable $e) {
                // Defaults.
            }
            return $out;
        }
    }
}

/**
 * Frontend shortcode, form and submit endpoint.
 */
if (!class_exists('ModoPolls_Frontend')) {
    final class ModoPolls_Frontend
    {
        private static bool $rendered = false;
        private static bool $cssDone = false;
        private static bool $jsDone = false;

        public static function init(): void
        {
            ModoPolls_Repo::ensureTables();
            ModoPolls::clientToken();
            self::handleSubmit();

            if (class_exists('\Core\Hooks')) {
                \Core\Hooks::addFilter('the_content', [self::class, 'filterContent'], 20);
                \Core\Hooks::addAction('theme-header', [self::class, 'headAssets']);
                \Core\Hooks::addAction('theme-footer', [self::class, 'footerAssets']);
            }
        }

        private static function handleSubmit(): void
        {
            if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST' || !isset($_POST['mpl_submit'])) {
                return;
            }

            $slug = isset($_POST['mpl_set']) ? trim((string) $_POST['mpl_set']) : '';
            $token = isset($_POST['mpl_token']) ? (string) $_POST['mpl_token'] : '';
            $set = ModoPolls_Repo::findSetBySlug($slug);
            if ($set === null) {
                self::redirectBack('invalid', $slug);
            }
            $setId = (int) $set['id'];
            if (!ModoPolls::verifyToken($setId, $token)) {
                self::redirectBack('invalid', $slug);
            }
            if (!ModoPolls::isOpen($set)) {
                self::redirectBack('closed', $slug);
            }
            if (!ModoPolls::canVote($set)) {
                self::redirectBack('login', $slug);
            }

            $ip = class_exists('\Core\Security') ? \Core\Security::clientIp() : '';
            $max = max(1, ModoPolls::int('rate_limit', 20));
            if (class_exists('\Core\Security') && !\Core\Security::rateLimit('mpl:' . hash('sha256', $ip), $max, 3600)) {
                self::redirectBack('rate', $slug);
            }

            $raw = $_POST['mpl_answer'] ?? [];
            $answers = [];
            if (is_array($raw)) {
                foreach ($raw as $qid => $values) {
                    $answers[(int) $qid] = is_array($values) ? array_map('intval', $values) : (int) $values;
                }
            }

            $voterHash = ModoPolls::voterHash($setId);
            $userId = class_exists('\Core\Auth') && \Core\Auth::check() ? \Core\Auth::id() : 0;
            $result = ModoPolls_Repo::submit($set, $answers, $voterHash, $userId);

            if ($result === 'ok') {
                ModoPolls::purgeCache();
                self::redirectBack('ok', $slug);
            }
            self::redirectBack($result, $slug);
        }

        private static function redirectBack(string $code, string $slug): void
        {
            $return = isset($_POST['mpl_return']) ? trim((string) $_POST['mpl_return']) : '';
            if ($return === '' || $return[0] !== '/' || str_starts_with($return, '//')) {
                $return = '/';
            }
            $parts = parse_url($return);
            $path = (string) ($parts['path'] ?? '/');
            $query = [];
            if (!empty($parts['query'])) {
                parse_str((string) $parts['query'], $query);
            }
            foreach (array_keys($query) as $key) {
                if (str_starts_with((string) $key, 'mpl_')) {
                    unset($query[$key]);
                }
            }
            $query['mpl_done'] = $code;
            if ($slug !== '') {
                $query['mpl_poll'] = $slug;
            }
            $target = $path !== '' ? $path : '/';
            $target .= '?' . http_build_query($query);
            if (!headers_sent()) {
                header('Location: ' . $target, true, 303);
            }
            exit;
        }

        public static function filterContent(string $content): string
        {
            if (defined('IN_ADMIN') && IN_ADMIN === true) {
                return $content;
            }
            if ($content === '' || stripos($content, '[modo_poll') === false) {
                return $content;
            }

            $result = preg_replace_callback('/\[modo_poll\b([^\]]*)\]/i', static function (array $m): string {
                $attrs = self::parseAttributes((string) $m[1]);
                $html = self::renderShortcode($attrs);
                if ($html !== '') {
                    self::$rendered = true;
                }
                return $html;
            }, $content);

            return $result === null ? $content : $result;
        }

        /** @param array<string,string> $attrs */
        private static function renderShortcode(array $attrs): string
        {
            $set = null;
            if (isset($attrs['slug']) && trim($attrs['slug']) !== '') {
                $set = ModoPolls_Repo::findSetBySlug(trim($attrs['slug']));
            } elseif (isset($attrs['id']) && ctype_digit(trim((string) $attrs['id']))) {
                $set = ModoPolls_Repo::findSetById((int) $attrs['id']);
            }
            if ($set === null) {
                return '';
            }

            return self::renderSet($set, [
                'results_only' => isset($attrs['results_only']) ? self::truthy($attrs['results_only']) : false,
            ]);
        }

        /** @param array<string,mixed> $set @param array<string,mixed> $args */
        public static function renderSet(array $set, array $args = []): string
        {
            $setId = (int) $set['id'];
            $questions = ModoPolls_Repo::questions($setId);
            if ($questions === []) {
                return '';
            }

            $slug = (string) ($set['slug'] ?? '');
            $voterHash = ModoPolls::voterHash($setId);
            $submitted = ModoPolls_Repo::hasSubmission($setId, $voterHash);
            $open = ModoPolls::isOpen($set);
            $mode = ModoPolls::normalizeResults((string) ($set['show_results'] ?? ModoPolls::opt('default_results', 'after')));
            $resultsOnly = !empty($args['results_only']);
            $showResults = $mode === 'always' || ($submitted && $mode === 'after');

            $done = isset($_GET['mpl_done'], $_GET['mpl_poll']) && (string) $_GET['mpl_poll'] === $slug
                ? (string) $_GET['mpl_done']
                : '';
            $message = self::messageFor($done);

            $id = 'mpl-' . substr(hash('sha256', $slug), 0, 10);
            $html = '<section class="mpl-poll" id="' . self::esc($id) . '" data-mpl-poll="' . self::esc($slug) . '">';
            $html .= '<div class="mpl-poll__head">';
            $html .= '<h2 class="mpl-poll__title">' . self::esc((string) $set['title']) . '</h2>';
            $desc = trim((string) ($set['description'] ?? ''));
            if ($desc !== '') {
                $html .= '<p class="mpl-poll__desc">' . self::esc($desc) . '</p>';
            }
            $html .= '</div>';

            if ($message !== '') {
                $html .= '<div class="mpl-poll__message" role="status">' . self::esc($message) . '</div>';
            }

            if (!$open && !$showResults) {
                $html .= '<p class="mpl-poll__closed">' . self::esc(ModoPolls::t('This poll is closed.')) . '</p></section>';
                return $html;
            }

            if ($resultsOnly || $showResults) {
                $html .= self::renderResults($setId);
            }

            if (!$resultsOnly && !$submitted && $open) {
                $html .= self::renderForm($set, $questions);
            } elseif (!$resultsOnly && $submitted && $mode === 'never' && $showResults === false) {
                $html .= '<p class="mpl-poll__thanks">' . self::esc(ModoPolls::t('Thank you for your response.')) . '</p>';
            } elseif (!$resultsOnly && !$submitted && !$open) {
                $html .= '<p class="mpl-poll__closed">' . self::esc(ModoPolls::t('This poll is closed.')) . '</p>';
            }

            $html .= '</section>';
            return $html;
        }

        /** @param array<string,mixed> $set @param array<int,array<string,mixed>> $questions */
        private static function renderForm(array $set, array $questions): string
        {
            $setId = (int) $set['id'];
            $slug = (string) $set['slug'];
            $return = self::currentReturnUrl();
            $html = '<form method="post" action="" class="mpl-form" data-mpl-form>';
            $html .= '<input type="hidden" name="mpl_submit" value="1">';
            $html .= '<input type="hidden" name="mpl_set" value="' . self::esc($slug) . '">';
            $html .= '<input type="hidden" name="mpl_token" value="' . self::esc(ModoPolls::token($setId)) . '">';
            $html .= '<input type="hidden" name="mpl_return" value="' . self::esc($return) . '">';

            foreach ($questions as $question) {
                $qid = (int) $question['id'];
                $multiple = !empty($question['multiple']);
                $required = !empty($question['required']);
                $label = (string) $question['question'];
                $desc = trim((string) ($question['description'] ?? ''));
                $html .= '<fieldset class="mpl-question">';
                $html .= '<legend class="mpl-question__title">' . self::esc($label) . ($required ? ' <span class="mpl-req" aria-hidden="true">*</span>' : '') . '</legend>';
                if ($desc !== '') {
                    $html .= '<p class="mpl-question__desc">' . self::esc($desc) . '</p>';
                }
                foreach ($question['options'] as $option) {
                    $oid = (int) $option['id'];
                    $name = 'mpl_answer[' . $qid . ']' . ($multiple ? '[]' : '');
                    $html .= '<label class="mpl-option"><input type="' . ($multiple ? 'checkbox' : 'radio') . '" name="' . self::esc($name) . '" value="' . $oid . '"'
                        . ($multiple ? '' : '') . '> <span>' . self::esc((string) $option['label']) . '</span></label>';
                }
                $html .= '</fieldset>';
            }

            $html .= '<button type="submit" class="mpl-submit">' . self::esc(ModoPolls::t('Submit')) . '</button>';
            $html .= '</form>';
            return $html;
        }

        private static function renderResults(int $setId): string
        {
            $results = ModoPolls_Repo::results($setId);
            if ($results === []) {
                return '';
            }
            $html = '<div class="mpl-results">';
            foreach ($results as $question) {
                $html .= '<div class="mpl-result">';
                $html .= '<h3 class="mpl-result__question">' . self::esc((string) $question['question']) . '</h3>';
                foreach ($question['options'] as $option) {
                    $percent = (float) $option['percent'];
                    $html .= '<div class="mpl-result__row">';
                    $html .= '<div class="mpl-result__label"><span>' . self::esc((string) $option['label']) . '</span><span>' . (int) $option['votes'] . ' · ' . number_format($percent, 1, '.', '') . '%</span></div>';
                    $html .= '<div class="mpl-bar" aria-hidden="true"><span style="width:' . max(0, min(100, $percent)) . '%"></span></div>';
                    $html .= '</div>';
                }
                $html .= '</div>';
            }
            $html .= '</div>';
            return $html;
        }

        public static function headAssets(): void
        {
            if (self::$cssDone || (defined('IN_ADMIN') && IN_ADMIN === true)) {
                return;
            }
            $content = class_exists('\ThemeState') ? (string) (\ThemeState::$currentPage['content'] ?? '') : '';
            if (self::$rendered || stripos($content, '[modo_poll') !== false) {
                self::printCss();
            }
        }

        public static function footerAssets(): void
        {
            if (defined('IN_ADMIN') && IN_ADMIN === true) {
                return;
            }
            if (self::$rendered) {
                self::printCss();
                self::printJs();
            }
        }

        private static function printCss(): void
        {
            if (self::$cssDone) {
                return;
            }
            self::$cssDone = true;
            echo '<link rel="stylesheet" href="' . self::esc(ModoPolls::assetUrl('polls.css')) . '">' . PHP_EOL;
        }

        private static function printJs(): void
        {
            if (self::$jsDone) {
                return;
            }
            self::$jsDone = true;
            echo '<script src="' . self::esc(ModoPolls::assetUrl('polls.js')) . '" defer></script>' . PHP_EOL;
        }

        private static function currentReturnUrl(): string
        {
            $uri = (string) ($_SERVER['REQUEST_URI'] ?? '/');
            $parts = parse_url($uri);
            $path = (string) ($parts['path'] ?? '/');
            if ($path === '' || $path[0] !== '/') {
                $path = '/';
            }
            $query = [];
            if (!empty($parts['query'])) {
                parse_str((string) $parts['query'], $query);
            }
            foreach (array_keys($query) as $key) {
                if (str_starts_with((string) $key, 'mpl_')) {
                    unset($query[$key]);
                }
            }
            return $path . ($query !== [] ? '?' . http_build_query($query) : '');
        }

        private static function messageFor(string $code): string
        {
            switch ($code) {
                case 'ok':
                    return ModoPolls::t('Thank you for your response.');
                case 'already':
                    return ModoPolls::t('You have already responded to this poll.');
                case 'required':
                    return ModoPolls::t('Please answer all required questions.');
                case 'login':
                    return ModoPolls::t('Sign in to respond.');
                case 'rate':
                    return ModoPolls::t('Too many requests. Please try again later.');
                case 'closed':
                    return ModoPolls::t('This poll is closed.');
                case 'invalid':
                    return ModoPolls::t('The response could not be verified. Refresh the page and try again.');
                case '':
                    return '';
                default:
                    return ModoPolls::t('The response could not be saved.');
            }
        }

        /** @param array<string,string> $raw @return array<string,string> */
        private static function parseAttributes(string $raw): array
        {
            $attrs = [];
            if (preg_match_all('/([a-zA-Z0-9_\-]+)\s*=\s*("([^"]*)"|\'([^\']*)\'|([^\s]+))/', $raw, $matches, PREG_SET_ORDER)) {
                foreach ($matches as $match) {
                    $value = $match[3] !== '' ? $match[3] : ($match[4] !== '' ? $match[4] : $match[5]);
                    $attrs[strtolower($match[1])] = $value;
                }
            }
            return $attrs;
        }

        private static function truthy($value): bool
        {
            if (is_bool($value)) {
                return $value;
            }
            return in_array(strtolower(trim((string) $value)), ['1', 'true', 'yes', 'on'], true);
        }

        private static function esc(string $value): string
        {
            return htmlspecialchars($value, ENT_QUOTES, 'UTF-8');
        }
    }
}

/**
 * Admin screens.
 */
if (!class_exists('ModoPolls_Admin')) {
    final class ModoPolls_Admin
    {
        public static function init(): void
        {
            ModoPolls_Repo::ensureTables();
            self::handleActions();
            if (class_exists('\Core\Hooks')) {
                \Core\Hooks::addAction('admin_head', [self::class, 'headAssets']);
                \Core\Hooks::addAction('admin_footer', [self::class, 'footerAssets']);
            }
        }

        private static function handleActions(): void
        {
            if (!class_exists('\Core\Auth') || !\Core\Auth::check()) {
                return;
            }
            if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST' || !isset($_POST['mpl_action'])) {
                return;
            }
            if (($_GET['id'] ?? '') !== ModoPolls::ID) {
                return;
            }
            if (!\Core\Auth::can('manage_settings')) {
                self::redirect('mpl_view=polls&mpl_notice=capability');
            }
            if (!class_exists('\Core\Security') || !\Core\Security::verifyCsrfToken((string) ($_POST['csrf_token'] ?? ''))) {
                self::redirect('mpl_view=polls&mpl_notice=csrf');
            }

            $action = (string) $_POST['mpl_action'];
            if ($action === 'save_set') {
                $id = self::saveSet($_POST);
                self::redirect('mpl_view=edit&mpl_id=' . $id . '&mpl_notice=saved');
            }
            if ($action === 'delete_set') {
                ModoPolls_Repo::deleteSet((int) ($_POST['set_id'] ?? 0));
                self::audit('modo_polls.delete', 'set:' . (int) ($_POST['set_id'] ?? 0));
                ModoPolls::purgeCache();
                self::redirect('mpl_view=polls&mpl_notice=deleted');
            }
            if ($action === 'reset_set') {
                $count = ModoPolls_Repo::resetResponses((int) ($_POST['set_id'] ?? 0));
                self::audit('modo_polls.reset', 'set:' . (int) ($_POST['set_id'] ?? 0));
                ModoPolls::purgeCache();
                self::redirect('mpl_view=results&mpl_id=' . (int) ($_POST['set_id'] ?? 0) . '&mpl_notice=reset&mpl_count=' . $count);
            }
            if ($action === 'save_settings') {
                self::saveSettings($_POST);
                self::redirect('mpl_view=settings&mpl_notice=saved');
            }
        }

        /** @param array<string,mixed> $post */
        private static function saveSet(array $post): int
        {
            $db = ModoPolls_Repo::db();
            if (!$db) {
                return 0;
            }
            $id = (int) ($post['set_id'] ?? 0);
            $existing = $id > 0 ? ModoPolls_Repo::findSetById($id) : null;
            $hasResponses = $existing ? ModoPolls_Repo::submissionCount($id) > 0 : false;

            $title = trim((string) ($post['title'] ?? ''));
            if ($title === '') {
                $title = ModoPolls::t('Untitled poll');
            }
            $slugInput = trim((string) ($post['slug'] ?? ''));
            $slug = self::slugify($slugInput !== '' ? $slugInput : $title);
            if ($slug === '') {
                $slug = 'poll-' . time();
            }
            $slug = self::uniqueSlug($slug, $id);

            $type = ModoPolls::normalizeType((string) ($post['type'] ?? 'poll'));
            $status = ModoPolls::normalizeStatus((string) ($post['status'] ?? 'draft'));
            $results = ModoPolls::normalizeResults((string) ($post['show_results'] ?? 'after'));
            $requireLogin = !empty($post['require_login']) ? 1 : 0;
            $start = self::normalizeDate((string) ($post['start_at'] ?? ''));
            $end = self::normalizeDate((string) ($post['end_at'] ?? ''));
            $description = trim(strip_tags((string) ($post['description'] ?? '')));

            try {
                $db->beginTransaction();
                if ($existing) {
                    $stmt = $db->prepare("UPDATE " . ModoPolls::SETS . " SET slug = :s, title = :t, description = :d, type = :ty, status = :st,
                        show_results = :sr, require_login = :rl, start_at = :sa, end_at = :ea, updated_at = CURRENT_TIMESTAMP WHERE id = :id");
                    $stmt->execute([
                        ':s' => $slug, ':t' => $title, ':d' => $description, ':ty' => $type, ':st' => $status,
                        ':sr' => $results, ':rl' => $requireLogin, ':sa' => $start !== '' ? $start : null,
                        ':ea' => $end !== '' ? $end : null, ':id' => $id,
                    ]);
                } else {
                    $stmt = $db->prepare("INSERT INTO " . ModoPolls::SETS . " (slug, title, description, type, status, show_results, require_login, start_at, end_at)
                        VALUES (:s, :t, :d, :ty, :st, :sr, :rl, :sa, :ea)");
                    $stmt->execute([
                        ':s' => $slug, ':t' => $title, ':d' => $description, ':ty' => $type, ':st' => $status,
                        ':sr' => $results, ':rl' => $requireLogin, ':sa' => $start !== '' ? $start : null,
                        ':ea' => $end !== '' ? $end : null,
                    ]);
                    $id = (int) $db->lastInsertId();
                }

                if (!$hasResponses) {
                    $db->prepare("DELETE FROM " . ModoPolls::QUESTIONS . " WHERE set_id = :id")->execute([':id' => $id]);
                    $texts = $post['question_text'] ?? [];
                    $optionsRaw = $post['question_options'] ?? [];
                    $requiredRaw = $post['question_required'] ?? [];
                    $multipleRaw = $post['question_multiple'] ?? [];
                    $texts = is_array($texts) ? $texts : [];
                    $optionsRaw = is_array($optionsRaw) ? $optionsRaw : [];
                    $sort = 0;
                    foreach ($texts as $index => $text) {
                        $text = trim(strip_tags((string) $text));
                        if ($text === '') {
                            continue;
                        }
                        $options = preg_split('/\R/', (string) ($optionsRaw[$index] ?? '')) ?: [];
                        $options = array_values(array_unique(array_filter(array_map(static fn($v): string => trim(strip_tags((string) $v)), $options), static fn(string $v): bool => $v !== '')));
                        if (count($options) < 2) {
                            continue;
                        }
                        $required = isset($requiredRaw[$index]) ? 1 : 0;
                        $multiple = isset($multipleRaw[$index]) ? 1 : 0;
                        $stmt = $db->prepare("INSERT INTO " . ModoPolls::QUESTIONS . " (set_id, question, description, required, multiple, sort_order) VALUES (:s, :q, '', :r, :m, :o)");
                        $stmt->execute([':s' => $id, ':q' => $text, ':r' => $required, ':m' => $multiple, ':o' => $sort]);
                        $qid = (int) $db->lastInsertId();
                        $optStmt = $db->prepare("INSERT INTO " . ModoPolls::OPTIONS . " (question_id, label, sort_order) VALUES (:q, :l, :o)");
                        foreach ($options as $optIndex => $label) {
                            $optStmt->execute([':q' => $qid, ':l' => $label, ':o' => $optIndex]);
                        }
                        $sort++;
                    }
                }

                $db->commit();
            } catch (\Throwable $e) {
                if ($db->inTransaction()) {
                    $db->rollBack();
                }
                ModoPolls::log($e, 'Modo Polls: saving set failed');
            }

            self::audit('modo_polls.save', 'set:' . $id);
            ModoPolls::purgeCache();
            return $id;
        }

        /** @param array<string,mixed> $post */
        private static function saveSettings(array $post): void
        {
            $results = ModoPolls::normalizeResults((string) ($post['default_results'] ?? 'after'));
            ModoPolls::setOption('default_results', $results);
            ModoPolls::setOption('allow_guests', !empty($post['allow_guests']) ? '1' : '0');
            ModoPolls::setOption('rate_limit', (string) max(1, min(1000, (int) ($post['rate_limit'] ?? 20))));
            if (!empty($post['secret_reset'])) {
                ModoPolls::resetSecret();
            }
            self::audit('modo_polls.settings', ModoPolls::ID);
            ModoPolls::purgeCache();
        }

        public static function headAssets(): void
        {
            if (($_GET['id'] ?? '') !== ModoPolls::ID) {
                return;
            }
            echo '<link rel="stylesheet" href="' . self::esc(ModoPolls::assetUrl('admin.css')) . '">' . PHP_EOL;
        }

        public static function footerAssets(): void
        {
            if (($_GET['id'] ?? '') !== ModoPolls::ID) {
                return;
            }
            echo '<script src="' . self::esc(ModoPolls::assetUrl('admin.js')) . '" defer></script>' . PHP_EOL;
        }

        public static function render(): void
        {
            if (!class_exists('\Core\Auth') || !\Core\Auth::can('manage_settings')) {
                echo '<div class="card"><p>' . self::esc(ModoPolls::t('You do not have permission to manage polls.')) . '</p></div>';
                return;
            }

            $view = (string) ($_GET['mpl_view'] ?? 'polls');
            if (!in_array($view, ['polls', 'edit', 'results', 'settings', 'help'], true)) {
                $view = 'polls';
            }

            echo '<div class="mpl-admin">';
            echo '<div class="page-header"><div><h1 class="page-title">' . self::esc(ModoPolls::t('Modo Polls')) . '</h1>';
            echo '<p style="color:var(--text-muted);font-size:13px;margin:4px 0 0;">' . self::esc(ModoPolls::t('Polls and surveys with results, duplicate protection and CSV export.')) . '</p></div></div>';

            echo '<nav class="mpl-tabs">';
            foreach (['polls' => 'Polls', 'settings' => 'Settings', 'help' => 'Help'] as $key => $label) {
                $active = $view === $key || ($key === 'polls' && in_array($view, ['edit', 'results'], true)) ? ' is-active' : '';
                echo '<a class="mpl-tab' . $active . '" href="' . self::esc(ModoPolls::adminUrl('mpl_view=' . $key)) . '">'
                    . self::esc(ModoPolls::t($label)) . '</a>';
            }
            echo '</nav>';

            self::notice();
            if ($view === 'edit') {
                self::renderEditor();
            } elseif ($view === 'results') {
                self::renderResults();
            } elseif ($view === 'settings') {
                self::renderSettings();
            } elseif ($view === 'help') {
                self::renderHelp();
            } else {
                self::renderList();
            }
            echo '</div>';
        }

        private static function notice(): void
        {
            $notice = (string) ($_GET['mpl_notice'] ?? '');
            if ($notice === '') {
                return;
            }
            $count = (int) ($_GET['mpl_count'] ?? 0);
            $map = [
                'saved' => ['success', ModoPolls::t('Saved.')],
                'deleted' => ['success', ModoPolls::t('Deleted.')],
                'reset' => ['success', sprintf(ModoPolls::t('Removed %d responses.'), $count)],
                'csrf' => ['error', ModoPolls::t('Invalid security token. Refresh the page and try again.')],
                'capability' => ['error', ModoPolls::t('You do not have permission to manage polls.')],
            ];
            [$type, $text] = $map[$notice] ?? ['info', $notice];
            echo '<div class="mpl-notice mpl-notice--' . self::esc($type) . '">' . self::esc($text) . '</div>';
        }

        private static function renderList(): void
        {
            $sets = ModoPolls_Repo::listSets();
            $summary = ModoPolls_Repo::summary();

            echo '<div class="mpl-cards">';
            echo '<div class="card mpl-stat"><span class="mpl-stat__value">' . (int) $summary['sets'] . '</span><span class="mpl-stat__label">' . self::esc(ModoPolls::t('Polls')) . '</span></div>';
            echo '<div class="card mpl-stat"><span class="mpl-stat__value">' . (int) $summary['submissions'] . '</span><span class="mpl-stat__label">' . self::esc(ModoPolls::t('Responses')) . '</span></div>';
            echo '</div>';

            echo '<div class="mpl-toolbar"><h2>' . self::esc(ModoPolls::t('All polls')) . '</h2>';
            echo '<a class="btn btn-primary" href="' . self::esc(ModoPolls::adminUrl('mpl_view=edit&mpl_id=0')) . '">+ ' . self::esc(ModoPolls::t('New poll')) . '</a></div>';

            if ($sets === []) {
                echo '<div class="card mpl-empty">' . self::esc(ModoPolls::t('No polls yet.')) . '</div>';
                return;
            }

            echo '<div class="card mpl-table-card"><div class="mpl-table-wrap"><table class="mpl-table"><thead><tr>';
            echo '<th>' . self::esc(ModoPolls::t('Title')) . '</th><th>' . self::esc(ModoPolls::t('Type')) . '</th>';
            echo '<th>' . self::esc(ModoPolls::t('Status')) . '</th><th>' . self::esc(ModoPolls::t('Questions')) . '</th>';
            echo '<th>' . self::esc(ModoPolls::t('Responses')) . '</th><th></th></tr></thead><tbody>';
            foreach ($sets as $set) {
                $id = (int) $set['id'];
                $slug = (string) $set['slug'];
                echo '<tr>';
                echo '<td><strong>' . self::esc((string) $set['title']) . '</strong><br><code>' . self::esc($slug) . '</code></td>';
                echo '<td>' . self::esc((string) $set['type']) . '</td>';
                echo '<td><span class="mpl-badge mpl-badge--' . self::esc((string) $set['status']) . '">' . self::esc((string) $set['status']) . '</span></td>';
                echo '<td>' . (int) $set['questions'] . '</td>';
                echo '<td><a href="' . self::esc(ModoPolls::adminUrl('mpl_view=results&mpl_id=' . $id)) . '">' . (int) $set['submissions'] . '</a></td>';
                echo '<td class="mpl-actions">';
                echo '<a class="btn btn-secondary mpl-btn-xs" href="' . self::esc(ModoPolls::adminUrl('mpl_view=edit&mpl_id=' . $id)) . '">' . self::esc(ModoPolls::t('Edit')) . '</a> ';
                echo '<a class="btn btn-secondary mpl-btn-xs" href="' . self::esc(ModoPolls::adminUrl('mpl_view=results&mpl_id=' . $id)) . '">' . self::esc(ModoPolls::t('Results')) . '</a> ';
                echo '<form method="post" action="' . self::esc(ModoPolls::adminUrl('mpl_view=polls')) . '" class="mpl-inline" data-mpl-confirm="' . self::esc(ModoPolls::t('Delete this poll?')) . '">';
                echo '<input type="hidden" name="csrf_token" value="' . self::esc(\Core\Security::generateCsrfToken()) . '">';
                echo '<input type="hidden" name="mpl_action" value="delete_set"><input type="hidden" name="set_id" value="' . $id . '">';
                echo '<button class="btn btn-danger-ghost mpl-btn-xs" type="submit">' . self::esc(ModoPolls::t('Delete')) . '</button></form>';
                echo '</td></tr>';
            }
            echo '</tbody></table></div></div>';
        }

        private static function renderEditor(): void
        {
            $id = (int) ($_GET['mpl_id'] ?? 0);
            $set = $id > 0 ? ModoPolls_Repo::findSetById($id) : null;
            if ($id > 0 && $set === null) {
                echo '<div class="card mpl-empty">' . self::esc(ModoPolls::t('Poll not found.')) . '</div>';
                return;
            }
            $questions = $set !== null ? ModoPolls_Repo::questions($id) : [];
            $hasResponses = $set !== null && ModoPolls_Repo::submissionCount($id) > 0;

            $value = static fn(string $key, string $default = ''): string => $set !== null ? (string) ($set[$key] ?? $default) : $default;
            ?>
            <form method="post" action="<?= self::esc(ModoPolls::adminUrl('mpl_view=edit&mpl_id=' . $id)) ?>" class="mpl-editor">
                <input type="hidden" name="csrf_token" value="<?= self::esc(\Core\Security::generateCsrfToken()) ?>">
                <input type="hidden" name="mpl_action" value="save_set">
                <input type="hidden" name="set_id" value="<?= $id ?>">

                <div class="card mpl-form-card">
                    <h2><?= self::esc($set ? ModoPolls::t('Edit poll') : ModoPolls::t('New poll')) ?></h2>
                    <div class="mpl-grid">
                        <div class="form-group">
                            <label class="form-label" for="mpl-title"><?php ModoPolls::e('Title'); ?></label>
                            <input class="form-control" id="mpl-title" name="title" required value="<?= self::esc($value('title')) ?>">
                        </div>
                        <div class="form-group">
                            <label class="form-label" for="mpl-slug"><?php ModoPolls::e('Slug'); ?></label>
                            <input class="form-control" id="mpl-slug" name="slug" value="<?= self::esc($value('slug')) ?>">
                        </div>
                    </div>
                    <div class="form-group">
                        <label class="form-label" for="mpl-desc"><?php ModoPolls::e('Description'); ?></label>
                        <textarea class="form-control" id="mpl-desc" name="description" rows="2"><?= self::esc($value('description')) ?></textarea>
                    </div>
                    <div class="mpl-grid mpl-grid--3">
                        <div class="form-group">
                            <label class="form-label" for="mpl-type"><?php ModoPolls::e('Type'); ?></label>
                            <select class="form-control" id="mpl-type" name="type">
                                <option value="poll"<?= $value('type', 'poll') === 'poll' ? ' selected' : '' ?>><?php ModoPolls::e('Poll'); ?></option>
                                <option value="survey"<?= $value('type') === 'survey' ? ' selected' : '' ?>><?php ModoPolls::e('Survey'); ?></option>
                            </select>
                        </div>
                        <div class="form-group">
                            <label class="form-label" for="mpl-status"><?php ModoPolls::e('Status'); ?></label>
                            <select class="form-control" id="mpl-status" name="status">
                                <?php foreach (['draft', 'published', 'closed'] as $status): ?>
                                    <option value="<?= $status ?>"<?= $value('status', 'draft') === $status ? ' selected' : '' ?>><?= self::esc($status) ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="form-group">
                            <label class="form-label" for="mpl-results"><?php ModoPolls::e('Show results'); ?></label>
                            <select class="form-control" id="mpl-results" name="show_results">
                                <option value="after"<?= $value('show_results', 'after') === 'after' ? ' selected' : '' ?>><?php ModoPolls::e('After response'); ?></option>
                                <option value="always"<?= $value('show_results') === 'always' ? ' selected' : '' ?>><?php ModoPolls::e('Always'); ?></option>
                                <option value="never"<?= $value('show_results') === 'never' ? ' selected' : '' ?>><?php ModoPolls::e('Never'); ?></option>
                            </select>
                        </div>
                    </div>
                    <div class="mpl-grid">
                        <div class="form-group">
                            <label class="form-label" for="mpl-start"><?php ModoPolls::e('Start (optional)'); ?></label>
                            <input class="form-control" type="datetime-local" id="mpl-start" name="start_at" value="<?= self::esc(self::dateInput($value('start_at'))) ?>">
                        </div>
                        <div class="form-group">
                            <label class="form-label" for="mpl-end"><?php ModoPolls::e('End (optional)'); ?></label>
                            <input class="form-control" type="datetime-local" id="mpl-end" name="end_at" value="<?= self::esc(self::dateInput($value('end_at'))) ?>">
                        </div>
                    </div>
                    <label class="mpl-check"><input type="checkbox" name="require_login" value="1"<?= $value('require_login') === '1' ? ' checked' : '' ?>> <span><?php ModoPolls::e('Require login to respond'); ?></span></label>
                </div>

                <div class="card mpl-form-card">
                    <div class="mpl-toolbar mpl-toolbar--inner">
                        <h2><?php ModoPolls::e('Questions'); ?></h2>
                        <?php if (!$hasResponses): ?>
                            <button type="button" class="btn btn-secondary" data-mpl-add-question>+ <?php ModoPolls::e('Add question'); ?></button>
                        <?php endif; ?>
                    </div>
                    <?php if ($hasResponses): ?>
                        <div class="mpl-notice mpl-notice--info"><?php ModoPolls::e('This poll already has responses. Questions and options are locked; reset responses to edit them.'); ?></div>
                    <?php endif; ?>
                    <div class="mpl-questions" data-mpl-questions>
                        <?php if ($questions === []): ?>
                            <?php self::renderQuestionRow(0, null, true); ?>
                        <?php else: ?>
                            <?php foreach ($questions as $index => $question): ?>
                                <?php self::renderQuestionRow((int) $index, $question, !$hasResponses); ?>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </div>
                </div>

                <div class="mpl-form-actions">
                    <button type="submit" class="btn btn-primary"><?php ModoPolls::e('Save poll'); ?></button>
                    <a class="btn btn-secondary" href="<?= self::esc(ModoPolls::adminUrl('mpl_view=polls')) ?>"><?php ModoPolls::e('Cancel'); ?></a>
                </div>
            </form>
            <?php
            self::renderQuestionsScript();
        }

        /** @param array<string,mixed>|null $question */
        private static function renderQuestionRow(int $index, ?array $question, bool $editable): void
        {
            $text = $question ? (string) $question['question'] : '';
            $options = $question ? implode("\n", array_map(static fn(array $o): string => (string) $o['label'], $question['options'])) : '';
            $required = $question ? !empty($question['required']) : true;
            $multiple = $question ? !empty($question['multiple']) : false;
            ?>
            <div class="mpl-question-row" data-mpl-question>
                <div class="mpl-question-row__head">
                    <span class="mpl-question-row__num">#</span>
                    <?php if ($editable): ?>
                        <button type="button" class="btn btn-danger-ghost mpl-btn-xs" data-mpl-remove-question><?php ModoPolls::e('Remove'); ?></button>
                    <?php endif; ?>
                </div>
                <div class="form-group">
                    <label class="form-label"><?php ModoPolls::e('Question'); ?></label>
                    <input class="form-control" name="question_text[<?= $index ?>]" value="<?= self::esc($text) ?>"<?= $editable ? '' : ' readonly' ?>>
                </div>
                <div class="form-group">
                    <label class="form-label"><?php ModoPolls::e('Options (one per line)'); ?></label>
                    <textarea class="form-control mpl-options" name="question_options[<?= $index ?>]" rows="4"<?= $editable ? '' : ' readonly' ?>><?= self::esc($options) ?></textarea>
                </div>
                <div class="mpl-checks">
                    <label class="mpl-check"><input type="checkbox" name="question_required[<?= $index ?>]" value="1"<?= $required ? ' checked' : '' ?> <?= $editable ? '' : ' disabled' ?>> <span><?php ModoPolls::e('Required'); ?></span></label>
                    <label class="mpl-check"><input type="checkbox" name="question_multiple[<?= $index ?>]" value="1"<?= $multiple ? ' checked' : '' ?> <?= $editable ? '' : ' disabled' ?>> <span><?php ModoPolls::e('Allow multiple answers'); ?></span></label>
                </div>
            </div>
            <?php
        }

        private static function renderQuestionsScript(): void
        {
            ?>
            <template id="mpl-question-template">
                <div class="mpl-question-row" data-mpl-question>
                    <div class="mpl-question-row__head"><span class="mpl-question-row__num">#</span><button type="button" class="btn btn-danger-ghost mpl-btn-xs" data-mpl-remove-question><?php ModoPolls::e('Remove'); ?></button></div>
                    <div class="form-group"><label class="form-label"><?php ModoPolls::e('Question'); ?></label><input class="form-control" name="question_text[__I__]" value=""></div>
                    <div class="form-group"><label class="form-label"><?php ModoPolls::e('Options (one per line)'); ?></label><textarea class="form-control mpl-options" name="question_options[__I__]" rows="4"></textarea></div>
                    <div class="mpl-checks"><label class="mpl-check"><input type="checkbox" name="question_required[__I__]" value="1" checked> <span><?php ModoPolls::e('Required'); ?></span></label><label class="mpl-check"><input type="checkbox" name="question_multiple[__I__]" value="1"> <span><?php ModoPolls::e('Allow multiple answers'); ?></span></label></div>
                </div>
            </template>
            <?php
        }

        private static function renderResults(): void
        {
            $id = (int) ($_GET['mpl_id'] ?? 0);
            $set = $id > 0 ? ModoPolls_Repo::findSetById($id) : null;
            if ($set === null) {
                echo '<div class="card mpl-empty">' . self::esc(ModoPolls::t('Poll not found.')) . '</div>';
                return;
            }
            $results = ModoPolls_Repo::results($id);
            $total = ModoPolls_Repo::submissionCount($id);

            echo '<div class="mpl-toolbar"><h2>' . self::esc((string) $set['title']) . '</h2>';
            echo '<div class="mpl-row-actions">';
            echo '<a class="btn btn-secondary" href="' . self::esc(ModoPolls::adminUrl('mpl_view=polls')) . '">' . self::esc(ModoPolls::t('Back')) . '</a>';
            echo '<a class="btn btn-secondary" href="' . self::esc(ModoPolls::adminUrl('mpl_view=edit&mpl_id=' . $id)) . '">' . self::esc(ModoPolls::t('Edit')) . '</a>';
            echo '<a class="btn btn-secondary" href="' . self::esc(ModoPolls::adminUrl('mpl_export=' . urlencode((string) $set['slug']) . '&csrf=' . urlencode(\Core\Security::generateCsrfToken()))) . '">' . self::esc(ModoPolls::t('Export CSV')) . '</a>';
            echo '<form method="post" action="' . self::esc(ModoPolls::adminUrl('mpl_view=results&mpl_id=' . $id)) . '" data-mpl-confirm="' . self::esc(ModoPolls::t('Remove all responses?')) . '">';
            echo '<input type="hidden" name="csrf_token" value="' . self::esc(\Core\Security::generateCsrfToken()) . '">';
            echo '<input type="hidden" name="mpl_action" value="reset_set"><input type="hidden" name="set_id" value="' . $id . '">';
            echo '<button class="btn btn-danger-ghost" type="submit">' . self::esc(ModoPolls::t('Reset responses')) . '</button></form>';
            echo '</div></div>';

            echo '<div class="mpl-cards"><div class="card mpl-stat"><span class="mpl-stat__value">' . $total . '</span><span class="mpl-stat__label">' . self::esc(ModoPolls::t('Responses')) . '</span></div></div>';

            foreach ($results as $question) {
                echo '<div class="card mpl-result-card"><h3>' . self::esc((string) $question['question']) . '</h3>';
                foreach ($question['options'] as $option) {
                    $percent = (float) $option['percent'];
                    echo '<div class="mpl-result-row"><div class="mpl-result-row__head"><span>' . self::esc((string) $option['label']) . '</span><span>' . (int) $option['votes'] . ' · ' . number_format($percent, 1, '.', '') . '%</span></div>';
                    echo '<div class="mpl-bar"><span style="width:' . max(0, min(100, $percent)) . '%"></span></div></div>';
                }
                echo '<p class="mpl-muted">' . sprintf(ModoPolls::t('Answers: %d'), (int) $question['total']) . '</p></div>';
            }
        }

        public static function exportCsv(): void
        {
            $slug = isset($_GET['mpl_export']) ? (string) $_GET['mpl_export'] : '';
            $csrf = isset($_GET['csrf']) ? (string) $_GET['csrf'] : '';
            if (!class_exists('\Core\Auth') || !\Core\Auth::can('manage_settings')
                || !class_exists('\Core\Security') || !\Core\Security::verifyCsrfToken($csrf)) {
                http_response_code(403);
                exit;
            }
            $set = ModoPolls_Repo::findSetBySlug($slug);
            if ($set === null) {
                http_response_code(404);
                exit;
            }
            $results = ModoPolls_Repo::results((int) $set['id']);
            header('Content-Type: text/csv; charset=UTF-8');
            header('Content-Disposition: attachment; filename="poll-' . preg_replace('/[^a-z0-9_-]/i', '-', $slug) . '.csv"');
            header('X-Content-Type-Options: nosniff');
            header('Cache-Control: no-store, private');
            $out = fopen('php://output', 'w');
            if ($out === false) {
                exit;
            }
            fwrite($out, "\xEF\xBB\xBF");
            fputcsv($out, ['Question', 'Option', 'Votes', 'Percent']);
            foreach ($results as $question) {
                foreach ($question['options'] as $option) {
                    fputcsv($out, [
                        self::csvSafe((string) $question['question']),
                        self::csvSafe((string) $option['label']),
                        (int) $option['votes'],
                        number_format((float) $option['percent'], 1, '.', ''),
                    ]);
                }
            }
            fclose($out);
            exit;
        }

        private static function renderSettings(): void
        {
            $checked = static fn(string $key): string => ModoPolls::bool($key) ? ' checked' : '';
            $opt = static fn(string $key): string => ModoPolls::opt($key);
            ?>
            <form method="post" action="<?= self::esc(ModoPolls::adminUrl('mpl_view=settings')) ?>" class="card mpl-settings">
                <input type="hidden" name="csrf_token" value="<?= self::esc(\Core\Security::generateCsrfToken()) ?>">
                <input type="hidden" name="mpl_action" value="save_settings">
                <div class="form-group">
                    <label class="form-label" for="mpl-default-results"><?php ModoPolls::e('Default results mode'); ?></label>
                    <select class="form-control" id="mpl-default-results" name="default_results">
                        <option value="after"<?= $opt('default_results') === 'after' ? ' selected' : '' ?>><?php ModoPolls::e('After response'); ?></option>
                        <option value="always"<?= $opt('default_results') === 'always' ? ' selected' : '' ?>><?php ModoPolls::e('Always'); ?></option>
                        <option value="never"<?= $opt('default_results') === 'never' ? ' selected' : '' ?>><?php ModoPolls::e('Never'); ?></option>
                    </select>
                </div>
                <div class="form-group">
                    <label class="mpl-check"><input type="checkbox" name="allow_guests" value="1"<?= $checked('allow_guests') ?>> <span><?php ModoPolls::e('Allow guests to respond'); ?></span></label>
                </div>
                <div class="form-group">
                    <label class="form-label" for="mpl-rate"><?php ModoPolls::e('Responses per IP per hour'); ?></label>
                    <input class="form-control" type="number" min="1" max="1000" id="mpl-rate" name="rate_limit" value="<?= self::esc($opt('rate_limit')) ?>">
                </div>
                <div class="form-group">
                    <label class="mpl-check"><input type="checkbox" name="secret_reset" value="1"> <span><?php ModoPolls::e('Reset the signing secret (invalidates old tokens)'); ?></span></label>
                </div>
                <button type="submit" class="btn btn-primary"><?php ModoPolls::e('Save settings'); ?></button>
            </form>
            <?php
        }

        private static function renderHelp(): void
        {
            ?>
            <div class="card mpl-help">
                <h2><?php ModoPolls::e('Shortcode'); ?></h2>
                <pre><code>[modo_poll slug="my-poll"]
[modo_poll id="3"]
[modo_poll slug="my-poll" results_only="1"]</code></pre>
                <p><?php ModoPolls::e('Use the poll slug from the list, or its numeric ID.'); ?></p>
                <h2><?php ModoPolls::e('Template functions'); ?></h2>
                <pre><code>&lt;?php echo modo_poll(['slug' =&gt; 'my-poll']); ?&gt;
&lt;?php echo modo_poll_results(['slug' =&gt; 'my-poll']); ?&gt;</code></pre>
                <h2><?php ModoPolls::e('Data'); ?></h2>
                <p><?php ModoPolls::e('Polls, questions, options, submissions and votes live in five tables prefixed modo_poll_. Only a keyed voter hash is stored — no raw IP address.'); ?></p>
                <h2><?php ModoPolls::e('Cache'); ?></h2>
                <p><?php ModoPolls::e('Submitting uses POST, so it bypasses the page cache. The page cache is purged after a successful response and after admin changes.'); ?></p>
            </div>
            <?php
        }

        private static function redirect(string $query): void
        {
            if (!headers_sent()) {
                header('Location: ' . ModoPolls::adminUrl($query), true, 303);
            }
            exit;
        }

        private static function audit(string $action, string $target): void
        {
            if (class_exists('\Core\Audit')) {
                \Core\Audit::log($action, $target);
            }
        }

        private static function slugify(string $text): string
        {
            $text = html_entity_decode(strip_tags($text), ENT_QUOTES, 'UTF-8');
            $map = ['ą'=>'a','ć'=>'c','ę'=>'e','ł'=>'l','ń'=>'n','ó'=>'o','ś'=>'s','ź'=>'z','ż'=>'z','Ą'=>'a','Ć'=>'c','Ę'=>'e','Ł'=>'l','Ń'=>'n','Ó'=>'o','Ś'=>'s','Ź'=>'z','Ż'=>'z'];
            $text = strtr($text, $map);
            $text = function_exists('iconv') ? (string) @iconv('UTF-8', 'ASCII//TRANSLIT', $text) : $text;
            $text = strtolower($text);
            $text = (string) preg_replace('/[^a-z0-9]+/', '-', $text);
            return trim($text, '-');
        }

        private static function uniqueSlug(string $slug, int $ignoreId): string
        {
            $db = ModoPolls_Repo::db();
            if (!$db) {
                return $slug;
            }
            $base = $slug;
            $i = 2;
            while (true) {
                $stmt = $db->prepare("SELECT id FROM " . ModoPolls::SETS . " WHERE slug = :s LIMIT 1");
                $stmt->execute([':s' => $slug]);
                $found = (int) $stmt->fetchColumn();
                if ($found === 0 || $found === $ignoreId) {
                    return $slug;
                }
                $slug = $base . '-' . $i;
                $i++;
            }
        }

        private static function normalizeDate(string $value): string
        {
            $value = trim($value);
            if ($value === '') {
                return '';
            }
            foreach (['Y-m-d\TH:i', 'Y-m-d\TH:i:s', 'Y-m-d H:i:s', 'Y-m-d H:i'] as $format) {
                $date = \DateTimeImmutable::createFromFormat('!' . $format, $value);
                if ($date instanceof \DateTimeImmutable) {
                    return $date->format('Y-m-d H:i:s');
                }
            }
            return '';
        }

        private static function dateInput(string $value): string
        {
            $value = trim($value);
            if ($value === '') {
                return '';
            }
            $timestamp = strtotime($value);
            return $timestamp !== false ? date('Y-m-d\TH:i', $timestamp) : '';
        }

        private static function csvSafe(string $value): string
        {
            if (preg_match('/^[=+\-@\t\r]/', $value) === 1) {
                return "'" . $value;
            }
            return $value;
        }

        private static function esc(string $value): string
        {
            return htmlspecialchars($value, ENT_QUOTES, 'UTF-8');
        }
    }
}

// CSV export is handled before the admin page output.
if (!function_exists('modo_polls_export_hook')) {
    function modo_polls_export_hook(): void
    {
        if (defined('IN_ADMIN') && IN_ADMIN === true && isset($_GET['mpl_export'])) {
            ModoPolls_Admin::exportCsv();
        }
    }
}
if (class_exists('\Core\Hooks')) {
    \Core\Hooks::addAction('plugins_loaded', 'modo_polls_export_hook', 1);
}

// Public template helpers.
if (!function_exists('modo_poll')) {
    /** @param array<string,mixed> $args */
    function modo_poll(array $args = []): string
    {
        $set = null;
        if (!empty($args['slug'])) {
            $set = ModoPolls_Repo::findSetBySlug((string) $args['slug']);
        } elseif (!empty($args['id'])) {
            $set = ModoPolls_Repo::findSetById((int) $args['id']);
        }
        return $set !== null ? ModoPolls_Frontend::renderSet($set, $args) : '';
    }
}

if (!function_exists('modo_poll_results')) {
    /** @param array<string,mixed> $args */
    function modo_poll_results(array $args = []): string
    {
        $set = null;
        if (!empty($args['slug'])) {
            $set = ModoPolls_Repo::findSetBySlug((string) $args['slug']);
        } elseif (!empty($args['id'])) {
            $set = ModoPolls_Repo::findSetById((int) $args['id']);
        }
        if ($set === null) {
            return '';
        }
        $args['results_only'] = true;
        return ModoPolls_Frontend::renderSet($set, $args);
    }
}

ModoPolls::init();
