<?php
declare(strict_types=1);

namespace FlowDAV;

use PDO;

/** Protokoll ohne Passwoerter, Tokens oder Inhalte. */
final class Audit
{
    private const MAX_FAILED_PER_HOUR = 200;
    private const KEEP_FAILED = 7776000; // 90 Tage

    public static function log(PDO $pdo, string $actor, string $action, string $target = ''): void
    {
        // Fehlanmeldungen kann jeder ausloesen: begrenzen, damit sie das Protokoll nicht fluten.
        if ($action === 'login_failed') {
            $pdo->prepare("DELETE FROM fd_audit WHERE action = 'login_failed' AND ts < ?")->execute([time() - self::KEEP_FAILED]);
            $q = $pdo->prepare("SELECT COUNT(*) FROM fd_audit WHERE action = 'login_failed' AND ts > ?");
            $q->execute([time() - 3600]);
            $count = (int) $q->fetchColumn();
            $q->closeCursor();
            if ($count >= self::MAX_FAILED_PER_HOUR) {
                return;
            }
            if ($count === self::MAX_FAILED_PER_HOUR - 1) {
                [$actor, $target] = ['system', 'weitere Fehlversuche dieser Stunde nicht protokolliert'];
            }
        }
        $pdo->prepare('INSERT INTO fd_audit (ts, actor, action, target) VALUES (?, ?, ?, ?)')
            ->execute([time(), substr($actor, 0, 64), $action, substr($target, 0, 190)]);
    }
}
