# SPDX-FileCopyrightText: 2026 Tripbook contributors
# SPDX-License-Identifier: AGPL-3.0-or-later
"""Writes the small test photos of tests/fixtures/trip (synthetic images and positions).

Run with: python3 tests/fixtures/trip/make.py
"""
from pathlib import Path

from fractions import Fraction

from PIL import Image

HERE = Path(__file__).parent
EXIF_IFD = 0x8769
GPS_IFD = 0x8825
DATE_TIME_ORIGINAL = 0x9003


def dms(value: float) -> tuple:
    degrees = int(value)
    minutes = int((value - degrees) * 60)
    seconds = round(((value - degrees) * 60 - minutes) * 60 * 100)
    return (Fraction(degrees), Fraction(minutes), Fraction(seconds, 100))


def photo(name: str, colour: str, taken: str, position: tuple | None) -> None:
    image = Image.new('RGB', (64, 48), colour)
    exif = Image.Exif()
    exif.get_ifd(EXIF_IFD)[DATE_TIME_ORIGINAL] = taken
    if position is not None:
        lat, lon = position
        gps = exif.get_ifd(GPS_IFD)
        gps[1] = 'N' if lat >= 0 else 'S'
        gps[2] = dms(abs(lat))
        gps[3] = 'E' if lon >= 0 else 'W'
        gps[4] = dms(abs(lon))
    image.save(HERE / name, 'JPEG', exif=exif)


photo('day1-geotagged.jpg', 'steelblue', '2026:08:12 23:59:00', (64.1355, -21.8954))
photo('day2-geotagged.jpg', 'seagreen', '2026:08:13 00:01:00', (63.5321, -19.5114))
photo('day2-no-position.jpg', 'darkorange', '2026:08:13 12:30:00', None)


def heic_photo(name: str, colour: str, taken: str, position: tuple) -> None:
    """A HEIC like a phone writes it: PHP's exif extension cannot read these."""
    import pillow_heif

    image = Image.new('RGB', (64, 48), colour)
    exif = Image.Exif()
    exif.get_ifd(EXIF_IFD)[DATE_TIME_ORIGINAL] = taken
    lat, lon = position
    gps = exif.get_ifd(GPS_IFD)
    gps[1] = 'N' if lat >= 0 else 'S'
    gps[2] = dms(abs(lat))
    gps[3] = 'E' if lon >= 0 else 'W'
    gps[4] = dms(abs(lon))
    pillow_heif.from_pillow(image).save(HERE / name, exif=exif.tobytes(), quality=40)


heic_photo('day3-geotagged.heic', 'indianred', '2026:08:14 09:15:00', (64.3271, -20.1199))
