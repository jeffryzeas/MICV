#!/usr/bin/env python3
"""Registro de errores del VPS para Mi CV.

Lo ejecuta systemd como root cada 2 minutos (micv-registro-vps.timer) desde /usr/local/lib/micv,
nunca desde la carpeta del sitio. Lee los registros del servidor, junta los repetidos, tapa claves
y deja un resumen en /var/lib/micv-vps/registro.json. La página web solo puede LEER ese archivo:
no recibe permisos sobre los registros ni puede ejecutar nada en el servidor.
"""
import argparse
import datetime as dt
import glob
import grp
import hashlib
import json
import os
import re
import subprocess
import tempfile
import time

DIAS = 14
MAX_GRUPOS = 1500
MAX_LINEA = 1200
MAX_LEIDO = 4 * 1024 * 1024
MAX_JOURNAL = 8000

NIVELES = {0: 'critico', 1: 'critico', 2: 'critico', 3: 'error', 4: 'aviso', 5: 'info', 6: 'info', 7: 'info'}

SECRETOS = [
    (re.compile(r'(?i)\b(bearer|basic)\s+[A-Za-z0-9._~+/=-]{8,}'), r'\1 [oculto]'),
    (re.compile(r'(?i)(["\']?\b[\w-]*(?:password|passwd|passphrase|contrase[nñ]a|clave|secret|token|api[_-]?key|authorization|cookie|app_key)\b["\']?\s*(?:=>|[=:])\s*)("[^"]*"|\'[^\']*\'|[^\s,;&]+)'), r'\1[oculto]'),
    (re.compile(r'\b(?:AIza[\w-]{20,}|EAA[A-Za-z0-9]{20,}|gh[pousr]_[A-Za-z0-9]{20,}|sk-[\w-]{16,}|base64:[A-Za-z0-9+/=]{20,}|\d{8,10}:[A-Za-z0-9_-]{30,})'), '[oculto]'),
    (re.compile(r'(\b(?:https?|mysql|redis|smtp)://)[^\s/@:]+:[^\s/@]+@'), r'\1[oculto]@'),
    (re.compile(r'(https?://[^\s"?]+|"(?:GET|POST|PUT|PATCH|DELETE|HEAD|OPTIONS) [^\s"?]+)\?[^\s"]*'), r'\1?[oculto]'),
]
CONTROL = re.compile(r'\x1b\[[0-9;?]*[ -/]*[@-~]|[\x00-\x08\x0b-\x1f\x7f]')


def limpiar(texto):
    texto = CONTROL.sub(' ', str(texto))[:MAX_LINEA]
    for patron, cambio in SECRETOS:
        texto = patron.sub(cambio, texto)
    return texto.strip()


def huella(servicio, mensaje):
    """Mismo problema = mismo grupo, aunque cambien números de proceso, puertos u horas."""
    base = re.sub(r'\b\d{4}[-/]\d\d[-/]\d\d[T ]\d\d:\d\d:\d\d\S*', '', mensaje)
    base = re.sub(r'0x[0-9a-f]+|\b[0-9a-f]{12,}\b', '#', base, flags=re.I)
    base = re.sub(r'(?<![\d.])\d+(?![\d.])', '#', base)
    return hashlib.sha256((servicio + '|' + base[:300]).encode('utf-8', 'replace')).hexdigest()[:20]


SSH_FALLO = re.compile(r'(?:Failed (?:password|publickey|none) for (?:invalid user )?(\S*)|Invalid user (\S*)) from ([0-9a-fA-F.:]+)')
SSH_OK = re.compile(r'Accepted (\S+) for (\S+) from ([0-9a-fA-F.:]+)')
SSH_RUIDO = re.compile(r'Connection (?:closed|reset)|Disconnected|Received disconnect|kex_|banner|pam_unix|Unable to negotiate|maximum authentication|Bad protocol|PAM \d|ssh_dispatch|Timeout before|drop connection|penalt', re.I)


