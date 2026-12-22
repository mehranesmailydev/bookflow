"""Build the installable plugin from a positive list with stable file metadata."""
from pathlib import Path
from zipfile import ZIP_DEFLATED, ZipFile, ZipInfo
import re

root = Path(__file__).resolve().parents[1]
version = re.search(r"Version: ([0-9.]+)", (root / "bookflow.php").read_text()).group(1)
target = root / "dist" / f"bookflow-{version}.zip"
target.parent.mkdir(exist_ok=True)
paths = [root / name for name in ("bookflow.php", "LICENSE")]
for pattern in ("includes/*.php", "assets/*.css", "assets/*.js", "assets/*.svg",
                "assets/fonts/*.woff2", "assets/fonts/*.txt"):
    paths.extend(root.glob(pattern))
with ZipFile(target, "w") as archive:
    for path in sorted(paths):
        name = path.relative_to(root).as_posix()
        info = ZipInfo(f"bookflow/{name}", date_time=(2026, 1, 1, 0, 0, 0))
        info.external_attr = 0o100644 << 16
        archive.writestr(info, path.read_bytes(), compress_type=ZIP_DEFLATED, compresslevel=9)
print(target.name)
