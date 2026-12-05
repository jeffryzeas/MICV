#!/usr/bin/env python3
"""TikTokLive 7.0.1: eventos públicos hacia stdout NDJSON, sin credenciales de usuario."""
import argparse
import hashlib
import asyncio
import json
import re
import signal
import sys
import time
import uuid
from html.parser import HTMLParser
from urllib.parse import urlparse
from datetime import datetime, timezone
from email.utils import parsedate_to_datetime


def ahora_ms():
    return time.time_ns() // 1_000_000


def enviar(tipo, **datos):
    print(json.dumps({"v": 1, "tipo": tipo, "capturado_ms": ahora_ms(), **datos}, ensure_ascii=True), flush=True)


def _leer(objeto, *nombres):
    """Primer atributo con valor; tolera cambios de nombre entre versiones del SDK."""
    for nombre in nombres:
        try:
            valor = getattr(objeto, nombre, None)
        except Exception:
            valor = None
        if valor not in (None, "", 0):
            return valor
    return None


def _avatar(usuario):
    for nombre in ("avatar_thumb", "avatar_medium", "avatar_large", "avatar_jpg"):
        imagen = _leer(usuario, nombre)
        for url in (getattr(imagen, "url_list", None) or []):
            if isinstance(url, str) and url.startswith("https://") and len(url) <= 2048:
                return url
    return None


def _entero(valor):
    try:
        n = int(valor)
        return n if 0 <= n < 10**12 else None
    except (TypeError, ValueError):
        return None


def comentario(evento, sala):
    usuario = _leer(evento, "user", "user_info")
    comun = getattr(evento, "common", None)
    ts = int(getattr(comun, "create_time", 0) or 0)
    texto = str(getattr(evento, "comment", None) or getattr(evento, "content", "") or "")
    unique_id = str(_leer(usuario, "unique_id", "display_id", "username") or "")
    uid = str(_leer(usuario, "id_str", "id", "user_id") or "")
    seguimiento = _leer(usuario, "follow_info")
    identidad = _leer(evento, "user_identity")
    return dict(sala=str(sala), id=str(getattr(comun, "msg_id", 0) or uuid.uuid4()),
                autor=unique_id[:100] or uid[:80] or "sin_identificador",
                nombre=str(getattr(usuario, "nickname", "") or "")[:150],
                texto=texto[:4000],
                ocurrido_ms=(ts * 1000 if ts and ts < 10**12 else ts) or ahora_ms(),
                publico={"id_evento_fuente": "tiktok" if getattr(comun, "msg_id", 0) else "generado_por_adaptador", "fecha_declarada_original": str(ts) if ts else None, "fecha_evento_origen": "plataforma" if ts else "reloj_capturador", "id_usuario": uid[:80] or None, "usuario": unique_id[:100] or None,
                         "avatar": _avatar(usuario),
                         "sec_uid": str(_leer(usuario, "sec_uid") or "")[:200] or None,
                         "seguidores": _entero(_leer(seguimiento, "follower_count")),
                         "sigue_al_anfitrion": bool(_leer(identidad, "is_follower_of_anchor")) if identidad is not None else None,
                         "bio": str(getattr(usuario, "bio_description", "") or "")[:500] or None,
                         "idioma_comentario": str(getattr(evento, "content_language", "") or "")[:20] or None,
                         "texto_recortado": len(texto)>4000, "sha256_texto_original": hashlib.sha256(texto.encode("utf-8")).hexdigest(),
                         "fuente": "TikTokLive 7.0.1", "adaptador": "MiCV 2.0"})



def perfil_publico(owner):
    if not isinstance(owner, dict):
        return {}
    avatar = owner.get("avatar_thumb") or owner.get("avatar_medium") or owner.get("avatarThumb")
    if isinstance(avatar, dict):
        avatar = next(iter(avatar.get("url_list") or []), None)
    region = str(owner.get("region") or owner.get("country") or "").upper()
    return {"id_usuario": str(owner.get("id_str") or owner.get("id") or owner.get("user_id") or "")[:80],
            "usuario": str(owner.get("display_id") or owner.get("unique_id") or owner.get("uniqueId") or "")[:100],
            "nombre": str(owner.get("nickname") or "")[:150],
            "bio": str(owner.get("signature") or owner.get("bio_description") or "")[:500],
            "avatar": avatar if isinstance(avatar, str) and len(avatar) <= 2048 else None,
            "region": region if re.fullmatch(r"[A-Z]{2}", region) else None}


def video_publico(info):
    """Video opcional: un formato inesperado devuelve None en vez de cortar el chat."""
    try:
        return _video_publico(info)
    except Exception:
        return None


def _video_publico(info):
    """Solo HLS entregado en la sala pública, sin consultar perfiles privados."""
    stream = info.get("stream_url") or {'live_core_sdk_data':info.get('streamData') or {}}
    if not isinstance(stream, dict):
        return None
    candidatos = []
    try:
        data = json.loads(stream["live_core_sdk_data"]["pull_data"]["stream_data"])["data"]
        for calidad in ("sd", "hd", "ld", "origin"):
            candidatos.append(data.get(calidad, {}).get("main", {}).get("hls"))
    except (KeyError, ValueError, TypeError, AttributeError):
        pass
    mapa = stream.get("hls_pull_url_map") or {}
    if isinstance(mapa, dict):
        for calidad in ("SD1", "SD2", "HD1", "sd", "hd", "ld", "origin"):
            candidatos.append(mapa.get(calidad))
        candidatos.extend(mapa.values())
    candidatos.append(stream.get("hls_pull_url"))
    for url in candidatos:
        if not isinstance(url, str) or len(url) > 2048:
            continue
        try:
            parsed = urlparse(url)
            host = (parsed.hostname or "").lower()
            if parsed.scheme == "https" and not parsed.username and not parsed.password and parsed.port in (None, 443) and any(host.endswith("." + dominio) for dominio in ("tiktokcdn.com", "tiktokcdn-us.com", "tiktokcdn-eu.com")):
                return url
        except ValueError:
            pass
    return None


