"""Run the two isolated storage cases with wp-playground-cli on PATH."""
import json
import subprocess
import tempfile
from pathlib import Path
from zipfile import ZipFile

root = Path(__file__).resolve().parents[1]
for capture in (False, True):
    with tempfile.TemporaryDirectory() as directory:
        tmp = Path(directory)
        output = tmp / 'output'
        output.mkdir()
        with ZipFile(root / 'cookieconsent-loader.zip') as archive:
            archive.extractall(tmp)
        plugin = tmp / 'cookieconsent-loader'
        (output / 'storage.php').write_bytes((root / 'tests/storage.php').read_bytes())
        (output / 'locations.php').write_bytes((root / 'tests/locations.php').read_bytes())
        (output / 'updater.php').write_bytes((root / 'tests/updater.php').read_bytes())
        flags = "define('CCLOAD_TEST_CAPTURE',true);" if capture else ''
        steps = [
            {'step': 'runPHP', 'code': "<?php define('CCLOAD_TEST_SITE', true); " + flags + " require '/out/storage.php';"},
            {'step': 'activatePlugin', 'pluginPath': 'cookieconsent-loader/cookieconsent-loader.php'},
            {'step': 'runPHP', 'code': """<?php
                require '/wordpress/wp-load.php';
                $state = CCLOAD_Storage::read();
                if ($state['css'] === 'body {color: green;}' && is_file(CCLOAD_Regions::path($state['regions']['profiles'][0]['id']))) {
                    file_put_contents('/out/report', 'PASS reactivate', FILE_APPEND);
                }"""},
        ]
        blueprint = tmp / 'run.json'
        blueprint.write_text(json.dumps({'steps': steps}))
        subprocess.run(['wp-playground-cli', 'run-blueprint', '--php', '8.4',
                        f'--mount={output}:/out', f'--mount={plugin}:/wordpress/wp-content/plugins/cookieconsent-loader',
                        f'--blueprint={blueprint}'], check=True)
        report = (output / 'report').read_text()
        print('Pre-capture' if capture else 'In-place migration', report, sep='\n')
        if 'FAIL' in report or 'PASS deactivate preserves state' not in report or 'PASS reactivate' not in report:
            raise SystemExit(1)
