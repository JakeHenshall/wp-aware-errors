<?php

declare(strict_types=1);

namespace Hensh\WpAwareErrors;

use Throwable;

final class Sanitizer
{
    /** @var list<string> */
    private const SENSITIVE = [
        'password', 'passwd', 'pwd', 'pass', 'passcode', 'passphrase', 'secret', 'token',
        'access_token', 'refresh_token', 'authorization', 'authentication', 'auth', 'oauth',
        'bearer', 'signature', 'cookie', 'set_cookie', 'api_key', 'apikey', 'client_secret',
        'private_key', 'privatekey', '_wpnonce', 'wpnonce', 'nonce', 'security', 'credit_card',
        'card_number', 'cvv', 'otp', 'pin', 'session', 'auth_key', 'secure_auth_key',
        'logged_in_key', 'consumer_key', 'access_key', 'license_key', 'licence_key', 'salt', 'jwt',
        'encryption_key', 'activation_key', 'rp_key', 'sessid', 'postpass',
    ];

    /**
     * Everyday names that often carry secrets in URLs and forms: password-reset
     * and order keys, OAuth codes, request signatures. Only longer strings are
     * hidden, so values such as code=404 stay readable.
     *
     * @var list<string>
     */
    private const AMBIGUOUS = ['key', 'code', 'hash', 'sig', 'sid'];
    private const AMBIGUOUS_MIN_LENGTH = 6;

    /** @var list<string> */
    private const URL_KEYS = [
        'uri', 'url', 'href', 'src', 'referer', 'referrer', 'origin', 'location', 'redirect',
        'redirect_to', 'return_url', 'next', 'link', 'image', 'avatar',
    ];

    // dropins/fatal-error-handler.php carries a copy of the constants from here to
    // UNREADABLE, because it has to work when this class cannot load. SanitizerTest
    // checks that the two are identical.

    /** Names that announce a secret. The lookbehinds spare words such as "bypass" and "spin". */
    private const SECRET_NAME = '(?:passwords?|passcodes?|passphrases?|passwd|(?<!by|com|tres|sur)pass\d*|pwd|secrets?|tokens?|api[_-]?keys?'
        . '|(?:private|consumer|access|licen[cs]e|encryption|activation|rp|logged[_-]in)[_-]?keys?|signatures?|authorization|authentication|auth'
        . '|cookies?(?!:\s[a-z]+\s)|phpsessid|wpnonce|nonces?|security|sessions?|salts?|card_number|cvv|otp|(?<!s)pin)(?:[_-]?(?:key|id|hash|salt)s?)?';

    /** A quoted value up to its real closing quote or the end of the text, a scheme and its token, or one word. */
    private const SECRET_VALUE = '(?:\\\\+"[^"]*"|"[^"\\\\]*+(?:\\\\.[^"\\\\]*+)*+(?:"|\\\\?\z)|\'[^\'\\\\]*+(?:\\\\.[^\'\\\\]*+)*+(?:\'|\\\\?\z)'
        . '|(?:Bearer|Basic|Token|ApiKey)\s+[^\s&,;]+|Digest\s[^\r\n]+|[^\s&,;]+)';

    private const FILE_EXTENSION = '\.(?:php|phtml|js|css|json|xml|html?|txt|log|tmp|twig|map|zip|gz|png|jpe?g|gif|webp|svg|pdf|csv|sql|woff2?)\b';

