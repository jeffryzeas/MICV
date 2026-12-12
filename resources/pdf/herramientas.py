#!/usr/bin/env python3
"""Mi CV — Herramientas PDF.

Uso:  herramientas.py OPERACION --salida DIR [--entrada ARCHIVO ...] [--opciones JSON]

Imprime en la salida estándar una sola línea JSON:
  {"ok": true, "archivos": ["nombre.pdf", ...], ...datos extra}
  {"ok": false, "error": "mensaje para mostrar al usuario"}

Usa PyMuPDF (AGPL-3.0) y pdf2docx (GPL-3.0); este archivo se distribuye bajo
la licencia AGPL-3.0 (ver licencias/HERRAMIENTAS-PDF.md).
"""
from __future__ import annotations

import argparse
import json
import os
import re
import shutil
import subprocess
import sys
import tempfile
import zipfile
from pathlib import Path

try:
    import resource
except ImportError:  # pragma: no cover - Windows
    resource = None

import fitz  # PyMuPDF

MAX_PAGINAS = int(os.environ.get('MICV_PDF_MAX_PAGINAS', '500'))
MAX_MEGAPIXELES = 80  # tope por imagen exportada, para no agotar la memoria
TAMANOS = {'carta': fitz.paper_rect('letter'), 'a4': fitz.paper_rect('a4'), 'oficio': fitz.paper_rect('legal')}
POSICIONES = {'arriba-izquierda', 'arriba-centro', 'arriba-derecha', 'abajo-izquierda', 'abajo-centro', 'abajo-derecha'}
INTERLINEADO = 1.25  # igual que el editor (line-height de .pdf-txt)
FUENTES = {'helv': 'helv', 'tiro': 'tiro', 'cour': 'cour', 'helv-negrita': 'hebo', 'tiro-negrita': 'tibo'}
IMAGENES = {'.jpg', '.jpeg', '.png', '.webp', '.bmp', '.gif', '.tif', '.tiff'}
OFIMATICA = {'.doc', '.docx', '.odt', '.rtf', '.txt', '.csv', '.xls', '.xlsx', '.ods', '.ppt', '.pptx', '.odp'}


class ErrorUsuario(Exception):
    """Error que se puede mostrar tal cual a la persona."""


# ─────────────────────────── utilidades ───────────────────────────

def limitar_recursos() -> None:
    if resource is None:
        return
    mb = int(os.environ.get('MICV_PDF_MEMORIA_MB', '2048'))
    try:
        resource.setrlimit(resource.RLIMIT_AS, (mb * 1024 * 1024, mb * 1024 * 1024))
    except (ValueError, OSError):
        pass


def abrir_pdf(ruta: str, clave: str | None = None) -> fitz.Document:
    try:
        doc = fitz.open(ruta)
    except Exception as e:  # archivo dañado o que no es PDF
        raise ErrorUsuario('No se pudo leer el PDF: el archivo está dañado o no es un PDF.') from e
    if not doc.is_pdf:
        raise ErrorUsuario('El archivo no es un PDF.')
    if doc.needs_pass:
        if not clave or not doc.authenticate(clave):
            raise ErrorUsuario('El PDF está protegido con contraseña. Quítela primero con «Quitar contraseña».' if not clave else 'La contraseña del PDF no es correcta.')
    if doc.page_count == 0:
        raise ErrorUsuario('El PDF no tiene páginas.')
    if doc.page_count > MAX_PAGINAS:
        raise ErrorUsuario(f'El PDF tiene {doc.page_count} páginas; el máximo es {MAX_PAGINAS}.')
    return doc


def rangos(texto: str | None, total: int) -> list[int]:
    """«1-3,5,8-» → índices desde 0. Vacío o «todas» = todas las páginas."""
    texto = (texto or '').strip().lower().replace(' ', '')
    if texto in ('', 'todas', 'todo'):
        return list(range(total))
    paginas: list[int] = []
    for parte in texto.split(','):
        if not parte:
            continue
        m = re.fullmatch(r'(\d*)-(\d*)|(\d+)', parte)
        if not m:
            raise ErrorUsuario(f'No entiendo «{parte}». Use números y rangos como 1-3,5.')
        if m.group(3):
            ini = fin = int(m.group(3))
        else:
            ini = int(m.group(1) or 1)
            fin = int(m.group(2) or total)
        if ini < 1 or fin > total or ini > fin:
            raise ErrorUsuario(f'El rango «{parte}» no existe: el documento tiene {total} páginas.')
        paginas.extend(range(ini - 1, fin))
    if not paginas:
        raise ErrorUsuario('Indique al menos una página.')
    return paginas


