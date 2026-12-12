"""Pruebas del motor de vistas previas del Driver (resources/driver/vistas.py)."""
import io
import json
import shutil
import sys
import tempfile
import unittest
from contextlib import redirect_stdout
from pathlib import Path

RAIZ = Path(__file__).resolve().parents[2]
sys.path.insert(0, str(RAIZ / 'resources' / 'driver'))

try:
    import fitz  # noqa: F401
    from PIL import Image
    import vistas
except ImportError:  # pragma: no cover
    vistas = None


@unittest.skipIf(vistas is None, 'Motor de vistas no instalado')
class VistasTest(unittest.TestCase):
    def setUp(self):
        self.dir = Path(tempfile.mkdtemp(prefix='micv-vistas-'))

    def tearDown(self):
        shutil.rmtree(self.dir, ignore_errors=True)

    def correr(self, *args):
        buf = io.StringIO()
        with redirect_stdout(buf):
            codigo = vistas.main(list(args))
        return codigo, json.loads(buf.getvalue())

    def test_foto_girada_por_exif_y_previa_liviana(self):
        im = Image.new('RGB', (4000, 3000), (10, 120, 60))
        exif = im.getexif(); exif[0x0112] = 6
        ruta = self.dir / 'foto.bin'  # el almacén guarda sin extensión real
        im.save(ruta, 'JPEG', exif=exif, quality=90)
        c, r = self.correr('imagen', '--entrada', str(ruta), '--salida', str(self.dir / 'v'))
        self.assertEqual(c, 0)
        self.assertEqual((r['ancho'], r['alto']), (3000, 4000))  # vertical tras aplicar el EXIF
        self.assertTrue(r['previa'])
        with Image.open(self.dir / 'v' / 'mini.webp') as m:
            self.assertLessEqual(max(m.size), 640)
            self.assertGreater(m.size[1], m.size[0])

    def test_heic(self):
        try:
            import pillow_heif  # noqa: F401
        except ImportError:
            self.skipTest('pillow-heif no instalado')
        ruta = self.dir / 'iphone.bin'
        Image.new('RGB', (800, 600), (200, 30, 30)).save(ruta, 'HEIF')
        c, r = self.correr('imagen', '--entrada', str(ruta), '--salida', str(self.dir / 'v'))
        self.assertEqual(c, 0)
        self.assertTrue(r['previa'])  # HEIC no se ve en el navegador: siempre hay previa
        self.assertTrue((self.dir / 'v' / 'previa.webp').exists())

    def test_pdf_y_pagina(self):
        d = fitz.open()
        for _ in range(3):
            d.new_page()
        ruta = self.dir / 'doc.bin'
        d.save(ruta)
        c, r = self.correr('pdf', '--entrada', str(ruta), '--salida', str(self.dir / 'v'))
        self.assertEqual((c, r['paginas']), (0, 3))
        c, r = self.correr('pagina', '--entrada', str(ruta), '--salida', str(self.dir / 'v'), '--opciones', '{"pagina": 2, "ancho": 600}')
        self.assertEqual(r['archivo'], 'p2-600.webp')
        c, r = self.correr('pagina', '--entrada', str(ruta), '--salida', str(self.dir / 'v'), '--opciones', '{"pagina": 9}')
        self.assertEqual(c, 2)

    def test_archivo_que_no_es_imagen(self):
        ruta = self.dir / 'x.bin'
        ruta.write_bytes(b'no soy una imagen')
        c, r = self.correr('imagen', '--entrada', str(ruta), '--salida', str(self.dir / 'v'))
        self.assertEqual(c, 2)
        self.assertFalse(r['ok'])


if __name__ == '__main__':
    unittest.main()