def video_flv_publico(info):
    """Video opcional: cualquier fallo aquí nunca debe tumbar la captura del chat."""
    try:
        import os
        carpeta = os.path.dirname(os.path.abspath(__file__))
        if carpeta not in sys.path:
            sys.path.insert(0, carpeta)
        from traer_video import extraer_flv
        fuentes = extraer_flv(info if isinstance(info, dict) else {})
        return fuentes[0]['url'] if fuentes else None
    except Exception as exc:
        enviar("diagnostico", codigo="video_flv_opcional", clase=type(exc).__name__ if re.fullmatch(r"[A-Za-z0-9_]{1,80}", type(exc).__name__) else "Exception", http=None)
        return None


class SalaNoDeterminada(Exception):
    """No existe una asociación pública suficiente para localizar la sala."""


class InformacionSalaNoDisponible(Exception):
    """Respuesta sin metadatos suficientes; no equivale a una restricción confirmada."""


class PerfilPublicoNoDisponible(Exception):
    """La respuesta no permite leer el perfil; no demuestra que no exista LIVE."""


class InfoSalaPublica:
    """Mismo endpoint del SDK, separando prompts de una respuesta vacía."""
    def __init__(self, web):
        self.web = web

    async def __call__(self, room_id=None, unique_id=None):
        from TikTokLive.client.errors import AgeRestrictedError, UserOfflineError
        from TikTokLive.client.web.web_settings import WebDefaults
        if room_id and unique_id:
            raise ValueError("Indique una sola referencia de sala")
        if unique_id:
            if not re.fullmatch(r"[a-zA-Z0-9_.]{2,24}", unique_id):
                raise ValueError("Usuario inválido")
            ruta, params = "/room/info_by_user/", {"unique_id": unique_id}
        else:
            sala = str(room_id or self.web.params.get("room_id") or "")
            if not re.fullmatch(r"[1-9][0-9]{4,39}", sala):
                raise ValueError("Sala inválida")
            ruta, params = "/room/info/", {"room_id": sala}
        respuesta = await asyncio.wait_for(self.web.get(url=WebDefaults.tiktok_webcast_url + ruta, extra_params=params), 15)
        respuesta.raise_for_status()
        data = respuesta.json()
        if not isinstance(data, dict):
            raise InformacionSalaNoDisponible()
        info = data.get("data")
        if isinstance(info, dict) and (info.get("status") == 4 or (data.get("status_code") == 30003 and str(info.get("message") or "").lower() == "room has finished")):
            raise UserOfflineError()
        if isinstance(info, dict) and "prompts" in info:
            # 4003110 con aviso vacío: TikTok niega los metadatos a esa IP, no hay restricción declarada.
            # Se trata como metadato opcional para que el chat público se intente igual.
            if data.get("status_code") == 4003110 and not str(info.get("prompts") or "").strip():
                raise InformacionSalaNoDisponible()
            raise AgeRestrictedError()
        if data.get("status_code", 0) != 0 or not isinstance(info, dict) or len(info) <= 1:
            raise InformacionSalaNoDisponible()
        return info


class InfoSalaParaChat(InfoSalaPublica):
    """Un fallo de metadatos opcionales no impide abrir un chat público.

    Las denegaciones de acceso, los límites y los avisos restrictivos se mantienen.
    """
    async def __call__(self, *args, **kwargs):
        import httpx
        try:
            return await super().__call__(*args, **kwargs)
        except httpx.HTTPStatusError as exc:
            if exc.response.status_code < 500:
                raise
            enviar("diagnostico", codigo="metadatos_opcionales", clase=type(exc).__name__, http=exc.response.status_code)
        except (InformacionSalaNoDisponible, json.JSONDecodeError, asyncio.TimeoutError, httpx.TransportError) as exc:
            enviar("diagnostico", codigo="metadatos_opcionales", clase=type(exc).__name__, http=None)
        return {}


def instrumentar_consultas(client):
    """Registra la etapa; nunca URLs, cookies, firmas o cuerpos remotos."""
    original_get = getattr(client.web,'get',None)
    cache = {}
    limite = None          # 429: se respeta para todas las rutas
    rechazadas = {}        # 401/403: solo bloquea esa ruta; las demás vías siguen disponibles
    if callable(original_get):
        async def get(*args, **kwargs):
            nonlocal limite
            if limite is not None: raise limite
            url = kwargs.get('url') or (args[0] if args else '')
            ruta = urlparse(str(url)).path
            if ruta in rechazadas: raise rechazadas[ruta]
            reutilizable = bool(re.fullmatch(r'/@[a-zA-Z0-9_.]{2,24}(?:/live)?/?',ruta) or ruta == '/api-live/user/room/')
            clave = (str(url),json.dumps(kwargs.get('extra_params',{}),sort_keys=True),kwargs.get('base_params',True))
            if reutilizable and clave in cache and time.monotonic()-cache[clave][0]<20:
                return cache[clave][1]
            r = await original_get(*args,**kwargs)
            if getattr(r,'status_code',None) in (401,403,429):
                try:r.raise_for_status()
                except Exception as exc:
                    if r.status_code == 429: limite = exc
                    else: rechazadas[ruta] = exc
                    raise
            if reutilizable and getattr(r,'status_code',None)==200 and len(r.content)<=2*1024*1024:
                if len(cache)>=6:cache.clear()
                cache[clave]=(time.monotonic(),r)
            return r
        client.web.get = get
    for nombre, etapa in (("fetch_room_id_from_html", "sala_html"), ("fetch_room_id_from_api", "sala_api"),
                           ("fetch_is_live", "comprobacion_live"), ("fetch_signed_websocket", "firma")):
        original = getattr(client.web, nombre, None)
        if not callable(original):
            continue
        async def consulta(*args, _original=original, _etapa=etapa, **kwargs):
            client._micv_etapa = _etapa
            return await _original(*args, **kwargs)
        setattr(client.web, nombre, consulta)


