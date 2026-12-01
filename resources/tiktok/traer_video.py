#!/usr/bin/env python3
"""FLV público autorizado → HLS H.264/AAC con ventana rotativa. Entrada por stdin."""
import httpx
import ipaddress
import json
import os
from pathlib import Path
import re
import signal
import socket
import subprocess
import sys
import time
from urllib.parse import urlparse,urljoin

def validar_url(url):
    if not isinstance(url,str)or len(url)>2048 or re.search(r'[\x00-\x20\x7f]',url):raise ValueError('url_no_valida')
    p=urlparse(url);host=(p.hostname or '').lower()
    if p.scheme!='https'or p.username or p.password or p.port not in (None,443)or p.fragment or not any(host.endswith('.'+d)for d in ('tiktokcdn.com','tiktokcdn-us.com','tiktokcdn-eu.com')):raise ValueError('origen_no_permitido')
    return host

def validar_dns(host):
    ips={v[4][0]for v in socket.getaddrinfo(host,443,type=socket.SOCK_STREAM)}
    if not ips:raise ValueError('dns_no_publico')
    for texto in ips:
        ip=ipaddress.ip_address(texto)
        if not ip.is_global or isinstance(ip,ipaddress.IPv6Address)and ip.ipv4_mapped is not None:raise ValueError('dns_no_publico')

def extraer_flv(data):
    if not isinstance(data,dict):return []
    d=data.get('data')if isinstance(data.get('data'),dict)else data
    live=d.get('liveRoom')if isinstance(d.get('liveRoom'),dict)else{}
    stream=d.get('stream_url')if isinstance(d.get('stream_url'),dict)else{}
    fuentes=[('principal',stream.get('flv_pull_url'))]
    entradas=[]
    core=stream.get('live_core_sdk_data')
    if isinstance(core,dict):entradas.append(core.get('pull_data'))
    sd=live.get('streamData')
    if isinstance(sd,dict):entradas.append(sd.get('pull_data'))
    sd=d.get('streamData')
    if isinstance(sd,dict):entradas.append(sd.get('pull_data'))
    for entrada in entradas:
        try:
            datos=json.loads(entrada['stream_data'])['data']
            for calidad in ('sd','ld','hd','origin'):fuentes.append((calidad,datos.get(calidad,{}).get('main',{}).get('flv')))
        except (ValueError,TypeError,KeyError,AttributeError):continue
    resultado=[];vistas=set()
    for calidad,url in fuentes:
        try:
            validar_url(url)
            if not urlparse(url).path.lower().endswith('.flv')or url in vistas:continue
            vistas.add(url);resultado.append({'calidad':calidad,'url':url})
        except (ValueError,TypeError):continue
    return resultado[:4]

def leer_flv(url):
    with httpx.Client(timeout=httpx.Timeout(12,connect=8),follow_redirects=False,headers={'User-Agent':'Mozilla/5.0','Referer':'https://www.tiktok.com/','Origin':'https://www.tiktok.com'})as c:
        for salto in range(3):
            validar_dns(validar_url(url))
            with c.stream('GET',url)as r:
                if r.status_code in (301,302,303,307,308):
                    if salto==2:raise ValueError('demasiadas_redirecciones')
                    url=urljoin(url,r.headers.get('location',''));continue
                r.raise_for_status();primero=True;cabecera=b''
                for chunk in r.iter_bytes(65536):
                    if primero:
                        cabecera+=chunk
                        if len(cabecera)<3:continue
                        if not cabecera.startswith(b'FLV'):raise ValueError('respuesta_no_flv')
                        chunk=cabecera;primero=False
                    yield chunk
                return

def estado(carpeta,**d):
    p=Path(carpeta)/'estado.json';tmp=p.with_suffix('.tmp');tmp.write_text(json.dumps({'ms':int(time.time()*1000),**d}));tmp.chmod(0o600);tmp.replace(p)

def datos_video(carpeta, ffmpeg):
    """Inspecciona únicamente un segmento local generado, nunca una URL."""
    segmentos=list(Path(carpeta).glob('seg-*.ts'))
    if not segmentos:return {}
    probe=str(Path(ffmpeg).with_name('ffprobe'))
    try:
        r=subprocess.run([probe,'-v','error','-select_streams','v:0','-show_entries','stream=codec_name,width,height,avg_frame_rate','-of','json',str(segmentos[-1])],capture_output=True,timeout=2,check=True)
        if len(r.stdout)>4096:return {}
        d=json.loads(r.stdout)['streams'][0]
        return {k:d[k]for k in ('codec_name','width','height','avg_frame_rate')if k in d}
    except (OSError,subprocess.SubprocessError,ValueError,KeyError,IndexError):return {}

