# Schriften für den PDF-Export

DejaVu Sans 2.37, normal und fett, im Format von TCPDF 7 (`tc-lib-pdf-font`). TCPDF 7 liefert keine Schriften mehr mit
und liest die Dateien von TCPDF 6 nicht. Lizenz: `LICENSES/LicenseRef-DejaVu.txt`.

Geladen werden sie über `lib/Service/Export/TcpdfLoader.php`.

## Neu erzeugen

Nötig nur, wenn TCPDF das Format ändert oder eine neue DejaVu-Version übernommen wird. `DejaVuSans.ttf` und
`DejaVuSans-Bold.ttf` stammen aus `dejavu-fonts-ttf-2.37.tar.bz2` von
<https://github.com/dejavu-fonts/dejavu-fonts/releases/tag/version_2_37>
(SHA-256 `fa9ca4d13871dd122f61258a80d01751d603b4d3ee14095d65453b4e846e17d7`). Die alten Dateien vorher löschen, dann im
App-Ordner:

```bash
composer install --no-dev
php -r 'require "vendor/autoload.php"; foreach (["DejaVuSans", "DejaVuSans-Bold"] as $f) { new \Com\Tecnick\Pdf\Font\Import("/pfad/zu/$f.ttf", getcwd() . "/fonts/", "TrueTypeUnicode"); }'
```
