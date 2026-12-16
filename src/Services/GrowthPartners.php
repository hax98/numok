<?php
declare(strict_types=1);
namespace Numok\Services;

// What each partner published and said lives in Repostit Growth (agents and this portal's
// admin write it there). This portal reads it with the same GROWTH_PARTNER_READ_KEY that
// Repostit uses to read /internal/partner-stats, and adds the numbers it owns: clicks,
// paying customers and commission. Pure helpers below the HTTP calls are unit tested.
final class GrowthPartners {
    public const MAX_KEYS = 100;
    public const TIMEOUT = 8;
    public const STATUSES = ['published' => 'Published', 'listed' => 'Listed', 'promised' => 'Promised', 'nothing_yet' => 'Nothing yet'];
    public const LINK_LABELS = [
        'partner_link' => 'Partner link',
        'old_link' => 'Old link',
        'repostit_link' => 'No partner code',
        'none' => 'No Repostit link',
    ];

    private static function key(): ?string {
        $key = getenv('GROWTH_PARTNER_READ_KEY');
        return is_string($key) && strlen($key) >= PartnerStats::MIN_KEY_LENGTH ? $key : null;
    }

    private static function request(string $method, string $path, ?array $body = null): array {
        $key = self::key();
        if ($key === null) return ['ok' => false, 'reason' => 'GROWTH_PARTNER_READ_KEY is not set on this portal'];
        $headers = ['X-Growth-Read-Key: ' . $key, 'Accept: application/json'];
        $http = ['method' => $method, 'timeout' => self::TIMEOUT, 'ignore_errors' => true, 'follow_location' => 0];
        if ($body !== null) {
            $headers[] = 'Content-Type: application/json';
            $http['content'] = json_encode($body, JSON_THROW_ON_ERROR);
        }
        $http['header'] = implode("\r\n", $headers);
        $context = stream_context_create(['http' => $http, 'ssl' => ['verify_peer' => true, 'verify_peer_name' => true]]);
        $raw = @file_get_contents(PortalEnvironment::functionUrl('growthApi') . $path, false, $context);
        $status = 0;
        foreach ($http_response_header ?? [] as $line) if (preg_match('#^HTTP/\S+\s+(\d{3})#', $line, $m)) $status = (int) $m[1];
        $data = json_decode($raw ?: '', true);
        if ($status >= 200 && $status < 300 && is_array($data)) return ['ok' => true, 'data' => $data];
        $reason = is_array($data) && isset($data['error']) && is_string($data['error']) ? $data['error'] : ($status ? "Growth answered $status" : 'Growth did not answer');
        return ['ok' => false, 'reason' => substr($reason, 0, 200), 'status' => $status];
    }

    /** Overview for these codes and emails, merged across batches of 100. */
    public static function overview(array $codes, array $emails): array {
        $codes = array_values(array_unique(array_filter($codes, fn($code) => is_string($code) && preg_match(PartnerStats::CODE_PATTERN, $code))));
        $emails = array_values(array_unique(array_filter(array_map(fn($e) => strtolower(trim((string) $e)), $emails), fn($e) => filter_var($e, FILTER_VALIDATE_EMAIL))));
        $result = ['available' => true, 'reason' => null, 'partners' => [], 'signupsByCode' => [], 'freeAccessByEmail' => []];
        $batches = max((int) ceil(count($codes) / self::MAX_KEYS), (int) ceil(count($emails) / self::MAX_KEYS));
        for ($i = 0; $i < $batches; $i++) {
            $query = http_build_query(array_filter([
                'codes' => implode(',', array_slice($codes, $i * self::MAX_KEYS, self::MAX_KEYS)),
                'emails' => implode(',', array_slice($emails, $i * self::MAX_KEYS, self::MAX_KEYS)),
            ]));
            $answer = self::request('GET', '/partners/overview?' . $query);
            if (!$answer['ok']) return ['available' => false, 'reason' => $answer['reason'], 'partners' => [], 'signupsByCode' => [], 'freeAccessByEmail' => []];
            foreach ($answer['data']['partners'] ?? [] as $partner) if (is_array($partner)) $result['partners'][$partner['prospectId'] ?? count($result['partners'])] = $partner;
            foreach ($answer['data']['signupsByCode'] ?? [] as $code => $counts) if (is_array($counts)) $result['signupsByCode'][(string) $code] = $counts;
            foreach ($answer['data']['freeAccessByEmail'] ?? [] as $email => $access) if (is_array($access)) $result['freeAccessByEmail'][strtolower((string) $email)] = $access;
        }
        $result['partners'] = array_values($result['partners']);
        return $result;
    }