class EstadoPublicoHTML(HTMLParser):
    """Lee únicamente JSON de estado; no ejecuta scripts ni sigue enlaces."""
    def __init__(self):
        super().__init__(convert_charrefs=False)
        self.activo = False
        self.partes = []
        self.estados = []

    def handle_starttag(self, tag, attrs):
        if tag == "script" and dict(attrs).get("id") in ("SIGI_STATE", "__UNIVERSAL_DATA_FOR_REHYDRATION__"):
            self.activo = True
            self.partes = []

    def handle_data(self, data):
        if self.activo:
            self.partes.append(data)

    def handle_endtag(self, tag):
        if tag == "script" and self.activo:
            self.activo = False
            try:
                self.estados.append(json.loads("".join(self.partes)))
            except (ValueError, TypeError):
                pass


def usuario_de_perfil_html(html, usuario):
    parser = EstadoPublicoHTML()
    parser.feed(html)
    for estado in parser.estados:
        if not isinstance(estado, dict):
            continue
        objeto = lambda v: v if isinstance(v, dict) else {}
        scope = objeto(estado.get("__DEFAULT_SCOPE__"))
        detalle = objeto(scope.get("webapp.user-detail"))
        live = objeto(estado.get("LiveRoom"))
        live_nuevo = objeto(scope.get("webapp.live-detail"))
        candidatos = [objeto(detalle.get("userInfo")).get("user"),
                      objeto(live.get("liveRoomUserInfo")).get("user"),
                      objeto(live_nuevo.get("liveRoomUserInfo")).get("user")]
        modulo = objeto(estado.get("UserModule"))
        users = modulo.get("users") or {}
        if isinstance(users, dict):
            candidatos.extend(users.values())
        for perfil in candidatos:
            if isinstance(perfil, dict) and str(perfil.get("uniqueId") or "").lower() == usuario.lower():
                return perfil
    return None


def sala_de_perfil(perfil, usuario):
    if not isinstance(perfil, dict):
        return None
    alias = str(perfil.get("uniqueId") or perfil.get("unique_id") or "")
    if alias and alias.lower() != usuario.lower():
        return None
    valor = perfil.get("roomId", perfil.get("room_id"))
    # No convertir floats: perdería precisión en IDs de 19 dígitos.
    if type(valor) not in (str, int):
        return None
    sala = str(valor)
    return sala if re.fullmatch(r"[1-9][0-9]{4,39}", sala) else None


def referencias_live_html(html):
    """Solo la sala raíz de la página LIVE solicitada, nunca recomendaciones.

    El titular de esa sala puede ser distinto del @ consultado. La asociación
    publicada permite comprobar el room_id; no certifica participación actual.
    """
    parser = EstadoPublicoHTML(); parser.feed(html)
    referencias = []
    for estado in parser.estados:
        if not isinstance(estado, dict): continue
        scope = estado.get('__DEFAULT_SCOPE__') or {}
        nodos = [estado.get('LiveRoom')]
        if isinstance(scope, dict): nodos.append(scope.get('webapp.live-detail'))
        for nodo in nodos:
            if not isinstance(nodo, dict): continue
            raiz = nodo.get('liveRoomUserInfo')
            if not isinstance(raiz, dict): continue
            room = raiz.get('liveRoom')
            perfil = raiz.get('user')
            if not isinstance(room, dict) or room.get('status') == 4 or 'prompts' in room: continue
            perfil = perfil if isinstance(perfil, dict) else {}
            sala = room.get('id_str') or room.get('id') or room.get('roomId') or perfil.get('roomId')
            if type(sala) not in (str, int) or not re.fullmatch(r'[1-9][0-9]{4,39}',str(sala)): continue
            info = dict(room)
            if not isinstance(info.get('owner'),dict): info['owner'] = perfil
            referencias.append({'sala':str(sala),'info':info})
    return referencias[:2]


def referencias_stream_usuario(data, usuario):
    """Lee el room_id real del JSON del stream, nunca el nombre del archivo.

    Solo acepta metadatos del usuario consultado, no recomendaciones. Cada
    referencia necesita la comprobación de LIVE y el WebSocket del SDK.
    """
    if not isinstance(data,dict) or not isinstance(data.get('data'),dict): return []
    d=data['data'];perfil=d.get('user');room=d.get('liveRoom')
    if not isinstance(perfil,dict) or str(perfil.get('uniqueId')or'').lower()!=usuario or not isinstance(room,dict):return []
    if 'prompts' in room:return []
    resultado=[]
    for nombre in ('streamData','hevcStreamData'):
        stream=room.get(nombre)
        if not isinstance(stream,dict)or not isinstance(stream.get('pull_data'),dict):continue
        texto=stream['pull_data'].get('stream_data')
        if not isinstance(texto,str)or len(texto)>262144:continue
        try:
            common=json.loads(texto).get('common',{});sala=common.get('room_id')
        except (ValueError,AttributeError):continue
        if type(sala)not in(str,int)or not re.fullmatch(r'[1-9][0-9]{4,39}',str(sala)):continue
        if any(r['sala']==str(sala)for r in resultado):continue
        resultado.append({'sala':str(sala),'info':room})
    return resultado[:2]


