#!/usr/bin/env python3
"""Diagnóstico público acotado: no firma WebSockets, no guarda comentarios ni credenciales."""
import argparse
import os
import asyncio
import hashlib
import importlib.metadata
import json
import math
import platform
import re
import time
from datetime import datetime, timezone
from html.parser import HTMLParser
from urllib.parse import urlsplit, urlunsplit

from capturar import EstadoPublicoHTML, usuario_de_perfil_html, sala_de_perfil, referencias_live_html, referencias_stream_usuario

SECRETOS = re.compile(r"token|cookie|password|passwd|secret|signature|authorization|session|verifyfp|nonce|x-bogus|x-gnarly|ttwid|mskey|api_hash|access_hash|api[_-]?key|(^|[_-])sign($|[_-])", re.I)

def sanear(valor, nivel=0):
    if nivel > 8:
        return '[profundidad limitada]'
    if isinstance(valor, dict):
        return {str(k)[:100]: '[oculto]' if SECRETOS.search(str(k)) else sanear(v, nivel+1) for k,v in list(valor.items())[:80]}
    if isinstance(valor, list):
        return [sanear(v, nivel+1) for v in valor[:30]]
    if isinstance(valor, str):
        if valor.lstrip().startswith(('{','[')):
            try:
                anidado=json.loads(valor)
                if isinstance(anidado,(dict,list)):return {'_json_anidado':sanear(anidado,nivel+1)}
            except (ValueError,RecursionError):pass
        def url(m):
            try:
                p=urlsplit(m.group(0));return urlunsplit((p.scheme,p.hostname or '',p.path,'[oculto]' if p.query else '', ''))
            except ValueError:return '[URL omitida]'
        texto=re.sub(r'https?://[^\s<>"\']+',url,valor,flags=re.I)
        texto=re.sub(r'(?i)(token|password|cookie|secret|authorization|session|signature|sign|api_hash|access_hash)\s*[:=]\s*[^\r\n,;]+',r'\1=[oculto]',texto)
        return texto[:2000]
    if isinstance(valor,float) and not math.isfinite(valor):return '[numero no finito]'
    return valor if valor is None or isinstance(valor,(bool,int,float)) else '[tipo omitido]'

class TextoHTML(HTMLParser):
    def __init__(self):super().__init__();self.ignorar=0;self.textos=[]
    def handle_starttag(self, tag, attrs):
        if tag in ('script','style'):self.ignorar+=1
    def handle_endtag(self, tag):
        if tag in ('script','style'):self.ignorar=max(0,self.ignorar-1)
    def handle_data(self,data):
        if not self.ignorar and len(self.textos)<100:self.textos.append(data.strip())

