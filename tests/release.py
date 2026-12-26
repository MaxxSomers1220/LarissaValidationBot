from pathlib import Path
import sys, tempfile, shutil
from hashlib import sha256
sys.path.insert(0,str(Path(__file__).resolve().parents[1]/'tools'))
from verify_release import verify
from package import VERSION_FIELDS, release_version

source=Path(sys.argv[1])
pin=sha256((source/'manifest.json').read_bytes()).hexdigest()
verify(source,pin)
files = {name: (source/name).read_bytes() for name in VERSION_FIELDS}
version = release_version(files).encode("ascii")
for name, data in files.items():
    try:
        release_version({**files, name: data.replace(version, b"99.999.999")})
    except ValueError:
        continue
    raise AssertionError("Version drift accepted in " + name)
for scenario in ['pin','manifest','extra','missing','modified','symlink']:
    with tempfile.TemporaryDirectory() as tmp:
        root=Path(tmp)/source.name
        shutil.copytree(source,root)
        file=root/'README.md'
        if scenario=='manifest': (root/'manifest.json').write_text('{}')
        if scenario=='extra': (root/'unexpected.txt').write_text('unexpected')
        if scenario=='missing': file.unlink()
        if scenario=='modified': file.write_text('changed')
        if scenario=='symlink':
            file.unlink()
            file.symlink_to(source.resolve()/'README.md')
        try:
            verify(root,'0'*64 if scenario=='pin' else pin)
        except ValueError:
            continue
        raise AssertionError(scenario)
print('Release verification passed, including six integrity and three version rejection cases')
