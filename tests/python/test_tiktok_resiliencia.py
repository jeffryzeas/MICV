import asyncio
import importlib.util
import io
import json
from pathlib import Path
from types import SimpleNamespace as S
from contextlib import redirect_stdout
from unittest.mock import AsyncMock,patch
import unittest
import httpx

spec=importlib.util.spec_from_file_location('capturar_resiliente',Path(__file__).resolve().parents[2]/'resources/tiktok/capturar.py')
m=importlib.util.module_from_spec(spec);spec.loader.exec_module(m)
def respuesta(data=None,status=200,text=None):
    kw={'text':text} if text is not None else {'json':data}
    return httpx.Response(status,request=httpx.Request('GET','https://www.tiktok.com/fixture'),**kw)
def html_live(user='demo'):
    return '<script id="SIGI_STATE" type="application/json">'+json.dumps({'LiveRoom':{'liveRoomUserInfo':{'user':{'uniqueId':user,'roomId':'7777777777777777777'}}}})+'</script>'

class ResilienciaTest(unittest.TestCase):
    def test_json_o_typeerror_inicial_no_impiden_descubrir_la_sala_en_html_live(self):
        async def run(error):
            listo=asyncio.Event();calls=[]
            class Client:
                web=S(get=AsyncMock(side_effect=[respuesta(text='<html>Perfil sin estado</html>'),respuesta(text=html_live())]))
                async def connect(self,**kwargs):
                    calls.append(kwargs)
                    if len(calls)==1:raise error
                    listo.set()
            api=AsyncMock(side_effect=json.JSONDecodeError('no JSON','SECRET',0));c=Client()
            with patch('TikTokLive.client.web.routes.fetch_room_id_api.FetchRoomIdAPIRoute.fetch_user_room_data',new=api),redirect_stdout(io.StringIO()):await m.conectar_con_comprobacion(c,listo,'demo')
            self.assertEqual(len(calls),2);self.assertEqual(calls[-1]['room_id'],7777777777777777777);self.assertTrue(calls[-1]['fetch_live_check']);self.assertTrue(calls[-1]['process_connect_events'])
            self.assertEqual(c.web.get.call_args_list[-1].kwargs['url'],'https://www.tiktok.com/@demo/live')
        for e in [json.JSONDecodeError('no JSON','SECRET',0),TypeError('SECRET'),ValueError('SECRET')]:asyncio.run(run(e))

    def test_html_ilegible_no_se_presenta_como_sala_ausente(self):
        async def run():
            class Client:
                web=S(get=AsyncMock(return_value=respuesta({'data':{}})))
                async def connect(self,**kwargs):raise ValueError('respuesta incorrecta')
            with patch('TikTokLive.client.web.routes.fetch_room_id_api.FetchRoomIdAPIRoute.fetch_user_room_data',new=AsyncMock(return_value=[])),redirect_stdout(io.StringIO()):
                with self.assertRaises(m.PerfilPublicoNoDisponible):await m.conectar_con_comprobacion(Client(),asyncio.Event(),'demo')
        asyncio.run(run());d=m.clasificar_error(m.PerfilPublicoNoDisponible());self.assertEqual(d['codigo'],'perfil_no_legible');self.assertEqual(d['espera_segundos'],120)

    def test_no_se_utiliza_una_sala_de_recomendaciones_o_de_otro_usuario(self):
        self.assertIsNone(m.usuario_de_perfil_html(html_live('otro'),'demo'))
        self.assertIsNone(m.usuario_de_perfil_html('<script id="SIGI_STATE">'+json.dumps({'__DEFAULT_SCOPE__':[],'UserModule':[]})+'</script>','demo'))
        self.assertIsNone(m.sala_de_perfil({'uniqueId':'otro','roomId':'7777777777777777777'},'demo'))

    def test_sala_finalizada_con_prompts_no_se_clasifica_como_restriccion(self):
        from TikTokLive.client.errors import UserOfflineError
        async def run():
            web=S(params={},get=AsyncMock(return_value=respuesta({'status_code':30003,'data':{'message':'room has finished','prompts':'This LIVE has ended'}})))
            with self.assertRaises(UserOfflineError):await m.InfoSalaPublica(web)(unique_id='demo')
        asyncio.run(run())

    def test_api_directa_recupera_sala_solo_del_propietario_solicitado(self):
        async def run(alias):
            listo=asyncio.Event();calls=[]
            class Client:
                web=S(get=AsyncMock(side_effect=[respuesta(text='Please wait'),respuesta(text='Please wait'),respuesta({'data':{'owner':{'display_id':alias},'id_str':'7777777777777777777','status':2}})]))
                async def connect(self,**kwargs):
                    calls.append(kwargs)
                    if len(calls)==1:raise ValueError('incompatible')
                    listo.set()
            c=Client()
            with patch('TikTokLive.client.web.routes.fetch_room_id_api.FetchRoomIdAPIRoute.fetch_user_room_data',new=AsyncMock(return_value={})),redirect_stdout(io.StringIO()):
                if alias=='demo':
                    await m.conectar_con_comprobacion(c,listo,'demo');self.assertEqual(c._micv_fuente_sala,'api_sala');self.assertTrue(calls[-1]['fetch_live_check'])
                else:
                    with self.assertRaises(m.PerfilPublicoNoDisponible):await m.conectar_con_comprobacion(c,listo,'demo')
                    self.assertEqual(len(calls),1)
        asyncio.run(run('demo'));asyncio.run(run('otro'))

    def test_metadatos_vacios_json_invalido_y_http_503_son_opcionales(self):
        async def run():
            for r in [respuesta({'data':{}}),respuesta(text='no JSON'),respuesta({},503)]:
                web=S(params={'room_id':'7777777777777777777'},get=AsyncMock(return_value=r))
                with redirect_stdout(io.StringIO()):self.assertEqual(await m.InfoSalaParaChat(web)(),{})
        asyncio.run(run())

    def test_la_recuperacion_no_omite_acceso_denegado_limites_ni_avisos_restrictivos(self):
        from TikTokLive.client.errors import AgeRestrictedError
        async def run():
            for code in [401,403,429]:
                web=S(params={'room_id':'7777777777777777777'},get=AsyncMock(return_value=respuesta({},code)))
                with self.assertRaises(httpx.HTTPStatusError):await m.InfoSalaParaChat(web)()
            web=S(params={'room_id':'7777777777777777777'},get=AsyncMock(return_value=respuesta({'data':{'prompts':{},'status':2}})))
            with self.assertRaises(AgeRestrictedError):await m.InfoSalaParaChat(web)()
        asyncio.run(run())

    def test_un_fallo_en_la_firma_no_dispara_consultas_de_perfiles_adicionales(self):
        async def run():
            class Client:
                _micv_etapa='firma'
                web=S(get=AsyncMock())
                async def connect(self,**kwargs):raise json.JSONDecodeError('invalid','SECRET',0)
            api=AsyncMock();c=Client()
            with patch('TikTokLive.client.web.routes.fetch_room_id_api.FetchRoomIdAPIRoute.fetch_user_room_data',new=api),self.assertRaises(json.JSONDecodeError):await m.conectar_con_comprobacion(c,asyncio.Event(),'demo')
            api.assert_not_awaited();c.web.get.assert_not_awaited()
        asyncio.run(run())

    def test_la_etapa_se_conserva_en_el_diagnostico_sin_datos_remotos(self):
        async def run():
            c=S(web=S(fetch_signed_websocket=AsyncMock(side_effect=json.JSONDecodeError('SECRET','SECRET',0))))
            m.instrumentar_consultas(c)
            try:await c.web.fetch_signed_websocket('web')
            except Exception as e:
                out=io.StringIO()
                with redirect_stdout(out):m.informar_error(e,c._micv_etapa)
                rows=[json.loads(v)for v in out.getvalue().splitlines()];self.assertEqual(rows[0]['etapa'],'firma');self.assertNotIn('SECRET',out.getvalue());self.assertEqual(rows[1]['espera_segundos'],120)
        asyncio.run(run())

    def test_comentarios_reales_del_adaptador_sin_metadatos_ni_video(self):
        from TikTokLive.events import ConnectEvent,CommentEvent,LiveEndEvent
        class Client:
            def __init__(self,**kwargs):
                self.handlers={};self.room_id=7777777777777777777;self.room_info=None;self.web=S(params={'room_id':str(self.room_id)},get=AsyncMock(return_value=respuesta({},503)),close=AsyncMock())
            def on(self,event):
                def register(f):self.handlers[event]=f;return f
                return register
            async def connect(self,**kwargs):
                self.room_info=await self.web.fetch_room_info()
                await self.handlers[ConnectEvent](S(room_id=self.room_id))
                await self.handlers[CommentEvent](S(content='Comentario sin video',user=S(unique_id='persona',nickname='Persona',private_account=True),common=S(msg_id=555,create_time=1730000000)))
                await asyncio.sleep(.01);await self.handlers[LiveEndEvent](None)
            async def disconnect(self):pass
        out=io.StringIO()
        with patch('TikTokLive.TikTokLiveClient',Client),redirect_stdout(out):asyncio.run(m.ejecutar('demo'))
        rows=[json.loads(x)for x in out.getvalue().splitlines()];self.assertEqual([x['texto']for x in rows if x['tipo']=='comentario'],['Comentario sin video']);self.assertTrue(any(x['tipo']=='inicio' and x['video_hls'] is None for x in rows))

if __name__=='__main__':unittest.main()