def color(hexa: str | None, defecto=(0, 0, 0)) -> tuple[float, float, float]:
    m = re.fullmatch(r'#?([0-9a-fA-F]{6})', (hexa or '').strip())
    if not m:
        return defecto
    v = m.group(1)
    return tuple(int(v[i:i + 2], 16) / 255 for i in (0, 2, 4))


def numero(valor, defecto: float, minimo: float, maximo: float) -> float:
    try:
        v = float(valor)
    except (TypeError, ValueError):
        return defecto
    return max(minimo, min(maximo, v))


def guardar(doc: fitz.Document, ruta: Path, **extra) -> None:
    doc.save(str(ruta), garbage=3, deflate=True, **extra)


def empaquetar(rutas: list[Path], destino: Path) -> Path:
    with zipfile.ZipFile(destino, 'w', zipfile.ZIP_DEFLATED) as z:
        for r in rutas:
            z.write(r, r.name)
    for r in rutas:
        r.unlink(missing_ok=True)
    return destino


def base(nombre: str) -> str:
    """Nombre de archivo seguro a partir del original."""
    stem = Path(nombre).stem
    stem = re.sub(r'[^\w\-. ]+', '', stem, flags=re.UNICODE).strip(' .') or 'documento'
    return stem[:80]


# ─────────────────────────── operaciones ───────────────────────────

def op_info(entradas, salida, o):
    doc = abrir_pdf(entradas[0], o.get('clave'))
    paginas = []
    for p in doc:
        r = p.rect  # en PyMuPDF, rect ya es el tamaño tal como se ve (con el giro aplicado)
        paginas.append({'ancho': round(r.width, 2), 'alto': round(r.height, 2), 'rotacion': p.rotation})
    return {'archivos': [], 'paginas': doc.page_count, 'detalle': paginas, 'protegido': bool(doc.is_encrypted)}


def op_miniaturas(entradas, salida, o):
    """Vista previa de cada página (PNG) para el editor visual."""
    ancho = int(numero(o.get('ancho'), 260, 80, 2000))
    prefijo = re.sub(r'[^\w-]', '', str(o.get('prefijo') or 'm'))[:40] or 'm'
    limite = int(numero(o.get('limite'), MAX_PAGINAS, 1, MAX_PAGINAS))
    solo = o.get('solo')  # índice de una sola página (zoom del editor)
    archivos, detalle = [], []
    for f, ruta in enumerate(entradas):
        doc = abrir_pdf(ruta, o.get('clave'))
        indices = [int(numero(solo, 0, 0, doc.page_count - 1))] if solo is not None else range(min(limite, doc.page_count))
        for i in indices:
            p = doc[i]
            vista = p.rect
            escala = ancho / vista.width
            pix = p.get_pixmap(matrix=fitz.Matrix(escala, escala), alpha=False)
            nombre = f'{prefijo}-{f}-{i + 1}-{ancho}.png'
            pix.save(str(salida / nombre))
            archivos.append(nombre)
            detalle.append({'archivo': f, 'pagina': i, 'ancho': round(vista.width, 2), 'alto': round(vista.height, 2), 'rotacion': p.rotation, 'imagen': nombre})
        total = doc.page_count
    return {'archivos': archivos, 'paginas': total if len(entradas) == 1 else len(detalle), 'detalle': detalle}


def op_pdf_a_word(entradas, salida, o):
    from pdf2docx import Converter
    import logging
    logging.disable(logging.CRITICAL)  # pdf2docx escribe mucho en el log
    doc = abrir_pdf(entradas[0], o.get('clave'))
    sel = rangos(o.get('paginas'), doc.page_count)
    doc.close()
    destino = salida / f"{base(o.get('nombre') or entradas[0])}.docx"
    cv = Converter(entradas[0], password=o.get('clave') or None)
    try:
        cv.convert(str(destino), pages=sel, multi_processing=False)
    except Exception as e:
        raise ErrorUsuario('No se pudo convertir el PDF a Word. Si es un escaneo (solo imagen), el texto no se puede extraer.') from e
    finally:
        cv.close()
    if not destino.exists() or destino.stat().st_size == 0:
        raise ErrorUsuario('La conversión a Word no produjo ningún archivo.')
    return {'archivos': [destino.name]}


