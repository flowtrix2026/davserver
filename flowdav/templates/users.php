<?php use FlowDAV\Web\App; ?>
<h1>Benutzer</h1>
<section class="card scroll">
  <table>
    <thead><tr><th>Name</th><th>Benutzer</th><th>E-Mail</th><th>Rolle</th><th>Status</th><th><span class="sr">Aktion</span></th></tr></thead>
    <tbody><?php foreach ($users as $u): $on = (int) $u['active'] === 1; ?>
      <tr>
        <td><?= e($u['displayname']) ?></td><td><?= e($u['username']) ?></td><td><?= e($u['email']) ?></td>
        <td><?= e(App::ROLES[$u['role']] ?? $u['role']) ?></td>
        <td><span class="badge<?= $on ? '' : ' off' ?>"><?= $on ? 'aktiv' : 'deaktiviert' ?></span></td>
        <td><?php if ($u['username'] !== $user['username'] && ($u['role'] !== 'superadmin' || $user['role'] === 'superadmin')): ?>
          <form method="post" action="<?= url('users') ?>">
            <input type="hidden" name="csrf" value="<?= e($csrf) ?>"><input type="hidden" name="username" value="<?= e($u['username']) ?>">
            <button name="action" value="<?= $on ? 'disable' : 'enable' ?>"><?= $on ? 'Deaktivieren' : 'Aktivieren' ?></button>
          </form>
          <details><summary>Passwort setzen</summary><form method="post" action="<?= url('users') ?>" class="actions">
            <input type="hidden" name="csrf" value="<?= e($csrf) ?>"><input type="hidden" name="username" value="<?= e($u['username']) ?>">
            <input type="password" name="password" required minlength="12" maxlength="72" autocomplete="new-password" aria-label="Neues Passwort">
            <button name="action" value="password">Setzen</button>
          </form></details>
          <details><summary>Löschen</summary><form method="post" action="<?= url('users') ?>" class="actions">
            <input type="hidden" name="csrf" value="<?= e($csrf) ?>"><input type="hidden" name="username" value="<?= e($u['username']) ?>">
            <span class="muted">Kalender und Kontakte dieser Person werden endgültig gelöscht. Zur Bestätigung „<?= e($u['username']) ?>“ eingeben.</span>
            <input name="confirm" required autocomplete="off" aria-label="Benutzername zur Bestätigung">
            <button class="danger" name="action" value="delete">Endgültig löschen</button>
          </form></details>
        <?php endif ?></td>
      </tr>
    <?php endforeach ?></tbody>
  </table>
</section>
<section class="card">
  <h2>Benutzer hinzufügen</h2>
  <form method="post" action="<?= url('users') ?>" class="grid">
    <input type="hidden" name="csrf" value="<?= e($csrf) ?>"><input type="hidden" name="action" value="create">
    <label>Anzeigename<input name="displayname" required maxlength="80"></label>
    <label>Benutzername<input name="username" required pattern="[a-z0-9][a-z0-9._\-]{1,63}" autocapitalize="none" autocomplete="off"></label>
    <label>E-Mail<input type="email" name="email" required autocomplete="off"></label>
    <label>Rolle<select name="role">
      <?php foreach (App::ROLES as $key => $label): if ($key !== 'superadmin' || $user['role'] === 'superadmin'): ?>
        <option value="<?= e($key) ?>"<?= $key === 'user' ? ' selected' : '' ?>><?= e($label) ?></option>
      <?php endif; endforeach ?>
    </select></label>
    <label>Startpasswort (mindestens 12 Zeichen)<input type="password" name="password" required minlength="12" autocomplete="new-password"></label>
    <div><button class="primary">Anlegen</button></div>
  </form>
</section>
