<?php
declare(strict_types=1);

function ulEnabled(string $key): bool {
    try {
        $s = db()->prepare('SELECT enabled FROM ap_features WHERE feature = ?');
        $s->execute([$key]);
        $val = $s->fetchColumn();
        return $val !== false && (bool)$val;
    } catch (Throwable $e) {
        return false;
    }
}

/**
 * Returns the admin-configured device/user limit for an unlimited plan.
 * Returns 0 when the service is a normal (non-unlimited) service with NO device limit.
 */
function ulCapacity(string $sid): int {
    if ($sid === '') return 0;
    try {
        $s = db()->prepare('SELECT seats FROM ap_unlimited WHERE service_code = ? LIMIT 1');
        $s->execute([$sid]);
        $val = $s->fetchColumn();
        return ($val !== false && (int)$val > 0) ? (int)$val : 0;
    } catch (Throwable $e) {
        return 0;
    }
}

function ulIsUnlimited(string $sid): bool {
    return ulCapacity($sid) > 0;
}

/**
 * Returns active unlimited plans for sale ONLY when the admin toggle ('unlimited') is enabled.
 */
function ulActivePlans(): array {
    if (!ulEnabled('unlimited')) return [];
    try {
        $st = db()->query(
            'SELECT id, seats, months, price, enabled FROM ap_unlimited_plans ' .
            'WHERE enabled = 1 ORDER BY seats ASC, months ASC'
        );
        return $st ? ($st->fetchAll(PDO::FETCH_ASSOC) ?: []) : [];
    } catch (Throwable $e) {
        return [];
    }
}

function ulFindActivePlan(int $planId): ?array {
    if ($planId <= 0 || !ulEnabled('unlimited')) return null;
    try {
        $st = db()->prepare(
            'SELECT id, seats, months, price, enabled FROM ap_unlimited_plans ' .
            'WHERE id = ? AND enabled = 1 LIMIT 1'
        );
        $st->execute([$planId]);
        $row = $st->fetch(PDO::FETCH_ASSOC);
        return $row ?: null;
    } catch (Throwable $e) {
        return null;
    }
}
