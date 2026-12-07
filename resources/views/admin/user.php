<?php

declare(strict_types=1);

/**
 * One account's control room. Three separate POST forms keep the dangerous
 * changes (role, status, delete) explicit and independently auditable. The
 * controller enforces the self-lockout and last-administrator guards even if a
 * form is edited by hand; the warnings here only explain the refusal early.
 *
 * The controller passes User::findForAdmin() output, which excludes
 * password_hash. No credential or session token is available to this template.
 *
 * @var App\Core\View $view
 * @var array<string, mixed> $user
 * @var int $orderCount
 * @var float $lifetimeSpend
 * @var int $subscriptionCount
 * @var list<array<string, mixed>> $recentOrders
 * @var list<string> $roles
 * @var list<string> $statuses
 * @var int $currentUserId
 * @var int $activeAdminCount
 */
$brandName = setting('brand.name', 'DexxozzBD');

$user = (array) ($user ?? []);
$recentOrders = array_values(array_map(static fn (mixed $row): array => (array) $row, (array) ($recentOrders ?? [])));
$roles = array_values(array_map('strval', (array) ($roles ?? [])));
$statuses = array_values(array_map('strval', (array) ($statuses ?? [])));
$currentUserId = (int) ($currentUserId ?? 0);
$activeAdminCount = max(0, (int) ($activeAdminCount ?? 0));
$orderCount = max(0, (int) ($orderCount ?? 0));
$lifetimeSpend = (float) ($lifetimeSpend ?? 0);
$subscriptionCount = max(0, (int) ($subscriptionCount ?? 0));

$userId = (int) ($user['id'] ?? 0);
$name = trim((string) ($user['name'] ?? ''));
$email = trim((string) ($user['email'] ?? ''));
$phone = trim((string) ($user['phone'] ?? ''));
$role = (string) ($user['role'] ?? 'customer');
$status = (string) ($user['status'] ?? ((int) ($user['is_active'] ?? 0) === 1 ? 'active' : 'suspended'));
$joined = trim((string) ($user['created_at'] ?? ''));
$lastLogin = $user['last_login_at'] ?? null;
$isSelf = $userId === $currentUserId;
$targetIsActiveAdmin = $role === 'admin' && (int) ($user['is_active'] ?? 0) === 1;

$statusPill = static fn (string $value): string => match ($value) {
    'active' => 'bg-emerald-100 text-emerald-800 ring-1 ring-emerald-200',
    'suspended' => 'bg-amber-100 text-amber-800 ring-1 ring-amber-200',
    'blocked' => 'bg-rose-100 text-rose-800 ring-1 ring-rose-200',
    default => 'bg-slate-100 text-slate-700 ring-1 ring-slate-200',
};

$rolePill = static fn (string $value): string => match ($value) {
    'admin' => 'bg-brand-600 text-white',
    'staff' => 'bg-accent-100 text-accent-800 ring-1 ring-accent-200',
    default => 'bg-slate-100 text-slate-700 ring-1 ring-slate-200',
};

$roleHelp = static fn (string $value): string => match ($value) {
    'admin' => 'Full access: settings, team, coupons and every order.',
    'staff' => 'Works the order desk and delivery queue; no owner-only screens.',
    default => 'Shop account only; cannot open the admin panel.',
};

$input = 'w-full rounded-brand border border-brand-200 bg-white px-3.5 py-2.5 text-sm text-ink outline-none transition duration-200 placeholder:text-ink-400 focus:border-brand-400 focus:ring-2 focus:ring-brand-300';
$labelClass = 'block text-xs font-black uppercase tracking-[0.12em] text-ink-400';

$view->extend('layouts/admin');
$view->setSection('title', $name === '' ? 'User - ' . $brandName : $name . ' - ' . $brandName);
$view->setSection('page_title', $name === '' ? 'User account' : $name);
$view->setSection('page_actions', '<a href="' . e(route('admin.users')) . '" class="inline-flex items-center gap-2 rounded-brand border border-brand-200 bg-white px-4 py-2 text-sm font-bold text-brand-700 transition-colors duration-200 hover:bg-brand-50">'
    . '<svg class="h-4 w-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" aria-hidden="true"><path d="M15 6l-6 6 6 6" stroke-linecap="round" stroke-linejoin="round"/></svg>'
    . 'All users</a>');