def analizar(respuesta, usuario):
    cuerpo=respuesta.content
    d={'http':respuesta.status_code,'bytes':len(cuerpo),'sha256_respuesta':hashlib.sha256(cuerpo).hexdigest(),
       'cabeceras':{k:respuesta.headers[k][:200] for k in ('content-type','content-length','date','server','retry-after') if k in respuesta.headers},
       'json_valido':False,'perfil_coincide':False,'sala_detectada':False}
    if len(cuerpo)>2*1024*1024:
        return d|{'resultado':'respuesta_demasiado_grande','mensaje':'No se interpreta un cuerpo de más de 2 MiB.'}
    try:
        data=respuesta.json();d['json_valido']=True;d['json']=sanear(data);d['salas_en_stream']=[r['sala']for r in referencias_stream_usuario(data,usuario)]
        vista=json.dumps(d['json'],ensure_ascii=True,allow_nan=False)
        if len(vista)>30000:d['json']={'vista_previa':vista[:30000],'recortado':True}
        if isinstance(data,dict):
            info=data.get('data');perfil=info.get('user') if isinstance(info,dict) else None
            if isinstance(perfil,dict):
                d['perfil_coincide']=str(perfil.get('uniqueId')or'').lower()==usuario
                d['sala_detectada']=d['perfil_coincide'] and bool(sala_de_perfil(perfil,usuario))
                room=info.get('liveRoom')if isinstance(info.get('liveRoom'),dict)else{}
                d['estado_sala_declarado']=room.get('status',perfil.get('status'))
            if isinstance(info,dict) and info.get('message')=='room has finished':d['estado_sala_declarado']=4
            if isinstance(info,dict) and info.get('status') in (2,4):d['estado_sala_declarado']=info['status']
            if isinstance(info,dict) and isinstance(info.get('owner'),dict):
                owner=info['owner'];alias=str(owner.get('display_id')or owner.get('unique_id')or owner.get('uniqueId')or'').lower()
                d['perfil_coincide']=alias==usuario
                d['sala_detectada']=bool(re.fullmatch(r'[1-9][0-9]{4,39}',str(info.get('id_str')or info.get('id')or''))) and info.get('status')==2
            if isinstance(info,dict) and info.get('status')==2 and type(info.get('id_str')or info.get('id')) in (str,int):d['sala_detectada']=bool(re.fullmatch(r'[1-9][0-9]{4,39}',str(info.get('id_str')or info.get('id'))))
    except (ValueError,UnicodeError) as exc:
        d['error_json']={'clase':type(exc).__name__,'mensaje':getattr(exc,'msg','No se pudo interpretar JSON'),'linea':getattr(exc,'lineno',None),'columna':getattr(exc,'colno',None),'posicion':getattr(exc,'pos',None)}
        texto=respuesta.text
        estado=EstadoPublicoHTML();estado.feed(texto)
        d['estados_html']=len(estado.estados)
        d['claves_estado']=[[str(k)[:80]for k in list(v)[:15]]for v in estado.estados if isinstance(v,dict)][:3]
        perfil=usuario_de_perfil_html(texto,usuario);d['perfil_coincide']=bool(perfil);d['sala_detectada']=bool(sala_de_perfil(perfil,usuario))
        refs=referencias_live_html(texto);d['referencias_live']=[{'sala':r['sala'],'estado':r['info'].get('status'),'anfitrion':(r['info'].get('owner')or{}).get('uniqueId')or(r['info'].get('owner')or{}).get('display_id')}for r in refs]
        if refs:d['sala_detectada']=True;d['estado_sala_declarado']=refs[0]['info'].get('status')
        elif isinstance(perfil,dict) and perfil.get('status')==4:d['estado_sala_declarado']=4
        visible=TextoHTML();visible.feed(texto);d['texto_html']=sanear(' '.join(visible.textos))[:1500]
        d['indicios_verificacion']=any(v in texto.lower()for v in ('captcha_verify_container','secsdk-captcha-wrapper','verify to continue','access denied'))
    if respuesta.status_code in (401,403):d['resultado']='acceso_denegado';d['mensaje']='El servidor rechazó esta consulta. No se interpreta como perfil privado.'
    elif respuesta.status_code==429:d['resultado']='limitado';d['mensaje']='El servidor solicitó reducir las peticiones; revise Retry-After.'
    elif respuesta.status_code>=400:d['resultado']='error_http';d['mensaje']='La consulta devolvió un error HTTP.'
    elif d.get('estado_sala_declarado')==4:d['resultado']='sala_finalizada_segun_api'if d['json_valido']else'sala_finalizada_segun_html';d['mensaje']='La respuesta indica una sala finalizada. No permite localizar otra sala donde esta cuenta pudiera estar como invitado.'
    elif d['sala_detectada']:d['resultado']='sala_publicada';d['mensaje']='La respuesta publica una sala asociada al usuario; aún no se ha comprobado el chat.'
    elif d['json_valido'] and isinstance(d.get('json'),dict) and d['json'].get('status_code')==4003110 and not str(((d['json'].get('data') or {}) if isinstance(d['json'].get('data'),dict) else {}).get('prompts') or '').strip():d['resultado']='metadatos_negados';d['mensaje']='TikTok negó los metadatos de la sala a esta IP (4003110 sin aviso de restricción). El capturador intenta el chat igualmente; una clave de firma o un proxy residencial reducen este bloqueo.'
    elif not d['json_valido'] and 'please wait' in d.get('texto_html','').lower():d['resultado']='pagina_antibot';d['mensaje']='TikTok mostró su pantalla anti-bot ("Please wait") a esta IP. El capturador usa entonces la API del usuario; un proxy residencial evita esta pantalla.'
    elif not d['json_valido'] and not d['perfil_coincide']:d['resultado']='html_sin_perfil';d['mensaje']='Se recibió HTML sin un perfil legible. HTTP 200 no confirma que se haya recibido la página de LIVE.'
    else:d['resultado']='sin_sala_confirmada';d['mensaje']='La respuesta no permite confirmar una sala activa para este usuario.'
    return d

