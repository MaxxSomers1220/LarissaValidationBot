"""Build the single REDCap deployment archive from explicitly listed source files."""
import hashlib
import io
import json
from pathlib import Path
import re
import stat
from zipfile import ZipFile, ZIP_DEFLATED, ZipInfo

ROOT = Path(__file__).resolve().parents[1]
# Fixed release date keeps ZIP timestamps independent of the local checkout.
RELEASE_DATE = (2026, 12, 26, 0, 0, 0)
FILES = (
    "requirements.php", "reports.php", "docs/validation-model.md",
    "validation/Archive.php", "validation/EvidenceReader.php", "validation/Export.php",
    "validation/Library.php", "validation/LocalEvidence.php", "validation/Packet.php", "validation/Portal.php",
    "validation/Review.php", "validation/Printer.php", "validation/Workspace.php", "validation/examples.json",
    "validation/print.css", "validation/workspace.css",
    "profiles/SelfCheck.php", "profiles/Branching.php", "profiles/Framework.php", "profiles/Functions.php",
    "profiles.php", "profiles/Console.php", "profiles/Library.php",
    "profiles/Report.php", "profiles/Runs.php", "profiles/Store.php",
    "config.json", "LarissaExternalModule.php", "README.md", "docs/methodology.md",
    "dashboard.php", "run.php", "export.php",
    "assets/larissa.css", "assets/larissa.js",
    "lib/Facts.php", "lib/Evidence.php", "lib/Checks.php", "lib/Controller.php", "lib/Dashboard.php",
    "lib/History.php", "lib/Legacy.php", "lib/Report.php", "lib/Review.php",
)


def source(name):
    path = ROOT / name
    if path.resolve(strict=True) != path or not path.is_file():
        raise ValueError(f"Expected a regular file in the source tree: {name}")
    data = path.read_bytes()
    if not data or b"\x00" in data:
        raise ValueError(f"Expected a nonempty text file: {name}")
    data.decode("utf-8")
    return data


def build():
    content = {name: source(name) for name in sorted(FILES)}
    version = re.search(rb"public const VERSION = '([0-9]+\.[0-9]+\.[0-9]+)';",
                        content["LarissaExternalModule.php"])
    if not version:
        raise ValueError("Missing semantic version")
    prefix = "larissa_v" + version.group(1).decode("ascii")
    config = json.loads(content["config.json"])
    if config["namespace"] != "RigbysCloud\\LarissaExternalModule" or config["framework-version"] != 17:
        raise ValueError("Review the module identity and framework version")
    manifest = {"version":version.group(1).decode("ascii"),
                "files":{name:hashlib.sha256(data).hexdigest() for name,data in content.items()}}
    content["manifest.json"] = (json.dumps(manifest,sort_keys=True,indent=2)+"\n").encode()
    buffer = io.BytesIO()
    dirs = sorted({prefix + "/"} | {prefix + "/" + name.split("/")[0] + "/"
                                    for name in content if "/" in name})
    with ZipFile(buffer, "w") as archive:
        for name in dirs:
            info = ZipInfo(name, RELEASE_DATE)
            info.create_system = 3
            info.external_attr = ((stat.S_IFDIR | 0o755) << 16) | 0x10
            archive.writestr(info, b"")
        for name, data in content.items():
            info = ZipInfo(prefix + "/" + name, RELEASE_DATE)
            info.create_system = 3
            info.external_attr = (stat.S_IFREG | 0o644) << 16
            archive.writestr(info, data, compress_type=ZIP_DEFLATED, compresslevel=9)
    with ZipFile(buffer) as archive:
        if archive.testzip() is not None or len(archive.infolist()) != len(dirs) + len(content):
            raise ValueError("Archive integrity check failed")
        for name, data in content.items():
            if archive.read(prefix + "/" + name) != data:
                raise ValueError("Content mismatch: " + name)
    dist = ROOT / "dist"
    if dist.is_symlink():
        raise ValueError("Expected a local dist directory")
    dist.mkdir(exist_ok=True)
    output = dist / (prefix + ".zip")
    data = buffer.getvalue()
    if output.is_symlink() or (output.exists() and output.read_bytes() != data):
        raise FileExistsError("Move the previous build before making a different archive")
    if not output.exists():
        with output.open("xb") as stream:
            stream.write(data)
    checksums = (hashlib.sha256(data).hexdigest()+"  "+output.name+"\n"+
                 hashlib.sha256(content["manifest.json"]).hexdigest()+"  "+prefix+"/manifest.json\n")
    receipt = dist / (prefix + ".sha256")
    if receipt.is_symlink() or (receipt.exists() and receipt.read_text()!=checksums):
        raise FileExistsError("Conflicting receipt")
    if not receipt.exists():
        with receipt.open("x") as stream:
            stream.write(checksums)
    print(checksums,end="")


if __name__ == "__main__":
    build()
