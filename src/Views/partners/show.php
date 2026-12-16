<?php
use Numok\Services\GrowthPartners as G;
use Numok\Services\PortalSecurity;
$e = static fn($v): string => htmlspecialchars((string) $v, ENT_QUOTES, 'UTF-8');
$money = static fn(float $v): string => '$' . number_format($v, 2);
require __DIR__ . '/_style.php';
$linkClass = ['partner_link' => 'pv-ok', 'old_link' => 'pv-warn', 'repostit_link' => 'pv-bad', 'none' => 'pv-bad'];
$formats = ['blog_post' => 'Article', 'long_video' => 'Video', 'short' => 'Short video', 'post' => 'Post', 'newsletter' => 'Newsletter', 'community_post' => 'Community post', 'listing' => 'Listing', 'other' => 'Other'];
$who = ['us' => 'We', 'partner' => $row['contact'] ?: $row['name'], 'note' => 'Note'];
$typeWords = ['contacted' => 'reached out', 'follow_up' => 'followed up', 'submitted' => 'submitted Repostit', 'invited_to_affiliate' => 'invited them to the program',
    'replied' => 'replied', 'interested' => 'said yes', 'declined' => 'said no', 'joined_affiliate' => 'joined the program', 'signed_up' => 'signed up to Repostit', 'note' => ''];
