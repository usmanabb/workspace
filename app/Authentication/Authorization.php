<?php

declare(strict_types=1);

final class Authorization
{
    private const RANK = ['none' => 0, 'own' => 1, 'assigned' => 2, 'team' => 3, 'all' => 4];
    private static array $scopeCache = [];

    public static function schemaReady(PDO $pdo): bool
    {
        try {
            $pdo->query('SELECT id FROM roles LIMIT 1');
            $pdo->query('SELECT permission_id FROM role_permissions LIMIT 1');
            $pdo->query('SELECT role_id FROM user_roles LIMIT 1');
            return true;
        } catch (Throwable $e) {
            return false;
        }
    }

    public static function scope(PDO $pdo, int $userId, string $permission): string
    {
        $cacheKey = $userId . ':' . $permission;
        if (isset(self::$scopeCache[$cacheKey])) {
            return self::$scopeCache[$cacheKey];
        }
        if (!self::schemaReady($pdo)) {
            return self::$scopeCache[$cacheKey] = 'none';
        }
        $statement = $pdo->prepare(
            'SELECT rp.visibility_scope FROM user_roles ur ' .
            'JOIN roles r ON r.id=ur.role_id AND r.active=1 ' .
            'JOIN role_permissions rp ON rp.role_id=r.id ' .
            'JOIN permissions p ON p.id=rp.permission_id ' .
            'WHERE ur.user_id=? AND p.permission_key=?'
        );
        $statement->execute([$userId, $permission]);
        $best = 'none';
        foreach ($statement->fetchAll(PDO::FETCH_COLUMN) as $scope) {
            if ((self::RANK[$scope] ?? 0) > self::RANK[$best]) {
                $best = $scope;
            }
        }
        return self::$scopeCache[$cacheKey] = $best;
    }

    public static function allows(PDO $pdo, array $user, string $permission, ?array $record = null): bool
    {
        $scope = self::scope($pdo, (int) $user['id'], $permission);
        if ($scope === 'none') {
            return false;
        }
        if ($record === null || $scope === 'all') {
            return true;
        }
        if ($scope === 'own') {
            return isset($record['created_by']) && (int) $record['created_by'] === (int) $user['id'];
        }
        if ($scope === 'assigned') {
            return self::isAssigned($record, (int) $user['id']);
        }
        if ($scope === 'team') {
            if (isset($record['created_by']) && (int) $record['created_by'] === (int) $user['id']) {
                return true;
            }
            if (self::isAssigned($record, (int) $user['id'])) {
                return true;
            }
            if (!empty($record['team_id'])) {
                $statement = $pdo->prepare('SELECT COUNT(*) FROM team_members WHERE user_id=? AND team_id=?');
                $statement->execute([(int) $user['id'], (int) $record['team_id']]);
                if ((int) $statement->fetchColumn() > 0) return true;
            }
            if (!isset($record['created_by'])) {
                return false;
            }
            $statement = $pdo->prepare(
                'SELECT COUNT(*) FROM team_members mine JOIN team_members theirs ON theirs.team_id=mine.team_id ' .
                'WHERE mine.user_id=? AND theirs.user_id=?'
            );
            $statement->execute([(int) $user['id'], (int) $record['created_by']]);
            return (int) $statement->fetchColumn() > 0;
        }
        return false;
    }

    public static function sqlScope(
        PDO $pdo,
        array $user,
        string $permission,
        string $ownerColumn = 'created_by',
        ?string $assignedColumn = null,
        ?string $teamColumn = null
    ): array {
        self::assertColumn($ownerColumn);
        if ($assignedColumn !== null) {
            self::assertColumn($assignedColumn);
        }
        if ($teamColumn !== null) {
            self::assertColumn($teamColumn);
        }
        $scope = self::scope($pdo, (int) $user['id'], $permission);
        if ($scope === 'all') {
            return ['1=1', []];
        }
        if ($scope === 'own') {
            return ["{$ownerColumn}=?", [(int) $user['id']]];
        }
        if ($scope === 'assigned') {
            return $assignedColumn === null
                ? ['0=1', []]
                : ["{$assignedColumn}=?", [(int) $user['id']]];
        }
        if ($scope === 'team') {
            $parts = ["{$ownerColumn} IN (SELECT tm2.user_id FROM team_members tm1 JOIN team_members tm2 ON tm2.team_id=tm1.team_id WHERE tm1.user_id=?)"];
            $params = [(int) $user['id']];
            if ($assignedColumn !== null) {
                $parts[] = "{$assignedColumn}=?";
                $params[] = (int) $user['id'];
            }
            if ($teamColumn !== null) {
                $parts[] = "{$teamColumn} IN (SELECT team_id FROM team_members WHERE user_id=?)";
                $params[] = (int) $user['id'];
            }
            return ['(' . implode(' OR ', $parts) . ')', $params];
        }
        return ['0=1', []];
    }

    public static function roles(PDO $pdo, int $userId): array
    {
        if (!self::schemaReady($pdo)) {
            return [];
        }
        $statement = $pdo->prepare(
            'SELECT r.role_key,r.name FROM user_roles ur JOIN roles r ON r.id=ur.role_id ' .
            'WHERE ur.user_id=? AND r.active=1 ORDER BY r.name'
        );
        $statement->execute([$userId]);
        return $statement->fetchAll();
    }

    public static function clearCache(): void
    {
        self::$scopeCache = [];
    }

    private static function isAssigned(array $record, int $userId): bool
    {
        foreach (['assigned_to', 'assigned_user_id', 'assignee_id', 'account_manager_id'] as $column) {
            if (isset($record[$column]) && (int) $record[$column] === $userId) {
                return true;
            }
        }
        return false;
    }

    private static function assertColumn(string $column): void
    {
        if (!preg_match('/^[A-Za-z_][A-Za-z0-9_.]*$/', $column)) {
            throw new InvalidArgumentException('Unsafe scope column.');
        }
    }
}
