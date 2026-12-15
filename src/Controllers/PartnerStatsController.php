<?php
declare(strict_types=1);
namespace Numok\Controllers;
use Numok\Services\{PartnerStats,PartnerStatsQuery,PortalSecurity};

// GET /internal/partner-stats?codes=A,B — read-only aggregate stats for the Repostit admin
// growth dashboard. Dispatched from public/index.php before the portal session starts,
// so it never sends a session cookie or writes a session row.
final class PartnerStatsController extends Controller {
    public function show(): void {
        if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'GET') { header('Allow: GET'); PortalSecurity::json(['error' => 'GET required'], 405); }
        $auth = PartnerStats::authorize(getenv('GROWTH_PARTNER_READ_KEY'), $_SERVER['HTTP_X_GROWTH_READ_KEY'] ?? null);
        if ($auth === 'not_configured') PortalSecurity::json(['error' => 'Not configured'], 503);
        if ($auth !== 'ok') PortalSecurity::json(['error' => 'Unauthorized'], 401);
        try { $codes = PartnerStats::parseCodes($_GET['codes'] ?? null); }
        catch (\InvalidArgumentException $e) { PortalSecurity::json(['error' => $e->getMessage()], 400); return; }
        PortalSecurity::json(PartnerStatsQuery::forCodes($codes, time()));
    }
}
