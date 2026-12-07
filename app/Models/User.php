<?php

declare(strict_types=1);

namespace App\Models;

use App\Core\Auth;
use App\Core\Database;
use App\Core\Query;

final class User extends Model
{
    /**
     * Everything the admin UI is allowed to see. password_hash is deliberately
     * absent: list and detail screens must never be one careless print away from
     * exposing a credential.
     */
    private const SAFE_COLUMNS = [
        'id', 'name', 'email', 'phone', 'role', 'is_active', 'status',
        'marketing_opt_in', 'last_login_at', 'created_at', 'updated_at',
    ];

    protected string $table = 'users';

    protected array $fillable = [
        'name', 'email', 'phone', 'password_hash', 'role', 'is_active', 'status',
        'last_login_at', 'marketing_opt_in', 'created_at', 'updated_at',
    ];

    public function findByEmail(string $email): ?array
    {
        return $this->query()->where('email', mb_strtolower(trim($email)))->first();
    }

    /** @return array<string, mixed>|null */
    public function findActive(int $id): ?array
    {
        return $this->query()->where('id', $id)->where('is_active', 1)->first();
    }

    public function emailExists(string $email): bool
    {
        return $this->query()->where('email', mb_strtolower(trim($email)))->exists();
    }

    public function register(string $name, string $email, ?string $phone, string $password): int
    {
        return $this->create([
            'name' => $name,
            'email' => mb_strtolower(trim($email)),
            'phone' => $phone,
            'password_hash' => Auth::hash($password),
            'role' => 'customer',
            'is_active' => 1,
        ]);
    }

    public function updatePasswordHash(int $id, string $hash): void
    {
        Database::execute('update users set password_hash = :hash where id = :id', [':hash' => $hash, ':id' => $id]);
    }

    public function touchLastLogin(int $id): void
    {
        Database::execute('update users set last_login_at = now() where id = :id', [':id' => $id]);
    }

    /** @return array<string, mixed>|null */
    public function findForAdmin(int $id): ?array
    {
        return $this->query()->select(...self::SAFE_COLUMNS)->where('id', $id)->first();
    }

    public function staffQuery(): Query
    {
        return $this->query()
            ->select(...self::SAFE_COLUMNS)
            ->whereIn('role', ['admin', 'staff'])
            ->orderBy(['created_at' => 'desc']);
    }

    /**
     * Paginated customer list with an optional search across name and email.
     *
     * @param array<string, mixed> $filters
     * @return array{items: list<array<string, mixed>>, total: int, pages: int, page: int, per_page: int}
     */
    public function paginateCustomers(array $filters, int $page, int $perPage = 20): array
    {
        $query = $this->query()->select(...self::SAFE_COLUMNS)->orderBy(['created_at' => 'desc']);

        if (($filters['role'] ?? '') !== '') {
            $query->where('role', (string) $filters['role']);
        }

        if (($filters['search'] ?? '') !== '') {
            $query->search(['name', 'email', 'phone'], (string) $filters['search']);
        }

        return $query->paginate($page, $perPage);
    }

    /**
     * Unified directory: customers, staff and administrators together.
     *
     * @param array<string, mixed> $filters
     * @return array{items: list<array<string, mixed>>, total: int, pages: int, page: int, per_page: int}
     */
    public function paginateUsers(array $filters, int $page, int $perPage = 20): array
    {
        $query = $this->query()->select(...self::SAFE_COLUMNS)->orderBy(['created_at' => 'desc']);

        $role = (string) ($filters['role'] ?? '');
        if (in_array($role, ['customer', 'staff', 'admin'], true)) {
            $query->where('role', $role);
        }

        $status = (string) ($filters['status'] ?? '');
        if (in_array($status, ['active', 'suspended', 'blocked'], true)) {
            $query->where('status', $status);
        }

        if (($filters['search'] ?? '') !== '') {
            $query->search(['name', 'email', 'phone'], (string) $filters['search']);
        }

        return $query->paginate($page, $perPage);
    }

