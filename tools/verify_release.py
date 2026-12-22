"""Verify an extracted release without executing its PHP. Obtain the pin independently."""
from pathlib import Path
from hashlib import sha256
import argparse
import json
import re
from package import FILES

def verify(folder, pin):
    if folder.is_symlink() or not folder.is_dir():
        raise ValueError("Use an extracted release directory")
    allowed=set(FILES)|{"manifest.json"}
    found=set()
    directories={str(Path(name).parent) for name in FILES}
    for item in folder.rglob("*"):
        name=item.relative_to(folder).as_posix()
        if item.is_symlink() or (item.is_dir() and name not in directories):
            raise ValueError("Unexpected directory or symlink")
        if item.is_dir():
            continue
        if name not in allowed or not item.is_file() or not 0<item.stat().st_size<=524288:
            raise ValueError("Unexpected or oversized file")
        found.add(name)
    if found!=allowed:
        raise ValueError("Missing file")
    raw=(folder/"manifest.json").read_bytes()
    if sha256(raw).hexdigest()!=pin:
        raise ValueError("Untrusted manifest")
    manifest=json.loads(raw)
    if folder.name!="larissa_v"+manifest["version"] or set(manifest["files"])!=set(FILES):
        raise ValueError("Release inventory mismatch")
    for name in FILES:
        if sha256((folder/name).read_bytes()).hexdigest()!=manifest["files"][name]:
            raise ValueError("Mismatch in "+name)

if __name__=="__main__":
    parser=argparse.ArgumentParser(description=__doc__)
    parser.add_argument("folder",type=Path)
    parser.add_argument("manifest_sha256")
    args=parser.parse_args()
    try:
        verify(args.folder,args.manifest_sha256)
    except (ValueError,OSError,KeyError,TypeError) as e:
        parser.error(str(e))
    print("All release files match the supplied manifest digest.")
