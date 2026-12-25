<?php $names = ['web_login' => 'Anmeldung (Web)', 'login_failed' => 'Fehlgeschlagene Anmeldung', 'denied' => 'Abgewiesen', 'user_created' => 'Benutzer angelegt',
    'user_enabled' => 'Benutzer aktiviert', 'user_disabled' => 'Benutzer deaktiviert', 'password_set' => 'Passwort gesetzt', 'share' => 'Freigabe',
    'calendar_created' => 'Kalender angelegt', 'addressbook_created' => 'Adressbuch angelegt', 'folder_renamed' => 'Ordner umbenannt',
    'folder_deleted' => 'Ordner gelöscht', 'import' => 'Import', 'export' => 'Export', 'backup_created' => 'Sicherung erstellt', 'restored' => 'Wiederhergestellt', 'migrated' => 'Übernommen',
    '2fa_enabled' => '2FA eingeschaltet', '2fa_disabled' => '2FA ausgeschaltet', 'apppw_created' => 'App-Passwort erzeugt', 'apppw_revoked' => 'App-Passwort widerrufen', 'feed_created' => 'Öffentlicher Link erzeugt', 'feed_removed' => 'Öffentlicher Link entfernt', 'share_personal' => 'Persönliche Freigabe', 'password_reset_sent' => 'Passwort-Link verschickt', 'password_reset' => 'Passwort per Link gesetzt', 'invite_sent' => 'Einladung verschickt', 'trash_restored' => 'Aus Papierkorb wiederhergestellt', 'resource_created' => 'Ressource angelegt', 'booking_link_created' => 'Buchungslink erzeugt', 'booked' => 'Über Buchungslink gebucht', 'user_deleted' => 'Benutzer gelöscht', 'user_export' => 'Daten exportiert', 'settings_mail' => 'E-Mail-Einstellungen geändert', 'settings_brand' => 'Aussehen geändert', 'mail_test' => 'Test-Mail']; ?>
<h1>Sicherheit</h1>
<section class="card">
  <dl>
    <dt>Verbindung</dt><dd><?= $https ? 'HTTPS' : 'ohne Verschlüsselung (nur für lokale Tests)' ?></dd>
    <dt>PHP-Version</dt><dd><?= e(PHP_VERSION) ?></dd>
    <dt>Letzte Sicherung</dt><dd><?= $lastBackup ? e((new DateTimeImmutable('@' . $lastBackup))->setTimezone($zone)->format('d.m.Y H:i')) : 'keine bekannt' ?></dd>
    <dt>Wiederherstellung</dt><dd>nicht geprüft (wird von der Oberfläche nicht gemessen)</dd>
  </dl>
</section>
<section class="card scroll">
  <h2>Protokoll</h2>
  <table>
    <thead><tr><th>Zeit</th><th>Benutzer</th><th>Vorgang</th><th>Betrifft</th></tr></thead>
    <tbody><?php foreach ($entries as $row): ?>
      <tr><td><?= e((new DateTimeImmutable('@' . (int) $row['ts']))->setTimezone($zone)->format('d.m.Y H:i:s')) ?></td><td><?= e($row['actor']) ?></td><td><?= e($names[$row['action']] ?? $row['action']) ?></td><td><?= e($row['target']) ?></td></tr>
    <?php endforeach ?></tbody>
  </table>
  <p><?php if ($current > 1): ?><a href="<?= url('security', ['page' => $current - 1]) ?>">neuere</a> <?php endif ?><?php if ($more): ?><a href="<?= url('security', ['page' => $current + 1]) ?>">ältere</a><?php endif ?></p>
</section>
