<?php

declare(strict_types=1);

/**
 * Unified user directory. Search and the two filter selects are query-string
 * only, so a filtered link can be shared and the screen still works with
 * JavaScript off. This page never changes an account; open one for the guarded
 * role, status and delete forms.
 *
 * Password hashes are not part of the row set User::paginateUsers() returns.
 * Names, emails and phone numbers are still customer data: escaped with e() and
 * never placed in a URL except the GET search box.
 *
 * @var App\Core\View $view
 * @var array{items: list<array<string, mixed>>, total: int, pages: int, page: int, per_page: int} $paging
 * @var array{search: string, role: string, status: string} $filters
 * @var array{total: int, active: int, suspended: int, blocked: int} $counts
 * @var list<string> $roles
 * @var list<string> $statuses
 * @var int $currentUserId
 */
$brandName = setting('brand.name', 'DexxozzBD');

$paging = (array) ($paging ?? []);
$rows = array_values(array_map(static fn (mixed $row): array => (array) $row, (array) ($paging['items'] ?? [])));
$total = (int) ($paging['total'] ?? 0);
$pages = max(1, (int) ($paging['pages'] ?? 1));
$page = max(1, (int) ($paging['page'] ?? 1));
$perPage = max(1, (int) ($paging['per_page'] ?? 20));

$filters = array_map('strval', (array) ($filters ?? []));
$counts = array_map('intval', (array) ($counts ?? []));
$roles = array_values(array_map('strval', (array) ($roles ?? [])));
$statuses = array_values(array_map('strval', (array) ($statuses ?? [])));
$currentUserId = (int) ($currentUserId ?? 0);

$activeFilters = count(array_filter($filters, static fn (string $value): bool => $value !== ''));
$from = $total === 0 ? 0 : (($page - 1) * $perPage) + 1;
$to = min($total, $page * $perPage);

/** Rebuild /admin/users?… while keeping every filter currently in force. */
$usersUrl = static function (array $overrides = []) use ($filters): string {
    $query = array_merge($filters, $overrides);
    $target = max(1, (int) ($query['page'] ?? 1));
    unset($query['page']);
    $query = array_filter($query, static fn (string $value): bool => $value !== '');

    if ($target > 1) {
        $query['page'] = $target;
    }

    return route('admin.users', [], $query);
};

$rolePill = static fn (string $role): string => match ($role) {
    'admin' => 'rounded-pill bg-brand-600 px-2.5 py-1 text-xs font-black text-white',
    'staff' => 'rounded-pill bg-accent-100 px-2.5 py-1 text-xs font-black text-accent-800',
    default => 'rounded-pill bg-slate-100 px-2.5 py-1 text-xs font-black text-slate-700',
};

$statusPill = static fn (string $status): string => match ($status) {
    'active' => 'rounded-pill bg-emerald-100 px-2.5 py-1 text-xs font-black text-emerald-800',
    'suspended' => 'rounded-pill bg-amber-100 px-2.5 py-1 text-xs font-black text-amber-800',
    'blocked' => 'rounded-pill bg-rose-100 px-2.5 py-1 text-xs font-black text-rose-800',
    default => 'rounded-pill bg-slate-100 px-2.5 py-1 text-xs font-black text-slate-700',
};

$cards = [
    ['label' => 'All accounts', 'value' => (int) ($counts['total'] ?? 0), 'status' => '', 'class' => 'text-ink'],
    ['label' => 'Active', 'value' => (int) ($counts['active'] ?? 0), 'status' => 'active', 'class' => 'text-emerald-700'],
    ['label' => 'Suspended', 'value' => (int) ($counts['suspended'] ?? 0), 'status' => 'suspended', 'class' => 'text-amber-700'],
    ['label' => 'Blocked', 'value' => (int) ($counts['blocked'] ?? 0), 'status' => 'blocked', 'class' => 'text-rose-700'],
];

