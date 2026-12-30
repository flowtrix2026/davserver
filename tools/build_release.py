#!/usr/bin/env python3
"""Baut das Installationspaket dist/flowdav-<version>.zip aus einer Positivliste."""
import hashlib, pathlib, sys, zipfile

VERSION = "0.6.1"
ROOT = pathlib.Path(__file__).resolve().parent.parent
BAIKAL = ROOT / "Baikal-0.13.1/baikal"
DENY = "# Falls der DocumentRoot falsch gesetzt ist: nichts ausliefern.\nRequire all denied\n"
ALLOW = "Require all granted\n"
CONFIG = """<?php
// Nach config/flowdav.php kopieren und ausfuellen. Nur Platzhalter.
return [
    'vendor_autoload' => __DIR__ . '/../vendor/autoload.php',
    'schema_dir' => __DIR__ . '/../db',
    'allow_insecure_loopback' => false,
    'tenants' => [
        'dav.kunde-muster.de' => [
            'name' => 'Musterfirma',
            'dsn' => 'mysql:host=localhost;dbname=DB-NAME;charset=utf8mb4',
            'user' => 'DB-BENUTZER',
            'password' => 'DB-PASSWORT',
            // Optional, fuer "Passwort vergessen" und Einladungen. 'url' ist die feste Adresse dieser Installation.
            // 'url' => 'https://dav.kunde-muster.de',
            // 'mail' => [
            //     'host' => 'SMTP-SERVER',
            //     'port' => 465,
            //     'security' => 'tls', // oder 'starttls' (Port 587)
            //     'user' => 'SMTP-BENUTZER',
            //     'password' => 'SMTP-PASSWORT',
            //     'from' => 'kalender@kunde-muster.de',
            // ],
        ],
    ],
];
"""


def files():
    for top in ("public", "src", "templates", "bin"):
        yield from ((p, f"{top}/{p.relative_to(ROOT / 'flowdav' / top)}") for p in (ROOT / "flowdav" / top).rglob("*"))
    for lib in ("composer", "psr", "sabre", "symfony", "twig"):
        for p in (BAIKAL / "vendor" / lib).rglob("*"):
            # Von Twig nur die vier Funktionsdateien, die der Autoloader immer laedt; FlowDAV nutzt Twig nicht.
            if lib == "twig" and p.parent.name != "Resources":
                continue
            parts = {x.lower() for x in p.relative_to(BAIKAL / "vendor").parts[:-1]}
            if not parts & {"tests", "test", "examples", "doc", "docs", ".github"} and not (lib == "sabre" and "bin" in parts):
                yield p, f"vendor/{p.relative_to(BAIKAL / 'vendor')}"
    yield BAIKAL / "vendor/autoload.php", "vendor/autoload.php"
    yield BAIKAL / "vendor/twig/twig/LICENSE", "vendor/twig/twig/LICENSE"
    yield ROOT / "docs/HERKUNFT_UND_LIZENZEN.md", "HERKUNFT_UND_LIZENZEN.md"
    for db in ("MySQL", "SQLite"):
        yield BAIKAL / f"Core/Resources/Db/{db}/db.sql", f"db/{db}/db.sql"
    yield BAIKAL / "LICENSE", "LICENSE-Baikal"
    yield ROOT / "LICENSE", "LICENSE"
    yield ROOT / "docs/INSTALLATION_HOSTING.md", "INSTALLATION.md"


LIESMICH = """FlowDAV installieren

1. Diese ZIP-Datei in den Ordner Ihrer (Sub-)Domain laden, EINE EBENE UEBER public_html, und dort entpacken.
2. Ihre Adresse im Browser oeffnen (nur mit https).
3. Den Schluessel aus der Datei config/setup-schluessel.txt eintragen und das Formular ausfuellen.
   Als Datenbank geht MySQL/MariaDB oder, ganz ohne Datenbank beim Hoster, SQLite.

Voraussetzungen: PHP 8.2 oder neuer (pdo_mysql oder pdo_sqlite, mbstring, zlib), HTTPS.
Mehr dazu in INSTALLATION.md.

Fragen und Anregungen: support@flowtrix.de, Betreff "FlowDAV".
"""


def webhosting(source):
    """Zweites Paket zum direkten Entpacken: der Webordner heisst dort public_html."""
    target = source.with_name(source.stem + "-webhosting.zip")
    with zipfile.ZipFile(source) as old, zipfile.ZipFile(target, "w", zipfile.ZIP_DEFLATED) as new:
        for item in old.infolist():
            data = old.read(item)
            if item.filename.startswith("public/"):
                item.filename = "public_html/" + item.filename[len("public/"):]
            new.writestr(item, data)
        new.writestr("LIESMICH.txt", LIESMICH)
    target.with_name(target.name + ".sha256").write_text(f"{hashlib.sha256(target.read_bytes()).hexdigest()}  {target.name}\n")


def main():
    out = ROOT / "dist"
    out.mkdir(exist_ok=True)
    target = out / f"flowdav-{VERSION}.zip"
    with zipfile.ZipFile(target, "w", zipfile.ZIP_DEFLATED) as z:
        for source, name in sorted(files(), key=lambda f: f[1]):
            if source.is_symlink() or not source.is_file() or source.name == ".DS_Store" or (source.name.startswith(".") and name != "public/.htaccess"):
                continue
            z.write(source, name)
        z.writestr(".htaccess", DENY)
        z.writestr("config/flowdav.example.php", CONFIG)
        public = (ROOT / "flowdav/public/.htaccess").read_text()
        names = z.namelist()
        assert "public/.htaccess" in names
    # public/ muss die Sperre aus dem Paketstamm wieder aufheben.
    rewritten = out / "tmp.zip"
    with zipfile.ZipFile(target) as old, zipfile.ZipFile(rewritten, "w", zipfile.ZIP_DEFLATED) as new:
        for item in old.infolist():
            new.writestr(item, ALLOW + public if item.filename == "public/.htaccess" else old.read(item))
    rewritten.replace(target)
    webhosting(target)
    digest = hashlib.sha256(target.read_bytes()).hexdigest()
    (out / f"flowdav-{VERSION}.zip.sha256").write_text(f"{digest}  {target.name}\n")
    print(target.name, len(zipfile.ZipFile(target).namelist()), "Dateien,", target.stat().st_size // 1024, "KB")


if __name__ == "__main__":
    sys.exit(main())