def soffice() -> str:
    for c in (os.environ.get('MICV_SOFFICE'), shutil.which('soffice'), shutil.which('libreoffice'), '/usr/bin/soffice', '/Applications/LibreOffice.app/Contents/MacOS/soffice'):
        if c and Path(c).exists():
            return c
    raise ErrorUsuario('LibreOffice no está instalado en el servidor (necesario para Word → PDF).')


def op_word_a_pdf(entradas, salida, o):
    archivos = []
    perfil = tempfile.mkdtemp(prefix='micv-lo-')
    try:
        for ruta in entradas:
            ext = Path(ruta).suffix.lower()
            if ext not in OFIMATICA:
                raise ErrorUsuario(f'«{Path(o.get("nombres", {}).get(ruta, ruta)).name}» no es un documento de Word, Excel, PowerPoint o texto.')
            tmp = Path(tempfile.mkdtemp(prefix='micv-lo-out-'))
            try:
                cmd = [soffice(), f'-env:UserInstallation=file://{perfil}', '--headless', '--norestore', '--nolockcheck',
                       '--convert-to', 'pdf', '--outdir', str(tmp), ruta]
                r = subprocess.run(cmd, capture_output=True, timeout=int(os.environ.get('MICV_PDF_TIEMPO_OFFICE', '150')),
                                   env={**os.environ, 'HOME': perfil})
                hechos = list(tmp.glob('*.pdf'))
                if r.returncode != 0 or not hechos:
                    raise ErrorUsuario(f'LibreOffice no pudo convertir «{Path(ruta).name}». Revise que el archivo no esté dañado.')
                destino = salida / f"{base(o.get('nombres', {}).get(ruta, ruta))}.pdf"
                n = 2
                while destino.exists():
                    destino = salida / f"{base(o.get('nombres', {}).get(ruta, ruta))}-{n}.pdf"; n += 1
                shutil.move(str(hechos[0]), destino)
                archivos.append(destino)
            except subprocess.TimeoutExpired as e:
                raise ErrorUsuario('La conversión tardó demasiado. Pruebe con un documento más pequeño.') from e
            finally:
                shutil.rmtree(tmp, ignore_errors=True)
    finally:
        shutil.rmtree(perfil, ignore_errors=True)
    if len(archivos) > 1 and o.get('unir'):
        final = fitz.open()
        for a in archivos:
            with fitz.open(a) as d:
                final.insert_pdf(d)
            a.unlink()
        destino = salida / 'documentos-unidos.pdf'
        guardar(final, destino)
        return {'archivos': [destino.name]}
    if len(archivos) > 1:
        return {'archivos': [empaquetar(archivos, salida / 'documentos-pdf.zip').name]}
    return {'archivos': [archivos[0].name]}


def _orientacion_exif(ruta: str) -> int:
    """Grados que hay que girar una foto según su EXIF (0, 90, 180, 270)."""
    try:
        from PIL import Image
        with Image.open(ruta) as im:
            o = im.getexif().get(0x0112, 1)
    except Exception:
        return 0
    return {3: 180, 6: 90, 8: 270}.get(o, 0)


