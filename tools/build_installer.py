#!/usr/bin/env python3
"""Check the stand-alone installer and write what the publisher signs: dist/p3-installer.php and its checksum."""
import hashlib
from pathlib import Path
import re

ROOT = Path(__file__).resolve().parent.parent


def build():
    source = (ROOT / 'installer/p3-installer.php').read_bytes()
    text = source.decode('utf-8')
    version = re.search(r"^const P3I_VERSION = '(\d+\.\d+\.\d+)';", text, re.MULTILINE)
    if version is None:
        raise RuntimeError('P3I_VERSION is missing')
    key = (ROOT / 'src/Maintenance/core-release-public.pem').read_text().strip()
    if key not in text.replace('\r\n', '\n'):
        raise RuntimeError('The installer does not carry the publisher key of the engine')
    # A test copy points elsewhere: never publish one.
    for expected in ("const P3I_SCHEME = 'https';", "const P3I_HOSTS = array('github.com', '.githubusercontent.com');",
                     'https://github.com/portix1/P3/releases/',
                     'https://raw.githubusercontent.com/portix1/P3-Extensions/main/'):
        if expected not in text:
            raise RuntimeError('Unexpected download address or scheme')
    output = ROOT / 'dist'
    output.mkdir(exist_ok=True)
    (output / 'p3-installer.php').write_bytes(source)
    checksum = hashlib.sha256(source).hexdigest() + '  p3-installer.php\n'
    (output / f'p3-installer-{version.group(1)}.sha256').write_bytes(checksum.encode('ascii'))
    print(f'p3-installer {version.group(1)}: {len(source)} bytes, {checksum.split()[0]}')


if __name__ == '__main__':
    build()
