<?php $asset = static fn (string $file): string => "/$file?v=" . (int) @filemtime(dirname((string) $_SERVER['SCRIPT_FILENAME']) . "/$file"); // nach Updates neu laden ?>
<!doctype html>
<html lang="de" class="theme-<?= e($theme) ?>">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title><?= e($title) ?> · FlowDAV</title>
<meta name="theme-color" content="#0B6F96">
<link rel="stylesheet" href="<?= e($asset('app.css')) ?>">
<?php if ($brand['css']): ?><link rel="stylesheet" href="/?p=brand&amp;v=<?= e($brand['version']) ?>"><?php endif ?>
<link rel="manifest" href="/manifest.webmanifest">
<link rel="apple-touch-icon" href="/icons/icon-180.png">
<link rel="icon" type="image/png" href="/icons/icon-192.png">
<script src="<?= e($asset('app.js')) ?>" defer></script>
</head>
<body>
<a class="skip" href="#main">Zum Inhalt</a>
<header class="top">
  <?php if ($brand['logo']): ?><img class="firmlogo" src="/?p=logo&amp;v=<?= e($brand['version']) ?>" alt="<?= e($brand['name']) ?>"><?php else: ?><span class="logo">Flow<b>DAV</b></span><?php endif ?>
  <span class="org"><?= e($brand['name']) ?></span>
  <span class="spacer"></span>
  <?php if ($user): ?><form method="get" action="/" class="topsearch" role="search"><input type="hidden" name="p" value="search"><input type="search" name="q" minlength="2" maxlength="80" required placeholder="Suchen …" aria-label="Alles durchsuchen"></form><?php endif ?>
  <form method="post" action="<?= url('theme') ?>">
    <input type="hidden" name="csrf" value="<?= e($csrf) ?>">
    <input type="hidden" name="back" value="<?= e(match ($page) { 'contact', 'contact_edit' => 'contacts', 'event' => 'calendar', 'task' => 'tasks', 'folder' => 'folders', 'login', 'message' => 'overview', default => $page }) ?>">
    <?php if ($theme !== 'light'): ?><button class="ghost" name="theme" value="light">Hell</button><?php endif ?>
    <?php if ($theme !== 'dark'): ?><button class="ghost" name="theme" value="dark">Dunkel</button><?php endif ?>
  </form>
  <?php if ($user): ?>
    <span class="who"><?= e($user['displayname']) ?></span>
    <form method="post" action="<?= url('logout') ?>"><input type="hidden" name="csrf" value="<?= e($csrf) ?>"><button class="ghost">Abmelden</button></form>
  <?php endif ?>
</header>
<?php if ($user): ?>
<div class="shell">
  <nav aria-label="Hauptnavigation">
    <?php $nav = ['overview' => 'Übersicht', 'calendar' => 'Kalender', 'contacts' => 'Kontakte', 'tasks' => 'Aufgaben', 'folders' => 'Ordner'];
    if ($user['role'] !== 'guest') { $nav += ['availability' => 'Wer hat Zeit?', 'resources' => 'Räume', 'booking' => 'Buchungslinks', 'mine' => 'Meine Kalender']; }
    $nav += ['extras' => 'Feiertage & Abos'];
    if ($user['role'] !== 'guest') { $nav += ['trash' => 'Papierkorb']; }
    $nav += ['devices' => 'Geräte'];
    if ($isAdmin) { $nav += ['users' => 'Benutzer', 'organisation' => 'Organisation', 'security' => 'Sicherheit']; }
    $nav += ['settings' => 'Einstellungen', 'news' => 'Neuerungen', 'help' => 'Anleitung'];
    foreach ($nav as $key => $label): $active = $page === $key || (str_starts_with($page, 'contact') && $key === 'contacts') || ($page === 'event' && $key === 'calendar') || ($page === 'task' && $key === 'tasks') || ($page === 'folder' && $key === 'folders'); ?>
      <a href="<?= url($key) ?>"<?= $active ? ' class="active" aria-current="page"' : '' ?>><?= icon($key) ?><span><?= e($label) ?></span></a>
    <?php endforeach ?>
  </nav>
  <main id="main">
    <?php if ($flash): ?><p class="notice" role="status"><?= e($flash) ?></p><?php endif ?>
    <?php if ($errorMessage): ?><p class="notice error" role="alert"><?= e($errorMessage) ?></p><?php endif ?>
    <?= $content ?>
  </main>
</div>
<?php else: ?>
<main id="main" class="center"><?= $content ?></main>
<?php endif ?>
<footer class="foot">FlowDAV · von <?php if (is_file(dirname((string) $_SERVER['SCRIPT_FILENAME']) . '/assets/logo.webp')): ?><img class="brandmark" src="/assets/logo.webp" alt="FlowTrix"><?php else: ?>FlowTrix<?php endif ?><?php if ($user): ?> · <a href="<?= url('help') ?>#danke">Aufgebaut auf Baïkal und sabre/dav</a><?php else: ?> · Aufgebaut auf Baïkal und sabre/dav<?php endif ?></footer>
</body>
</html>
