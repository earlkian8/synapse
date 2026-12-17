"""Draw the image résumés of the benchmark (no text layer) from resumes/resumes.json.

    python resources/benchmark/make_resume_images.py

scanned: a grey, slightly tilted page saved as a PDF; photo: a phone-style photo with
shading, tilt and blur, saved as a PDF; image: a plain PNG. Every person is fictitious.
"""

from __future__ import annotations

import json
import random
from pathlib import Path

from PIL import Image, ImageDraw, ImageFilter, ImageFont

DIR = Path(__file__).resolve().parent / "resumes"
FONT = "C:/Windows/Fonts/arial.ttf"
BOLD = "C:/Windows/Fonts/arialbd.ttf"


def page(p: dict) -> Image.Image:
    img = Image.new("RGB", (1240, 1754), "white")
    d = ImageDraw.Draw(img)
    big, head, body = ImageFont.truetype(BOLD, 52), ImageFont.truetype(BOLD, 32), ImageFont.truetype(FONT, 27)
    y = 90
    d.text((90, y), f"{p['first_name']} {p['last_name']}".upper(), font=big, fill="black")
    y += 80
    d.text((90, y), f"{p['email']}   |   {p['phone']}   |   Zamboanga City", font=body, fill="black")
    y += 80

    def section(title: str, lines: list[str]):
        nonlocal y
        d.text((90, y), title, font=head, fill="black")
        y += 46
        d.line((90, y, 1150, y), fill="black", width=2)
        y += 16
        for line in lines:
            d.text((110, y), line, font=body, fill="black")
            y += 40
        y += 24

    section("WORK EXPERIENCE", [s for j in p["jobs"] for s in (f"{j[1]} - {j[0]}", f"{j[2]} to {j[3]}", "")])
    section("EDUCATION", [p["degree"], f"{p['school']}, {p['year']}"])
    section("SKILLS", ["Teamwork, safety compliance, reporting, problem solving"])
    return img


def scanned(img: Image.Image) -> Image.Image:
    img = img.convert("L").rotate(0.8, expand=True, fillcolor=235)
    noise = Image.effect_noise(img.size, 18)
    return Image.blend(img, noise, 0.12).convert("RGB")


def photo(img: Image.Image) -> Image.Image:
    img = img.rotate(-2.5, expand=True, fillcolor=(120, 110, 100)).filter(ImageFilter.GaussianBlur(1.1))
    shade = Image.linear_gradient("L").resize(img.size).point(lambda v: 150 + v // 3)
    return Image.composite(img, Image.new("RGB", img.size, (60, 55, 50)), shade)


def specimen_id() -> Image.Image:
    """A made-up identity card marked SPECIMEN, for the government ID check (G-01)."""
    img = Image.new("RGB", (1012, 638), (214, 228, 240))
    d = ImageDraw.Draw(img)
    d.text((40, 30), "SPECIMEN IDENTIFICATION CARD (FICTITIOUS)", font=ImageFont.truetype(BOLD, 34), fill="navy")
    body = ImageFont.truetype(FONT, 30)
    for i, line in enumerate(["Surname: VILLANUEVA", "Given name: MARK", "ID No.: 0000-1111-2222", "Date of birth: 1999/01/01",
                              "Address: Zamboanga City"]):
        d.text((330, 130 + i * 56), line, font=body, fill="black")
    d.rectangle((40, 130, 290, 430), outline="black", width=3)
    d.text((300, 520), "SPECIMEN - NOT A REAL DOCUMENT", font=ImageFont.truetype(BOLD, 30), fill=(170, 0, 0))
    return img


random.seed(7)
specimen_id().save(DIR / "g01-specimen-id.png", "PNG")
print("wrote g01-specimen-id.png")
for p in json.loads((DIR / "resumes.json").read_text(encoding="utf-8")):
    if p["layout"] == "scanned":
        scanned(page(p)).save(DIR / p["file"], "PDF", resolution=150)
    elif p["layout"] == "photo":
        photo(page(p)).save(DIR / p["file"], "PDF", resolution=150)
    elif p["layout"] == "image":
        page(p).save(DIR / p["file"], "PNG")
    else:
        continue
    print("wrote", p["file"])
