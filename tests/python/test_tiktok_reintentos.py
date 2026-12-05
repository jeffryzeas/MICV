"""Reintentos internos, reconexión del LIVE y vías independientes del capturador."""
import asyncio
import importlib.util
import io
import json
import unittest
from contextlib import redirect_stdout
from pathlib import Path
from unittest.mock import AsyncMock, patch

import httpx

spec = importlib.util.spec_from_file_location('capturar', Path(__file__).resolve().parents[2] / 'resources/tiktok/capturar.py')
m = importlib.util.module_from_spec(spec)
spec.loader.exec_module(m)
m.ESPERAS = (0, 0, 0)


async def sin_espera(segundos, control):
    return None


def respuesta(codigo, url, texto=''):
    return httpx.Response(codigo, text=texto, request=httpx.Request('GET', url))


def ejecutar_con(pasos):
    """Ejecuta el controlador con intentos simulados y devuelve los estados emitidos."""
    secuencia = iter(pasos)

    async def una_vez(usuario, sala, control):
        paso = next(secuencia)
        if paso == 'timeout':
            raise asyncio.TimeoutError()
        if paso == 'limite':
            raise httpx.HTTPStatusError('x', request=httpx.Request('GET', 'https://www.tiktok.com/x'), response=respuesta(429, 'https://www.tiktok.com/x'))
        if paso == 'corte_en_vivo':
            control['listo_intento'] = True
            raise ConnectionResetError()
        if paso == 'sin_live':
            from TikTokLive.client.errors import UserOfflineError
            raise UserOfflineError()
        return paso

    out = io.StringIO()
    with patch.object(m, 'ejecutar_una_vez', una_vez), patch.object(m, 'esperar_con_latido', sin_espera), redirect_stdout(out):
        asyncio.run(m.ejecutar('demo'))
    return [json.loads(x) for x in out.getvalue().splitlines() if json.loads(x)['tipo'] == 'estado']


class ReintentosTest(unittest.TestCase):
    def test_fallos_pasajeros_se_reintentan_y_luego_conecta(self):
        estados = ejecutar_con(['timeout', 'timeout', 'fin'])
        self.assertEqual([e['estado'] for e in estados], ['conectando', 'conectando'])
        self.assertIn('Reintento 2 de 3', estados[-1]['detalle'])

    def test_se_informa_el_error_cuando_se_agotan_los_reintentos(self):
        estados = ejecutar_con(['timeout'] * 4)
        self.assertEqual(estados[-1]['estado'], 'error')
        self.assertEqual(sum('Reintento' in e['detalle'] for e in estados), 3)

    def test_el_limite_429_no_se_reintenta(self):
        estados = ejecutar_con(['limite'])
        self.assertEqual([e['estado'] for e in estados], ['limitado'])

    def test_un_live_cortado_se_reconecta_al_instante(self):
        estados = ejecutar_con(['caida', 'corte_en_vivo', 'fin'])
        self.assertEqual(len(estados), 2)
        self.assertTrue(all('Reconectando' in e['detalle'] for e in estados))

    def test_si_el_live_ya_termino_tras_el_corte_se_informa_sin_live(self):
        estados = ejecutar_con(['caida', 'sin_live'])
        self.assertEqual(estados[-1]['estado'], 'sin_live')


class ViasIndependientesTest(unittest.TestCase):
    def test_un_403_de_la_api_no_impide_hallar_la_sala_en_la_pagina_live(self):
        from TikTokLive.client.errors import UserOfflineError
        html = '<script id="SIGI_STATE">' + json.dumps({'LiveRoom': {'liveRoomUserInfo': {'user': {'uniqueId': 'ana.cr', 'roomId': '7412345678901234567'}, 'liveRoom': {'status': 2}}}}) + '</script>'

        async def run():
            listo = asyncio.Event()

            class Web:
                params = {}

                async def get(self, url=None, **kwargs):
                    if url.endswith('/@ana.cr'):
                        return respuesta(403, url)
                    if url.endswith('/@ana.cr/live'):
                        return respuesta(200, url, html)
                    return respuesta(404, url)

            class Client:
                def __init__(self):
                    self.web = Web()
                    self.salas = []

                async def connect(self, **kwargs):
                    self.salas.append(kwargs.get('room_id'))
                    if kwargs.get('room_id') == 7412345678901234567:
                        listo.set()
                        return
                    raise UserOfflineError()

            api = AsyncMock(side_effect=httpx.HTTPStatusError('x', request=httpx.Request('GET', 'https://www.tiktok.com/api-live/user/room/'), response=respuesta(403, 'https://www.tiktok.com/api-live/user/room/')))
            c = Client()
            m.instrumentar_consultas(c)
            with patch('TikTokLive.client.web.routes.fetch_room_id_api.FetchRoomIdAPIRoute.fetch_user_room_data', new=api), redirect_stdout(io.StringIO()):
                await m.conectar_con_comprobacion(c, listo, 'ana.cr')
            self.assertTrue(listo.is_set())
            self.assertEqual(c.salas[-1], 7412345678901234567)

        asyncio.run(run())

    def test_un_fallo_del_video_no_tumba_el_chat(self):
        self.assertIsNone(m.video_publico({'stream_url': {'hls_pull_url_map': 'formato raro'}}))
        with redirect_stdout(io.StringIO()):
            self.assertIsNone(m.video_flv_publico(None))