    /**
     * Order matters: a scheme and its token ("Authorization: Bearer x") must be
     * consumed together.
     *
     * @var array<string,string>
     */
    private const SECRET_PATTERNS = [
        '/-----BEGIN [A-Z ]*PRIVATE KEY-----.*?(?:-----END [A-Z ]*PRIVATE KEY-----|\z)/s' => '••••',
        // A password may hold "@", "#" or "?", so read up to the last "@" before the path.
        '~([a-z][a-z0-9+.\-]*://)[^/\s"\'<>]+@~i' => '$1••••@',
        '/\b(cookie:\s*)(?=[^\s=;]+=)[^\r\n]+/i' => '$1••••',
        '/((?:wordpress|wp-postpass)_[a-z_]*[a-f0-9]{32}=)[^\s;,"\']+/i' => '$1••••',
        // print_r() output has no quotes, so its values run to the next entry or line.
        '/(\[[^\]\r\n]{0,64}?' . self::SECRET_NAME . '\]\s*=>\s*)(?!["\'])[^\r\n]+?(?=\s+\[[^\]\r\n]*\]\s*=>|[\r\n]|\z)/i' => '$1••••',
        // name=value, name: value, "name":"value", [name] => value, name%3Dvalue and define('name', 'value').
        '/(' . self::SECRET_NAME . '(?:\\\\*(?:["\'`\]]|%5D)?\s*(?:=>|=|:(?!:)|%3D)|["\']\s*,(?=\s*["\']))\s*)' . self::SECRET_VALUE . '/is' => '$1••••',
        // Spare prose such as "Basic settings": a token is long, mixed-case or has digits.
        '/\b((?i:Bearer|Basic))\s+(?=[\w\-.~+\/]{6})(?=[\w\-.~+\/]*(?:[0-9=]|[a-z][A-Z]|[A-Z]{6})|[\w\-.~+\/]{16})[\w\-.~+\/]+=*/' => '$1 ••••',
        '/([?&](?:key|code|hash|sig|sid)=)[^&#\s"\']{6,}/i' => '$1••••',
        '/\b(?:sk|pk|rk)[-_](?:live|test)[-_][A-Za-z0-9_-]{4,}\b/i' => '••••',
        '/\bsk-[A-Za-z0-9_-]{8,}\b/i' => '••••',
        '/\beyJ[A-Za-z0-9_-]{8,}(?:\.[A-Za-z0-9_-]+){1,2}/' => '••••',
        '/\b(?:gh[pousr]_[A-Za-z0-9]{20,}|github_pat_\w{20,}|glpat-[\w-]{16,}|xox[a-z]-[A-Za-z0-9-]{10,}|whsec_[A-Za-z0-9]{16,}|c[ks]_[a-f0-9]{40}|A(?:KIA|SIA)[A-Z0-9]{16}|AIza[\w-]{30,})/' => '••••',
        '/\b(?:SG\.[\w-]{16,}\.[\w-]{16,}|npm_[A-Za-z0-9]{30,}|shp[a-z]{2}_[a-f0-9]{32}|GOCSPX-[\w-]{20,}|ya29\.[\w-]{20,}|(?:AC|SK)[a-f0-9]{32}\b)/' => '••••',
        '~(\bhooks\.slack\.com/\w+/|\bdiscord(?:app)?\.com/api/webhooks/)[^\s"\'<>]+~i' => '$1••••',
        // Password hashes, and the six groups of four that WordPress uses for application passwords.
        '~\$(?:P|H|wp|2[abxy]|argon2\w*|generic)\$[\w./$=,+\-]{20,}~' => '••••',
        '/\b(?=[A-Za-z0-9 ]{0,28}\d)(?=[A-Za-z0-9 ]{0,28}[A-Z])(?:[A-Za-z0-9]{4} ){5}[A-Za-z0-9]{4}\b/' => '••••',
        // Secrets with no name nearby: long hexadecimal strings, then long strings whose digits sit
        // between letters. Generated class names and cache file names look alike but are spared.
        '/(?<!\w)(?=[a-f]*\d)[a-f0-9]{32,}+(?!\w|' . self::FILE_EXTENSION . ')/i' => '••••',
        '/(?<!\w)(?=(?:[a-z0-9]*?[a-z]\d++(?=[a-z])){3})[a-z0-9]{32,}+(?!\w|' . self::FILE_EXTENSION . ')/' => '••••',
        '/(?<![\w\-])(?!Composer(?:Autoloader|Static)Init)(?=[\w\-]*[A-Z])(?=[\w\-]*[a-z])(?=(?:[\w\-]*?[A-Za-z]\d++(?=[A-Za-z])){2})(?:(?=(?:[\w\-]*?[A-Za-z]\d++(?=[A-Za-z])){3})[\w\-]{24,}+|[\w\-]{32,}+)(?!' . self::FILE_EXTENSION . ')/' => '••••',
    ];

    /** A query that touches a secret column. Its values are positional, so all are hidden. */
    private const SQL_QUERY = '/\b(?:SELECT\s[^;]*?\sFROM|INSERT\s+(?:\w+\s+)?INTO|REPLACE\s+INTO|UPDATE\s+(?:LOW_PRIORITY\s+)?(?:IGNORE\s+)?\S+\s+SET|DELETE\s+(?:\S+\s+)?FROM)\s/i';
    private const SQL_SECRET_COLUMN = '/passw|_pass\b|pwd|activation_key|private_key|consumer_key|access_key|encryption_key|licen[cs]e_key|api_?key|auth_key|secret|token|session|salt/i';
    /** MySQL quotes the rest of the query in a syntax error, unescaped. */
    private const SQL_ERROR_FRAGMENT = '/\bnear \'.*?(?=\' at line|\z)/s';
    /** Comments and quoted values. An apostrophe after a letter ("doesn't") opens nothing, or it would swap inside and outside. */
    private const SQL_LITERALS = '~/\*.*?(?:\*/|\z)|--\s[^\n]*|(?:(?<![a-z])|(?<=\b[nxb])|(?<=like|select|then|else|and|not))\'[^\'\\\\]*+(?:(?:\\\\.|\'\')[^\'\\\\]*+)*+(?:\'|\\\\?\z)|"[^"\\\\]*+(?:(?:\\\\.|"")[^"\\\\]*+)*+(?:"|\\\\?\z)~is';
    private const UNREADABLE = '[hidden: could not be redacted safely]';