async def senal_publica(client, info, sala):
    """La consulta secundaria pública puede entregar HLS para invitados."""
    url = video_publico(info)
    if url:
        return url
    if video_flv_publico(info):
        return None
    respuesta = await asyncio.wait_for(client.web.get(
        url="https://www.tiktok.com/api/live/detail/",
        extra_params={"aid": "1988", "roomID": str(sala)}), 15)
    respuesta.raise_for_status()
    data = respuesta.json()
    if data.get("statusCode", 0) != 0:
        return None
    detalle = data.get("LiveRoomInfo") or {}
    if not isinstance(detalle, dict) or detalle.get("status") != 2 or "prompts" in detalle:
        return None
    return video_publico({"stream_url": {"hls_pull_url": detalle.get("liveUrl")}})


def espera_indicada(respuesta):
    """Respeta la espera del proveedor sin almacenar cabeceras ni URLs."""
    espera = 300
    headers = getattr(respuesta, "headers", {})
    retry = str(headers.get("Retry-After", ""))
    try:
        segundos = int(retry) if retry.isdigit() else (parsedate_to_datetime(retry) - datetime.now(timezone.utc)).total_seconds()
        espera = max(espera, int(segundos))
    except (ValueError, TypeError, OverflowError):
        pass
    try:
        espera = max(espera, int(headers.get("RateLimit-Reset", 0)) - int(time.time()))
    except (ValueError, TypeError, OverflowError):
        pass
    return min(86400, espera)


def es_comprobacion_inconclusa(exc):
    """La comprobación de LIVE no dio respuesta (no es lo mismo que 'no está en vivo')."""
    nombre = type(exc).__name__
    return nombre in ("MissingRoomIdInResponse", "InvalidFetchIsLiveRequest") or isinstance(exc, (json.JSONDecodeError, KeyError, IndexError))


def es_limite(exc):
    """429 o límite del servicio de firma: hay que respetar la espera, no insistir."""
    try:
        from TikTokLive.client.errors import SignatureRateLimitError
        if isinstance(exc, SignatureRateLimitError):
            return True
        if getattr(getattr(exc, "reason", None), "name", None) == "RATE_LIMIT":
            return True
    except ImportError:
        pass
    return getattr(getattr(exc, "response", None), "status_code", None) == 429


def clasificar_error(exc):
    """Solo códigos, clase y estado HTTP: nunca str(exc), tokens o cuerpos remotos."""
    from TikTokLive.client.errors import AgeRestrictedError, UserOfflineError, UserNotFoundError, SignAPIError, SignatureRateLimitError, WebcastBlockedError
    import httpx

    clase = type(exc).__name__
    clase = clase if re.fullmatch(r"[A-Za-z0-9_]{1,80}", clase) else "Exception"
    respuesta = getattr(exc, "response", None)
    http = getattr(respuesta, "status_code", None)
    http = http if isinstance(http, int) and 100 <= http <= 599 else None
    estado, codigo, espera = "error", "conexion_desconocida", None
    detalle = "No se pudo conectar con TikTok. El monitoreo sigue activado y se reintentará automáticamente."
    if isinstance(exc, SalaNoDeterminada):
        estado, codigo = "no_determinado", "sala_no_publicada"
        detalle = "TikTok no publicó una sala activa asociada a este @usuario. Puede estar como invitado sin que esa relación sea pública. El monitoreo sigue activado y volverá a comprobarlo."
    elif isinstance(exc, PerfilPublicoNoDisponible):
        codigo, espera = "perfil_no_legible", 120
        detalle = "No se pudo leer el perfil público en la respuesta de TikTok. No se confirmó una sala ni una conexión de chat. Se reintentará con una pausa; esto no demuestra que no haya LIVE."
    elif isinstance(exc, InformacionSalaNoDisponible):
        codigo, espera = "metadatos_no_disponibles", 300
        detalle = "Se localizó una sala, pero TikTok no entregó metadatos públicos verificables. El monitoreo sigue activado y volverá a comprobarlo; no se clasifica como una restricción confirmada."
    elif isinstance(exc, AgeRestrictedError):
        estado, codigo, espera = "acceso_pendiente", "acceso_live_pendiente", 300
        detalle = "TikTok no habilitó el acceso a este LIVE para el capturador. Esto no indica que el perfil sea privado. El monitoreo sigue activado y volverá a comprobarlo."
    elif isinstance(exc, UserOfflineError):
        estado, codigo = "sin_live", "sin_live"
        detalle = "No se detectó una sala pública activa. Esto no descarta que participe como invitado en otra sala. El monitoreo sigue activado y volverá a comprobarlo."
    elif isinstance(exc, SignatureRateLimitError) or http == 429 or es_limite(exc):
        estado, codigo, espera = "limitado", "limite_peticiones", espera_indicada(respuesta)
        detalle = "TikTok o el proveedor de firma limitaron las peticiones. El monitoreo sigue activado y respetará la espera indicada."
    elif isinstance(exc, WebcastBlockedError) or http in (401, 403):
        codigo, espera = "solicitud_rechazada", 300
        detalle = "TikTok o el servicio de firma rechazaron la conexión desde el VPS. Se reintentará sin desactivar el monitoreo. Revise el diagnóstico del servicio."
    elif isinstance(exc, UserNotFoundError):
        codigo = "cuenta_no_disponible"
        detalle = "TikTok no devolvió una cuenta de LIVE disponible. Verifique el @usuario; el monitoreo sigue activado y volverá a comprobarlo."
    elif isinstance(exc, (asyncio.TimeoutError, httpx.TimeoutException)):
        codigo = "tiempo_agotado"
        detalle = "TikTok no respondió dentro del tiempo permitido. El monitoreo sigue activado y volverá a conectar automáticamente."
    elif isinstance(exc, (httpx.ConnectError, ConnectionError, OSError)):
        codigo = "conexion_red"
        detalle = "No se pudo establecer la conexión de red con TikTok o la firma. Revise DNS, certificados y salida HTTPS del VPS; el monitoreo sigue activado."
    elif isinstance(exc, SignAPIError):
        codigo, espera = "servicio_firma", 300
        detalle = "Falló el servicio externo de firma de TikTokLive. El monitoreo sigue activado y volverá a comprobarlo; revise el diagnóstico del servicio."
    elif isinstance(exc, httpx.HTTPStatusError):
        codigo = "respuesta_http"
        detalle = "TikTok devolvió una respuesta HTTP no disponible. El monitoreo sigue activado y se reintentará automáticamente."
    elif isinstance(exc, (json.JSONDecodeError, KeyError, ValueError)):
        codigo, espera = "respuesta_incompatible", 120
        detalle = "TikTok devolvió un formato que el capturador no pudo interpretar. El monitoreo sigue activado; revise la compatibilidad de TikTokLive."
    datos = dict(estado=estado, codigo=codigo, clase=clase, http=http, detalle=detalle)
    if espera is not None:
        datos["espera_segundos"] = espera
    return datos