class DatosUsuarioTest(unittest.TestCase):
    def test_comentario_trae_datos_publicos_completos_del_usuario(self):
        from TikTokLive.events import CommentEvent
        ev = CommentEvent.from_dict({'common': {'msgId': '7300000000000000001', 'createTime': '1733350000000'}, 'content': 'hola',
                                     'userIdentity': {'isFollowerOfAnchor': True},
                                     'user': {'idStr': '123', 'nickname': 'Ana', 'displayId': 'ana.cr', 'secUid': 'MS4x',
                                              'avatarMedium': {'urlList': ['https://p16-sign.tiktokcdn.com/a.jpg']},
                                              'followInfo': {'followerCount': '55'}}}, ignore_unknown_fields=True)
        d = m.comentario(ev, '7400000000000000000')
        self.assertEqual((d['autor'], d['nombre']), ('ana.cr', 'Ana'))
        self.assertEqual(d['publico']['avatar'], 'https://p16-sign.tiktokcdn.com/a.jpg')
        self.assertEqual((d['publico']['sec_uid'], d['publico']['seguidores'], d['publico']['sigue_al_anfitrion']), ('MS4x', 55, True))


class Refuerzo2Test(unittest.TestCase):
    """Casos de anfitriones que conectaban 'cuando quería'."""

    def _cliente(self, comportamiento, html=None):
        listo = asyncio.Event()
        llamadas = []

        class Web:
            params = {}

            async def get(self, url=None, **kwargs):
                if html and url.endswith('/live'):
                    return respuesta(200, url, html)
                return respuesta(200, url, '<html></html>')

        class Client:
            def __init__(self):
                self.web = Web()

            async def connect(self, **kwargs):
                llamadas.append(kwargs)
                comportamiento(kwargs, listo, len(llamadas))

        return Client(), listo, llamadas

    def test_comprobacion_de_live_sin_respuesta_no_cancela_las_otras_vias(self):
        from TikTokLive.client.web.routes.fetch_is_live import MissingRoomIdInResponse

        def comportamiento(kwargs, listo, n):
            if n == 1:
                raise MissingRoomIdInResponse('detectado')   # primer intento del SDK
            if kwargs.get('fetch_live_check') is False:
                listo.set()                                   # chat directo: conecta
                return
            raise MissingRoomIdInResponse('detectado')       # comprobación otra vez sin respuesta

        perfil = {'data': {'user': {'uniqueId': 'yaneysitacruz', 'roomId': '7412345678901234567'}}}
        c, listo, llamadas = self._cliente(comportamiento)

        async def run():
            with patch('TikTokLive.client.web.routes.fetch_room_id_api.FetchRoomIdAPIRoute.fetch_user_room_data', new=AsyncMock(return_value=perfil)), redirect_stdout(io.StringIO()):
                await m.conectar_con_comprobacion(c, listo, 'yaneysitacruz')
        asyncio.run(run())
        self.assertTrue(listo.is_set())
        self.assertEqual(llamadas[-1]['room_id'], 7412345678901234567)
        self.assertFalse(llamadas[-1]['fetch_live_check'])

    def test_si_tiktok_dice_que_no_esta_en_vivo_no_se_fuerza_la_conexion(self):
        from TikTokLive.client.errors import UserOfflineError

        def comportamiento(kwargs, listo, n):
            raise UserOfflineError()

        perfil = {'data': {'user': {'uniqueId': 'yaneysitacruz', 'roomId': '7412345678901234567'}}}
        c, listo, llamadas = self._cliente(comportamiento)

        async def run():
            with patch('TikTokLive.client.web.routes.fetch_room_id_api.FetchRoomIdAPIRoute.fetch_user_room_data', new=AsyncMock(return_value=perfil)), redirect_stdout(io.StringIO()):
                with self.assertRaises((m.SalaNoDeterminada, UserOfflineError)):
                    await m.conectar_con_comprobacion(c, listo, 'yaneysitacruz')
        asyncio.run(run())
        self.assertFalse(any(k.get('fetch_live_check') is False for k in llamadas))

    def test_sala_de_la_pagina_live_conecta_directo_si_la_comprobacion_no_responde(self):
        from TikTokLive.client.web.routes.fetch_is_live import MissingRoomIdInResponse
        html = '<script id="SIGI_STATE">' + json.dumps({'LiveRoom': {'liveRoomUserInfo': {'user': {}, 'liveRoom': {'id_str': '7412345678901234567', 'status': 2}}}}) + '</script>'

        def comportamiento(kwargs, listo, n):
            if kwargs.get('room_id') == 7412345678901234567 and kwargs.get('fetch_live_check') is False:
                listo.set()
                return
            raise MissingRoomIdInResponse('detectado')

        c, listo, llamadas = self._cliente(comportamiento, html=html)

        async def run():
            with patch('TikTokLive.client.web.routes.fetch_room_id_api.FetchRoomIdAPIRoute.fetch_user_room_data', new=AsyncMock(return_value={})), redirect_stdout(io.StringIO()):
                await m.conectar_con_comprobacion(c, listo, 'yaneysitacruz')
        asyncio.run(run())
        self.assertTrue(listo.is_set())

    def test_proxies_se_rotan_entre_intentos(self):
        with patch.dict('os.environ', {'TIKTOK_PROXY': 'http://u:p@uno.example:8080, http://dos.example:3128,ftp://malo'}):
            self.assertEqual(len(m.proxies_configurados()), 2)
            urls = [str(m.opciones_proxy({'intento': i})['web_proxy'].url) for i in range(3)]
        self.assertIn('uno.example', urls[0]); self.assertIn('dos.example', urls[1]); self.assertIn('uno.example', urls[2])
        with patch.dict('os.environ', {'TIKTOK_PROXY': ''}):
            self.assertEqual(m.opciones_proxy({'intento': 0}), {})