    /** Logs a published piece, a listing or a message for one partner. */
    public static function logActivity(array $partner, array $activity): array {
        return self::request('POST', '/partners/activity', ['partner' => $partner, 'activity' => $activity]);
    }

    /** The form fields an admin sent, as a Growth activity. Throws \InvalidArgumentException. */
    public static function activityFromForm(array $post): array {
        $kind = (string) ($post['kind'] ?? '');
        $date = trim((string) ($post['date'] ?? ''));
        $occurredAt = null;
        if ($date !== '') {
            $parsed = \DateTimeImmutable::createFromFormat('!Y-m-d', $date, new \DateTimeZone('UTC'));
            if (!$parsed) throw new \InvalidArgumentException('Use a date like 2026-12-08.');
            $occurredAt = $parsed->setTime(12, 0)->format('Y-m-d\TH:i:s\Z');
        }
        $text = trim((string) ($post['text'] ?? ''));
        if ($kind === 'content' || $kind === 'listing') {
            $url = trim((string) ($post['url'] ?? ''));
            $parts = parse_url($url);
            if (!filter_var($url, FILTER_VALIDATE_URL) || !in_array($parts['scheme'] ?? '', ['http', 'https'], true)) throw new \InvalidArgumentException('Paste the full link, starting with https://');
            $formats = ['blog_post', 'long_video', 'short', 'post', 'newsletter', 'community_post', 'other'];
            $format = (string) ($post['format'] ?? '');
            return array_filter([
                'kind' => $kind, 'url' => $url, 'format' => $kind === 'content' && in_array($format, $formats, true) ? $format : null,
                'occurredAt' => $occurredAt, 'text' => $text !== '' ? mb_substr($text, 0, 1000) : null,
                'idempotencyKey' => 'k' . substr(hash('sha256', $kind . '|' . $url), 0, 40),
            ], fn($v) => $v !== null);
        }
        if ($kind === 'message') {
            $from = (string) ($post['from'] ?? '');
            if (!in_array($from, ['us', 'partner'], true)) throw new \InvalidArgumentException('Say who wrote the message.');
            if ($text === '') throw new \InvalidArgumentException('Write what the message said.');
            $platforms = ['email', 'instagram', 'tiktok', 'youtube', 'linkedin', 'x', 'facebook', 'whatsapp', 'skool', 'other'];
            $platform = (string) ($post['platform'] ?? 'email');
            return array_filter([
                'kind' => 'message', 'from' => $from, 'platform' => in_array($platform, $platforms, true) ? $platform : 'other',
                'text' => mb_substr($text, 0, 1000), 'occurredAt' => $occurredAt,
            ], fn($v) => $v !== null);
        }
        throw new \InvalidArgumentException('Choose what to log.');
    }

    private static function money(array $stats): array {
        $usd = $stats['conversions']['byCurrency']['usd'] ?? null;
        if (is_object($stats['conversions']['byCurrency'] ?? null)) $usd = null;
        return ['revenue' => (float) ($usd['amount'] ?? 0), 'commission' => (float) ($usd['commission'] ?? 0)];
    }

