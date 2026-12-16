<?php
use Numok\Services\GrowthPartners as G;
$e = static fn($v): string => htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8');
$money = static fn(float $v): string => '$' . number_format($v, 2);
require __DIR__ . '/_style.php';
$linkClass = ['partner_link' => 'pv-ok', 'old_link' => 'pv-warn', 'repostit_link' => 'pv-bad', 'none' => 'pv-bad'];
?>
<div class="pv">
    <div class="pv-head">
        <div style="display:flex;flex-direction:column;gap:8px">
            <h1>Partners</h1>
            <p class="pv-lead">What each partner published, whether the link on it counts, and what it brought in.</p>
        </div>
        <div class="pv-actions">
            <a class="pv-btn primary" href="/admin/partners/create">Invite partner</a>
        </div>
    </div>

    <?php if (isset($_SESSION['success'])): ?><div class="pv-alert ok" role="status"><?= $e($_SESSION['success']) ?></div><?php unset($_SESSION['success']); endif; ?>
    <?php if (isset($_SESSION['error'])): ?><div class="pv-alert err" role="alert"><?= $e($_SESSION['error']) ?></div><?php unset($_SESSION['error']); endif; ?>
    <?php if (!$growth['available']): ?>
        <div class="pv-alert err" role="alert">Published content and conversations could not be loaded from Repostit Growth (<?= $e($growth['reason']) ?>). Clicks and commission below are still this portal's own.</div>
    <?php endif; ?>

    <section class="pv-cards" aria-label="Totals">
        <div class="pv-card"><span class="k">Partners</span><span class="v"><?= $totals['partners'] ?></span></div>
        <div class="pv-card"><span class="k">Published content</span><span class="v"><?= $totals['published'] ?></span><span class="s"><?= $totals['pieces'] ?> piece<?= $totals['pieces'] === 1 ? '' : 's' ?></span></div>
        <div class="pv-card"><span class="k">Listed us</span><span class="v"><?= $totals['listed'] ?></span><span class="s">Directories and deal pages</span></div>
        <div class="pv-card"><span class="k">Visits</span><span class="v"><?= number_format($totals['clicks']) ?></span><span class="s">Through partner links</span></div>
        <div class="pv-card"><span class="k">Signups</span><span class="v"><?= $totals['signups'] ?></span></div>
        <div class="pv-card"><span class="k">Free year active</span><span class="v"><?= $totals['freeActive'] ?></span><span class="s">Partners using Influencer for free</span></div>
        <div class="pv-card"><span class="k">Paying customers</span><span class="v"><?= $totals['paying'] ?></span><span class="s"><?= $money($totals['commission']) ?> commission</span></div>
    </section>

    <?php if ($totals['waiting'] || $totals['badLinks']): ?>
    <section class="pv-split" aria-label="Needs you">
        <?php if ($totals['waiting']): ?>
        <div class="pv-card">
            <h2>Waiting on your reply · <?= count($totals['waiting']) ?></h2>
            <ul class="pv-list">
                <?php foreach ($totals['waiting'] as $w): $said = null; foreach ($w['conversation'] as $c) { if ($c['from'] === 'partner') { $said = $c; break; } } ?>
                <li><a class="rp-link" href="/admin/partners/<?= (int) $w['id'] ?>"><?= $e($w['name']) ?></a><?= $said && $said['text'] ? ': ' . $e(mb_strimwidth($said['text'], 0, 90, '…')) : '' ?> <span class="pv-muted">· <?= $e(G::day($said['at'] ?? null, $now)) ?></span></li>
                <?php endforeach; ?>
            </ul>
        </div>
        <?php endif; ?>
        <?php if ($totals['badLinks']): ?>
        <div class="pv-card">
            <h2>Links that don't count · <?= count($totals['badLinks']) ?></h2>
            <ul class="pv-list">
                <?php foreach ($totals['badLinks'] as $b): $kinds = array_intersect($b['linkKinds'], ['old_link', 'repostit_link', 'none']); ?>
                <li><a class="rp-link" href="/admin/partners/<?= (int) $b['id'] ?>"><?= $e($b['name']) ?></a> <span class="pv-muted">· <?= $e(implode(', ', array_map(fn($k) => G::LINK_LABELS[$k], $kinds))) ?></span></li>
                <?php endforeach; ?>
            </ul>
        </div>
        <?php endif; ?>
    </section>
    <?php endif; ?>

    <section style="display:flex;flex-direction:column;gap:16px" aria-label="Partner list">
        <nav class="pv-chips" aria-label="Filter by status">
            <a class="pv-chip<?= $filter === '' ? ' on' : '' ?>" href="/admin/partners" data-filter="" aria-current="<?= $filter === '' ? 'true' : 'false' ?>">All <?= $totals['partners'] ?></a>
            <?php foreach (G::STATUSES as $key => $label): ?>
            <a class="pv-chip<?= $filter === $key ? ' on' : '' ?>" href="/admin/partners?status=<?= $e($key) ?>" data-filter="<?= $e($key) ?>" aria-current="<?= $filter === $key ? 'true' : 'false' ?>"><?= $e($label) ?> <?= $totals[$key] ?></a>
            <?php endforeach; ?>
        </nav>
        <?php if (!$rows): ?>
            <p class="pv-muted">No partners here yet.</p>
        <?php else: ?>
        <div class="pv-scroll">
            <table class="pv-table">
                <thead>
                    <tr>
                        <th scope="col" style="width:15%">Partner</th>
                        <th scope="col" style="width:9%">Status</th>
                        <th scope="col" style="width:13%">Content</th>
                        <th scope="col" style="width:10%">Link</th>
                        <th scope="col" style="width:9%">Free year</th>
                        <th scope="col" class="n" style="width:6%">Visits</th>
                        <th scope="col" class="n" style="width:7%">Signups</th>
                        <th scope="col" class="n" style="width:6%">Paying</th>
                        <th scope="col" style="width:14%">Last contact</th>
                        <th scope="col" style="width:11%">Next step</th>
                    </tr>
                </thead>
                <tbody>
                <?php foreach ($rows as $r): ?>
                    <tr data-status="<?= $e($r['status']) ?>"<?= $filter !== '' && $r['status'] !== $filter ? ' hidden' : '' ?>>
                        <th scope="row" style="font-weight:500"><a href="/admin/partners/<?= (int) $r['id'] ?>"><?= $e($r['name']) ?></a><span class="pv-sub"><?= $e($r['contact'] && $r['contact'] !== $r['name'] ? $r['contact'] : $r['email']) ?></span></th>
                        <td><span class="pv-pill <?= $e($r['status']) ?>"><?= $e(G::STATUSES[$r['status']] ?? 'Nothing yet') ?></span></td>
                        <td>
                            <?php if ($r['content']): ?>
                                <?= $r['published'] ? $r['published'] . ' piece' . ($r['published'] > 1 ? 's' : '') : '' ?><?= $r['published'] && $r['listings'] ? ', ' : '' ?><?= $r['listings'] ? $r['listings'] . ' listing' . ($r['listings'] > 1 ? 's' : '') : '' ?>
                                <span class="pv-sub">Latest <?= $e(G::day($r['latestAt'], $now)) ?></span>
                            <?php else: ?><span class="pv-muted">—</span><?php endif; ?>
                        </td>
                        <td>
                            <?php if ($r['linkKinds']): foreach ($r['linkKinds'] as $k): ?>
                                <span class="<?= $linkClass[$k] ?? 'pv-muted' ?>" style="display:block;font-weight:500"><?= $e(G::LINK_LABELS[$k] ?? $k) ?></span>
                            <?php endforeach; elseif ($r['content']): ?><span class="pv-muted">Not checked</span><?php else: ?><span class="pv-muted">—</span><?php endif; ?>
                        </td>
                        <?php [$freeState, $freeNote] = G::freeLabel($r['freeAccess']); ?>
                        <td><span class="pv-free <?= $e($r['freeAccess']['state'] ?? 'unknown') ?>"><?= $e($freeState) ?></span><?= $freeNote && in_array($r['freeAccess']['state'] ?? '', ['active', 'expired', 'scheduled'], true) ? '<span class="pv-sub">' . $e($freeNote) . '</span>' : '' ?></td>
                        <td class="n"><?= $r['tracked'] ? number_format($r['clicks']) : '<span class="pv-muted">—</span>' ?></td>
                        <td class="n"><?= $r['signups'] ?></td>
                        <td class="n"><?= $r['paying'] ?></td>
                        <td>
                            <?php if ($r['lastContactAt']): ?><?= $e(G::day($r['lastContactAt'], $now)) ?><?php else: ?><span class="pv-muted"><?= $r['inGrowth'] ? 'No conversation logged' : 'Not in Growth yet' ?></span><?php endif; ?>
                            <?php if ($r['waitingOnUs']): ?><span class="pv-warn" style="display:block"><?= $e(G::waiting($r['waitingDays'] !== null ? (int) $r['waitingDays'] : null)) ?></span><?php endif; ?>
                        </td>
                        <td><?= $r['nextStep'] ? $e($r['nextStep']) : '<span class="pv-muted">—</span>' ?></td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
        <p class="pv-muted" id="pv-empty"<?= $filter === '' || array_filter($rows, fn($r) => $r['status'] === $filter) ? ' hidden' : '' ?>>No partners with this status.</p>
        <p class="pv-note">Content, link checks and conversations come from Repostit Growth, where agents and this page log them. Visits, paying customers and commission are this portal's own; signups come from Repostit.</p>
        <?php endif; ?>
    </section>
</div>
<script>
(() => {
    // Filter in place: no reload, no jump to the top. The links still work without script.
    const chips = document.querySelectorAll('.pv-chips [data-filter]');
    const rows = document.querySelectorAll('.pv-table tbody tr[data-status]');
    const empty = document.getElementById('pv-empty');
    const apply = (status) => {
        let shown = 0;
        rows.forEach((row) => { const on = !status || row.dataset.status === status; row.hidden = !on; if (on) shown++; });
        chips.forEach((chip) => { const on = chip.dataset.filter === status; chip.classList.toggle('on', on); chip.setAttribute('aria-current', on ? 'true' : 'false'); });
        if (empty) empty.hidden = shown > 0;
    };
    chips.forEach((chip) => chip.addEventListener('click', (event) => {
        if (event.metaKey || event.ctrlKey || event.shiftKey || event.button !== 0) return;
        event.preventDefault();
        apply(chip.dataset.filter);
        try { history.replaceState(null, '', chip.getAttribute('href')); } catch (_) { /* keep the filter even if the address can't change */ }
    }));
})();
</script>
