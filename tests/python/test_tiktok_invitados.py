import asyncio
import importlib.util
import io
import json
from contextlib import redirect_stdout
from pathlib import Path
from types import SimpleNamespace as S
from unittest.mock import AsyncMock,patch
import unittest
import sys
import httpx

ROOT=Path(__file__).resolve().parents[2];sys.path.insert(0,str(ROOT/'resources/tiktok'))
spec=importlib.util.spec_from_file_location('captura_invitados',ROOT/'resources/tiktok/capturar.py');m=importlib.util.module_from_spec(spec);spec.loader.exec_module(m)
# Reintentos internos sin espera en las pruebas.
m.ESPERAS=(0,0,0)
def respuesta(d=None,text=None,status=200):return httpx.Response(status,request=httpx.Request('GET','https://www.tiktok.com/@invitado/live'),**({'text':text}if text is not None else{'json':d}))
def html(room,user=None):return '<script id="__UNIVERSAL_DATA_FOR_REHYDRATION__">'+json.dumps({'__DEFAULT_SCOPE__':{'webapp.live-detail':{'liveRoomUserInfo':{'user':user or{},'liveRoom':room}}}})+'</script>'

class InvitadosTest(unittest.TestCase):
    def test_sala_raiz_del_live_no_exige_que_invitado_y_anfitrion_sean_iguales(self):
        for user in ({'uniqueId':'titular'},{}):
            refs=m.referencias_live_html(html({'id':'7777777777777777777','status':2},user));self.assertEqual(refs[0]['sala'],'7777777777777777777')
        self.assertEqual(m.referencias_live_html(html({'id':7.777e18,'status':2})),[])
        self.assertEqual(m.referencias_live_html(html({'id':'7777777777777777777','status':4})),[])
        self.assertEqual(m.referencias_live_html('<script id="SIGI_STATE">'+json.dumps({'recommendations':[{'liveRoomUserInfo':{'liveRoom':{'id':'7777777777777777777','status':2}}}]})+'</script>'),[])

    def test_la_pagina_live_del_invitado_permite_comprobar_una_sala_sin_titular(self):
        async def run():
            calls=[];listo=asyncio.Event()
            class Client:
                web=S(get=AsyncMock(side_effect=[respuesta(text='Please wait'),respuesta(text=html({'id':'7777777777777777777','status':2}))]))
                async def connect(self,**kwargs):
                    calls.append(kwargs)
                    if len(calls)==1:raise ValueError()
                    listo.set()
            c=Client()
            with patch('TikTokLive.client.web.routes.fetch_room_id_api.FetchRoomIdAPIRoute.fetch_user_room_data',new=AsyncMock(return_value={})),redirect_stdout(io.StringIO()):await m.conectar_con_comprobacion(c,listo,'invitado')
            self.assertEqual(calls[1]['room_id'],7777777777777777777);self.assertTrue(calls[1]['fetch_live_check']);self.assertEqual(c._micv_fuente_sala,'pagina_live');self.assertEqual(c._micv_info_sala_publica['owner'],{})
        asyncio.run(run())

    def test_sin_id_publicado_no_se_inventa_una_sala(self):
        async def run():
            class Client:
                web=S(get=AsyncMock(return_value=respuesta({'data':{'status':2,'owner':{}}})))
                async def connect(self,**kwargs):raise ValueError()
            with patch('TikTokLive.client.web.routes.fetch_room_id_api.FetchRoomIdAPIRoute.fetch_user_room_data',new=AsyncMock(return_value={})),redirect_stdout(io.StringIO()),self.assertRaises(m.PerfilPublicoNoDisponible):await m.conectar_con_comprobacion(Client(),asyncio.Event(),'invitado')
        asyncio.run(run())

    def test_cache_reutiliza_html_entre_sdk_y_fallback_y_no_repite_denegaciones(self):
        async def run():
            get=AsyncMock(return_value=respuesta(text='Please wait'));c=S(web=S(get=get));m.instrumentar_consultas(c)
            await c.web.get(url='https://www.tiktok.com/@invitado/live',base_params=False);await c.web.get(url='https://www.tiktok.com/@invitado/live',base_params=False);self.assertEqual(get.await_count,1)
            # Un 403 bloquea solo esa ruta: no se repite, pero las demás vías siguen disponibles.
            original=AsyncMock(return_value=respuesta({},status=403));c=S(web=S(get=original));m.instrumentar_consultas(c)
            for url in ('https://www.tiktok.com/@invitado/live','https://www.tiktok.com/@invitado/live','https://www.tiktok.com/api-live/user/room/'):
                with self.assertRaises(httpx.HTTPStatusError):await c.web.get(url=url)
            self.assertEqual(original.await_count,2)
            # Un 429 sí detiene todas las rutas para respetar el límite.
            limite=AsyncMock(return_value=respuesta({},status=429));c=S(web=S(get=limite));m.instrumentar_consultas(c)
            for url in ('https://www.tiktok.com/@invitado/live','https://www.tiktok.com/api-live/user/room/'):
                with self.assertRaises(httpx.HTTPStatusError):await c.web.get(url=url)
            self.assertEqual(limite.await_count,1)
        asyncio.run(run())

    def test_comentarios_del_invitado_sin_anfitrion_se_emiten_normalmente(self):
        from TikTokLive.events import ConnectEvent,CommentEvent,LiveEndEvent
        class Client:
            def __init__(self,**kwargs):self.handlers={};self.room_id=7777777777777777777;self.room_info=None;self.web=S(get=AsyncMock(side_effect=ValueError('metadatos no disponibles')),close=AsyncMock())
            def on(self,event):
                def reg(f):self.handlers[event]=f;return f
                return reg
            async def connect(self,**kwargs):
                await self.handlers[ConnectEvent](S(room_id=self.room_id));await self.handlers[CommentEvent](S(content='Mensaje de sala con titular desconocido',user=S(unique_id='comentador',private_account=True),common=S(msg_id=123,create_time=1730000000)));await asyncio.sleep(.01);await self.handlers[LiveEndEvent](None)
            async def disconnect(self):pass
        out=io.StringIO()
        with patch('TikTokLive.TikTokLiveClient',Client),patch('TikTokLive.client.web.routes.fetch_room_id_api.FetchRoomIdAPIRoute.fetch_user_room_data',new=AsyncMock(return_value={})),redirect_stdout(out):asyncio.run(m.ejecutar('objetivo','invitado'))
        rows=[json.loads(x)for x in out.getvalue().splitlines()];inicio=next(x for x in rows if x['tipo']=='inicio');self.assertIsNone(inicio['deteccion']['anfitrion_usuario']);self.assertEqual(inicio['deteccion']['usuario_sala'],'invitado');self.assertTrue(any(x.get('texto')=='Mensaje de sala con titular desconocido'for x in rows))

    def test_id_real_en_metadatos_stream_se_comprueba_aunque_sala_propia_finalice(self):
        from TikTokLive.client.errors import UserOfflineError
        stream={'data':{'user':{'uniqueId':'invitado','roomId':'7777777777777777771'},'liveRoom':{'status':4,'streamData':{'pull_data':{'stream_data':json.dumps({'common':{'room_id':7777777777777777772},'data':{}})}}}}}
        self.assertEqual(m.referencias_stream_usuario(stream,'invitado')[0]['sala'],'7777777777777777772');self.assertEqual(m.referencias_stream_usuario(stream,'otra_cuenta'),[])
        async def run():
            calls=[];listo=asyncio.Event()
            class Client:
                web=object()
                async def connect(self,**kwargs):
                    calls.append(kwargs)
                    if kwargs.get('room_id')!=7777777777777777772:raise UserOfflineError()
                    listo.set()
            c=Client()
            with patch('TikTokLive.client.web.routes.fetch_room_id_api.FetchRoomIdAPIRoute.fetch_user_room_data',new=AsyncMock(return_value=stream)),redirect_stdout(io.StringIO()):await m.conectar_con_comprobacion(c,listo,'invitado')
            self.assertEqual(c._micv_fuente_sala,'metadatos_stream');self.assertTrue(calls[-1]['fetch_live_check'])
        asyncio.run(run())

    def test_flv_se_detecta_desde_metadatos_de_sala_sin_hls(self):
        url='https://pull-flv.tiktokcdn.com/stage/fixture.flv?sign=FICTICIO';info={'streamData':{'pull_data':{'stream_data':json.dumps({'data':{'sd':{'main':{'flv':url}}}})}}}
        self.assertIsNone(m.video_publico(info));self.assertEqual(m.video_flv_publico(info),url)

if __name__=='__main__':unittest.main()