def informar_error(exc, etapa=None):
    datos = clasificar_error(exc)
    contexto = {"etapa": etapa} if isinstance(etapa, str) and re.fullmatch(r"[a-z_]{1,40}", etapa) else {}
    enviar("diagnostico", **{k: datos[k] for k in ("codigo", "clase", "http")}, **contexto)
    codigo = datos.pop("codigo")
    clase = datos.pop("clase")
    http = datos.pop("http")
    if datos["estado"] not in ("sin_live", "restringido"):
        datos["detalle"] += f" Código: {codigo} / {clase}" + (f" / HTTP {http}." if http else ".")
    if contexto:
        datos["detalle"] += " Etapa: " + etapa + "."
    enviar("estado", **datos)


async def conectar_con_limite(client, listo, segundos=60, con_info=True, **opciones):
    """Limita el establecimiento de conexión, sin cortar un LIVE ya conectado."""
    conexion = asyncio.create_task(client.connect(fetch_room_info=con_info, process_connect_events=True, **opciones))
    inicio = asyncio.create_task(listo.wait())
    try:
        terminadas, _ = await asyncio.wait({conexion, inicio}, timeout=segundos, return_when=asyncio.FIRST_COMPLETED)
        if not terminadas:
            raise asyncio.TimeoutError()
        await conexion
    finally:
        for tarea in (conexion, inicio):
            if not tarea.done():
                tarea.cancel()
        await asyncio.gather(conexion, inicio, return_exceptions=True)