def op_imagenes_a_pdf(entradas, salida, o):
    """Inserta cada imagen sin recomprimir (calidad original / HD)."""
    from PIL import Image
    tamano = o.get('tamano', 'original')
    orient = o.get('orientacion', 'auto')
    margen = numero(o.get('margen'), 0, 0, 50) * 72 / 25.4  # mm → pt
    doc = fitz.open()
    for ruta in entradas:
        ext = Path(ruta).suffix.lower()
        if ext not in IMAGENES:
            raise ErrorUsuario(f'«{Path(ruta).name}» no es una imagen compatible (JPG, PNG, WEBP, GIF, BMP o TIFF).')
        try:
            with Image.open(ruta) as im:
                im.verify()
            with Image.open(ruta) as im:
                ancho_px, alto_px = im.size
                dpi = im.info.get('dpi', (0, 0))[0] or 0
                formato = im.format
                modo = im.mode
        except Exception as e:
            raise ErrorUsuario(f'La imagen «{Path(ruta).name}» está dañada.') from e
        giro = _orientacion_exif(ruta)
        fuente = ruta
        # Formatos que el PDF no guarda directo (WEBP, GIF, BMP, TIFF, CMYK raro): se pasan a PNG sin pérdida.
        if formato not in ('JPEG', 'PNG') or modo not in ('RGB', 'L', 'RGBA', 'LA', 'P', 'CMYK', '1'):
            with Image.open(ruta) as im:
                im.seek(0)
                im = im.convert('RGBA' if 'A' in im.mode or im.mode == 'P' else 'RGB')
                fuente = str(salida / f'_tmp{len(doc)}.png')
                im.save(fuente, 'PNG')
        if giro in (90, 270):
            ancho_px, alto_px = alto_px, ancho_px
        if tamano in TAMANOS:
            pag = fitz.Rect(TAMANOS[tamano])
            horizontal = orient == 'horizontal' or (orient == 'auto' and ancho_px > alto_px)
            if horizontal:
                pag = fitz.Rect(0, 0, pag.height, pag.width)
        else:
            escala = 72 / (dpi if dpi >= 72 else 150)  # tamaño real si la foto trae DPI; si no, 150 ppp
            pag = fitz.Rect(0, 0, ancho_px * escala + 2 * margen, alto_px * escala + 2 * margen)
        page = doc.new_page(width=pag.width, height=pag.height)
        caja = fitz.Rect(margen, margen, pag.width - margen, pag.height - margen)
        page.insert_image(caja, filename=fuente, keep_proportion=True, rotate=giro)
        if fuente != ruta:
            Path(fuente).unlink(missing_ok=True)
    if doc.page_count == 0:
        raise ErrorUsuario('No se recibió ninguna imagen.')
    destino = salida / f"{base(o.get('nombre') or 'imagenes')}.pdf"
    guardar(doc, destino)
    return {'archivos': [destino.name], 'paginas': doc.page_count}


def op_pdf_a_imagenes(entradas, salida, o):
    doc = abrir_pdf(entradas[0], o.get('clave'))
    formato = 'jpg' if o.get('formato') in ('jpg', 'jpeg') else 'png'
    dpi = int(numero(o.get('dpi'), 200, 72, 600))
    calidad = int(numero(o.get('calidad'), 92, 50, 100))
    nombre = base(o.get('nombre') or entradas[0])
    rutas = []
    for i in rangos(o.get('paginas'), doc.page_count):
        p = doc[i]
        vista = p.rect
        d = dpi
        mp = abs(vista.width * vista.height) * (d / 72) ** 2 / 1e6
        if mp > MAX_MEGAPIXELES:  # páginas enormes: bajar la resolución lo justo
            d = int(d * (MAX_MEGAPIXELES / mp) ** 0.5)
        pix = p.get_pixmap(dpi=d, alpha=False)
        ruta = salida / f'{nombre}-pagina-{i + 1}.{formato}'
        if formato == 'jpg':
            pix.save(str(ruta), jpg_quality=calidad)
        else:
            pix.save(str(ruta))
        rutas.append(ruta)
    if len(rutas) == 1:
        return {'archivos': [rutas[0].name]}
    return {'archivos': [empaquetar(rutas, salida / f'{nombre}-imagenes.zip').name], 'paginas': len(rutas)}


def op_organizar(entradas, salida, o):
    """Arma un PDF nuevo con las páginas indicadas, en ese orden, con su giro.

    opciones.paginas = [{"archivo": 0, "pagina": 3, "giro": 90}, ...]  (pagina desde 0; giro extra del editor)
    opciones.elementos = anotaciones del editor sobre el resultado (ver aplicar_elementos)
    """
    docs = [abrir_pdf(r, o.get('clave') if i == 0 else None) for i, r in enumerate(entradas)]
    lista = o.get('paginas')
    if not isinstance(lista, list) or not lista:
        raise ErrorUsuario('No quedó ninguna página en el documento.')
    if len(lista) > MAX_PAGINAS:
        raise ErrorUsuario(f'El máximo es {MAX_PAGINAS} páginas.')
    final = fitz.open()
    for item in lista:
        try:
            f, p = int(item.get('archivo', 0)), int(item['pagina'])
            giro = int(item.get('giro', 0)) % 360
            src = docs[f]
            src[p]  # valida el índice
        except (KeyError, ValueError, TypeError, IndexError) as e:
            raise ErrorUsuario('La lista de páginas no es válida.') from e
        if giro not in (0, 90, 180, 270):
            raise ErrorUsuario('Las páginas solo se pueden girar de 90 en 90 grados.')
        final.insert_pdf(src, from_page=p, to_page=p)
        nueva = final[-1]
        nueva.set_rotation((src[p].rotation + giro) % 360)
    aplicar_elementos(final, o.get('elementos') or [], o.get('imagenes') or {})
    destino = salida / f"{base(o.get('nombre') or entradas[0])}{o.get('sufijo', '')}.pdf"
    guardar(final, destino)
    return {'archivos': [destino.name], 'paginas': final.page_count}