?>
<div class="pv">
    <a class="rp-link" href="/admin/partners" style="font-size:14px">← All partners</a>

    <div class="pv-head" style="align-items:flex-start">
        <div style="display:flex;flex-direction:column;gap:10px">
            <div style="display:flex;flex-wrap:wrap;align-items:center;gap:12px">
                <h1><?= $e($row['name']) ?></h1>
                <span class="pv-pill <?= $e($row['status']) ?>"><?= $e(G::STATUSES[$row['status']] ?? 'Nothing yet') ?></span>
            </div>
            <p class="pv-lead"><?= $e(implode(' · ', array_filter([$row['contact'] !== $row['name'] ? $row['contact'] : '', $row['email'], $row['growthUrl'] ? parse_url($row['growthUrl'], PHP_URL_HOST) : '']))) ?></p>
        </div>
        <div class="pv-actions">
            <a class="pv-btn" href="/admin/partners/<?= (int) $row['id'] ?>/edit">Edit partner</a>
            <a class="pv-btn primary" href="#log">Log content or a message</a>
        </div>
    </div>

    <?php if (isset($_SESSION['success'])): ?><div class="pv-alert ok" role="status"><?= $e($_SESSION['success']) ?></div><?php unset($_SESSION['success']); endif; ?>
    <?php if (isset($_SESSION['error'])): ?><div class="pv-alert err" role="alert"><?= $e($_SESSION['error']) ?></div><?php unset($_SESSION['error']); endif; ?>
    <?php if (!$growth['available']): ?>
        <div class="pv-alert err" role="alert">Content and conversations could not be loaded from Repostit Growth (<?= $e($growth['reason']) ?>).</div>
    <?php endif; ?>

    <section class="pv-cards" aria-label="Results">
        <div class="pv-card"><span class="k">Content published</span><span class="v"><?= $row['published'] ?></span><?= $row['listings'] ? '<span class="s">+ ' . $row['listings'] . ' listing' . ($row['listings'] > 1 ? 's' : '') . '</span>' : '' ?></div>
        <div class="pv-card"><span class="k">Visits</span><span class="v"><?= $row['tracked'] ? number_format($row['clicks']) : '—' ?></span><span class="s"><?= $row['tracked'] ? 'Through the partner link' : 'No partner link yet' ?></span></div>
        <div class="pv-card"><span class="k">Signups</span><span class="v"><?= $row['signups'] ?></span><?= $row['qualified'] ? '<span class="s">' . $row['qualified'] . ' made a workflow on day one</span>' : '' ?></div>
        <div class="pv-card"><span class="k">Paying customers</span><span class="v"><?= $row['paying'] ?></span></div>
        <?php [$freeState, $freeNote] = G::freeLabel($row['freeAccess']); ?>
        <div class="pv-card"><span class="k">Free year</span><span class="v" style="font-size:20px"><?= $e($freeState) ?></span><span class="s"><?= $e($freeNote . (($row['freeAccess']['state'] ?? '') === 'active' ? ((($row['freeAccess']['source'] ?? '') === 'creator_pass') ? ' · creator pass' : ' · given by hand') : '')) ?></span></div>
        <div class="pv-card"><span class="k">Commission</span><span class="v"><?= $money($row['commission']) ?></span></div>
    </section>

    <div class="pv-cols">
        <div class="pv-main">
            <section style="display:flex;flex-direction:column;gap:12px" aria-label="Published content">
                <h2 style="font-size:20px">Published content</h2>
                <?php if (!$row['content']): ?>
                    <p class="pv-muted" style="margin:0">Nothing logged yet. When this partner publishes, log the link below: Repostit checks the page for the partner link.</p>
                <?php else: ?>
                <div class="pv-scroll">
                    <table class="pv-table" style="min-width:640px">
                        <thead><tr>
                            <th scope="col" style="width:50%">Piece</th>
                            <th scope="col" style="width:14%">Type</th>
                            <th scope="col" style="width:12%">Date</th>
                            <th scope="col" style="width:24%">Link on it</th>
                        </tr></thead>
                        <tbody>
                        <?php foreach ($row['content'] as $c): $check = $c['check'] ?? null; $host = parse_url((string) $c['url'], PHP_URL_HOST); ?>
                            <tr>
                                <th scope="row" style="font-weight:500;word-break:break-word"><a href="<?= $e($c['url']) ?>" target="_blank" rel="noopener noreferrer"><?= $e($host . (parse_url((string) $c['url'], PHP_URL_PATH) ?: '')) ?></a></th>
                                <td><?= $e($formats[$c['format'] ?? ''] ?? ($c['kind'] === 'listing' ? 'Listing' : 'Content')) ?></td>
                                <td><?= $e(G::day($c['publishedAt'] ?? null, $now)) ?></td>
                                <td>
                                    <?php if ($check && ($check['linkKind'] ?? null)): ?>
                                        <span class="<?= $linkClass[$check['linkKind']] ?? '' ?>" style="font-weight:500"><?= $e(G::LINK_LABELS[$check['linkKind']] ?? $check['linkKind']) ?></span>
                                        <span class="pv-sub">Checked <?= $e(G::day($check['checkedAt'] ?? null, $now)) ?></span>
                                    <?php elseif ($check): ?>
                                        <span class="pv-muted"><?= $e($check['reasons'][0] ?? 'Could not be checked') ?></span>
                                    <?php else: ?><span class="pv-muted">Not checked</span><?php endif; ?>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
                <?php endif; ?>
            </section>

            <section style="display:flex;flex-direction:column;gap:12px" aria-label="Conversation">
                <h2 style="font-size:20px">Conversation</h2>
                <?php if (!$row['conversation']): ?>
                    <p class="pv-muted" style="margin:0">No messages logged yet.</p>
                <?php else: ?>
                <div class="pv-timeline">
                    <?php foreach ($row['conversation'] as $i => $c): ?>
                    <div class="pv-entry">
                        <span class="d"><?= $e(G::day($c['at'] ?? null, $now)) ?></span>
                        <div style="display:flex;flex-direction:column;gap:4px">
                            <span><strong style="font-weight:600"><?= $e($who[$c['from']] ?? '') ?></strong> <?= $e($typeWords[$c['type']] ?? '') ?><?= $c['platform'] ? ' <span class="pv-muted">by ' . $e($c['platform']) . '</span>' : '' ?></span>
                            <?php if ($c['text']): ?><span style="color:#2b2735"><?= $e($c['text']) ?></span><?php endif; ?>
                            <?php if ($i === 0 && $row['waitingOnUs']): ?><span class="pv-warn" style="font-size:13px;font-weight:500"><?= $e(G::waiting($row['waitingDays'] !== null ? (int) $row['waitingDays'] : null)) ?></span><?php endif; ?>
                        </div>
                    </div>
                    <?php endforeach; ?>
                </div>
                <?php endif; ?>
            </section>

            <section id="log" class="pv-card" aria-label="Log content or a message" style="gap:16px">
                <h2>Log content or a message</h2>
                <p class="pv-note" style="margin-top:-8px">Saved to Repostit Growth, so the Growth tab and the outreach model see it too. Visits and money are never typed in: they come from the links and Stripe.</p>
                <form class="pv-form" method="post" action="/admin/partners/<?= (int) $row['id'] ?>/log">
                    <input type="hidden" name="csrf" value="<?= $e(PortalSecurity::csrf()) ?>">
                    <div class="row">
                        <label>What
                            <select name="kind">
                                <option value="content">Content they published</option>
                                <option value="listing">A listing of Repostit</option>
                                <option value="message">A message</option>
                            </select>
                        </label>
                        <label>Date
                            <input type="date" name="date" value="<?= $e(gmdate('Y-m-d', $now)) ?>">
                        </label>
                    </div>
                    <label>Link (content or listing)
                        <input type="url" name="url" placeholder="https://">
                    </label>
                    <div class="row">
                        <label>Type of content
                            <select name="format">
                                <?php foreach (['blog_post' => 'Article', 'long_video' => 'Video', 'short' => 'Short video', 'post' => 'Post', 'newsletter' => 'Newsletter', 'community_post' => 'Community post', 'other' => 'Other'] as $value => $label): ?>
                                <option value="<?= $e($value) ?>"><?= $e($label) ?></option>
                                <?php endforeach; ?>
                            </select>
                        </label>
                        <label>Message from
                            <select name="from">
                                <option value="partner">The partner</option>
                                <option value="us">Us</option>
                            </select>
                        </label>
                        <label>Sent by
                            <select name="platform">
                                <?php foreach (['email' => 'Email', 'instagram' => 'Instagram', 'tiktok' => 'TikTok', 'youtube' => 'YouTube', 'linkedin' => 'LinkedIn', 'x' => 'X', 'whatsapp' => 'WhatsApp', 'skool' => 'Skool', 'other' => 'Other'] as $value => $label): ?>
                                <option value="<?= $e($value) ?>"><?= $e($label) ?></option>
                                <?php endforeach; ?>
                            </select>
                        </label>
                    </div>
                    <label>What it said (for a message), or a note
                        <textarea name="text" maxlength="1000"></textarea>
                    </label>
                    <?php if (!$row['inGrowth']): ?>
                    <div class="row">
                        <label>Partner's site or main profile
                            <input type="url" name="partner_url" placeholder="https://" required>
                        </label>
                        <label>Kind of partner
                            <select name="partner_type">
                                <?php foreach (['blog' => 'Blog', 'directory' => 'Directory', 'youtube_creator' => 'YouTube creator', 'instagram' => 'Instagram creator', 'tiktok' => 'TikTok creator', 'newsletter' => 'Newsletter', 'other' => 'Other'] as $value => $label): ?>
                                <option value="<?= $e($value) ?>"><?= $e($label) ?></option>
                                <?php endforeach; ?>
                            </select>
                        </label>
                    </div>
                    <?php endif; ?>
                    <div><button class="pv-btn primary" type="submit">Save to Growth</button></div>
                </form>
            </section>
        </div>

        <aside class="pv-side">
            <div class="pv-card" style="gap:10px">
                <h2>Partner link</h2>
                <?php if ($row['codes']): foreach ($row['codes'] as $code): ?>
                    <span class="pv-code"><?= $e(preg_replace('#^https://#', '', $shareBase) . '/go/' . $code) ?></span>
                <?php endforeach; ?>
                    <span class="pv-ok" style="font-size:14px;font-weight:500">Counts visits and signups</span>
                <?php else: ?>
                    <span class="pv-muted">No program assigned yet. <a class="rp-link" href="/admin/partners/<?= (int) $row['id'] ?>/edit">Assign one</a>.</span>
                <?php endif; ?>
            </div>
            <div class="pv-card" style="gap:10px">
                <h2>Account</h2>
                <div class="pv-kv"><span class="pv-muted">Portal status</span><span><?= $e(ucfirst($row['portalStatus'])) ?></span></div>
                <?php foreach ($programs as $p): ?>
                <div class="pv-kv"><span class="pv-muted"><?= $e($p['program_name']) ?></span><span><?= $e($p['commission_type'] === 'percentage' ? rtrim(rtrim((string) $p['commission_value'], '0'), '.') . '%' : '$' . $p['commission_value']) ?></span></div>
                <?php endforeach; ?>
                <div class="pv-kv"><span class="pv-muted">Joined</span><span><?= $e(G::day($row['joinedAt'] ? gmdate('c', strtotime((string) $row['joinedAt'])) : null, $now)) ?></span></div>
                <div class="pv-kv"><span class="pv-muted">In Growth</span><span><?= $row['inGrowth'] ? 'Yes' : 'Not yet' ?></span></div>
            </div>
            <div class="pv-card" style="gap:10px">
                <h2>Partner status</h2>
                <div class="pv-actions">
                    <?php if ($row['portalStatus'] === 'pending'): ?>
                    <form action="/admin/partners/<?= (int) $row['id'] ?>/update" method="POST"><input type="hidden" name="status" value="active"><button class="pv-btn" type="submit">Approve</button></form>
                    <?php endif; ?>
                    <?php if ($row['portalStatus'] === 'active'): ?>
                    <form action="/admin/partners/<?= (int) $row['id'] ?>/update" method="POST" onsubmit="return confirm('Suspend this partner?')"><input type="hidden" name="status" value="suspended"><button class="pv-btn" type="submit">Suspend</button></form>
                    <?php endif; ?>
                    <form action="/admin/partners/<?= (int) $row['id'] ?>/delete" method="POST" onsubmit="return confirm('Delete this partner? This cannot be undone.')"><button class="pv-btn" type="submit" style="color:#b4531f;border-color:#b4531f">Delete</button></form>
                </div>
            </div>
            <div class="pv-card" style="gap:10px;background:#f7f6fa">
                <h2>Next step</h2>
                <p style="margin:0;color:#2b2735"><?= $row['nextStep'] ? $e($row['nextStep']) : 'Nothing logged yet: log their content or your last conversation.' ?></p>
            </div>
        </aside>
    </div>
</div>