$view->extend('layouts/admin');
$view->setSection('title', 'Users - ' . $brandName);
$view->setSection('page_title', 'Users');
$view->setSection('page_actions', '<a href="' . e(route('admin.customers')) . '" class="inline-flex items-center gap-2 rounded-brand border border-brand-200 bg-white px-4 py-2 text-sm font-bold text-brand-700 transition-colors duration-200 hover:bg-brand-50">'
    . '<svg class="h-4 w-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" aria-hidden="true"><circle cx="9" cy="8" r="3.2"/><path d="M3 20a6 6 0 0 1 12 0" stroke-linecap="round"/></svg>'
    . 'Customer directory</a>');
?>

<div class="grid gap-3 sm:grid-cols-2 xl:grid-cols-4">
    <?php foreach ($cards as $card): ?>
        <a href="<?= e($usersUrl(['status' => $card['status']])) ?>"
           class="rounded-card border border-brand-100 bg-white p-4 shadow-soft transition-colors duration-200 hover:border-brand-200 hover:bg-brand-50/40">
            <span class="block text-xs font-black uppercase tracking-[0.12em] text-ink-400"><?= e($card['label']) ?></span>
            <span class="mt-1 block text-2xl font-black <?= e($card['class']) ?>"><?= e(number_format((int) $card['value'])) ?></span>
        </a>
    <?php endforeach; ?>
</div>

<form method="get" action="<?= e(route('admin.users')) ?>" class="mt-5 rounded-card border border-brand-100 bg-white p-4 shadow-soft sm:p-5">
    <div class="grid gap-3 md:grid-cols-2 xl:grid-cols-4">
        <label class="block">
            <span class="mb-1 block text-xs font-black uppercase tracking-[0.12em] text-ink-400">Search</span>
            <input type="search" name="search" value="<?= e($filters['search'] ?? '') ?>"
                   placeholder="Name, email or phone number"
                   class="w-full rounded-brand border border-brand-200 bg-white px-3.5 py-2.5 text-sm text-ink outline-none transition duration-200 placeholder:text-ink-400 focus:border-brand-400 focus:ring-2 focus:ring-brand-300">
        </label>

        <label class="block">
            <span class="mb-1 block text-xs font-black uppercase tracking-[0.12em] text-ink-400">Role</span>
            <select name="role" class="w-full rounded-brand border border-brand-200 bg-white px-3 py-2.5 text-sm text-ink outline-none transition duration-200 focus:border-brand-400 focus:ring-2 focus:ring-brand-300">
                <option value="">Any role</option>
                <?php foreach ($roles as $role): ?>
                    <option value="<?= e($role) ?>" <?= e($role === ($filters['role'] ?? '') ? 'selected' : '') ?>><?= e(status_label($role)) ?></option>
                <?php endforeach; ?>
            </select>
        </label>

        <label class="block">
            <span class="mb-1 block text-xs font-black uppercase tracking-[0.12em] text-ink-400">Status</span>
            <select name="status" class="w-full rounded-brand border border-brand-200 bg-white px-3 py-2.5 text-sm text-ink outline-none transition duration-200 focus:border-brand-400 focus:ring-2 focus:ring-brand-300">
                <option value="">Any status</option>
                <?php foreach ($statuses as $status): ?>
                    <option value="<?= e($status) ?>" <?= e($status === ($filters['status'] ?? '') ? 'selected' : '') ?>><?= e(status_label($status)) ?></option>
                <?php endforeach; ?>
            </select>
        </label>

        <div class="flex items-end gap-2">
            <button type="submit" class="w-full rounded-brand bg-brand-600 px-4 py-2.5 text-sm font-black text-white shadow-glow transition-colors duration-200 hover:bg-brand-700">Filter</button>
            <?php if ($activeFilters > 0): ?>
                <a href="<?= e(route('admin.users')) ?>" class="rounded-brand border border-brand-200 bg-white px-4 py-2.5 text-sm font-bold text-ink-400 transition-colors duration-200 hover:text-brand-700">Clear</a>
            <?php endif; ?>
        </div>
    </div>

    <p class="mt-3 text-xs font-semibold text-ink-400">
        <?= e(number_format($total)) ?> account<?= $total === 1 ? '' : 's' ?><?= $activeFilters > 0 ? ' match this filter' : ' on file' ?>.
    </p>
