import importlib.util
import ipaddress
import json
from pathlib import Path
import shutil
import subprocess
import tempfile
import unittest
from unittest.mock import patch
import httpx

spec=importlib.util.spec_from_file_location('video_flv',Path(__file__).resolve().parents[2]/'resources/tiktok/traer_video.py')
m=importlib.util.module_from_spec(spec);spec.loader.exec_module(m)

class VideoTest(unittest.TestCase):
    def test_rechaza_origenes_privados_credenciales_y_falsos_subdominios(self):
        for url in ['http://edge.tiktokcdn.com/v.flv','https://127.0.0.1/v.flv','https://tiktokcdn.com.evil.test/v.flv','https://user:clave@edge.tiktokcdn.com/v.flv','https://edge.tiktokcdn.com:8080/v.flv']:
            with self.assertRaises(ValueError):m.validar_url(url)
        for ip in ['127.0.0.1','169.254.169.254','::1','::ffff:8.8.8.8']:
            with patch.object(m.socket,'getaddrinfo',return_value=[(0,0,0,'',(ip,443))]),self.assertRaises(ValueError):m.validar_dns('edge.tiktokcdn.com')
        self.assertEqual(m.validar_url('https://edge.tiktokcdn.com/v.flv?sign=SECRETO'),'edge.tiktokcdn.com')

    def test_extrae_solo_rutas_de_video_y_no_recomendaciones(self):
        url='https://edge.tiktokcdn.com/a.flv?sign=SECRETO'
        d={'data':{'liveRoom':{'streamData':{'pull_data':{'stream_data':json.dumps({'data':{'sd':{'main':{'flv':url}},'hd':{'main':{'flv':url}},'origin':{'main':{'flv':'http://127.0.0.1/a.flv'}}}})}}},'recommendations':[{'flv':'https://edge.tiktokcdn.com/otro.flv'}]}}
        self.assertEqual(m.extraer_flv(d),[{'calidad':'sd','url':url}]);self.assertEqual(m.extraer_flv(None),[])

    def test_http_403_se_respeta_sin_reintento_y_redireccion_privada_se_rechaza(self):
        llamadas=[]
        def handler(req):llamadas.append(str(req.url));return httpx.Response(403)
        original=httpx.Client
        with patch.object(m,'validar_dns'),patch.object(m.httpx,'Client',side_effect=lambda **k:original(transport=httpx.MockTransport(handler),**k)):
            with self.assertRaises(httpx.HTTPStatusError):list(m.leer_flv('https://edge.tiktokcdn.com/v.flv'))
        self.assertEqual(len(llamadas),1)
        def redirect(req):return httpx.Response(302,headers={'Location':'https://127.0.0.1/v.flv'})
        with patch.object(m,'validar_dns'),patch.object(m.httpx,'Client',side_effect=lambda **k:original(transport=httpx.MockTransport(redirect),**k)),self.assertRaises(ValueError):list(m.leer_flv('https://edge.tiktokcdn.com/v.flv'))

    def test_cuerpo_html_no_se_entrega_a_ffmpeg(self):
        original=httpx.Client
        with patch.object(m,'validar_dns'),patch.object(m.httpx,'Client',side_effect=lambda **k:original(transport=httpx.MockTransport(lambda r:httpx.Response(200,text='<html>Please wait</html>')),**k)),self.assertRaisesRegex(ValueError,'respuesta_no_flv'):
            list(m.leer_flv('https://edge.tiktokcdn.com/v.flv'))

    @unittest.skipUnless(shutil.which('ffmpeg')and shutil.which('ffprobe'),'FFmpeg/ffprobe no instalados')
    def test_flv_real_se_convierte_a_h264_aac_y_ventana_rotativa(self):
        with tempfile.TemporaryDirectory()as tmp:
            p=Path(tmp);flv=p/'fixture.flv';out=p/'salida'
            subprocess.run(['ffmpeg','-loglevel','error','-f','lavfi','-i','testsrc2=size=320x568:rate=15','-f','lavfi','-i','sine=frequency=440','-t','24','-c:v','libx264','-preset','ultrafast','-threads','1','-c:a','aac','-f','flv',str(flv)],check=True)
            def chunks():
                with flv.open('rb')as f:
                    while b:=f.read(65536):yield b
            m.convertir(chunks(),out)
            playlist=(out/'index.m3u8').read_text();self.assertIn('#EXT-X-ENDLIST',playlist);self.assertLessEqual(len(list(out.glob('seg-*.ts'))),7)
            first=next(out.glob('seg-*.ts'))
            info=json.loads(subprocess.check_output(['ffprobe','-v','error','-show_streams','-of','json',str(first)]))
            self.assertEqual({s['codec_name']for s in info['streams']},{'h264','aac'});estado=json.loads((out/'estado.json').read_text());self.assertEqual(estado['estado'],'finalizado');self.assertEqual(estado['video']['width'],320);self.assertEqual(estado['video']['codec_name'],'h264');self.assertGreater(estado['bytes_recibidos'],0)

if __name__=='__main__':unittest.main()
