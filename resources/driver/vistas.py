#!/usr/bin/env python3
"""Mi CV — Driver: vistas previas de imágenes y PDF.

Uso:  vistas.py OPERACION --entrada ARCHIVO --salida DIR [--opciones JSON]
Responde una línea JSON: {"ok": true, ...} o {"ok": false, "error": "..."}.
Se distribuye bajo AGPL-3.0 junto con el motor PDF (ver licencias/HERRAMIENTAS-PDF.md).
"""
from __future__ import annotations

import argparse
import json
import os
import sys
from pathlib import Path

try:
    import resource
    _mb = int(os.environ.get('MICV_DRIVER_MEMORIA_MB', '2048'))
    resource.setrlimit(resource.RLIMIT_AS, (_mb * 1024 * 1024, _mb * 1024 * 1024))
except Exception:  # pragma: no cover
    pass

from PIL import Image, ImageOps

Image.MAX_IMAGE_PIXELS = 400_000_000  # fotos panorámicas grandes sí; bombas de descompresión no
try:
    import pillow_heif  # fotos de iPhone (HEIC/HEIF)
    pillow_heif.register_heif_opener()
except Exception:  # pragma: no cover
    pass

MINI = 640      # miniatura de la cuadrícula
PREVIA = 2400   # imagen para el visor cuando el original es pesado o no se ve en el navegador
NATIVOS = {'JPEG', 'PNG', 'GIF', 'WEBP'}


class ErrorUsuario(Exception):
    pass


def _guardar(im: Image.Image, ruta: Path, lado: int, calidad: int) -> None:
    im = im.copy()
    im.thumbnail((lado, lado), Image.LANCZOS)
    if im.mode not in ('RGB', 'RGBA'):
        im = im.convert('RGBA' if 'A' in im.getbands() or im.mode == 'P' else 'RGB')
    im.save(ruta, 'WEBP', quality=calidad, method=4)


def op_imagen(entrada: str, salida: Path, o: dict) -> dict:
    try:
        with Image.open(entrada) as im:
            formato = im.format
            animada = getattr(im, 'is_animated', False)
            if formato == 'JPEG':
                im.draft('RGB', (PREVIA * 2, PREVIA * 2))  # decodifica más rápido las fotos enormes
            im = ImageOps.exif_transpose(im)
            ancho, alto = im.size
            _guardar(im, salida / 'mini.webp', MINI, 80)
            peso = Path(entrada).stat().st_size
            previa = formato not in NATIVOS or (not animada and (max(ancho, alto) > PREVIA * 1.3 or peso > 4_000_000))
            if previa:
                _guardar(im, salida / 'previa.webp', PREVIA, 86)
    except Image.DecompressionBombError as e:
        raise ErrorUsuario('La imagen es demasiado grande para la vista previa.') from e
    except (OSError, ValueError, SyntaxError) as e:
        raise ErrorUsuario('No se pudo leer la imagen.') from e
    return {'ancho': ancho, 'alto': alto, 'previa': previa, 'formato': formato, 'animada': bool(animada)}


def op_pdf(entrada: str, salida: Path, o: dict) -> dict:
    import fitz
    try:
        doc = fitz.open(entrada, filetype='pdf')  # el almacén guarda los archivos como .bin
    except Exception as e:
        raise ErrorUsuario('No se pudo leer el PDF.') from e
    if doc.needs_pass:
        return {'paginas': None, 'protegido': True}
    if doc.page_count == 0:
        raise ErrorUsuario('El PDF no tiene páginas.')
    p = doc[0]
    escala = MINI / max(p.rect.width, 1)
    pix = p.get_pixmap(matrix=fitz.Matrix(escala, escala), alpha=False)
    Image.frombytes('RGB', (pix.width, pix.height), pix.samples).save(salida / 'mini.webp', 'WEBP', quality=82)
    tamanos = [[round(x.rect.width, 1), round(x.rect.height, 1)] for x in doc][:2000]
    return {'paginas': doc.page_count, 'tamanos': tamanos}


def op_pagina(entrada: str, salida: Path, o: dict) -> dict:
    import fitz
    doc = fitz.open(entrada, filetype='pdf')  # el almacén guarda los archivos como .bin
    if doc.needs_pass:
        raise ErrorUsuario('El PDF está protegido con contraseña.')
    n = int(o.get('pagina', 0))
    if n < 0 or n >= doc.page_count:
        raise ErrorUsuario('Esa página no existe.')
    ancho = max(200, min(2400, int(o.get('ancho', 1200))))
    p = doc[n]
    escala = ancho / max(p.rect.width, 1)
    pix = p.get_pixmap(matrix=fitz.Matrix(escala, escala), alpha=False)
    nombre = f'p{n}-{ancho}.webp'
    Image.frombytes('RGB', (pix.width, pix.height), pix.samples).save(salida / nombre, 'WEBP', quality=84)
    return {'archivo': nombre}


OPS = {'imagen': op_imagen, 'pdf': op_pdf, 'pagina': op_pagina}


def main(argv=None) -> int:
    ap = argparse.ArgumentParser()
    ap.add_argument('operacion')
    ap.add_argument('--entrada', required=True)
    ap.add_argument('--salida', required=True)
    ap.add_argument('--opciones', default='{}')
    a = ap.parse_args(argv)
    try:
        if a.operacion not in OPS:
            raise ErrorUsuario('Operación desconocida.')
        salida = Path(a.salida)
        salida.mkdir(parents=True, exist_ok=True)
        r = OPS[a.operacion](a.entrada, salida, json.loads(a.opciones or '{}'))
        print(json.dumps({'ok': True, **r}, ensure_ascii=False))
        return 0
    except ErrorUsuario as e:
        print(json.dumps({'ok': False, 'error': str(e)}, ensure_ascii=False))
        return 2
    except MemoryError:
        print(json.dumps({'ok': False, 'error': 'El archivo es demasiado grande para la vista previa.'}))
        return 3
    except Exception as e:  # pragma: no cover
        print(f'{type(e).__name__}: {e}', file=sys.stderr)
        print(json.dumps({'ok': False, 'error': 'No se pudo generar la vista previa.'}))
        return 3


if __name__ == '__main__':
    sys.exit(main())
