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
RELEASE_DATE = (2026, 12, 27, 0, 0, 0)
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
    "lib/Facts.php", "lib/Evidence.php", "lib/Checks.php", "lib/Controller.php", "lib/SiteSetup.php", "lib/SystemVerification.php", "lib/Dashboard.php", "lib/Download.php",
    "lib/History.php", "lib/Legacy.php", "lib/Report.php", "lib/Review.php",
)
VERSION_FIELDS = {
    "LarissaExternalModule.php": b"public const VERSION",
    "profiles/Library.php": b"const VERSION",
    "validation/Packet.php": b"private const VERSION",
}


def release_version(content):
    versions = set()
    for name, field in VERSION_FIELDS.items():
        matches = re.findall(rb"^[ \t]*" + field + rb"\s*=\s*'(\d+\.\d+\.\d+)';", content[name], re.M)
        if len(matches) != 1:
            raise ValueError(f"Expected one semantic version in {name}")
        versions.add(matches[0])
    if len(versions) != 1:
        raise ValueError("Module, profile and packet versions must match")
    return versions.pop().decode("ascii")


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
    version = release_version(content)
    prefix = "larissa_v" + version
    config = json.loads(content["config.json"])
    if config["namespace"] != "RigbysCloud\\LarissaExternalModule" or config["framework-version"] != 17:
        raise ValueError("Review the module identity and framework version")
    manifest = {"version":version,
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
    checksums = (hashlib.sha256(data).hexdigest()+"  "+output.name+"\n"+
                 hashlib.sha256(content["manifest.json"]).hexdigest()+"  "+prefix+"/manifest.json\n")
    artifacts = {output: data, output.with_suffix(".sha256"): checksums.encode("ascii")}
    # Check both destinations before writing either file.
    for path, payload in artifacts.items():
        if path.is_symlink() or (path.exists() and path.read_bytes() != payload):
            raise FileExistsError(f"Move the previous build before replacing {path.name}")
    for path, payload in artifacts.items():
        if not path.exists():
            with path.open("xb") as stream:
                stream.write(payload)
    print(checksums,end="")


if __name__ == "__main__":
    build()
