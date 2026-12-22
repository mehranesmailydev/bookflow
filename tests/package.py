"""Verify the ZIP, vendored fonts and contrast pairs used in the public CSS."""
from hashlib import sha256
from pathlib import Path
from zipfile import ZipFile
import re

root = Path(__file__).resolve().parents[1]
dist = root / "dist/bookflow-1.0.1.zip"
pins = {
    "fraunces": "0c1f61f79bbc1ee1676e9e84cc062066b4ec64ed48d29b9a18526da5aeab245b",
    "source-sans-3": "19143dca075972bc84e3fd9eab7416dd40cc565dccb2435a044bdfabe060c7d5",
}
with ZipFile(dist) as package:
    assert package.testzip() is None
    expected = {"bookflow/bookflow.php", "bookflow/LICENSE"}
    for folder in ("assets", "includes"):
        for path in (root / folder).rglob("*"):
            if path.is_file():
                expected.add("bookflow/" + path.relative_to(root).as_posix())
    assert set(package.namelist()) == expected
    for name in expected:
        data = package.read(name)
        assert data == (root / name.removeprefix("bookflow/")).read_bytes(), name
        assert b"DB_PASSWORD" not in data and b"127.0.0.1:18472" not in data, name
    for font, digest in pins.items():
        data = package.read(f"bookflow/assets/fonts/{font}-latin-wght-normal.woff2")
        assert sha256(data).hexdigest() == digest
        assert b"SIL OPEN FONT LICENSE" in package.read(f"bookflow/assets/fonts/{font}-OFL.txt")

css = (root / "assets/bookflow.css").read_text(encoding="utf-8")
colors = dict(re.findall(r"--bf-([\w-]+): #([0-9a-f]{6})", css))


def luminance(name):
    value = colors.get(name, name)
    assert value in css or value == "ffffff"
    rgb = [v / 255 for v in bytes.fromhex(value)]
    linear = [v / 12.92 if v <= .04045 else ((v + .055) / 1.055) ** 2.4 for v in rgb]
    return sum(v * w for v, w in zip(linear, (.2126, .7152, .0722)))


def contrast(foreground, background, minimum=4.5):
    low, high = sorted([luminance(foreground), luminance(background)])
    ratio = (high + .05) / (low + .05)
    assert ratio >= minimum, (foreground, background, ratio)
    return ratio


text = [contrast(*pair) for pair in [
    ("ink", "stock"), ("accent", "stock"), ("ffffff", "accent"), ("ffffff", "alert"),
    ("muted", "e8edff"), ("5f6987", "paper"), ("alert", "ffebe7"), ("accent", "e5ebff"),
    ("525e7a", "e6e9f4"), ("6c495e", "stock"), ("404f7c", "d3dbf6"), ("5c6684", "stock"),
]]
edge = min(contrast("edge", bg, 3) for bg in ("stock", "paper", "e8edff"))
print(f"PASS  package and fonts. Minimum sampled text {min(text):.2f}:1, control borders {edge:.2f}:1")