def convertir(chunks,carpeta,ffmpeg='ffmpeg',max_segundos=1800):
    carpeta=Path(carpeta);carpeta.mkdir(parents=True,exist_ok=True);estado(carpeta,estado='preparando',mensaje='Conectando el origen FLV y preparando video compatible.')
    args=[ffmpeg,'-hide_banner','-loglevel','error','-y','-f','flv','-i','pipe:0','-map','0:v:0','-map','0:a?',
          '-vf','scale=w=min(720\\,iw):h=-2,format=yuv420p','-r','25','-c:v','libx264','-preset','veryfast','-tune','zerolatency','-threads','2','-b:v','1200k','-maxrate','1800k','-bufsize','2400k','-g','50','-keyint_min','50','-sc_threshold','0',
          '-c:a','aac','-b:a','96k','-f','hls','-hls_time','2','-hls_list_size','6','-hls_delete_threshold','1','-hls_flags','delete_segments+independent_segments+omit_endlist',
          '-hls_segment_filename',str(carpeta/'seg-%06d.ts'),str(carpeta/'index.m3u8')]
    p=subprocess.Popen(args,stdin=subprocess.PIPE,stdout=subprocess.DEVNULL,stderr=subprocess.DEVNULL);inicio=time.monotonic();listo=False;metadatos={};bytes_recibidos=0
    def parar(*_):
        p.terminate();raise KeyboardInterrupt()
    anteriores={}
    if __name__=='__main__':
        for sig in (signal.SIGTERM,signal.SIGINT):anteriores[sig]=signal.signal(sig,parar)
    try:
        for chunk in chunks:
            bytes_recibidos+=len(chunk)
            if time.monotonic()-inicio>max_segundos:break
            if p.poll()is not None:raise ValueError('ffmpeg_interrumpido')
            p.stdin.write(chunk);p.stdin.flush()
            if not listo and (carpeta/'index.m3u8').is_file():
                listo=True;metadatos=datos_video(carpeta,ffmpeg);estado(carpeta,estado='reproduciendo',video=metadatos,bytes_recibidos=bytes_recibidos,mensaje='Video compatible H.264/AAC disponible. El chat es independiente.')
        p.stdin.close();p.wait(timeout=10)
        if p.returncode:raise ValueError('conversion_fallida')
        manifiesto=carpeta/'index.m3u8'
        if not manifiesto.is_file():raise ValueError('video_sin_cuadros')
        if '#EXT-X-ENDLIST' not in manifiesto.read_text():
            with manifiesto.open('a')as f:f.write('\n#EXT-X-ENDLIST\n')
        estado(carpeta,estado='finalizado',video=metadatos or datos_video(carpeta,ffmpeg),bytes_recibidos=bytes_recibidos,mensaje='El origen de video terminó. Puede preparar un enlace vigente nuevamente.')
    finally:
        if p.poll()is None:
            p.terminate()
            try:p.wait(timeout=3)
            except subprocess.TimeoutExpired:p.kill();p.wait()
        for sig,old in anteriores.items():signal.signal(sig,old)

def main():
    op=json.load(sys.stdin);carpeta=Path(op['carpeta']);url=op['url'];validar_url(url)
    try:convertir(leer_flv(url),carpeta,op.get('ffmpeg','ffmpeg'))
    except (KeyboardInterrupt,SystemExit):pass
    except Exception as exc:
        codigo='origen_no_disponible';http=None
        if isinstance(exc,httpx.HTTPStatusError):http=exc.response.status_code;codigo='acceso_denegado'if http in(401,403)else 'limite_origen'if http==429 else 'error_http'
        elif isinstance(exc,ValueError)and re.fullmatch(r'[a-z_]{1,50}',str(exc)):codigo=str(exc)
        estado(carpeta,estado='error',codigo=codigo,http=http,clase=type(exc).__name__,mensaje='No se pudo preparar el video desde ese enlace. Revise vigencia, acceso del origen y FFmpeg; la captura de comentarios continúa.')

if __name__=='__main__':main()
