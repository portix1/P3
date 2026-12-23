#!/usr/bin/env python3
"""Compose the official list of modules and themes, then seal it with the publisher's signature.

  build_catalogue.py compose <catalogue folder> module:share theme:univers-guitare [--note module:share="..."]
      copies the archives into <catalogue folder>/archives/, writes payload.json and to-sign.txt
  (the publisher signs to-sign.txt: openssl dgst -sha256 -sign <key> -out catalogue.sig to-sign.txt)
  build_catalogue.py seal <catalogue folder> catalogue.sig
      writes catalogue.json; check it with tools/check_catalogue.php before anything is pushed

The private key is never read by this tool.
"""
import argparse
import base64
import datetime
import hashlib
import json
from pathlib import Path
import re
import shutil
import subprocess
import xml.etree.ElementTree as ET

from build_module import ROOT, build as build_module
from build_theme import build as build_theme


def numeric(version):
    return re.match(r'\d+(?:\.\d+){1,3}', version).group(0)


def version_key(version):
    return tuple(int(part) for part in numeric(version).split('.'))


def module_folders():
    folders = {}
    for manifest in (ROOT / 'var/modules').glob('*/desc.xml'):
        folders[(ET.parse(manifest).getroot().findtext('Prefix') or '').strip()] = manifest.parent.name
    return folders


def describe(kind, identifier, note):
    if kind == 'module':
        folder = module_folders().get(identifier)
        if folder is None:
            raise ValueError('Unknown module prefix: ' + identifier)
        manifest = ET.parse(ROOT / 'var/modules' / folder / 'desc.xml').getroot()
        archive = build_module(folder)
        entry = {
            'name': manifest.findtext('Name').strip(), 'version': manifest.findtext('Version').strip(),
            'p3_min': numeric((manifest.findtext('MinimumP3') or '1.6.0').strip()), 'php_min': '8.2',
            'extension_contract': (manifest.findtext('ExtensionContract') or '1').strip(),
        }
    elif kind == 'theme':
        manifest = json.loads((ROOT / 'var/templates' / identifier / 'theme.json').read_text(encoding='utf-8'))
        archive = build_theme(identifier)
        entry = {
            'name': manifest['name'], 'version': manifest['version'], 'p3_min': numeric(manifest['p3_min']),
            'php_min': numeric(manifest['php_min']), 'theme_contract': manifest['contract'],
        }
        if manifest.get('p3_max'):
            entry['p3_max'] = numeric(manifest['p3_max'])
        # A site shows this picture before the theme is installed; it travels inside the signed list.
        for picture in (ROOT / 'var/templates' / identifier / 'preview.webp',
                        ROOT / 'var/admin/theme-previews' / (identifier + '.webp')):
            if picture.is_file():
                entry['preview'] = base64.b64encode(picture.read_bytes()).decode()
                break
    else:
        raise ValueError('Expected module:<prefix> or theme:<id>')
    content = archive.read_bytes()
    entry.update(kind=kind, id=identifier, file=archive.name, size=len(content),
                 sha256=hashlib.sha256(content).hexdigest(), notes=note)
    return entry, archive


def published(folder):
    envelope = folder / 'catalogue.json'
    if not envelope.is_file():
        return {'serial': 0, 'packages': []}
    return json.loads(json.loads(envelope.read_text(encoding='utf-8'))['payload'])


def compose(folder, wanted, notes, date=None, commit=None):
    if commit is None:
        if subprocess.check_output(['git', 'status', '--porcelain', '--untracked-files=no'], cwd=ROOT).strip():
            raise ValueError('Commit the changes first: a package names the commit it was built from')
        commit = subprocess.check_output(['git', 'rev-parse', 'HEAD'], cwd=ROOT).decode().strip()
    date = date or datetime.date.today().isoformat()
    previous = published(folder)
    packages = {package['file']: package for package in previous['packages']}
    archives = folder / 'archives'
    archives.mkdir(parents=True, exist_ok=True)
    added = 0
    for item in wanted:
        kind, _, identifier = item.partition(':')
        entry, archive = describe(kind, identifier, notes.get(item, ''))
        newer = [p['version'] for p in packages.values()
                 if p['kind'] == kind and p['id'] == identifier and version_key(p['version']) > version_key(entry['version'])]
        if newer:
            raise ValueError(f'{item}: a newer version is already published ({max(newer, key=version_key)})')
        known = packages.get(entry['file'])
        if known is not None:
            # Same version, same content: a published archive is never replaced.
            if known['sha256'] != entry['sha256']:
                raise ValueError(f'{item}: content changed without a new version number')
            if 'preview' in entry and known.get('preview') != entry['preview']:
                known['preview'] = entry['preview']
                added += 1
            continue
        entry.update(released_at=date, source_commit=commit)
        shutil.copyfile(archive, archives / entry['file'])
        packages[entry['file']] = entry
        added += 1
    if added == 0:
        raise ValueError('Nothing new to publish')
    serial = previous['serial'] + 1
    payload = json.dumps({'schema': 2, 'serial': serial, 'published_at': date,
                          'packages': [packages[name] for name in sorted(packages)]},
                         ensure_ascii=False, indent=1)
    (folder / 'payload.json').write_bytes(payload.encode())
    digest = hashlib.sha256(payload.encode()).hexdigest()
    (folder / 'to-sign.txt').write_bytes(f'{digest}  P3-catalogue-{serial}.json\n'.encode())
    print(f'Catalogue {serial}: {added} package(s) added or completed. Sign {folder}/to-sign.txt')


def seal(folder, signature):
    payload = (folder / 'payload.json').read_bytes().decode()
    envelope = {'format': 1, 'payload': payload, 'signature': base64.b64encode(signature.read_bytes()).decode()}
    (folder / 'catalogue.json').write_bytes(json.dumps(envelope, ensure_ascii=False).encode() + b'\n')
    (folder / 'payload.json').unlink()
    (folder / 'to-sign.txt').unlink()
    print('catalogue.json written. Run: php tools/check_catalogue.php ' + str(folder))


def main():
    parser = argparse.ArgumentParser(description=__doc__, formatter_class=argparse.RawDescriptionHelpFormatter)
    commands = parser.add_subparsers(dest='command', required=True)
    composing = commands.add_parser('compose')
    composing.add_argument('folder', type=Path)
    composing.add_argument('packages', nargs='+')
    composing.add_argument('--note', action='append', default=[], help='module:share=One sentence for the administrator')
    sealing = commands.add_parser('seal')
    sealing.add_argument('folder', type=Path)
    sealing.add_argument('signature', type=Path)
    arguments = parser.parse_args()
    if arguments.command == 'seal':
        seal(arguments.folder, arguments.signature)
    else:
        compose(arguments.folder, arguments.packages, dict(note.split('=', 1) for note in arguments.note))


if __name__ == '__main__':
    main()