def interpretar(servicio, prioridad, mensaje):
    """Devuelve (categoría, nivel, servicio, texto) o None si es ruido."""
    s = servicio.lower()
    if s.startswith('ssh'):
        m = SSH_FALLO.search(mensaje)
        if m:
            return 'seguridad', 'aviso', 'ssh', f'Intento fallido de entrar por SSH desde {m.group(3)}'
        m = SSH_OK.search(mensaje)
        if m:
            return 'acceso', 'info', 'ssh', f'Entró por SSH: usuario {m.group(2)} desde {m.group(3)} ({"llave" if m.group(1) == "publickey" else "contraseña" if m.group(1) == "password" else m.group(1)})'
        if SSH_RUIDO.search(mensaje) or prioridad > 3:
            return None
        return 'seguridad', NIVELES[prioridad], 'ssh', mensaje
    if s == 'sudo':
        if 'authentication failure' in mensaje or 'NOT in sudoers' in mensaje or 'incorrect password' in mensaje:
            return 'seguridad', 'aviso', 'sudo', mensaje
        return None
    if s == 'kernel' and '[UFW ' in mensaje:
        m = re.search(r'SRC=([0-9a-fA-F.:]+).*?(?:DPT=(\d+))?(?:\s|$)', mensaje)
        return ('seguridad', 'info', 'cortafuegos', f'Conexión bloqueada por el cortafuegos desde {m.group(1)}') if m else None
    if s.startswith('fail2ban'):
        m = re.search(r'\[(\S+)\] Ban (\S+)', mensaje)
        return ('seguridad', 'info', 'fail2ban', f'IP bloqueada automáticamente: {m.group(2)} ({m.group(1)})') if m else None
    if prioridad > 4:
        return None
    if re.search(r'Out of memory|oom-kill|Killed process', mensaje):
        return 'servidor', 'critico', s, mensaje
    if s.startswith('micv-') or 'micv-' in mensaje[:80]:
        cat = 'micv'
    elif re.match(r'(nginx|php|certbot|apache)', s):
        cat = 'web'
    elif re.match(r'(mysql|mariadb|redis)', s):
        cat = 'datos'
    else:
        cat = 'servidor'
    return cat, NIVELES.get(prioridad, 'aviso'), servicio, mensaje


def ejecutar(orden, espera=25):
    try:
        r = subprocess.run(orden, capture_output=True, text=True, errors='replace', timeout=espera, env={'PATH': '/usr/sbin:/usr/bin:/sbin:/bin', 'LC_ALL': 'C'})
        return r.returncode, r.stdout
    except (OSError, subprocess.TimeoutExpired):
        return 127, ''


def del_journal(estado):
    """Avisos y errores de todo el servidor, más los accesos SSH, desde donde quedó la vez anterior."""
    for clave, filtro in (('journal', ['-p', '4']), ('accesos', ['-t', 'sshd', '-t', 'sshd-session', '-t', 'sudo', '-t', 'fail2ban-server'])):
        orden = ['journalctl', '--no-pager', '-o', 'json', *filtro]
        orden += ['--after-cursor', estado[clave]] if estado.get(clave) else ['--since', '-3d', '-n', str(MAX_JOURNAL)]
        codigo, salida = ejecutar(orden)
        if codigo and estado.get(clave):  # el registro rotó y el cursor ya no existe
            codigo, salida = ejecutar(['journalctl', '--no-pager', '-o', 'json', *filtro, '--since', '-1h', '-n', str(MAX_JOURNAL)])
        for linea in salida.splitlines()[-MAX_JOURNAL:]:
            try:
                j = json.loads(linea)
            except ValueError:
                continue
            if not isinstance(j, dict):
                continue
            estado[clave] = j.get('__CURSOR') or estado.get(clave)
            nombre = str(j.get('SYSLOG_IDENTIFIER') or j.get('_COMM') or 'sistema')
            es_acceso = re.match(r'sshd|sudo|fail2ban', nombre) is not None
            if es_acceso != (clave == 'accesos'):
                continue  # cada mensaje se cuenta una sola vez
            unidad = re.sub(r'\.(service|timer|socket)$', '', str(j.get('UNIT') or j.get('_SYSTEMD_UNIT') or ''))
            if nombre == 'php' and unidad:
                nombre = unidad
            texto = j.get('MESSAGE')
            if isinstance(texto, list):
                texto = bytes(b for b in texto if isinstance(b, int) and 0 <= b < 256).decode('utf-8', 'replace')
            try:
                cuando = int(j.get('__REALTIME_TIMESTAMP', 0)) // 1_000_000
                prioridad = int(j.get('PRIORITY', 6))
            except (TypeError, ValueError):
                continue
            if texto:
                yield cuando or int(time.time()), nombre, prioridad, str(texto)


