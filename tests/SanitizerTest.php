<?php

declare(strict_types=1);

namespace Hensh\WpAwareErrors\Tests;

use Hensh\WpAwareErrors\Sanitizer;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use stdClass;

final class SanitizerTest extends TestCase
{
    public function testRedactsSensitiveKeysAndKeepsSafeOnes(): void
    {
        $value = [
            'user' => 'admin',
            'password' => 'hunter2',
            'nested' => [
                'accessToken' => 'abc',
                'apiKey' => 'key',
                'clientSecret' => 'secret',
                'privateKey' => 'private',
                'x-wp-nonce' => 'nonce',
                'compass' => 'north',
                'author' => 'Ada',
            ],
        ];

        $out = Sanitizer::value('payload', $value);

        self::assertSame('admin', $out['user']);
        self::assertSame('••••••••', $out['password']);
        self::assertSame('••••••••', $out['nested']['accessToken']);
        self::assertSame('••••••••', $out['nested']['apiKey']);
        self::assertSame('••••••••', $out['nested']['clientSecret']);
        self::assertSame('••••••••', $out['nested']['privateKey']);
        self::assertSame('••••••••', $out['nested']['x-wp-nonce']);
        self::assertSame('north', $out['nested']['compass']);
        self::assertSame('Ada', $out['nested']['author']);
    }

    public function testRedactsPluralSecretKeys(): void
    {
        self::assertSame('••••••••', Sanitizer::value('passwords', 'x'));
        self::assertSame('••••••••', Sanitizer::value('access_tokens', 'x'));
        self::assertSame('••••••••', Sanitizer::value('nonces', 'x'));
    }

    public function testRedactsUrlsWithoutLosingSafeParameters(): void
    {
        $url = 'https://user:pass@example.test/path?token=abc&foo=bar&_wpnonce=xyz#frag';

        self::assertSame(
            'https://••••@example.test/path?token=••••&foo=bar&_wpnonce=••••#frag',
            Sanitizer::url($url)
        );
        self::assertSame(
            'https://••••@example.test/path?token=••••&foo=bar&_wpnonce=••••#frag',
            Sanitizer::value('uri', $url)
        );
    }

    public function testRedactsSecretsInFreeFormTextAndSql(): void
    {
        $text = 'Login failed password=hunter2 token: abc Bearer sk_live_123';
        $redacted = Sanitizer::text($text);

        self::assertStringNotContainsString('hunter2', $redacted);
        self::assertStringNotContainsString('sk_live_123', $redacted);
        self::assertStringContainsString('password=••••', $redacted);
        self::assertStringContainsString('token: ••••', $redacted);
        self::assertStringContainsString('Bearer ••••', $redacted);

        $sql = Sanitizer::sql("SELECT * FROM wp_users WHERE user_pass = 'secret'");
        self::assertStringNotContainsString('secret', $sql);
        self::assertStringContainsString('user_pass', $sql);
    }

    public function testCapsStringsAndStructuredDepth(): void
    {
        $long = str_repeat('a', 700);
        $out = Sanitizer::value('message', $long);
        self::assertIsString($out);
        self::assertLessThanOrEqual(503, strlen($out));
        self::assertStringEndsWith('…', $out);

        $nested = Sanitizer::argument(['one' => ['two' => ['three' => 'value']]]);
        self::assertSame('[depth limited]', $nested['one']['two']);
    }

    public function testReducesLargeArraysToASummary(): void
    {
        $value = [];
        for ($i = 0; $i < 40; $i++) {
            $value['key' . $i] = 'value' . $i;
        }

        $out = Sanitizer::value('query', $value);
        self::assertSame('array', $out['__type']);
        self::assertSame(40, $out['count']);
        self::assertCount(30, $out['keys']);
        self::assertSame('key0', $out['keys'][0]);
    }

