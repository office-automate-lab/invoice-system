<?php

declare(strict_types=1);

namespace App\Repository;

final class UserRepository extends Repository
{
    public const MAX_FAILED = 5;
    public const LOCK_MINUTES = 15;

    /** @return array<string,mixed>|null */
    public function find(int $id): ?array
    {
        return $this->one('SELECT id, organization_id, email, name, role FROM users WHERE id = :id', ['id' => $id]);
    }

    /** @return array<string,mixed>|null */
    public function findByEmail(string $email): ?array
    {
        return $this->one('SELECT * FROM users WHERE email = :email', ['email' => $email]);
    }

    /** @return list<array<string,mixed>> */
    public function listByOrg(int $orgId): array
    {
        return $this->all(
            'SELECT id, email, name, role, last_login_at, locked_until FROM users WHERE organization_id = :org ORDER BY id',
            ['org' => $orgId]
        );
    }

    public function create(int $orgId, string $email, string $name, string $password, string $role): int
    {
        $this->run(
            'INSERT INTO users (organization_id, email, password_hash, name, role) VALUES (:org, :email, :hash, :name, :role)',
            ['org' => $orgId, 'email' => $email, 'hash' => password_hash($password, PASSWORD_DEFAULT), 'name' => $name, 'role' => $role]
        );
        return (int) $this->pdo->lastInsertId();
    }

    public function emailExists(string $email): bool
    {
        return (bool) $this->scalar('SELECT 1 FROM users WHERE email = :email', ['email' => $email]);
    }

    public function recordFailure(int $id): void
    {
        $this->run(
            // MySQL の UPDATE は左から順に評価されるため、2 つ目の式の failed_login_count は加算後の値
            'UPDATE users SET failed_login_count = failed_login_count + 1,
                locked_until = IF(failed_login_count >= :max, NOW() + INTERVAL :min MINUTE, locked_until)
             WHERE id = :id',
            ['max' => self::MAX_FAILED, 'min' => self::LOCK_MINUTES, 'id' => $id]
        );
    }

    public function recordSuccess(int $id, ?string $rehash): void
    {
        $this->run(
            'UPDATE users SET failed_login_count = 0, locked_until = NULL, last_login_at = NOW()' .
            ($rehash !== null ? ', password_hash = :hash' : '') . ' WHERE id = :id',
            $rehash !== null ? ['hash' => $rehash, 'id' => $id] : ['id' => $id]
        );
    }

    public function updatePassword(int $id, string $password): void
    {
        $this->run('UPDATE users SET password_hash = :hash WHERE id = :id', [
            'hash' => password_hash($password, PASSWORD_DEFAULT), 'id' => $id,
        ]);
    }

    public function passwordHash(int $id): ?string
    {
        $v = $this->scalar('SELECT password_hash FROM users WHERE id = :id', ['id' => $id]);
        return is_string($v) ? $v : null;
    }

    public function unlock(int $orgId, int $id): void
    {
        $this->run(
            'UPDATE users SET failed_login_count = 0, locked_until = NULL WHERE id = :id AND organization_id = :org',
            ['id' => $id, 'org' => $orgId]
        );
    }
}