NIVEL_TEXTO = {'emerg': 2, 'alert': 2, 'crit': 2, 'critical': 2, 'fatal': 2, 'error': 3, 'err': 3, 'parse': 3, 'warn': 4, 'warning': 4, 'system': 6, 'note': 6, 'notice': 6, 'info': 6, 'debug': 7}


def fecha_de(linea):
    m = re.search(r'(\d{4})[-/](\d\d)[-/](\d\d)[T ](\d\d):(\d\d):(\d\d)(?:\.\d+)?(Z)?', linea[:60])
    if m:
        partes = [int(x) for x in m.groups()[:6]]
        try:
            f = dt.datetime(*partes, tzinfo=dt.timezone.utc) if m.group(7) else dt.datetime(*partes).astimezone()
            return int(f.timestamp())
        except ValueError:
            return None
    m = re.search(r'\[?(\d\d-[A-Z][a-z]{2}-\d{4} \d\d:\d\d:\d\d)', linea[:40])
    if m:
        try:
            return int(dt.datetime.strptime(m.group(1), '%d-%b-%Y %H:%M:%S').astimezone().timestamp())
        except ValueError:
            return None
    return None


def de_archivos(estado, rutas):
    """Registros que no pasan por el journal: Nginx, PHP-FPM y MySQL/MariaDB."""
    marcas = estado.setdefault('archivos', {})
    for patron, servicio in rutas:
        for ruta in sorted(glob.glob(patron)):
            try:
                info = os.stat(ruta)
                previo = marcas.get(ruta) or {}
                desde = previo.get('pos', 0) if previo.get('inodo') == info.st_ino and previo.get('pos', 0) <= info.st_size else 0
                desde = max(desde, info.st_size - MAX_LEIDO)
                with open(ruta, 'rb') as f:
                    f.seek(desde)
                    datos = f.read(MAX_LEIDO)
            except OSError:
                continue
            fin = datos.rfind(b'\n') + 1  # una línea a medias se deja para la próxima
            marcas[ruta] = {'inodo': info.st_ino, 'pos': desde + fin}
            for linea in datos[:fin].decode('utf-8', 'replace').splitlines():
                m = re.search(r'\[(\w+)\]|\b(WARNING|ERROR|ALERT|NOTICE|FATAL|CRITICAL)\b:?', linea)
                prioridad = NIVEL_TEXTO.get(((m.group(1) or m.group(2)) if m else '').lower())
                if prioridad is None:
                    m2 = re.search(r'\[(emerg|alert|crit|error|warn|warning|notice)\]', linea, re.I)
                    prioridad = NIVEL_TEXTO[m2.group(1).lower()] if m2 else (3 if re.search(r'PHP (?:Fatal|Parse) error|reached (?:pm\.)?max_children|terminated|SIGSEGV', linea) else 6)
                if 'reached' in linea and 'max_children' in linea:
                    prioridad = 3
                if prioridad > 4:
                    continue
                texto = re.sub(r'^\[?[\dT:/. Z-]{19,}\]?\s*|^\[\d\d-[A-Za-z]{3}-\d{4}[^\]]*\]\s*', '', linea)
                texto = re.sub(r'^(\d+ )?\[(\w+)\] (\d+#\d+: )?(\*\d+ )?', '', texto)
                yield fecha_de(linea) or int(time.time()), servicio, prioridad, texto


ARCHIVOS = [
    ('/var/log/nginx/*error.log', 'nginx'),
    ('/var/log/php*-fpm.log', 'php-fpm'),
    ('/var/log/mysql/error.log', 'mysql'),
    ('/var/log/mariadb/*.log', 'mariadb'),
]