    private const KEY_CACHE_SIZE = 512;
    private const KEY_CACHE_MAX_LENGTH = 64;

    /** @var array<array-key,array{bool,bool}> Key => [sensitive, URL]. */
    private static array $keyCache = [];

    public static function value(string $key, mixed $value, int $depth = 0): mixed
    {
        return self::dump($value, $key, $depth, 3, 30, 500, true);
    }

    public static function argument(mixed $value, int $depth = 0): mixed
    {
        return self::dump($value, 'argument', $depth, 1, 8, 120, false);
    }

    public static function restParams(mixed $value): mixed
    {
        return self::dump($value, 'params', 0, 1, 8, 120, false);
    }

    public static function sql(string $query): string
    {
        return self::clip(self::text(self::clip($query, 4000)), 1000);
    }

    /** Redacts secret assignments, credentials and well-known token formats in free-form text. */
    public static function text(string $value): string
    {
        $value = self::redact($value);
        // One invalid byte would blank the text in JSON and stop WordPress saving the history.
        if (preg_match('//u', $value) !== 1) {
            $value = function_exists('mb_scrub') ? mb_scrub($value, 'UTF-8') : (string) preg_replace('/[^\x09\x0A\x0D\x20-\x7E]/', '?', $value);
        }

        return $value;
    }

    private static function redact(string $value): string
    {
        if (preg_match(self::SQL_SECRET_COLUMN, $value) !== 0) {
            $value = preg_replace(self::SQL_ERROR_FRAGMENT, "near '••••", $value);
            if ($value !== null && preg_match(self::SQL_QUERY, $value) !== 0) {
                $value = preg_replace(self::SQL_LITERALS, "'••••'", $value);
            }
        }
        foreach (self::SECRET_PATTERNS as $pattern => $replacement) {
            if ($value === null) {
                break;
            }
            $value = preg_replace($pattern, $replacement, $value);
        }

        // A regex failure must hide the text, not let it through unredacted.
        return $value ?? self::UNREADABLE;
    }

    /** Redacts credentials and sensitive query parameters while keeping the URL readable. */
    public static function url(string $url): string
    {
        $url = self::clip($url, 1000);
        $url = preg_replace('#(//)[^/\s]+@#', '$1••••@', $url) ?? self::UNREADABLE;
        $pathLength = strcspn($url, '?#');
        $query = preg_replace_callback('/([?&#])([^=&#\s]*)(=?)([^&#]*)/', static function (array $matches): string {
            [, $separator, $rawName, $equals, $rawValue] = $matches;
            $name = urldecode($rawName);
            $value = urldecode($equals === '' ? $rawName : $rawValue);
            // A value can be a whole address (redirect_to) with secrets of its own.
            if ($equals !== '' && (self::sensitive($name) || self::ambiguousSecret($name, $value))
                || self::redact($value) !== $value) {
                return $separator . ($equals === '' ? '' : $rawName . '=') . '••••';
            }
            return $matches[0];
        }, substr($url, $pathLength)) ?? self::UNREADABLE;

        return self::clip(self::text(substr($url, 0, $pathLength)) . $query, 1000);
    }

    /** Whether a field, option or hook name says that it carries a secret. */
    public static function isSensitiveName(string $name): bool
    {
        return self::sensitive($name);
    }

    private static function dump(mixed $value, string $key, int $depth, int $maxDepth, int $maxKeys, int $maxString, bool $expandRestParams): mixed
    {
        if (self::sensitive($key) || self::ambiguousSecret($key, $value)) {
            return '••••••••';
        }
        if ($depth > $maxDepth) {
            return '[depth limited]';
        }

        if (is_array($value)) {
            $count = count($value);
            if ($count > $maxKeys) {
                $keys = [];
                $n = 0;
                foreach ($value as $childKey => $_) {
                    if ($n++ >= $maxKeys) {
                        break;
                    }
                    $label = (string) $childKey;
                    $keys[] = self::clip($label, 40);
                }
                return [
                    '__type' => 'array',
                    'count' => $count,
                    'keys' => $keys,
                ];
            }

            $out = [];
            $n = 0;
            foreach ($value as $childKey => $childValue) {
                if ($n++ >= $maxKeys) {
                    $out['…'] = '[truncated]';
                    break;
                }
                $out[(string) $childKey] = self::dump($childValue, (string) $childKey, $depth + 1, $maxDepth, $maxKeys, $maxString, $expandRestParams);
            }
            return $out;
        }
        if (is_object($value)) {
            return self::object($value, $depth, $maxDepth, $maxKeys, $maxString, $expandRestParams);
        }
        if (is_resource($value)) {
            return '[resource]';
        }
        if ($value === null || is_bool($value) || is_int($value) || is_float($value)) {
            return $value;
        }

        $text = self::clip((string) $value, max($maxString * 4, 400));
        if (self::urlKey($key)) {
            return self::url($text);
        }

        return self::clip(self::text($text), $maxString);
    }