    public function testObjectsExposeNoPropertiesExceptKnownWordPressTypes(): void
    {
        self::assertSame(['__class' => stdClass::class], Sanitizer::value('object', new stdClass()));
    }

    public function testRestParamsAreDepthLimited(): void
    {
        $out = Sanitizer::restParams([
            'id' => 12,
            'filters' => ['status' => ['draft', 'publish']],
    ]);

        self::assertSame(12, $out['id']);
        self::assertSame('[depth limited]', $out['filters']['status']);
    }

    public function testRepeatedKeysAreClassifiedConsistently(): void
    {
        // Enough distinct keys to overflow the classification cache, plus a very long one.
        $long = str_repeat('x', 5000) . '_password';
        for ($pass = 0; $pass < 2; $pass++) {
            for ($i = 0; $i < 600; $i++) {
                self::assertSame('v', Sanitizer::value('field' . $i, 'v'));
            }
            self::assertSame('••••••••', Sanitizer::value('user_pass', 'v'));
            self::assertSame('••••••••', Sanitizer::value($long, 'v'));
            self::assertSame('/?q=1&token=••••', Sanitizer::value('uri', '/?q=1&token=abc'));
            self::assertSame('v', Sanitizer::value('123', 'v'));
        }
    }

    /** @return iterable<string,array{string,string}> */
    public static function secretsInText(): iterable
    {
        yield 'authorization header with scheme' => ['HTTP 401. Authorization: Bearer eyJTOPSECRET123', 'eyJTOPSECRET123'];
        yield 'basic authorization header' => ['authorization: Basic dXNlcjpwYXNz', 'dXNlcjpwYXNz'];
        yield 'credentials in a URL' => ['cURL error for https://apiuser:apipass99@api.example.test/v1', 'apipass99'];
        yield 'token-only URL credentials' => ['clone https://oauthtokenvalue@git.example.test/x.git failed', 'oauthtokenvalue'];
        yield 'database DSN' => ['cannot connect to mysql://root:dbpass77@db/wp', 'dbpass77'];
        yield 'WooCommerce consumer key' => ['GET /wc/v3?consumer_key=ck_live_SECRETCK failed', 'SECRETCK'];
        yield 'OAuth code in a URL' => ['GET https://x.test/cb?code=OAUTHCODE77 failed', 'OAUTHCODE77'];
        yield 'password reset key in a URL' => ['at /wp-login.php?action=rp&key=RESETKEY123&login=admin', 'RESETKEY123'];
        yield 'escaped JSON' => ['body: {\\"password\\":\\"hunter2\\"}', 'hunter2'];
        yield 'var_export output' => ["array ( 'password' => 'hunter2' )", 'hunter2'];
        yield 'print_r output' => ['Array ( [password] => hunter2 )', 'hunter2'];
        yield 'print_r value with spaces' => ['Array ( [smtp_password] => my long secret [user] => x )', 'long secret'];
        yield 'JSON web token' => ['bad jwt eyJhbGciOiJIUzI1NiJ9.eyJzdWIiOiIxIn0.c2lnbmF0dXJl', 'eyJzdWIiOiIxIn0'];
        yield 'GitHub token' => ['git said ghp_abcdefghijklmnopqrstuvwxyz0123456789', 'ghp_abcdefghij'];
        yield 'AWS access key' => ['denied for AKIAIOSFODNN7EXAMPLE', 'AKIAIOSFODNN7EXAMPLE'];
        yield 'private key block' => ["key -----BEGIN RSA PRIVATE KEY-----\nMIIEowIBAAKC\n-----END RSA PRIVATE KEY-----", 'MIIEowIBAAKC'];
        yield 'password hash in an UPDATE' => ["UPDATE wp_users SET user_pass = '\$P\$Bhash456' WHERE ID = 1", 'Bhash456'];
        yield 'session lookup' => ["SELECT umeta_id FROM wp_usermeta WHERE meta_key = 'session_tokens' AND meta_value = 'SESSIONVALUE'", 'SESSIONVALUE'];
        yield 'apostrophe before a query' => ["Table 'wp.x' doesn't exist for query INSERT INTO `x` (`name`, `api_secret`) VALUES ('crm', 'Zx9kQ2mLr7')", 'Zx9kQ2mLr7'];
        yield 'apostrophe in an SQL comment' => ["SELECT id FROM t /* don't cache */ WHERE api_token IN ('Zx9kQ2mLr7')", 'Zx9kQ2mLr7'];
        yield 'fragment quoted by an SQL syntax error' => ["error in your SQL syntax near 'Zx9kQ2mLr7'', 'x')' at line 1 for query INSERT INTO t (secret) VALUES ('Zx9kQ2mLr7'', 'x')", 'Zx9kQ2mLr7'];
        yield 'secret column in a DELETE' => ["DELETE FROM `wp_api_tokens` WHERE `token` = 'Zx9kQ2mLr7'", 'Zx9kQ2mLr7'];
        yield 'secret_key in JSON' => ['{"secret_key":"abc123secret"}', 'abc123secret'];
        yield 'AUTH_KEY assignment' => ["AUTH_KEY = 'abc 123 secret'", '123 secret'];
        yield 'session id' => ['session_id=abc123secret', 'abc123secret'];
        yield 'signed URL' => ['PUT https://b.example.test/x?X-Amz-Signature=abc123secret failed', 'abc123secret'];
        yield 'define() call' => ["define('DB_PASSWORD', 'abc123secret');", 'abc123secret'];
        yield 'hash in a URL password' => ['redis://:pa#ssw0rd@127.0.0.1', 'ssw0rd'];
        yield 'at sign in a URL password' => ['redis://:p@ssw0rd@127.0.0.1', 'ssw0rd'];
        yield 'escaped quote in a JSON password' => ['{"password":"ab\\"cd ef secret"}', 'ef secret'];
        yield 'password cut off before its closing quote' => ['{"password":"ab cd ef secret', 'ef secret'];
        yield 'second cookie in a header' => ['Cookie: PHPSESSID=abc; wordpress_logged_in_x=admin%7Csecret', 'admin%7Csecret'];
        yield 'login cookie on its own' => ['got wordpress_logged_in_0123456789abcdef0123456789abcdef=admin%7Csecret', 'admin%7Csecret'];
        yield 'numbered password field' => ['pass1=Zx9kQ2mLr7', 'Zx9kQ2mLr7'];
        yield 'unnamed random token' => ['Gateway rejected Zq7LmT2xVb9RkP4wNc6HsY8d for this shop', 'Zq7LmT2xVb9RkP4wNc6HsY8d'];
        yield 'unnamed URL-safe token' => ['Gateway rejected q7Lm-T2xVb9R_kP4wNc6HsY8dJf3Ga for this shop', 'kP4wNc6HsY8dJf3Ga'];
        yield 'unnamed hexadecimal key' => ['Mail service refused 9f86d081884c7d659a2feaa0c55ad015', '9f86d081884c7d659a2feaa0c55ad015'];
        yield 'unnamed key with a prefix' => ['Mail service refused key-3ax6xnjp29jd6fds4gc373sgvjxteol0', '3ax6xnjp29jd6fds4gc373sgvjxteol0'];
        yield 'token in a URL path' => ['GET https://api.example.test/hook/Zq7LmT2xVb9RkP4wNc6HsY8d failed', 'Zq7LmT2xVb9RkP4wNc6HsY8d'];
        yield 'chat webhook address' => ['POST https://hooks.slack.com/services/TABCDEFGH/BABCDEFGH/abcdefghijklmnop failed', 'abcdefghijklmnop'];
        yield 'WordPress application password' => ['Rejected for ada: abcd EFGH 1234 ijkl MNOP 6789', 'ijkl MNOP'];
        yield 'WordPress password hash' => ['Unexpected value $P$BabcdefghijklmnopqrstuvwxyzABCD', 'ijklmnopqrstuvwxyz'];
        yield 'bcrypt password hash' => ['Unexpected value $wp$2y$10$abcdefghijklmnopqrstuuABCDEFGHIJKLMNOPQRSTUVWXYZabcde', 'ijklmnopqrstuuABCDEF'];
        yield 'lower-case bearer token' => ['sent Bearer abcdefghijklmnopqrst', 'abcdefghijklmnopqrst'];
        yield 'password hash in an INSERT' => ["query INSERT INTO `wp_users` (`user_login`, `user_pass`) VALUES ('ada', '\$P\$Bhash123')", 'Bhash123'];
    }

