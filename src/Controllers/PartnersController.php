<?php

namespace Numok\Controllers;

use Numok\Database\Database;
use Numok\Middleware\AuthMiddleware;
use Numok\Services\{GrowthPartners, PartnerStats, PartnerStatsQuery, PortalEnvironment, PortalSecurity};

class PartnersController extends Controller
{
    public function __construct()
    {
        AuthMiddleware::handle();
    }

    public function index(): void
    {
        $data = $this->overviewFor(null);
        $filter = (string) ($_GET['status'] ?? '');
        $rows = isset(GrowthPartners::STATUSES[$filter])
            ? array_values(array_filter($data['rows'], fn($row) => $row['status'] === $filter))
            : $data['rows'];
        $settings = $this->getSettings();
        $this->view('partners/index', [
            'title' => 'Partners - ' . ($settings['custom_app_name'] ?? 'Repostit Partners'),
            'rows' => $rows,
            'totals' => GrowthPartners::totals($data['rows']),
            'growth' => $data['growth'],
            'filter' => isset(GrowthPartners::STATUSES[$filter]) ? $filter : '',
            'now' => time(),
        ]);
    }

    public function show(int $id): void
    {
        $data = $this->overviewFor($id);
        $row = $data['rows'][0] ?? null;
        if (!$row) {
            $_SESSION['error'] = 'Partner not found';
            header('Location: /admin/partners');
            exit;
        }
        $programs = Database::query(
            "SELECT pp.tracking_code, pp.status, p.name AS program_name, p.commission_type, p.commission_value
             FROM partner_programs pp JOIN programs p ON pp.program_id = p.id WHERE pp.partner_id = ? ORDER BY p.name",
            [$id]
        )->fetchAll();
        $settings = $this->getSettings();
        $this->view('partners/show', [
            'title' => $row['name'] . ' - ' . ($settings['custom_app_name'] ?? 'Repostit Partners'),
            'row' => $row,
            'programs' => $programs,
            'growth' => $data['growth'],
            'shareBase' => PortalEnvironment::shareBaseUrl(),
            'now' => time(),
        ]);
    }

    /** Admin logs what a partner published or said; it is stored in Repostit Growth. */
    public function logActivity(int $id): void
    {
        PortalSecurity::requirePost();
        $back = '/admin/partners/' . $id;
        $data = $this->overviewFor($id);
        $row = $data['rows'][0] ?? null;
        if (!$row) {
            $_SESSION['error'] = 'Partner not found';
            header('Location: /admin/partners');
            exit;
        }
        try {
            $activity = GrowthPartners::activityFromForm($_POST);
        } catch (\InvalidArgumentException $e) {
            $_SESSION['error'] = $e->getMessage();
            header('Location: ' . $back);
            exit;
        }
        $url = trim((string) ($_POST['partner_url'] ?? '')) ?: ($row['growthUrl'] ?? '');
        if (!$row['inGrowth'] && !filter_var($url, FILTER_VALIDATE_URL)) {
            $_SESSION['error'] = "Add the partner's site or main profile link, so Growth can file them.";
            header('Location: ' . $back);
            exit;
        }
        $answer = GrowthPartners::logActivity(array_filter([
            'email' => $row['email'],
            'name' => $row['name'],
            'url' => $url ?: null,
            'codes' => $row['codes'],
            'type' => in_array($_POST['partner_type'] ?? '', ['blog', 'directory', 'youtube_creator', 'instagram', 'tiktok', 'newsletter', 'other'], true) ? $_POST['partner_type'] : 'other',
        ], fn($v) => $v !== null && $v !== []), $activity);
        if (!$answer['ok']) {
            $_SESSION['error'] = 'Not saved: ' . $answer['reason'];
        } else {
            $check = $answer['data']['check'] ?? null;
            $link = is_array($check) ? (GrowthPartners::LINK_LABELS[$check['linkKind'] ?? ''] ?? null) : null;
            $_SESSION['success'] = ($answer['data']['duplicate'] ?? false) ? 'Already logged.'
                : ($link ? "Saved. Link check: $link." : 'Saved.');
        }
        header('Location: ' . $back);
        exit;
    }

