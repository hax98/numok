<?php
declare(strict_types=1);
namespace Numok\Services;

// Pure helpers for the internal, read-only partner statistics endpoint used by the
// Repostit admin growth dashboard. No database access here so it can be unit tested.
// The response never carries emails, names, customer keys, IPs, user agents or payment ids.
final class PartnerStats {
    public const MAX_CODES = 100;
    public const MIN_KEY_LENGTH = 32;
    public const BY_DAY_WINDOW = 120;
    public const RECENT_DAYS = 30;
    public const CODE_PATTERN = '/^[A-Za-z0-9][A-Za-z0-9_-]{2,49}$/D';

    /** 'not_configured' | 'unauthorized' | 'ok'. */
    public static function authorize(mixed $configured, mixed $provided): string {
        $expected = is_string($configured) ? $configured : '';
        if (strlen($expected) < self::MIN_KEY_LENGTH) return 'not_configured';
        if (!is_string($provided) || $provided === '' || !hash_equals($expected, $provided)) return 'unauthorized';
        return 'ok';
    }

    /** @return list<string> unique codes in request order. Throws \InvalidArgumentException. */
    public static function parseCodes(mixed $raw): array {
        if (!is_string($raw) || trim($raw) === '') throw new \InvalidArgumentException('codes is required');
        if (strlen($raw) > self::MAX_CODES * 60) throw new \InvalidArgumentException('Too many codes (max ' . self::MAX_CODES . ')');
        $codes = [];
        foreach (explode(',', $raw) as $part) {
            $code = trim($part);
            if (!preg_match(self::CODE_PATTERN, $code)) throw new \InvalidArgumentException('Invalid code');
            $codes[$code] = true;
        }
        if (count($codes) > self::MAX_CODES) throw new \InvalidArgumentException('Too many codes (max ' . self::MAX_CODES . ')');
        return array_map('strval', array_keys($codes));
    }

    public static function iso(mixed $epoch): ?string {
        if ($epoch === null || $epoch === '' || !is_numeric($epoch)) return null;
        return gmdate('Y-m-d\TH:i:s\Z', (int) $epoch);
    }

    /** First UTC day (epoch seconds) included in clicks.byDay. */
    public static function byDayStart(int $now): int {
        return (intdiv($now, 86400) - (self::BY_DAY_WINDOW - 1)) * 86400;
    }

    public static function recentStart(int $now): int {
        return $now - self::RECENT_DAYS * 86400;
    }

    /**
     * Shapes database rows into the response. Code matching is exact and case-sensitive,
     * like Repostit's referral attribution: the SQL IN uses the case-insensitive collation,
     * so rows whose spelling differs from the requested code are dropped here and that code
     * is reported as found=false. Direct tracking codes win over aliases.
     *
     * @param list<string> $requested    codes exactly as sent
     * @param array $directRows          [{tracking_code, partner_program_id}]
     * @param array $aliasRows           [{tracking_code, partner_program_id}]
     * @param array $programRows         [{id, tracking_code, program_status, partner_status, joined_at(epoch)}]
     * @param array $clickTotalRows      [{partner_program_id, total, recent}]
     * @param array $clickDayRows        [{partner_program_id, day_number(epoch/86400), clicks}]
     * @param array $conversionRows      [{partner_program_id, conversions, customers, first_at, last_at}]
     * @param array $currencyRows        [{partner_program_id, currency, amount, commission, pending, payable, paid, rejected}]
     */
    public static function build(array $requested, array $directRows, array $aliasRows, array $programRows,
        array $clickTotalRows, array $clickDayRows, array $conversionRows, array $currencyRows, int $now): array {
        $map = [];
        foreach ($aliasRows as $row) $map[(string) $row['tracking_code']] = (int) $row['partner_program_id'];
        foreach ($directRows as $row) $map[(string) $row['tracking_code']] = (int) $row['partner_program_id'];
        $programs = [];
        foreach ($programRows as $row) $programs[(int) $row['id']] = $row;
        $totals = [];
        foreach ($clickTotalRows as $row) $totals[(int) $row['partner_program_id']] = $row;
        $days = [];
        foreach ($clickDayRows as $row) {
            $clicks = (int) $row['clicks'];
            if ($clicks <= 0) continue;
            $days[(int) $row['partner_program_id']][(int) $row['day_number']] = $clicks;
        }
        $conversions = [];
        foreach ($conversionRows as $row) $conversions[(int) $row['partner_program_id']] = $row;
        $currencies = [];
        foreach ($currencyRows as $row) {
            $currency = strtolower(trim((string) ($row['currency'] ?? '')));
            if ($currency === '') $currency = 'usd';
            $bucket = &$currencies[(int) $row['partner_program_id']][$currency];
            $bucket ??= ['amount' => 0.0, 'commission' => 0.0, 'pending' => 0.0, 'payable' => 0.0, 'paid' => 0.0, 'rejected' => 0.0];
            foreach (array_keys($bucket) as $field) $bucket[$field] += (float) ($row[$field] ?? 0);
            unset($bucket);
        }
        $firstDay = intdiv(self::byDayStart($now), 86400);
        $partners = [];
        foreach ($requested as $code) {
            $id = $map[$code] ?? null;
            $program = $id !== null ? ($programs[$id] ?? null) : null;
            if ($program === null) { $partners[$code] = ['found' => false]; continue; }
            $byDay = [];
            $programDays = $days[$id] ?? [];
            ksort($programDays);
            foreach ($programDays as $day => $clicks) {
                if ($day < $firstDay) continue;
                $byDay[] = ['day' => gmdate('Y-m-d', $day * 86400), 'clicks' => $clicks];
            }
            $byCurrency = [];
            $programCurrencies = $currencies[$id] ?? [];
            ksort($programCurrencies);
            foreach ($programCurrencies as $currency => $sums) {
                $byCurrency[$currency] = array_map(static fn(float $v): float => round($v, 2), $sums);
            }
            $conversion = $conversions[$id] ?? [];
            $partners[$code] = [
                'found' => true,
                'trackingCode' => (string) $program['tracking_code'],
                'programStatus' => ((string) $program['program_status'] === 'active') ? 'active' : 'inactive',
                'partnerStatus' => (string) ($program['partner_status'] ?? ''),
                'joinedAt' => self::iso($program['joined_at'] ?? null),
                'clicks' => [
                    'total' => (int) ($totals[$id]['total'] ?? 0),
                    'last30Days' => (int) ($totals[$id]['recent'] ?? 0),
                    'byDay' => $byDay,
                ],
                'conversions' => [
                    'count' => (int) ($conversion['conversions'] ?? 0),
                    'customers' => (int) ($conversion['customers'] ?? 0),
                    'firstAt' => self::iso($conversion['first_at'] ?? null),
                    'lastAt' => self::iso($conversion['last_at'] ?? null),
                    'byCurrency' => $byCurrency ?: new \stdClass(),
                ],
            ];
        }
        return ['generatedAt' => self::iso($now), 'partners' => (object) $partners];
    }

    /** SQL fragment with one placeholder per value. */
    public static function placeholders(int $count): string {
        if ($count < 1) throw new \InvalidArgumentException('At least one value is required');
        return implode(',', array_fill(0, $count, '?'));
    }
}