    #[DataProvider('secretsInText')]
    public function testSecretsNeverSurviveInFreeFormText(string $text, string $secret): void
    {
        self::assertStringContainsString($secret, $text);
        self::assertStringNotContainsString($secret, Sanitizer::text($text));
    }

    #[DataProvider('secretsInText')]
    public function testTheStandaloneDropInRedactsTheSameSecrets(string $text, string $secret): void
    {
        self::assertStringNotContainsString($secret, DropIn::redact($text));
    }

    public function testOrdinaryErrorTextStaysReadable(): void
    {
        foreach ([
            'Call to undefined function wc_get_product()',
            'Class "WP_Aware_Demo_Missing_Gateway" not found',
            'Failed opening required \'/srv/app/missing.php\' (include_path=\'.:/usr/share/php\')',
            'GET https://example.test/shop?page=2&code=404&orderby=price failed',
            "SELECT * FROM wp_posts WHERE post_status = 'publish'",
            'Could not update plugin "shop": invalid token "x"',
            'Please select a file: "photo.png" has no password set',
            'Call to undefined method Auth::login()',
            'WP_Session::get(): Argument #1 ($key) must be of type string',
            'Basic settings could not be loaded',
            'WooCommerce Basic Shipping 1.2 needs an update',
            'Mapping failed for spin: 4, compass: north, bypass: yes',
            'Could not set cookie: headers already sent',
            "Can't delete the file 'photo.png' from the library",
            'Class "ComposerAutoloaderInitf50f68a1b1718fa72ae5280d13fae953" not found',
            'Unable to write /srv/cache/twig/9f86d081884c7d659a2feaa0c55ad015.php',
            'Could not save _transient_feed_9f86d081884c7d659a2feaa0c55ad015',
            'Class "Version20260101120000CreateCustomerOrdersTable" not found',
            'Class "Lyrics3Timestamp2Seconds" not found',
            'Order 6f1c1b0e-52a7-4c5e-9a55-0d6f3c1f7a11 was not found',
            'Read Top-10-WordPress-Plugins-2026-Edition-3 before you update',
            'When they come back they will also need more time',
        ] as $text) {
            self::assertSame($text, Sanitizer::text($text));
            self::assertSame($text, DropIn::redact($text));
        }
    }

