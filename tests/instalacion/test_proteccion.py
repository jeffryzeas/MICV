from pathlib import Path
import hashlib
import os
import shutil
import subprocess
import tempfile
import unittest

ROOT=Path(__file__).resolve().parents[2]

class ProteccionTest(unittest.TestCase):
    def setUp(self):
        self.tmp=tempfile.TemporaryDirectory();self.root=Path(self.tmp.name)
        (self.root/'bin').mkdir();(self.root/'resources/instalacion').mkdir(parents=True)
        for name in ['instalar-sistema.sh','instalar-nuevo.sh','completar-sistema.sh','instalar-monitoreo.sh']:shutil.copy(ROOT/'bin'/name,self.root/'bin'/name)
        shutil.copy(ROOT/'resources/instalacion/servicios.py',self.root/'resources/instalacion/servicios.py')
        self.fake=self.root/'herramientas';self.fake.mkdir();self.log=self.root/'llamadas'
        self.env=os.environ.copy();self.env['PATH']=str(self.fake)+':'+self.env['PATH'];self.env['MICV_LOG']=str(self.log)
        for cmd in ['apt-get','composer','curl','systemctl','runuser']:
            self.tool(cmd,'printf "%s\\n" "$*" >> "$MICV_LOG"; exit 42')
    def tearDown(self):self.tmp.cleanup()
    def tool(self,name,body):
        p=self.fake/name;p.write_text('#!/bin/sh\n'+body+'\n');p.chmod(0o755)
    def run_script(self,name,*args):return subprocess.run(['bash',str(self.root/'bin'/name),*args],capture_output=True,text=True,env=self.env)
    def function(self,code,*args):return subprocess.run(['bash','-c','set -euo pipefail; source "$1"; '+code,'probar',str(ROOT/'resources/instalacion/conservador.sh'),*args],capture_output=True,text=True,env=self.env)
    def test_nueva_bloquea_env_sin_paquetes_servicios_o_cambios(self):
        p=self.root/'.env';p.write_text('APP_KEY=conservar\nDB_DATABASE=produccion\n');before=p.read_bytes()
        r=self.run_script('instalar-nuevo.sh','--dominio','micv.test')
        self.assertNotEqual(r.returncode,0);self.assertIn('No se hizo ningún cambio',r.stderr);self.assertEqual(p.read_bytes(),before);self.assertFalse(self.log.exists())
    def test_nueva_bloquea_base_sin_env_en_subcarpeta(self):
        p=self.root/'storage/app/anterior/produccion.sqlite';p.parent.mkdir(parents=True);p.write_bytes(b'BASE-EXISTENTE');before=hashlib.sha256(p.read_bytes()).hexdigest()
        r=self.run_script('instalar-sistema.sh','--dominio','micv.test')
        self.assertNotEqual(r.returncode,0);self.assertIn('base de datos local',r.stderr);self.assertEqual(hashlib.sha256(p.read_bytes()).hexdigest(),before);self.assertFalse((self.root/'.env').exists());self.assertFalse(self.log.exists())
    def test_nueva_bloquea_env_vacio_y_enlace_roto(self):
        p=self.root/'.env';p.touch();self.assertNotEqual(self.run_script('instalar-sistema.sh').returncode,0);p.unlink();p.symlink_to(self.root/'env-no-disponible')
        self.assertNotEqual(self.run_script('instalar-sistema.sh').returncode,0);self.assertTrue(p.is_symlink());self.assertFalse(self.log.exists())
    def test_nueva_no_inicializa_sqlite_si_falta_env_pero_hay_archivos_de_clientes(self):
        p=self.root/'storage/app/private/foto-cliente.png';p.parent.mkdir(parents=True);p.write_bytes(b'FOTO-A-CONSERVAR')
        r=self.run_script('instalar-nuevo.sh','--dominio','micv.test');self.assertNotEqual(r.returncode,0);self.assertIn('archivos existentes',r.stderr);self.assertFalse((self.root/'.env').exists());self.assertEqual(p.read_bytes(),b'FOTO-A-CONSERVAR');self.assertFalse(self.log.exists())
    def test_planes_no_ejecutan_paquetes_servicios_ni_crean_configuracion(self):
        for name,args in [('instalar-nuevo.sh',['--plan']),('completar-sistema.sh',['--plan']),('completar-sistema.sh',['--plan','--migrar','--monitoreo'])]:
            r=self.run_script(name,*args);self.assertEqual(r.returncode,0,r.stderr);self.assertFalse(self.log.exists());self.assertFalse((self.root/'.env').exists())
        self.assertIn('respaldo',r.stdout)
    def test_completar_no_se_convierte_en_nueva_si_falta_env(self):
        r=self.run_script('completar-sistema.sh');self.assertNotEqual(r.returncode,0);self.assertIn('requiere una instalación existente',r.stderr);self.assertFalse(self.log.exists())
    def test_paquetes_existentes_no_llaman_apt(self):
        self.tool('dpkg-query','echo "install ok installed"')
        r=self.function('micv_instalar_paquetes_faltantes python3 ffmpeg');self.assertEqual(r.returncode,0,r.stderr);self.assertFalse(self.log.exists())
    def test_simulacion_que_requiere_actualizaciones_se_detiene_antes_de_instalar(self):
        self.tool('dpkg-query','exit 1');self.tool('apt-get','printf "%s\\n" "$*" >> "$MICV_LOG"; case "$*" in *--simulate*) echo "Inst libexistente [1.0] (2.0 Ubuntu)";; esac')
        r=self.function('micv_instalar_paquetes_faltantes ffmpeg');self.assertNotEqual(r.returncode,0);self.assertIn('requeriría actualizar',r.stderr)
        calls=self.log.read_text().splitlines();self.assertEqual(len(calls),2);self.assertTrue(any('--simulate' in c for c in calls));self.assertFalse(any(c.startswith('install ') for c in calls))
    def test_solo_se_solicitan_paquetes_ausentes(self):
        self.tool('dpkg-query','case "$*" in *python3*) echo "install ok installed";; *) exit 1;; esac');self.tool('apt-get','printf "%s\\n" "$*" >> "$MICV_LOG"')
        r=self.function('micv_instalar_paquetes_faltantes python3 ffmpeg');self.assertEqual(r.returncode,0,r.stderr);calls=self.log.read_text();self.assertIn('ffmpeg',calls);self.assertNotIn('python3',calls);self.assertIn('--no-upgrade --no-remove',calls)
    def test_unidades_existentes_y_mascaras_no_se_reemplazan(self):
        src=self.root/'nuevo.service';src.write_text('NUEVO');dest=self.root/'existente.service';dest.write_text('CONFIG PERSONALIZADA');dest.chmod(0o600)
        r=self.function('micv_copiar_unidad_faltante "$2" "$3"',str(src),str(dest));self.assertNotEqual(r.returncode,0);self.assertEqual(dest.read_text(),'CONFIG PERSONALIZADA');self.assertEqual(dest.stat().st_mode&0o777,0o600)
        dest.unlink();dest.symlink_to('/dev/null');r=self.function('micv_copiar_unidad_faltante "$2" "$3"',str(src),str(dest));self.assertNotEqual(r.returncode,0);self.assertTrue(dest.is_symlink())
    def test_unidad_del_proveedor_no_crea_override_y_unidad_ausente_si_se_agrega(self):
        src=self.root/'nuevo.service';src.write_text('NUEVO');dest=self.root/'existente.service';self.tool('systemctl','exit 0')
        self.assertNotEqual(self.function('micv_copiar_unidad_faltante "$2" "$3"',str(src),str(dest)).returncode,0);self.assertFalse(dest.exists())
        self.tool('systemctl','exit 1');self.assertEqual(self.function('micv_copiar_unidad_faltante "$2" "$3"',str(src),str(dest)).returncode,0);self.assertEqual(dest.read_text(),'NUEVO')

if __name__=='__main__':unittest.main()