    /**
     * One row per portal partner.
     * @param array $partners        portal partner rows [id, company_name, contact_name, email, status, created_at]
     * @param array $codesByPartner  partner id => list of tracking codes
     * @param array $stats           /internal/partner-stats shape: code => entry
     * @param array $overview        self::overview() result
     */
    public static function rows(array $partners, array $codesByPartner, array $stats, array $overview): array {
        $byCode = $byEmail = [];
        foreach ($overview['partners'] ?? [] as $growth) {
            foreach ($growth['matchedCodes'] ?? [] as $code) $byCode[(string) $code] = $growth;
            if (!empty($growth['partnerCode'])) $byCode[(string) $growth['partnerCode']] ??= $growth;
            foreach ($growth['matchedEmails'] ?? [] as $email) $byEmail[strtolower((string) $email)] = $growth;
        }
        $rows = [];
        foreach ($partners as $partner) {
            $id = (int) $partner['id'];
            $codes = $codesByPartner[$id] ?? [];
            $growth = null;
            foreach ($codes as $code) if (isset($byCode[$code])) { $growth = $byCode[$code]; break; }
            $growth ??= $byEmail[strtolower((string) $partner['email'])] ?? null;
            $clicks = 0; $customers = 0; $revenue = 0.0; $commission = 0.0; $tracked = false;
            foreach ($codes as $code) {
                $entry = $stats[$code] ?? null;
                if (!is_array($entry) || empty($entry['found'])) continue;
                $tracked = true;
                $clicks += (int) ($entry['clicks']['total'] ?? 0);
                $customers += (int) ($entry['conversions']['customers'] ?? 0);
                $money = self::money($entry);
                $revenue += $money['revenue'];
                $commission += $money['commission'];
            }
            $signups = 0; $qualified = 0;
            foreach (array_unique(array_merge($codes, $growth && !empty($growth['partnerCode']) ? [$growth['partnerCode']] : [])) as $code) {
                $signups += (int) ($overview['signupsByCode'][$code]['signups'] ?? 0);
                $qualified += (int) ($overview['signupsByCode'][$code]['qualified'] ?? 0);
            }
            $content = is_array($growth['content'] ?? null) ? $growth['content'] : [];
            $links = array_values(array_unique(array_filter(array_map(fn($c) => $c['check']['linkKind'] ?? null, $content))));
            // Good link first, then what needs fixing.
            usort($links, fn($a, $b) => array_search($a, array_keys(self::LINK_LABELS), true) <=> array_search($b, array_keys(self::LINK_LABELS), true));
            $free = self::freeAccess($growth['freeAccess'] ?? null, $overview['freeAccessByEmail'][strtolower((string) $partner['email'])] ?? null, !empty($overview['available']));
            $rows[] = [
                'id' => $id,
                'freeAccess' => $free,
                'name' => self::displayName($partner),
                'contact' => (string) ($partner['contact_name'] ?? ''),
                'email' => (string) $partner['email'],
                'portalStatus' => (string) ($partner['status'] ?? ''),
                'joinedAt' => $partner['created_at'] ?? null,
                'codes' => $codes,
                'inGrowth' => $growth !== null,
                'growthUrl' => $growth['url'] ?? null,
                'status' => $growth['status'] ?? 'nothing_yet',
                'content' => $content,
                'published' => count(array_filter($content, fn($c) => ($c['kind'] ?? '') === 'content')),
                'listings' => count(array_filter($content, fn($c) => ($c['kind'] ?? '') === 'listing')),
                'latestAt' => $content[0]['publishedAt'] ?? null,
                'linkKinds' => $links,
                'conversation' => is_array($growth['conversation'] ?? null) ? $growth['conversation'] : [],
                'waitingOnUs' => (bool) ($growth['waitingOnUs'] ?? false),
                'waitingDays' => $growth['waitingDays'] ?? null,
                'lastContactAt' => $growth['lastContactAt'] ?? null,
                'nextStep' => $growth['nextStep'] ?? null,
                'tracked' => $tracked,
                'clicks' => $clicks,
                'signups' => $signups,
                'qualified' => $qualified,
                'paying' => $customers,
                'revenue' => round($revenue, 2),
                'commission' => round($commission, 2),
            ];
        }
        // Who needs a reply first (newest message on top), then by what they did, then by what it brought.
        $order = ['published' => 0, 'listed' => 1, 'promised' => 2, 'nothing_yet' => 3];
        usort($rows, fn($a, $b) => [$b['waitingOnUs'], $a['waitingOnUs'] ? (int) $a['waitingDays'] : 0, $order[$a['status']] ?? 9, -$a['paying'], -$a['signups'], -$a['clicks'], strtolower($a['name'])]
            <=> [$a['waitingOnUs'], $b['waitingOnUs'] ? (int) $b['waitingDays'] : 0, $order[$b['status']] ?? 9, -$b['paying'], -$b['signups'], -$b['clicks'], strtolower($b['name'])]);
        return $rows;
    }