    public function testRedactsResetKeysAndOauthCodesInRequestUrlsAndData(): void
    {
        self::assertSame(
            '/wp-login.php?action=rp&key=••••&login=admin',
            Sanitizer::value('uri', '/wp-login.php?action=rp&key=RESETKEY123&login=admin')
        );

        $query = Sanitizer::value('query', ['key' => 'wc_order_AbC123', 'code' => 'OAUTHCODE77', 'consumer_key' => 'x', 'page' => '2']);
        self::assertSame(['key' => '••••••••', 'code' => '••••••••', 'consumer_key' => '••••••••', 'page' => '2'], $query);

        // Short or numeric values under these everyday names are not secrets.
        self::assertSame(['code' => 404, 'key' => 'name'], Sanitizer::value('query', ['code' => 404, 'key' => 'name']));
    }

    public function testAuthorFieldsAreNotMistakenForAuthSecrets(): void
    {
        self::assertSame(7, Sanitizer::value('post_author', 7));
        self::assertSame('Ada', Sanitizer::value('comment_author', 'Ada'));
        self::assertSame('••••••••', Sanitizer::value('x_auth_header', 'v'));
        self::assertSame('••••••••', Sanitizer::value('authorization', 'v'));
    }

    public function testSqlHidesEveryLiteralWhenAQueryTouchesASecretColumn(): void
    {
        $sql = Sanitizer::sql("UPDATE wp_users SET user_activation_key = '1700:\$P\$Bxyz' WHERE user_login = 'ada'");
        self::assertStringNotContainsString('Bxyz', $sql);
        self::assertStringContainsString('user_activation_key', $sql);

        // Clipping can cut a literal in half; the visible half must not leak.
        $long = Sanitizer::sql("INSERT INTO wp_users (user_pass) VALUES ('" . str_repeat('LEAK', 2000) . "')");
        self::assertStringNotContainsString('LEAK', $long);

        self::assertSame("SELECT ID FROM wp_posts WHERE post_status = 'draft'", Sanitizer::sql("SELECT ID FROM wp_posts WHERE post_status = 'draft'"));
    }