def emitir(tipo,**d):
    print(json.dumps({'v':1,'tipo':tipo,'utc':datetime.now(timezone.utc).isoformat(),**d},ensure_ascii=True,allow_nan=False),flush=True)

async def prueba_chat(usuario, sala, proxies, segundos=12):
    """Abre el chat público unos segundos, igual que el capturador. Solo cuenta eventos: no guarda contenido."""
    from TikTokLive import TikTokLiveClient
    from TikTokLive.events import ConnectEvent, CommentEvent, RoomUserSeqEvent
    import httpx
    opciones = {'web_proxy': httpx.Proxy(proxies[0]), 'ws_proxy': httpx.Proxy(proxies[0])} if proxies else {}
    estado = {'conectado': False, 'comentarios': 0, 'espectadores': None}
    listo = asyncio.Event()
    resultado = {'sala': str(sala), 'comprobacion_live': 'no_realizada', 'conectado': False, 'comentarios_recibidos': 0}
    for comprobar in (True, False):
        client = TikTokLiveClient(unique_id=usuario, **opciones)

        @client.on(ConnectEvent)
        async def _conectado(_):
            estado['conectado'] = True; listo.set()

        @client.on(CommentEvent)
        async def _comentario(_):
            estado['comentarios'] += 1

        @client.on(RoomUserSeqEvent)
        async def _audiencia(ev):
            estado['espectadores'] = int(getattr(ev, 'total', 0) or 0)

        try:
            await asyncio.wait_for(client.start(room_id=int(sala), fetch_live_check=comprobar, fetch_room_info=False, process_connect_events=True), 12)
            resultado['comprobacion_live'] = 'confirmada' if comprobar else 'sin_respuesta_conexion_directa'
            try:
                await asyncio.wait_for(listo.wait(), 6)
            except asyncio.TimeoutError:
                pass
            fin = time.monotonic() + segundos
            while time.monotonic() < fin and estado['comentarios'] < 5:
                await asyncio.sleep(0.5)
            break
        except Exception as exc:
            nombre = type(exc).__name__
            nombre = nombre if re.fullmatch(r'[A-Za-z0-9_]{1,80}', nombre) else 'Exception'
            if comprobar and nombre in ('MissingRoomIdInResponse', 'JSONDecodeError', 'KeyError', 'IndexError'):
                resultado['comprobacion_live'] = 'sin_respuesta'
                continue
            resultado['error'] = {'clase': nombre, 'http': getattr(getattr(exc, 'response', None), 'status_code', None), 'motivo': getattr(getattr(exc, 'reason', None), 'name', None)}
            break
        finally:
            try:
                await client.disconnect()
            except Exception:
                pass
            try:
                await client.web.close()
            except Exception:
                pass
    resultado.update(conectado=estado['conectado'], comentarios_recibidos=estado['comentarios'], espectadores=estado['espectadores'])
    clase = (resultado.get('error') or {}).get('clase')
    if estado['conectado']:
        resultado['resultado'] = 'chat_conectado'
        resultado['mensaje'] = f"El chat público conectó. Comentarios recibidos durante la prueba: {estado['comentarios']}. El capturador puede registrar este LIVE."
    elif clase == 'UserOfflineError':
        resultado['resultado'] = 'sin_live'; resultado['mensaje'] = 'TikTok indicó que la sala ya no está en vivo.'
    elif clase in ('SignatureRateLimitError',) or (resultado.get('error') or {}).get('http') == 429 or (resultado.get('error') or {}).get('motivo') == 'RATE_LIMIT':
        resultado['resultado'] = 'firma_limitada'; resultado['mensaje'] = 'El servicio de firma limitó la conexión. Configure TIKTOK_SIGN_API_KEY para evitarlo.'
    elif clase in ('SignAPIError', 'AuthenticatedWebSocketConnectionError'):
        resultado['resultado'] = 'firma_fallida'; resultado['mensaje'] = 'Falló la firma de la conexión al chat. Una clave de firma (TIKTOK_SIGN_API_KEY) suele resolverlo.'
    elif clase in ('AgeRestrictedError',):
        resultado['resultado'] = 'acceso_restringido'; resultado['mensaje'] = 'TikTok exige iniciar sesión para este LIVE (restricción de acceso).'
    elif clase:
        resultado['resultado'] = 'chat_rechazado'; resultado['mensaje'] = 'TikTok no entregó el chat a esta conexión. Pruebe con un proxy residencial y una clave de firma.'
    else:
        resultado['resultado'] = 'chat_sin_evento'; resultado['mensaje'] = 'La conexión se abrió pero TikTok no envió el evento de inicio a tiempo.'
    return resultado