    const FREE_RANK = ['active' => 5, 'scheduled' => 4, 'expired' => 3, 'revoked' => 2, 'invalid' => 1, 'none' => 0];

    /**
     * The partner's free Influencer year on Repostit: the strongest of the grant
     * made for their Growth prospect and the one on the account with their email.
     * Null when Growth could not be read.
     */
    public static function freeAccess(?array $byProspect, ?array $byEmail, bool $available): ?array {
        if (!$available) return null;
        $best = null;
        foreach ([$byEmail, $byProspect] as $candidate) {
            if (!is_array($candidate) || !isset(self::FREE_RANK[$candidate['state'] ?? ''])) continue;
            if ($best === null || self::FREE_RANK[$candidate['state']] > self::FREE_RANK[$best['state']]) $best = $candidate;
        }
        return $best ?? ['account' => false, 'state' => 'none', 'source' => null, 'endsAt' => null, 'daysLeft' => null];
    }

    /** ['Active', '112 days left'], ['No account', ''] … */
    public static function freeLabel(?array $free): array {
        if ($free === null) return ['—', ''];
        $ends = !empty($free['endsAt']) ? self::day($free['endsAt'], time()) : '';
        return match ($free['state'] ?? 'none') {
            'active' => ['Active', (int) $free['daysLeft'] === 1 ? '1 day left' : ((int) $free['daysLeft']) . ' days left'],
            'scheduled' => ['Starts later', $ends ? "Until $ends" : ''],
            'expired' => ['Ended', $ends],
            'revoked' => ['Revoked', ''],
            'invalid' => ['Check grant', ''],
            default => [!empty($free['account']) ? 'Not given' : 'No account', !empty($free['account']) ? '' : 'Not signed up with this email'],
        };
    }

    /** The company, unless it is only an email; then the person. */
    public static function displayName(array $partner): string {
        $company = trim((string) ($partner['company_name'] ?? ''));
        $contact = trim((string) ($partner['contact_name'] ?? ''));
        if ($company !== '' && !str_contains($company, '@')) return $company;
        return $contact !== '' ? $contact : ($company !== '' ? $company : (string) $partner['email']);
    }

    /** "Waiting today", "Waiting 7 days". */
    public static function waiting(?int $days): string {
        if ($days === null) return 'Waiting on you';
        return $days <= 0 ? 'Waiting on you · today' : 'Waiting on you · ' . $days . ($days === 1 ? ' day' : ' days');
    }

    public static function totals(array $rows): array {
        $count = fn(string $status) => count(array_filter($rows, fn($r) => $r['status'] === $status));
        return [
            'partners' => count($rows),
            'published' => $count('published'),
            'listed' => $count('listed'),
            'promised' => $count('promised'),
            'nothing_yet' => $count('nothing_yet'),
            'pieces' => array_sum(array_column($rows, 'published')),
            'clicks' => array_sum(array_column($rows, 'clicks')),
            'signups' => array_sum(array_column($rows, 'signups')),
            'paying' => array_sum(array_column($rows, 'paying')),
            'commission' => round(array_sum(array_column($rows, 'commission')), 2),
            'freeActive' => count(array_filter($rows, fn($r) => ($r['freeAccess']['state'] ?? '') === 'active')),
            'waiting' => array_values(array_filter($rows, fn($r) => $r['waitingOnUs'])),
            'badLinks' => array_values(array_filter($rows, fn($r) => array_intersect($r['linkKinds'], ['old_link', 'repostit_link', 'none']))),
        ];
    }

    /** "8 Dec", "today", or "—". */
    public static function day(?string $iso, int $now): string {
        if (!$iso) return '—';
        $ts = strtotime($iso);
        if ($ts === false) return '—';
        if (gmdate('Y-m-d', $ts) === gmdate('Y-m-d', $now)) return 'today';
        return gmdate(gmdate('Y', $ts) === gmdate('Y', $now) ? 'j M' : 'j M Y', $ts);
    }
}