class CasoYaneysitacruzTest(unittest.TestCase):
    """Respuestas reales del diagnóstico del 2026-12-04: HTML 'Please wait', API con sala en vivo, 4003110 sin aviso."""

    def test_metadatos_negados_sin_aviso_no_bloquean_el_chat(self):
        from types import SimpleNamespace as S
        negado = {'data': {'prompts': ''}, 'extra': {'now': 1796428541258}, 'status_code': 4003110}
        perfil = {'data': {'user': {'uniqueId': 'yaneysitacruz', 'roomId': '7715576293022714631', 'status': 2},
                           'liveRoom': {'status': 2}}, 'statusCode': 0}

        async def get(url=None, **kwargs):
            if 'webcast' in url:
                return httpx.Response(200, json=negado, request=httpx.Request('GET', url))
            return respuesta(200, url, '<html><body>Please wait...</body></html>')

        async def run():
            listo = asyncio.Event()
            web = S(params={}, get=get)
            web.fetch_room_info = m.InfoSalaParaChat(web)
            llamadas = []

            class Client:
                def __init__(self):
                    self.web = web

                async def connect(self, **kwargs):
                    llamadas.append(kwargs)
                    if not kwargs.get('room_id'):
                        raise ValueError('Please wait')         # el SDK no lee el HTML anti-bot
                    web.params['room_id'] = str(kwargs['room_id'])
                    if kwargs.get('fetch_room_info'):
                        await web.fetch_room_info()             # antes: AgeRestrictedError aquí
                    listo.set()

            c = Client()
            with patch('TikTokLive.client.web.routes.fetch_room_id_api.FetchRoomIdAPIRoute.fetch_user_room_data', new=AsyncMock(return_value=perfil)), redirect_stdout(io.StringIO()):
                await m.conectar_con_comprobacion(c, listo, 'yaneysitacruz')
            self.assertTrue(listo.is_set())
            self.assertEqual(llamadas[-1]['room_id'], 7715576293022714631)

        asyncio.run(run())

    def test_un_aviso_de_restriccion_real_se_sigue_respetando(self):
        from types import SimpleNamespace as S
        from TikTokLive.client.errors import AgeRestrictedError
        restringido = {'data': {'prompts': 'Este LIVE puede no ser apto para menores'}, 'status_code': 4003110}

        async def run():
            web = S(params={'room_id': '7715576293022714631'}, get=AsyncMock(return_value=httpx.Response(200, json=restringido, request=httpx.Request('GET', 'https://webcast.tiktok.com/x'))))
            with self.assertRaises(AgeRestrictedError):
                await m.InfoSalaParaChat(web)()

        asyncio.run(run())


if __name__ == '__main__':
    unittest.main()