async def diagnosticar(usuario):
    from TikTokLive import TikTokLiveClient
    from TikTokLive.client.web.web_settings import WebDefaults
    proxies=[v.strip() for v in (os.environ.get('TIKTOK_PROXY') or '').split(',') if re.fullmatch(r'https?://[^\s,]{3,500}',v.strip())]
    import httpx
    c=TikTokLiveClient(unique_id=usuario,**({'web_proxy':httpx.Proxy(proxies[0])} if proxies else {}))
    emitir('inicio',usuario=usuario,python=platform.python_version(),tiktoklive=importlib.metadata.version('TikTokLive'),consultas=5,clave_firma=bool(os.environ.get('SIGN_API_KEY')),proxies=len(proxies),
           parametros_base={k:c.web.params[k]for k in ('aid','app_name','device_platform','app_language','browser_language','region')if k in c.web.params})
    consultas=[('perfil_html',f'https://www.tiktok.com/@{usuario}',{}),('live_html',f'https://www.tiktok.com/@{usuario}/live',{}),
               ('api_usuario',WebDefaults.tiktok_app_url+'/api-live/user/room/',{'uniqueId':usuario,'sourceType':54}),
               ('api_sala',WebDefaults.tiktok_webcast_url+'/room/info_by_user/',{'unique_id':usuario})]
    sala_en_vivo=None
    try:
        for etapa,url,parametros in consultas:
            emitir('consulta',etapa=etapa,url=url,parametros=parametros);inicio=time.monotonic()
            try:
                r=await asyncio.wait_for(c.web.get(url=url,extra_params=parametros,base_params=etapa.startswith('api_')),8)
                datos=analizar(r,usuario)
            except Exception as exc:
                datos={'resultado':'error_cliente','mensaje':'La consulta no terminó. Revise la clase de error y la conectividad del VPS.','error':{'clase':type(exc).__name__}}
            emitir('respuesta',etapa=etapa,duracion_ms=round((time.monotonic()-inicio)*1000),**datos)
            if etapa=='api_usuario' and datos.get('resultado')=='sala_publicada' and datos.get('estado_sala_declarado')==2:
                try:
                    u=((r.json().get('data') or {}).get('user') or {})
                    if str(u.get('uniqueId') or '').lower()==usuario and re.fullmatch(r'[1-9][0-9]{4,39}',str(u.get('roomId') or '')):sala_en_vivo=str(u['roomId'])
                except Exception:pass
            if datos.get('http')==429:
                emitir('fin',interrumpido=True,mensaje='La comprobación se detuvo para respetar el límite del servidor.');return
            # Un 401/403 bloquea solo esa vía: el capturador también prueba las siguientes.
        emitir('consulta',etapa='prueba_chat',url='wss://webcast (chat público)',parametros={'sala':sala_en_vivo})
        inicio=time.monotonic()
        if sala_en_vivo:
            try:datos=await prueba_chat(usuario,sala_en_vivo,proxies)
            except Exception as exc:datos={'resultado':'error_cliente','mensaje':'La prueba del chat no terminó.','error':{'clase':type(exc).__name__}}
        else:
            datos={'resultado':'sin_sala','mensaje':'No se probó el chat: ninguna consulta publicó una sala en vivo de esta cuenta.'}
        emitir('respuesta',etapa='prueba_chat',duracion_ms=round((time.monotonic()-inicio)*1000),**datos)
        emitir('fin',interrumpido=False,mensaje='Comprobación terminada, incluida una prueba del chat de unos segundos. No se guardó ningún comentario ni se modificó la captura.')
    finally:
        await c.web.close()

if __name__=='__main__':
    p=argparse.ArgumentParser();p.add_argument('usuario');a=p.parse_args();usuario=a.usuario.lower().lstrip('@')
    if not re.fullmatch(r'[a-z0-9_.]{2,24}',usuario):p.error('Usuario no válido')
    try:asyncio.run(diagnosticar(usuario))
    except Exception as e:emitir('fallo',mensaje='No se pudo iniciar la comprobación.',clase=type(e).__name__)
