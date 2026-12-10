"""Pruebas del motor de Herramientas PDF (resources/pdf/herramientas.py).

Se ejecutan con el entorno del módulo PDF:
  storage/app/pdf-venv/bin/python -I -m unittest discover -s tests/python -p 'test_pdf*.py'
Si PyMuPDF no está instalado, se omiten.
"""
import json
import shutil
import sys
import tempfile
import unittest
import zipfile
from pathlib import Path

RAIZ = Path(__file__).resolve().parents[2]
sys.path.insert(0, str(RAIZ / 'resources' / 'pdf'))

try:
    import fitz  # noqa: F401
    import herramientas as h
except ImportError:  # pragma: no cover
    h = None


@unittest.skipIf(h is None, 'PyMuPDF no está instalado')
class HerramientasPdfTest(unittest.TestCase):
    def setUp(self):
        self.dir = Path(tempfile.mkdtemp(prefix='micv-pdf-test-'))
        self.salida = self.dir / 'salida'

    def tearDown(self):
        shutil.rmtree(self.dir, ignore_errors=True)

    # ── utilidades ──
    def pdf(self, paginas=3, nombre='doc.pdf', rotaciones=None, texto='Página'):
        d = fitz.open()
        for i in range(paginas):
            p = d.new_page()
            p.insert_text((72, 100), f'{texto} {i + 1}', fontsize=24)
            if rotaciones and i < len(rotaciones):
                p.set_rotation(rotaciones[i])
        ruta = self.dir / nombre
        d.save(ruta)
        return str(ruta)

    def correr(self, op, entradas, **opciones):
        return h.ejecutar(op, entradas, str(self.salida), opciones)

    def abrir(self, nombre):
        return fitz.open(self.salida / nombre)

    def textos(self, nombre):
        return [p.get_text().strip() for p in self.abrir(nombre)]

    # ── rangos ──
    def test_rangos(self):
        self.assertEqual(h.rangos('1-3,5', 6), [0, 1, 2, 4])
        self.assertEqual(h.rangos('', 3), [0, 1, 2])
        self.assertEqual(h.rangos('4-', 5), [3, 4])
        with self.assertRaises(h.ErrorUsuario):
            h.rangos('9', 3)
        with self.assertRaises(h.ErrorUsuario):
            h.rangos('a-b', 3)

    # ── páginas ──
    def test_info_y_miniaturas_respetan_giro(self):
        r = self.correr('info', [self.pdf(2, rotaciones=[0, 90])])
        self.assertEqual(r['paginas'], 2)
        self.assertGreater(r['detalle'][1]['ancho'], r['detalle'][1]['alto'])  # horizontal al verse
        m = self.correr('miniaturas', [self.pdf(2, rotaciones=[0, 90])], ancho=200)
        self.assertEqual(len(m['archivos']), 2)
        self.assertTrue((self.salida / m['archivos'][1]).exists())

    def test_organizar_ordena_elimina_gira_y_combina_archivos(self):
        a, b = self.pdf(3, 'a.pdf', texto='A'), self.pdf(2, 'b.pdf', texto='B')
        r = self.correr('organizar', [a, b], nombre='final', paginas=[
            {'archivo': 1, 'pagina': 1}, {'archivo': 0, 'pagina': 2, 'giro': 90}, {'archivo': 0, 'pagina': 0}])
        self.assertEqual(r['archivos'], ['final.pdf'])
        self.assertEqual(self.textos('final.pdf'), ['B 2', 'A 3', 'A 1'])
        self.assertEqual(self.abrir('final.pdf')[1].rotation, 90)

    def test_organizar_rechaza_listas_invalidas(self):
        a = self.pdf(2)
        for mala in ([], [{'pagina': 9}], [{'pagina': 0, 'giro': 45}], [{'archivo': 3, 'pagina': 0}]):
            with self.assertRaises(h.ErrorUsuario):
                self.correr('organizar', [a], paginas=mala)

    def test_eliminar_paginas(self):
        r = self.correr('eliminar_paginas', [self.pdf(5)], paginas='2,4-5')
        self.assertEqual(self.textos(r['archivos'][0]), ['Página 1', 'Página 3'])
        with self.assertRaises(h.ErrorUsuario):
            self.correr('eliminar_paginas', [self.pdf(2)], paginas='1-2')

    def test_rotar_solo_las_indicadas(self):
        r = self.correr('rotar', [self.pdf(3)], grados=90, paginas='2')
        self.assertEqual([p.rotation for p in self.abrir(r['archivos'][0])], [0, 90, 0])

    def test_unir_y_dividir(self):
        r = self.correr('unir', [self.pdf(2, 'a.pdf', texto='A'), self.pdf(1, 'b.pdf', texto='B')])
        self.assertEqual(self.textos(r['archivos'][0]), ['A 1', 'A 2', 'B 1'])
        d = self.correr('dividir', [self.pdf(5)], modo='rangos', rangos='1-2,3,4-5')
        with zipfile.ZipFile(self.salida / d['archivos'][0]) as z:
            self.assertEqual(len(z.namelist()), 3)
        d2 = self.correr('dividir', [self.pdf(4, 'c.pdf')], modo='cada', cada=2)
        self.assertEqual(d2['partes'], 2)

    # ── conversiones ──
    def test_pdf_a_imagenes_una_y_varias(self):
        una = self.correr('pdf_a_imagenes', [self.pdf(3)], paginas='2', dpi=72, formato='jpg')
        self.assertTrue(una['archivos'][0].endswith('pagina-2.jpg'))
        todas = self.correr('pdf_a_imagenes', [self.pdf(3, 'b.pdf')], dpi=72)
        self.assertTrue(todas['archivos'][0].endswith('.zip'))

    def test_imagenes_a_pdf_sin_recomprimir_y_con_exif(self):
        from PIL import Image
        foto = self.dir / 'foto.jpg'
        Image.new('RGB', (400, 200), (200, 30, 30)).save(foto, quality=90)
        crudo = foto.read_bytes()
        girada = self.dir / 'girada.jpg'
        im = Image.new('RGB', (400, 200), (30, 30, 200))
        exif = im.getexif(); exif[0x0112] = 6  # tomada de lado
        im.save(girada, exif=exif)
        png = self.dir / 'logo.webp'
        Image.new('RGBA', (100, 100), (0, 0, 0, 0)).save(png)
        r = self.correr('imagenes_a_pdf', [str(foto), str(girada), str(png)], tamano='carta', nombre='fotos')
        d = self.abrir('fotos.pdf')
        self.assertEqual(d.page_count, 3)
        self.assertGreater(d[0].rect.width, d[0].rect.height)  # horizontal automática
        self.assertLess(d[1].rect.width, d[1].rect.height)     # el EXIF la vuelve vertical
        xref = d[0].get_images()[0][0]
        self.assertEqual(d.extract_image(xref)['image'], crudo)  # mismos bytes: calidad original
        self.assertEqual(r['paginas'], 3)

    def test_imagenes_a_pdf_rechaza_archivos_que_no_son_imagen(self):
        falso = self.dir / 'x.jpg'
        falso.write_bytes(b'no soy una imagen')
        with self.assertRaises(h.ErrorUsuario):
            self.correr('imagenes_a_pdf', [str(falso)])

    def test_pdf_a_word(self):
        r = self.correr('pdf_a_word', [self.pdf(2, texto='Contrato')], nombre='contrato')
        self.assertEqual(r['archivos'], ['contrato.docx'])
        with zipfile.ZipFile(self.salida / 'contrato.docx') as z:
            self.assertIn('Contrato', z.read('word/document.xml').decode())

    @unittest.skipUnless(shutil.which('soffice') or shutil.which('libreoffice'), 'LibreOffice no está instalado')
    def test_word_a_pdf(self):
        txt = self.dir / 'nota.txt'
        txt.write_text('Hola desde Word', encoding='utf-8')
        r = self.correr('word_a_pdf', [str(txt)], nombres={str(txt): 'Mi nota.txt'})
        self.assertEqual(r['archivos'], ['Mi nota.pdf'])
        self.assertIn('Hola desde Word', self.textos('Mi nota.pdf')[0])

    def test_word_a_pdf_rechaza_otros_formatos(self):
        exe = self.dir / 'virus.exe'
        exe.write_bytes(b'MZ')
        with self.assertRaises(h.ErrorUsuario):
            self.correr('word_a_pdf', [str(exe)])

    # ── edición ──
    def test_editor_escribe_derecho_en_paginas_giradas(self):
        a = self.pdf(4, rotaciones=[0, 90, 180, 270])
        elementos = [{'pagina': i, 'tipo': 'texto', 'texto': f'NOTA{i}', 'x': 0.1, 'y': 0.4, 'w': 0.6, 'h': 0.1, 'tamano': 20} for i in range(4)]
        r = self.correr('organizar', [a], paginas=[{'pagina': i} for i in range(4)], elementos=elementos)
        d = self.abrir(r['archivos'][0])
        for i, p in enumerate(d):
            palabras = [w for w in p.get_text('words') if w[4] == f'NOTA{i}']
            self.assertTrue(palabras, f'falta el texto en la página {i + 1}')
            caja = fitz.Rect(palabras[0][:4]) * p.rotation_matrix  # posición tal como se ve
            self.assertAlmostEqual(caja.x0 / p.rect.width, 0.1, delta=0.03)
            self.assertGreater(caja.width, caja.height)  # horizontal: se lee derecho

    def test_editor_alarga_la_caja_antes_de_achicar_la_letra(self):
        r = self.correr('organizar', [self.pdf(1)], paginas=[{'pagina': 0}], elementos=[
            {'pagina': 0, 'tipo': 'texto', 'texto': 'Línea uno\nLínea dos\nLínea tres', 'x': 0.1, 'y': 0.3, 'w': 0.5, 'h': 0.01, 'tamano': 20, 'color': '#112233'}])
        spans = [s for b in self.abrir(r['archivos'][0])[0].get_text('dict')['blocks'] if b['type'] == 0 for l in b['lines'] for s in l['spans'] if 'Línea' in s['text']]
        self.assertEqual(len(spans), 3)
        self.assertTrue(all(round(s['size']) == 20 and s['color'] == 0x112233 for s in spans))

    def test_editor_firma_tapar_y_resaltar(self):
        from PIL import Image
        firma = self.dir / 'firma.png'
        Image.new('RGBA', (200, 80), (0, 0, 120, 255)).save(firma)
        r = self.correr('organizar', [self.pdf(1)], paginas=[{'pagina': 0}], imagenes={'f1': str(firma)}, elementos=[
            {'pagina': 0, 'tipo': 'firma', 'imagen': 'f1', 'x': 0.5, 'y': 0.8, 'w': 0.3, 'h': 0.1},
            {'pagina': 0, 'tipo': 'tapar', 'x': 0.05, 'y': 0.05, 'w': 0.5, 'h': 0.1},
            {'pagina': 0, 'tipo': 'resaltar', 'x': 0.1, 'y': 0.5, 'w': 0.2, 'h': 0.05},
            {'pagina': 0, 'tipo': 'firma', 'imagen': '../../etc/passwd', 'x': 0, 'y': 0, 'w': 0.1, 'h': 0.1},
        ])
        p = self.abrir(r['archivos'][0])[0]
        self.assertEqual(len(p.get_images()), 1)  # la clave desconocida se ignora
        pix = p.get_pixmap(dpi=36)
        self.assertEqual(pix.pixel(int(pix.width * 0.2), int(pix.height * 0.1)), (255, 255, 255))  # texto tapado

    def test_marca_de_agua_y_numeracion(self):
        r = self.correr('marca_agua', [self.pdf(2, rotaciones=[0, 90])], texto='COPIA')
        self.assertTrue(all('COPIA' in t for t in self.textos(r['archivos'][0])))
        n = self.correr('numerar', [self.pdf(3, 'b.pdf')], formato='{n} de {total}', inicio=1)
        self.assertIn('3 de 3', self.textos(n['archivos'][0])[2])
        with self.assertRaises(h.ErrorUsuario):
            self.correr('marca_agua', [self.pdf(1, 'c.pdf')], texto='  ')

    def test_comprimir_nunca_agranda(self):
        r = self.correr('comprimir', [self.pdf(2)], nivel='alta')
        self.assertLessEqual(r['despues'], r['antes'])

    def test_proteger_y_desproteger(self):
        r = self.correr('proteger', [self.pdf(1)], nueva_clave='secreta1')
        protegido = str(self.salida / r['archivos'][0])
        self.assertTrue(fitz.open(protegido).needs_pass)
        with self.assertRaises(h.ErrorUsuario):
            self.correr('desproteger', [protegido], clave='mala')
        d = self.correr('desproteger', [protegido], clave='secreta1')
        self.assertFalse(fitz.open(self.salida / d['archivos'][0]).needs_pass)
        with self.assertRaises(h.ErrorUsuario):
            self.correr('proteger', [self.pdf(1, 'x.pdf')], nueva_clave='12')

    # ── errores ──
    def test_archivo_danado_y_operacion_desconocida(self):
        malo = self.dir / 'malo.pdf'
        malo.write_bytes(b'%PDF-1.4 basura')
        with self.assertRaises(h.ErrorUsuario):
            self.correr('info', [str(malo)])
        with self.assertRaises(h.ErrorUsuario):
            self.correr('formatear_disco', [self.pdf(1)])

    def test_cli_responde_json(self):
        import io, contextlib
        buf = io.StringIO()
        with contextlib.redirect_stdout(buf):
            codigo = h.main(['info', '--entrada', self.pdf(2), '--salida', str(self.salida)])
        self.assertEqual(codigo, 0)
        self.assertEqual(json.loads(buf.getvalue())['paginas'], 2)
        buf = io.StringIO()
        with contextlib.redirect_stdout(buf):
            codigo = h.main(['info', '--salida', str(self.salida), '--opciones', '[]'])
        self.assertEqual(codigo, 2)
        self.assertFalse(json.loads(buf.getvalue())['ok'])


if __name__ == '__main__':
    unittest.main()