def op_unir(entradas, salida, o):
    if len(entradas) < 2:
        raise ErrorUsuario('Suba al menos dos PDF para unirlos.')
    final = fitz.open()
    for r in entradas:
        final.insert_pdf(abrir_pdf(r))
        if final.page_count > MAX_PAGINAS:
            raise ErrorUsuario(f'El resultado superaría las {MAX_PAGINAS} páginas.')
    destino = salida / (f"{base(o['nombre'])}-unido.pdf" if o.get('nombre') else 'pdf-unido.pdf')
    guardar(final, destino)
    return {'archivos': [destino.name], 'paginas': final.page_count}


def op_dividir(entradas, salida, o):
    doc = abrir_pdf(entradas[0], o.get('clave'))
    nombre = base(o.get('nombre') or entradas[0])
    modo = o.get('modo', 'cada')
    grupos: list[list[int]] = []
    if modo == 'rangos':
        for parte in str(o.get('rangos') or '').split(','):
            if parte.strip():
                grupos.append(rangos(parte, doc.page_count))
        if not grupos:
            raise ErrorUsuario('Escriba los rangos, por ejemplo: 1-3,4-6,7.')
    else:
        n = int(numero(o.get('cada'), 1, 1, doc.page_count))
        grupos = [list(range(i, min(i + n, doc.page_count))) for i in range(0, doc.page_count, n)]
    if len(grupos) > 300:
        raise ErrorUsuario('Serían demasiados archivos; aumente el tamaño de cada parte.')
    rutas = []
    for k, g in enumerate(grupos, 1):
        parte = fitz.open()
        for i in g:
            parte.insert_pdf(doc, from_page=i, to_page=i)
        etiqueta = f'{g[0] + 1}' if len(g) == 1 else f'{g[0] + 1}-{g[-1] + 1}'
        ruta = salida / f'{nombre}-parte-{k}-pag-{etiqueta}.pdf'
        guardar(parte, ruta)
        rutas.append(ruta)
    if len(rutas) == 1:
        return {'archivos': [rutas[0].name]}
    return {'archivos': [empaquetar(rutas, salida / f'{nombre}-dividido.zip').name], 'partes': len(rutas)}


def op_eliminar_paginas(entradas, salida, o):
    doc = abrir_pdf(entradas[0], o.get('clave'))
    quitar = set(rangos(o.get('paginas'), doc.page_count)) if str(o.get('paginas') or '').strip() else set()
    if not quitar:
        raise ErrorUsuario('Indique qué páginas eliminar.')
    if len(quitar) >= doc.page_count:
        raise ErrorUsuario('No puede eliminar todas las páginas.')
    doc.select([i for i in range(doc.page_count) if i not in quitar])
    destino = salida / f"{base(o.get('nombre') or entradas[0])}.pdf"
    guardar(doc, destino)
    return {'archivos': [destino.name], 'paginas': doc.page_count}


def op_rotar(entradas, salida, o):
    doc = abrir_pdf(entradas[0], o.get('clave'))
    grados = int(numero(o.get('grados'), 90, -270, 270))
    if grados % 90:
        raise ErrorUsuario('Gire de 90 en 90 grados.')
    for i in rangos(o.get('paginas'), doc.page_count):
        doc[i].set_rotation((doc[i].rotation + grados) % 360)
    destino = salida / f"{base(o.get('nombre') or entradas[0])}.pdf"
    guardar(doc, destino)
    return {'archivos': [destino.name]}