async def conectar_con_comprobacion(client, listo, usuario, solo_comentarios=False, publicar_perfil=True):
    from TikTokLive.client.errors import UserOfflineError, UserNotFoundError
    from TikTokLive.client.web.routes.fetch_room_id_live_html import FailedParseRoomIdError
    from TikTokLive.client.web.routes.fetch_room_id_api import FetchRoomIdAPIRoute
    recuperables = (UserOfflineError, UserNotFoundError, FailedParseRoomIdError, ValueError, KeyError, TypeError)
    client._micv_fuente_sala = "sdk"
    client._micv_perfil_objetivo = None
    try:
        await conectar_con_limite(client, listo, con_info=not solo_comentarios)
        return
    except asyncio.CancelledError:
        raise
    except Exception as exc:
        # Solo la firma, el límite 429 o un chat ya conectado detienen aquí. Lo demás
        # (HTML bloqueado, comprobación de LIVE sin respuesta, captcha) pasa a las otras vías.
        from TikTokLive.client.errors import AgeRestrictedError, WebcastBlockedError
        if listo.is_set() or getattr(client, "_micv_etapa", None) == "firma" or es_limite(exc) \
                or isinstance(exc, (AgeRestrictedError, WebcastBlockedError)):
            raise
        primer_error = None if isinstance(exc, recuperables) else exc
        if primer_error is not None:
            d = clasificar_error(exc)
            enviar("diagnostico", codigo="via_fallida", clase=d["clase"], http=d["http"], etapa="sdk")
    else:
        primer_error = None
    enviar("diagnostico", codigo="verificando_sala", clase="ConsultaPublica", http=None)
    intentadas = set()
    leido = False
    errores = [primer_error] if primer_error is not None else []

    def registrar_fallo(exc, via):
        """Una vía fallida no cancela las siguientes. Solo el límite 429 detiene la búsqueda."""
        if listo.is_set() or getattr(client, "_micv_etapa", None) == "firma" or es_limite(exc):
            raise exc
        errores.append(exc)
        d = clasificar_error(exc)
        enviar("diagnostico", codigo="via_fallida", clase=d["clase"], http=d["http"], etapa=via)

    async def intentar_sala(sala, fuente, perfil=None, info=None):
        if type(sala) not in (str, int) or not re.fullmatch(r'[1-9][0-9]{4,39}',str(sala)):
            return False
        sala = str(sala)
        if sala in intentadas:
            return False
        intentadas.add(sala)
        client._micv_fuente_sala = fuente
        client._micv_perfil_objetivo = perfil_publico(perfil) if perfil else None
        client._micv_info_sala_publica = info or {}
        try:
            # Se conserva la comprobación de LIVE y de acceso del SDK.
            await conectar_con_limite(client, listo, con_info=not solo_comentarios, room_id=int(sala), fetch_live_check=True)
            return True
        except UserOfflineError:
            if listo.is_set():
                raise
            return False
        except asyncio.CancelledError:
            raise
        except Exception as exc:
            if listo.is_set() or es_limite(exc) or getattr(client, "_micv_etapa", None) == "firma":
                registrar_fallo(exc, "conexion_sala")
                return False
            if es_comprobacion_inconclusa(exc):
                # TikTok no respondió a la comprobación (suele pasar cuando detecta el VPS).
                # La sala es del propio @usuario: se intenta el chat directo; si no está en vivo,
                # TikTok no entrega el WebSocket y no se registra ningún LIVE.
                enviar("diagnostico", codigo="comprobacion_inconclusa", clase=type(exc).__name__[:80], http=None, etapa="conexion_sala")
                try:
                    await conectar_con_limite(client, listo, con_info=not solo_comentarios, room_id=int(sala), fetch_live_check=False)
                    return True
                except asyncio.CancelledError:
                    raise
                except Exception as segundo:
                    registrar_fallo(segundo, "conexion_directa")
                    return False
            registrar_fallo(exc, "conexion_sala")
            return False

    async def intentar(perfil, fuente):
        return await intentar_sala(sala_de_perfil(perfil, usuario), fuente, perfil)

    try:
        data = await asyncio.wait_for(FetchRoomIdAPIRoute.fetch_user_room_data(web=client.web, unique_id=usuario), 15)
        if not isinstance(data, dict):
            raise ValueError("Respuesta de perfil incompatible")
        cuerpo = data.get("data")
        perfil = cuerpo.get("user") if isinstance(cuerpo, dict) else None
        if isinstance(perfil, dict):
            alias = str(perfil.get("uniqueId") or usuario)
            if alias.lower() == usuario.lower():
                leido = True
                if publicar_perfil:
                    enviar("perfil", perfil=perfil_publico(perfil))
                if await intentar(perfil, "api_usuario"):
                    return
                for referencia in referencias_stream_usuario(data,usuario):
                    if await intentar_sala(referencia['sala'],'metadatos_stream',perfil,referencia['info']):
                        return
    except asyncio.CancelledError:
        raise
    except Exception as exc:
        registrar_fallo(exc, "api_usuario")
    # Solo el perfil del usuario solicitado: nunca recomendaciones u otras cuentas.
    for sufijo in ("", "/live"):
        client._micv_etapa = "perfil_html" if not sufijo else "live_html"
        try:
            respuesta = await asyncio.wait_for(client.web.get(url=f"https://www.tiktok.com/@{usuario}{sufijo}", base_params=False), 15)
            respuesta.raise_for_status()
            if len(respuesta.content) > 2 * 1024 * 1024:
                raise ValueError("Estado público demasiado grande")
        except asyncio.CancelledError:
            raise
        except Exception as exc:
            registrar_fallo(exc, client._micv_etapa)
            continue
        perfil = usuario_de_perfil_html(respuesta.text, usuario)
        if perfil:
            leido = True
            if publicar_perfil:
                enviar("perfil", perfil=perfil_publico(perfil))
            if await intentar(perfil, "perfil_publico"):
                return
        if sufijo == '/live':
            for referencia in referencias_live_html(respuesta.text):
                leido = True
                if await intentar_sala(referencia['sala'],'pagina_live',info=referencia['info']):
                    return
    # El SDK también expone una consulta pública directa de sala por usuario.
    # La respuesta raíz corresponde al @ consultado y puede referir a otro
    # titular. El ID basta para comprobar el chat; el titular es opcional.
    client._micv_etapa = "api_sala"
    try:
        info = await InfoSalaPublica(client.web)(unique_id=usuario)
        sala = info.get("id_str") or info.get("id")
        if type(sala) in (str, int) and info.get("status") == 2:
            leido = True
            if await intentar_sala(sala, "api_sala", info=info):
                return
    except UserOfflineError:
        leido = True
    except asyncio.CancelledError:
        raise
    except Exception as exc:
        registrar_fallo(exc, "api_sala")
    from TikTokLive.client.errors import AgeRestrictedError
    restringido = next((e for e in errores if isinstance(e, AgeRestrictedError)), None)
    if restringido:
        raise restringido
    if leido:
        raise SalaNoDeterminada()
    # Fallos de red o HTTP se informan tal cual (y se reintentan); respuestas sin datos = perfil no legible.
    import httpx
    de_red = next((e for e in errores if isinstance(e, (httpx.HTTPError, asyncio.TimeoutError, OSError))), None)
    if de_red:
        raise de_red
    raise PerfilPublicoNoDisponible()