</form>

<?php if ($rows === []): ?>
    <div class="mt-5">
        <?= $view->component('empty-state', [
            'title' => $activeFilters > 0 ? 'Nobody matches that filter' : 'No accounts yet',
            'text' => $activeFilters > 0
                ? 'Try a shorter search, or clear the role and status choices.'
                : 'Registered customers and team logins appear here as soon as they are created.',
            'action_url' => $activeFilters > 0 ? route('admin.users') : null,
            'action_label' => $activeFilters > 0 ? 'Clear filters' : null,
            'icon' => $activeFilters > 0 ? 'search' : 'check',
        ]) ?>
    </div>
<?php else: ?>
    <div class="mt-5 overflow-hidden rounded-card border border-brand-100 bg-white shadow-soft">
        <div class="flex flex-wrap items-center justify-between gap-2 border-b border-brand-100 px-4 py-3 text-xs font-bold text-ink-400">
            <p>Showing <?= e((string) $from) ?>-&nbsp;<?= e((string) $to) ?> of <?= e(number_format($total)) ?></p>
            <p>Newest accounts first</p>
        </div>

        <div class="overflow-x-auto">
            <table class="a-table">
                <caption class="sr-only">Every account with role, status, order count, subscription count and last sign-in</caption>
                <thead>
                    <tr>
                        <th scope="col">User</th>
                        <th scope="col">Role</th>
                        <th scope="col">Status</th>
                        <th scope="col">Orders</th>
                        <th scope="col">Subscriptions</th>
                        <th scope="col">Lifetime spend</th>
                        <th scope="col">Last sign-in</th>
                        <th scope="col">Joined</th>
                        <th scope="col"><span class="sr-only">Open</span></th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($rows as $user): ?>
                        <?php
                        $uid = (int) ($user['id'] ?? 0);
                        $role = (string) ($user['role'] ?? 'customer');
                        $status = (string) ($user['status'] ?? ((int) ($user['is_active'] ?? 0) === 1 ? 'active' : 'suspended'));
                        $lastLogin = $user['last_login_at'] ?? null;
                        $joined = (string) ($user['created_at'] ?? '');
                        $lastOrder = $user['last_order'] ?? null;
                        ?>
                        <tr>
                            <td>
                                <a href="<?= e(route('admin.user.show', ['id' => $uid])) ?>" class="block max-w-[19rem] truncate font-black text-brand-700 underline decoration-brand-200 underline-offset-4 hover:text-brand-800">
                                    <?= e((string) ($user['name'] ?? '')) ?>
                                </a>
                                <span class="block max-w-[19rem] truncate text-xs text-ink-400"><?= e((string) ($user['email'] ?? '')) ?></span>
                                <?php if ((string) ($user['phone'] ?? '') !== ''): ?>
                                    <span class="block font-mono text-xs text-ink-400"><?= e((string) $user['phone']) ?></span>
                                <?php endif; ?>
                                <?php if ($uid === $currentUserId): ?>
                                    <span class="mt-1 inline-flex rounded-pill bg-brand-100 px-2 py-0.5 text-[0.65rem] font-black text-brand-700">That&rsquo;s you</span>
                                <?php endif; ?>
                            </td>
                            <td><span class="<?= e($rolePill($role)) ?>"><?= e(status_label($role)) ?></span></td>
                            <td><span class="<?= e($statusPill($status)) ?>"><?= e(status_label($status)) ?></span></td>
                            <td class="whitespace-nowrap font-black"><?= e(number_format((int) ($user['orders_count'] ?? 0))) ?></td>
                            <td class="whitespace-nowrap font-black"><?= e(number_format((int) ($user['subscriptions_count'] ?? 0))) ?></td>
                            <td class="whitespace-nowrap font-black text-brand-700"><?= e(taka((float) ($user['lifetime_spend'] ?? 0))) ?></td>
                            <td class="whitespace-nowrap text-xs font-semibold text-ink-400" title="<?= e($lastLogin === null ? '' : (string) $lastLogin) ?>">
                                <?= e($lastLogin === null ? 'Never' : time_ago((string) $lastLogin)) ?>
                            </td>
                            <td class="whitespace-nowrap text-xs font-semibold text-ink-400" title="<?= e($joined) ?>">
                                <?= e($joined === '' ? '—' : time_ago($joined)) ?>
                                <?php if ($lastOrder !== null): ?>
                                    <span class="mt-0.5 block text-[0.65rem] text-ink-300">Last order <?= e(time_ago((string) $lastOrder)) ?></span>
                                <?php endif; ?>
                            </td>
                            <td class="whitespace-nowrap text-right">
                                <a href="<?= e(route('admin.user.show', ['id' => $uid])) ?>" class="inline-flex items-center gap-1.5 rounded-brand bg-brand-50 px-3 py-1.5 text-xs font-black text-brand-700 transition-colors duration-200 hover:bg-brand-100">
                                    Manage
                                    <svg class="h-3.5 w-3.5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.6" aria-hidden="true"><path d="M9 6l6 6-6 6" stroke-linecap="round" stroke-linejoin="round"/></svg>
                                </a>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </div>

    <?php if ($pages > 1): ?>
        <?php $windowStart = max(1, min($page - 2, $pages - 4)); ?>
        <?php $windowEnd = min($pages, $windowStart + 4); ?>
        <nav aria-label="User pages" class="mt-6 flex flex-wrap items-center justify-center gap-2">
            <?php if ($page > 1): ?>
                <a href="<?= e($usersUrl(['page' => $page - 1])) ?>" rel="prev" class="rounded-pill border border-brand-200 bg-white px-4 py-2 text-sm font-bold text-brand-700 transition-colors duration-200 hover:bg-brand-50">Previous</a>
            <?php endif; ?>

            <?php if ($windowStart > 1): ?>
                <a href="<?= e($usersUrl(['page' => 1])) ?>" class="rounded-pill border border-brand-200 bg-white px-3.5 py-2 text-sm font-bold text-ink-400 hover:text-brand-700">1</a>
                <?php if ($windowStart > 2): ?><span class="text-sm font-bold text-ink-400" aria-hidden="true">&hellip;</span><?php endif; ?>
            <?php endif; ?>

            <?php for ($number = $windowStart; $number <= $windowEnd; $number++): ?>
                <?php if ($number === $page): ?>
                    <span aria-current="page" class="rounded-pill bg-gradient-to-r from-brand-600 to-brand-500 px-4 py-2 text-sm font-black text-white shadow-pop"><?= e((string) $number) ?></span>
                <?php else: ?>
                    <a href="<?= e($usersUrl(['page' => $number])) ?>" class="rounded-pill border border-brand-200 bg-white px-4 py-2 text-sm font-bold text-brand-700 transition-colors duration-200 hover:bg-brand-50"><?= e((string) $number) ?></a>
                <?php endif; ?>
            <?php endfor; ?>

            <?php if ($windowEnd < $pages): ?>
                <?php if ($windowEnd < $pages - 1): ?><span class="text-sm font-bold text-ink-400" aria-hidden="true">&hellip;</span><?php endif; ?>
                <a href="<?= e($usersUrl(['page' => $pages])) ?>" class="rounded-pill border border-brand-200 bg-white px-3.5 py-2 text-sm font-bold text-ink-400 hover:text-brand-700"><?= e((string) $pages) ?></a>
            <?php endif; ?>

            <?php if ($page < $pages): ?>
                <a href="<?= e($usersUrl(['page' => $page + 1])) ?>" rel="next" class="rounded-pill bg-ink px-4 py-2 text-sm font-bold text-white transition-colors duration-200 hover:bg-brand-700">Next</a>
            <?php endif; ?>
        </nav>
    <?php endif; ?>
<?php endif; ?>