def op_comprimir(entradas, salida, o):
    antes = Path(entradas[0]).stat().st_size
    doc = abrir_pdf(entradas[0], o.get('clave'))
    nivel = o.get('nivel', 'media')
    dpi, calidad = {'baja': (200, 85), 'media': (150, 72), 'alta': (100, 55)}.get(nivel, (150, 72))
    try:
        doc.rewrite_images(dpi_threshold=dpi + 20, dpi_target=dpi, quality=calidad, lossy=True, lossless=True, bitonal=True, color=True, gray=True)
    except Exception:
        pass  # PDFs sin imágenes o con imágenes no recomprimibles
    try:
        doc.subset_fonts()
    except Exception:
        pass
    doc.scrub(metadata=False, xml_metadata=True, thumbnails=True, reset_fields=False, reset_responses=False)
    destino = salida / f"{base(o.get('nombre') or entradas[0])}-comprimido.pdf"
    doc.save(str(destino), garbage=4, deflate=True, deflate_images=True, deflate_fonts=True, clean=True, use_objstms=1)
    despues = destino.stat().st_size
    if despues >= antes:  # no se pudo mejorar: entregar el original optimizado igual
        shutil.copyfile(entradas[0], destino)
        despues = antes
    return {'archivos': [destino.name], 'antes': antes, 'despues': despues}


def _posicion(rect: fitz.Rect, posicion: str, ancho_txt: float, alto: float, margen: float) -> fitz.Point:
    v, h = posicion.split('-')
    x = {'izquierda': rect.x0 + margen, 'centro': rect.x0 + (rect.width - ancho_txt) / 2, 'derecha': rect.x1 - margen - ancho_txt}[h]
    y = rect.y0 + margen + alto if v == 'arriba' else rect.y1 - margen
    return fitz.Point(x, y)


def _texto_derecho(page: fitz.Page, punto_vista: fitz.Point, texto: str, tam: float, fuente: str, col, opacidad=1.0, giro_extra=0):
    """Escribe texto que se lee derecho en la página tal como se ve (aunque esté girada)."""
    p = punto_vista * page.derotation_matrix
    m = fitz.Matrix(page.rotation + giro_extra) if (page.rotation or giro_extra) else None
    page.insert_text(p, texto, fontsize=tam, fontname=fuente, color=col, fill_opacity=opacidad,
                     morph=(p, m) if m else None, overlay=True)


def op_marca_agua(entradas, salida, o):
    doc = abrir_pdf(entradas[0], o.get('clave'))
    texto = str(o.get('texto') or '').strip()[:120]
    if not texto:
        raise ErrorUsuario('Escriba el texto de la marca de agua.')
    opacidad = numero(o.get('opacidad'), 0.25, 0.05, 1)
    col = color(o.get('color'), (0.6, 0.6, 0.6))
    diagonal = o.get('estilo', 'diagonal') == 'diagonal'
    for i in rangos(o.get('paginas'), doc.page_count):
        page = doc[i]
        vista = fitz.Rect(0, 0, page.rect.width, page.rect.height)
        tam = numero(o.get('tamano'), 0, 8, 200) or min(vista.width, vista.height) / max(4, len(texto) * 0.55)
        ancho = fitz.get_text_length(texto, fontname='hebo', fontsize=tam)
        if diagonal:
            centro = fitz.Point(vista.width / 2, vista.height / 2)
            import math
            ang = math.degrees(math.atan2(vista.height, vista.width))
            # punto de inicio para que el texto quede centrado sobre la diagonal
            rad = math.radians(ang)
            inicio = fitz.Point(centro.x - ancho / 2 * math.cos(rad) - tam / 3 * math.sin(rad),
                                centro.y + ancho / 2 * math.sin(rad) + tam / 3 * math.cos(rad))
            _texto_derecho(page, inicio, texto, tam, 'hebo', col, opacidad, giro_extra=ang)
        else:
            inicio = fitz.Point((vista.width - ancho) / 2, vista.height / 2 + tam / 3)
            _texto_derecho(page, inicio, texto, tam, 'hebo', col, opacidad)
    destino = salida / f"{base(o.get('nombre') or entradas[0])}-marca.pdf"
    guardar(doc, destino)
    return {'archivos': [destino.name]}


def op_numerar(entradas, salida, o):
    doc = abrir_pdf(entradas[0], o.get('clave'))
    posicion = o.get('posicion') if o.get('posicion') in POSICIONES else 'abajo-centro'
    formato = str(o.get('formato') or '{n}')[:60]
    if '{n}' not in formato:
        formato = '{n}'
    inicio = int(numero(o.get('inicio'), 1, 0, 100000))
    tam = numero(o.get('tamano'), 11, 6, 48)
    col = color(o.get('color'), (0.2, 0.2, 0.2))
    sel = rangos(o.get('paginas'), doc.page_count)
    total = len(sel) + inicio - 1
    for k, i in enumerate(sel):
        page = doc[i]
        vista = fitz.Rect(0, 0, page.rect.width, page.rect.height)
        texto = formato.replace('{n}', str(inicio + k)).replace('{total}', str(total))
        ancho = fitz.get_text_length(texto, fontname='helv', fontsize=tam)
        _texto_derecho(page, _posicion(vista, posicion, ancho, tam, 28), texto, tam, 'helv', col)
    destino = salida / f"{base(o.get('nombre') or entradas[0])}-numerado.pdf"
    guardar(doc, destino)
    return {'archivos': [destino.name]}