    /** @return array{customers: int, staff: int, active: int} */
    public function counts(): array
    {
        return [
            'customers' => $this->query()->where('role', 'customer')->count(),
            'staff' => $this->query()->whereIn('role', ['admin', 'staff'])->count(),
            'active' => $this->query()->where('is_active', 1)->count(),
        ];
    }

    /** @return array{total: int, active: int, suspended: int, blocked: int} */
    public function statusCounts(): array
    {
        return [
            'total' => $this->query()->count(),
            'active' => $this->query()->where('status', 'active')->count(),
            'suspended' => $this->query()->where('status', 'suspended')->count(),
            'blocked' => $this->query()->where('status', 'blocked')->count(),
        ];
    }

    /**
     * Order and subscription totals for a whole page of users in two queries,
     * avoiding an N+1 while the directory lists twenty rows.
     *
     * @param list<int> $userIds
     * @return array<int, array{orders: int, subscriptions: int, spent: float, last_order: string|null}>
     */
    public function summariesFor(array $userIds): array
    {
        $userIds = array_values(array_unique(array_filter(
            array_map('intval', $userIds),
            static fn (int $id): bool => $id > 0
        )));

        if ($userIds === []) {
            return [];
        }

        $placeholders = implode(', ', array_fill(0, count($userIds), '?'));
        $summaries = [];

        foreach ($userIds as $id) {
            $summaries[$id] = [
                'orders' => 0,
                'subscriptions' => 0,
                'spent' => 0.0,
                'last_order' => null,
            ];
        }

        $orders = Database::select(
            "select user_id,
                    count(*) as orders,
                    coalesce(sum(case when payment_status = 'paid' then total else 0 end), 0) as spent,
                    max(created_at) as last_order
               from orders
              where user_id in ($placeholders)
              group by user_id",
            $userIds
        );

        foreach ($orders as $row) {
            $id = (int) ($row['user_id'] ?? 0);
            if (!isset($summaries[$id])) {
                continue;
            }

            $summaries[$id]['orders'] = (int) ($row['orders'] ?? 0);
            $summaries[$id]['spent'] = (float) ($row['spent'] ?? 0);
            $summaries[$id]['last_order'] = $row['last_order'] === null ? null : (string) $row['last_order'];
        }

        $subscriptions = Database::select(
            "select o.user_id, count(*) as subscriptions
               from order_items oi
               inner join orders o on o.id = oi.order_id
              where o.user_id in ($placeholders)
              group by o.user_id",
            $userIds
        );

        foreach ($subscriptions as $row) {
            $id = (int) ($row['user_id'] ?? 0);
            if (isset($summaries[$id])) {
                $summaries[$id]['subscriptions'] = (int) ($row['subscriptions'] ?? 0);
            }
        }

        return $summaries;
    }

    /** Number of plan lines this customer has bought (one line = one subscription). */
    public function subscriptionCount(int $userId): int
    {
        return (int) Database::scalar(
            'select count(*)
               from order_items oi
               inner join orders o on o.id = oi.order_id
              where o.user_id = :user',
            [':user' => $userId]
        );
    }

    /** Write the boolean and its human-readable reason in one place, always together. */
    public function setStatus(int $id, string $status): void
    {
        $this->update($id, [
            'status' => $status,
            'is_active' => $status === 'active' ? 1 : 0,
        ]);
    }

    /** Order totals for the account page. */
    public function orderSummary(int $userId): array
    {
        $row = Database::selectOne(
            'select count(*) as orders,
                    coalesce(sum(case when payment_status = :paid then total else 0 end), 0) as spent
               from orders where user_id = :user',
            [':paid' => 'paid', ':user' => $userId]
        );

        return [
            'orders' => (int) ($row['orders'] ?? 0),
            'spent' => (float) ($row['spent'] ?? 0),
        ];
    }
}
