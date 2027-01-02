#!/usr/bin/env python3
"""Build or check a deterministic WPSlug candidate ZIP from the Git tree."""

from __future__ import annotations

import argparse
import hashlib
import io
import os
from pathlib import Path, PurePosixPath
import re
import subprocess
import time
import zipfile

PLUGIN_SLUG = "wpslug"
MAIN_FILE = "wpslug.php"
EXPECTED_UPDATE_URI = "https://updates.wenpai.net"

# Runtime tree only. Updates go through includes/class-wenpai-updater.php
# -> updates.wenpai.net. Legacy plugin-update-checker / updatepulse must
# not re-enter the public tree or zip.
RUNTIME_ROOTS = (
    "assets/",
    "includes/",
    "languages/",
    "lib/wenpai-admin-ui/",
    "templates/",
)
RUNTIME_FILES = {"readme.txt", "wpslug.php", "uninstall.php", "LICENSE", "bisheng.json"}
SKIP_FILES = {
    "lib/wenpai-admin-ui/phpcs.xml.dist",
    "lib/wenpai-admin-ui/VENDOR_MANIFEST.sha256",
    "lib/wenpai-admin-ui/scripts/wenpai-admin-lint.py",
}
KIT_SKIP_PREFIXES = (
    "lib/wenpai-admin-ui/scripts/",
    "lib/wenpai-admin-ui/prototypes/",
    "lib/wenpai-admin-ui/docs/",
    "lib/wenpai-admin-ui/tokens/",
    "lib/wenpai-admin-ui/tools/",
)
FORBIDDEN_PREFIXES = (
    "lib/plugin-update-checker/",
    "lib/updatepulse-updater/",
    "tests/",
    "docs/",
    "scripts/",
    "dist/",
    "vendor/",
    "node_modules/",
    ".forgejo/",
    ".github/",
)
REQUIRED_RUNTIME_PATHS = (
    "wpslug.php",
    "uninstall.php",
    "readme.txt",
    "LICENSE",
    "bisheng.json",
    "templates/admin/page.php",
    "includes/class-wenpai-updater.php",
    "includes/class-wpslug-eco-services.php",
    "lib/wenpai-admin-ui/VERSION",
    "lib/wenpai-admin-ui/php/load.php",
    "lib/wenpai-admin-ui/core/load.php",
)


def git(repo: Path, *args: str) -> bytes:
    return subprocess.check_output(("git", "-C", str(repo), *args))


def is_runtime_path(name: str) -> bool:
    if name in SKIP_FILES or name.startswith(KIT_SKIP_PREFIXES) or name.startswith(FORBIDDEN_PREFIXES):
        return False
    parts = name.split("/")
    # PCP hidden_files: never ship .gitkeep / other dotfiles or bytecode caches.
    if any(part.startswith(".") for part in parts) or "__pycache__" in parts:
        return False
    if parts[-1].endswith((".pyc", ".bak", ".map")):
        return False
    return name in RUNTIME_FILES or name.startswith(RUNTIME_ROOTS)


def collect_runtime_files(repo: Path) -> list[str]:
    tracked = {
        entry
        for entry in git(repo, "ls-files", "-z").decode("utf-8").split("\0")
        if entry
    }
    for root_file in RUNTIME_FILES:
        if (repo / root_file).is_file():
            tracked.add(root_file)

    selected = sorted(
        (name for name in tracked if is_runtime_path(name) and (repo / name).is_file()),
        key=lambda item: item.encode("utf-8"),
    )
    for name in selected:
        if name.startswith(FORBIDDEN_PREFIXES) or name.startswith(KIT_SKIP_PREFIXES) or name in SKIP_FILES:
            raise SystemExit(f"refusing forbidden path in zip: {name}")
    if not any(name.startswith("lib/wenpai-admin-ui/") for name in selected):
        raise SystemExit("candidate zip missing lib/wenpai-admin-ui/")
    for req in REQUIRED_RUNTIME_PATHS:
        if req not in selected:
            raise SystemExit(f"candidate zip missing {req}")
    return selected


def validate_metadata(repo: Path, expected_version: str | None = None) -> str:
    plugin = (repo / MAIN_FILE).read_text(encoding="utf-8")
    readme = (repo / "readme.txt").read_text(encoding="utf-8")

    header_match = re.search(r"^Version:\s*(\S+)\s*$", plugin, re.MULTILINE)
    if not header_match:
        raise SystemExit(f"missing Version header in {MAIN_FILE}")
    version = expected_version or header_match.group(1)

    expected = {
        "plugin header": header_match,
        "plugin constant": re.search(r'define\("WPSLUG_VERSION",\s*"([^"]+)"\);', plugin),
        "Stable tag": re.search(r"^Stable tag:\s*(\S+)\s*$", readme, re.MULTILINE),
    }
    for label, match in expected.items():
        actual = match.group(1) if match else "<missing>"
        if actual != version:
            raise SystemExit(f"{label} mismatch: expected {version}, got {actual}")

    requirements = {
        "plugin Requires at least": re.search(r"^Requires at least:\s*(\S+)\s*$", plugin, re.MULTILINE),
        "readme Requires at least": re.search(r"^Requires at least:\s*(\S+)\s*$", readme, re.MULTILINE),
        "plugin Requires PHP": re.search(r"^Requires PHP:\s*(\S+)\s*$", plugin, re.MULTILINE),
        "readme Requires PHP": re.search(r"^Requires PHP:\s*(\S+)\s*$", readme, re.MULTILINE),
        "plugin Tested up to": re.search(r"^Tested up to:\s*(\S+)\s*$", plugin, re.MULTILINE),
        "readme Tested up to": re.search(r"^Tested up to:\s*(\S+)\s*$", readme, re.MULTILINE),
    }
    actual_req = {label: match.group(1) if match else "<missing>" for label, match in requirements.items()}
    if actual_req["plugin Requires at least"] != actual_req["readme Requires at least"]:
        raise SystemExit("WordPress requirement mismatch between plugin header and readme")
    if actual_req["plugin Requires PHP"] != actual_req["readme Requires PHP"]:
        raise SystemExit("PHP requirement mismatch between plugin header and readme")
    if actual_req["plugin Tested up to"] != actual_req["readme Tested up to"]:
        raise SystemExit("Tested up to mismatch between plugin header and readme")

    update_uri = re.search(r"^Update URI:\s*(\S+)\s*$", plugin, re.MULTILINE)
    if not update_uri or update_uri.group(1) != EXPECTED_UPDATE_URI:
        raise SystemExit(f"Update URI must remain {EXPECTED_UPDATE_URI}")

    return version