def op_proteger(entradas, salida, o):
    clave = str(o.get('nueva_clave') or '')
    if len(clave) < 4:
        raise ErrorUsuario('La contraseña debe tener al menos 4 caracteres.')
    doc = abrir_pdf(entradas[0], o.get('clave'))
    permisos = fitz.PDF_PERM_ACCESSIBILITY
    if o.get('permitir_imprimir', True):
        permisos |= fitz.PDF_PERM_PRINT | fitz.PDF_PERM_PRINT_HQ
    if o.get('permitir_copiar', False):
        permisos |= fitz.PDF_PERM_COPY
    if o.get('permitir_editar', False):
        permisos |= fitz.PDF_PERM_MODIFY | fitz.PDF_PERM_ANNOTATE | fitz.PDF_PERM_FORM | fitz.PDF_PERM_ASSEMBLE
    import secrets
    destino = salida / f"{base(o.get('nombre') or entradas[0])}-protegido.pdf"
    guardar(doc, destino, encryption=fitz.PDF_ENCRYPT_AES_256, user_pw=clave,
            owner_pw=str(o.get('clave_propietario') or '') or secrets.token_urlsafe(24), permissions=permisos)
    return {'archivos': [destino.name]}


def op_desproteger(entradas, salida, o):
    doc = abrir_pdf(entradas[0], o.get('clave'))
    destino = salida / f"{base(o.get('nombre') or entradas[0])}-sin-clave.pdf"
    guardar(doc, destino, encryption=fitz.PDF_ENCRYPT_NONE)
    return {'archivos': [destino.name]}


# ─────────────────────── anotaciones del editor ───────────────────────

def _rect_vista(page: fitz.Page, e: dict) -> fitz.Rect:
    """Convierte x, y, w, h (fracciones 0–1 de la página tal como se ve) al sistema interno de la página."""
    W, H = page.rect.width, page.rect.height  # tamaño visible
    x = numero(e.get('x'), 0, 0, 1) * W
    y = numero(e.get('y'), 0, 0, 1) * H
    w = numero(e.get('w'), 0.1, 0.001, 1) * W
    h = numero(e.get('h'), 0.05, 0.001, 1) * H
    r = fitz.Rect(x, y, min(x + w, W), min(y + h, H)) * page.derotation_matrix
    r.normalize()
    return r