    public function testTheDropInCarriesTheSamePatterns(): void
    {
        $ours = (new \ReflectionClass(Sanitizer::class))->getConstants();
        $dropIn = (new \ReflectionClass(DropIn::handler()))->getConstants();

        foreach (['SECRET_NAME', 'SECRET_VALUE', 'FILE_EXTENSION', 'SECRET_PATTERNS', 'SQL_QUERY', 'SQL_SECRET_COLUMN', 'SQL_ERROR_FRAGMENT', 'SQL_LITERALS', 'UNREADABLE'] as $name) {
            self::assertSame($ours[$name], $dropIn[$name] ?? null, $name);
        }
    }

    public function testRedactsWordPressPasswordFieldsAndNestedNames(): void
    {
        foreach (['pass1', 'pass2', 'pass1-text', 'rp_key', 'login[password]', 'my_encryption_key', 'dbPassword', 'mypassword'] as $name) {
            self::assertSame('••••••••', Sanitizer::value($name, 'Zx9kQ2mLr7'), $name);
        }
        foreach (['is_pinned', 'bypass_cache', 'post_author', 'pinterest', 'passenger_count', 'authority'] as $name) {
            self::assertSame('visible', Sanitizer::value($name, 'visible'), $name);
        }
    }

    public function testUrlsHideNestedEncodedAndUnnamedSecrets(): void
    {
        foreach ([
            '/?login[password]=Zx9kQ2mLr7',
            '/?login%5Bpassword%5D=Zx9kQ2mLr7',
            '/?redirect_to=https%3A%2F%2Fexample.test%2F%3Ftoken%3DZx9kQ2mLr7',
            '/?x=ghp_abcdefghijklmnopqrstuvwxyZx9kQ2mLr7',
            '/?state=eyJhbGciOiJIUzI1NiJ9.eyJzdWIiOiIxIn0.Zx9kQ2mLr7',
        ] as $url) {
            self::assertStringNotContainsString('Zx9kQ2mLr7', Sanitizer::url($url), $url);
        }
        self::assertSame('/shop/?page=2&s=red%20shoes', Sanitizer::url('/shop/?page=2&s=red%20shoes'));
    }

    /** One bad byte would blank the message in Ignition and stop WordPress saving the history. */
    public function testReplacesInvalidUtf8(): void
    {
        $message = Sanitizer::value('message', "Import failed at row caf\xE9 9");

        self::assertStringStartsWith('Import failed at row caf', $message);
        self::assertStringEndsWith(' 9', $message);
        self::assertNotFalse(json_encode($message));
        self::assertSame('Grüße 日本', Sanitizer::text('Grüße 日本'));
    }
}