def zip_datetime(epoch: int) -> tuple[int, int, int, int, int, int]:
    epoch = max(epoch, 315532800)
    utc = time.gmtime(epoch)
    return (utc.tm_year, utc.tm_mon, utc.tm_mday, utc.tm_hour, utc.tm_min, utc.tm_sec - utc.tm_sec % 2)


def write_archive(
    target: Path | io.BytesIO,
    repo: Path,
    files: list[str],
    timestamp: tuple[int, int, int, int, int, int],
) -> list[str]:
    manifest_rows: list[str] = []
    with zipfile.ZipFile(target, "w", compression=zipfile.ZIP_DEFLATED, compresslevel=9) as archive:
        for name in files:
            src = repo / name
            data = src.read_bytes()
            path_in_zip = f"{PLUGIN_SLUG}/{name}"
            info = zipfile.ZipInfo(path_in_zip, timestamp)
            info.create_system = 3
            mode = 0o755 if os.access(src, os.X_OK) else 0o644
            info.external_attr = (mode & 0xFFFF) << 16
            info.compress_type = zipfile.ZIP_DEFLATED
            archive.writestr(info, data, compress_type=zipfile.ZIP_DEFLATED, compresslevel=9)
            manifest_rows.append(f"{hashlib.sha256(data).hexdigest()}  {len(data)}  {path_in_zip}")
    return manifest_rows


def verify_archive(source: Path | io.BytesIO) -> None:
    with zipfile.ZipFile(source, "r") as archive:
        bad_member = archive.testzip()
        if bad_member is not None:
            raise SystemExit(f"corrupt zip member: {bad_member}")
        names = set(archive.namelist())

    prefix = f"{PLUGIN_SLUG}/"
    for entry in names:
        if not entry.startswith(prefix):
            raise SystemExit(f"unexpected zip entry outside {prefix}: {entry}")
        rel = entry[len(prefix):]
        if rel and not is_runtime_path(rel):
            raise SystemExit(f"forbidden path leaked into zip: {entry}")
    for req in REQUIRED_RUNTIME_PATHS:
        if f"{PLUGIN_SLUG}/{req}" not in names:
            raise SystemExit(f"verified zip missing {PLUGIN_SLUG}/{req}")


def main() -> int:
    parser = argparse.ArgumentParser(description=__doc__)
    parser.add_argument("--version", help="Expected plugin version (defaults to wpslug.php Version header).")
    parser.add_argument("-o", "--output", type=Path, help="Explicit output ZIP path.")
    parser.add_argument("--output-dir", default="dist")
    parser.add_argument("--archive-name")
    parser.add_argument("--check", action="store_true", help="Validate metadata and in-memory ZIP only.")
    args = parser.parse_args()

    repo = Path(__file__).resolve().parents[1]
    version = validate_metadata(repo, args.version)
    files = collect_runtime_files(repo)
    head_epoch = int(git(repo, "show", "-s", "--format=%ct", "HEAD").decode("ascii").strip())
    source_date_epoch = int(os.environ.get("SOURCE_DATE_EPOCH", str(head_epoch)))
    timestamp = zip_datetime(source_date_epoch)

    if args.check:
        buf = io.BytesIO()
        write_archive(buf, repo, files, timestamp)
        raw_bytes = buf.getvalue()
        buf.seek(0)
        verify_archive(buf)
        digest = hashlib.sha256(raw_bytes).hexdigest()
        print(f"check=OK plugin={PLUGIN_SLUG} version={version} files={len(files)} sha256={digest}")
        return 0

    if args.output:
        archive_path = args.output
    else:
        archive_name = args.archive_name or f"{PLUGIN_SLUG}-{version}-candidate.zip"
        archive_path = Path(args.output_dir) / archive_name

    archive_path.parent.mkdir(parents=True, exist_ok=True)
    manifest_rows = write_archive(archive_path, repo, files, timestamp)
    verify_archive(archive_path)

    manifest_path = archive_path.parent / f"{PurePosixPath(archive_path.name).stem}.manifest.txt"
    checksum_path = archive_path.parent / f"{archive_path.name}.sha256"
    git_head = git(repo, "rev-parse", "HEAD").decode("ascii").strip()
    manifest_lines = [
        f"# WPSlug {version} package manifest",
        f"# git_head {git_head}",
        f"# source_date_epoch {source_date_epoch}",
        "# sha256  size  path",
        *manifest_rows,
    ]
    manifest_path.write_text("\n".join(manifest_lines) + "\n", encoding="utf-8")
    archive_sha = hashlib.sha256(archive_path.read_bytes()).hexdigest()
    checksum_path.write_text(f"{archive_sha}  {archive_path.name}\n", encoding="ascii")
    print(f"archive={archive_path}")
    print(f"sha256={archive_sha}")
    print(f"manifest={manifest_path}")
    return 0


if __name__ == "__main__":
    raise SystemExit(main())
