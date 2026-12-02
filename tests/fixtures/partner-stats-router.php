<?php
declare(strict_types=1);
// Runs the real public/index.php entry point in an isolated process. A temporary copy of
// index.php gets stub vendor/autoload.php and config/config.php next to it; Database and
// PortalSessionHandler are in-memory stubs. argv[1] is a base64 JSON request {uri, key}.
// Prints {status, body, session, handler, error}.
namespace Numok\Database {
    final class FakeStatement {
        public function fetchAll(): array { return []; }
        public function fetch(): array|false { return false; }
    }
    final class Database {
        public static int $queries = 0;
        public static function query(string $sql, array $params = []): FakeStatement { self::$queries++; return new FakeStatement(); }
    }
}
namespace Numok\Services {
    // Any construction means the request reached the portal session setup.
    final class PortalSessionHandler {
        public static bool $constructed = false;
        public function __construct() { self::$constructed = true; throw new \RuntimeException('session handler constructed'); }
    }
}
namespace {
    $repo = dirname(__DIR__, 2);
    require $repo . '/tests/bootstrap.php';
    $request = json_decode(base64_decode($argv[1] ?? '', true) ?: '{}', true, 16, JSON_THROW_ON_ERROR);
    $root = sys_get_temp_dir() . '/numok-router-' . getmypid() . '-' . bin2hex(random_bytes(4));
    foreach (['public', 'vendor', 'config'] as $dir) mkdir($root . '/' . $dir, 0700, true);
    copy($repo . '/public/index.php', $root . '/public/index.php');
    file_put_contents($root . '/vendor/autoload.php', "<?php\n");
    file_put_contents($root . '/config/config.php', "<?php\n");
    $_SERVER['REQUEST_METHOD'] = 'GET';
    $_SERVER['REQUEST_URI'] = $request['uri'];
    $_SERVER['HTTP_X_GROWTH_READ_KEY'] = $request['key'];
    putenv('GROWTH_PARTNER_READ_KEY=' . $request['key']);
    parse_str((string) parse_url($request['uri'], PHP_URL_QUERY), $_GET);
    $error = null;
    set_exception_handler(static function (\Throwable $e) use (&$error): void { $error = $e->getMessage(); });
    ob_start();
    register_shutdown_function(static function () use ($root, &$error): void {
        $body = ob_get_clean();
        foreach (['public/index.php', 'vendor/autoload.php', 'config/config.php', 'public', 'vendor', 'config', ''] as $item) {
            $path = rtrim($root . '/' . $item, '/');
            is_dir($path) ? @rmdir($path) : @unlink($path);
        }
        echo json_encode(['status' => http_response_code(), 'body' => $body, 'session' => session_status(),
            'handler' => \Numok\Services\PortalSessionHandler::$constructed, 'error' => $error]);
    });
    require $root . '/public/index.php';
}