async def ejecutar_una_vez(usuario, sala_publica, control):
    """Un intento completo. Devuelve 'caida' si el LIVE se cortó sin terminar; lanza si no conectó."""
    fuente = sala_publica or usuario
    # Una fuente alternativa puede ser anfitrión o invitado. El video es
    # opcional y su ausencia nunca condiciona el registro del chat conectado.
    solo_comentarios = False
    try:
        from TikTokLive import TikTokLiveClient
        from TikTokLive.events import ConnectEvent, CommentEvent, DisconnectEvent, LiveEndEvent, RoomUserSeqEvent
    except ImportError:
        enviar("estado", estado="error", detalle="Falta TikTokLive. Ejecute el instalador del módulo; el monitoreo permanece activado.")
        return "fin"
    client = None
    autorizado = False
    finalizado = False
    ultimo_conteo = 0.0
    listo = asyncio.Event()
    tarea = None
    tarea_video = None
    tarea_senal = None
    tarea_perfil = None
    try:
        client = TikTokLiveClient(unique_id=fuente, **opciones_proxy(control))
        control["cliente"] = client
        control["caida"] = False
        if getattr(client, "web", None):
            client.web.fetch_room_info = InfoSalaParaChat(client.web)
            instrumentar_consultas(client)

        @client.on(ConnectEvent)
        async def inicio(event):
            nonlocal autorizado, finalizado, tarea_senal, tarea_perfil
            info = client.room_info if isinstance(client.room_info, dict) else {}
            if not info:
                info = getattr(client,'_micv_info_sala_publica',{})
            perfil = info.get("owner") or {}
            listo.set()
            client._micv_etapa = "capturando"
            # La privacidad del perfil no determina la visibilidad del LIVE.
            # Solo se aceptan eventos que TikTok entregue a esta conexión sin login.
            autorizado = True
            titular = perfil_publico(perfil)
            objetivo = getattr(client, "_micv_perfil_objetivo", None) if fuente == usuario else None
            if titular.get("usuario", "").lower() == usuario.lower():
                objetivo = titular
            enviar("inicio", sala=str(event.room_id), perfil_objetivo=objetivo or {},
                   deteccion={"cuenta_consultada": usuario, "fuente_sala": getattr(client, "_micv_fuente_sala", "sdk"), "usuario_sala": fuente, "anfitrion_usuario":titular.get('usuario') or None,"solo_comentarios": solo_comentarios}, titulo=str(info.get("title") or "LIVE público · anfitrión no identificado")[:255],
                   perfil=perfil_publico(perfil),
                   video_hls=video_publico(info),video_flv=video_flv_publico(info))
            if fuente != usuario:
                async def completar_perfil():
                    from TikTokLive.client.web.routes.fetch_room_id_api import FetchRoomIdAPIRoute
                    try:
                        data = await asyncio.wait_for(FetchRoomIdAPIRoute.fetch_user_room_data(web=client.web, unique_id=usuario), 15)
                        perfil = (data.get("data") or {}).get("user")
                        if isinstance(perfil, dict) and str(perfil.get("uniqueId") or "").lower() == usuario.lower() and autorizado and not finalizado:
                            enviar("perfil", perfil=perfil_publico(perfil))
                    except Exception as exc:
                        d = clasificar_error(exc)
                        enviar("diagnostico", codigo="perfil_publico", clase=d["clase"], http=d["http"])
                tarea_perfil = asyncio.create_task(completar_perfil())
            if not solo_comentarios and not video_publico(info):
                async def completar_senal():
                    try:
                        url = await senal_publica(client, info, event.room_id)
                        if autorizado and not finalizado and str(client.room_id) == str(event.room_id) and url:
                            enviar("video", sala=str(event.room_id), video_hls=url,video_flv=video_flv_publico(info))
                    except Exception as exc:
                        d = clasificar_error(exc)
                        enviar("diagnostico", codigo="senal_publica", clase=d["clase"], http=d["http"])
                tarea_senal = asyncio.create_task(completar_senal())

        @client.on(CommentEvent)
        async def chat(event):
            if autorizado and not finalizado:
                datos = comentario(event, client.room_id)
                datos["publico"].update(usuario_sala=fuente, solo_comentarios=solo_comentarios, publicar_perfil=fuente == usuario)
                enviar("comentario", **datos)

        @client.on(LiveEndEvent)
        async def fin(_):
            nonlocal finalizado
            if autorizado:
                finalizado = True
                enviar("fin", sala=str(client.room_id))
                asyncio.create_task(client.disconnect())

        @client.on(RoomUserSeqEvent)
        async def audiencia(event):
            nonlocal ultimo_conteo
            cantidad = max(0, int(getattr(event, "total", 0) or 0))
            if autorizado and not finalizado and time.monotonic() - ultimo_conteo >= 5:
                ultimo_conteo = time.monotonic()
                enviar("espectadores", sala=str(client.room_id), cantidad=cantidad)

        @client.on(DisconnectEvent)
        async def salida(_):
            # El controlador decide: reconecta enseguida y solo informa si no lo logra.
            if autorizado and not finalizado and not control.get("detener"):
                control["caida"] = True

        async def latidos():
            while True:
                enviar("latido")
                await asyncio.sleep(10)

        async def refrescar_video():
            while True:
                await asyncio.sleep(90)
                if not autorizado or finalizado:
                    continue
                try:
                    info = await asyncio.wait_for(client.web.fetch_room_info(), 15)
                    enviar("video", sala=str(client.room_id), video_hls=await senal_publica(client, info, client.room_id),video_flv=video_flv_publico(info))
                    perfil = perfil_publico(info.get("owner") or {})
                    if perfil.get("usuario", "").lower() == usuario.lower():
                        enviar("perfil", perfil=perfil)
                except Exception as exc:
                    datos = clasificar_error(exc)
                    enviar("diagnostico", codigo="video_metadatos", clase=datos["clase"], http=datos["http"])
                    if datos['estado'] == 'acceso_pendiente':
                        enviar("video", sala=str(client.room_id), video_hls=None,video_flv=None)
                    await asyncio.sleep(max(0, datos.get("espera_segundos", 90) - 90))

        tarea = asyncio.create_task(latidos())
        tarea_video = None if solo_comentarios else asyncio.create_task(refrescar_video())
        if control.get("primera", True):
            enviar("estado", estado="conectando", detalle=("Solo comentarios. Comprobando el chat público de @" + fuente + "." if solo_comentarios else "Monitoreo automático activado. Comprobando si hay un LIVE público disponible."))
        await conectar_con_comprobacion(client, listo, fuente, solo_comentarios=solo_comentarios, publicar_perfil=fuente == usuario)
        if control.get("caida") and not finalizado and not control.get("detener"):
            return "caida"
        return "fin"
    except Exception:
        finalizado = True
        control["listo_intento"] = listo.is_set()
        control["etapa"] = getattr(client, "_micv_etapa", None)
        raise
    finally:
        if tarea_perfil:
            tarea_perfil.cancel()
            await asyncio.gather(tarea_perfil, return_exceptions=True)
        if tarea_senal:
            tarea_senal.cancel()
            await asyncio.gather(tarea_senal, return_exceptions=True)
        if tarea:
            tarea.cancel()
            await asyncio.gather(tarea, return_exceptions=True)
        if tarea_video:
            tarea_video.cancel()
            await asyncio.gather(tarea_video, return_exceptions=True)
        if client:
            try:
                await client.disconnect()
                if getattr(client, "web", None):
                    await client.web.close()
            except Exception:
                pass