    /** Portal partners (all, or one) joined with their own numbers and their Growth record. */
    private function overviewFor(?int $id): array
    {
        $partners = Database::query(
            "SELECT id, email, company_name, contact_name, status, created_at FROM partners"
            . ($id !== null ? " WHERE id = ?" : "") . " ORDER BY created_at DESC",
            $id !== null ? [$id] : []
        )->fetchAll();
        $codesByPartner = [];
        $direct = Database::query("SELECT partner_id, tracking_code FROM partner_programs"
            . ($id !== null ? " WHERE partner_id = ?" : ""), $id !== null ? [$id] : [])->fetchAll();
        foreach ($direct as $r) $codesByPartner[(int) $r['partner_id']][] = (string) $r['tracking_code'];
        $aliases = Database::query("SELECT pp.partner_id, a.tracking_code FROM creator_tracking_aliases a JOIN partner_programs pp ON pp.id = a.partner_program_id"
            . ($id !== null ? " WHERE pp.partner_id = ?" : ""), $id !== null ? [$id] : [])->fetchAll();
        foreach ($aliases as $r) $codesByPartner[(int) $r['partner_id']][] = (string) $r['tracking_code'];
        $codes = [];
        foreach ($codesByPartner as $pid => $list) {
            $codesByPartner[$pid] = array_values(array_unique(array_filter($list, fn($c) => preg_match(PartnerStats::CODE_PATTERN, $c))));
            $codes = array_merge($codes, $codesByPartner[$pid]);
        }
        $codes = array_values(array_unique($codes));
        $stats = [];
        foreach (array_chunk($codes, PartnerStats::MAX_CODES) as $chunk) {
            $built = json_decode(json_encode(PartnerStatsQuery::forCodes($chunk, time())), true);
            $stats += $built['partners'] ?? [];
        }
        $growth = GrowthPartners::overview($codes, array_column($partners, 'email'));
        return ['rows' => GrowthPartners::rows($partners, $codesByPartner, $stats, $growth), 'growth' => $growth];
    }

    public function create(): void
    {
        $settings = $this->getSettings();
        $this->view('partners/create', [
            'title' => 'Create Partner - ' . ($settings['custom_app_name'] ?? 'Repostit Partners')
        ]);
    }

    public function store(): void
    {
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            header('Location: /admin/partners');
            exit;
        }

        // Validate email
        $email = filter_var($_POST['email'] ?? '', FILTER_VALIDATE_EMAIL);
        if (!$email) {
            $_SESSION['error'] = 'Valid email address is required';
            header('Location: /admin/partners/create');
            exit;
        }

        // Check if email already exists
        $existing = Database::query(
            "SELECT id FROM partners WHERE email = ?",
            [$email]
        )->fetch();

        if ($existing) {
            $_SESSION['error'] = 'A partner with this email already exists';
            header('Location: /admin/partners/create');
            exit;
        }

        $data = [
            'email' => $email,
            'company_name' => $_POST['company_name'] ?? '',
            'contact_name' => $_POST['contact_name'] ?? '',
            'payment_email' => $_POST['payment_email'] ?? $email,
            'status' => 'pending',
            'password' => password_hash($_POST['password'] ?? bin2hex(random_bytes(8)), PASSWORD_DEFAULT)
        ];

        try {
            Database::insert('partners', $data);

            // Send welcome email
            $emailService = new \Numok\Services\EmailService();
            $emailService->sendWelcomeEmail($email, $_POST['contact_name'] ?? '');

            $_SESSION['success'] = 'Partner created successfully.';
        } catch (\Exception $e) {
            $_SESSION['error'] = 'Failed to create partner. Please try again.';
        }

