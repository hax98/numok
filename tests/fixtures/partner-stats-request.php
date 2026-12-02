<?php
declare(strict_types=1);
// Runs PartnerStatsController::show() in an isolated process with an in-memory Database stub.
// argv[1] is a base64 JSON request {method, key, codes, env}. Prints {status, body, session, queries}.
namespace Numok\Database {
    final class FakeStatement {
        public function __construct(private array $rows) {}
        public function fetchAll(): array { return $this->rows; }
    }
    final class Database {
        public static array $queries = [];
        public static function query(string $sql, array $params = []): FakeStatement {
            if (substr_count($sql, '?') !== count($params)) throw new \RuntimeException('Placeholder mismatch');
            foreach ($params as $param) if (!is_int($param) && !is_string($param)) throw new \RuntimeException('Unexpected parameter');
            self::$queries[] = $sql;
            $has = static fn(string $needle): bool => str_contains($sql, $needle);
            if ($has('FROM partner_programs WHERE tracking_code IN')) {
                $rows = [];
                foreach ($params as $code) {
                    if (strcasecmp($code, 'ALPHA') === 0) $rows[] = ['tracking_code' => 'ALPHA', 'partner_program_id' => 1];
                    if (strcasecmp($code, 'beta_2') === 0) $rows[] = ['tracking_code' => 'BETA_2', 'partner_program_id' => 2];
                }
                return new FakeStatement($rows);
            }
            if ($has('FROM creator_tracking_aliases')) {
                return new FakeStatement(in_array('OLD-ALPHA', $params, true) ? [['tracking_code' => 'OLD-ALPHA', 'partner_program_id' => 1]] : []);
            }
            if ($has('FROM partner_programs pp JOIN partners')) return new FakeStatement([
                ['id' => 1, 'tracking_code' => 'ALPHA', 'program_status' => 'active', 'partner_status' => 'active', 'joined_at' => 1767225600, 'email' => 'never@example.invalid'],
                ['id' => 2, 'tracking_code' => 'BETA_2', 'program_status' => 'inactive', 'partner_status' => 'suspended', 'joined_at' => 1767312000],
            ]);
            if ($has('COUNT(*) AS total')) return new FakeStatement([['partner_program_id' => 1, 'total' => 9, 'recent' => '4']]);
            if ($has('day_number')) return new FakeStatement([
                ['partner_program_id' => 1, 'day_number' => intdiv(time(), 86400), 'clicks' => 3],
                ['partner_program_id' => 1, 'day_number' => intdiv(time(), 86400) - 2, 'clicks' => 1],
            ]);
            if ($has('AS customers')) return new FakeStatement([['partner_program_id' => 1, 'conversions' => '2', 'customers' => 1, 'first_at' => 1767398400, 'last_at' => 1767484800]]);
            if ($has('AS commission')) return new FakeStatement([['partner_program_id' => 1, 'currency' => 'usd', 'amount' => '58.00', 'commission' => '11.60', 'pending' => '5.80', 'payable' => '0.00', 'paid' => '5.80', 'rejected' => '0.00']]);
            throw new \RuntimeException('Unexpected database operation in isolated test.');
        }
    }
}
namespace {
    require dirname(__DIR__) . '/bootstrap.php';
    $request = json_decode(base64_decode($argv[1] ?? '', true) ?: '{}', true, 16, JSON_THROW_ON_ERROR);
    $_SERVER['REQUEST_METHOD'] = $request['method'] ?? 'GET';
    if (array_key_exists('key', $request)) $_SERVER['HTTP_X_GROWTH_READ_KEY'] = $request['key'];
    if (array_key_exists('codes', $request)) $_GET['codes'] = $request['codes'];
    if (array_key_exists('env', $request) && $request['env'] !== null) putenv('GROWTH_PARTNER_READ_KEY=' . $request['env']);
    else putenv('GROWTH_PARTNER_READ_KEY');
    ob_start();
    register_shutdown_function(static function (): void {
        $body = ob_get_clean();
        echo json_encode(['status' => http_response_code(), 'body' => $body, 'session' => session_status(), 'queries' => count(\Numok\Database\Database::$queries)]);
    });
    (new \Numok\Controllers\PartnerStatsController())->show();
}
