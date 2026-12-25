# Herkunft und Lizenzen

FlowDAV von FlowTrix baut auf freier Software auf. Stand 25.12.2026. Keine Rechtsberatung.

## Herkunft
- **Baïkal 0.13.1**, CalDAV-/CardDAV-Server, Lizenz **GPL-3.0**. Quelle: https://github.com/sabre-io/Baikal
  (Release-ZIP). Die Dateien sind unverändert;
  die Copyright-Hinweise stehen in den Dateiköpfen und in `LICENSE`.
- **sabre/dav** und die weiteren Bibliotheken liegen unverändert in Baïkals `vendor/`.

## Danke
FlowDAV gäbe es nicht ohne die Menschen, die das Fundament gebaut und frei zur Verfügung gestellt haben:
- **Baïkal:** begonnen von Jérôme Schneider (Net Gusto) und fruux, heute von Freiwilligen weiterentwickelt.
- **sabre/dav** und die sabre-Bibliotheken: Evert Pot, Dominik Tobschall, Ivan Enderlin, Markus Staab und alle Mitwirkenden; Copyright unter anderem fruux GmbH.
- **Twig:** Fabien Potencier, Armin Ronacher und das Twig-Team. Dazu die Projekte Symfony, PHP-FIG und Composer.

FlowDAV ist ein eigenes Projekt von FlowTrix und wird von den Genannten weder betreut noch empfohlen.

## Was das Installationspaket davon enthält
| Bestandteil | Version | Lizenz |
|---|---|---|
| Datenbankschema aus Baïkal (`db/`) | 0.13.1 | GPL-3.0 (`LICENSE-Baikal`) |
| sabre/dav | 4.7.1 | BSD-3-Clause |
| sabre/event, http, uri, vobject, xml | 5.1.9, 5.1.13, 2.3.4, 4.6.1, 2.2.11 | BSD-3-Clause |
| psr/log | 3.0.2 | MIT |
| symfony/deprecation-contracts, polyfill-ctype, polyfill-mbstring, yaml | 3.8.1, 1.37.0, 1.44.1, 7.4.25 | MIT |
| twig/twig (nur vier Funktionsdateien) | 3.31.1 | BSD-3-Clause |
| Composer-Autoloader | – | MIT |
| Open-Iconic-Symbole in `sabre/dav` | – | siehe `ICON-LICENSE` dort |

Die Lizenztexte liegen jeweils im Ordner der Bibliothek unter `vendor/`.

## Eigener Teil
`flowdav/` und `tools/` sind für FlowDAV neu geschrieben, die Symbole der Oberfläche selbst gezeichnet. Farben und
Schriftbild folgen flowtrix.de; Logo und Schriftdateien sind nicht enthalten. Baïkals Verwaltungsoberfläche wird nicht
verwendet.

## Lizenz von FlowDAV
Copyright (C) 2026 FlowTrix

FlowDAV ist freie Software: Du darfst es unter den Bedingungen der **GNU General Public License, Version 3** (`LICENSE`)
weitergeben und ändern. Es kommt ohne jede Gewährleistung.

## Logo und Schriften
Logo und Schriftdateien sind nicht enthalten; FlowDAV nutzt ohne sie Systemschriften. Der Name und das Logo von FlowTrix
sind Kennzeichen von FlowTrix und nicht Teil der Lizenz.