?>

<?php if ($isSelf): ?>
    <div role="alert" class="mb-5 rounded-brand border-2 border-sky-300 bg-sky-50 p-4 text-sm text-sky-900">
        <strong class="font-black">This is your own account.</strong>
        You cannot suspend, block or delete it, so the shop cannot lock its operator out by accident.
    </div>
<?php elseif ($targetIsActiveAdmin && $activeAdminCount <= 1): ?>
    <div role="alert" class="mb-5 flex items-start gap-3 rounded-brand border-2 border-amber-300 bg-amber-50 p-4 text-sm text-amber-900">
        <svg class="mt-0.5 h-5 w-5 shrink-0 text-amber-600" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true">
            <path d="M12 3 4 6v6c0 4.4 3.2 8.2 8 9 4.8-.8 8-4.6 8-9V6l-8-3Z" stroke-linejoin="round"/><path d="M12 9v4M12 16h.01" stroke-linecap="round"/>
        </svg>
        <p><strong class="font-black">This is the last active administrator.</strong> The system will refuse to demote, suspend, block or delete this account until another active admin exists.</p>
    </div>
<?php endif; ?>

<div class="grid gap-5 xl:grid-cols-3">
    <div class="space-y-5 xl:col-span-2">
        <section aria-labelledby="account-overview" class="rounded-card border border-brand-100 bg-white p-4 shadow-soft sm:p-5">
            <div class="flex flex-wrap items-start justify-between gap-3">
                <div class="min-w-0">
                    <h2 id="account-overview" class="text-base font-black tracking-tight text-ink">Account</h2>
                    <p class="mt-0.5 text-xs font-semibold text-ink-400">Identity and contact details on file.</p>
                </div>
                <div class="flex flex-wrap gap-2">
                    <span class="rounded-pill px-2.5 py-1 text-xs font-black <?= e($rolePill($role)) ?>"><?= e(status_label($role)) ?></span>
                    <span class="rounded-pill px-2.5 py-1 text-xs font-black <?= e($statusPill($status)) ?>"><?= e(status_label($status)) ?></span>
                </div>
            </div>

            <dl class="mt-4 grid gap-x-6 gap-y-3 border-t border-dashed border-brand-100 pt-4 text-sm sm:grid-cols-2">
                <div>
                    <dt class="<?= e($labelClass) ?>">Name</dt>
                    <dd class="mt-1 font-black text-ink"><?= e($name) ?></dd>
                </div>
                <div>
                    <dt class="<?= e($labelClass) ?>">Email</dt>
                    <dd class="mt-1 break-all font-semibold text-ink"><?= e($email === '' ? 'not on file' : $email) ?></dd>
                </div>
                <div>
                    <dt class="<?= e($labelClass) ?>">Phone</dt>
                    <dd class="mt-1 font-mono font-semibold text-ink"><?= e($phone === '' ? 'not on file' : $phone) ?></dd>
                </div>
                <div>
                    <dt class="<?= e($labelClass) ?>">Joined</dt>
                    <dd class="mt-1 font-semibold text-ink">
                        <?= e($joined === '' ? 'unknown' : date('d M Y, H:i', strtotime($joined))) ?>
                        <?php if ($joined !== ''): ?><span class="block text-xs font-normal text-ink-400"><?= e(time_ago($joined)) ?></span><?php endif; ?>
                    </dd>
                </div>
                <div>
                    <dt class="<?= e($labelClass) ?>">Last sign-in</dt>
                    <dd class="mt-1 font-semibold text-ink"><?= e($lastLogin === null ? 'Never' : time_ago((string) $lastLogin)) ?></dd>
                </div>
                <div>
                    <dt class="<?= e($labelClass) ?>">Marketing opt-in</dt>
                    <dd class="mt-1 font-semibold text-ink"><?= (int) ($user['marketing_opt_in'] ?? 0) === 1 ? 'Yes' : 'No' ?></dd>
                </div>
            </dl>

            <?php if ($email !== ''): ?>
                <div class="mt-4 flex flex-wrap gap-2 border-t border-dashed border-brand-100 pt-4">
                    <a href="<?= e(route('admin.orders', [], ['search' => $email])) ?>" class="inline-flex items-center gap-1.5 rounded-brand bg-brand-50 px-3 py-2 text-xs font-black text-brand-700 transition-colors duration-200 hover:bg-brand-100">
                        <svg class="h-3.5 w-3.5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" aria-hidden="true"><path d="M6 3h9l3 3v15H6z" stroke-linejoin="round"/><path d="M9 9h7M9 13h7" stroke-linecap="round"/></svg>
                        Orders by this email
                    </a>
                </div>
            <?php endif; ?>
        </section>

        <section aria-labelledby="account-orders" class="rounded-card border border-brand-100 bg-white p-4 shadow-soft sm:p-5">
            <div class="flex flex-wrap items-end justify-between gap-2">
                <div>
                    <h2 id="account-orders" class="text-base font-black tracking-tight text-ink">Recent orders</h2>
                    <p class="mt-0.5 text-xs font-semibold text-ink-400">The ten newest orders linked to this sign-in.</p>
                </div>
                <span class="rounded-pill bg-brand-50 px-3 py-1 text-xs font-black text-brand-700"><?= e(number_format($orderCount)) ?> total</span>
            </div>

            <?php if ($recentOrders === []): ?>
                <p class="mt-3 rounded-brand bg-brand-50 px-4 py-4 text-sm text-ink-400">No orders are linked to this account yet.</p>
            <?php else: ?>
                <div class="mt-3 overflow-x-auto">
                    <table class="a-table">
                        <caption class="sr-only">The ten most recent orders for this account</caption>
                        <thead>
                            <tr>
                                <th scope="col">Order</th>
                                <th scope="col">Total</th>
                                <th scope="col">Payment</th>
                                <th scope="col">Placed</th>
                                <th scope="col"><span class="sr-only">Open</span></th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($recentOrders as $order): ?>
                                <?php $orderId = (int) ($order['id'] ?? 0); ?>
                                <tr>
                                    <td>
                                        <a href="<?= e(route('admin.order.show', ['id' => $orderId])) ?>" class="font-black text-brand-700 underline decoration-brand-200 underline-offset-4 hover:text-brand-800">
                                            <?= e((string) ($order['order_no'] ?? '')) ?>
                                        </a>
                                    </td>
                                    <td class="whitespace-nowrap font-black"><?= e(taka((float) ($order['total'] ?? 0))) ?></td>
                                    <td><?= $view->component('status-pill', ['status' => (string) ($order['payment_status'] ?? '')]) ?></td>
                                    <td class="whitespace-nowrap text-xs font-semibold text-ink-400" title="<?= e((string) ($order['created_at'] ?? '')) ?>"><?= e(time_ago((string) ($order['created_at'] ?? 'now'))) ?></td>
                                    <td class="text-right">
                                        <a href="<?= e(route('admin.order.show', ['id' => $orderId])) ?>" class="rounded-brand bg-brand-50 px-3 py-1.5 text-xs font-black text-brand-700 transition-colors duration-200 hover:bg-brand-100">Open</a>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            <?php endif; ?>
        </section>
    </div>

    <div class="space-y-5">
        <section aria-labelledby="account-numbers" class="rounded-card border border-brand-100 bg-white p-4 shadow-soft sm:p-5">
            <h2 id="account-numbers" class="text-base font-black tracking-tight text-ink">Activity</h2>
            <dl class="mt-3 grid grid-cols-3 gap-2 text-center">
                <div class="rounded-brand bg-brand-50 p-3">
                    <dt class="text-[0.65rem] font-black uppercase tracking-wide text-ink-400">Orders</dt>
                    <dd class="mt-1 text-xl font-black text-ink"><?= e(number_format($orderCount)) ?></dd>
                </div>
                <div class="rounded-brand bg-brand-50 p-3">
                    <dt class="text-[0.65rem] font-black uppercase tracking-wide text-ink-400">Subscriptions</dt>
                    <dd class="mt-1 text-xl font-black text-ink"><?= e(number_format($subscriptionCount)) ?></dd>
                </div>
                <div class="rounded-brand bg-brand-50 p-3">
                    <dt class="text-[0.65rem] font-black uppercase tracking-wide text-ink-400">Paid</dt>
                    <dd class="mt-1 text-sm font-black text-brand-700"><?= e(taka($lifetimeSpend, false)) ?></dd>
                </div>
            </dl>
            <p class="mt-3 text-xs text-ink-400">Subscriptions counts plan lines on this account's orders, including guest orders later linked by email.</p>
        </section>

        <section aria-labelledby="account-role" class="rounded-card border border-brand-100 bg-white p-4 shadow-soft sm:p-5">
            <h2 id="account-role" class="text-base font-black tracking-tight text-ink">Role</h2>
            <p class="mt-0.5 text-xs font-semibold text-ink-400"><?= e($roleHelp($role)) ?></p>

            <form method="post" action="<?= e(route('admin.user.role', ['id' => $userId])) ?>" class="mt-3 space-y-3">
                <?= csrf_field() ?>
                <label class="block">
                    <span class="<?= e($labelClass) ?>">Change role</span>
                    <select name="role" required class="<?= e($input) ?> mt-1">
                        <?php foreach ($roles as $option): ?>
                            <option value="<?= e($option) ?>" <?= e($option === $role ? 'selected' : '') ?>><?= e(status_label($option)) ?></option>
                        <?php endforeach; ?>
                    </select>
                </label>
                <button type="submit" class="w-full rounded-brand bg-brand-600 px-4 py-2.5 text-sm font-black text-white shadow-glow transition-colors duration-200 hover:bg-brand-700">Save role</button>
            </form>
        </section>

        <section aria-labelledby="account-status" class="rounded-card border border-brand-100 bg-white p-4 shadow-soft sm:p-5">
            <h2 id="account-status" class="text-base font-black tracking-tight text-ink">Status</h2>
            <p class="mt-0.5 text-xs font-semibold text-ink-400">
                Suspended and blocked accounts cannot sign in. Use suspended for a temporary hold and blocked for misuse.
            </p>

            <form method="post" action="<?= e(route('admin.user.status', ['id' => $userId])) ?>" class="mt-3 space-y-3">
                <?= csrf_field() ?>
                <label class="block">
                    <span class="<?= e($labelClass) ?>">Account status</span>
                    <select name="status" required class="<?= e($input) ?> mt-1">
                        <?php foreach ($statuses as $option): ?>
                            <option value="<?= e($option) ?>" <?= e($option === $status ? 'selected' : '') ?>><?= e(status_label($option)) ?></option>
                        <?php endforeach; ?>
                    </select>
                </label>
                <label class="block">
                    <span class="<?= e($labelClass) ?>">Reason <span class="font-semibold normal-case tracking-normal text-ink-400">(optional, kept in the audit trail)</span></span>
                    <input type="text" name="reason" maxlength="200" class="<?= e($input) ?> mt-1" placeholder="e.g. payment dispute, request from customer">
                </label>
                <?php if ($isSelf): ?>
                    <p class="rounded-brand bg-sky-50 px-3 py-2 text-xs font-semibold text-sky-800">Your own status can only be changed by another administrator.</p>
                <?php endif; ?>
                <button type="submit" class="w-full rounded-brand bg-ink px-4 py-2.5 text-sm font-black text-white transition-colors duration-200 hover:bg-brand-700">Save status</button>
            </form>
        </section>

        <?php if (!$isSelf): ?>
            <section aria-labelledby="account-delete" class="rounded-card border border-rose-200 bg-white p-4 shadow-soft sm:p-5">
                <h2 id="account-delete" class="text-base font-black tracking-tight text-rose-800">Delete account</h2>
                <p class="mt-0.5 text-xs font-semibold text-ink-400">This removes the login permanently. Their past orders stay on file with the customer details already captured.</p>

                <form method="post" action="<?= e(route('admin.user.delete', ['id' => $userId])) ?>" class="mt-3 space-y-3">
                    <?= csrf_field() ?>
                    <label class="flex cursor-pointer items-start gap-2 text-xs font-semibold text-rose-900">
                        <input type="checkbox" name="confirm" value="1" required class="mt-0.5 h-4 w-4 shrink-0 rounded accent-rose-600">
                        <span>Delete <strong><?= e($name) ?></strong> (<?= e($email) ?>) permanently.</span>
                    </label>
                    <button type="submit" class="w-full rounded-brand bg-rose-600 px-4 py-2.5 text-sm font-black text-white transition-colors duration-200 hover:bg-rose-700">Delete account</button>
                </form>
            </section>
        <?php endif; ?>
    </div>
</div>