def proxies_configurados():
    """TIKTOK_PROXY admite uno o varios proxies separados por coma (http://usuario:clave@host:puerto)."""
    import os
    lista = []
    for valor in (os.environ.get("TIKTOK_PROXY") or "").split(","):
        valor = valor.strip()
        if re.fullmatch(r"https?://[^\s,]{3,500}", valor):
            lista.append(valor)
    return lista


def opciones_proxy(control):
    """Cada intento usa el siguiente proxy de la lista; sin lista, conexión directa."""
    lista = proxies_configurados()
    if not lista:
        return {}
    import httpx
    url = lista[control.get("intento", 0) % len(lista)]
    control["proxy_n"] = control.get("intento", 0) % len(lista) + 1
    return {"web_proxy": httpx.Proxy(url), "ws_proxy": httpx.Proxy(url)}


# Códigos que suelen resolverse solos en segundos: se reintentan dentro del mismo proceso.
TRANSITORIOS = {"tiempo_agotado", "conexion_red", "servicio_firma", "respuesta_http", "metadatos_no_disponibles",
                "perfil_no_legible", "respuesta_incompatible", "conexion_desconocida", "solicitud_rechazada"}
REINTENTOS = 3                 # intentos extra antes de informar el error
ESPERAS = (5, 15, 40)          # segundos entre intentos (más un poco de azar)
RECONEXIONES = 30              # cortes de un LIVE en curso que se reconectan al instante


async def esperar_con_latido(segundos, control):
    """Mantiene vivo el proceso para Laravel mientras espera."""
    fin = time.monotonic() + segundos
    while not control.get("detener") and time.monotonic() < fin:
        enviar("latido")
        await asyncio.sleep(min(10, max(0, fin - time.monotonic())))


async def ejecutar(usuario, sala_publica=None):
    import random
    control = {"detener": False, "primera": True}

    async def parar():
        control["detener"] = True
        cliente = control.get("cliente")
        if cliente:
            try:
                await cliente.disconnect()
            except Exception:
                pass

    loop = asyncio.get_running_loop()
    for sig in (signal.SIGTERM, signal.SIGINT):
        loop.add_signal_handler(sig, lambda: asyncio.create_task(parar()))

    fallos = 0
    reconexiones = 0
    while not control["detener"]:
        inicio = time.monotonic()
        control["listo_intento"] = False
        control["intento"] = control.get("intento", -1) + 1
        try:
            resultado = await ejecutar_una_vez(usuario, sala_publica, control)
        except Exception as exc:
            if control["detener"]:
                return
            datos = clasificar_error(exc)
            proxies = len(proxies_configurados())
            maximo = max(REINTENTOS, proxies)
            limite_ip = es_limite(exc) and type(exc).__name__ != "SignatureRateLimitError" and proxies > 1
            if control.get("listo_intento") and not es_limite(exc):
                # Ya estaba capturando: es un corte del LIVE, no un fallo de búsqueda.
                resultado = "caida"
            elif (datos["codigo"] in TRANSITORIOS or limite_ip) and fallos < maximo:
                base = ESPERAS[min(fallos, len(ESPERAS) - 1)]
                espera = base + (random.uniform(0, 3) if base else 0)
                fallos += 1
                enviar("diagnostico", codigo="reintento", clase=datos["clase"], http=datos["http"], etapa=control.get("etapa") if isinstance(control.get("etapa"), str) else None)
                if proxies > 1:
                    espera = min(espera, 3)  # con otro proxy no hace falta esperar tanto
                via = f" con el proxy {(control.get('intento', 0) + 1) % proxies + 1} de {proxies}" if proxies > 1 else ""
                enviar("estado", estado="conectando", detalle=f"TikTok no respondió bien ({datos['codigo']}). Reintento {fallos} de {maximo}{via} en {int(espera)} segundos; el monitoreo sigue activado.")
                control["primera"] = False
                await esperar_con_latido(espera, control)
                continue
            else:
                informar_error(exc, control.get("etapa"))
                return
        if resultado == "caida" and reconexiones < RECONEXIONES and not control["detener"]:
            # Una sesión larga y estable reinicia el contador de cortes.
            if time.monotonic() - inicio > 600:
                reconexiones = 0
            reconexiones += 1
            fallos = 0
            control["primera"] = False
            enviar("estado", estado="conectando", detalle=f"Se cortó la conexión con el LIVE. Reconectando automáticamente (intento {reconexiones}).")
            await esperar_con_latido(min(30, 2 * reconexiones), control)
            continue
        if resultado == "caida":
            enviar("estado", estado="error", detalle="La conexión con el LIVE se interrumpió varias veces seguidas. El monitoreo sigue activado y volverá a conectar en el siguiente ciclo.")
        return


if __name__ == "__main__":
    parser = argparse.ArgumentParser()
    parser.add_argument("usuario")
    parser.add_argument("--sala-publica", default=None, help="@usuario de una fuente alternativa para localizar el LIVE público")
    args = parser.parse_args()
    if not re.fullmatch(r"[a-z0-9_.]{2,24}", args.usuario):
        sys.exit(2)
    if args.sala_publica is not None and not re.fullmatch(r"[a-z0-9_.]{2,24}", args.sala_publica):
        sys.exit(2)
    asyncio.run(ejecutar(args.usuario, args.sala_publica))
