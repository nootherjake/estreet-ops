"""Exercise actual staged Ops entrypoint with synthetic server-only helpers and session files.
No production data, network, mail, refund, or payment APIs. Run with PHP_BIN=php or a compatible PHP 8.2 CLI.
"""
import datetime as dt
import json
import os
import pathlib
import shutil
import subprocess
import tempfile
import unittest
from zoneinfo import ZoneInfo

ROOT=pathlib.Path(__file__).resolve().parents[1]
PHP=os.environ.get("PHP_BIN","php")
class RegisterEntry(unittest.TestCase):
    def setUp(self):
        t=tempfile.TemporaryDirectory(); self.addCleanup(t.cleanup)
        self.root=pathlib.Path(t.name); self.work=self.root/'workorders';self.work.mkdir()
        self.web=self.root/'public_html'/'hooks';self.web.mkdir(parents=True)
        self.data=self.root/'private-data';self.data.mkdir()
        self.sessions=self.root/'sessions';self.sessions.mkdir()
        shutil.copy(ROOT/'hooks--wo2.php',self.web/'wo2.php')
        shutil.copy(ROOT/'workorders--rebook2.php',self.work/'rebook2.php')
        (self.work/'cs2.php').write_text('<?php\n')
        (self.work/'tasks2.php').write_text('<?php\n')
        (self.work/'lib2.php').write_text("""<?php
date_default_timezone_set('Asia/Tokyo');
const C_GREY='#64748B', C_BLUE='#2563EB', C_GREEN='#16A34A', C_AMBER='#D97706', C_RED='#DC2626',UI_BRAND_PATH='/fake/';
function wo_data(string $p=''):string{return __DIR__.'/../private-data'.($p!==''?'/'.$p:'');}
function w2_data(string $p=''):string{return wo_data($p);}
function w2_cfg():array{return ['rebooking_register_enabled'=>RB_FIX_ENABLED,'portal_url'=>'/hooks/portal.php','test_mode'=>true];}
function wo_key():string{return 'local-fixture-not-secret';}
function e($s):string{return htmlspecialchars((string)$s,ENT_QUOTES|ENT_SUBSTITUTE,'UTF-8');}
function ui_head($a,$b):string{return '<head></head>';}
function ui_brand():string{return 'eStreet';}
function ui_i($i,$n):string{return '';}
function ui_card($i,$t,$s,$body,$c=''):string{return '<h2>'.e($t).'</h2>'.$body;}
function pf_applicants():array{return [];}
function p2_all():array{return [];}
function j2_list():array{return [];}
function j2_load(string $c):?array{$j=json_decode(file_get_contents(w2_data('jobs.json')),true);return $j[$c]??null;}
""")
        self.today=dt.datetime.now(ZoneInfo('Asia/Tokyo')).date()
        now=dt.datetime.now(ZoneInfo('Asia/Tokyo'))
        self.job={'code':'ES-DEMO-01','business':'estreet','type':'CL','items':['Standard cleaning'], 'day':self.today.isoformat(),'status':'cancelled','cust_email':'synth@example.invalid','invoice_id':'in_Demo1','amount_paid':12000,'paid_at':(now-dt.timedelta(hours=1)).isoformat()}
        (self.data/'jobs.json').write_text(json.dumps({self.job['code']:self.job}))
        (self.data/'admin.json').write_text(json.dumps({'hash':'fixture-not-real-password-hash'}))
        (self.root/'run.php').write_text("""<?php
declare(strict_types=1);
define('RB_FIX_ENABLED',$argv[1]==='1');
$_SERVER['REQUEST_URI']='/hooks/wo2.php?admin&tab=rebook';
$_SERVER['REQUEST_METHOD']=$argv[2];
$_GET=['admin'=>'','tab'=>'rebook'];
$_POST=json_decode($argv[4],true);
ini_set('session.save_path',__DIR__.'/sessions');
session_id($argv[3]);
register_shutdown_function(function(){echo "\\nRB_TEST_HTTP:".(http_response_code()?:200)."\\n"; });
require __DIR__.'/public_html/hooks/wo2.php';
""")
        self.form={'act':'rebook_issue','csrf':'fixed-fixture-token','original':self.job['code'],'amount':'12000','refundable':'12000','scope_summary':'Standard cleaning','consent':'consent:demo','consent_date':self.today.isoformat(),'verification':'verify:demo','expiry':(self.today+dt.timedelta(days=180)).isoformat(),'attest':'1'}
    def request(self,enabled,method,auth,form=None):
        name='authsession' if auth else 'guestsession'
        f=self.sessions/('sess_'+name)
        if auth:f.write_text('ok|i:1;csrf|s:19:"fixed-fixture-token";')
        elif f.exists():f.unlink()
        r=subprocess.run([PHP,str(self.root/'run.php'),str(int(enabled)),method,name,json.dumps(form or {})],capture_output=True,text=True,timeout=30)
        self.assertEqual(r.returncode,0,r.stdout[-2000:]+r.stderr[-2000:])
        self.assertNotIn('Fatal error',r.stdout+r.stderr)
        self.assertNotIn('Parse error',r.stdout+r.stderr)
        return r.stdout
    def events(self):
        f=self.data/'rebooking-register'/'events.json'
        return json.loads(f.read_text())['events'] if f.exists() else []
    def test_auth_csrf_flag_actual_entry(self):
        # An existing shared admin account is configured, but this visitor has no session.
        body=self.request(True,'GET',False)
        self.assertIn('Sign in',body);self.assertNotIn('Specific rebooking register',body)
        body=self.request(True,'POST',False,self.form)
        self.assertIn('Sign in',body);self.assertFalse(self.events())
        body=self.request(False,'GET',True)
        self.assertIn('RB_TEST_HTTP:404',body);self.assertNotIn('Specific rebooking register',body)
        body=self.request(False,'POST',True,self.form)
        self.assertIn('RB_TEST_HTTP:404',body);self.assertFalse(self.events())
        body=self.request(True,'POST',True,dict(self.form,csrf='wrong'))
        self.assertIn('Session expired',body);self.assertFalse(self.events())
        body=self.request(True,'GET',True,self.form)
        self.assertIn('Specific rebooking register',body);self.assertFalse(self.events())
        self.assertIn('name="csrf" value="fixed-fixture-token"',body)
        posted=self.request(True,'POST',True,self.form)
        events=self.events();self.assertEqual(len(events),1,posted)
        self.assertEqual(events[0]['amount'],12000)
        self.assertNotIn('synth@example.invalid',json.dumps(events))
        self.assertEqual(json.loads((self.data/'jobs.json').read_text())[self.job['code']],self.job)
        self.request(True,'POST',True,self.form)
        self.assertEqual(len(self.events()),1)
        # Disabling after issuance cannot expose an existing register.
        body=self.request(False,'GET',True)
        self.assertIn('RB_TEST_HTTP:404',body);self.assertNotIn('¥12,000',body)
        body=self.request(True,'GET',False)
        self.assertNotIn('¥12,000',body)
if __name__=='__main__':unittest.main()