def juntar(grupos, eventos, ahora):
    limite = ahora - DIAS * 86400
    for cuando, servicio, prioridad, texto in eventos:
        if cuando < limite or cuando > ahora + 3600:
            continue
        r = interpretar(limpiar(servicio)[:60], max(0, min(7, prioridad)), limpiar(texto))
        if not r or not r[3]:
            continue
        cat, nivel, serv, mensaje = r
        clave = huella(serv, mensaje)
        g = grupos.get(clave)
        if not g:
            g = grupos[clave] = {'id': clave, 'categoria': cat, 'nivel': nivel, 'servicio': serv, 'veces': 0, 'primera': cuando, 'ultima': 0, 'mensaje': mensaje, 'dias': {}}
        g['veces'] += 1
        g['primera'] = min(g['primera'], cuando)
        if cuando >= g['ultima']:
            g['ultima'], g['mensaje'], g['nivel'] = cuando, mensaje, nivel
        dia = time.strftime('%Y-%m-%d', time.localtime(cuando))
        g['dias'][dia] = g['dias'].get(dia, 0) + 1
    viejo = time.strftime('%Y-%m-%d', time.localtime(limite))
    vivos = [g for g in grupos.values() if g['ultima'] >= limite]
    for g in vivos:
        g['dias'] = {d: n for d, n in g['dias'].items() if d >= viejo}
    # Si hay demasiados se conserva lo grave primero y luego lo más reciente.
    peso = {'critico': 3, 'error': 2, 'aviso': 1, 'info': 0}
    vivos.sort(key=lambda g: (peso.get(g['nivel'], 0), g['ultima']), reverse=True)
    return {g['id']: g for g in vivos[:MAX_GRUPOS]}


def situacion():
    _, fallidos = ejecutar(['systemctl', 'list-units', '--state=failed', '--no-legend', '--plain', '--no-pager'])
    pendientes = None
    try:
        with open('/var/lib/update-notifier/updates-available', encoding='utf-8', errors='replace') as f:
            numeros = [int(x) for x in re.findall(r'^\s*(\d+)', f.read(), re.M)]
        pendientes = {'total': numeros[0] if numeros else 0, 'seguridad': numeros[1] if len(numeros) > 1 else 0}
    except OSError:
        pass
    _, cortafuegos = ejecutar(['systemctl', 'is-active', 'ufw'])
    _, vigilante = ejecutar(['systemctl', 'is-active', 'fail2ban'])
    clave_ssh = None
    codigo, ssh = ejecutar(['sshd', '-T'])
    if codigo == 0:
        v = dict(l.split(' ', 1) for l in ssh.splitlines() if ' ' in l)
        clave_ssh = {'contrasena': v.get('passwordauthentication') == 'yes', 'root': v.get('permitrootlogin', '')}
    return {
        'reinicio_pendiente': os.path.exists('/run/reboot-required'),
        'servicios_caidos': [limpiar(l.split()[0])[:80] for l in fallidos.splitlines() if l.split()][:30],
        'actualizaciones': pendientes,
        'cortafuegos': cortafuegos.strip() == 'active',
        'fail2ban': vigilante.strip() == 'active',
        'ssh': clave_ssh,
    }


def leer_json(ruta):
    try:
        with open(ruta, encoding='utf-8') as f:
            d = json.load(f)
        return d if isinstance(d, dict) else {}
    except (OSError, ValueError):
        return {}


def guardar(ruta, datos, modo, grupo=None):
    fd, tmp = tempfile.mkstemp(dir=os.path.dirname(ruta), prefix='.tmp-')
    try:
        with os.fdopen(fd, 'w', encoding='utf-8') as f:
            json.dump(datos, f, ensure_ascii=False, separators=(',', ':'))
        if grupo:
            os.chown(tmp, 0, grp.getgrnam(grupo).gr_gid)
        os.chmod(tmp, modo)
        os.replace(tmp, ruta)
    except BaseException:
        if os.path.exists(tmp):
            os.unlink(tmp)
        raise


def principal(argv=None):
    p = argparse.ArgumentParser()
    p.add_argument('--destino', default='/var/lib/micv-vps')
    p.add_argument('--grupo', default='www-data')
    a = p.parse_args(argv)
    os.umask(0o077)
    privado = os.path.join(a.destino, 'estado.json')
    estado = leer_json(privado)
    ahora = int(time.time())
    grupos = juntar(estado.get('grupos') or {}, list(del_journal(estado)) + list(de_archivos(estado, ARCHIVOS)), ahora)
    estado['grupos'] = grupos
    guardar(privado, estado, 0o600)
    guardar(os.path.join(a.destino, 'registro.json'), {'version': 1, 'generado': ahora, 'situacion': situacion(), 'eventos': sorted(grupos.values(), key=lambda g: g['ultima'], reverse=True)}, 0o640, a.grupo)


if __name__ == '__main__':
    principal()
