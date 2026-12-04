import asyncio
import importlib.util
import io
import json
import math
from pathlib import Path
from types import SimpleNamespace as S
from unittest.mock import AsyncMock,patch
from contextlib import redirect_stdout
import sys
import unittest
import httpx

ROOT=Path(__file__).resolve().parents[2];sys.path.insert(0,str(ROOT/'resources/tiktok'))
spec=importlib.util.spec_from_file_location('diagnostico',ROOT/'resources/tiktok/diagnosticar.py');m=importlib.util.module_from_spec(spec);spec.loader.exec_module(m)
def r(data=None,status=200,text=None):return httpx.Response(status,request=httpx.Request('GET','https://www.tiktok.com/fixture'),**({'text':text}if text is not None else {'json':data}))

class DiagnosticoTest(unittest.TestCase):
    def test_json_anidado_cookies_y_firmas_se_ocultan(self):
        v={'token':'SECRET','Cookie':'SECRET','Authorization':'Bearer SECRET','url':'https://edge.tiktokcdn.com/x?signature=SECRET','stream_data':json.dumps({'common':{'session_id':'SECRET'},'main':{'hls':'https://edge.tiktokcdn.com/v?token=SECRET'}})}
        limpio=json.dumps(m.sanear(v));self.assertNotIn('SECRET',limpio);self.assertIn('_json_anidado',limpio)
    def test_credenciales_y_firmas_fuera_de_urls_tambien_se_ocultan(self):
        d={'sign':'SECRETO','api_key':'SECRETO','access_hash':'SECRETO','URL':'HTTPS://user:SECRETO@edge.tiktokcdn.com/x?sign=SECRETO','mensaje':'sign=SECRETO'}
        self.assertNotIn('SECRETO',json.dumps(m.sanear(d)))
    def test_html_no_ejecuta_ni_muestra_scripts_ni_atributos(self):
        d=m.analizar(r(text='<html><script>token="SECRET"</script><h1 onclick="SECRET">Please wait...</h1></html>'),'demo')
        self.assertEqual(d['resultado'],'html_sin_perfil');self.assertEqual(d['http'],200);self.assertIn('Please wait',d['texto_html']);self.assertNotIn('SECRET',json.dumps(d));self.assertIn('linea',d['error_json']);self.assertEqual(len(d['sha256_respuesta']),64)
    def test_cabeceras_sensibles_no_se_exportan(self):
        response=r({'data':{}});response.headers['Set-Cookie']='SECRET';response.headers['Authorization']='SECRET';self.assertNotIn('SECRET',json.dumps(m.analizar(response,'demo')))
    def test_sala_antigua_no_se_presenta_como_chat_actual(self):
        d=m.analizar(r({'data':{'user':{'uniqueId':'demo','roomId':'7777777777777777777'},'liveRoom':{'status':4}}}),'demo')
        self.assertEqual(d['resultado'],'sala_finalizada_segun_api');self.assertIn('invitado',d['mensaje'])
    def test_api_raiz_asocia_sala_sin_nombre_del_anfitrion(self):
        d=m.analizar(r({'data':{'status':2,'id_str':'7777777777777777777'}}),'invitado')
        self.assertEqual(d['resultado'],'sala_publicada');self.assertFalse(d['perfil_coincide']);self.assertTrue(d['sala_detectada'])
    def test_fin_de_sala_en_endpoint_no_se_presenta_como_restriccion(self):
        d=m.analizar(r({'status_code':30003,'data':{'message':'room has finished','prompts':'This LIVE has ended'}}),'invitado')
        self.assertEqual(d['resultado'],'sala_finalizada_segun_api');self.assertIn('invitado',d['mensaje'])
    def test_limita_tamano_y_numeros_no_finitos(self):
        self.assertEqual(m.analizar(r(text='x'*(2*1024*1024+1)),'demo')['resultado'],'respuesta_demasiado_grande');self.assertEqual(m.sanear(float('nan')),'[numero no finito]')
    def test_diagnostico_continua_tras_403_y_se_detiene_en_limite_429(self):
        # Un 403 en una vía no impide revisar las demás (igual que el capturador).
        class Client:
            instance=None
            def __init__(self,**kwargs):Client.instance=self;self.web=S(params={},get=AsyncMock(return_value=r({},403)),close=AsyncMock())
        out=io.StringIO()
        with patch('TikTokLive.TikTokLiveClient',Client),redirect_stdout(out):asyncio.run(m.diagnosticar('demo'))
        self.assertEqual(Client.instance.web.get.await_count,4);rows=[json.loads(s)for s in out.getvalue().splitlines()];self.assertEqual(rows[-1]['tipo'],'fin');self.assertFalse(rows[-1]['interrumpido'])
        # Un 429 detiene la comprobación para respetar el límite.
        class Limitado(Client):
            def __init__(self,**kwargs):Client.instance=self;self.web=S(params={},get=AsyncMock(return_value=r({},429)),close=AsyncMock())
        out=io.StringIO()
        with patch('TikTokLive.TikTokLiveClient',Limitado),redirect_stdout(out):asyncio.run(m.diagnosticar('demo'))
        self.assertEqual(Client.instance.web.get.await_count,1);rows=[json.loads(s)for s in out.getvalue().splitlines()];self.assertTrue(rows[-1]['interrumpido'])
    def test_api_utiliza_parametros_sdk_y_html_no(self):
        class Client:
            instance=None
            def __init__(self,**kwargs):Client.instance=self;self.web=S(params={'aid':'1988','msToken':'SECRET'},get=AsyncMock(return_value=r({'data':{}})),close=AsyncMock())
        out=io.StringIO()
        with patch('TikTokLive.TikTokLiveClient',Client),redirect_stdout(out):asyncio.run(m.diagnosticar('demo'))
        self.assertEqual([v.kwargs['base_params']for v in Client.instance.web.get.call_args_list],[False,False,True,True]);self.assertNotIn('SECRET',out.getvalue())

if __name__=='__main__':unittest.main()