    private static function object(object $value, int $depth, int $maxDepth, int $maxKeys, int $maxString, bool $expandRestParams): array|string
    {
        $class = $value::class;
        if ($class === 'WP_REST_Request' && method_exists($value, 'get_route')) {
            try {
                $out = [
                    '__class' => $class,
                    'route' => (string) $value->get_route(),
                    'method' => method_exists($value, 'get_method') ? (string) $value->get_method() : '',
                ];
                if ($expandRestParams && method_exists($value, 'get_params')) {
                    $out['params'] = self::dump($value->get_params(), 'params', $depth + 1, $maxDepth, $maxKeys, $maxString, false);
                }
                return $out;
            } catch (Throwable) {
            }
        }
        if ($class === 'WP_Post') {
            return ['__class' => $class, 'ID' => (int) ($value->ID ?? 0), 'post_type' => (string) ($value->post_type ?? '')];
        }
        if (str_contains($class, 'WC_Order') && method_exists($value, 'get_id')) {
            try {
                return ['__class' => $class, 'id' => (int) $value->get_id()];
            } catch (Throwable) {
            }
        }

        return ['__class' => $class];
    }

    private static function ambiguousSecret(string $key, mixed $value): bool
    {
        return is_string($value)
            && strlen($value) >= self::AMBIGUOUS_MIN_LENGTH
            && in_array(strtolower($key), self::AMBIGUOUS, true);
    }

    private static function sensitive(string $key): bool
    {
        return self::classifyKey($key)[0];
    }

    private static function urlKey(string $key): bool
    {
        return self::classifyKey($key)[1];
    }

    /**
     * The same few keys are checked over and over, so remember the answers. The
     * cache is bounded because keys can come from request data.
     *
     * @return array{bool,bool}
     */
    private static function classifyKey(string $key): array
    {
        if (isset(self::$keyCache[$key])) {
            return self::$keyCache[$key];
        }

        $result = [self::isSensitiveKey($key), self::isUrlKey($key)];
        if (strlen($key) <= self::KEY_CACHE_MAX_LENGTH) {
            if (count(self::$keyCache) >= self::KEY_CACHE_SIZE) {
                self::$keyCache = [];
            }
            self::$keyCache[$key] = $result;
        }

        return $result;
    }

    private static function isSensitiveKey(string $key): bool
    {
        // login[password] and login.password name the same thing as login_password.
        $key = str_replace(['-', ' ', '[', ']', '.'], '_', $key);
        $key = preg_replace('/(?<=[a-z0-9])(?=[A-Z])/', '_', $key) ?? $key;
        $key = '_' . strtolower($key) . '_';
        // WordPress names its new-password fields pass1 and pass2.
        $parts = array_map(static fn(string $part): string => rtrim($part, '0123456789'), explode('_', $key));

        foreach (self::SENSITIVE as $needle) {
            if (in_array($needle, $parts, true) || in_array($needle . 's', $parts, true)) {
                return true;
            }
            // Short names only count as whole words: "pin" is not in "is_pinned".
            if (strlen($needle) >= 5 && (str_contains($key, '_' . $needle) || str_contains($key, $needle . '_'))) {
                return true;
            }
        }

        return false;
    }

    private static function isUrlKey(string $key): bool
    {
        $key = str_replace(['-', ' '], '_', $key);
        $key = preg_replace('/(?<=[a-z0-9])(?=[A-Z])/', '_', $key) ?? $key;
        $key = strtolower($key);

        return in_array($key, self::URL_KEYS, true)
            || str_contains($key, 'referer')
            || str_ends_with($key, '_url')
            || str_ends_with($key, '_uri');
    }

    private static function clip(string $value, int $max): string
    {
        if ($max < 1 || strlen($value) <= $max) {
            return $value;
        }

        $cut = function_exists('mb_strcut') ? (string) mb_strcut($value, 0, $max, 'UTF-8') : substr($value, 0, $max);
        return $cut . '…';
    }
}
