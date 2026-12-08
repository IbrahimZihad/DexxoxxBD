<?php

declare(strict_types=1);

use App\Core\Auth;
use App\Core\Env;
use Phinx\Seed\AbstractSeed;

/**
 * Creates the owner account an install needs to reach /admin.
 *
 * The seeder never deletes users and never changes an existing password. If an
 * administrator already exists it does nothing, so running `composer seed` on a
 * live shop is safe. A fresh install must supply SEED_ADMIN_EMAIL and
 * SEED_ADMIN_PASSWORD in .env.
 *
 * Demo staff/customer accounts exist only when SEED_DEMO_DATA=true. They are
 * used by the demo orders and inbox seeders, never by a production install.
 */
final class UserSeeder extends AbstractSeed
{
    public function getDependencies(): array
    {
        return [];
    }

    public function run(): void
    {
        if (!$this->adminExists()) {
            $this->createAdmin();
        }

        if ($this->demoEnabled()) {
            $this->createDemoUsers();
        }
    }

    private function adminExists(): bool
    {
        return $this->fetchRow("select id from users where role = 'admin' limit 1") !== false;
    }

    private function createAdmin(): void
    {
        $email = trim(Env::get('SEED_ADMIN_EMAIL', ''));

        if ($email === '') {
            throw new RuntimeException(
                'No administrator exists and SEED_ADMIN_EMAIL is empty. '
                . 'Set SEED_ADMIN_EMAIL and SEED_ADMIN_PASSWORD in .env before seeding.'
            );
        }

        if ($this->userExists($email)) {
            throw new RuntimeException(
                'SEED_ADMIN_EMAIL (' . $email . ') belongs to an existing non-admin account. '
                . 'Promote that account from the admin panel, or choose a different email.'
            );
        }

        $this->insertUser([
            'name' => trim(Env::get('SEED_ADMIN_NAME', 'Shop Owner')),
            'email' => $email,
            'phone' => trim(Env::get('SEED_ADMIN_PHONE', '')),
            'password_hash' => Auth::hash($this->required('SEED_ADMIN_PASSWORD')),
            'role' => 'admin',
            'status' => 'active',
            'is_active' => 1,
            'marketing_opt_in' => 0,
        ]);
    }

    private function createDemoUsers(): void
    {
        $staffEmail = trim(Env::get('SEED_STAFF_EMAIL', 'demo.staff@dexxozzbd.invalid'));
        $customerEmail = trim(Env::get('SEED_CUSTOMER_EMAIL', 'demo.customer@dexxozzbd.invalid'));
        $suspendedEmail = trim(Env::get('SEED_SUSPENDED_EMAIL', 'demo.suspended@dexxozzbd.invalid'));

        $demoUsers = [
            [
                'name' => 'Demo Staff',
                'email' => $staffEmail,
                'phone' => '',
                'password_env' => 'SEED_STAFF_PASSWORD',
                'role' => 'staff',
                'status' => 'active',
                'is_active' => 1,
                'marketing_opt_in' => 0,
            ],
            [
                'name' => 'Demo Customer',
                'email' => $customerEmail,
                'phone' => '',
                'password_env' => 'SEED_CUSTOMER_PASSWORD',
                'role' => 'customer',
                'status' => 'active',
                'is_active' => 1,
                'marketing_opt_in' => 1,
            ],
            [
                'name' => 'Suspended Demo Customer',
                'email' => $suspendedEmail,
                'phone' => '',
                'password_env' => 'SEED_CUSTOMER_PASSWORD',
                'role' => 'customer',
                'status' => 'suspended',
                'is_active' => 0,
                'marketing_opt_in' => 0,
            ],
        ];

        foreach ($demoUsers as $user) {
            if ($user['email'] === '' || $this->userExists((string) $user['email'])) {
                continue;
            }

            $passwordKey = (string) $user['password_env'];
            unset($user['password_env']);

            $user['password_hash'] = Auth::hash($this->required($passwordKey));
            $this->insertUser($user);
        }
    }

    private function userExists(string $email): bool
    {
        $statement = $this->getAdapter()->getConnection()->prepare(
            'select id from users where email = ? limit 1'
        );
        $statement->execute([$email]);

        return $statement->fetch() !== false;
    }

    /** @param array<string, mixed> $user */
    private function insertUser(array $user): void
    {
        $now = date('Y-m-d H:i:s');
        $user['created_at'] = $now;
        $user['updated_at'] = $now;

        $this->table('users')->insert([$user])->saveData();
    }

    private function demoEnabled(): bool
    {
        return filter_var((string) Env::get('SEED_DEMO_DATA', 'false'), FILTER_VALIDATE_BOOL);
    }

    private function required(string $key): string
    {
        $value = trim(Env::get($key, ''));

        if ($value === '') {
            throw new RuntimeException(
                $key . ' is not set in .env. Add it there, then run "composer seed" again. '
                . 'Seed passwords are never hardcoded in the seeder.'
            );
        }

        if (strlen($value) < 8) {
            throw new RuntimeException($key . ' must be at least 8 characters.');
        }

        return $value;
    }
}
