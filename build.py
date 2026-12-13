"""Build both installable archives without packaging locally generated files."""
from pathlib import Path
from zipfile import ZIP_DEFLATED, ZipFile, ZipInfo

root = Path(__file__).resolve().parent
plugin = root / 'cookieconsent-loader'


def package(name, files):
    with ZipFile(root / (name + '.zip'), 'w') as archive:
        for path, target in sorted(files):
            entry = ZipInfo(name + '/' + target)
            entry.external_attr = 0o100644 << 16
            archive.writestr(entry, path.read_bytes(), compress_type=ZIP_DEFLATED)


assets = ['admin.css', 'admin.js', 'regions.js', 'consent.js', 'diagnostics.js', 'cookieconsent.config.dist.js']
sources = [plugin / 'cookieconsent-loader.php', *plugin.glob('includes/class-*.php')]
sources.extend(plugin / 'assets' / name for name in assets)
package(plugin.name, [(path, path.relative_to(plugin).as_posix()) for path in sources])
package('ccload-migration', [
    (root / 'migration/ccload-migration.php', 'ccload-migration.php'),
    (plugin / 'includes/class-legacy.php', 'class-legacy.php'),
])
