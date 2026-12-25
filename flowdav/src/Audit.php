<?php
declare(strict_types=1);

namespace FlowDAV;

use PDO;

/** Protokoll ohne Passwoerter, Tokens oder Inhalte. */
final class Audit
{
    public static function log(PDO $pdo, string $actor, string $action, string $target = ''): void
    {
        $pdo->prepare('INSERT INTO fd_audit (ts, actor, action, target) VALUES (?, ?, ?, ?)')
            ->execute([time(), substr($actor, 0, 64), $action, substr($target, 0, 190)]);
    }
}
