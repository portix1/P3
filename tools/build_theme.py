#!/usr/bin/env python3
"""Build a reproducible ZIP of a theme: tracked files only, matching the inventory of theme.json."""
import argparse
import hashlib
import json
import re
import stat
import subprocess
import zipfile

from build_module import ROOT


def build(theme):
    if not re.fullmatch(r'[a-z0-9][a-z0-9-]{0,62}', theme):
        raise ValueError('Invalid theme id')
    folder = ROOT / 'var/templates' / theme
    manifest = json.loads((folder / 'theme.json').read_text(encoding='utf-8'))
    version = manifest.get('version', '')
    if manifest.get('id') != theme or manifest.get('kind') != 'theme' or not re.fullmatch(r'\d+\.\d+\.\d+', version):
        raise ValueError('Invalid theme manifest')
    result = subprocess.run(['php', str(ROOT / 'tools/validate_theme.php'), theme], capture_output=True, text=True)
    print(result.stdout, end='')
    if result.returncode != 0:
        raise ValueError('Theme does not follow the theme contract')
    prefix = 'var/templates/' + theme + '/'
    tracked = subprocess.check_output(['git', 'ls-files', '-z', '--', prefix], cwd=ROOT).decode().split('\0')
    names = sorted(name[len(prefix):] for name in tracked if name.startswith(prefix))
    declared = set(manifest['files']) | {'theme.json'}
    if set(names) != declared:
        raise ValueError('theme.json inventory differs from tracked files: ' + ', '.join(sorted(set(names) ^ declared)))
    for name, digest in manifest['files'].items():
        file = folder / name
        if file.is_symlink() or not stat.S_ISREG(file.lstat().st_mode) or hashlib.sha256(file.read_bytes()).hexdigest() != digest:
            raise ValueError('File differs from the inventory: ' + name)
    output = ROOT / 'dist'
    output.mkdir(exist_ok=True)
    archive = output / f'P3-theme-{theme}-{version}.zip'
    with zipfile.ZipFile(archive, 'w', zipfile.ZIP_DEFLATED, compresslevel=9) as package:
        for name in names:
            info = zipfile.ZipInfo(theme + '/' + name, (1980, 1, 1, 0, 0, 0))
            info.create_system = 3
            info.compress_type = zipfile.ZIP_DEFLATED
            info.external_attr = 0o100644 << 16
            package.writestr(info, (folder / name).read_bytes(), compress_type=zipfile.ZIP_DEFLATED, compresslevel=9)
    print(f'{archive.name}: {len(names)} files, {archive.stat().st_size} bytes')
    return archive


if __name__ == '__main__':
    parser = argparse.ArgumentParser()
    parser.add_argument('theme')
    build(parser.parse_args().theme)
