import importlib.util, json, os, tempfile, time, unittest
from pathlib import Path

ROOT = Path(__file__).resolve().parents[2]
spec = importlib.util.spec_from_file_location('recolector', ROOT / 'resources/registro-vps/recolector.py')
r = importlib.util.module_from_spec(spec); spec.loader.exec_module(r)


class RegistroVpsTest(unittest.TestCase):
    def test_tapa_secretos(self):
        for t, secreto in [('password=SuperClave1 fin', 'SuperClave1'), ('Authorization: Bearer abcdef1234567890', 'abcdef1234567890'), ('DB_PASSWORD="hola mundo"', 'hola mundo'),
                           ('GET /r?token=XYZ123 HTTP', 'XYZ123'), ('request: "GET /restablecer/x?email=a@b.c HTTP/1.1"', 'a@b.c'), ('mysql://micv:claveX@127.0.0.1', 'claveX'),
                           ('key AIzaSyA1234567890abcdefghijk', 'AIzaSyA1234567890'), ('bot 1234567890:AAEabcdefghijklmnopqrstuvwxyz012345', 'AAEabcdef'), ("['api_key' => 'zz99zz']", 'zz99zz')]:
            self.assertNotIn(secreto, r.limpiar(t), t)
        self.assertNotIn('\x1b', r.limpiar('\x1b[31mrojo\x1b[0m'))

    def test_junta_intentos_ssh_por_ip_y_separa_accesos(self):
        ahora = int(time.time())
        ev = [(ahora - i, 'sshd', 6, f'Failed password for invalid user u{i} from 203.0.113.9 port {4000 + i} ssh2') for i in range(50)]
        ev += [(ahora, 'sshd-session', 6, 'Accepted password for root from 198.51.100.7 port 22 ssh2'), (ahora, 'sshd', 6, 'Connection closed by 203.0.113.9 port 1 [preauth]'), (ahora - 99 * 86400, 'nginx', 3, 'viejo')]
        g = list(r.juntar({}, ev, ahora).values())
        self.assertEqual(len(g), 2)
        fallo = next(x for x in g if x['categoria'] == 'seguridad')
        self.assertEqual((fallo['veces'], fallo['nivel']), (50, 'aviso')); self.assertIn('203.0.113.9', fallo['mensaje'])
        self.assertIn('usuario root', next(x for x in g if x['categoria'] == 'acceso')['mensaje'])

    def test_lee_archivos_sin_repetir_y_sobrevive_la_rotacion(self):
        with tempfile.TemporaryDirectory() as d:
            p = Path(d) / 'error.log'; hoy = time.strftime('%Y/%m/%d %H:%M:%S')
            p.write_text(f'{hoy} [error] 12#12: *5 open() "/x" failed, request: "GET /a?clave=1 HTTP/1.1"\n{hoy} [notice] 1#1: nada\n{hoy} [err')
            estado = {}; rutas = [(str(p), 'nginx')]
            a = list(r.de_archivos(estado, rutas)); self.assertEqual(len(a), 1); self.assertEqual(a[0][2], 3); self.assertTrue(a[0][3].startswith('open()'), a[0][3])
            self.assertEqual(list(r.de_archivos(estado, rutas)), [])
            with p.open('a') as f: f.write('or] 12#12: *6 otro\n')
            self.assertEqual(len(list(r.de_archivos(estado, rutas))), 1)
            nuevo = Path(d) / 'n'; nuevo.write_text(f'{hoy} [crit] 1#1: tras rotar\n'); os.replace(nuevo, p)
            self.assertEqual(len(list(r.de_archivos(estado, rutas))), 1)

    def test_formatos_de_php_y_mysql(self):
        with tempfile.TemporaryDirectory() as d:
            f1 = Path(d) / 'php.log'; f1.write_text(time.strftime('[%d-') + ['Jan','Feb','Mar','Apr','May','Jun','Jul','Aug','Sep','Oct','Nov','Dec'][time.localtime().tm_mon - 1] + time.strftime('-%Y %H:%M:%S] WARNING: [pool www] server reached pm.max_children setting (5), consider raising it\n'))
            f2 = Path(d) / 'my.log'; f2.write_text(time.strftime('%Y-%m-%dT%H:%M:%S.123456Z', time.gmtime()) + ' 0 [ERROR] [MY-010119] [Server] Aborting\n' + time.strftime('%Y-%m-%d %H:%M:%S') + ' 0 [Note] InnoDB: ok\n')
            e = list(r.de_archivos({}, [(str(f1), 'php-fpm'), (str(f2), 'mysql')]))
            self.assertEqual([(x[1], x[2]) for x in e], [('php-fpm', 3), ('mysql', 3)])
            for x in e: self.assertLess(abs(x[0] - time.time()), 120)
            self.assertTrue(e[0][3].startswith('WARNING'), e[0][3])

    def test_archivos_con_permisos_cerrados(self):
        with tempfile.TemporaryDirectory() as d:
            r.principal(['--destino', d, '--grupo', 'root'])
            self.assertEqual(oct((Path(d) / 'registro.json').stat().st_mode & 0o777), '0o640'); self.assertEqual(oct((Path(d) / 'estado.json').stat().st_mode & 0o777), '0o600')
            self.assertEqual(json.loads((Path(d) / 'registro.json').read_text())['version'], 1)


if __name__ == '__main__':
    unittest.main()