def aplicar_elementos(doc: fitz.Document, elementos: list, imagenes: dict) -> None:
    for e in elementos[:2000]:
        if not isinstance(e, dict):
            continue
        try:
            page = doc[int(e.get('pagina', -1))]
        except (ValueError, IndexError, TypeError):
            continue
        tipo = e.get('tipo')
        rect = _rect_vista(page, e)
        rot = page.rotation
        if tipo == 'texto':
            texto = str(e.get('texto') or '')[:4000]
            if not texto.strip():
                continue
            tam = numero(e.get('tamano'), 14, 4, 200)
            fuente = FUENTES.get(e.get('fuente'), 'helv')
            col = color(e.get('color'))
            alin = {'centro': fitz.TEXT_ALIGN_CENTER, 'derecha': fitz.TEXT_ALIGN_RIGHT}.get(e.get('alinear'), fitz.TEXT_ALIGN_LEFT)
            W, H = page.rect.width, page.rect.height
            x, y = numero(e.get('x'), 0, 0, 1) * W, numero(e.get('y'), 0, 0, 1) * H
            w, h = numero(e.get('w'), 0.1, 0.001, 1) * W, numero(e.get('h'), 0.05, 0.001, 1) * H
            extra = 0.0
            # Si no cabe, primero se alarga la caja hacia abajo; solo al llegar al borde se reduce la letra.
            for _ in range(60):
                caja = fitz.Rect(x, y, min(x + w, W), min(y + h + extra, H)) * page.derotation_matrix
                caja.normalize()
                sobra = page.insert_textbox(caja, texto, fontsize=tam, fontname=fuente, color=col, align=alin,
                                            lineheight=INTERLINEADO, rotate=rot, overlay=True)
                if sobra >= 0:
                    break
                if y + h + extra < H - 0.5:
                    extra += -sobra + 1
                else:
                    tam *= 0.92
                    if tam < 3:
                        break
        elif tipo in ('imagen', 'firma'):
            clave = str(e.get('imagen') or '')
            ruta = imagenes.get(clave)
            if not ruta or not Path(ruta).exists():
                continue
            page.insert_image(rect, filename=ruta, keep_proportion=True, rotate=rot, overlay=True)
        elif tipo in ('tapar', 'rect', 'resaltar'):
            col = color(e.get('color'), (1, 1, 1) if tipo == 'tapar' else (1, 0.92, 0.23))
            shape = page.new_shape()
            shape.draw_rect(rect)
            if tipo == 'rect':
                shape.finish(color=col, width=numero(e.get('grosor'), 2, 0.5, 20), fill=None)
            elif tipo == 'resaltar':
                shape.finish(color=None, fill=col, fill_opacity=0.35)
            else:
                shape.finish(color=None, fill=col, fill_opacity=1)
            shape.commit(overlay=True)
        elif tipo == 'linea':
            W, H = page.rect.width, page.rect.height
            a = fitz.Point(numero(e.get('x'), 0, 0, 1) * W, numero(e.get('y'), 0, 0, 1) * H) * page.derotation_matrix
            b = fitz.Point(numero(e.get('x2'), 0, 0, 1) * W, numero(e.get('y2'), 0, 0, 1) * H) * page.derotation_matrix
            page.draw_line(a, b, color=color(e.get('color')), width=numero(e.get('grosor'), 2, 0.5, 20), overlay=True)


OPERACIONES = {
    'info': op_info, 'miniaturas': op_miniaturas,
    'pdf_a_word': op_pdf_a_word, 'word_a_pdf': op_word_a_pdf,
    'imagenes_a_pdf': op_imagenes_a_pdf, 'pdf_a_imagenes': op_pdf_a_imagenes,
    'organizar': op_organizar, 'unir': op_unir, 'dividir': op_dividir,
    'eliminar_paginas': op_eliminar_paginas, 'rotar': op_rotar,
    'comprimir': op_comprimir, 'marca_agua': op_marca_agua, 'numerar': op_numerar,
    'proteger': op_proteger, 'desproteger': op_desproteger,
}


def ejecutar(operacion: str, entradas: list[str], salida: str, opciones: dict) -> dict:
    if operacion not in OPERACIONES:
        raise ErrorUsuario('Operación desconocida.')
    dir_salida = Path(salida)
    dir_salida.mkdir(parents=True, exist_ok=True)
    if operacion not in ('imagenes_a_pdf', 'word_a_pdf') and not entradas:
        raise ErrorUsuario('No se recibió ningún archivo.')
    fitz.TOOLS.mupdf_display_errors(False)
    resultado = OPERACIONES[operacion](entradas, dir_salida, opciones or {})
    return {'ok': True, **resultado}


def main(argv=None) -> int:
    ap = argparse.ArgumentParser(description='Herramientas PDF de Mi CV')
    ap.add_argument('operacion')
    ap.add_argument('--entrada', action='append', default=[])
    ap.add_argument('--salida', required=True)
    ap.add_argument('--opciones', default='{}')
    a = ap.parse_args(argv)
    limitar_recursos()
    try:
        opciones = json.loads(a.opciones)
        if not isinstance(opciones, dict):
            raise ValueError
    except ValueError:
        print(json.dumps({'ok': False, 'error': 'Opciones no válidas.'}))
        return 2
    try:
        print(json.dumps(ejecutar(a.operacion, a.entrada, a.salida, opciones), ensure_ascii=False))
        return 0
    except ErrorUsuario as e:
        print(json.dumps({'ok': False, 'error': str(e)}, ensure_ascii=False))
        return 2
    except MemoryError:
        print(json.dumps({'ok': False, 'error': 'El archivo es demasiado grande para procesarlo.'}))
        return 3
    except Exception as e:  # error inesperado: mensaje genérico, detalle al log
        print(f'{type(e).__name__}: {e}', file=sys.stderr)
        print(json.dumps({'ok': False, 'error': 'No se pudo procesar el archivo.'}))
        return 3


if __name__ == '__main__':
    sys.exit(main())