        header('Location: /admin/partners');
        exit;
    }

    public function edit(int $id): void
    {
        $partner = Database::query(
            "SELECT * FROM partners WHERE id = ? LIMIT 1",
            [$id]
        )->fetch();

        if (!$partner) {
            $_SESSION['error'] = 'Partner not found';
            header('Location: /admin/partners');
            exit;
        }

        // Get partner's programs
        $programs = Database::query(
            "SELECT pp.*, p.name as program_name, p.commission_type, p.commission_value
             FROM partner_programs pp
             JOIN programs p ON pp.program_id = p.id
             WHERE pp.partner_id = ?
             ORDER BY p.name",
            [$id]
        )->fetchAll();

        // Get available programs (not yet assigned)
        $availablePrograms = Database::query(
            "SELECT p.* 
             FROM programs p 
             WHERE p.status = 'active'
             AND p.id NOT IN (
                 SELECT program_id 
                 FROM partner_programs 
                 WHERE partner_id = ?
             )
             ORDER BY p.name",
            [$id]
        )->fetchAll();

        $settings = $this->getSettings();
        $this->view('partners/edit', [
            'title' => 'Edit Partner - ' . ($settings['custom_app_name'] ?? 'Repostit Partners'),
            'partner' => $partner,
            'programs' => $programs,
            'availablePrograms' => $availablePrograms
        ]);
    }

    public function update(int $id): void
    {
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            header('Location: /admin/partners');
            exit;
        }

        // Check if partner exists
        $partner = Database::query(
            "SELECT id FROM partners WHERE id = ? LIMIT 1",
            [$id]
        )->fetch();

        if (!$partner) {
            $_SESSION['error'] = 'Partner not found';
            header('Location: /admin/partners');
            exit;
        }

        $data = [
            'payment_email' => $_POST['payment_email'] ?? '',
            'status' => $_POST['status'] ?? 'pending'
        ];

        if (!empty($_POST['company_name'])) {
            $data['company_name'] = $_POST['company_name'] ?? '';
        }

        if (!empty($_POST['contact_name'])) {
            $data['contact_name'] = $_POST['contact_name'] ?? '';
        }

        try {
            Database::update('partners', $data, 'id = ?', [$id]);
            $_SESSION['success'] = 'Partner updated successfully.';
        } catch (\Exception $e) {
            $_SESSION['error'] = 'Failed to update partner. Please try again.';
        }

        header('Location: /admin/partners');
        exit;
    }

    public function delete(int $id): void
    {
        try {
            Database::query(
                "DELETE FROM partners WHERE id = ?",
                [$id]
            );
            $_SESSION['success'] = 'Partner deleted successfully.';
        } catch (\Exception $e) {
            $_SESSION['error'] = 'Failed to delete partner. Please try again.';
        }

        header('Location: /admin/partners');
        exit;
    }

    public function assignProgram(int $id): void
    {
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            header('Location: /admin/partners/' . $id . '/edit');
            exit;
        }

        $programId = $_POST['program_id'] ?? 0;

        // Validate program exists
        $program = Database::query(
            "SELECT id FROM programs WHERE id = ? AND status = 'active'",
            [$programId]
        )->fetch();

        if (!$program) {
            $_SESSION['error'] = 'Invalid program selected';
            header('Location: /admin/partners/' . $id . '/edit');
            exit;
        }

        // Generate unique tracking code
        $trackingCode = bin2hex(random_bytes(8));

        try {
            Database::insert('partner_programs', [
                'partner_id' => $id,
                'program_id' => $programId,
                'tracking_code' => $trackingCode,
                'status' => 'active'
            ]);
            $_SESSION['success'] = 'Program assigned successfully.';
        } catch (\Exception $e) {
            $_SESSION['error'] = 'Failed to assign program. Please try again.';
        }

        header('Location: /admin/partners/' . $id . '/edit');
        exit;
    }
}