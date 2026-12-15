<?php
declare(strict_types=1);
namespace Numok\Services;
use Numok\Database\Database;

// Database side of the partner statistics: clicks, conversions and commission per
// tracking code. Shared by /internal/partner-stats and the admin Partners page.
final class PartnerStatsQuery {
    /** @param list<string> $codes validated tracking codes */
    public static function forCodes(array $codes, int $now): array {
        if (!$codes) return ['generatedAt' => PartnerStats::iso($now), 'partners' => new \stdClass()];
        $in = PartnerStats::placeholders(count($codes));
        $direct = Database::query("SELECT tracking_code, id AS partner_program_id FROM partner_programs WHERE tracking_code IN ($in)", $codes)->fetchAll();
        $aliases = Database::query("SELECT tracking_code, partner_program_id FROM creator_tracking_aliases WHERE tracking_code IN ($in)", $codes)->fetchAll();
        $ids = array_values(array_unique(array_map('intval', array_merge(array_column($direct, 'partner_program_id'), array_column($aliases, 'partner_program_id')))));
        $programs = $totals = $days = $conversions = $currencies = [];
        if ($ids) {
            $ip = PartnerStats::placeholders(count($ids));
            $programs = Database::query("SELECT pp.id, pp.tracking_code, pp.status AS program_status, p.status AS partner_status, UNIX_TIMESTAMP(pp.created_at) AS joined_at FROM partner_programs pp JOIN partners p ON p.id=pp.partner_id WHERE pp.id IN ($ip)", $ids)->fetchAll();
            $totals = Database::query("SELECT partner_program_id, COUNT(*) AS total, COALESCE(SUM(UNIX_TIMESTAMP(created_at) >= ?),0) AS recent FROM clicks WHERE partner_program_id IN ($ip) GROUP BY partner_program_id", array_merge([PartnerStats::recentStart($now)], $ids))->fetchAll();
            $days = Database::query("SELECT partner_program_id, FLOOR(UNIX_TIMESTAMP(created_at)/86400) AS day_number, COUNT(*) AS clicks FROM clicks WHERE partner_program_id IN ($ip) AND UNIX_TIMESTAMP(created_at) >= ? GROUP BY partner_program_id, day_number", array_merge($ids, [PartnerStats::byDayStart($now)]))->fetchAll();
            $counted = "status<>'rejected' AND amount>0";
            $conversions = Database::query("SELECT partner_program_id, COALESCE(SUM($counted),0) AS conversions, COUNT(DISTINCT CASE WHEN $counted THEN ".CreatorHub::subscriberSql()." END) AS customers, MIN(CASE WHEN $counted THEN UNIX_TIMESTAMP(created_at) END) AS first_at, MAX(CASE WHEN $counted THEN UNIX_TIMESTAMP(created_at) END) AS last_at FROM conversions WHERE partner_program_id IN ($ip) GROUP BY partner_program_id", $ids)->fetchAll();
            $currencies = Database::query("SELECT partner_program_id, LOWER(currency) AS currency, COALESCE(SUM(CASE WHEN $counted THEN amount ELSE 0 END),0) AS amount, COALESCE(SUM(CASE WHEN status<>'rejected' THEN commission_amount ELSE 0 END),0) AS commission, COALESCE(SUM(CASE WHEN status='pending' THEN commission_amount ELSE 0 END),0) AS pending, COALESCE(SUM(CASE WHEN status='payable' THEN commission_amount ELSE 0 END),0) AS payable, COALESCE(SUM(CASE WHEN status='paid' THEN commission_amount ELSE 0 END),0) AS paid, COALESCE(SUM(CASE WHEN status='rejected' THEN commission_amount ELSE 0 END),0) AS rejected FROM conversions WHERE partner_program_id IN ($ip) GROUP BY partner_program_id, LOWER(currency)", $ids)->fetchAll();
        }
        return PartnerStats::build($codes, $direct, $aliases, $programs, $totals, $days, $conversions, $currencies, $now);
    }
}
